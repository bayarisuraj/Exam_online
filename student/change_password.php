<?php
session_start();

// Only allow logged-in students
if(!isset($_SESSION['role']) || $_SESSION['role'] != "student"){
    header("Location: ../auth/login.php");
    exit();
}

$student_id = $_SESSION['user_id'] ?? null;
require_once "../config/db.php";

if(!$student_id){
    die("Student not logged in.");
}

// Handle form submission
if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // Fetch current password hash
    $stmt = $conn->prepare("SELECT password FROM students WHERE id = ?");
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();

    if(!$result){
        $error = "Student not found.";
    } elseif(!password_verify($current_password, $result['password'])){
        $error = "Current password is incorrect.";
    } elseif($new_password !== $confirm_password){
        $error = "New passwords do not match.";
    } else {
        // Hash new password
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

        // Update database
        $stmt = $conn->prepare("UPDATE students SET password = ? WHERE id = ?");
        $stmt->bind_param("si", $hashed_password, $student_id);
        $stmt->execute();

        if($stmt->affected_rows >= 0){
            $success = "Password changed successfully!";
        } else {
            $error = "Password update failed. Try again.";
        }
    }
}
?>

<?php include "../includes/header.php"; ?>

<div class="container mt-5">
    <h2 class="text-center mb-4"><i class="bi bi-key-fill"></i> Change Password</h2>

    <?php if(isset($success)): ?>
        <div class="alert alert-success text-center"><?= htmlspecialchars($success) ?></div>
    <?php elseif(isset($error)): ?>
        <div class="alert alert-danger text-center"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" class="mx-auto" style="max-width:500px;">
        <div class="mb-3">
            <label for="current_password" class="form-label">Current Password</label>
            <input type="password" class="form-control" id="current_password" name="current_password" required>
        </div>
        <div class="mb-3">
            <label for="new_password" class="form-label">New Password</label>
            <input type="password" class="form-control" id="new_password" name="new_password" required>
        </div>
        <div class="mb-3">
            <label for="confirm_password" class="form-label">Confirm New Password</label>
            <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
        </div>
        <button type="submit" class="btn btn-gradient w-100"><i class="bi bi-save-fill"></i> Update Password</button>
    </form>
</div>

<style>
.btn-gradient {
    background: linear-gradient(135deg, #ff416c 0%, #ff4b2b 100%);
    color: #fff;
    font-weight: bold;
    border-radius: 50px;
    padding: 10px 20px;
    transition: transform 0.3s, box-shadow 0.3s;
}
.btn-gradient:hover {
    transform: translateY(-3px);
    box-shadow: 0 6px 15px rgba(0,0,0,0.2);
}
</style>

<?php include "../includes/footer.php"; ?>