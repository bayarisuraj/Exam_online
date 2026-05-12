<?php include "_layout.php"; 
require_once "../config/db.php";

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];
?>

<h2>📚 Courses</h2>

<div class="card">

<?php
if ($role === 'lecturer') {
    $sql = "SELECT * FROM courses WHERE lecturer_id = $user_id";
} else {
    $sql = "SELECT c.* FROM courses c 
            JOIN course_enrollments e ON e.course_id = c.id 
            WHERE e.student_id = $user_id";
}

$result = $conn->query($sql);

while ($row = $result->fetch_assoc()):
?>
    <p>📘 <?= $row['course_code'] ?> - <?= $row['course_name'] ?></p>
<?php endwhile; ?>

</div>

<?php include "../includes/footer.php"; ?>