<?php
session_start();
require_once "../config/db.php";

// ── Auth guard ────────────────────────────────────────────────────
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

// ── Filters ───────────────────────────────────────────────────────
$filter_course = (int)($_GET['course']  ?? 0);
$filter_exam   = (int)($_GET['exam']    ?? 0);
$search        = trim($_GET['search']   ?? '');
$filter_grade  = $_GET['grade']         ?? 'all';

// ── Fetch courses for filter dropdown ─────────────────────────────
$stmt = $conn->prepare("SELECT id, course_name FROM courses ORDER BY course_name ASC");
$stmt->execute();
$courses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ── Fetch exams for filter dropdown (filtered by course if set) ───
$exam_sql = "SELECT id, title FROM exams";
if ($filter_course) $exam_sql .= " WHERE course_id = {$filter_course}";
$exam_sql .= " ORDER BY title ASC";
$exams_list = $conn->query($exam_sql)->fetch_all(MYSQLI_ASSOC);

// ── Build results query ───────────────────────────────────────────
$sql    = "
    SELECT
        a.id            AS attempt_id,
        a.score,
        a.correct_answers,
        a.wrong_answers,
        a.skipped_answers,
        a.total_questions,
        a.end_time      AS submitted_at,
        u.name          AS student_name,
        u.email         AS student_email,
        e.id            AS exam_id,
        e.title         AS exam_title,
        c.course_name
    FROM exam_attempts a
    JOIN users u    ON u.id  = a.student_id
    JOIN exams e    ON e.id  = a.exam_id
    JOIN courses c  ON c.id  = e.course_id
    WHERE a.status = 'completed'
";
$types  = '';
$params = [];

