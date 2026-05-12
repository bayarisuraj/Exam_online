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
.att-wrap {
    max-width: 900px;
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
    padding: 1.3rem;
    box-shadow: 0 3px 12px rgba(0,0,0,0.06);
}

/* Attendance items */
.att-item {
    padding: .8rem 1rem;
    border-radius: 10px;
    border: 1px solid #e1eeee;
    margin-bottom: .7rem;
    display: flex;
    justify-content: space-between;
    align-items: center;
    transition: .2s ease;
}

.att-item:hover {
    background: #f4f9f9;
    transform: translateX(3px);
}

.course {
    font-weight: 600;
    color: #1f3b3d;
}

.status {
    font-size: .85rem;
    font-weight: 700;
    padding: .3rem .7rem;
    border-radius: 20px;
}

/* status colors */
.present { background:#e8f5e9; color:#2e7d5e; }
.absent  { background:#fdecea; color:#c0392b; }
.late    { background:#fff8e1; color:#d29922; }
.excused { background:#e3f2fd; color:#1565c0; }

.empty {
    text-align: center;
    color: #7b8f99;
    padding: 2rem 0;
}
</style>

<div class="att-wrap">

    <div class="title">
        📋 My Attendance
    </div>

    <div class="card">

        <?php
        $sql = "
            SELECT c.course_name, c.course_code, a.status, a.session_date
            FROM attendance a
            JOIN courses c ON c.id = a.course_id
            WHERE a.student_id = ?
            ORDER BY a.session_date DESC
        ";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0):
        ?>
            <div class="empty">
                No attendance records found yet.
            </div>
        <?php else: ?>

            <?php while ($row = $result->fetch_assoc()): ?>
                <div class="att-item">
                    <div>
                        <div class="course">
                            <?= htmlspecialchars($row['course_code']) ?> - 
                            <?= htmlspecialchars($row['course_name']) ?>
                        </div>
                        <small style="color:#7b8f99;">
                            <?= $row['session_date'] ?>
                        </small>
                    </div>

                    <div class="status <?= $row['status'] ?>">
                        <?= ucfirst($row['status']) ?>
                    </div>
                </div>
            <?php endwhile; ?>

        <?php endif; ?>

    </div>
</div>

<?php include "../includes/footer.php"; ?>