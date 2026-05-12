<?php
session_start();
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

// ── Handle Enrollment ─────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $course_code = trim($_POST['course_code'] ?? '');
    if ($course_code === '') {
        $_SESSION['error'] = "Please enter a course code.";
        header("Location: dashboard.php");
        exit();
    }

    $stmt = $conn->prepare("SELECT id, course_name FROM courses WHERE course_code = ? LIMIT 1");
    $stmt->bind_param("s", $course_code);
    $stmt->execute();
    $course = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$course) {
        $_SESSION['error'] = "Course code \"" . htmlspecialchars($course_code) . "\" not found.";
        header("Location: dashboard.php");
        exit();
    }

    $course_id = (int)$course['id'];

    $stmt = $conn->prepare("SELECT id FROM course_enrollments WHERE student_id = ? AND course_id = ? LIMIT 1");
    $stmt->bind_param("ii", $student_id, $course_id);
    $stmt->execute();
    $already = $stmt->get_result()->num_rows > 0;
    $stmt->close();

    if ($already) {
        $_SESSION['error'] = "You are already enrolled in " . htmlspecialchars($course['course_name']) . ".";
        header("Location: dashboard.php");
        exit();
    }

    $stmt = $conn->prepare("INSERT INTO course_enrollments (student_id, course_id, enrolled_at) VALUES (?, ?, NOW())");
    $stmt->bind_param("ii", $student_id, $course_id);

    if ($stmt->execute()) {
        $_SESSION['success'] = "Successfully enrolled in " . htmlspecialchars($course['course_name']) . "!";
    } else {
        $_SESSION['error'] = "Enrollment failed. Please try again.";
    }
    $stmt->close();
    header("Location: dashboard.php");
    exit();
}

// ── Fetch Enrolled Courses ───────────────
$stmt = $conn->prepare("
    SELECT
        c.id,
        c.course_name,
        c.course_code,
        c.description,
        l.name AS lecturer_name,
        (SELECT COUNT(*) FROM exams e WHERE e.course_id = c.id AND e.status = 'published') AS exam_count,
        ce.enrolled_at
    FROM courses c
    JOIN course_enrollments ce ON ce.course_id = c.id
    LEFT JOIN lecturers l ON l.id = c.lecturer_id
    WHERE ce.student_id = ?
    ORDER BY c.course_name ASC
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$enrolled = $stmt->get_result();
$stmt->close();

// ── Fetch Available Courses ──────────────
$stmt = $conn->prepare("
    SELECT
        c.id,
        c.course_name,
        c.course_code,
        c.description,
        l.name AS lecturer_name,
        (SELECT COUNT(*) FROM exams e WHERE e.course_id = c.id AND e.status = 'published') AS exam_count
    FROM courses c
    LEFT JOIN lecturers l ON l.id = c.lecturer_id
    WHERE c.id NOT IN (SELECT course_id FROM course_enrollments WHERE student_id = ?)
    ORDER BY c.course_name ASC
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$available = $stmt->get_result();
$stmt->close();

include "../includes/header.php";
?>

<!-- ── Styles ─────────────────────────────── -->
 <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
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
    --radius:  12px;
    --sans:    'DM Sans', sans-serif;
    --serif:   'Sora', sans-serif;
    --mono:    'DM Mono', monospace;
}

*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { background: var(--bg); color: var(--text); font-family: var(--sans); min-height: 100vh; }
.page-shell { max-width: 960px; margin: 0 auto; padding: 2.5rem 1.25rem 5rem; }

.page-header { display: flex; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; gap: 1rem; margin-bottom: 2rem; }
.page-header h1 { font-family: var(--serif); font-size: 1.55rem; font-weight: 700; color: var(--text); margin-bottom: .2rem; }
.page-header .sub { font-size: .83rem; color: var(--muted); }
.btn-back { display: inline-flex; align-items: center; gap: .4rem; padding: .48rem 1rem; border-radius: 8px; border: 1px solid var(--border); background: var(--surface); color: var(--muted); font-size: .83rem; font-weight: 600; text-decoration: none; transition: all .18s; }
.btn-back:hover { border-color: var(--accent); color: var(--accent); }

.quick-bar { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 2rem; display: flex; align-items: center; gap: .75rem; flex-wrap: wrap; }
.quick-bar label { font-size: .85rem; font-weight: 600; color: var(--muted); white-space: nowrap; }
.quick-bar input { flex: 1; min-width: 180px; background: var(--surface2); border: 1px solid var(--border); border-radius: 8px; padding: .5rem .85rem; color: var(--text); font-size: .85rem; font-family: var(--sans); outline: none; transition: border-color .2s; }
.quick-bar input::placeholder { color: var(--muted); }
.quick-bar input:focus { border-color: var(--accent); }
.btn-enroll-code { display: inline-flex; align-items: center; gap: .4rem; padding: .5rem 1.1rem; border-radius: 8px; border: none; background: var(--accent); color: #0d1117; font-size: .85rem; font-weight: 700; cursor: pointer; transition: filter .18s; white-space: nowrap; }
.btn-enroll-code:hover { filter: brightness(1.12); }

/* ── Cards ────────────────────────────── */
.section-title { font-family: var(--serif); font-size: 1rem; font-weight: 700; color: var(--text); margin-bottom: 1rem; display: flex; align-items: center; gap: .45rem; }
.section-title i { color: var(--accent); }

.courses-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(270px, 1fr)); gap: 1.1rem; }
.course-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; display: flex; flex-direction: column; transition: border-color .22s, transform .22s, box-shadow .22s; animation: fadeUp .35s ease both; }
.course-card:hover { border-color: var(--accent); transform: translateY(-3px); box-shadow: 0 8px 24px rgba(0,0,0,.4); }
@keyframes fadeUp { from{opacity:0;transform:translateY(10px)} to{opacity:1;transform:translateY(0)} }