if ($filter_course) {
    $sql     .= " AND e.course_id = ?";
    $types   .= 'i';
    $params[] = $filter_course;
}
if ($filter_exam) {
    $sql     .= " AND e.id = ?";
    $types   .= 'i';
    $params[] = $filter_exam;
}
if ($search !== '') {
    $like     = "%$search%";
    $sql     .= " AND (u.name LIKE ? OR u.email LIKE ? OR e.title LIKE ?)";
    $types   .= 'sss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

// Grade filter (applied after fetch)
$sql .= " ORDER BY a.end_time DESC";

$stmt = $conn->prepare($sql);
if ($types) $stmt->bind_param($types, ...$params);
$stmt->execute();
$all_results = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ── Grade helper ──────────────────────────────────────────────────
function grade_label(float $s): string {
    if ($s >= 80) return 'A';
    if ($s >= 70) return 'B';
    if ($s >= 60) return 'C';
    if ($s >= 50) return 'D';
    return 'F';
}
function grade_color(string $g): string {
    return match($g) {
        'A' => '#3fb950', 'B' => '#58a6ff',
        'C' => '#d29922', 'D' => '#f0883e',
        default => '#f85149',
    };
}

// Apply grade filter
if ($filter_grade !== 'all') {
    $all_results = array_filter($all_results, fn($r) => grade_label((float)$r['score']) === $filter_grade);
    $all_results = array_values($all_results);
}

$total = count($all_results);

// ── Aggregate stats ───────────────────────────────────────────────
$avg_score  = $total > 0 ? round(array_sum(array_column($all_results, 'score')) / $total, 1) : 0;
$pass_count = count(array_filter($all_results, fn($r) => (float)$r['score'] >= 50));
$pass_rate  = $total > 0 ? round(($pass_count / $total) * 100) : 0;
$highest    = $total > 0 ? max(array_column($all_results, 'score')) : 0;
$lowest     = $total > 0 ? min(array_column($all_results, 'score')) : 0;

include "../includes/header.php";
?>

<style>
.page-header {
    display:flex; align-items:flex-start; justify-content:space-between;
    flex-wrap:wrap; gap:1rem; margin-bottom:1.75rem;
}
.page-header h1 { font-size:1.5rem; font-weight:700; color:#e6edf3; margin-bottom:.2rem; }
.page-header .sub { font-size:.83rem; color:#8b949e; }

/* Stat grid */
.stat-grid {
    display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr));
    gap:.85rem; margin-bottom:1.75rem;
}
.stat-card {
    background:#161b22; border:1px solid #30363d; border-radius:12px;
    padding:1rem 1.1rem;
}
.s-label {
    font-size:.7rem; font-weight:700; text-transform:uppercase;
    letter-spacing:.08em; color:#8b949e; margin-bottom:.25rem;
}
.s-val { font-family:'DM Mono',monospace; font-size:1.5rem; font-weight:700; }

/* Filter bar */
.filter-bar {
    background:#161b22; border:1px solid #30363d; border-radius:12px;
    padding:1rem 1.1rem; margin-bottom:1.25rem;
    display:flex; flex-wrap:wrap; gap:.75rem; align-items:flex-end;
}
.f-group { display:flex; flex-direction:column; gap:.3rem; flex:1; min-width:150px; }
.f-label {
    font-size:.72rem; font-weight:700; text-transform:uppercase;
    letter-spacing:.06em; color:#8b949e;
}
.f-select, .f-input {
    background:#1c2330; border:1px solid #30363d; border-radius:8px;
    padding:.48rem .85rem; color:#e6edf3; font-size:.84rem;
    font-family:inherit; outline:none; transition:border-color .2s;
}
.f-select:focus, .f-input:focus { border-color:#58a6ff; }
.f-select option { background:#1c2330; }
.f-input::placeholder { color:#484f58; }

.btn-filter {
    padding:.5rem 1.1rem; border-radius:8px; border:none;
    background:#58a6ff; color:#0d1117; font-size:.84rem;
    font-weight:700; cursor:pointer; font-family:inherit;
    transition:filter .18s; align-self:flex-end;
}
.btn-filter:hover { filter:brightness(1.1); }
.btn-reset {
    padding:.5rem 1rem; border-radius:8px;
    border:1px solid #30363d; background:transparent;
    color:#8b949e; font-size:.84rem; font-weight:600;
    cursor:pointer; text-decoration:none; align-self:flex-end;
    transition:all .18s;
}
.btn-reset:hover { border-color:#f85149; color:#f85149; }

/* Grade tabs */
.grade-tabs { display:flex; gap:.4rem; flex-wrap:wrap; margin-bottom:1.1rem; }
.g-tab {
    padding:.32rem .8rem; border-radius:20px;
    border:1.5px solid #30363d; background:transparent;
    color:#8b949e; font-size:.78rem; font-weight:700;
    text-decoration:none; transition:all .18s;
}
.g-tab:hover, .g-tab.active { background:#1c2330; border-color:#58a6ff; color:#58a6ff; }

/* Export btn */
.btn-export {
    display:inline-flex; align-items:center; gap:.4rem;
    padding:.45rem 1rem; border-radius:8px;
    border:1px solid #3fb950; background:transparent;
    color:#3fb950; font-size:.83rem; font-weight:600;
    cursor:pointer; transition:all .18s;
}
.btn-export:hover { background:#3fb950; color:#0d1117; }

/* Table */
.table-wrap {
    background:#161b22; border:1px solid #30363d;
    border-radius:12px; overflow:hidden; overflow-x:auto;
}
.table-head-bar {
    display:flex; align-items:center; justify-content:space-between;
    padding:.8rem 1.1rem; border-bottom:1px solid #30363d;
    background:#1c2330; flex-wrap:wrap; gap:.6rem;
}
.table-head-bar h3 { font-size:.92rem; font-weight:700; color:#e6edf3; margin:0; }
.result-count { font-size:.8rem; color:#8b949e; }

table { width:100%; border-collapse:collapse; font-size:.86rem; }
thead th {
    background:#1c2330; padding:.65rem 1rem; text-align:left;
    font-size:.7rem; text-transform:uppercase; letter-spacing:.07em;
    font-weight:700; color:#8b949e; border-bottom:1px solid #30363d;
    white-space:nowrap;
}
tbody tr { border-bottom:1px solid #30363d; transition:background .15s; }
tbody tr:last-child { border-bottom:none; }
tbody tr:hover { background:#1c2330; }
tbody td { padding:.72rem 1rem; color:#e6edf3; vertical-align:middle; }

.td-student strong { display:block; color:#e6edf3; font-size:.87rem; }
.td-student span   { font-size:.76rem; color:#8b949e; }
.td-exam span      { font-size:.76rem; color:#8b949e; display:block; }
.td-date { font-family:'DM Mono',monospace; font-size:.76rem; color:#8b949e; white-space:nowrap; }

.score-cell { display:flex; align-items:center; gap:.6rem; min-width:130px; }
.score-bar-bg { flex:1; height:6px; background:#30363d; border-radius:3px; overflow:hidden; }
.score-bar-fill { height:100%; border-radius:3px; }
.score-num { font-family:'DM Mono',monospace; font-size:.82rem; font-weight:700; min-width:42px; text-align:right; }

.grade-badge {
    display:inline-block; padding:.2rem .6rem; border-radius:20px;
    font-family:'DM Mono',monospace; font-size:.75rem; font-weight:700;
    background:#1c2330;
}
.bd-cell { display:flex; gap:.5rem; font-family:'DM Mono',monospace; font-size:.76rem; }
.bd-c { color:#3fb950; } .bd-w { color:#f85149; } .bd-s { color:#8b949e; }

.act-btn {
    display:inline-flex; align-items:center; justify-content:center;
    width:30px; height:30px; border-radius:7px;
    border:1px solid #30363d; background:transparent;
    color:#8b949e; text-decoration:none; font-size:.82rem;
    cursor:pointer; transition:all .15s;
}
.act-btn:hover { border-color:#58a6ff; color:#58a6ff; }

.empty-row td {
    padding:3rem; text-align:center; color:#8b949e; font-size:.88rem;
}
.empty-row i { display:block; font-size:2rem; margin-bottom:.5rem; color:#30363d; }
</style>

<!-- Header -->
<div class="page-header">
    <div>
        <h1><i class="bi bi-bar-chart-fill" style="color:#58a6ff;margin-right:.4rem"></i>Manage Results</h1>
        <div class="sub">All completed exam attempts across the system</div>
    </div>
    <button class="btn-export" onclick="exportCSV()">
        <i class="bi bi-download"></i> Export CSV
    </button>
</div>

<!-- Stat cards -->
<div class="stat-grid">
    <div class="stat-card">
        <div class="s-label">Total Attempts</div>
        <div class="s-val" style="color:#58a6ff"><?= $total ?></div>
    </div>
    <div class="stat-card">
        <div class="s-label">Average Score</div>
        <div class="s-val" style="color:#d29922"><?= $total ? $avg_score.'%' : '—' ?></div>
    </div>
    <div class="stat-card">
        <div class="s-label">Highest</div>
        <div class="s-val" style="color:#3fb950"><?= $total ? $highest.'%' : '—' ?></div>
    </div>
    <div class="stat-card">
        <div class="s-label">Lowest</div>
        <div class="s-val" style="color:#f85149"><?= $total ? $lowest.'%' : '—' ?></div>
    </div>
    <div class="stat-card">
        <div class="s-label">Pass Rate</div>
        <div class="s-val" style="color:#3fb950"><?= $total ? $pass_rate.'%' : '—' ?></div>
    </div>
</div>

<!-- Filter bar -->
<form method="GET" action="manage_results.php">
<div class="filter-bar">
    <div class="f-group">
        <label class="f-label">Course</label>
        <select name="course" class="f-select" onchange="this.form.submit()">
            <option value="">All Courses</option>
            <?php foreach ($courses as $c): ?>
            <option value="<?= $c['id'] ?>" <?= $filter_course == $c['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($c['course_name']) ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f-group">
        <label class="f-label">Exam</label>
        <select name="exam" class="f-select">
            <option value="">All Exams</option>
            <?php foreach ($exams_list as $ex): ?>
            <option value="<?= $ex['id'] ?>" <?= $filter_exam == $ex['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($ex['title']) ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f-group">
        <label class="f-label">Search</label>
        <input type="text" name="search" class="f-input"
               placeholder="Student name, email or exam…"
               value="<?= htmlspecialchars($search) ?>">
    </div>
    <input type="hidden" name="grade" value="<?= htmlspecialchars($filter_grade) ?>">
    <button type="submit" class="btn-filter"><i class="bi bi-funnel"></i> Filter</button>
    <a href="manage_results.php" class="btn-reset"><i class="bi bi-x-circle"></i> Reset</a>
</div>
</form>

<!-- Grade filter tabs -->
<div class="grade-tabs">
    <?php
    $grade_url = "manage_results.php?course={$filter_course}&exam={$filter_exam}&search=" . urlencode($search);
    $grades = ['all' => 'All', 'A' => 'Grade A', 'B' => 'Grade B', 'C' => 'Grade C', 'D' => 'Grade D', 'F' => 'Failed'];
    foreach ($grades as $key => $label):
    ?>
    <a href="<?= $grade_url ?>&grade=<?= $key ?>"
       class="g-tab <?= $filter_grade === $key ? 'active' : '' ?>">
        <?= $label ?>
    </a>
    <?php endforeach; ?>
</div>

<!-- Results table -->
<div class="table-wrap">
    <div class="table-head-bar">
        <h3><i class="bi bi-card-checklist" style="color:#58a6ff;margin-right:.35rem"></i>Results</h3>
        <span class="result-count"><?= $total ?> record<?= $total !== 1 ? 's' : '' ?></span>
    </div>
    <table id="resultsTable">
        <thead>
            <tr>
                <th>#</th>
                <th>Student</th>
                <th>Exam</th>
                <th>Score</th>
                <th>Grade</th>
                <th>Breakdown</th>
                <th>Submitted</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($all_results)): $i = 1;
            foreach ($all_results as $r):
                $score = (float)$r['score'];
                $grade = grade_label($score);
                $gc    = grade_color($grade);
            ?>
            <tr data-student="<?= strtolower(htmlspecialchars($r['student_name'])) ?>"
                data-exam="<?= strtolower(htmlspecialchars($r['exam_title'])) ?>"
                data-score="<?= $score ?>">
                <td class="td-date"><?= $i++ ?></td>
                <td class="td-student">
                    <strong><?= htmlspecialchars($r['student_name']) ?></strong>
                    <span><?= htmlspecialchars($r['student_email']) ?></span>
                </td>
                <td class="td-exam">
                    <?= htmlspecialchars($r['exam_title']) ?>
                    <span><?= htmlspecialchars($r['course_name']) ?></span>
                </td>
                <td>
                    <div class="score-cell">
                        <div class="score-bar-bg">
                            <div class="score-bar-fill" style="width:<?= $score ?>%;background:<?= $gc ?>"></div>
                        </div>
                        <span class="score-num" style="color:<?= $gc ?>"><?= number_format($score,1) ?>%</span>
                    </div>
                </td>
                <td>
                    <span class="grade-badge" style="color:<?= $gc ?>;border:1px solid <?= $gc ?>33">
                        <?= $grade ?>
                    </span>
                </td>
                <td>
                    <div class="bd-cell">
                        <span class="bd-c"><i class="bi bi-check-lg"></i><?= (int)$r['correct_answers'] ?></span>
                        <span class="bd-w"><i class="bi bi-x-lg"></i><?= (int)$r['wrong_answers'] ?></span>
                        <span class="bd-s"><i class="bi bi-dash"></i><?= (int)$r['skipped_answers'] ?></span>
                    </div>
                </td>
                <td class="td-date">
                    <?= !empty($r['submitted_at']) ? date('d M Y<\b\r>H:i', strtotime($r['submitted_at'])) : '—' ?>
                </td>
                <td>
                    <a href="../lecturer/student_result_detail.php?attempt_id=<?= (int)$r['attempt_id'] ?>"
                       class="act-btn" title="View Detail" target="_blank">
                        <i class="bi bi-eye"></i>
                    </a>
                </td>
            </tr>
            <?php endforeach; else: ?>
            <tr class="empty-row">
                <td colspan="8">
                    <i class="bi bi-inbox"></i>
                    No results found<?= $search ? ' for "'.htmlspecialchars($search).'"' : '' ?>.
                </td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<script>
// Export CSV
const rows = <?= json_encode(array_map(fn($r) => [
    'student' => $r['student_name'],
    'email'   => $r['student_email'],
    'exam'    => $r['exam_title'],
    'course'  => $r['course_name'],
    'score'   => $r['score'],
    'grade'   => grade_label((float)$r['score']),
    'correct' => $r['correct_answers'],
    'wrong'   => $r['wrong_answers'],
    'skipped' => $r['skipped_answers'],
    'submitted'=> !empty($r['submitted_at']) ? date('d M Y H:i', strtotime($r['submitted_at'])) : '—',
], $all_results)) ?>;

function exportCSV() {
    const header = ['#','Student','Email','Exam','Course','Score (%)','Grade','Correct','Wrong','Skipped','Submitted'];
    const lines  = [header, ...rows.map((r,i) => [
        i+1, r.student, r.email, r.exam, r.course,
        parseFloat(r.score).toFixed(1), r.grade,
        r.correct, r.wrong, r.skipped, r.submitted
    ])];
    const csv  = lines.map(r => r.map(v => `"${String(v).replace(/"/g,'""')}"`).join(',')).join('\n');
    const blob = new Blob([csv], {type:'text/csv'});
    const url  = URL.createObjectURL(blob);
    const a    = document.createElement('a');
    a.href = url; a.download = 'exam_results.csv'; a.click();
    URL.revokeObjectURL(url);
}
</script>

<?php include "../includes/footer.php"; ?>