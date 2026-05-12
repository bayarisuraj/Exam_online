<?php
session_start();

// Only allow logged-in students
if(!isset($_SESSION['role']) || $_SESSION['role'] != "student"){
    header("Location: ../auth/login.php");
    exit();
}

$student_id = $_SESSION['user_id'] ?? null;
$username   = $_SESSION['name'] ?? $_SESSION['username'] ?? "Student";

if(!$student_id){
    header("Location: ../auth/login.php");
    exit();
}

require_once "../config/db.php";

// Fetch student details
$stmt = $conn->prepare("SELECT * FROM students WHERE id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();

if(!$student){
    die("Student not found.");
}

// ── Resolve avatar path ──
$avatar = $student['avatar'] ?? '';
if(!$avatar || $avatar === 'avatar.png' || !file_exists("../uploads/avatars/" . $avatar)){
    $avatarSrc = "../assets/img/avatar.png";
} else {
    $avatarSrc = "../uploads/avatars/" . htmlspecialchars($avatar);
}
?>

<?php include "../includes/header.php"; ?>

<style>
:root {
    --teal:        #3d8b8d;
    --teal-dark:   #2d6e70;
    --teal-light:  #56a8aa;
    --teal-pale:   #eaf5f5;
    --teal-border: #c0dfe0;
}

/* ── Profile Card ── */
.profile-card {
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    overflow: hidden;
    transition: transform 0.3s ease, box-shadow 0.3s ease;
}
.profile-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 16px 40px rgba(0,0,0,0.14);
}

/* ── Cover Banner ── */
.profile-cover {
    height: 120px;
    background: linear-gradient(135deg, var(--teal-dark) 0%, var(--teal) 60%, var(--teal-light) 100%);
}