.card-top { padding: 1rem 1.1rem .8rem; background: var(--surface2); border-bottom: 1px solid var(--border); }
.card-code { font-family: var(--mono); font-size: .75rem; font-weight: 700; color: var(--accent); text-transform: uppercase; letter-spacing: .06em; margin-bottom: .3rem; }
.card-name { font-family: var(--serif); font-size: .98rem; font-weight: 700; color: var(--text); line-height: 1.3; }

.card-meta { padding: .8rem 1.1rem; display: flex; flex-direction: column; gap: .4rem; flex: 1; }
.meta-row { display: flex; align-items: center; gap: .45rem; font-size: .81rem; color: var(--muted); }
.meta-row i { color: var(--accent); font-size: .8rem; width: 14px; }

.card-desc { padding: 0 1.1rem .7rem; font-size: .79rem; color: var(--muted); line-height: 1.5; }

.card-foot { padding: .85rem 1.1rem; border-top: 1px solid var(--border); background: var(--surface2); }
.btn-enroll-card { display: flex; align-items: center; justify-content: center; gap: .4rem; width: 100%; padding: .55rem 1rem; border-radius: 8px; border: none; background: var(--green); color: #0d1117; font-size: .86rem; font-weight: 700; cursor: pointer; transition: filter .18s; font-family: var(--sans); }
.btn-enroll-card:hover { filter: brightness(1.12); }

.empty-state { text-align: center; padding: 4rem 2rem; color: var(--muted); background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); }
.empty-state i  { font-size: 2.5rem; display: block; margin-bottom: 1rem; color: var(--border); }
.empty-state h5 { font-family: var(--serif); color: var(--text); margin-bottom: .4rem; }

@media (max-width: 600px) {
    .page-shell { padding: 1.25rem .75rem 4rem; }
    .page-header h1 { font-size: 1.3rem; }
}
</style>

