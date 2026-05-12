<?php
require '../../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submission_id = $_POST['submission_id'];
    $score = $_POST['score'];
    $feedback = $_POST['feedback'];

    $stmt = $conn->prepare("
        UPDATE submissions
        SET score = ?, feedback = ?
        WHERE id = ?
    ");

    $stmt->bind_param("isi", $score, $feedback, $submission_id);

    if ($stmt->execute()) {
        echo json_encode(["success" => true]);
    } else {
        echo json_encode(["success" => false]);
    }
}