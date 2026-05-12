<?php
require_once '../../config/db.php';
require_once '../../includes/auth_check.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

$studentId    = (int)$_SESSION['user_id'];
$assignmentId = (int)($_POST['assignment_id'] ?? 0);
$text         = trim($_POST['submission_text'] ?? '');

if (!$assignmentId) {
    echo json_encode(['success' => false, 'message' => 'Missing assignment ID']);
    exit;
}

// Check assignment is published and not past due (unless late allowed)
$stmt = $conn->prepare("
    SELECT id, due_date, allow_late, status FROM assignments WHERE id = ?
");
$stmt->bind_param('i', $assignmentId);
$stmt->execute();
$assignment = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$assignment || $assignment['status'] !== 'published') {
    echo json_encode(['success' => false, 'message' => 'Assignment not available']);
    exit;
}

$isLate = strtotime($assignment['due_date']) < time() ? 1 : 0;
if ($isLate && !$assignment['allow_late']) {
    echo json_encode(['success' => false, 'message' => 'Submission deadline has passed']);
    exit;
}

// Check for duplicate submission
$stmt = $conn->prepare("SELECT id FROM assignment_submissions WHERE assignment_id = ? AND student_id = ?");
$stmt->bind_param('ii', $assignmentId, $studentId);
$stmt->execute();
$existing = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($existing) {
    echo json_encode(['success' => false, 'message' => 'You have already submitted this assignment']);
    exit;
}

// Handle file upload
$filePath = null;
if (!empty($_FILES['file']['name'])) {
    $uploadDir = '../../uploads/assignments/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

    $ext      = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
    $allowed  = ['pdf', 'doc', 'docx', 'txt', 'zip', 'png', 'jpg', 'jpeg'];

    if (!in_array($ext, $allowed)) {
        echo json_encode(['success' => false, 'message' => 'File type not allowed']);
        exit;
    }

    if ($_FILES['file']['size'] > 10 * 1024 * 1024) {
        echo json_encode(['success' => false, 'message' => 'File too large (max 10MB)']);
        exit;
    }

    $fileName = 'assign_' . $studentId . '_' . $assignmentId . '_' . time() . '.' . $ext;
    $filePath = 'uploads/assignments/' . $fileName;

    if (!move_uploaded_file($_FILES['file']['tmp_name'], $uploadDir . $fileName)) {
        echo json_encode(['success' => false, 'message' => 'File upload failed']);
        exit;
    }
}

// Insert submission
$stmt = $conn->prepare("
    INSERT INTO assignment_submissions
        (assignment_id, student_id, submission_text, file_path, is_late)
    VALUES (?, ?, ?, ?, ?)
");
$stmt->bind_param('iissi', $assignmentId, $studentId, $text, $filePath, $isLate);
$ok = $stmt->execute();
$stmt->close();

echo json_encode([
    'success' => $ok,
    'message' => $ok ? 'Assignment submitted successfully' : 'Submission failed',
    'is_late' => (bool)$isLate,
]);