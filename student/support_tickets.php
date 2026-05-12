<?php
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'lecturer') {
    header("Location: ../auth/login.php");
    exit();
}

require_once "../config/db.php";

$lecturer_id = (int)$_SESSION['user_id'];
$success = $error = '';

// ── Handle reply ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    if ($_POST['action'] === 'reply') {
        $ticket_id = (int)($_POST['ticket_id'] ?? 0);
        $msg       = trim($_POST['reply_message'] ?? '');

        if ($ticket_id && $msg !== '') {
            // Verify ticket belongs to this lecturer
            $chk = $conn->prepare("SELECT id FROM support_tickets WHERE id = ? AND lecturer_id = ?");
            $chk->bind_param("ii", $ticket_id, $lecturer_id);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                $rs = $conn->prepare("INSERT INTO support_replies (ticket_id, sender_role, sender_id, message) VALUES (?, 'lecturer', ?, ?)");
                $rs->bind_param("iis", $ticket_id, $lecturer_id, $msg);
                $rs->execute();
                $rs->close();
                // Move ticket to in_progress if still open
                $conn->query("UPDATE support_tickets SET status='in_progress' WHERE id=$ticket_id AND status='open'");
                $success = 'Reply sent!';
            }
            $chk->close();
        }
    }

    if ($_POST['action'] === 'close_ticket') {
        $ticket_id = (int)($_POST['ticket_id'] ?? 0);
        if ($ticket_id) {
            $conn->query("UPDATE support_tickets SET status='closed' WHERE id=$ticket_id AND lecturer_id=$lecturer_id");
            $success = 'Ticket closed.';
        }
    }

    if ($_POST['action'] === 'reopen_ticket') {
        $ticket_id = (int)($_POST['ticket_id'] ?? 0);
        if ($ticket_id) {
            $conn->query("UPDATE support_tickets SET status='open' WHERE id=$ticket_id AND lecturer_id=$lecturer_id");
            $success = 'Ticket reopened.';
        }
    }
}

// ── Fetch tickets for this lecturer ──────────────────────────────
$filter_status = $_GET['status'] ?? 'all';
$where_status  = $filter_status !== 'all' ? "AND t.status = '$filter_status'" : '';

