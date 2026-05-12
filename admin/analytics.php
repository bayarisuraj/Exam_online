<?php
session_start();
require_once "../config/db.php";

if(!isset($_SESSION['role']) || $_SESSION['role'] != "admin"){
    header("Location: ../auth/login.php");
    exit();
}

// =======================
// FETCH STATS FOR CHARTS
// =======================
$student_growth = [];
$res = $conn->query("SELECT DATE(created_at) AS day, COUNT(*) AS total FROM students GROUP BY DATE(created_at) ORDER BY day ASC LIMIT 30");
while($row = $res->fetch_assoc()){
    $student_growth['labels'][] = $row['day'];
    $student_growth['data'][] = $row['total'];
}

$course_distribution = [];
$res = $conn->query("
    SELECT course_name AS name, 
           (SELECT COUNT(*) FROM enrollments e WHERE e.course_id=c.id) AS enrolled 
    FROM courses c
");
while($row = $res->fetch_assoc()){
    $course_distribution['labels'][] = $row['name'];
    $course_distribution['data'][] = $row['enrolled'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Analytics - Admin</title>
<link rel="stylesheet" href="../assets/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
<?php include '../includes/header.php'; ?> <!-- reuse sidebar -->

<main class="p-4">
    <h2><i class="bi bi-bar-chart-line"></i> Analytics Dashboard</h2>

    <div class="row mt-4">
        <div class="col-md-6 mb-4">
            <div class="card shadow-sm">
                <div class="card-header">
                    <i class="bi bi-graph-up-arrow"></i> Student Growth (Last 30 Days)
                </div>
                <div class="card-body">
                    <canvas id="studentGrowthChart"></canvas>
                </div>
            </div>
        </div>

        <div class="col-md-6 mb-4">
            <div class="card shadow-sm">
                <div class="card-header">
                    <i class="bi bi-journal-bookmark"></i> Enrollments per Course
                </div>
                <div class="card-body">
                    <canvas id="courseChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Optional: Quick stats cards with icons -->
    <div class="row mt-4">
        <div class="col-md-4 mb-4">
            <div class="card text-center shadow-sm">
                <div class="card-body">
                    <i class="bi bi-people-fill fs-2 text-primary"></i>
                    <h5 class="card-title mt-2">Total Students</h5>
                    <p class="card-text fs-4"><?= $conn->query("SELECT COUNT(*) FROM students")->fetch_row()[0] ?></p>
                </div>
            </div>
        </div>
        <div class="col-md-4 mb-4">
            <div class="card text-center shadow-sm">
                <div class="card-body">
                    <i class="bi bi-book-half fs-2 text-success"></i>
                    <h5 class="card-title mt-2">Total Courses</h5>
                    <p class="card-text fs-4"><?= $conn->query("SELECT COUNT(*) FROM courses")->fetch_row()[0] ?></p>
                </div>
            </div>
        </div>
        <div class="col-md-4 mb-4">
            <div class="card text-center shadow-sm">
                <div class="card-body">
                    <i class="bi bi-person-check-fill fs-2 text-warning"></i>
                    <h5 class="card-title mt-2">Active Enrollments</h5>
                    <p class="card-text fs-4"><?= $conn->query("SELECT COUNT(*) FROM enrollments")->fetch_row()[0] ?></p>
                </div>
            </div>
        </div>
    </div>

</main>

<script>
const studentData = <?= json_encode($student_growth) ?>;
const courseData = <?= json_encode($course_distribution) ?>;

new Chart(document.getElementById('studentGrowthChart'), {
    type: 'line',
    data: {
        labels: studentData.labels || [],
        datasets: [{
            label: 'New Students',
            data: studentData.data || [],
            borderColor: 'rgba(111,66,193,1)',
            backgroundColor: 'rgba(111,66,193,0.2)',
            fill:true
        }]
    },
    options: { responsive:true, plugins:{legend:{display:true}}}
});

new Chart(document.getElementById('courseChart'), {
    type: 'bar',
    data: {
        labels: courseData.labels || [],
        datasets: [{
            label: 'Enrollments',
            data: courseData.data || [],
            backgroundColor: 'rgba(0,123,255,0.7)',
            borderColor: 'rgba(0,123,255,1)',
            borderWidth:1
        }]
    },
    options: { responsive:true, plugins:{legend:{display:true}}}
});
</script>
</body>
</html>