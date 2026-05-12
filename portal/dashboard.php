<?php include "_layout.php"; 
require_once "../config/db.php";

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];
?>

<h2 style="margin-bottom: 1rem;">📊 Dashboard</h2>

<style>
/* ─── GRID ───────────────────────── */
.card-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 1.2rem;
}

/* ─── CARD ───────────────────────── */
.card {
    background: #ffffff;
    border-radius: 16px;
    padding: 1.2rem;
    box-shadow: 0 6px 18px rgba(0,0,0,0.06);
    border: 1px solid #eef2f5;
    transition: all 0.2s ease;
    position: relative;
    overflow: hidden;
}

.card:hover {
    transform: translateY(-4px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.08);
}

/* ─── CARD HEADER ───────────────── */
.card h3 {
    margin: 0;
    font-size: 1rem;
    color: #1f3b3d;
    display: flex;
    align-items: center;
    gap: .4rem;
}

/* ─── NUMBER STYLE ───────────────── */
.card .number {
    font-size: 2rem;
    font-weight: 700;
    margin-top: .6rem;
    color: #3d8b8d;
}

/* ─── TEXT ───────────────────────── */
.card p {
    margin: .5rem 0 0;
    font-size: .85rem;
    color: #6b7c8d;
}

/* ─── SMALL BADGE ───────────────── */
.badge {
    position: absolute;
    top: 12px;
    right: 12px;
    background: #eaf5f5;
    color: #2d6e70;
    padding: .2rem .6rem;
    font-size: .7rem;
    border-radius: 20px;
    font-weight: 600;
}
</style>

<div class="card-grid">

<?php if ($role === 'student'): ?>

    <?php
    $q = $conn->query("SELECT COUNT(*) as total FROM course_enrollments WHERE student_id = $user_id");
    $courses = $q->fetch_assoc()['total'];

    $q2 = $conn->query("SELECT COUNT(*) as total FROM attendance WHERE student_id = $user_id");
    $attendance = $q2->fetch_assoc()['total'];
    ?>

    <div class="card">
        <span class="badge">Courses</span>
        <h3>📚 My Courses</h3>
        <div class="number"><?= $courses ?></div>
        <p>Enrolled courses</p>
    </div>

    <div class="card">
        <span class="badge">Attendance</span>
        <h3>📋 Attendance</h3>
        <div class="number"><?= $attendance ?></div>
        <p>Recorded sessions</p>
    </div>

    <div class="card">
        <span class="badge">Tasks</span>
        <h3>📝 Assignments</h3>
        <p>Submit and track your work</p>
    </div>

<?php else: ?>

    <?php
    $q = $conn->query("SELECT COUNT(*) as total FROM courses WHERE lecturer_id = $user_id");
    $courses = $q->fetch_assoc()['total'];

    $q2 = $conn->query("SELECT COUNT(*) as total FROM attendance WHERE lecturer_id = $user_id");
    $attendance = $q2->fetch_assoc()['total'];
    ?>

    <div class="card">
        <span class="badge">Courses</span>
        <h3>📚 Courses Managed</h3>
        <div class="number"><?= $courses ?></div>
        <p>Total assigned courses</p>
    </div>

    <div class="card">
        <span class="badge">Attendance</span>
        <h3>📋 Attendance</h3>
        <div class="number"><?= $attendance ?></div>
        <p>Sessions recorded</p>
    </div>

    <div class="card">
        <span class="badge">Tools</span>
        <h3>🛠 Quick Actions</h3>
        <p>Manage exams, results & students</p>
    </div>

<?php endif; ?>

</div>

<?php include "../includes/footer.php"; ?>