<?php
session_start();
date_default_timezone_set('Africa/Accra');
require_once "../config/db.php";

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

// Fetch all published exams for courses the student is enrolled in
$stmt = $conn->prepare("
    SELECT
        e.id,
        e.title,
        e.exam_date,
        e.duration,
        e.status,
        e.result_published,
        c.course_name,
        c.id AS course_id,
        -- Count completed attempts by student
        COALESCE((
            SELECT COUNT(*) 
            FROM exam_attempts ea 
            WHERE ea.exam_id = e.id 
              AND ea.student_id = ?
              AND ea.status = 'completed'
        ), 0) AS attempt_count,
        -- Get last attempt ID
        COALESCE((
            SELECT ea2.id
            FROM exam_attempts ea2
            WHERE ea2.exam_id = e.id 
              AND ea2.student_id = ?
              AND ea2.status = 'completed'
            ORDER BY ea2.id DESC
            LIMIT 1
        ), 0) AS attempt_id
    FROM exams e
    JOIN courses c ON e.course_id = c.id
    JOIN course_enrollments ce ON ce.course_id = c.id
    WHERE ce.student_id = ?
      AND e.status = 'published'
    ORDER BY e.exam_date ASC
");
$stmt->bind_param("iii", $student_id, $student_id, $student_id);
$stmt->execute();
$result = $stmt->get_result();

$now = new DateTime('now');
$exams_list = [];

while ($row = $result->fetch_assoc()) {
    $exam_dt = DateTime::createFromFormat('Y-m-d H:i:s', $row['exam_date']) ?: new DateTime($row['exam_date']);
    $end_dt = clone $exam_dt;
    $end_dt->modify('+' . (int)$row['duration'] . ' minutes');

    $attempted = (int)$row['attempt_count'] > 0;

    // Determine state logic
    if ($attempted) {
        $state = 'attempted';
    } elseif ($now < $exam_dt) {
        $state = 'upcoming';
    } elseif ($now >= $exam_dt && $now <= $end_dt) {
        $state = 'ongoing';
    } else {
        $state = 'expired';
    }

    // Push processed row
    $row['state']    = $state;
    $row['exam_dt']  = $exam_dt;
    $row['end_dt']   = $end_dt;
    $exams_list[]    = $row;
}
$stmt->close();

// Count states for pills
$counts = ['ongoing' => 0, 'upcoming' => 0, 'attempted' => 0, 'expired' => 0];
foreach ($exams_list as $ex) $counts[$ex['state']]++;
include "../includes/header.php";
?>

<style>
@import url('https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700&family=DM+Sans:wght@400;500&display=swap');

:root {
    --bg:        #0d1117;
    --surface:   #161b22;
    --surface2:  #1c2330;
    --border:    #30363d;
    --text:      #e6edf3;
    --muted:     #8b949e;
    --accent:    #3fb950;
    --accent2:   #58a6ff;
    --warn:      #d29922;
    --danger:    #f85149;
    --ongoing:   #238636;
    --radius:    14px;
}

body { background: var(--bg); color: var(--text); font-family: 'DM Sans', sans-serif; min-height: 100vh; }
.page-shell { max-width: 1140px; margin: 0 auto; padding: 2.5rem 1.25rem 4rem; }

.page-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; flex-wrap: wrap; margin-bottom: 2rem; }
.page-header h1 { font-family: 'Sora', sans-serif; font-size: 1.75rem; font-weight: 700; color: var(--text); margin: 0 0 .25rem; }
.page-header p  { color: var(--muted); font-size: .9rem; margin: 0; }

.btn-back { display: inline-flex; align-items: center; gap: .4rem; padding: .5rem 1rem; border-radius: 8px; border: 1px solid var(--border); background: var(--surface); color: var(--muted); font-size: .85rem; text-decoration: none; transition: border-color .2s, color .2s; white-space: nowrap; }
.btn-back:hover { border-color: var(--accent2); color: var(--accent2); }

