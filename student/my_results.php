<?php
session_start();
date_default_timezone_set('Africa/Accra');

// ── Auth guard ────────────────────────────────────────────────────
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit();
}

$student_id = (int)($_SESSION['user_id'] ?? 0);
$username   = htmlspecialchars($_SESSION['name'] ?? $_SESSION['username'] ?? 'Student');

if (!$student_id) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit();
}

require_once "../config/db.php";

// ── Fetch all completed attempts ──────────────────────────────────
$stmt = $conn->prepare("
    SELECT
        a.id              AS attempt_id,
        a.exam_id,
        a.score,
        a.correct_answers,
        a.wrong_answers,
        a.skipped_answers,
        a.total_questions,
        a.end_time,
        e.title           AS exam_title,
        e.result_published,
        c.course_name
    FROM exam_attempts a
    JOIN exams e   ON e.id = a.exam_id
    JOIN courses c ON c.id = e.course_id
    WHERE a.student_id = ? AND a.status = 'completed'
    ORDER BY a.end_time DESC
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$results = $stmt->get_result();
$stmt->close();

// ── Aggregate stats ───────────────────────────────────────────────
$stmt = $conn->prepare("
    SELECT
        COUNT(*)                                     AS total,
        ROUND(AVG(score), 1)                         AS avg_score,
        MAX(score)                                   AS best_score,
        SUM(CASE WHEN score >= 50 THEN 1 ELSE 0 END) AS passed
    FROM exam_attempts
    WHERE student_id = ? AND status = 'completed'
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();
$stmt->close();

$total_exams = (int)($stats['total']     ?? 0);
$avg_score   =      $stats['avg_score']  ?? 0;
$best_score  =      $stats['best_score'] ?? 0;
$passed      = (int)($stats['passed']    ?? 0);
$pass_rate   = $total_exams > 0 ? round(($passed / $total_exams) * 100) : 0;

function grade_label(float $s): string {
    if ($s >= 80) return 'A';
    if ($s >= 70) return 'B';
    if ($s >= 60) return 'C';
    if ($s >= 50) return 'D';
    return 'F';
}

include "../includes/header.php";
?>

<style>
@import url('https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700&family=DM+Mono:wght@400;500&family=DM+Sans:wght@400;500;600&display=swap');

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
.page-shell { max-width: 1100px; margin: 0 auto; padding: 2.5rem 1.25rem 5rem; }

.page-header { display: flex; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; gap: 1rem; margin-bottom: 2rem; }
.page-header h1 { font-family: var(--serif); font-size: 1.55rem; font-weight: 700; color: var(--text); margin-bottom: .2rem; }
.page-header .sub { font-size: .83rem; color: var(--muted); }
.btn-back { display: inline-flex; align-items: center; gap: .4rem; padding: .48rem 1rem; border-radius: 8px; border: 1px solid var(--border); background: var(--surface); color: var(--muted); font-size: .83rem; font-weight: 600; text-decoration: none; transition: all .18s; }
.btn-back:hover { border-color: var(--accent); color: var(--accent); }

/* ── Flash banners ── */
.msg-banner {
    display: flex; align-items: flex-start; gap: .75rem;
    border-radius: 12px; padding: 1rem 1.25rem;
    font-size: .87rem; margin-bottom: 1.75rem;
    border: 1px solid; line-height: 1.55;
}
.msg-banner i { font-size: 1.1rem; flex-shrink: 0; margin-top: .1rem; }
.msg-success { background: #0d2818; border-color: #238636; color: #3fb950; }
.msg-warning { background: #1c1a10; border-color: #6e5208; color: var(--amber); }
.msg-info    { background: #131c2b; border-color: #1d3050; color: var(--accent); }

/* wait notice inside banner */
.wait-notice {
    display: flex; align-items: center; gap: .5rem;
    margin-top: .6rem; padding: .5rem .85rem;
    background: #1c1a10; border: 1px solid #6e5208;
    border-radius: 8px; font-size: .81rem;
    color: var(--amber); font-weight: 600;
}

/* stat cards */
.stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: .85rem; margin-bottom: 2rem; }
.stat-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 1rem 1.1rem; animation: fadeUp .4s ease both; }
@keyframes fadeUp { from{opacity:0;transform:translateY(12px)} to{opacity:1;transform:translateY(0)} }
.stat-card:nth-child(1){animation-delay:.05s} .stat-card:nth-child(2){animation-delay:.10s}
.stat-card:nth-child(3){animation-delay:.15s} .stat-card:nth-child(4){animation-delay:.20s}
.s-label { font-size: .7rem; text-transform: uppercase; letter-spacing: .08em; font-weight: 700; color: var(--muted); margin-bottom: .3rem; }
.s-val   { font-family: var(--mono); font-size: 1.5rem; font-weight: 700; }

/* toolbar */
.toolbar { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: .75rem; margin-bottom: 1.1rem; }
.search-box { position: relative; flex: 1; min-width: 180px; max-width: 300px; }
.search-box i { position: absolute; left: .7rem; top: 50%; transform: translateY(-50%); color: var(--muted); font-size: .82rem; pointer-events: none; }
.search-box input { width: 100%; background: var(--surface); border: 1px solid var(--border); border-radius: 8px; padding: .48rem .8rem .48rem 2rem; color: var(--text); font-size: .83rem; font-family: var(--sans); outline: none; transition: border-color .2s; }
.search-box input::placeholder { color: var(--muted); }
.search-box input:focus { border-color: var(--accent); }
.filter-tabs { display: flex; gap: .4rem; flex-wrap: wrap; }
.ftab { padding: .35rem .85rem; border-radius: 20px; border: 1.5px solid var(--border); background: transparent; color: var(--muted); font-size: .79rem; font-weight: 600; cursor: pointer; transition: all .18s; }
.ftab.active, .ftab:hover                { background: var(--text);  border-color: var(--text);  color: var(--bg); }
.ftab.f-pass.active, .ftab.f-pass:hover { background: var(--green); border-color: var(--green); color: #fff; }
.ftab.f-fail.active, .ftab.f-fail:hover { background: var(--red);   border-color: var(--red);   color: #fff; }
.result-count { font-size: .82rem; color: var(--muted); white-space: nowrap; }

/* table */
.table-wrap { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: .87rem; }
thead th { background: var(--surface2); padding: .7rem 1rem; text-align: left; font-size: .71rem; text-transform: uppercase; letter-spacing: .07em; font-weight: 700; color: var(--muted); border-bottom: 1px solid var(--border); white-space: nowrap; }
tbody tr { border-bottom: 1px solid var(--border); transition: background .15s; }
tbody tr:last-child { border-bottom: none; }
tbody tr:hover { background: var(--surface2); }
tbody td { padding: .75rem 1rem; vertical-align: middle; color: var(--text); }

.td-exam strong { display: block; color: var(--text); font-size: .88rem; }
.td-exam span   { font-size: .77rem; color: var(--muted); }

.score-cell { display: flex; align-items: center; gap: .6rem; min-width: 140px; }
.score-bar-bg { flex: 1; height: 6px; background: var(--border); border-radius: 3px; overflow: hidden; }
.score-bar-fill { height: 100%; border-radius: 3px; }
.score-num { font-family: var(--mono); font-size: .84rem; font-weight: 700; min-width: 42px; text-align: right; }

.grade-badge { display: inline-block; padding: .2rem .6rem; border-radius: 20px; font-family: var(--mono); font-size: .75rem; font-weight: 700; background: var(--surface2); }

.td-breakdown { font-family: var(--mono); font-size: .77rem; display: flex; gap: .5rem; flex-wrap: wrap; }
.bd-correct { color: var(--green); }
.bd-wrong   { color: var(--red); }
.bd-skip    { color: var(--muted); }

.td-date { font-family: var(--mono); font-size: .77rem; color: var(--muted); white-space: nowrap; }

/* action buttons */
.btn-detail {
    display: inline-flex; align-items: center; gap: .3rem;
    padding: .3rem .75rem; border-radius: 7px;
    border: 1px solid var(--accent);
    font-size: .77rem; font-weight: 600;
    color: var(--accent); background: transparent;
    text-decoration: none; transition: all .18s; white-space: nowrap;
}
.btn-detail:hover { background: var(--accent); color: #0d1117; }

.btn-locked {
    display: inline-flex; align-items: center; gap: .3rem;
    padding: .3rem .75rem; border-radius: 7px;
    border: 1px solid var(--border);
    font-size: .77rem; font-weight: 600;
    color: var(--muted); background: transparent;
    white-space: nowrap; cursor: default;
}

.empty-row td { padding: 3rem 1rem; text-align: center; color: var(--muted); }
.empty-row i  { display: block; font-size: 2rem; margin-bottom: .5rem; color: var(--border); }

@media (max-width: 600px) {
    .page-shell { padding: 1.5rem .75rem 4rem; }
    .page-header h1 { font-size: 1.3rem; }
}
</style>

<div class="page-shell">

    <?php $msg = $_GET['msg'] ?? ''; ?>

    <?php if ($msg === 'submitted'): ?>
    <div class="msg-banner msg-success">
        <i class="bi bi-check-circle-fill"></i>
        <div>
            <strong>Exam submitted successfully!</strong><br>
            Your score and grade are shown below.
            <div class="wait-notice">
                <i class="bi bi-hourglass-split"></i>
                Please wait for your lecturer to publish the full result — the <strong>View</strong> button will unlock once they do.
            </div>
        </div>
    </div>

    <?php elseif ($msg === 'not_published'): ?>
    <div class="msg-banner msg-warning">
        <i class="bi bi-lock-fill"></i>
        <div>
            <strong>Result not yet published.</strong><br>
            Your lecturer hasn't published the full result yet. Check back later.
        </div>
    </div>

    <?php elseif ($msg === 'already_submitted'): ?>
    <div class="msg-banner msg-info">
        <i class="bi bi-info-circle-fill"></i>
        <div>
            <strong>Already submitted.</strong><br>
            You have already completed this exam.
        </div>
    </div>
    <?php endif; ?>

    <div class="page-header">
        <div>
            <h1>
                <i class="bi bi-bar-chart-fill" style="color:var(--accent);margin-right:.4rem"></i>
                My Results
            </h1>
            <div class="sub"><?= $total_exams ?> exam<?= $total_exams !== 1 ? 's' : '' ?> completed</div>
        </div>
        <a href="dashboard.php" class="btn-back">
            <i class="bi bi-arrow-left"></i> Dashboard
        </a>
    </div>

    <!-- Stat cards -->
    <div class="stat-grid">
        <div class="stat-card">
            <div class="s-label">Total Taken</div>
            <div class="s-val" style="color:var(--accent)"><?= $total_exams ?></div>
        </div>
        <div class="stat-card">
            <div class="s-label">Average Score</div>
            <div class="s-val" style="color:var(--amber)"><?= $total_exams ? $avg_score . '%' : '—' ?></div>
        </div>
        <div class="stat-card">
            <div class="s-label">Best Score</div>
            <div class="s-val" style="color:var(--green)"><?= $total_exams ? $best_score . '%' : '—' ?></div>
        </div>
        <div class="stat-card">
            <div class="s-label">Pass Rate</div>
            <div class="s-val" style="color:var(--purple)"><?= $total_exams ? $pass_rate . '%' : '—' ?></div>
        </div>
    </div>

    <!-- Toolbar -->
    <div class="toolbar">
        <div class="search-box">
            <i class="bi bi-search"></i>
            <input type="text" id="searchInput" placeholder="Search exam or course…"
                   autocomplete="off" spellcheck="false">
        </div>
        <div class="filter-tabs">
            <button class="ftab active" data-filter="all">All</button>
            <button class="ftab f-pass" data-filter="pass">Passed</button>
            <button class="ftab f-fail" data-filter="fail">Failed</button>
        </div>
        <span class="result-count" id="resultCount">
            <?= $total_exams ?> result<?= $total_exams !== 1 ? 's' : '' ?>
        </span>
    </div>

    <div class="table-wrap">
        <table id="resultsTable">
            <thead>
                <tr>
                    <th>Num</th>
                    <th>Exam / Course</th>
                    <th>Score</th>
                    <th>Grade</th>
                    <th>Breakdown</th>
                    <th>Date</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody id="tableBody">

            <?php
            $i = 1; $has_rows = false;
            while ($row = $results->fetch_assoc()):
                $has_rows  = true;
                $score     = (float)$row['score'];
                $grade     = grade_label($score);
                $is_pass   = $score >= 50;
                $published = (int)$row['result_published'];
                $end_time  = $row['end_time'];
                $bar_color = match(true) {
                    $score >= 80 => '#3fb950',
                    $score >= 70 => '#58a6ff',
                    $score >= 60 => '#d29922',
                    $score >= 50 => '#f0883e',
                    default      => '#f85149',
                };
            ?>
            <tr data-pass="<?= $is_pass ? 'pass' : 'fail' ?>"
                data-search="<?= strtolower(htmlspecialchars($row['exam_title'] . ' ' . $row['course_name'])) ?>">

                <td style="font-family:var(--mono);font-size:.78rem;color:var(--muted)"><?= $i++ ?></td>

                <td class="td-exam">
                    <strong><?= htmlspecialchars($row['exam_title']) ?></strong>
                    <span><?= htmlspecialchars($row['course_name']) ?></span>
                </td>

                <!-- Score always visible -->
                <td>
                    <div class="score-cell">
                        <div class="score-bar-bg">
                            <div class="score-bar-fill" style="width:<?= min($score,100) ?>%;background:<?= $bar_color ?>"></div>
                        </div>
                        <span class="score-num" style="color:<?= $bar_color ?>"><?= number_format($score, 1) ?>%</span>
                    </div>
                </td>

                <!-- Grade always visible -->
                <td>
                    <span class="grade-badge" style="color:<?= $bar_color ?>;border:1px solid <?= $bar_color ?>33">
                        <?= $grade ?>
                    </span>
                </td>

                <!-- Breakdown always visible -->
                <td>
                    <div class="td-breakdown">
                        <span class="bd-correct"><i class="bi bi-check-lg"></i><?= (int)$row['correct_answers'] ?></span>
                        <span class="bd-wrong"><i class="bi bi-x-lg"></i><?= (int)$row['wrong_answers'] ?></span>
                        <span class="bd-skip"><i class="bi bi-dash"></i><?= (int)$row['skipped_answers'] ?></span>
                    </div>
                </td>

                <td class="td-date">
                    <?php if ($end_time): ?>
                        <?= date('d M Y', strtotime($end_time)) ?><br>
                        <span style="font-size:.72rem"><?= date('H:i', strtotime($end_time)) ?></span>
                    <?php else: ?>
                        <span style="color:var(--border)">—</span>
                    <?php endif; ?>
                </td>

                <!-- Publish status -->
                <td>
                    <?php if ($published): ?>
                        <span style="font-size:.75rem;color:var(--green);font-weight:700;">
                            <i class="bi bi-check-circle-fill"></i> Published
                        </span>
                    <?php else: ?>
                        <span style="font-size:.75rem;color:var(--amber);font-weight:700;">
                            <i class="bi bi-hourglass-split"></i> Awaiting publish
                        </span>
                    <?php endif; ?>
                </td>

                <!-- View: unlocked when published, locked when pending -->
                <td>
                    <?php if ($published): ?>
                        <a href="view_result_detail.php?attempt_id=<?= (int)$row['attempt_id'] ?>"
                           class="btn-detail">
                            <i class="bi bi-eye"></i> View
                        </a>
                    <?php else: ?>
                        <span class="btn-locked" title="Waiting for lecturer to publish">
                            <i class="bi bi-lock-fill"></i> Locked
                        </span>
                    <?php endif; ?>
                </td>

            </tr>
            <?php endwhile; ?>

            <?php if (!$has_rows): ?>
            <tr class="empty-row">
                <td colspan="8">
                    <i class="bi bi-inbox"></i>
                    No exam results yet — go take an exam!
                </td>
            </tr>
            <?php endif; ?>

            </tbody>
        </table>
    </div>

</div>

<script>
const searchInput = document.getElementById('searchInput');
const resultCount = document.getElementById('resultCount');
let activeFilter  = 'all';

function applyFilters() {
    const q = searchInput.value.trim().toLowerCase();
    let visible = 0;
    document.querySelectorAll('#tableBody tr:not(.empty-row)').forEach(row => {
        const matchSearch = !q || row.dataset.search.includes(q);
        const matchFilter = activeFilter === 'all' || row.dataset.pass === activeFilter;
        const show = matchSearch && matchFilter;
        row.style.display = show ? '' : 'none';
        if (show) visible++;
    });
    resultCount.textContent = `${visible} result${visible !== 1 ? 's' : ''}`;
}

searchInput.addEventListener('input', applyFilters);

document.querySelectorAll('.ftab').forEach(tab => {
    tab.addEventListener('click', () => {
        document.querySelectorAll('.ftab').forEach(t => t.classList.remove('active'));
        tab.classList.add('active');
        activeFilter = tab.dataset.filter;
        applyFilters();
    });
});
</script>

<?php include "../includes/footer.php"; ?>