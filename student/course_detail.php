<?php
session_start();
if(!isset($_SESSION['role']) || $_SESSION['role'] != 'student'){
    header("Location: ../auth/login.php");
    exit();
}

require_once "../config/db.php";

$student_id = (int)($_SESSION['user_id'] ?? 0);
$course_id  = (int)($_GET['course_id'] ?? 0);

if(!$student_id || !$course_id){
    header("Location: my_courses.php");
    exit();
}

// ── Verify student is enrolled in this course ──
$stmt = $conn->prepare("
    SELECT c.id, c.course_name, c.course_code, c.description,
           l.name AS lecturer_name, l.department,
           ce.enrolled_at
    FROM courses c
    JOIN course_enrollments ce ON c.id = ce.course_id
    JOIN lecturers l ON c.lecturer_id = l.id
    WHERE c.id = ? AND ce.student_id = ?
    LIMIT 1
");
$stmt->bind_param("ii", $course_id, $student_id);
$stmt->execute();
$course = $stmt->get_result()->fetch_assoc();
$stmt->close();

if(!$course){
    $_SESSION['error'] = "Course not found or you are not enrolled.";
    header("Location: my_courses.php");
    exit();
}

// ── Fetch exams for this course (published only) ──
$stmt = $conn->prepare("
    SELECT
        e.id, e.title, e.exam_date, e.duration, e.total_marks,
        (SELECT COUNT(*) FROM results r
         WHERE r.exam_id = e.id AND r.student_id = ?) AS attempted,
        (SELECT r.score FROM results r
         WHERE r.exam_id = e.id AND r.student_id = ?
         LIMIT 1) AS score
    FROM exams e
    WHERE e.course_id = ? AND e.status = 'published'
    ORDER BY e.exam_date ASC
");
$stmt->bind_param("iii", $student_id, $student_id, $course_id);
$stmt->execute();
$exams       = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$exam_count  = count($exams);
$stmt->close();

// ── Stats ──
$completed = array_filter($exams, fn($e) => $e['attempted'] > 0);
$completed_count = count($completed);
$pending_count   = $exam_count - $completed_count;
?>

<?php include('../includes/header.php'); ?>

<style>
/* ── Course Banner ── */
.course-banner {
    background: linear-gradient(135deg, #6a11cb 0%, #2575fc 100%);
    border-radius: 16px;
    padding: 1.6rem 2rem;
    color: #fff;
    margin-bottom: 1.5rem;
}
.course-banner h3  { font-weight: 700; margin-bottom: 0.3rem; }
.course-banner .meta { font-size: 0.88rem; opacity: 0.88; }

/* ── Stat Pills ── */
.stat-pill {
    background: rgba(255,255,255,0.2);
    border-radius: 20px;
    padding: 4px 14px;
    font-size: 0.83rem;
    font-weight: 600;
    color: #fff;
    display: inline-block;
}

/* ── Exam Card ── */
.exam-card {
    border-radius: 14px;
    border: none;
    box-shadow: 0 4px 14px rgba(0,0,0,0.08);
    transition: transform 0.3s ease, box-shadow 0.3s ease;
    overflow: hidden;
}
.exam-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 12px 28px rgba(0,0,0,0.14);
}
.exam-card .card-header {
    font-weight: 600;
    font-size: 0.95rem;
    padding: 0.85rem 1.1rem;
}
.exam-card .card-body p {
    font-size: 0.88rem;
    margin-bottom: 0.4rem;
    color: #555;
}
.exam-card .card-body i { color: #6a11cb; width: 18px; }

/* ── Score Badge ── */
.score-badge {
    font-size: 0.8rem;
    padding: 3px 10px;
    border-radius: 20px;
    font-weight: 700;
}

/* ── Empty State ── */
.empty-state {
    text-align: center;
    padding: 3.5rem 1rem;
    color: #aaa;
}
.empty-state i { font-size: 3rem; display: block; margin-bottom: 0.8rem; }
</style>

<div class="container-fluid px-4 py-4">

    <!-- Course Banner -->
    <div class="course-banner">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
            <div>
                <h3>
                    <i class="bi bi-journal-text me-2"></i>
                    <?= htmlspecialchars($course['course_name']) ?>
                    <small class="fs-6 opacity-75 ms-2">(<?= htmlspecialchars($course['course_code']) ?>)</small>
                </h3>
                <div class="meta d-flex flex-wrap gap-3 mt-1">
                    <span><i class="bi bi-person-fill me-1"></i><?= htmlspecialchars($course['lecturer_name']) ?></span>
                    <?php if($course['department']): ?>
                    <span><i class="bi bi-building me-1"></i><?= htmlspecialchars($course['department']) ?></span>
                    <?php endif; ?>
                    <span><i class="bi bi-calendar3 me-1"></i>Enrolled <?= date("d M Y", strtotime($course['enrolled_at'])) ?></span>
                </div>
                <?php if($course['description']): ?>
                <p class="mt-2 mb-0" style="font-size:0.88rem; opacity:0.85;">
                    <?= htmlspecialchars($course['description']) ?>
                </p>
                <?php endif; ?>
            </div>
            <div class="d-flex flex-column gap-2 align-items-end">
                <div class="d-flex gap-2 flex-wrap justify-content-end">
                    <span class="stat-pill"><i class="bi bi-pencil-square me-1"></i><?= $exam_count ?> Exam<?= $exam_count !== 1 ? 's' : '' ?></span>
                    <span class="stat-pill"><i class="bi bi-check-circle me-1"></i><?= $completed_count ?> Done</span>
                    <span class="stat-pill"><i class="bi bi-hourglass-split me-1"></i><?= $pending_count ?> Pending</span>
                </div>
                <a href="my_courses.php" class="btn btn-light btn-sm mt-1">
                    <i class="bi bi-arrow-left"></i> Back to Courses
                </a>
            </div>
        </div>
    </div>

    <!-- Exams Section -->
    <h5 class="fw-bold mb-3">
        <i class="bi bi-file-earmark-text text-primary"></i> Exams
    </h5>

    <?php if($exam_count > 0): ?>
    <div class="row g-4">
        <?php foreach($exams as $exam):
            $attempted  = (int)$exam['attempted'];
            $score      = $exam['score'] ?? null;
            $total      = (int)$exam['total_marks'];
            $now        = new DateTime();
            $start      = new DateTime($exam['exam_date']);
            $end        = clone $start;
            $end->modify("+{$exam['duration']} minutes");

            if($attempted > 0){
                $status       = 'Completed';
                $status_color = 'success';
            } elseif($now < $start){
                $status       = 'Upcoming';
                $status_color = 'secondary';
            } elseif($now >= $start && $now <= $end){
                $status       = 'Active';
                $status_color = 'success';
            } else {
                $status       = 'Expired';
                $status_color = 'danger';
            }

            $pct         = ($score !== null && $total > 0) ? round(($score / $total) * 100) : 0;
            $scoreColor  = $pct >= 70 ? 'success' : ($pct >= 50 ? 'warning' : 'danger');
        ?>
        <div class="col-xl-3 col-lg-4 col-md-6">
            <div class="card exam-card h-100">
                <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                    <span><?= htmlspecialchars($exam['title']) ?></span>
                    <span class="badge bg-<?= $status_color ?>"><?= $status ?></span>
                </div>
                <div class="card-body">
                    <p><i class="bi bi-calendar-event"></i> <?= date("d M Y, H:i", strtotime($exam['exam_date'])) ?></p>
                    <p><i class="bi bi-stopwatch"></i> <?= $exam['duration'] ?> min</p>
                    <p><i class="bi bi-award"></i> <?= $total ?> marks</p>
                    <?php if($score !== null): ?>
                    <p>
                        <i class="bi bi-bar-chart"></i>
                        Score: <span class="score-badge bg-<?= $scoreColor ?> text-white">
                            <?= $score ?>/<?= $total ?> (<?= $pct ?>%)
                        </span>
                    </p>
                    <?php endif; ?>
                </div>
                <div class="card-footer bg-white border-0 pb-3 text-center">
                    <?php if($attempted > 0): ?>
                        <a href="view_result.php?exam_id=<?= $exam['id'] ?>"
                           class="btn btn-info w-100 text-white">
                            <i class="bi bi-eye"></i> View Result
                        </a>
                    <?php elseif($status === 'Active'): ?>
                        <a href="take_exams.php?exam_id=<?= $exam['id'] ?>"
                           class="btn btn-success w-100">
                            <i class="bi bi-pencil-fill"></i> Take Exam
                        </a>
                    <?php else: ?>
                        <button class="btn btn-secondary w-100" disabled>
                            <?= $status ?>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <?php else: ?>
    <div class="empty-state">
        <i class="bi bi-file-earmark-x text-muted"></i>
        <h6 class="text-muted">No exams scheduled yet</h6>
        <p class="text-muted small">Check back later for upcoming exams in this course.</p>
    </div>
    <?php endif; ?>

</div>

<?php include('../includes/footer.php'); ?>