<?php
require '../../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_id = $_POST['student_id'];
    $course_id = $_POST['course_id'];

    // Example: 30% assignment + 20% attendance
    $assignment = $conn->query("
        SELECT AVG(score) as avg_score
        FROM submissions
        WHERE student_id = $student_id
    ")->fetch_assoc()['avg_score'];

    $attendance = $conn->query("
        SELECT 
        (SUM(status='present') / COUNT(*)) * 100 as percent
        FROM attendance
        WHERE student_id = $student_id AND course_id = $course_id
    ")->fetch_assoc()['percent'];

    $ca = ($assignment * 0.3) + ($attendance * 0.2);

    echo json_encode([
        "success" => true,
        "ca" => round($ca, 2)
    ]);
}