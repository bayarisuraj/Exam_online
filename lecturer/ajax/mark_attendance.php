<?php
require '../../config/db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $student_id = intval($_POST['student_id']);
    $course_id  = intval($_POST['course_id']);
    $date       = $_POST['date'];
    $status     = $_POST['status']; // present / absent

    // Basic validation
    if (!$student_id || !$course_id || !$date || !$status) {
        echo json_encode([
            "success" => false,
            "message" => "Invalid input"
        ]);
        exit;
    }

    $stmt = $conn->prepare("
        INSERT INTO attendance (student_id, course_id, date, status)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE status = ?
    ");

    $stmt->bind_param("iisss", $student_id, $course_id, $date, $status, $status);

    if ($stmt->execute()) {
        echo json_encode([
            "success" => true,
            "message" => "Attendance saved"
        ]);
    } else {
        echo json_encode([
            "success" => false,
            "message" => "Database error"
        ]);
    }
}