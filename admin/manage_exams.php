<?php
session_start();
require_once "../config/db.php";

// ── Auth guard ────────────────────────────────────────────────────
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

$success = $error = '';

// ── Handle Force Publish / Unpublish ─────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_status'])) {
    $eid        = (int)($_POST['exam_id']    ?? 0);
    $new_status = $_POST['new_status'] === 'published' ? 'published' : 'draft';
    $is_pub     = ($new_status === 'published') ? 1 : 0;

    $stmt = $conn->prepare("
        UPDATE exams SET status = ?, is_published = ? WHERE id = ?
    ");
    $stmt->bind_param("sii", $new_status, $is_pub, $eid);
    $stmt->execute();
    $stmt->close();
    header("Location: manage_exams.php");
    exit();
}

// ── Handle Delete ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_exam'])) {
    $eid = (int)($_POST['exam_id'] ?? 0);
    if ($eid) {
        // Delete related records first to avoid FK constraint errors
        $conn->prepare("DELETE FROM exam_questions WHERE exam_id = ?")->bind_param("i", $eid) && null;
        $del = $conn->prepare("DELETE FROM exam_questions WHERE exam_id = ?");
        $del->bind_param("i", $eid); $del->execute(); $del->close();

        $del = $conn->prepare("DELETE FROM student_answers WHERE attempt_id IN (SELECT id FROM exam_attempts WHERE exam_id = ?)");
        $del->bind_param("i", $eid); $del->execute(); $del->close();

        $del = $conn->prepare("DELETE FROM exam_attempts WHERE exam_id = ?");
        $del->bind_param("i", $eid); $del->execute(); $del->close();

        $del = $conn->prepare("DELETE FROM exams WHERE id = ?");
        $del->bind_param("i", $eid); $del->execute(); $del->close();

        header("Location: manage_exams.php?deleted=1");
        exit();
    }
}

// ── Filters ───────────────────────────────────────────────────────
$filter_course   = (int)($_GET['course']   ?? 0);
$filter_lecturer = (int)($_GET['lecturer'] ?? 0);
$filter_status   = $_GET['status']         ?? 'all';
$search          = trim($_GET['search']    ?? '');

