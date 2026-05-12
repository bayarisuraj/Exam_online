<?php
session_start();
require_once "../config/db.php";

// ── AUTH GUARD ──────────────────────────────────────────────
$user_id = (int)($_SESSION['user_id'] ?? 0);
$role    = $_SESSION['role'] ?? null;

if (!$user_id || !$role) {
    header("Location: ../auth/login.php");
    exit();
}

// ── Determine table based on role ───────────────────────────
$table = match($role) {
    'student'  => 'students',
    'lecturer' => 'lecturers',
    'admin'    => 'admins',
    default    => 'users'
};

// ── Fetch user data ─────────────────────────────────────────
$stmt = $conn->prepare("SELECT * FROM $table WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    header("Location: ../auth/login.php");
    exit();
}

$success = $error = '';
$avatar_src = $user['profile_image'] ?? null;

// ── HANDLE PROFILE UPDATE ──────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (!$name || !$email) {
        $error = "Name and email are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email.";
    } else {
        // Check if email already exists for another user
        $stmt = $conn->prepare("SELECT id FROM $table WHERE email = ? AND id != ? LIMIT 1");
        $stmt->bind_param("si", $email, $user_id);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $error = "Email already in use.";
        }
        $stmt->close();
    }

    // ── Handle profile image upload ─────────────────────────
    $new_image_path = $avatar_src;
    if (!$error && isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['profile_image'];
        $allowed = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
        $max_size = 2 * 1024 * 1024; // 2MB

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($file['tmp_name']);

        if (!in_array($mime, $allowed)) {
            $error = "Only JPG, PNG, WEBP images allowed.";
        } elseif ($file['size'] > $max_size) {
            $error = "Image must be under 2MB.";
        } else {
            $upload_dir = "../uploads/profiles/";
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

            $ext = match($mime) {
                'image/jpeg','image/jpg' => 'jpg',
                'image/png'              => 'png',
                'image/webp'             => 'webp',
                default                  => 'jpg'
            };

            $filename = "user_{$user_id}_" . time() . ".{$ext}";
            $dest = $upload_dir . $filename;

            if (move_uploaded_file($file['tmp_name'], $dest)) {
                if ($avatar_src && file_exists("../" . $avatar_src)) unlink("../" . $avatar_src);
                $new_image_path = "uploads/profiles/" . $filename;
            } else {
                $error = "Failed to upload image. Check folder permissions.";
            }
        }
    }

    // ── Save changes to DB ─────────────────────────────────
    if (!$error) {
        if ($password !== '') {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE $table SET name=?, email=?, password=?, profile_image=? WHERE id=?");
            $stmt->bind_param("ssssi", $name, $email, $hashed, $new_image_path, $user_id);
        } else {
            $stmt = $conn->prepare("UPDATE $table SET name=?, email=?, profile_image=? WHERE id=?");
            $stmt->bind_param("sssi", $name, $email, $new_image_path, $user_id);
        }

        if ($stmt->execute()) {
            $success = "Profile updated successfully!";
            $_SESSION['name'] = $name;
            $_SESSION['username'] = $name;
            $_SESSION['profile_image'] = $new_image_path;
            $user['name'] = $name;
            $user['email'] = $email;
            $user['profile_image'] = $new_image_path;
        } else {
            $error = "Failed to update profile. Try again.";
        }
        $stmt->close();
    }
}

// ── Resolve avatar path ─────────────────────────────────────
$user_name = $user['name'] ?? ($user['full_name'] ?? 'Admin');
$avatar_src = !empty($user['profile_image']) && file_exists("../" . $user['profile_image'])
    ? "../" . $user['profile_image']
    : null;

