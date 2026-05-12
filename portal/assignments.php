<?php 
session_status() === PHP_SESSION_ACTIVE ?: session_start();
include "_layout.php";
require_once "../config/db.php";



/* ───── SECURITY CHECK ───── */
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
?>

<style>
.assign-wrap {
    max-width: 1000px;
    margin: 0 auto;
}

.title {
    font-size: 1.5rem;
    font-weight: 700;
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
    gap: .5rem;
    color: #1a2e35;
}

/* Card */
.card {
    background: #fff;
    border: 1px solid #c0dfe0;
    border-radius: 14px;
    padding: 1.2rem;
    box-shadow: 0 3px 12px rgba(0,0,0,0.06);
}

/* Assignment item */
.assign-item {
    border: 1px solid #e1eeee;
    border-radius: 12px;
    padding: 1rem;
    margin-bottom: .8rem;
    transition: .2s ease;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.assign-item:hover {
    background: #f4f9f9;
    transform: translateY(-2px);
}

.course {
    font-weight: 700;
    color: #1f3b3d;
}

.meta {
    font-size: .85rem;
    color: #6b7c8d;
    margin-top: .2rem;
}

.btn {
    padding: .5rem .9rem;
    background: #3d8b8d;
    color: #fff;
    border-radius: 10px;
    text-decoration: none;
    font-size: .85rem;
    font-weight: 600;
    transition: .2s;
}

.btn:hover {
    background: #2d6e70;
    transform: translateX(3px);
}

.empty {
    text-align: center;
    color: #7b8f99;
    padding: 2rem;
}
</style>

<div class="assign-wrap">

    <div class="title">
        📂 My Assignments
    </div>

    <div class="card">

        <?php
        /* ───── FETCH ASSIGNMENTS FROM LECTURERS ───── */
        $sql = "
            SELECT 
                a.id,
                a.title,
                a.description,
                a.due_date,
                c.course_name,
                c.course_code
            FROM assignments a
            JOIN courses c ON c.id = a.course_id
            JOIN enrollments ce ON ce.course_id = c.id
            WHERE ce.student_id = ?
            ORDER BY a.due_date DESC
        ";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0):
        ?>
            <div class="empty">
                No assignments have been posted by your lecturers yet.
            </div>
        <?php else: ?>

            <?php while ($row = $result->fetch_assoc()): ?>
                <div class="assign-item">

                    <div>
                        <div class="course">
                            <?= htmlspecialchars($row['course_code']) ?> - 
                            <?= htmlspecialchars($row['course_name']) ?>
                        </div>

                        <div style="font-weight:600; margin-top:.3rem;">
                            <?= htmlspecialchars($row['title']) ?>
                        </div>

                        <div class="meta">
                            Due: <?= htmlspecialchars($row['due_date']) ?>
                        </div>
                    </div>

                    <a class="btn" href="view_assignment.php?id=<?= $row['id'] ?>">
                        View Assignment
                    </a>
                    <span class="meta">No file</span>
                </div>
            <?php endwhile; ?>

        <?php endif; ?>

    </div>
</div>

<?php include "../includes/footer.php"; ?>