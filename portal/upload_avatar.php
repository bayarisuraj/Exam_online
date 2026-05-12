<?php
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit();
}

$student_id = (int)($_SESSION['user_id'] ?? 0);
if (!$student_id) {
    header("Location: ../auth/login.php");
    exit();
}

require_once "../config/db.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_FILES['avatar'])) {
    header("Location: profile.php");
    exit();
}

$file     = $_FILES['avatar'];
$allowed  = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$max_size = 2 * 1024 * 1024; // 2MB

// Validate
if ($file['error'] !== UPLOAD_ERR_OK) {
    header("Location: profile.php?upload_error=" . urlencode("Upload failed. Please try again."));
    exit();
}
if (!in_array($file['type'], $allowed)) {
    header("Location: profile.php?upload_error=" . urlencode("Only JPG, PNG, GIF, and WEBP images are allowed."));
    exit();
}
if ($file['size'] > $max_size) {
    header("Location: profile.php?upload_error=" . urlencode("Image must be under 2MB."));
    exit();
}

// Create upload directory if it doesn't exist
$upload_dir = "../uploads/avatars/";
if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0755, true);
}

// Delete old avatar if it exists
$old = $conn->query("SELECT avatar FROM students WHERE id = $student_id")->fetch_assoc()['avatar'] ?? '';
if ($old && $old !== 'avatar.png' && file_exists($upload_dir . $old)) {
    unlink($upload_dir . $old);
}

// Save new file
$ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
$filename = 'student_' . $student_id . '_' . time() . '.' . strtolower($ext);
$dest     = $upload_dir . $filename;

if (!move_uploaded_file($file['tmp_name'], $dest)) {
    header("Location: profile.php?upload_error=" . urlencode("Could not save image. Check server permissions."));
    exit();
}

// Update database
$stmt = $conn->prepare("UPDATE students SET avatar = ? WHERE id = ?");
$stmt->bind_param("si", $filename, $student_id);
$stmt->execute();
$stmt->close();

// ── Update session so navbar shows new image immediately ──────────
$_SESSION['profile_image'] = 'uploads/avatars/' . $filename;

header("Location: profile.php?upload_success=1");
exit();