// ── Role-specific stats ───────────────────────────────────
$stats = [];
if ($role === 'student') {
    $stmt = $conn->prepare("
        SELECT
            (SELECT COUNT(*) FROM course_enrollments WHERE student_id=?) AS courses,
            (SELECT COUNT(*) FROM exam_attempts WHERE student_id=? AND status='completed') AS exams,
            (SELECT ROUND(AVG(score),1) FROM exam_attempts WHERE student_id=? AND status='completed') AS avg_score
    ");
    $stmt->bind_param("iii", $user_id, $user_id, $user_id);
    $stmt->execute();
    $stats = $stmt->get_result()->fetch_assoc();
    $stmt->close();
} elseif ($role === 'lecturer') {
    $stmt = $conn->prepare("
        SELECT
            (SELECT COUNT(*) FROM courses WHERE lecturer_id=?) AS courses,
            (SELECT COUNT(*) FROM exams WHERE created_by=? OR lecturer_id=?) AS exams,
            (SELECT COUNT(DISTINCT ce.student_id)
             FROM course_enrollments ce
             JOIN courses c ON c.id = ce.course_id
             WHERE c.lecturer_id=?) AS students
    ");
    $stmt->bind_param("iiii", $user_id, $user_id, $user_id, $user_id);
    $stmt->execute();
    $stats = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// ── Role color & initials ─────────────────────────────────
$role_color = match($role) {
    'admin'    => '#f85149',
    'lecturer' => '#bc8cff',
    default    => '#58a6ff',
};
$words = array_filter(explode(' ', trim($user['name'])));
$initials = strtoupper(implode('', array_map(fn($w) => $w[0], array_slice($words,0,2))));

include "../includes/header.php";
?>
<style>
.profile-shell {
    max-width: 880px;
    margin: 0 auto;
    padding: 2rem 1.25rem 5rem;
}

.flash {
    display: flex; align-items: center; gap: .6rem;
    padding: .75rem 1rem; border-radius: 9px;
    font-size: .85rem; margin-bottom: 1.5rem;
    border: 1px solid transparent;
}
.flash-success { background: #0d2818; border-color: #238636; color: #3fb950; }
.flash-error   { background: #1e1212; border-color: #6e2020; color: #f85149; }

.profile-grid {
    display: grid;
    grid-template-columns: 240px 1fr;
    gap: 1.5rem;
    align-items: start;
}
@media (max-width: 720px) { .profile-grid { grid-template-columns: 1fr; } }

/* ── Left card ── */
.left-card {
    background: #161b22;
    border: 1px solid #30363d;
    border-radius: 12px;
    overflow: hidden;
    text-align: center;
}
.left-card-top {
    padding: 2rem 1.25rem 1.25rem;
    border-bottom: 1px solid #30363d;
}

/* Avatar */
.avatar-wrap {
    position: relative;
    width: 90px; height: 90px;
    margin: 0 auto 1rem;
    cursor: pointer;
}
.avatar-img {
    width: 90px; height: 90px;
    border-radius: 50%;
    object-fit: cover;
    border: 3px solid #30363d;
    display: block;
    transition: filter .2s;
}
.avatar-circle {
    width: 90px; height: 90px;
    border-radius: 50%;
    background: linear-gradient(135deg, #58a6ff, #bc8cff);
    display: flex; align-items: center; justify-content: center;
    font-family: 'DM Mono', monospace;
    font-size: 1.5rem; font-weight: 700;
    color: #fff;
    border: 3px solid #30363d;
    transition: filter .2s;
}
.avatar-overlay {
    position: absolute; inset: 0;
    border-radius: 50%;
    background: rgba(0,0,0,.55);
    display: flex; align-items: center; justify-content: center;
    opacity: 0; transition: opacity .2s;
    pointer-events: none;
}
.avatar-wrap:hover .avatar-img,
.avatar-wrap:hover .avatar-circle { filter: brightness(.7); }
.avatar-wrap:hover .avatar-overlay { opacity: 1; }
.avatar-overlay i { color: #fff; font-size: 1.2rem; }

/* Hidden file input */
#imageInput { display: none; }

.upload-hint {
    font-size: .72rem; color: #484f58;
    margin-top: .35rem;
}

/* Preview badge */
.preview-badge {
    display: none;
    background: #0d2818; border: 1px solid #238636;
    color: #3fb950; font-size: .72rem; font-weight: 600;
    padding: .2rem .6rem; border-radius: 20px;
    margin-top: .4rem;
}

.user-name {
    font-family: 'Sora', sans-serif;
    font-size: 1rem; font-weight: 700;
    color: #e6edf3; margin-bottom: .3rem;
}
.user-email { font-size: .78rem; color: #8b949e; margin-bottom: .65rem; word-break: break-all; }
.role-badge {
    display: inline-block;
    padding: .22rem .7rem; border-radius: 20px;
    font-size: .72rem; font-weight: 700;
    text-transform: uppercase; letter-spacing: .04em;
}

.left-stats { padding: 1rem 1.25rem; }
.left-stat-row {
    display: flex; align-items: center;
    justify-content: space-between;
    padding: .5rem 0;
    border-bottom: 1px solid #30363d;
    font-size: .83rem;
}
.left-stat-row:last-child { border-bottom: none; }
.left-stat-row .s-label { color: #8b949e; display: flex; align-items: center; gap: .35rem; }
.left-stat-row .s-val   { font-family: 'DM Mono', monospace; font-weight: 700; color: #e6edf3; }

.left-links { border-top: 1px solid #30363d; }
.left-link {
    display: flex; align-items: center; gap: .6rem;
    padding: .65rem 1.25rem;
    color: #8b949e; text-decoration: none;
    font-size: .85rem; font-weight: 500;
    border-bottom: 1px solid #30363d;
    transition: background .15s, color .15s;
}
.left-link:last-child { border-bottom: none; }
.left-link:hover { background: #1c2330; color: #e6edf3; }
.left-link i { font-size: .9rem; width: 16px; text-align: center; }

/* ── Right form card ── */
.form-card {
    background: #161b22;
    border: 1px solid #30363d;
    border-radius: 12px;
    overflow: hidden;
}
.card-head {
    padding: .85rem 1.25rem;
    border-bottom: 1px solid #30363d;
    background: #1c2330;
    font-size: .92rem; font-weight: 700;
    color: #e6edf3;
    display: flex; align-items: center; gap: .45rem;
}
.card-head i { color: #58a6ff; }
.card-body-p { padding: 1.5rem 1.25rem; }

.f-label {
    display: block; font-size: .74rem; font-weight: 700;
    text-transform: uppercase; letter-spacing: .06em;
    color: #8b949e; margin-bottom: .38rem;
}
.f-input {
    width: 100%; background: #1c2330;
    border: 1px solid #30363d; border-radius: 8px;
    padding: .55rem .85rem; color: #e6edf3;
    font-size: .87rem; font-family: inherit;
    outline: none; margin-bottom: .9rem;
    transition: border-color .2s;
}
.f-input::placeholder { color: #484f58; }
.f-input:focus { border-color: #58a6ff; }

.divider { height: 1px; background: #30363d; margin: .5rem 0 1.1rem; }

.section-label {
    font-size: .72rem; font-weight: 700;
    text-transform: uppercase; letter-spacing: .08em;
    color: #484f58; margin-bottom: .85rem;
    display: flex; align-items: center; gap: .5rem;
}
.section-label::after { content:''; flex:1; height:1px; background:#30363d; }

.info-row {
    display: flex; align-items: center;
    justify-content: space-between;
    padding: .6rem 0; border-bottom: 1px solid #30363d;
    font-size: .85rem;
}
.info-row:last-child { border-bottom: none; margin-bottom: .9rem; }
.info-row .i-label { color: #8b949e; }
.info-row .i-val   { color: #e6edf3; font-weight: 500; }

.btn-save {
    width: 100%; padding: .62rem; border-radius: 9px;
    border: none; background: #58a6ff; color: #0d1117;
    font-size: .9rem; font-weight: 700; cursor: pointer;
    font-family: inherit;
    display: flex; align-items: center; justify-content: center; gap: .45rem;
    transition: filter .18s;
}
.btn-save:hover { filter: brightness(1.1); }
</style>

<div class="profile-shell">

    <!-- Flash -->
    <?php if ($success): ?>
    <div class="flash flash-success"><i class="bi bi-check-circle-fill"></i> <?= $success ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="flash flash-error"><i class="bi bi-exclamation-triangle-fill"></i> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="profile-grid">

        <!-- ── Left card ── -->
        <div class="left-card">
            <div class="left-card-top">

                <!-- Clickable avatar — triggers file input in the main form -->
                <div class="avatar-wrap" onclick="document.getElementById('imageInput').click()" title="Click to change photo">
                    <?php if ($avatar_src): ?>
                    <img src="<?= htmlspecialchars($avatar_src) ?>" class="avatar-img" id="avatarPreview" alt="Profile photo">
                    <?php else: ?>
                    <div class="avatar-circle" id="avatarInitials"><?= $initials ?></div>
                    <?php endif; ?>
                    <div class="avatar-overlay"><i class="bi bi-camera-fill"></i></div>
                </div>
                <div class="upload-hint">Click photo to change</div>
                <div class="preview-badge" id="previewBadge">
                    <i class="bi bi-image"></i> New photo selected
                </div>

                <div class="user-name" style="margin-top:.75rem"><?= htmlspecialchars($user['name']) ?></div>
                <div class="user-email"><?= htmlspecialchars($user['email']) ?></div>
                <span class="role-badge"
                      style="background:<?= $role_color ?>22;color:<?= $role_color ?>;border:1px solid <?= $role_color ?>44">
                    <?= ucfirst($role) ?>
                </span>
            </div>

            <!-- Stats -->
            <?php if (!empty($stats)): ?>
            <div class="left-stats">
                <?php if ($role === 'student'): ?>
                <div class="left-stat-row">
                    <span class="s-label"><i class="bi bi-journal-bookmark" style="color:#58a6ff"></i>Courses</span>
                    <span class="s-val"><?= (int)($stats['courses'] ?? 0) ?></span>
                </div>
                <div class="left-stat-row">
                    <span class="s-label"><i class="bi bi-pencil-square" style="color:#3fb950"></i>Exams</span>
                    <span class="s-val"><?= (int)($stats['exams'] ?? 0) ?></span>
                </div>
                <div class="left-stat-row">
                    <span class="s-label"><i class="bi bi-bar-chart" style="color:#d29922"></i>Avg Score</span>
                    <span class="s-val"><?= $stats['avg_score'] ? $stats['avg_score'].'%' : '—' ?></span>
                </div>
                <?php elseif ($role === 'lecturer'): ?>
                <div class="left-stat-row">
                    <span class="s-label"><i class="bi bi-journal-bookmark" style="color:#58a6ff"></i>Courses</span>
                    <span class="s-val"><?= (int)($stats['courses'] ?? 0) ?></span>
                </div>
                <div class="left-stat-row">
                    <span class="s-label"><i class="bi bi-pencil-square" style="color:#bc8cff"></i>Exams</span>
                    <span class="s-val"><?= (int)($stats['exams'] ?? 0) ?></span>
                </div>
                <div class="left-stat-row">
                    <span class="s-label"><i class="bi bi-people" style="color:#3fb950"></i>Students</span>
                    <span class="s-val"><?= (int)($stats['students'] ?? 0) ?></span>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Quick links -->
            <div class="left-links">
                <a href="dashboard.php" class="left-link">
                    <i class="bi bi-speedometer2" style="color:#58a6ff"></i> Dashboard
                </a>
                <a href="change_password.php" class="left-link">
                    <i class="bi bi-lock-fill" style="color:#d29922"></i> Change Password
                </a>
                <a href="../auth/logout.php" class="left-link">
                    <i class="bi bi-box-arrow-right" style="color:#f85149"></i> Logout
                </a>
            </div>
        </div>

        <!-- ── Right form ── -->
        <div>
            <div class="form-card">
                <div class="card-head"><i class="bi bi-pencil-square"></i> Update Profile</div>
                <div class="card-body-p">

                    <!-- enctype is required for file upload -->
                    <form method="POST" action="profile.php" enctype="multipart/form-data">

                        <!-- Hidden file input — triggered by avatar click -->
                        <input type="file" name="profile_image" id="imageInput"
                               accept="image/jpeg,image/png,image/webp">

                        <!-- Read-only info -->
                        <div class="section-label">Account Info</div>
                        <div class="info-row">
                            <span class="i-label">User ID</span>
                            <span class="i-val" style="font-family:'DM Mono',monospace">#<?= $user_id ?></span>
                        </div>
                        <div class="info-row">
                            <span class="i-label">Role</span>
                            <span class="i-val" style="color:<?= $role_color ?>"><?= ucfirst($role) ?></span>
                        </div>

                        <!-- Editable -->
                        <div class="section-label">Personal Details</div>

                        <label class="f-label">Full Name</label>
                        <input type="text" name="name" class="f-input"
                               value="<?= htmlspecialchars($user['name']) ?>" required>

                        <label class="f-label">Email Address</label>
                        <input type="email" name="email" class="f-input"
                               value="<?= htmlspecialchars($user['email']) ?>" required>

                        <div class="divider"></div>
                        <div class="section-label">Change Password</div>

                        <label class="f-label">New Password
                            <span style="font-weight:400;text-transform:none;font-size:.72rem">(leave blank to keep current)</span>
                        </label>
                        <input type="password" name="password" class="f-input" placeholder="Min 6 characters">

                        <button type="submit" name="update_profile" class="btn-save">
                            <i class="bi bi-save2"></i> Save Changes
                        </button>
                    </form>

                </div>
            </div>
        </div>

    </div>
</div>

<script>
// ── Image preview before upload ───────────────────────────────────
document.getElementById('imageInput').addEventListener('change', function () {
    const file = this.files[0];
    if (!file) return;

    // Validate type client-side before showing preview
    const allowed = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
    if (!allowed.includes(file.type)) {
        alert('Only JPG, PNG, and WEBP images are allowed.');
        this.value = '';
        return;
    }
    if (file.size > 2 * 1024 * 1024) {
        alert('Image must be under 2MB.');
        this.value = '';
        return;
    }

    // Show preview on the avatar
    const reader = new FileReader();
    reader.onload = function(e) {
        const wrap = document.querySelector('.avatar-wrap');

        // Replace initials div or existing img with preview img
        const existing = wrap.querySelector('.avatar-circle, .avatar-img');
        if (existing) existing.remove();

        const img = document.createElement('img');
        img.src       = e.target.result;
        img.className = 'avatar-img';
        img.id        = 'avatarPreview';
        img.alt       = 'Preview';
        wrap.insertBefore(img, wrap.querySelector('.avatar-overlay'));
    };
    reader.readAsDataURL(file);

    // Show badge
    document.getElementById('previewBadge').style.display = 'inline-flex';
});
</script>

<?php include "../includes/footer.php"; ?>