$tickets = $conn->query("
    SELECT t.id, t.subject, t.status, t.created_at,
           s.name AS student_name,
           (SELECT COUNT(*) FROM support_replies r WHERE r.ticket_id = t.id) AS reply_count,
           (SELECT MAX(r2.created_at) FROM support_replies r2 WHERE r2.ticket_id = t.id) AS last_reply
    FROM support_tickets t
    JOIN students s ON s.id = t.student_id
    WHERE t.lecturer_id = $lecturer_id $where_status
    ORDER BY t.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

// ── Counts per status ─────────────────────────────────────────────
$counts = ['all'=>0,'open'=>0,'in_progress'=>0,'closed'=>0];
foreach ($tickets as $t) {
    $counts['all']++;
    $counts[$t['status']] = ($counts[$t['status']] ?? 0) + 1;
}
// re-fetch all for count
$all_count = $conn->query("SELECT COUNT(*) AS c FROM support_tickets WHERE lecturer_id=$lecturer_id")->fetch_assoc()['c'];
$counts['all'] = (int)$all_count;

// ── Open single ticket ────────────────────────────────────────────
$open_ticket    = null;
$ticket_replies = [];
$view_id = (int)($_GET['ticket'] ?? 0);

if ($view_id) {
    $vt = $conn->prepare("
        SELECT t.*, s.name AS student_name, s.student_number, s.program
        FROM support_tickets t
        JOIN students s ON s.id = t.student_id
        WHERE t.id = ? AND t.lecturer_id = ?
    ");
    $vt->bind_param("ii", $view_id, $lecturer_id);
    $vt->execute();
    $open_ticket = $vt->get_result()->fetch_assoc();
    $vt->close();

    if ($open_ticket) {
        $vr = $conn->prepare("
            SELECT r.*,
                   CASE r.sender_role
                       WHEN 'student'  THEN s.name
                       WHEN 'lecturer' THEN l.name
                   END AS sender_name
            FROM support_replies r
            LEFT JOIN students  s ON r.sender_role = 'student'  AND s.id = r.sender_id
            LEFT JOIN lecturers l ON r.sender_role = 'lecturer' AND l.id = r.sender_id
            WHERE r.ticket_id = ?
            ORDER BY r.created_at ASC
        ");
        $vr->bind_param("i", $view_id);
        $vr->execute();
        $ticket_replies = $vr->get_result()->fetch_all(MYSQLI_ASSOC);
        $vr->close();
    }
}

include "../includes/header.php";
?>

<style>
@import url('https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700&family=DM+Sans:wght@400;500;600&family=DM+Mono:wght@400;500&display=swap');

:root {
    --bg:#0d1117;--surface:#161b22;--surface2:#1c2330;--border:#30363d;
    --text:#e6edf3;--muted:#8b949e;--accent:#58a6ff;--green:#3fb950;
    --red:#f85149;--amber:#d29922;--purple:#bc8cff;--radius:12px;
    --sans:'DM Sans',sans-serif;--serif:'Sora',sans-serif;--mono:'DM Mono',monospace;
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{background:var(--bg);color:var(--text);font-family:var(--sans);min-height:100vh}
.page-shell{max-width:960px;margin:0 auto;padding:2.5rem 1.25rem 5rem}

.page-header{display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:1rem;margin-bottom:2rem}
.page-header h1{font-family:var(--serif);font-size:1.55rem;font-weight:700}
.page-header .sub{font-size:.83rem;color:var(--muted);margin-top:.2rem}
.btn-back{display:inline-flex;align-items:center;gap:.4rem;padding:.48rem 1rem;border-radius:8px;border:1px solid var(--border);background:var(--surface);color:var(--muted);font-size:.83rem;font-weight:600;text-decoration:none;transition:all .18s}
.btn-back:hover{border-color:var(--accent);color:var(--accent)}

.alert{padding:.7rem 1rem;border-radius:8px;font-size:.85rem;font-weight:600;margin-bottom:1.5rem;display:flex;align-items:center;gap:.5rem}
.alert-success{background:rgba(63,185,80,.12);border:1px solid var(--green);color:var(--green)}
.alert-danger {background:rgba(248,81,73,.12); border:1px solid var(--red);  color:var(--red)}

/* Stats */
.stat-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:.75rem;margin-bottom:1.75rem}
.stat-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:.9rem 1rem;text-align:center}
.stat-val{font-family:var(--mono);font-size:1.4rem;font-weight:700;margin-bottom:.2rem}
.stat-lbl{font-size:.72rem;text-transform:uppercase;letter-spacing:.07em;font-weight:700;color:var(--muted)}

/* Filter tabs */
.filter-bar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.75rem;margin-bottom:1.25rem}
.filter-tabs{display:flex;gap:.4rem;flex-wrap:wrap}
.ftab{padding:.32rem .85rem;border-radius:20px;border:1.5px solid var(--border);background:transparent;color:var(--muted);font-size:.79rem;font-weight:600;text-decoration:none;display:inline-block;transition:all .18s}
.ftab:hover,.ftab.active{background:var(--text);border-color:var(--text);color:var(--bg)}
.ftab.f-open.active,.ftab.f-open:hover          {background:var(--accent);border-color:var(--accent);color:#fff}
.ftab.f-progress.active,.ftab.f-progress:hover  {background:var(--amber); border-color:var(--amber); color:#fff}
.ftab.f-closed.active,.ftab.f-closed:hover      {background:var(--green); border-color:var(--green); color:#fff}

/* Ticket list */
.ticket-list{display:flex;flex-direction:column;gap:.75rem}
.ticket-row{background:var(--surface);border:1px solid var(--border);border-radius:10px;padding:.9rem 1.15rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.75rem;transition:border-color .2s,box-shadow .2s;text-decoration:none;color:inherit}
.ticket-row:hover{border-color:var(--accent);box-shadow:0 4px 16px rgba(0,0,0,.3)}
.ticket-row.unread{border-left:3px solid var(--accent)}
.ticket-subject{font-family:var(--serif);font-size:.92rem;font-weight:700;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:.2rem}
.ticket-meta{font-size:.76rem;color:var(--muted);display:flex;align-items:center;gap:.6rem;flex-wrap:wrap;font-family:var(--mono)}
.status-badge{display:inline-flex;align-items:center;gap:.3rem;padding:.2rem .65rem;border-radius:20px;font-size:.72rem;font-weight:700;font-family:var(--mono)}
.status-badge.open        {background:rgba(88,166,255,.12);color:var(--accent);border:1px solid rgba(88,166,255,.3)}
.status-badge.in_progress {background:rgba(210,153,34,.12);color:var(--amber); border:1px solid rgba(210,153,34,.3)}
.status-badge.closed      {background:rgba(63,185,80,.12); color:var(--green); border:1px solid rgba(63,185,80,.3)}
.reply-count{font-family:var(--mono);font-size:.75rem;color:var(--muted);display:flex;align-items:center;gap:.3rem}
.btn-view-ticket{display:inline-flex;align-items:center;gap:.3rem;padding:.3rem .8rem;border-radius:7px;border:1px solid var(--border);background:transparent;color:var(--muted);font-size:.78rem;font-weight:600;text-decoration:none;transition:all .18s}
.btn-view-ticket:hover{border-color:var(--accent);color:var(--accent)}

/* Thread */
.thread-header{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:1.1rem 1.25rem;margin-bottom:1.25rem;display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:.75rem}
.thread-subject{font-family:var(--serif);font-size:1.05rem;font-weight:700;color:var(--text);margin-bottom:.25rem}
.thread-meta{font-size:.78rem;color:var(--muted);display:flex;align-items:center;gap:.75rem;flex-wrap:wrap;font-family:var(--mono)}
.thread-actions{display:flex;gap:.5rem;flex-wrap:wrap}

.thread-messages{display:flex;flex-direction:column;gap:.85rem;margin-bottom:1.25rem}
.msg-bubble{display:flex;gap:.75rem;align-items:flex-start}
.msg-bubble.from-me{flex-direction:row-reverse}
.msg-avatar{width:34px;height:34px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.85rem;font-weight:700;flex-shrink:0}
.msg-bubble.from-them .msg-avatar{background:rgba(88,166,255,.15);color:var(--accent)}
.msg-bubble.from-me   .msg-avatar{background:rgba(188,140,255,.15);color:var(--purple)}
.msg-content{max-width:75%}
.msg-name{font-size:.72rem;color:var(--muted);margin-bottom:.25rem;font-family:var(--mono)}
.msg-bubble.from-me .msg-name{text-align:right}
.msg-text{background:var(--surface);border:1px solid var(--border);border-radius:10px;padding:.7rem .95rem;font-size:.85rem;color:var(--text);line-height:1.6}
.msg-bubble.from-me .msg-text{background:rgba(188,140,255,.1);border-color:rgba(188,140,255,.2)}
.msg-time{font-size:.68rem;color:var(--muted);margin-top:.25rem;font-family:var(--mono)}
.msg-bubble.from-me .msg-time{text-align:right}

.reply-box{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:1.1rem 1.25rem}
.reply-box h4{font-family:var(--serif);font-size:.9rem;font-weight:700;margin-bottom:.85rem;color:var(--text);display:flex;align-items:center;gap:.4rem}
.reply-box h4 i{color:var(--purple)}
.reply-box textarea{width:100%;background:var(--surface2);border:1px solid var(--border);border-radius:8px;padding:.6rem .85rem;color:var(--text);font-size:.86rem;font-family:var(--sans);outline:none;resize:vertical;min-height:80px;transition:border-color .2s}
.reply-box textarea:focus{border-color:var(--purple)}
.btn-reply{display:inline-flex;align-items:center;gap:.4rem;padding:.5rem 1.2rem;border-radius:8px;border:none;background:var(--purple);color:#0d1117;font-size:.86rem;font-weight:700;cursor:pointer;transition:filter .18s;margin-top:.6rem}
.btn-reply:hover{filter:brightness(1.12)}
.btn-action{display:inline-flex;align-items:center;gap:.35rem;padding:.38rem .9rem;border-radius:7px;border:1px solid var(--border);background:transparent;color:var(--muted);font-size:.78rem;font-weight:600;cursor:pointer;text-decoration:none;transition:all .18s}
.btn-action.close-btn:hover{border-color:var(--red);  color:var(--red)}
.btn-action.open-btn:hover {border-color:var(--green);color:var(--green)}

.empty-state{text-align:center;padding:3.5rem 2rem;color:var(--muted)}
.empty-state i{font-size:2.8rem;display:block;margin-bottom:1rem;color:var(--border)}
.empty-state h5{font-family:var(--serif);color:var(--text);margin-bottom:.4rem}
.btn-back-tickets{display:inline-flex;align-items:center;gap:.4rem;padding:.42rem .9rem;border-radius:8px;border:1px solid var(--border);background:transparent;color:var(--muted);font-size:.8rem;font-weight:600;text-decoration:none;transition:all .18s;margin-bottom:1.25rem}
.btn-back-tickets:hover{border-color:var(--accent);color:var(--accent)}

.student-info-card{background:var(--surface2);border:1px solid var(--border);border-radius:10px;padding:.85rem 1.1rem;margin-bottom:1.25rem;display:flex;align-items:center;gap:.85rem;flex-wrap:wrap}
.student-info-card i{font-size:1.5rem;color:var(--accent)}
.si-name{font-weight:700;font-size:.9rem;color:var(--text)}
.si-meta{font-size:.76rem;color:var(--muted);font-family:var(--mono)}

@media(max-width:600px){
    .page-shell{padding:1.25rem .75rem 4rem}
    .page-header h1{font-size:1.3rem}
    .msg-content{max-width:90%}
}
</style>

<div class="page-shell">

    <div class="page-header">
        <div>
            <h1><i class="bi bi-ticket-perforated-fill" style="color:var(--accent);margin-right:.4rem"></i>Support Tickets</h1>
            <div class="sub">Student messages and support requests</div>
        </div>
        <a href="dashboard.php" class="btn-back"><i class="bi bi-arrow-left"></i> Dashboard</a>
    </div>

    <?php if ($success): ?>
    <div class="alert alert-success"><i class="bi bi-check-circle-fill"></i> <?= $success ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="alert alert-danger"><i class="bi bi-exclamation-triangle-fill"></i> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if (!$open_ticket): ?>

    <!-- Stats -->
    <div class="stat-row">
        <div class="stat-card">
            <div class="stat-val" style="color:var(--accent)"><?= $counts['all'] ?></div>
            <div class="stat-lbl">Total</div>
        </div>
        <div class="stat-card">
            <div class="stat-val" style="color:var(--accent)"><?= $counts['open'] ?? 0 ?></div>
            <div class="stat-lbl">Open</div>
        </div>
        <div class="stat-card">
            <div class="stat-val" style="color:var(--amber)"><?= $counts['in_progress'] ?? 0 ?></div>
            <div class="stat-lbl">In Progress</div>
        </div>
        <div class="stat-card">
            <div class="stat-val" style="color:var(--green)"><?= $counts['closed'] ?? 0 ?></div>
            <div class="stat-lbl">Closed</div>
        </div>
    </div>

    <!-- Filter -->
    <div class="filter-bar">
        <div class="filter-tabs">
            <a href="?status=all"         class="ftab <?= $filter_status==='all'         ? 'active':'' ?>">All</a>
            <a href="?status=open"        class="ftab f-open     <?= $filter_status==='open'        ? 'active':'' ?>">Open</a>
            <a href="?status=in_progress" class="ftab f-progress <?= $filter_status==='in_progress' ? 'active':'' ?>">In Progress</a>
            <a href="?status=closed"      class="ftab f-closed   <?= $filter_status==='closed'      ? 'active':'' ?>">Closed</a>
        </div>
        <span style="font-size:.82rem;color:var(--muted)"><?= count($tickets) ?> shown</span>
    </div>

    <!-- List -->
    <?php if (empty($tickets)): ?>
    <div class="empty-state">
        <i class="bi bi-ticket-perforated"></i>
        <h5>No Tickets</h5>
        <p><?= $filter_status !== 'all' ? 'No tickets with this status.' : 'No students have sent support messages yet.' ?></p>
    </div>
    <?php else: ?>
    <div class="ticket-list">
        <?php
        $status_icons  = ['open'=>'bi-circle-fill','in_progress'=>'bi-arrow-repeat','closed'=>'bi-check-circle-fill'];
        $status_labels = ['open'=>'Open','in_progress'=>'In Progress','closed'=>'Closed'];
        foreach ($tickets as $t):
        ?>
        <a href="?ticket=<?= (int)$t['id'] ?>" class="ticket-row">
            <div style="flex:1;min-width:0">
                <div class="ticket-subject"><?= htmlspecialchars($t['subject']) ?></div>
                <div class="ticket-meta">
                    <span><i class="bi bi-person-fill"></i> <?= htmlspecialchars($t['student_name']) ?></span>
                    <span><i class="bi bi-clock"></i> <?= date('d M Y, H:i', strtotime($t['created_at'])) ?></span>
                    <?php if ($t['last_reply']): ?>
                    <span><i class="bi bi-reply-fill"></i> Last reply <?= date('d M Y', strtotime($t['last_reply'])) ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <div style="display:flex;align-items:center;gap:.75rem">
                <span class="reply-count"><i class="bi bi-chat-dots-fill"></i> <?= (int)$t['reply_count'] ?></span>
                <span class="status-badge <?= $t['status'] ?>">
                    <i class="bi <?= $status_icons[$t['status']] ?? 'bi-circle' ?>"></i>
                    <?= $status_labels[$t['status']] ?? ucfirst($t['status']) ?>
                </span>
                <span class="btn-view-ticket"><i class="bi bi-eye"></i> View</span>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php else: /* ── THREAD VIEW ── */ ?>

    <a href="?status=<?= $filter_status ?>" class="btn-back-tickets">
        <i class="bi bi-arrow-left"></i> Back to Tickets
    </a>

    <!-- Student info -->
    <div class="student-info-card">
        <i class="bi bi-person-circle"></i>
        <div>
            <div class="si-name"><?= htmlspecialchars($open_ticket['student_name']) ?></div>
            <div class="si-meta">
                <?php if (!empty($open_ticket['student_number'])): ?>
                ID: <?= htmlspecialchars($open_ticket['student_number']) ?>
                <?php endif; ?>
                <?php if (!empty($open_ticket['program'])): ?>
                &nbsp;&middot;&nbsp; <?= htmlspecialchars($open_ticket['program']) ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Thread header -->
    <div class="thread-header">
        <div>
            <div class="thread-subject"><?= htmlspecialchars($open_ticket['subject']) ?></div>
            <div class="thread-meta">
                <span><i class="bi bi-clock"></i> <?= date('d M Y, H:i', strtotime($open_ticket['created_at'])) ?></span>
            </div>
        </div>
        <div class="thread-actions">
            <?php $st = $open_ticket['status']; ?>
            <span class="status-badge <?= $st ?>">
                <i class="bi <?= $status_icons[$st] ?? 'bi-circle' ?>"></i>
                <?= $status_labels[$st] ?? ucfirst($st) ?>
            </span>
            <?php if ($st !== 'closed'): ?>
            <form method="POST" style="display:inline">
                <input type="hidden" name="action"    value="close_ticket">
                <input type="hidden" name="ticket_id" value="<?= (int)$open_ticket['id'] ?>">
                <button type="submit" class="btn-action close-btn">
                    <i class="bi bi-lock-fill"></i> Close
                </button>
            </form>
            <?php else: ?>
            <form method="POST" style="display:inline">
                <input type="hidden" name="action"    value="reopen_ticket">
                <input type="hidden" name="ticket_id" value="<?= (int)$open_ticket['id'] ?>">
                <button type="submit" class="btn-action open-btn">
                    <i class="bi bi-lock-open-fill"></i> Reopen
                </button>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Messages -->
    <div class="thread-messages">
        <?php foreach ($ticket_replies as $msg):
            $from_me = ($msg['sender_role'] === 'lecturer');
        ?>
        <div class="msg-bubble <?= $from_me ? 'from-me' : 'from-them' ?>">
            <div class="msg-avatar">
                <?= $from_me
                    ? '<i class="bi bi-person-badge-fill"></i>'
                    : '<i class="bi bi-person-fill"></i>' ?>
            </div>
            <div class="msg-content">
                <div class="msg-name">
                    <?= htmlspecialchars($msg['sender_name'] ?? ($from_me ? 'You' : 'Student')) ?>
                    &middot; <?= $from_me ? 'Lecturer' : 'Student' ?>
                </div>
                <div class="msg-text"><?= nl2br(htmlspecialchars($msg['message'])) ?></div>
                <div class="msg-time"><?= date('d M Y, H:i', strtotime($msg['created_at'])) ?></div>
            </div>
        </div>
        <?php endforeach; ?>
        <?php if (empty($ticket_replies)): ?>
        <div class="empty-state" style="padding:2rem">
            <i class="bi bi-chat-dots"></i><p>No messages yet.</p>
        </div>
        <?php endif; ?>
    </div>

    <!-- Reply -->
    <?php if ($open_ticket['status'] !== 'closed'): ?>
    <div class="reply-box">
        <h4><i class="bi bi-reply-fill"></i> Send Reply</h4>
        <form method="POST">
            <input type="hidden" name="action"    value="reply">
            <input type="hidden" name="ticket_id" value="<?= (int)$open_ticket['id'] ?>">
            <textarea name="reply_message" placeholder="Type your reply…" maxlength="2000" required></textarea>
            <button type="submit" class="btn-reply">
                <i class="bi bi-send-fill"></i> Send Reply
            </button>
        </form>
    </div>
    <?php else: ?>
    <div style="text-align:center;padding:1rem;color:var(--muted);font-size:.83rem;background:var(--surface);border:1px solid var(--border);border-radius:10px">
        <i class="bi bi-lock-fill"></i> This ticket is closed.
    </div>
    <?php endif; ?>

    <?php endif; ?>

</div>

<script>
const thread = document.querySelector('.thread-messages');
if (thread) thread.scrollTop = thread.scrollHeight;
</script>

<?php include "../includes/footer.php"; ?>