.summary-bar { display: flex; gap: .75rem; flex-wrap: wrap; margin-bottom: 2rem; }
.pill { display: inline-flex; align-items: center; gap: .4rem; padding: .35rem .85rem; border-radius: 20px; font-size: .8rem; font-weight: 600; border: 1px solid transparent; }
.pill-ongoing   { background: #0d2818; border-color: var(--ongoing); color: #3fb950; }
.pill-upcoming  { background: #131c2b; border-color: var(--accent2); color: var(--accent2); }
.pill-attempted { background: #1a1a2e; border-color: #7c5cfc; color: #a78bfa; }
.pill-expired   { background: #1e1212; border-color: var(--danger); color: var(--danger); }

.filter-tabs { display: flex; gap: .5rem; flex-wrap: wrap; margin-bottom: 1.75rem; }
.filter-tab { padding: .38rem .9rem; border-radius: 8px; border: 1px solid var(--border); background: transparent; color: var(--muted); font-size: .82rem; cursor: pointer; transition: all .2s; }
.filter-tab:hover, .filter-tab.active { background: var(--surface2); border-color: var(--accent2); color: var(--accent2); }

.exams-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 1.25rem; }

.exam-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; display: flex; flex-direction: column; transition: border-color .25s, transform .25s, box-shadow .25s; animation: fadeUp .4s ease both; }
.exam-card:hover { border-color: var(--accent2); transform: translateY(-3px); box-shadow: 0 8px 28px rgba(0,0,0,.45); }
@keyframes fadeUp { from{opacity:0;transform:translateY(16px)} to{opacity:1;transform:translateY(0)} }
.exam-card:nth-child(1){animation-delay:.05s} .exam-card:nth-child(2){animation-delay:.10s}
.exam-card:nth-child(3){animation-delay:.15s} .exam-card:nth-child(4){animation-delay:.20s}
.exam-card:nth-child(5){animation-delay:.25s} .exam-card:nth-child(6){animation-delay:.30s}

.card-accent-bar { height: 4px; width: 100%; }
.state-ongoing   .card-accent-bar { background: var(--accent); }
.state-upcoming  .card-accent-bar { background: var(--accent2); }
.state-attempted .card-accent-bar { background: #7c5cfc; }
.state-expired   .card-accent-bar { background: var(--border); }

.card-body { padding: 1.25rem 1.25rem 1rem; flex: 1; display: flex; flex-direction: column; gap: .6rem; }
.card-top  { display: flex; justify-content: space-between; align-items: flex-start; gap: .5rem; }
.exam-title { font-family: 'Sora', sans-serif; font-size: 1rem; font-weight: 700; color: var(--text); line-height: 1.3; margin: 0; }

.state-badge { flex-shrink: 0; padding: .22rem .65rem; border-radius: 20px; font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; }
.badge-ongoing   { background: #0d2818; color: var(--accent);  border: 1px solid var(--ongoing); }
.badge-upcoming  { background: #131c2b; color: var(--accent2); border: 1px solid var(--accent2); }
.badge-attempted { background: #1a1a2e; color: #a78bfa;        border: 1px solid #7c5cfc; }
.badge-expired   { background: #1e1212; color: var(--danger);  border: 1px solid var(--danger); }

.meta-row { display: flex; align-items: center; gap: .45rem; font-size: .83rem; color: var(--muted); }
.meta-row i { color: var(--accent2); font-size: .85rem; }
.divider { height: 1px; background: var(--border); margin: .25rem 0; }

.countdown { font-size: .78rem; color: var(--warn); font-weight: 600; display: flex; align-items: center; gap: .35rem; }

.result-notice { display: flex; align-items: center; gap: .4rem; font-size: .77rem; font-weight: 600; padding: .4rem .8rem; border-radius: 8px; margin-top: .15rem; }
.result-notice.published { background: #0d2818; color: #3fb950; border: 1px solid #238636; }
.result-notice.pending   { background: #1c1a10; color: var(--warn); border: 1px solid #6e5208; }

.card-footer-area { padding: .9rem 1.25rem 1.1rem; border-top: 1px solid var(--border); background: var(--surface2); }

.btn-take { display: flex; align-items: center; justify-content: center; gap: .45rem; width: 100%; padding: .6rem 1rem; border-radius: 9px; font-size: .88rem; font-weight: 600; border: none; cursor: pointer; text-decoration: none; transition: filter .2s, transform .15s; }
.btn-take:hover  { filter: brightness(1.12); transform: scale(1.01); }
.btn-take:active { transform: scale(.98); }
.btn-go        { background: var(--accent);  color: #0d1117; }
.btn-upcoming  { background: var(--surface); color: var(--accent2); border: 1px solid var(--accent2); cursor: not-allowed; }
.btn-upcoming:hover { filter: none; transform: none; }
.btn-done      { background: var(--surface); color: #a78bfa; border: 1px solid #7c5cfc; }
.btn-done-lock { background: var(--surface); color: var(--muted); border: 1px solid var(--border); cursor: default; }
.btn-done-lock:hover { filter: none; transform: none; }
.btn-expired   { background: var(--surface); color: var(--muted); border: 1px solid var(--border); cursor: not-allowed; }
.btn-expired:hover { filter: none; transform: none; }

.empty-box { text-align: center; padding: 4rem 2rem; color: var(--muted); grid-column: 1 / -1; }
.empty-box i  { font-size: 3rem; display: block; margin-bottom: 1rem; color: var(--border); }
.empty-box h5 { color: var(--text); font-family: 'Sora', sans-serif; }

.live-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: var(--accent); animation: pulse 1.4s ease-in-out infinite; flex-shrink: 0; }
@keyframes pulse { 0%,100%{opacity:1;transform:scale(1)} 50%{opacity:.5;transform:scale(1.5)} }

@media (max-width: 600px) {
    .page-shell { padding: 1.5rem .75rem 4rem; }
    .page-header h1 { font-size: 1.4rem; }
}
</style>

<div class="page-shell">

    <div class="page-header">
        <div>
            <h1><i class="bi bi-journal-text me-2" style="color:var(--accent2)"></i>Available Exams</h1>
            <p>Your enrolled courses &mdash; published exams only</p>
        </div>
        <a href="dashboard.php" class="btn-back"><i class="bi bi-arrow-left"></i> Dashboard</a>
    </div>

    <div class="summary-bar">
        <?php if ($counts['ongoing']):   ?><span class="pill pill-ongoing"><span class="live-dot"></span> <?= $counts['ongoing'] ?> Live Now</span><?php endif; ?>
        <?php if ($counts['upcoming']):  ?><span class="pill pill-upcoming"><i class="bi bi-clock"></i> <?= $counts['upcoming'] ?> Upcoming</span><?php endif; ?>
        <?php if ($counts['attempted']): ?><span class="pill pill-attempted"><i class="bi bi-check-circle"></i> <?= $counts['attempted'] ?> Completed</span><?php endif; ?>
        <?php if ($counts['expired']):   ?><span class="pill pill-expired"><i class="bi bi-x-circle"></i> <?= $counts['expired'] ?> Missed</span><?php endif; ?>
        <?php if (!array_sum($counts)):  ?><span class="pill" style="border-color:var(--border);color:var(--muted)">No exams found</span><?php endif; ?>
    </div>

    <?php if (!empty($exams_list)): ?>
    <div class="filter-tabs" id="filterTabs">
        <button class="filter-tab active" data-filter="all">All</button>
        <?php if ($counts['ongoing']):   ?><button class="filter-tab" data-filter="ongoing">Live Now</button><?php endif; ?>
        <?php if ($counts['upcoming']):  ?><button class="filter-tab" data-filter="upcoming">Upcoming</button><?php endif; ?>
        <?php if ($counts['attempted']): ?><button class="filter-tab" data-filter="attempted">Completed</button><?php endif; ?>
        <?php if ($counts['expired']):   ?><button class="filter-tab" data-filter="expired">Missed</button><?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="exams-grid" id="examGrid">

        <?php if (empty($exams_list)): ?>
        <div class="empty-box">
            <i class="bi bi-inbox"></i>
            <h5>No Published Exams</h5>
            <p>Check back later or contact your lecturer.</p>
        </div>

        <?php else: ?>
        <?php foreach ($exams_list as $e):
            $state      = $e['state'];
            $exam_dt    = $e['exam_dt'];
            $end_dt     = $e['end_dt'];
            $date_str   = $exam_dt->format('d M Y, H:i');
            $end_str    = $end_dt->format('H:i');
            $attempt_id = (int)($e['attempt_id'] ?? 0);
            $published  = (int)($e['result_published'] ?? 0);

            $badge_cls = match($state) {
                'ongoing'   => 'badge-ongoing',
                'upcoming'  => 'badge-upcoming',
                'attempted' => 'badge-attempted',
                default     => 'badge-expired',
            };
            $badge_lbl = match($state) {
                'ongoing'   => '&#x25CF; Live',
                'upcoming'  => 'Upcoming',
                'attempted' => '&#x2714; Done',
                default     => 'Missed',
            };
        ?>
<div class="exam-card state-<?= $state ?>" data-state="<?= $state ?>" data-id="<?= (int)$e['id'] ?>">
                <div class="card-accent-bar"></div>
            <div class="card-body">
                <div class="card-top">
                    <h5 class="exam-title"><?= htmlspecialchars($e['title']) ?></h5>
                    <span class="state-badge <?= $badge_cls ?>"><?= $badge_lbl ?></span>
                </div>
                <div class="meta-row"><i class="bi bi-book"></i> <?= htmlspecialchars($e['course_name']) ?></div>
                <div class="meta-row"><i class="bi bi-calendar3"></i> <?= $date_str ?> &ndash; <?= $end_str ?></div>
                <div class="meta-row"><i class="bi bi-stopwatch"></i> <?= (int)$e['duration'] ?> minutes</div>

                <?php if ($state === 'upcoming'): ?>
                <div class="divider"></div>
                <div class="countdown" id="cd-<?= $e['id'] ?>">
                    <i class="bi bi-hourglass-split"></i><span>Calculating...</span>
                </div>
                <?php endif; ?>

                <?php if ($state === 'ongoing'): ?>
                <div class="divider"></div>
                <div class="countdown" style="color:var(--accent)">
                    <span class="live-dot"></span> Exam is live &mdash; ends at <?= $end_str ?>
                </div>
                <?php endif; ?>

                <?php if ($state === 'attempted'): ?>
                <div class="divider"></div>
                <?php if ($published): ?>
                <div class="result-notice published">
                    <i class="bi bi-check-circle-fill"></i> Result published &mdash; you can view it
                </div>
                <?php else: ?>
                <div class="result-notice pending">
                    <i class="bi bi-lock-fill"></i> Result pending &mdash; lecturer hasn't published yet
                </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="card-footer-area">
                <?php if ($state === 'ongoing'): ?>
                    <a href="take_exams.php?exam_id=<?= (int)$e['id'] ?>" class="btn-take btn-go">
                        <i class="bi bi-pencil-square"></i> Start Exam
                    </a>

                <?php elseif ($state === 'upcoming'): ?>
                    <span class="btn-take btn-upcoming">
                        <i class="bi bi-lock"></i> Not Open Yet
                    </span>

                <?php elseif ($state === 'attempted'): ?>
                    <?php if ($published && $attempt_id): ?>
                        <a href="view_result_detail.php?attempt_id=<?= $attempt_id ?>" class="btn-take btn-done">
                            <i class="bi bi-bar-chart-line"></i> View My Result
                        </a>
                    <?php else: ?>
                        <a href="view_result.php?attempt_id=<?= $attempt_id ?>" class="btn-take btn-done-lock">
                            <i class="bi bi-eye"></i> View Score
                        </a>
                    <?php endif; ?>

                <?php else: ?>
                    <span class="btn-take btn-expired">
                        <i class="bi bi-slash-circle"></i> Closed
                    </span>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>

    </div>
</div>
<script>
// Pass server time from PHP to avoid client clock issues
const serverTime = <?= time() ?>;

const examTimes = <?php
    $times = [];
    foreach ($exams_list as $ex) {
        if ($ex['state'] === 'upcoming') {
            $times[$ex['id']] = $ex['exam_dt']->getTimestamp();
        }
    }
    echo json_encode($times);
?>;

// Compute client offset
let clientOffset = Math.floor(Date.now()/1000) - serverTime;

function fmtDiff(secs) {
    if (secs <= 0) return "Starting now...";
    const d = Math.floor(secs / 86400);
    const h = Math.floor((secs % 86400) / 3600);
    const m = Math.floor((secs % 3600) / 60);
    const s = secs % 60;
    if (d > 0) return `${d}d ${h}h ${m}m`;
    if (h > 0) return `${h}h ${m}m ${s}s`;
    return `${m}m ${s}s`;
}

function tick() {
    const now = Math.floor(Date.now() / 1000) - clientOffset;

    Object.entries(examTimes).forEach(([id, ts]) => {
        const el   = document.getElementById(`cd-${id}`);
        const card = document.querySelector(`.exam-card[data-state="upcoming"][data-id="${id}"]`);
        if (!el) return;

        const diff = ts - now;
        const span = el.querySelector('span');

        if (diff <= 0 && card) {
            // Switch state automatically
            card.dataset.state = 'ongoing';
            card.classList.remove('state-upcoming');
            card.classList.add('state-ongoing');

            const badge = card.querySelector('.state-badge');
            badge.className = 'state-badge badge-ongoing';
            badge.innerHTML = '&#x25CF; Live';

            const footer = card.querySelector('.card-footer-area');
            footer.innerHTML = `<a href="take_exams.php?exam_id=${id}" class="btn-take btn-go">
                                    <i class="bi bi-pencil-square"></i> Start Exam
                                </a>`;

            // Remove countdown
            el.remove();
            return;
        }

        if (span) span.textContent = diff > 0 ? `Starts in ${fmtDiff(diff)}` : 'Starting now...';
    });
}

// Initial tick and interval
tick();
setInterval(tick, 1000);

// Filter tabs
document.querySelectorAll('.filter-tab').forEach(tab => {
    tab.addEventListener('click', () => {
        document.querySelectorAll('.filter-tab').forEach(t => t.classList.remove('active'));
        tab.classList.add('active');
        const filter = tab.dataset.filter;
        document.querySelectorAll('.exam-card').forEach(card => {
            card.style.display = (filter === 'all' || card.dataset.state === filter) ? '' : 'none';
        });
    });
});
</script>

<?php include "../includes/footer.php"; ?>