// ── Fetch filter options ──────────────────────────────────────────
$courses_list = $conn->query("SELECT id, course_name FROM courses ORDER BY course_name ASC")->fetch_all(MYSQLI_ASSOC);
$lecturers_list = $conn->query("SELECT id, name FROM users WHERE role='lecturer' ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);

// ── Build exams query ─────────────────────────────────────────────
$sql = "
    SELECT
        e.id, e.title, e.exam_date, e.duration, e.status,
        c.id         AS course_id,
        c.course_name,
        u.id         AS lecturer_id,
        u.name       AS lecturer_name,
        (SELECT COUNT(*) FROM exam_questions eq WHERE eq.exam_id = e.id)   AS question_count,
        (SELECT COUNT(*) FROM exam_attempts a
         WHERE a.exam_id = e.id AND a.status = 'completed')                AS attempt_count,
        (SELECT ROUND(AVG(a.score),1) FROM exam_attempts a
         WHERE a.exam_id = e.id AND a.status = 'completed')                AS avg_score
    FROM exams e
    JOIN courses c ON c.id = e.course_id
    JOIN users u   ON u.id = e.lecturer_id
    WHERE 1=1
";
$types  = '';
$params = [];

if ($filter_course) {
    $sql     .= " AND e.course_id = ?";
    $types   .= 'i';
    $params[] = $filter_course;
}
if ($filter_lecturer) {
    $sql     .= " AND e.lecturer_id = ?";
    $types   .= 'i';
    $params[] = $filter_lecturer;
}
if ($filter_status !== 'all') {
    $sql     .= " AND e.status = ?";
    $types   .= 's';
    $params[] = $filter_status;
}
if ($search !== '') {
    $like     = "%$search%";
    $sql     .= " AND (e.title LIKE ? OR c.course_name LIKE ? OR u.name LIKE ?)";
    $types   .= 'sss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
$sql .= " ORDER BY e.exam_date DESC";

$stmt = $conn->prepare($sql);
if ($types) $stmt->bind_param($types, ...$params);
$stmt->execute();
$exams       = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$total_exams = count($exams);
$stmt->close();

// ── Summary counts ────────────────────────────────────────────────
$total_published = count(array_filter($exams, fn($e) => $e['status'] === 'published'));
$total_draft     = count(array_filter($exams, fn($e) => $e['status'] === 'draft'));
$total_attempts  = array_sum(array_column($exams, 'attempt_count'));

include "../includes/header.php";
?>

<style>
.page-header {
    display:flex; align-items:flex-start; justify-content:space-between;
    flex-wrap:wrap; gap:1rem; margin-bottom:1.75rem;
}
.page-header h1 { font-size:1.5rem; font-weight:700; color:#e6edf3; margin-bottom:.2rem; }
.page-header .sub { font-size:.83rem; color:#8b949e; }

/* Flash */
.flash {
    display:flex; align-items:center; gap:.6rem;
    padding:.75rem 1rem; border-radius:9px; font-size:.85rem;
    margin-bottom:1.25rem; border:1px solid transparent;
}
.flash-success { background:#0d2818; border-color:#238636; color:#3fb950; }
.flash-error   { background:#1e1212; border-color:#6e2020; color:#f85149; }

/* Stat grid */
.stat-grid {
    display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr));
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
.f-group { display:flex; flex-direction:column; gap:.3rem; flex:1; min-width:140px; }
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

/* Status tabs */
.status-tabs { display:flex; gap:.4rem; flex-wrap:wrap; margin-bottom:1.1rem; }
.s-tab {
    padding:.32rem .8rem; border-radius:20px;
    border:1.5px solid #30363d; background:transparent;
    color:#8b949e; font-size:.78rem; font-weight:700;
    text-decoration:none; transition:all .18s;
}
.s-tab:hover { background:#1c2330; border-color:#58a6ff; color:#58a6ff; }
.s-tab.active { background:#1c2330; border-color:#58a6ff; color:#58a6ff; }
.s-tab.pub.active  { border-color:#3fb950; color:#3fb950; background:#0d2818; }
.s-tab.draft.active{ border-color:#8b949e; color:#8b949e; background:#1c2330; }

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

.td-exam strong { display:block; color:#e6edf3; font-size:.88rem; }
.td-exam span   { font-size:.76rem; color:#8b949e; }
.td-date { font-family:'DM Mono',monospace; font-size:.76rem; color:#8b949e; white-space:nowrap; }

.status-pill {
    display:inline-block; padding:.2rem .6rem; border-radius:20px;
    font-size:.71rem; font-weight:700; text-transform:uppercase;
}
.sp-published { background:#0d2818; color:#3fb950; border:1px solid #238636; }
.sp-draft     { background:#1c2330; color:#8b949e; border:1px solid #30363d; }

.q-count { font-family:'DM Mono',monospace; font-size:.8rem; }
.q-count.has-q { color:#3fb950; }
.q-count.no-q  { color:#f85149; }

.score-cell {
    display:flex; align-items:center; gap:.5rem; min-width:100px;
}
.score-bar-bg { flex:1; height:5px; background:#30363d; border-radius:3px; overflow:hidden; }
.score-bar-fill { height:100%; border-radius:3px; }
.score-num { font-family:'DM Mono',monospace; font-size:.78rem; font-weight:700; min-width:38px; text-align:right; }

.act-btn {
    display:inline-flex; align-items:center; justify-content:center;
    width:30px; height:30px; border-radius:7px;
    border:1px solid #30363d; background:transparent;
    color:#8b949e; font-size:.82rem; cursor:pointer;
    transition:all .15s; text-decoration:none;
}
.act-btn:hover          { border-color:#58a6ff; color:#58a6ff; }
.act-btn.green:hover    { border-color:#3fb950; color:#3fb950; }
.act-btn.amber:hover    { border-color:#d29922; color:#d29922; }
.act-btn.red:hover      { border-color:#f85149; color:#f85149; }
.act-btn.publish:hover  { border-color:#3fb950; color:#3fb950; }
.act-btn.unpublish:hover{ border-color:#d29922; color:#d29922; }

.empty-row td {
    padding:3rem; text-align:center; color:#8b949e; font-size:.88rem;
}
.empty-row i { display:block; font-size:2rem; margin-bottom:.5rem; color:#30363d; }

/* Export btn */
.btn-export {
    display:inline-flex; align-items:center; gap:.4rem;
    padding:.45rem 1rem; border-radius:8px;
    border:1px solid #3fb950; background:transparent;
    color:#3fb950; font-size:.83rem; font-weight:600;
    cursor:pointer; transition:all .18s;
}
.btn-export:hover { background:#3fb950; color:#0d1117; }
</style>

<!-- Header -->
<div class="page-header">
    <div>
        <h1 style="color:#555;"><i class="bi bi-pencil-square" style="color:#58a6ff;margin-right:.4rem"></i>Manage Exams</h1>
        <div class="sub">System-wide exam oversight — all lecturers and courses</div>
    </div>
    <button class="btn-export" onclick="exportCSV()">
        <i class="bi bi-download"></i> Export CSV
    </button>
</div>

<!-- Flash -->
<?php if (isset($_GET['deleted'])): ?>
<div class="flash flash-success"><i class="bi bi-check-circle-fill"></i> Exam deleted successfully.</div>
<?php endif; ?>

<!-- Stat cards -->
<div class="stat-grid">
    <div class="stat-card">
        <div class="s-label">Total Exams</div>
        <div class="s-val" style="color:#58a6ff"><?= $total_exams ?></div>
    </div>
    <div class="stat-card">
        <div class="s-label">Published</div>
        <div class="s-val" style="color:#3fb950"><?= $total_published ?></div>
    </div>
    <div class="stat-card">
        <div class="s-label">Draft</div>
        <div class="s-val" style="color:#8b949e"><?= $total_draft ?></div>
    </div>
    <div class="stat-card">
        <div class="s-label">Total Attempts</div>
        <div class="s-val" style="color:#d29922"><?= $total_attempts ?></div>
    </div>
</div>

<!-- Filter bar -->
<form method="GET" action="manage_exams.php">
<div class="filter-bar">
    <div class="f-group">
        <label class="f-label">Course</label>
        <select name="course" class="f-select" onchange="this.form.submit()">
            <option value="">All Courses</option>
            <?php foreach ($courses_list as $c): ?>
            <option value="<?= $c['id'] ?>" <?= $filter_course == $c['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($c['course_name']) ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f-group">
        <label class="f-label">Lecturer</label>
        <select name="lecturer" class="f-select" onchange="this.form.submit()">
            <option value="">All Lecturers</option>
            <?php foreach ($lecturers_list as $l): ?>
            <option value="<?= $l['id'] ?>" <?= $filter_lecturer == $l['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($l['name']) ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f-group">
        <label class="f-label">Search</label>
        <input type="text" name="search" class="f-input"
               placeholder="Exam title, course or lecturer…"
               value="<?= htmlspecialchars($search) ?>">
    </div>
    <input type="hidden" name="status" value="<?= htmlspecialchars($filter_status) ?>">
    <button type="submit" class="btn-filter"><i class="bi bi-funnel"></i> Filter</button>
    <a href="manage_exams.php" class="btn-reset"><i class="bi bi-x-circle"></i> Reset</a>
</div>
</form>

<!-- Status tabs -->
<?php $base_url = "manage_exams.php?course={$filter_course}&lecturer={$filter_lecturer}&search=".urlencode($search); ?>
<div class="status-tabs">
    <a href="<?= $base_url ?>&status=all"
       class="s-tab <?= $filter_status === 'all' ? 'active' : '' ?>">
        All (<?= $total_exams ?>)
    </a>
    <a href="<?= $base_url ?>&status=published"
       class="s-tab pub <?= $filter_status === 'published' ? 'active' : '' ?>">
        Published (<?= $total_published ?>)
    </a>
    <a href="<?= $base_url ?>&status=draft"
       class="s-tab draft <?= $filter_status === 'draft' ? 'active' : '' ?>">
        Draft (<?= $total_draft ?>)
    </a>
</div>

<!-- Exams table -->
<div class="table-wrap">
    <div class="table-head-bar">
        <h3><i class="bi bi-list-check" style="color:#58a6ff;margin-right:.35rem"></i>All Exams</h3>
        <span class="result-count"><?= $total_exams ?> exam<?= $total_exams !== 1 ? 's' : '' ?></span>
    </div>

    <table id="examsTable">
        <thead>
            <tr>
                <th>#</th>
                <th>Exam</th>
                <th>Lecturer</th>
                <th>Date</th>
                <th>Duration</th>
                <th>Questions</th>
                <th>Attempts</th>
                <th>Avg Score</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($exams)): $i = 1;
            foreach ($exams as $exam):
                $avg   = $exam['avg_score'] ? (float)$exam['avg_score'] : null;
                $avg_c = match(true) {
                    $avg === null    => '#8b949e',
                    $avg >= 70       => '#3fb950',
                    $avg >= 50       => '#d29922',
                    default          => '#f85149',
                };
            ?>
            <tr data-title="<?= strtolower(htmlspecialchars($exam['title'])) ?>">
                <td class="td-date"><?= $i++ ?></td>

                <td class="td-exam">
                    <strong><?= htmlspecialchars($exam['title']) ?></strong>
                    <span><?= htmlspecialchars($exam['course_name']) ?></span>
                </td>

                <td style="font-size:.84rem;color:#e6edf3">
                    <?= htmlspecialchars($exam['lecturer_name']) ?>
                </td>

                <td class="td-date">
                    <?= date('d M Y', strtotime($exam['exam_date'])) ?><br>
                    <span style="color:#484f58"><?= date('H:i', strtotime($exam['exam_date'])) ?></span>
                </td>

                <td class="td-date"><?= (int)$exam['duration'] ?> min</td>

                <td>
                    <span class="q-count <?= (int)$exam['question_count'] > 0 ? 'has-q' : 'no-q' ?>">
                        <i class="bi bi-patch-question"></i> <?= (int)$exam['question_count'] ?>
                    </span>
                </td>

                <td class="td-date" style="color:#58a6ff"><?= (int)$exam['attempt_count'] ?></td>

                <td>
                    <?php if ($avg !== null): ?>
                    <div class="score-cell">
                        <div class="score-bar-bg">
                            <div class="score-bar-fill"
                                 style="width:<?= $avg ?>%;background:<?= $avg_c ?>"></div>
                        </div>
                        <span class="score-num" style="color:<?= $avg_c ?>"><?= $avg ?>%</span>
                    </div>
                    <?php else: ?>
                    <span class="td-date">—</span>
                    <?php endif; ?>
                </td>

                <td>
                    <span class="status-pill sp-<?= $exam['status'] ?>">
                        <?= ucfirst($exam['status']) ?>
                    </span>
                </td>

                <td>
                    <div style="display:flex;gap:.35rem;flex-wrap:wrap">
                        <!-- View submissions -->
                        <a href="../lecturer/view_submissions.php?exam_id=<?= $exam['id'] ?>"
                           class="act-btn amber" title="View Submissions" target="_blank">
                            <i class="bi bi-people"></i>
                        </a>
                        <!-- Analytics -->
                        <a href="../lecturer/exam_analytics.php?exam_id=<?= $exam['id'] ?>"
                           class="act-btn" title="Analytics" style="color:#bc8cff"
                           target="_blank">
                            <i class="bi bi-graph-up"></i>
                        </a>
                        <!-- Publish / Unpublish toggle -->
                        <form method="POST" action="manage_exams.php" style="display:inline">
                            <input type="hidden" name="exam_id"    value="<?= $exam['id'] ?>">
                            <input type="hidden" name="new_status"
                                   value="<?= $exam['status'] === 'published' ? 'draft' : 'published' ?>">
                            <button type="submit" name="toggle_status"
                                    class="act-btn <?= $exam['status'] === 'published' ? 'unpublish' : 'publish' ?>"
                                    title="<?= $exam['status'] === 'published' ? 'Unpublish' : 'Publish' ?>">
                                <i class="bi bi-<?= $exam['status'] === 'published' ? 'eye-slash' : 'broadcast' ?>"></i>
                            </button>
                        </form>
                        <!-- Delete -->
                        <form method="POST" action="manage_exams.php" style="display:inline"
                              onsubmit="return confirm('Delete \'<?= addslashes($exam['title']) ?>\'?\n\nThis will also delete all questions and attempts for this exam.')">
                            <input type="hidden" name="exam_id" value="<?= $exam['id'] ?>">
                            <button type="submit" name="delete_exam" class="act-btn red" title="Delete Exam">
                                <i class="bi bi-trash3"></i>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; else: ?>
            <tr class="empty-row">
                <td colspan="10">
                    <i class="bi bi-inbox"></i>
                    No exams found<?= $search ? ' matching "'.htmlspecialchars($search).'"' : '' ?>.
                </td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<script>
// Export CSV
const exams = <?= json_encode(array_map(fn($e) => [
    'title'      => $e['title'],
    'course'     => $e['course_name'],
    'lecturer'   => $e['lecturer_name'],
    'date'       => date('d M Y H:i', strtotime($e['exam_date'])),
    'duration'   => $e['duration'] . ' min',
    'questions'  => $e['question_count'],
    'attempts'   => $e['attempt_count'],
    'avg_score'  => $e['avg_score'] ? $e['avg_score'].'%' : '—',
    'status'     => ucfirst($e['status']),
], $exams)) ?>;

function exportCSV() {
    const header = ['#','Title','Course','Lecturer','Date','Duration','Questions','Attempts','Avg Score','Status'];
    const lines  = [header, ...exams.map((e,i) => [
        i+1, e.title, e.course, e.lecturer, e.date,
        e.duration, e.questions, e.attempts, e.avg_score, e.status
    ])];
    const csv  = lines.map(r => r.map(v => `"${String(v).replace(/"/g,'""')}"`).join(',')).join('\n');
    const blob = new Blob([csv], {type:'text/csv'});
    const url  = URL.createObjectURL(blob);
    const a    = document.createElement('a');
    a.href = url; a.download = 'all_exams.csv'; a.click();
    URL.revokeObjectURL(url);
}
</script>

<?php include "../includes/footer.php"; ?>