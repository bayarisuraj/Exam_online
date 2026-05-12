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

// Fetch student details
$stmt = $conn->prepare("SELECT * FROM students WHERE id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
$student = $result->fetch_assoc();

if(!$student){
    die("Student not found.");
}

// Handle form submission
if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $program = trim($_POST['program'] ?? '');

    // Basic validation
    if(empty($name) || empty($email)){
        $error = "Name and Email are required.";
    } elseif(!filter_var($email, FILTER_VALIDATE_EMAIL)){
        $error = "Invalid email format.";
    } else {
        $stmt = $conn->prepare("UPDATE students SET name = ?, email = ?, program = ? WHERE id = ?");
        $stmt->bind_param("sssi", $name, $email, $program, $student_id);
        $stmt->execute();

        if($stmt->affected_rows >= 0){
            $success = "Profile updated successfully!";
            // Refresh student data
            $stmt = $conn->prepare("SELECT * FROM students WHERE id = ?");
            $stmt->bind_param("i", $student_id);
            $stmt->execute();
            $student = $stmt->get_result()->fetch_assoc();
        } else {
            $error = "No changes were made.";
        }
    }
}
?>

<?php include "../includes/header.php"; ?>

<div class="container mt-5">
    <h2 class="text-center mb-4"><i class="bi bi-pencil-square"></i> Edit Profile</h2>

    <?php if(isset($success)): ?>
        <div class="alert alert-success text-center"><?= htmlspecialchars($success) ?></div>
    <?php elseif(isset($error)): ?>
        <div class="alert alert-danger text-center"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" class="mx-auto" style="max-width:600px;">
        <div class="mb-3">
            <label for="name" class="form-label">Full Name</label>
            <input type="text" class="form-control" id="name" name="name" value="<?= htmlspecialchars($student['name']) ?>" required>
        </div>
        <div class="mb-3">
            <label for="email" class="form-label">Email Address</label>
            <input type="email" class="form-control" id="email" name="email" value="<?= htmlspecialchars($student['email']) ?>" required>
        </div>
        <div class="mb-3">
            <label for="program" class="form-label">Program</label>
            <input type="text" class="form-control" id="program" name="program" value="<?= htmlspecialchars($student['program']) ?>">
        </div>
        <button type="submit" class="btn btn-gradient w-100"><i class="bi bi-save-fill"></i> Save Changes</button>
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