/* ── Avatar ── */
.avatar-wrap {
    position: relative;
    display: inline-block;
    cursor: pointer;
}
.profile-avatar {
    width: 110px; height: 110px;
    border-radius: 50%;
    object-fit: cover;
    border: 4px solid #fff;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    margin-top: -55px;
    transition: transform 0.3s ease;
}
.profile-avatar:hover { transform: scale(1.05); }
.avatar-overlay {
    position: absolute; inset: 0;
    border-radius: 50%;
    background: rgba(0,0,0,0.45);
    display: flex; align-items: center; justify-content: center;
    opacity: 0; transition: opacity 0.2s;
    margin-top: -55px;
}
.avatar-wrap:hover .avatar-overlay { opacity: 1; }
.avatar-overlay i { color: #fff; font-size: 1.4rem; }

/* ── Name / role ── */
.profile-name { font-size: 1.4rem; font-weight: 700; color: #222; }
.profile-role { font-size: 0.88rem; color: #888; margin-top: -4px; }

/* ── Info rows ── */
.info-row {
    display: flex; align-items: center; gap: 10px;
    padding: 10px 0;
    border-bottom: 1px solid #f0f0f0;
    font-size: 0.93rem;
}
.info-row:last-child { border-bottom: none; }
.info-row i { font-size: 1.1rem; color: var(--teal); width: 22px; }
.info-label { font-weight: 600; color: #555; min-width: 120px; }
.info-value  { color: #333; }

/* ── Upload area ── */
.upload-section {
    background: var(--teal-pale);
    border: 2px dashed var(--teal-border);
    border-radius: 10px;
    padding: 14px;
    text-align: center;
    cursor: pointer;
    transition: border-color 0.2s, background 0.2s;
}
.upload-section:hover { border-color: var(--teal); background: #d8f0f0; }
.upload-section i { color: var(--teal); font-size: 1.5rem; }
.upload-section p { font-size: .82rem; color: var(--teal-dark); margin: 4px 0 0; }

/* ── Buttons ── */
.btn-teal {
    background: linear-gradient(135deg, var(--teal-dark) 0%, var(--teal) 100%);
    color: #fff; border: none;
    border-radius: 50px; font-weight: 600;
    padding: 10px 25px;
    transition: opacity 0.2s, transform 0.2s;
    text-decoration: none; display: inline-block;
}
.btn-teal:hover { opacity: .9; transform: translateY(-2px); color: #fff; }

.btn-outline-teal {
    border: 2px solid var(--teal); color: var(--teal);
    border-radius: 50px; font-weight: 600;
    padding: 9px 25px;
    transition: all 0.2s;
    text-decoration: none; display: inline-block;
    background: transparent;
}
.btn-outline-teal:hover {
    background: var(--teal); color: #fff;
    transform: translateY(-2px);
}

/* ── Card header ── */
.card-head-strip {
    background: var(--teal-pale);
    border-bottom: 2px solid var(--teal-border);
    padding: 10px 20px;
    font-size: .82rem;
    color: var(--teal-dark);
    font-weight: 600;
    letter-spacing: .03em;
    text-transform: uppercase;
}
</style>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-5 col-md-7">

            <!-- Alerts -->
            <?php if(isset($_GET['upload_success'])): ?>
            <div class="alert alert-success alert-dismissible fade show mb-3">
                <i class="bi bi-check-circle-fill me-2"></i> Avatar uploaded successfully!
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php elseif(isset($_GET['upload_error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show mb-3">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <?= htmlspecialchars($_GET['upload_error']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>

            <div class="profile-card">

                <!-- Cover -->
                <div class="profile-cover"></div>

                <!-- Avatar -->
                <div class="text-center px-4 pb-2">
                    <label for="avatarInput" class="avatar-wrap d-block mx-auto" style="width:110px;" title="Click to change photo">
                        <img src="<?= $avatarSrc ?>"
                             class="profile-avatar d-block"
                             id="avatarPreview"
                             alt="Avatar">
                        <div class="avatar-overlay">
                            <i class="bi bi-camera-fill"></i>
                        </div>
                    </label>
                    <small class="text-muted d-block mt-1" style="font-size:.72rem;">Click photo to change</small>

                    <div class="mt-3">
                        <div class="profile-name"><?= htmlspecialchars($student['name']) ?></div>
                        <div class="profile-role">
                            <i class="bi bi-person-badge-fill" style="color:var(--teal)"></i> Student
                            <?php if(!empty($student['program'])): ?>
                                &mdash; <?= htmlspecialchars($student['program']) ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Upload Form -->
                <form action="upload_avatar.php" method="POST" enctype="multipart/form-data" id="uploadForm">
                    <input type="file" name="avatar" id="avatarInput"
                           accept="image/*" style="display:none;">
                    <div class="px-4 mt-3" id="uploadPreviewArea" style="display:none;">
                        <div class="upload-section">
                            <i class="bi bi-cloud-arrow-up-fill"></i>
                            <p id="selectedFileName">No file chosen</p>
                        </div>
                        <div class="d-grid mt-2">
                            <button type="submit" class="btn-teal text-center">
                                <i class="bi bi-upload"></i> Save Avatar
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Info Section -->
                <div class="card-head-strip mt-3">
                    <i class="bi bi-person-lines-fill me-1"></i> Profile Details
                </div>
                <div class="px-4 mt-3">
                    <div class="info-row">
                        <i class="bi bi-person-fill"></i>
                        <span class="info-label">Full Name</span>
                        <span class="info-value"><?= htmlspecialchars($student['name']) ?></span>
                    </div>
                    <div class="info-row">
                        <i class="bi bi-envelope-fill"></i>
                        <span class="info-label">Email</span>
                        <span class="info-value"><?= htmlspecialchars($student['email']) ?></span>
                    </div>
                    <?php if(!empty($student['student_id'])): ?>
                    <div class="info-row">
                        <i class="bi bi-badge-fill"></i>
                        <span class="info-label">Student ID</span>
                        <span class="info-value"><?= htmlspecialchars($student['student_id']) ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if(!empty($student['program'])): ?>
                    <div class="info-row">
                        <i class="bi bi-book-fill"></i>
                        <span class="info-label">Program</span>
                        <span class="info-value"><?= htmlspecialchars($student['program']) ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if(!empty($student['student_number'])): ?>
                    <div class="info-row">
                        <i class="bi bi-hash"></i>
                        <span class="info-label">Student No.</span>
                        <span class="info-value"><?= htmlspecialchars($student['student_number']) ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="info-row">
                        <i class="bi bi-calendar3"></i>
                        <span class="info-label">Joined</span>
                        <span class="info-value"><?= date("d M Y", strtotime($student['created_at'])) ?></span>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="d-flex justify-content-center gap-3 px-4 py-4">
                    <a href="edit_profile.php" class="btn-teal">
                        <i class="bi bi-pencil-fill"></i> Edit Profile
                    </a>
                    <a href="change_password.php" class="btn-outline-teal">
                        <i class="bi bi-key-fill"></i> Change Password
                    </a>
                </div>

            </div><!-- /profile-card -->

        </div>
    </div>
</div>

<script>
const avatarInput       = document.getElementById('avatarInput');
const avatarPreview     = document.getElementById('avatarPreview');
const uploadPreviewArea = document.getElementById('uploadPreviewArea');
const selectedFileName  = document.getElementById('selectedFileName');

avatarInput.addEventListener('change', function () {
    if(this.files && this.files[0]){
        const file   = this.files[0];
        const reader = new FileReader();
        reader.onload = e => { avatarPreview.src = e.target.result; };
        reader.readAsDataURL(file);
        selectedFileName.textContent = file.name;
        uploadPreviewArea.style.display = 'block';
    }
});
</script>

<?php include "../includes/footer.php"; ?>