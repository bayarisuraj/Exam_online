<?php
/**
 * Legacy filename: historically “lecturer assignment” for courses.
 * UI and logic aligned with manage_courses.php (OES admin dark theme).
 */
session_start();
require_once "../config/db.php";

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_course'])) {
    $course_name = trim($_POST['course_name'] ?? '');
    $course_code  = strtoupper(trim($_POST['course_code'] ?? ''));
    $description  = trim($_POST['description'] ?? '');
    $lecturer_id  = (int)($_POST['lecturer_id'] ?? 0);

    if (!$course_name || !$course_code || !$lecturer_id) {
        $error = 'Course name, code, and lecturer are required.';
    } else {
        $stmt = $conn->prepare('SELECT id FROM courses WHERE course_code = ? LIMIT 1');
        $stmt->bind_param('s', $course_code);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        if ($exists) {
            $error = "A course with code <strong>{$course_code}</strong> already exists.";
        } else {
            $stmt = $conn->prepare('
                INSERT INTO courses (course_name, course_code, description, lecturer_id, created_at)
                VALUES (?, ?, ?, ?, NOW())
            ');
            $stmt->bind_param('sssi', $course_name, $course_code, $description, $lecturer_id);
            if ($stmt->execute()) {
                $success = 'Course <strong>' . htmlspecialchars($course_name) . '</strong> added successfully!';
            } else {
                error_log('admin manage_lecturers add failed: ' . $conn->error);
                $error = 'Failed to add course. Please try again.';
            }
            $stmt->close();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_course'])) {
    $cid = (int)($_POST['course_id'] ?? 0);
    if ($cid) {
        $stmt = $conn->prepare('DELETE FROM courses WHERE id = ?');
        $stmt->bind_param('i', $cid);
        $stmt->execute();
        $stmt->close();
        header('Location: manage_lecturers.php?deleted=1');
        exit();
    }
}

$stmt = $conn->prepare("SELECT id, name FROM users WHERE role = 'lecturer' ORDER BY name ASC");
$stmt->execute();
$lecturers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$search = trim($_GET['search'] ?? '');
$sql    = '
    SELECT c.id, c.course_name, c.course_code, c.description, c.created_at,
           u.name AS lecturer_name,
           (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.id) AS student_count,
           (SELECT COUNT(*) FROM exams e WHERE e.course_id = c.id) AS exam_count
    FROM courses c
    LEFT JOIN users u ON u.id = c.lecturer_id
';
$types  = '';
$params = [];

if ($search !== '') {
    $like   = "%{$search}%";
    $sql   .= ' WHERE c.course_name LIKE ? OR c.course_code LIKE ?';
    $types  = 'ss';
    $params = [$like, $like];
}
$sql .= ' ORDER BY c.id DESC';

$stmt = $conn->prepare($sql);
if ($types) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$courses       = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$total_courses = count($courses);
$stmt->close();

include '../includes/header.php';
?>

<style>
.page-header {
    display:flex; align-items:flex-start; justify-content:space-between;
    flex-wrap:wrap; gap:1rem; margin-bottom:1.75rem;
}
.page-header h1 { font-size:1.5rem; font-weight:700; color:#e6edf3; margin-bottom:.2rem; }
.page-header .sub { font-size:.83rem; color:#8b949e; }

.flash {
    display:flex; align-items:center; gap:.6rem;
    padding:.75rem 1rem; border-radius:9px; font-size:.85rem;
    margin-bottom:1.25rem; border:1px solid transparent;
}
.flash-success { background:#0d2818; border-color:#238636; color:#3fb950; }
.flash-error   { background:#1e1212; border-color:#6e2020; color:#f85149; }

.main-grid {
    display:grid; grid-template-columns:300px 1fr;
    gap:1.5rem; align-items:start;
}
@media (max-width:860px) { .main-grid { grid-template-columns:1fr; } }

.form-panel {
    background:#161b22; border:1px solid #30363d;
    border-radius:12px; overflow:hidden; position:sticky; top:1.5rem;
}
.panel-head {
    padding:.85rem 1.1rem; border-bottom:1px solid #30363d;
    background:#1c2330; font-size:.92rem; font-weight:700;
    color:#e6edf3; display:flex; align-items:center; gap:.45rem;
}
.panel-head i { color:#58a6ff; }
.panel-body { padding:1.1rem; }

.f-label {
    display:block; font-size:.74rem; font-weight:700;
    text-transform:uppercase; letter-spacing:.06em;
    color:#8b949e; margin-bottom:.35rem;
}
.f-input, .f-select, .f-textarea {
    width:100%; background:#1c2330; border:1px solid #30363d;
    border-radius:8px; padding:.52rem .85rem; color:#e6edf3;
    font-size:.86rem; font-family:inherit; outline:none;
    margin-bottom:.85rem; transition:border-color .2s;
}
.f-input::placeholder, .f-textarea::placeholder { color:#484f58; }
.f-input:focus, .f-select:focus, .f-textarea:focus { border-color:#58a6ff; }
.f-textarea { resize:vertical; min-height:75px; }
.f-select option { background:#1c2330; }

.btn-add {
    width:100%; padding:.6rem; border-radius:9px; border:none;
    background:#58a6ff; color:#0d1117; font-size:.88rem; font-weight:700;
    cursor:pointer; font-family:inherit;
    display:flex; align-items:center; justify-content:center; gap:.4rem;
    transition:filter .18s;
}
.btn-add:hover { filter:brightness(1.1); }

.table-panel {
    background:#161b22; border:1px solid #30363d;
    border-radius:12px; overflow:hidden;
}
.table-panel-head {
    display:flex; align-items:center; justify-content:space-between;
    padding:.85rem 1.1rem; border-bottom:1px solid #30363d;
    background:#1c2330; flex-wrap:wrap; gap:.6rem;
}
.table-panel-head h3 { font-size:.92rem; font-weight:700; color:#e6edf3; margin:0; }

.search-wrap { display:flex; gap:.5rem; }
.search-box { position:relative; }
.search-box i {
    position:absolute; left:.7rem; top:50%;
    transform:translateY(-50%); color:#8b949e; font-size:.8rem; pointer-events:none;
}
.search-box input {
    background:#0d1117; border:1px solid #30363d; border-radius:8px;
    padding:.42rem .8rem .42rem 2rem; color:#e6edf3;
    font-size:.82rem; outline:none; width:200px;
    transition:border-color .2s; font-family:inherit;
}
.search-box input:focus { border-color:#58a6ff; }
.search-box input::placeholder { color:#484f58; }
.btn-search {
    padding:.42rem .85rem; border-radius:8px; border:1px solid #30363d;
    background:#1c2330; color:#8b949e; font-size:.82rem; cursor:pointer;
    transition:all .18s;
}
.btn-search:hover { border-color:#58a6ff; color:#58a6ff; }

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

.td-course strong { display:block; color:#e6edf3; font-size:.88rem; }
.td-course span   { font-size:.77rem; color:#8b949e; }

.code-badge {
    display:inline-block; padding:.18rem .55rem; border-radius:6px;
    background:#1c2330; border:1px solid #30363d;
    font-family:'DM Mono',monospace; font-size:.75rem;
    font-weight:700; color:#58a6ff;
}

.mini-stat {
    display:inline-flex; align-items:center; gap:.3rem;
    font-size:.77rem; color:#8b949e; font-family:'DM Mono',monospace;
    margin-right:.5rem;
}
.mini-stat i { font-size:.75rem; }

.act-btn {
    display:inline-flex; align-items:center; justify-content:center;
    width:30px; height:30px; border-radius:7px;
    border:1px solid #30363d; background:transparent;
    color:#8b949e; font-size:.82rem; cursor:pointer;
    transition:all .15s; text-decoration:none;
}
.act-btn:hover     { border-color:#58a6ff; color:#58a6ff; }
.act-btn.red:hover { border-color:#f85149; color:#f85149; }

.empty-row td {
    padding:3rem; text-align:center; color:#8b949e; font-size:.88rem;
}
.empty-row i { display:block; font-size:2rem; margin-bottom:.5rem; color:#30363d; }

.result-count { font-size:.8rem; color:#8b949e; }
.td-date { font-family:'DM Mono',monospace; font-size:.76rem; color:#8b949e; }

.hint-link {
    font-size:.8rem; color:#8b949e; text-decoration:none;
    display:inline-flex; align-items:center; gap:.35rem;
    margin-top:.35rem;
}
.hint-link:hover { color:#58a6ff; }
</style>

<div class="page-header">
    <div>
        <h1 style="color:#555;">
            <i class="bi bi-person-badge" style="color:#58a6ff;margin-right:.4rem"></i>
            Courses &amp; lecturer assignment
        </h1>
        <div class="sub"><?= $total_courses ?> course<?= $total_courses !== 1 ? 's' : '' ?> — assign lecturers and manage the catalog</div>
        <a class="hint-link" href="manage_courses.php"><i class="bi bi-arrow-right-short"></i> Open the main Courses page</a>
    </div>
</div>

<?php if ($success): ?>
<div class="flash flash-success"><i class="bi bi-check-circle-fill"></i> <?= $success ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="flash flash-error"><i class="bi bi-exclamation-triangle-fill"></i> <?= $error ?></div>
<?php endif; ?>
<?php if (isset($_GET['deleted'])): ?>
<div class="flash flash-success"><i class="bi bi-check-circle-fill"></i> Course deleted.</div>
<?php endif; ?>

<div class="main-grid">

    <div class="form-panel">
        <div class="panel-head"><i class="bi bi-plus-circle-fill"></i> Add new course</div>
        <div class="panel-body">
            <form method="POST" action="manage_lecturers.php">
                <label class="f-label">Course name</label>
                <input type="text" name="course_name" class="f-input"
                       placeholder="e.g. Introduction to Computing" required>

                <label class="f-label">Course code</label>
                <input type="text" name="course_code" class="f-input"
                       placeholder="e.g. CS101" required style="text-transform:uppercase">

                <label class="f-label">Assign lecturer</label>
                <select name="lecturer_id" class="f-select" required>
                    <option value="">— Select lecturer —</option>
                    <?php foreach ($lecturers as $l): ?>
                    <option value="<?= (int)$l['id'] ?>"><?= htmlspecialchars($l['name']) ?></option>
                    <?php endforeach; ?>
                </select>

                <label class="f-label">Description <span style="font-weight:400;text-transform:none;font-size:.72rem">(optional)</span></label>
                <textarea name="description" class="f-textarea" placeholder="Brief course description…"></textarea>

                <button type="submit" name="add_course" class="btn-add">
                    <i class="bi bi-plus-lg"></i> Add course
                </button>
            </form>
        </div>
    </div>

    <div class="table-panel">
        <div class="table-panel-head">
            <h3><i class="bi bi-table" style="color:#58a6ff;margin-right:.35rem"></i>All courses</h3>
            <div style="display:flex;align-items:center;gap:.6rem;flex-wrap:wrap">
                <form method="GET" action="manage_lecturers.php" class="search-wrap">
                    <div class="search-box">
                        <i class="bi bi-search"></i>
                        <input type="text" name="search" placeholder="Search courses…"
                               value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <button type="submit" class="btn-search"><i class="bi bi-search"></i></button>
                </form>
                <span class="result-count"><?= $total_courses ?> found</span>
            </div>
        </div>

        <div style="overflow-x:auto">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Course</th>
                        <th>Code</th>
                        <th>Lecturer</th>
                        <th>Stats</th>
                        <th>Created</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($courses)):
                        $i = 1;
                    foreach ($courses as $c): ?>
                    <tr>
                        <td class="td-date"><?= $i++ ?></td>
                        <td class="td-course">
                            <strong><?= htmlspecialchars($c['course_name']) ?></strong>
                            <?php if (!empty($c['description'])): ?>
                            <span><?= htmlspecialchars(mb_strimwidth($c['description'], 0, 50, '…')) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><span class="code-badge"><?= htmlspecialchars($c['course_code']) ?></span></td>
                        <td style="font-size:.84rem;color:#e6edf3">
                            <?= htmlspecialchars($c['lecturer_name'] ?? '— Unassigned') ?>
                        </td>
                        <td>
                            <span class="mini-stat"><i class="bi bi-people" style="color:#58a6ff"></i><?= (int)$c['student_count'] ?></span>
                            <span class="mini-stat"><i class="bi bi-pencil-square" style="color:#3fb950"></i><?= (int)$c['exam_count'] ?></span>
                        </td>
                        <td class="td-date">
                            <?= !empty($c['created_at']) ? date('d M Y', strtotime($c['created_at'])) : '—' ?>
                        </td>
                        <td>
                            <div style="display:flex;gap:.35rem">
                                <a href="edit_course.php?id=<?= (int)$c['id'] ?>" class="act-btn" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="POST" action="manage_lecturers.php" style="display:inline"
                                      onsubmit="return confirm(<?= json_encode('Delete "' . $c['course_name'] . '"?', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)">
                                    <input type="hidden" name="course_id" value="<?= (int)$c['id'] ?>">
                                    <button type="submit" name="delete_course" class="act-btn red" title="Delete">
                                        <i class="bi bi-trash3"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; else: ?>
                    <tr class="empty-row">
                        <td colspan="7">
                            <i class="bi bi-journal-x"></i>
                            <?= $search ? 'No courses match "' . htmlspecialchars($search) . '"' : 'No courses yet.' ?>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<?php include '../includes/footer.php'; ?>
