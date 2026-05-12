<?php 
session_status() === PHP_SESSION_ACTIVE ?: session_start();

require_once "../config/db.php";
include "_layout.php";

/* ───── SECURITY CHECK ───── */
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
?>

<style>
.quiz-wrap {
    max-width: 1000px;
    margin: 0 auto;
}

.title {
    font-size: 1.6rem;
    font-weight: 800;
    margin-bottom: 1.2rem;
    color: #1a2e35;
}

.card {
    background: #fff;
    border: 1px solid #c0dfe0;
    border-radius: 14px;
    padding: 1.2rem;
    box-shadow: 0 4px 14px rgba(0,0,0,0.06);
}

.quiz-item {
    border: 1px solid #e1eeee;
    border-radius: 12px;
    padding: 1rem;
    margin-bottom: .9rem;
    display: flex;
    justify-content: space-between;
    align-items: center;
    transition: .2s;
}

.quiz-item:hover {
    background: #f4f9f9;
    transform: translateY(-2px);
}

.course {
    font-weight: 700;
    color: #1f3b3d;
}

.title-text {
    font-weight: 600;
    margin-top: .3rem;
}

.meta {
    font-size: .85rem;
    color: #6b7c8d;
    margin-top: .4rem;
    line-height: 1.4;
}

.btn {
    padding: .55rem .95rem;
    background: #3d8b8d;
    color: #fff;
    border-radius: 10px;
    text-decoration: none;
    font-size: .85rem;
    font-weight: 600;
    transition: .2s;
    white-space: nowrap;
}

.btn:hover {
    background: #2d6e70;
    transform: translateX(3px);
}

.badge {
    display: inline-block;
    padding: .25rem .6rem;
    border-radius: 20px;
    font-size: .75rem;
    font-weight: 700;
    margin-top: .4rem;
}

.active { background: #e8f5e9; color: #2e7d5e; }
.upcoming { background: #fff8e1; color: #d29922; }
.closed { background: #fdecea; color: #c0392b; }

.empty {
    text-align: center;
    color: #7b8f99;
    padding: 2rem;
}
</style>

<div class="quiz-wrap">

    <div class="title">🧪 My Quizzes</div>

    <div class="card">

<?php
/* ───── FIXED QUERY ───── */
$sql = "
    SELECT 
        q.id,
        q.title,
        q.instructions,
        q.total_marks,
        q.duration_minutes,
        q.available_from,
        q.available_until,
        q.status,
        c.course_name,
        c.course_code
    FROM quizzes q
    JOIN courses c ON c.id = q.course_id
    JOIN enrollments ce ON ce.course_id = c.id
    WHERE ce.student_id = ?
    AND q.status = 'published'
    ORDER BY q.available_from DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0):
?>

        <div class="empty">
            No quizzes available yet.
        </div>

<?php else: ?>

    <?php while ($row = $result->fetch_assoc()): ?>

        <?php
        $now = date("Y-m-d H:i:s");
        $status = "upcoming";

        if ($now >= $row['available_from'] && $now <= $row['available_until']) {
            $status = "active";
        } elseif ($now > $row['available_until']) {
            $status = "closed";
        }
        ?>

        <div class="quiz-item">

            <div>

                <div class="course">
                    <?= htmlspecialchars($row['course_code']) ?> - 
                    <?= htmlspecialchars($row['course_name']) ?>
                </div>

                <div class="title-text">
                    <?= htmlspecialchars($row['title']) ?>
                </div>

                <div class="meta">
                    Marks: <?= htmlspecialchars($row['total_marks']) ?> <br>
                    Duration: <?= htmlspecialchars($row['duration_minutes']) ?> mins <br>
                    <?= date("d M Y H:i", strtotime($row['available_from'])) ?> 
                    → 
                    <?= date("d M Y H:i", strtotime($row['available_until'])) ?>
                </div>

                <div class="badge <?= $status ?>">
                    <?= strtoupper($status) ?>
                </div>

            </div>

            <?php if ($status === "active"): ?>
                <a class="btn" href="take_quiz.php?id=<?= $row['id'] ?>">
                    Start Quiz
                </a>
            <?php else: ?>
                <span class="btn" style="opacity:.5; pointer-events:none;">
                    Locked
                </span>
            <?php endif; ?>

        </div>

    <?php endwhile; ?>

<?php endif; ?>

    </div>
</div>

<?php include "../includes/footer.php"; ?>