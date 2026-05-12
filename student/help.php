<?php
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit();
}

$student_id = (int)($_SESSION['user_id'] ?? 0);
if (!$student_id) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit();
}

require_once "../config/db.php";

$success = $error = '';

// ── Fetch lecturers for dropdown ──────────────────────────────────
$lecturers = $conn->query("
    SELECT id, name, department FROM lecturers ORDER BY name ASC
")->fetch_all(MYSQLI_ASSOC);

// ── Handle new ticket submission ──────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'new_ticket') {
    $subject     = trim($_POST['subject']     ?? '');
    $message     = trim($_POST['message']     ?? '');
    $lecturer_id = (int)($_POST['lecturer_id'] ?? 0);

    if ($subject === '' || $message === '') {
        $error = 'Subject and message are required.';
    } elseif ($lecturer_id === 0) {
        $error = 'Please select a lecturer.';
    } else {
        $stmt = $conn->prepare("
            INSERT INTO support_tickets (student_id, lecturer_id, subject, message, status)
            VALUES (?, ?, ?, ?, 'open')
        ");
        $stmt->bind_param("iiss", $student_id, $lecturer_id, $subject, $message);
        if ($stmt->execute()) {
            $ticket_id = $conn->insert_id;
            // Save opening message as first reply
            $rs = $conn->prepare("
                INSERT INTO support_replies (ticket_id, sender_role, sender_id, message)
                VALUES (?, 'student', ?, ?)
            ");
            $rs->bind_param("iis", $ticket_id, $student_id, $message);
            $rs->execute();
            $rs->close();
            $success = 'Your ticket has been submitted successfully!';
        } else {
            $error = 'Failed to submit ticket. Please try again.';
        }
        $stmt->close();
    }
}

// ── Handle reply to existing ticket ──────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reply') {
    $ticket_id   = (int)($_POST['ticket_id'] ?? 0);
    $reply_msg   = trim($_POST['reply_message'] ?? '');

    if ($ticket_id && $reply_msg !== '') {
        // Verify ticket belongs to this student
        $check = $conn->prepare("SELECT id FROM support_tickets WHERE id = ? AND student_id = ?");
        $check->bind_param("ii", $ticket_id, $student_id);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $rs = $conn->prepare("
                INSERT INTO support_replies (ticket_id, sender_role, sender_id, message)
                VALUES (?, 'student', ?, ?)
            ");
            $rs->bind_param("iis", $ticket_id, $student_id, $reply_msg);
            $rs->execute();
            $rs->close();
            $success = 'Reply sent!';
        }
        $check->close();
    }
}

// ── Fetch this student's tickets ─────────────────────────────────
$tickets = $conn->query("
    SELECT t.id, t.subject, t.status, t.created_at,
           l.name AS lecturer_name,
           (SELECT COUNT(*) FROM support_replies r WHERE r.ticket_id = t.id) AS reply_count
    FROM support_tickets t
    LEFT JOIN lecturers l ON l.id = t.lecturer_id
    WHERE t.student_id = $student_id
    ORDER BY t.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

// ── Fetch replies for open ticket (from ?ticket= param) ──────────
$open_ticket    = null;
$ticket_replies = [];
$view_id = (int)($_GET['ticket'] ?? 0);
if ($view_id) {
    $vt = $conn->prepare("
        SELECT t.*, l.name AS lecturer_name
        FROM support_tickets t
        LEFT JOIN lecturers l ON l.id = t.lecturer_id
        WHERE t.id = ? AND t.student_id = ?
    ");
    $vt->bind_param("ii", $view_id, $student_id);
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

$active_tab = $view_id ? 'tickets' : ($_GET['tab'] ?? 'faq');

include "../includes/header.php";
?>

<style>
@import url('https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700&family=DM+Sans:wght@400;500;600&family=DM+Mono:wght@400;500&display=swap');

:root {
    --bg:      #0d1117;
    --surface: #161b22;
    --surface2:#1c2330;
    --border:  #30363d;
    --text:    #e6edf3;
    --muted:   #8b949e;
    --accent:  #58a6ff;
    --green:   #3fb950;
    --red:     #f85149;
    --amber:   #d29922;
    --purple:  #bc8cff;
    --radius:  12px;
    --sans:    'DM Sans', sans-serif;
    --serif:   'Sora', sans-serif;
    --mono:    'DM Mono', monospace;
}
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { background: var(--bg); color: var(--text); font-family: var(--sans); min-height: 100vh; }

.page-shell { max-width: 1000px; margin: 0 auto; padding: 2.5rem 1.25rem 5rem; }

/* ── Page header ── */
.page-header { display:flex; align-items:flex-start; justify-content:space-between; flex-wrap:wrap; gap:1rem; margin-bottom:2rem; }
.page-header h1 { font-family:var(--serif); font-size:1.55rem; font-weight:700; }
.page-header .sub { font-size:.83rem; color:var(--muted); margin-top:.2rem; }
.btn-back { display:inline-flex; align-items:center; gap:.4rem; padding:.48rem 1rem; border-radius:8px; border:1px solid var(--border); background:var(--surface); color:var(--muted); font-size:.83rem; font-weight:600; text-decoration:none; transition:all .18s; }
.btn-back:hover { border-color:var(--accent); color:var(--accent); }

/* ── Tab nav ── */
.tab-nav { display:flex; gap:.35rem; flex-wrap:wrap; margin-bottom:2rem; border-bottom:1px solid var(--border); padding-bottom:.75rem; }
.tab-btn { display:inline-flex; align-items:center; gap:.4rem; padding:.42rem 1rem; border-radius:8px; border:1px solid transparent; background:transparent; color:var(--muted); font-size:.84rem; font-weight:600; cursor:pointer; text-decoration:none; transition:all .18s; }
.tab-btn:hover { background:var(--surface2); color:var(--text); }
.tab-btn.active { background:var(--accent); color:#0d1117; border-color:var(--accent); }
.tab-btn .tab-badge { background:var(--red); color:#fff; font-size:.62rem; font-weight:700; padding:0 5px; border-radius:20px; min-width:16px; height:16px; display:inline-flex; align-items:center; justify-content:center; }

/* ── Alert ── */
.alert { padding:.7rem 1rem; border-radius:8px; font-size:.85rem; font-weight:600; margin-bottom:1.5rem; display:flex; align-items:center; gap:.5rem; }
.alert-success { background:rgba(63,185,80,.12); border:1px solid var(--green); color:var(--green); }
.alert-danger  { background:rgba(248,81,73,.12); border:1px solid var(--red);   color:var(--red); }

/* ══════════════════════════════════════════
   FAQ
══════════════════════════════════════════ */
.faq-search { position:relative; margin-bottom:1.5rem; }
.faq-search i { position:absolute; left:.8rem; top:50%; transform:translateY(-50%); color:var(--muted); font-size:.85rem; pointer-events:none; }
.faq-search input { width:100%; background:var(--surface); border:1px solid var(--border); border-radius:8px; padding:.55rem .85rem .55rem 2.2rem; color:var(--text); font-size:.88rem; font-family:var(--sans); outline:none; transition:border-color .2s; }
.faq-search input:focus { border-color:var(--accent); }
.faq-search input::placeholder { color:var(--muted); }

.faq-category { margin-bottom:1.75rem; }
.faq-cat-title { font-family:var(--serif); font-size:.88rem; font-weight:700; color:var(--accent); text-transform:uppercase; letter-spacing:.07em; margin-bottom:.75rem; display:flex; align-items:center; gap:.4rem; }

.faq-item { background:var(--surface); border:1px solid var(--border); border-radius:10px; margin-bottom:.5rem; overflow:hidden; transition:border-color .2s; }
.faq-item:hover { border-color:rgba(88,166,255,.3); }
.faq-q { display:flex; align-items:center; justify-content:space-between; padding:.85rem 1.1rem; cursor:pointer; gap:.75rem; }
.faq-q-text { font-size:.88rem; font-weight:600; color:var(--text); flex:1; }
.faq-chevron { color:var(--muted); font-size:.75rem; transition:transform .25s; flex-shrink:0; }
.faq-item.open .faq-chevron { transform:rotate(180deg); color:var(--accent); }
.faq-item.open .faq-q { border-bottom:1px solid var(--border); }
.faq-a { display:none; padding:.85rem 1.1rem; font-size:.84rem; color:var(--muted); line-height:1.65; }
.faq-item.open .faq-a { display:block; }
.faq-a code { background:var(--surface2); border:1px solid var(--border); border-radius:4px; padding:.1rem .4rem; font-family:var(--mono); font-size:.8rem; color:var(--accent); }

/* ══════════════════════════════════════════
   HOW-TO GUIDES
══════════════════════════════════════════ */
.guides-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(260px,1fr)); gap:1rem; }
.guide-card { background:var(--surface); border:1px solid var(--border); border-radius:var(--radius); padding:1.25rem; display:flex; flex-direction:column; gap:.6rem; transition:border-color .25s,transform .25s,box-shadow .25s; animation:fadeUp .4s ease both; cursor:pointer; }
.guide-card:hover { border-color:var(--accent); transform:translateY(-3px); box-shadow:0 8px 24px rgba(0,0,0,.4); }
@keyframes fadeUp { from{opacity:0;transform:translateY(12px)} to{opacity:1;transform:translateY(0)} }
.guide-icon { width:40px; height:40px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:1.1rem; }
.guide-title { font-family:var(--serif); font-size:.95rem; font-weight:700; color:var(--text); }
.guide-desc  { font-size:.81rem; color:var(--muted); line-height:1.5; flex:1; }
.guide-steps { display:none; margin-top:.5rem; }
.guide-card.expanded .guide-steps { display:block; }
.guide-card.expanded { border-color:var(--accent); }
.step-list { list-style:none; display:flex; flex-direction:column; gap:.5rem; }
.step-list li { display:flex; gap:.6rem; align-items:flex-start; font-size:.81rem; color:var(--muted); line-height:1.5; }
.step-num { width:20px; height:20px; border-radius:50%; background:var(--accent); color:#0d1117; font-size:.68rem; font-weight:700; display:flex; align-items:center; justify-content:center; flex-shrink:0; margin-top:1px; }
.guide-toggle { font-size:.76rem; color:var(--accent); font-weight:600; display:inline-flex; align-items:center; gap:.3rem; border:none; background:none; cursor:pointer; padding:0; margin-top:.25rem; }

/* ══════════════════════════════════════════
   NEW TICKET FORM
══════════════════════════════════════════ */
.form-card { background:var(--surface); border:1px solid var(--border); border-radius:var(--radius); padding:1.75rem; margin-bottom:2rem; }
.form-card h2 { font-family:var(--serif); font-size:1.05rem; font-weight:700; margin-bottom:1.25rem; display:flex; align-items:center; gap:.5rem; }
.form-card h2 i { color:var(--accent); }
.form-group { margin-bottom:1rem; }
.form-group label { display:block; font-size:.76rem; font-weight:700; color:var(--muted); text-transform:uppercase; letter-spacing:.07em; margin-bottom:.4rem; }
.form-group input,
.form-group textarea,
.form-group select { width:100%; background:var(--surface2); border:1px solid var(--border); border-radius:8px; padding:.6rem .85rem; color:var(--text); font-size:.88rem; font-family:var(--sans); outline:none; transition:border-color .2s; resize:vertical; }
.form-group input:focus,
.form-group textarea:focus,
.form-group select:focus { border-color:var(--accent); }
.form-group textarea { min-height:100px; }
.form-group select option { background:var(--surface2); }
.btn-submit { display:inline-flex; align-items:center; justify-content:center; gap:.45rem; width:100%; padding:.6rem 1.5rem; border-radius:8px; border:none; background:var(--accent); color:#0d1117; font-size:.9rem; font-weight:700; cursor:pointer; transition:filter .18s; margin-top:.25rem; }
.btn-submit:hover { filter:brightness(1.12); }

/* ══════════════════════════════════════════
   TICKET LIST
══════════════════════════════════════════ */
.ticket-list { display:flex; flex-direction:column; gap:.75rem; }
.ticket-row { background:var(--surface); border:1px solid var(--border); border-radius:10px; padding:.9rem 1.15rem; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:.75rem; transition:border-color .2s,box-shadow .2s; text-decoration:none; }
.ticket-row:hover { border-color:var(--accent); box-shadow:0 4px 16px rgba(0,0,0,.3); }
.ticket-left { flex:1; min-width:0; }
.ticket-subject { font-family:var(--serif); font-size:.92rem; font-weight:700; color:var(--text); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-bottom:.2rem; }
.ticket-meta { font-size:.76rem; color:var(--muted); display:flex; align-items:center; gap:.6rem; flex-wrap:wrap; font-family:var(--mono); }
.ticket-meta i { font-size:.75rem; }
.status-badge { display:inline-flex; align-items:center; gap:.3rem; padding:.2rem .65rem; border-radius:20px; font-size:.72rem; font-weight:700; font-family:var(--mono); }
.status-badge.open        { background:rgba(88,166,255,.12); color:var(--accent); border:1px solid rgba(88,166,255,.3); }
.status-badge.in_progress { background:rgba(210,153,34,.12); color:var(--amber); border:1px solid rgba(210,153,34,.3); }
.status-badge.closed      { background:rgba(63,185,80,.12);  color:var(--green); border:1px solid rgba(63,185,80,.3); }
.ticket-right { display:flex; align-items:center; gap:.75rem; }
.reply-count { font-family:var(--mono); font-size:.75rem; color:var(--muted); display:flex; align-items:center; gap:.3rem; }
.btn-view-ticket { display:inline-flex; align-items:center; gap:.3rem; padding:.3rem .8rem; border-radius:7px; border:1px solid var(--border); background:transparent; color:var(--muted); font-size:.78rem; font-weight:600; text-decoration:none; transition:all .18s; }
.btn-view-ticket:hover { border-color:var(--accent); color:var(--accent); }

/* ══════════════════════════════════════════
   TICKET THREAD
══════════════════════════════════════════ */
.thread-header { background:var(--surface); border:1px solid var(--border); border-radius:var(--radius); padding:1.1rem 1.25rem; margin-bottom:1.25rem; display:flex; align-items:flex-start; justify-content:space-between; flex-wrap:wrap; gap:.75rem; }
.thread-subject { font-family:var(--serif); font-size:1.05rem; font-weight:700; color:var(--text); margin-bottom:.25rem; }
.thread-meta { font-size:.78rem; color:var(--muted); display:flex; align-items:center; gap:.75rem; flex-wrap:wrap; font-family:var(--mono); }

.thread-messages { display:flex; flex-direction:column; gap:.85rem; margin-bottom:1.25rem; }
.msg-bubble { display:flex; gap:.75rem; align-items:flex-start; }
.msg-bubble.from-me { flex-direction:row-reverse; }
.msg-avatar { width:34px; height:34px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:.85rem; font-weight:700; flex-shrink:0; }
.msg-bubble.from-them .msg-avatar { background:rgba(88,166,255,.15); color:var(--accent); }
.msg-bubble.from-me  .msg-avatar { background:rgba(63,185,80,.15);  color:var(--green); }
.msg-content { max-width:75%; }
.msg-name { font-size:.72rem; color:var(--muted); margin-bottom:.25rem; font-family:var(--mono); }
.msg-bubble.from-me .msg-name { text-align:right; }
.msg-text { background:var(--surface); border:1px solid var(--border); border-radius:10px; padding:.7rem .95rem; font-size:.85rem; color:var(--text); line-height:1.6; }
.msg-bubble.from-me .msg-text { background:rgba(88,166,255,.1); border-color:rgba(88,166,255,.2); }
.msg-time { font-size:.68rem; color:var(--muted); margin-top:.25rem; font-family:var(--mono); }
.msg-bubble.from-me .msg-time { text-align:right; }

.reply-box { background:var(--surface); border:1px solid var(--border); border-radius:var(--radius); padding:1.1rem 1.25rem; }
.reply-box h4 { font-family:var(--serif); font-size:.9rem; font-weight:700; margin-bottom:.85rem; color:var(--text); display:flex; align-items:center; gap:.4rem; }
.reply-box h4 i { color:var(--accent); }
.reply-box textarea { width:100%; background:var(--surface2); border:1px solid var(--border); border-radius:8px; padding:.6rem .85rem; color:var(--text); font-size:.86rem; font-family:var(--sans); outline:none; resize:vertical; min-height:80px; transition:border-color .2s; }
.reply-box textarea:focus { border-color:var(--accent); }
.btn-reply { display:inline-flex; align-items:center; gap:.4rem; padding:.5rem 1.2rem; border-radius:8px; border:none; background:var(--accent); color:#0d1117; font-size:.86rem; font-weight:700; cursor:pointer; transition:filter .18s; margin-top:.6rem; }
.btn-reply:hover { filter:brightness(1.12); }
.btn-back-tickets { display:inline-flex; align-items:center; gap:.4rem; padding:.42rem .9rem; border-radius:8px; border:1px solid var(--border); background:transparent; color:var(--muted); font-size:.8rem; font-weight:600; text-decoration:none; transition:all .18s; }
.btn-back-tickets:hover { border-color:var(--accent); color:var(--accent); }

/* ── Empty state ── */
.empty-state { text-align:center; padding:3.5rem 2rem; color:var(--muted); }
.empty-state i { font-size:2.8rem; display:block; margin-bottom:1rem; color:var(--border); }
.empty-state h5 { font-family:var(--serif); color:var(--text); margin-bottom:.4rem; }

@media (max-width:600px) {
    .page-shell { padding:1.25rem .75rem 4rem; }
    .page-header h1 { font-size:1.3rem; }
    .guides-grid { grid-template-columns:1fr; }
    .msg-content { max-width:90%; }
}
</style>

<div class="page-shell">

    <!-- Page header -->
    <div class="page-header">
        <div>
            <h1><i class="bi bi-question-circle-fill" style="color:var(--accent);margin-right:.4rem"></i>Help &amp; Support</h1>
            <div class="sub">Find answers, guides, or contact your lecturer directly</div>
        </div>
        <a href="dashboard.php" class="btn-back"><i class="bi bi-arrow-left"></i> Dashboard</a>
    </div>

    <?php if ($success): ?>
    <div class="alert alert-success"><i class="bi bi-check-circle-fill"></i> <?= $success ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="alert alert-danger"><i class="bi bi-exclamation-triangle-fill"></i> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- ── Tab navigation ── -->
    <?php if (!$open_ticket): ?>
    <div class="tab-nav">
        <a href="?tab=faq"     class="tab-btn <?= $active_tab==='faq'     ? 'active':'' ?>"><i class="bi bi-patch-question-fill"></i> FAQ</a>
        <a href="?tab=guides"  class="tab-btn <?= $active_tab==='guides'  ? 'active':'' ?>"><i class="bi bi-book-fill"></i> How-To Guides</a>
        <a href="?tab=contact" class="tab-btn <?= $active_tab==='contact' ? 'active':'' ?>"><i class="bi bi-envelope-fill"></i> Contact Lecturer</a>
        <a href="?tab=tickets" class="tab-btn <?= $active_tab==='tickets' ? 'active':'' ?>">
            <i class="bi bi-ticket-perforated-fill"></i> My Tickets
            <?php if (count($tickets) > 0): ?>
            <span class="tab-badge"><?= count($tickets) ?></span>
            <?php endif; ?>
        </a>
    </div>
    <?php endif; ?>

    <!-- ══════════════════════════════════════
         FAQ TAB
    ══════════════════════════════════════ -->
    <?php if ($active_tab === 'faq' && !$open_ticket): ?>

    <div class="faq-search">
        <i class="bi bi-search"></i>
        <input type="text" id="faqSearch" placeholder="Search questions…" autocomplete="off">
    </div>

    <?php
    $faqs = [
        'Exams' => [
            ['q'=>'How do I start an exam?',
             'a'=>'Go to <strong>Take Exams</strong> in the sidebar. Click <strong>Start Exam</strong> next to any available exam. Make sure you have a stable internet connection before starting.'],
            ['q'=>'Can I pause an exam and continue later?',
             'a'=>'No. Once an exam is started, the timer runs continuously. If you close the browser, the timer keeps running. Always ensure you have enough time before starting.'],
            ['q'=>'What happens if my internet cuts out during an exam?',
             'a'=>'Your answers are saved automatically as you select them. When you reconnect, you can continue from where you left off — but the timer will have continued running.'],
            ['q'=>'How are my exam scores calculated?',
             'a'=>'Your score is calculated as: <code>(Correct Answers ÷ Total Questions) × 100</code>. Wrong and skipped answers do not add negative marks.'],
            ['q'=>'What is the pass mark?',
             'a'=>'The standard pass mark is <strong>50%</strong>. Grades are: A (80%+), B (70–79%), C (60–69%), D (50–59%), F (below 50%).'],
        ],
        'Courses' => [
            ['q'=>'How do I enroll in a course?',
             'a'=>'From your dashboard, enter the course enrollment code provided by your lecturer and click <strong>Enroll</strong>. The course will then appear in <strong>My Courses</strong>.'],
            ['q'=>'Can I unenroll from a course?',
             'a'=>'You cannot unenroll yourself. Contact your lecturer or system administrator if you need to be removed from a course.'],
            ['q'=>'Why can\'t I see any exams in my course?',
             'a'=>'Exams are only visible once your lecturer publishes them. If you see no exams, the lecturer may not have published any yet — contact them directly.'],
        ],
        'Results' => [
            ['q'=>'Where can I view my exam results?',
             'a'=>'Go to <strong>My Results</strong> in the sidebar. You\'ll see all completed exams with scores, grades, and a breakdown of correct, wrong, and skipped answers.'],
            ['q'=>'Can I retake an exam?',
             'a'=>'Only if your lecturer enables retakes for that exam. Check with your lecturer if you need to retake an assessment.'],
            ['q'=>'My result seems incorrect — what should I do?',
             'a'=>'Use the <strong>Contact Lecturer</strong> tab on this page to raise the issue directly with your lecturer. Describe the exam and the discrepancy clearly.'],
        ],
        'Account' => [
            ['q'=>'How do I change my password?',
             'a'=>'Click your name in the top-right corner of the navbar and select <strong>Change Password</strong>. You\'ll need your current password to set a new one.'],
            ['q'=>'How do I update my profile picture?',
             'a'=>'Go to <strong>Profile</strong> from the navbar dropdown. Click <strong>Upload Photo</strong> and select an image from your device.'],
            ['q'=>'I forgot my password — what do I do?',
             'a'=>'Click <strong>Forgot Password</strong> on the login page and enter your registered email address. A reset link will be sent to your email.'],
        ],
    ];
    foreach ($faqs as $cat => $items):
    ?>
    <div class="faq-category" data-cat="<?= strtolower($cat) ?>">
        <div class="faq-cat-title">
            <?php
            $cat_icons = ['Exams'=>'bi-pencil-square','Courses'=>'bi-journal-bookmark','Results'=>'bi-bar-chart-fill','Account'=>'bi-person-fill'];
            ?>
            <i class="bi <?= $cat_icons[$cat] ?? 'bi-folder' ?>"></i> <?= $cat ?>
        </div>
        <?php foreach ($items as $idx => $faq): ?>
        <div class="faq-item" data-q="<?= strtolower(htmlspecialchars($faq['q'])) ?>">
            <div class="faq-q" onclick="toggleFaq(this)">
                <span class="faq-q-text"><?= htmlspecialchars($faq['q']) ?></span>
                <i class="bi bi-chevron-down faq-chevron"></i>
            </div>
            <div class="faq-a"><?= $faq['a'] ?></div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>

    <?php endif; ?>

    <!-- ══════════════════════════════════════
         HOW-TO GUIDES TAB
    ══════════════════════════════════════ -->
    <?php if ($active_tab === 'guides' && !$open_ticket): ?>

    <div class="guides-grid">
        <?php
        $guides = [
            ['icon'=>'bi-pencil-square','color'=>'rgba(88,166,255,.15)','icon_color'=>'var(--accent)',
             'title'=>'How to Take an Exam',
             'desc' =>'Step-by-step guide to starting and completing an online exam.',
             'steps'=>['Go to Take Exams in the sidebar','Find your exam and click Start Exam','Read each question carefully and select your answer','Use Next / Previous to navigate between questions','Click Submit Exam when finished — you cannot undo this']],

            ['icon'=>'bi-journal-bookmark','color'=>'rgba(63,185,80,.15)','icon_color'=>'var(--green)',
             'title'=>'Enrolling in a Course',
             'desc' =>'How to join a course using your enrollment code.',
             'steps'=>['Ask your lecturer for the course enrollment code','On your Dashboard, find the Enroll in Course section','Enter the code exactly as given and click Enroll','The course will appear in My Courses immediately']],

            ['icon'=>'bi-bar-chart-fill','color'=>'rgba(210,153,34,.15)','icon_color'=>'var(--amber)',
             'title'=>'Viewing Your Results',
             'desc' =>'How to find and understand your exam scores and grades.',
             'steps'=>['Click My Results in the sidebar','Find the exam you want to review','Your score, grade, and breakdown are shown on each row','Click View to see which questions you got right or wrong']],

            ['icon'=>'bi-bell-fill','color'=>'rgba(188,140,255,.15)','icon_color'=>'var(--purple)',
             'title'=>'Managing Notifications',
             'desc' =>'How to stay updated with announcements from your lecturers.',
             'steps'=>['Click the bell icon in the top navbar to see recent alerts','Click View All to open the full notifications page','Use the filter tabs to sort by Info, Success, Warning, or Danger','New notifications show a red badge on the bell icon']],

            ['icon'=>'bi-person-fill','color'=>'rgba(248,81,73,.15)','icon_color'=>'var(--red)',
             'title'=>'Updating Your Profile',
             'desc' =>'How to change your name, password, and profile picture.',
             'steps'=>['Click your name in the top-right navbar dropdown','Select Profile to update your name or upload a photo','Select Change Password to set a new password','Always click Save after making any changes']],

            ['icon'=>'bi-ticket-perforated-fill','color'=>'rgba(63,185,80,.15)','icon_color'=>'var(--green)',
             'title'=>'Raising a Support Ticket',
             'desc' =>'How to contact your lecturer when you have a problem.',
             'steps'=>['Go to Help & Support → Contact Lecturer tab','Select the lecturer you want to contact','Enter a clear subject and describe your issue in the message','Click Send Message — your lecturer will reply in the Tickets tab']],
        ];
        foreach ($guides as $i => $g):
        ?>
        <div class="guide-card" id="guide<?= $i ?>" style="animation-delay:<?= $i*0.05 ?>s">
            <div class="guide-icon" style="background:<?= $g['color'] ?>;color:<?= $g['icon_color'] ?>">
                <i class="bi <?= $g['icon'] ?>"></i>
            </div>
            <div class="guide-title"><?= $g['title'] ?></div>
            <div class="guide-desc"><?= $g['desc'] ?></div>
            <div class="guide-steps">
                <ol class="step-list">
                    <?php foreach ($g['steps'] as $si => $step): ?>
                    <li>
                        <span class="step-num"><?= $si+1 ?></span>
                        <span><?= $step ?></span>
                    </li>
                    <?php endforeach; ?>
                </ol>
            </div>
            <button class="guide-toggle" onclick="toggleGuide(<?= $i ?>)">
                <i class="bi bi-chevron-down" id="gchev<?= $i ?>"></i>
                <span id="gtxt<?= $i ?>">Show steps</span>
            </button>
        </div>
        <?php endforeach; ?>
    </div>

    <?php endif; ?>

    <!-- ══════════════════════════════════════
         CONTACT FORM TAB
    ══════════════════════════════════════ -->
    <?php if ($active_tab === 'contact' && !$open_ticket): ?>

    <div class="form-card">
        <h2><i class="bi bi-envelope-fill"></i> Send a Message to Your Lecturer</h2>
        <form method="POST">
            <input type="hidden" name="action" value="new_ticket">

            <div class="form-group">
                <label for="lecturer_id">Lecturer</label>
                <select name="lecturer_id" id="lecturer_id" required>
                    <option value="">— Select a lecturer —</option>
                    <?php foreach ($lecturers as $l): ?>
                    <option value="<?= (int)$l['id'] ?>"
                        <?= (int)($_POST['lecturer_id'] ?? 0) === (int)$l['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($l['name']) ?>
                        <?= !empty($l['department']) ? '(' . htmlspecialchars($l['department']) . ')' : '' ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="subject">Subject</label>
                <input type="text" name="subject" id="subject"
                       placeholder="e.g. Question about Exam 2 result"
                       maxlength="200"
                       value="<?= htmlspecialchars($_POST['subject'] ?? '') ?>"
                       required>
            </div>

            <div class="form-group">
                <label for="message">Message</label>
                <textarea name="message" id="message"
                          placeholder="Describe your issue or question in detail…"
                          maxlength="2000"
                          required><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
            </div>

            <button type="submit" class="btn-submit">
                <i class="bi bi-send-fill"></i> Send Message
            </button>
        </form>
    </div>

    <div style="background:var(--surface2);border:1px solid var(--border);border-radius:10px;padding:1rem 1.25rem;">
        <p style="font-size:.82rem;color:var(--muted);display:flex;align-items:flex-start;gap:.5rem;margin:0;line-height:1.6">
            <i class="bi bi-info-circle-fill" style="color:var(--accent);margin-top:2px;flex-shrink:0"></i>
            Your message will be sent as a support ticket. You can track replies under the <strong style="color:var(--text)">My Tickets</strong> tab. Lecturers typically respond within 24–48 hours.
        </p>
    </div>

    <?php endif; ?>

    <!-- ══════════════════════════════════════
         TICKETS LIST TAB
    ══════════════════════════════════════ -->
    <?php if ($active_tab === 'tickets' && !$open_ticket): ?>

    <?php if (empty($tickets)): ?>
    <div class="empty-state">
        <i class="bi bi-ticket-perforated"></i>
        <h5>No Tickets Yet</h5>
        <p>You haven't submitted any support requests. Use the <strong>Contact Lecturer</strong> tab to get help.</p>
    </div>
    <?php else: ?>
    <div class="ticket-list">
        <?php foreach ($tickets as $t): ?>
        <a href="?ticket=<?= (int)$t['id'] ?>" class="ticket-row" style="color:inherit">
            <div class="ticket-left">
                <div class="ticket-subject"><?= htmlspecialchars($t['subject']) ?></div>
                <div class="ticket-meta">
                    <span><i class="bi bi-person-fill"></i> <?= htmlspecialchars($t['lecturer_name'] ?? 'N/A') ?></span>
                    <span><i class="bi bi-clock"></i> <?= date('d M Y, H:i', strtotime($t['created_at'])) ?></span>
                </div>
            </div>
            <div class="ticket-right">
                <span class="reply-count">
                    <i class="bi bi-chat-dots-fill"></i> <?= (int)$t['reply_count'] ?>
                </span>
                <?php
                $status_icons = ['open'=>'bi-circle-fill','in_progress'=>'bi-arrow-repeat','closed'=>'bi-check-circle-fill'];
                $status_labels = ['open'=>'Open','in_progress'=>'In Progress','closed'=>'Closed'];
                $st = $t['status'];
                ?>
                <span class="status-badge <?= $st ?>">
                    <i class="bi <?= $status_icons[$st] ?? 'bi-circle' ?>"></i>
                    <?= $status_labels[$st] ?? ucfirst($st) ?>
                </span>
                <span class="btn-view-ticket">
                    <i class="bi bi-eye"></i> View
                </span>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php endif; ?>

    <!-- ══════════════════════════════════════
         TICKET THREAD VIEW
    ══════════════════════════════════════ -->
    <?php if ($open_ticket): ?>

    <a href="?tab=tickets" class="btn-back-tickets" style="margin-bottom:1.25rem;display:inline-flex">
        <i class="bi bi-arrow-left"></i> Back to My Tickets
    </a>

    <div class="thread-header">
        <div>
            <div class="thread-subject"><?= htmlspecialchars($open_ticket['subject']) ?></div>
            <div class="thread-meta">
                <span><i class="bi bi-person-fill"></i> To: <?= htmlspecialchars($open_ticket['lecturer_name'] ?? 'N/A') ?></span>
                <span><i class="bi bi-clock"></i> <?= date('d M Y, H:i', strtotime($open_ticket['created_at'])) ?></span>
            </div>
        </div>
        <?php
        $st = $open_ticket['status'];
        $status_icons  = ['open'=>'bi-circle-fill','in_progress'=>'bi-arrow-repeat','closed'=>'bi-check-circle-fill'];
        $status_labels = ['open'=>'Open','in_progress'=>'In Progress','closed'=>'Closed'];
        ?>
        <span class="status-badge <?= $st ?>">
            <i class="bi <?= $status_icons[$st] ?? 'bi-circle' ?>"></i>
            <?= $status_labels[$st] ?? ucfirst($st) ?>
        </span>
    </div>

    <!-- Messages -->
    <div class="thread-messages">
        <?php foreach ($ticket_replies as $msg):
            $from_me = ($msg['sender_role'] === 'student');
        ?>
        <div class="msg-bubble <?= $from_me ? 'from-me' : 'from-them' ?>">
            <div class="msg-avatar">
                <?= $from_me
                    ? '<i class="bi bi-person-fill"></i>'
                    : '<i class="bi bi-person-badge-fill"></i>' ?>
            </div>
            <div class="msg-content">
                <div class="msg-name">
                    <?= htmlspecialchars($msg['sender_name'] ?? ($from_me ? 'You' : 'Lecturer')) ?>
                    &middot; <?= ucfirst($msg['sender_role']) ?>
                </div>
                <div class="msg-text"><?= nl2br(htmlspecialchars($msg['message'])) ?></div>
                <div class="msg-time"><?= date('d M Y, H:i', strtotime($msg['created_at'])) ?></div>
            </div>
        </div>
        <?php endforeach; ?>

        <?php if (empty($ticket_replies)): ?>
        <div class="empty-state" style="padding:2rem">
            <i class="bi bi-chat-dots"></i>
            <p>No messages yet.</p>
        </div>
        <?php endif; ?>
    </div>

    <!-- Reply box (only if not closed) -->
    <?php if ($open_ticket['status'] !== 'closed'): ?>
    <div class="reply-box">
        <h4><i class="bi bi-reply-fill"></i> Send a Reply</h4>
        <form method="POST">
            <input type="hidden" name="action"    value="reply">
            <input type="hidden" name="ticket_id" value="<?= (int)$open_ticket['id'] ?>">
            <textarea name="reply_message"
                      placeholder="Type your reply here…"
                      maxlength="2000" required></textarea>
            <button type="submit" class="btn-reply">
                <i class="bi bi-send-fill"></i> Send Reply
            </button>
        </form>
    </div>
    <?php else: ?>
    <div style="text-align:center;padding:1rem;color:var(--muted);font-size:.83rem;background:var(--surface);border:1px solid var(--border);border-radius:10px">
        <i class="bi bi-lock-fill"></i> This ticket is closed. Open a new ticket if you need further help.
    </div>
    <?php endif; ?>

    <?php endif; ?>

</div><!-- /page-shell -->

<script>
// ── FAQ toggle ────────────────────────────────────────────────────
function toggleFaq(el) {
    const item = el.closest('.faq-item');
    const wasOpen = item.classList.contains('open');
    document.querySelectorAll('.faq-item.open').forEach(i => i.classList.remove('open'));
    if (!wasOpen) item.classList.add('open');
}

// ── FAQ search ────────────────────────────────────────────────────
const faqSearch = document.getElementById('faqSearch');
if (faqSearch) {
    faqSearch.addEventListener('input', function () {
        const q = this.value.toLowerCase().trim();
        document.querySelectorAll('.faq-item').forEach(item => {
            const match = !q || item.dataset.q.includes(q);
            item.style.display = match ? '' : 'none';
        });
        document.querySelectorAll('.faq-category').forEach(cat => {
            const visible = [...cat.querySelectorAll('.faq-item')].some(i => i.style.display !== 'none');
            cat.style.display = visible ? '' : 'none';
        });
    });
}

// ── Guide toggle ──────────────────────────────────────────────────
function toggleGuide(i) {
    const card  = document.getElementById('guide' + i);
    const chev  = document.getElementById('gchev' + i);
    const txt   = document.getElementById('gtxt'  + i);
    const open  = card.classList.toggle('expanded');
    chev.style.transform = open ? 'rotate(180deg)' : '';
    txt.textContent = open ? 'Hide steps' : 'Show steps';
}

// ── Auto-scroll thread to bottom ─────────────────────────────────
const thread = document.querySelector('.thread-messages');
if (thread) thread.scrollTop = thread.scrollHeight;
</script>

<?php include "../includes/footer.php"; ?>