<div class="page-shell">

    <!-- ── Enrollment Form ───────────────── -->
    <div class="page-header">
        <div>
            <h1><i class="bi bi-bookmark-plus-fill" style="color:var(--accent);margin-right:.4rem"></i>Enroll in a Course</h1>
            <div class="sub">Enter a course code or browse available courses below</div>
        </div>
        <a href="dashboard.php" class="btn-back"><i class="bi bi-arrow-left"></i> Dashboard</a>
    </div>

    <form method="POST" action="">
        <div class="quick-bar">
            <label for="course_code"><i class="bi bi-upc-scan"></i> Course Code:</label>
            <input type="text" name="course_code" id="course_code"
                   placeholder="e.g. CS101" required
                   value="<?= htmlspecialchars($_GET['code'] ?? '') ?>">
            <button type="submit" class="btn-enroll-code">
                <i class="bi bi-plus-circle-fill"></i> Enroll
            </button>
        </div>
    </form>

    <!-- ── My Enrolled Courses ───────────────── -->
    <div class="section-title">
        <i class="bi bi-journal-bookmark-fill"></i> My Enrolled Courses
    </div>

    <?php if ($enrolled->num_rows > 0): ?>
    <div class="courses-grid">
        <?php while ($c = $enrolled->fetch_assoc()): ?>
        <div class="course-card">
            <div class="card-top">
                <div class="card-code"><?= htmlspecialchars($c['course_code']) ?></div>
                <div class="card-name"><?= htmlspecialchars($c['course_name']) ?></div>
            </div>
            <div class="card-meta">
                <div class="meta-row">
                    <i class="bi bi-person-fill"></i>
                    <?= !empty($c['lecturer_name']) ? htmlspecialchars($c['lecturer_name']) : '<em>No lecturer assigned</em>' ?>
                </div>
                <div class="meta-row">
                    <i class="bi bi-pencil-square"></i>
                    <?= (int)$c['exam_count'] ?> published exam<?= $c['exam_count'] != 1 ? 's' : '' ?>
                </div>
                <div class="meta-row">
                    <i class="bi bi-calendar-check-fill"></i>
                    Enrolled on <?= date('d-m-Y', strtotime($c['enrolled_at'])) ?>
                </div>
            </div>
            <?php if (!empty($c['description'])): ?>
            <div class="card-desc"><?= htmlspecialchars(mb_strimwidth($c['description'], 0, 90, '…')) ?></div>
            <?php endif; ?>
            <div class="card-foot">
                <a href="take_exams.php?course_id=<?= $c['id'] ?>" class="btn-enroll-card">
                    <i class="bi bi-pencil-square"></i> View Exams
                </a>
            </div>
        </div>
        <?php endwhile; ?>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <i class="bi bi-exclamation-circle-fill" style="color:var(--red)"></i>
        <h5>No Courses Enrolled</h5>
        <p>You are not enrolled in any courses yet.</p>
    </div>
    <?php endif; ?>

    <!-- ── Available Courses ───────────────── -->
    <div class="section-title" style="margin-top:2rem;">
        <i class="bi bi-grid-3x3-gap-fill"></i> Available Courses
    </div>

    <?php if ($available->num_rows > 0): ?>
    <div class="courses-grid">
        <?php while ($c = $available->fetch_assoc()): ?>
        <div class="course-card">
            <div class="card-top">
                <div class="card-code"><?= htmlspecialchars($c['course_code']) ?></div>
                <div class="card-name"><?= htmlspecialchars($c['course_name']) ?></div>
            </div>
            <div class="card-meta">
                <div class="meta-row">
                    <i class="bi bi-person-fill"></i>
                    <?= !empty($c['lecturer_name']) ? htmlspecialchars($c['lecturer_name']) : '<em>No lecturer assigned</em>' ?>
                </div>
                <div class="meta-row">
                    <i class="bi bi-pencil-square"></i>
                    <?= (int)$c['exam_count'] ?> published exam<?= $c['exam_count'] != 1 ? 's' : '' ?>
                </div>
            </div>
            <?php if (!empty($c['description'])): ?>
            <div class="card-desc"><?= htmlspecialchars(mb_strimwidth($c['description'], 0, 90, '…')) ?></div>
            <?php endif; ?>
            <div class="card-foot">
                <form method="POST" action="">
                    <input type="hidden" name="course_code" value="<?= htmlspecialchars($c['course_code']) ?>">
                    <button type="submit" class="btn-enroll-card">
                        <i class="bi bi-plus-circle-fill"></i> Enroll in this Course
                    </button>
                </form>
            </div>
        </div>
        <?php endwhile; ?>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <i class="bi bi-check-circle-fill" style="color:var(--green)"></i>
        <h5>All Done!</h5>
        <p>You are enrolled in all available courses.</p>
    </div>
    <?php endif; ?>

</div>

<?php include "../includes/footer.php"; ?>