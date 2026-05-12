<?php
session_start();
require_once "../config/db.php";

// ── Auth guard ────────────────────────────────────────────────────
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

$admin_id = (int)($_SESSION['user_id'] ?? 0);

$success = $error = '';

// ── Handle Add User ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_user'])) {
    $name     = trim($_POST['name']     ?? '');
    $email    = trim($_POST['email']    ?? '');
    $role     = $_POST['role']          ?? '';
    $password = $_POST['password']      ?? '';

    if (!$name || !$email || !$role || !$password) {
        $error = "All fields are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email address.";
    } elseif (!in_array($role, ['student', 'lecturer', 'admin'])) { // ✅ admin allowed
        $error = "Invalid role selected.";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters.";
    } else {
        // Check duplicate email
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        if ($exists) {
            $error = "A user with this email already exists.";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssss", $name, $email, $hash, $role);
            if ($stmt->execute()) {
                $success = "User <strong>" . htmlspecialchars($name) . "</strong> added successfully.";
            } else {
                error_log("manage_users add failed: " . $conn->error);
                $error = "Failed to add user. Please try again.";
            }
            $stmt->close();
        }
    }
}

// ── Handle Edit User ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_user'])) {
    $uid      = (int)($_POST['user_id'] ?? 0);
    $name     = trim($_POST['name']     ?? '');
    $email    = trim($_POST['email']    ?? '');
    $role     = $_POST['role']          ?? '';
    $new_pw   = $_POST['new_password']  ?? '';

    if (!$uid || !$name || !$email || !in_array($role, ['student', 'lecturer', 'admin'])) { // ✅ admin allowed
        $error = "Invalid data submitted.";
    } else {
        if ($new_pw !== '') {
            $hash = password_hash($new_pw, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET name=?, email=?, role=?, password=? WHERE id=?");
            $stmt->bind_param("ssssi", $name, $email, $role, $hash, $uid);
        } else {
            $stmt = $conn->prepare("UPDATE users SET name=?, email=?, role=? WHERE id=?");
            $stmt->bind_param("sssi", $name, $email, $role, $uid);
        }
        if ($stmt->execute()) {
            $success = "User updated successfully.";
        } else {
            $error = "Failed to update user.";
        }
        $stmt->close();
    }
}

// ── Handle Reset Password ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_password'])) {
    $uid      = (int)($_POST['user_id']   ?? 0);
    $new_pw   = $_POST['new_password']    ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if (!$uid) {
        $error = "Invalid user.";
    } elseif (strlen($new_pw) < 6) {
        $error = "Password must be at least 6 characters.";
    } elseif ($new_pw !== $confirm) {
        $error = "Passwords do not match.";
    } else {
        $hash = password_hash($new_pw, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->bind_param("si", $hash, $uid);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            $success = "Password reset successfully.";
        } else {
            $error = "Failed to reset password.";
        }
        $stmt->close();
    }
}

// ── Handle Delete User ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {
    $uid = (int)($_POST['user_id'] ?? 0);
    // Prevent admin from deleting themselves
    if ($uid && $uid !== $admin_id) {
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND role != 'admin'");
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        $success = $stmt->affected_rows > 0 ? "User deleted." : "Could not delete user.";
        $stmt->close();
    } else {
        $error = "Cannot delete this account.";
    }
    header("Location: manage_users.php" . ($success ? "?deleted=1" : "?error=1"));
    exit();
}

// ── Fetch filter params ───────────────────────────────────────────
$filter_role   = $_GET['role']   ?? 'all';
$search_query  = trim($_GET['search'] ?? '');

// ── Fetch users ───────────────────────────────────────────────────
$sql    = "SELECT id, name, email, role FROM users WHERE role != 'admin'";
$types  = '';
$params = [];

if ($filter_role !== 'all' && in_array($filter_role, ['student', 'lecturer'])) {
    $sql    .= " AND role = ?";
    $types  .= 's';
    $params[] = $filter_role;
}
if ($search_query !== '') {
    $like     = "%$search_query%";
    $sql     .= " AND (name LIKE ? OR email LIKE ?)";
    $types   .= 'ss';
    $params[] = $like;
    $params[] = $like;
}
$sql .= " ORDER BY role ASC, name ASC";

$stmt = $conn->prepare($sql);
if ($types) $stmt->bind_param($types, ...$params);
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$total_users    = count($users);
$student_count  = count(array_filter($users, fn($u) => $u['role'] === 'student'));
$lecturer_count = count(array_filter($users, fn($u) => $u['role'] === 'lecturer'));

// For edit modal — fetch single user if requested
$edit_user = null;
if (isset($_GET['edit_id'])) {
    $eid  = (int)$_GET['edit_id'];
    $stmt = $conn->prepare("SELECT id, name, email, role FROM users WHERE id = ? AND role != 'admin' LIMIT 1");
    $stmt->bind_param("i", $eid);
    $stmt->execute();
    $edit_user = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

include "../includes/header.php";
?>

<style>
:root{
    --bg:#0d1117;
    --surface:#161b22;
    --surface2:#1c2330;
    --border:#30363d;
    --text:#e6edf3;
    --muted:#8b949e;
    --accent:#58a6ff;
    --green:#3fb950;
    --red:#f85149;
    --amber:#d29922;
    --purple:#bc8cff;
    --radius:12px;
    --sans:'DM Sans',sans-serif;
    --serif:'Sora',sans-serif;
    --mono:'DM Mono',monospace;
}
body{
    background:var(--bg) !important;
    color:var(--text);
    font-family:var(--sans);
}
.page-header {
    display: flex; align-items: flex-start;
    justify-content: space-between;
    flex-wrap: wrap; gap: 1rem;
    margin-bottom: 1.75rem;
}
.page-header h1 { font-size:1.5rem; font-weight:700; color:#e6edf3; margin-bottom:.2rem; }
.page-header .sub { font-size:.83rem; color:#8b949e; }

/* Flash */
.flash {
    display:flex; align-items:center; gap:.6rem;
    padding:.75rem 1rem; border-radius:9px;
    font-size:.85rem; margin-bottom:1.25rem;
    border:1px solid transparent;
}
.flash-success { background:#0d2818; border-color:#238636; color:#3fb950; }
.flash-error   { background:#1e1212; border-color:#6e2020; color:#f85149; }

/* Toolbar */
.toolbar {
    display:flex; align-items:center;
    justify-content:space-between;
    flex-wrap:wrap; gap:.75rem;
    margin-bottom:1.25rem;
}
.toolbar-left  { display:flex; gap:.5rem; flex-wrap:wrap; align-items:center; }
.toolbar-right { display:flex; gap:.5rem; flex-wrap:wrap; align-items:center; }

.search-box { position:relative; }
.search-box i {
    position:absolute; left:.7rem; top:50%;
    transform:translateY(-50%);
    color:#8b949e; font-size:.82rem; pointer-events:none;
}
.search-box input {
    background:#161b22; border:1px solid #30363d;
    border-radius:8px; padding:.45rem .8rem .45rem 2rem;
    color:#e6edf3; font-size:.83rem; font-family:inherit;
    outline:none; width:220px; transition:border-color .2s;
}
.search-box input::placeholder { color:#484f58; }
.search-box input:focus { border-color:#58a6ff; }

.filter-tab {
    padding:.38rem .9rem; border-radius:8px;
    border:1px solid #30363d; background:transparent;
    color:#8b949e; font-size:.82rem; font-weight:600;
    cursor:pointer; transition:all .18s;
    text-decoration:none; display:inline-block;
}
.filter-tab:hover,
.filter-tab.active { background:#1c2330; border-color:#58a6ff; color:#58a6ff; }

.btn-add {
    display:inline-flex; align-items:center; gap:.4rem;
    padding:.48rem 1rem; border-radius:8px;
    border:none; background:#58a6ff; color:#0d1117;
    font-size:.84rem; font-weight:700; cursor:pointer;
    transition:filter .18s; font-family:inherit;
}
.btn-add:hover { filter:brightness(1.1); }

.result-count { font-size:.82rem; color:#8b949e; white-space:nowrap; }

/* Table */
.table-wrap {
    background:#161b22; border:1px solid #30363d;
    border-radius:12px; overflow:hidden; overflow-x:auto;
}
table { width:100%; border-collapse:collapse; font-size:.87rem; }
thead th {
    background:#1c2330; padding:.7rem 1rem;
    text-align:left; font-size:.7rem;
    text-transform:uppercase; letter-spacing:.07em;
    font-weight:700; color:#8b949e;
    border-bottom:1px solid #30363d; white-space:nowrap;
}
tbody tr { border-bottom:1px solid #30363d; transition:background .15s; }
tbody tr:last-child { border-bottom:none; }
tbody tr:hover { background:#1c2330; }
tbody td { padding:.75rem 1rem; color:#e6edf3; vertical-align:middle; }

.td-user strong { display:block; color:#e6edf3; font-size:.88rem; }
.td-user span   { font-size:.77rem; color:#8b949e; }

.role-pill {
    display:inline-block; padding:.2rem .6rem;
    border-radius:20px; font-size:.72rem; font-weight:700;
    text-transform:uppercase;
}
.rp-student  { background:#131c2b; color:#58a6ff; border:1px solid #1d3050; }
.rp-lecturer { background:#261a40; color:#bc8cff; border:1px solid #3d1f6e; }
.rp-admin    { background:#1a1a0d; color:#d29922; border:1px solid #4a3800; } /* ✅ amber for admin */

.act-btn {
    display:inline-flex; align-items:center; justify-content:center;
    width:30px; height:30px; border-radius:7px;
    border:1px solid #30363d; background:transparent;
    color:#8b949e; text-decoration:none;
    font-size:.82rem; cursor:pointer;
    transition:all .15s;
}
.act-btn:hover        { border-color:#58a6ff; color:#58a6ff; }
.act-btn.red:hover    { border-color:#f85149; color:#f85149; }
.act-btn.amber:hover  { border-color:#d29922; color:#d29922; }

.empty-row td {
    padding:3rem; text-align:center;
    color:#8b949e; font-size:.88rem;
}
.empty-row i { display:block; font-size:2rem; margin-bottom:.5rem; color:#30363d; }

/* ── Modal ── */
.modal-overlay {
    display:none; position:fixed; inset:0;
    background:rgba(13,17,23,.75);
    z-index:2000; align-items:center; justify-content:center;
    backdrop-filter:blur(3px);
}
.modal-overlay.open { display:flex; }

.modal-box {
    background:#161b22; border:1px solid #30363d;
    border-radius:14px; width:min(500px,94vw);
    max-height:90vh; overflow-y:auto;
    box-shadow:0 24px 60px rgba(0,0,0,.5);
    animation:popIn .22s ease;
}
@keyframes popIn {
    from { opacity:0; transform:scale(.95); }
    to   { opacity:1; transform:scale(1); }
}
.modal-head {
    display:flex; align-items:center; justify-content:space-between;
    padding:1rem 1.25rem; border-bottom:1px solid #30363d;
}
.modal-head h3 { font-size:1rem; font-weight:700; color:#e6edf3; margin:0; }
.modal-close {
    background:none; border:none; color:#8b949e;
    font-size:1.2rem; cursor:pointer; padding:.2rem .4rem;
    border-radius:6px; transition:background .15s;
}
.modal-close:hover { background:#30363d; color:#e6edf3; }
.modal-body { padding:1.25rem; }

.f-label {
    display:block; font-size:.74rem; font-weight:700;
    text-transform:uppercase; letter-spacing:.06em;
    color:#8b949e; margin-bottom:.35rem;
}
.f-input, .f-select {
    width:100%; background:#1c2330;
    border:1px solid #30363d; border-radius:8px;
    padding:.52rem .85rem; color:#e6edf3;
    font-size:.86rem; font-family:inherit;
    outline:none; margin-bottom:.9rem;
    transition:border-color .2s;
}
.f-input::placeholder { color:#484f58; }
.f-input:focus, .f-select:focus { border-color:#58a6ff; }
.f-select option { background:#1c2330; }
.f-row { display:grid; grid-template-columns:1fr 1fr; gap:.75rem; }

.btn-modal-submit {
    width:100%; padding:.6rem; border-radius:9px;
    border:none; background:#58a6ff; color:#0d1117;
    font-size:.88rem; font-weight:700; cursor:pointer;
    font-family:inherit; transition:filter .18s;
}
.btn-modal-submit:hover { filter:brightness(1.1); }
.btn-modal-submit.green { background:#3fb950; }

/* Stat pills */
.stat-pills { display:flex; gap:.65rem; flex-wrap:wrap; margin-bottom:1.25rem; }
.stat-pill {
    display:inline-flex; align-items:center; gap:.4rem;
    padding:.35rem .85rem; border-radius:20px;
    font-size:.8rem; font-weight:700;
    border:1px solid transparent;
}
.sp-total    { background:#131c2b; border-color:#1d3050; color:#58a6ff; }
.sp-student  { background:#131c2b; border-color:#1d3050; color:#58a6ff; }
.sp-lecturer { background:#261a40; border-color:#3d1f6e; color:#bc8cff; }

@media (max-width:600px) {
    .search-box input { width:160px; }
    .f-row { grid-template-columns:1fr; }
}
</style>

<!-- Page header -->
<div class="page-header">
    <div>
        <h1 style="color:#e6edf3;"><i class="bi bi-people-fill" style="color:#58a6ff;margin-right:.4rem"></i>Manage Users</h1>
        <div class="sub">Students, lecturers and admins across the system</div>
    </div>
</div>

<!-- Flash -->
<?php if ($success): ?>
<div class="flash flash-success"><i class="bi bi-check-circle-fill"></i> <?= $success ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="flash flash-error"><i class="bi bi-exclamation-triangle-fill"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>
<?php if (isset($_GET['deleted'])): ?>
<div class="flash flash-success"><i class="bi bi-check-circle-fill"></i> User deleted successfully.</div>
<?php endif; ?>

<!-- Stat pills -->
<div class="stat-pills">
    <span class="stat-pill sp-total"><i class="bi bi-people"></i><?= $total_users ?> Total</span>
    <span class="stat-pill sp-student"><i class="bi bi-person"></i><?= $student_count ?> Students</span>
    <span class="stat-pill sp-lecturer"><i class="bi bi-person-badge"></i><?= $lecturer_count ?> Lecturers</span>
</div>

<!-- Toolbar -->
<div class="toolbar">
    <div class="toolbar-left">
        <!-- Role filter tabs -->
        <a href="manage_users.php?role=all<?= $search_query ? '&search='.urlencode($search_query) : '' ?>"
           class="filter-tab <?= $filter_role === 'all' ? 'active' : '' ?>">All</a>
        <a href="manage_users.php?role=student<?= $search_query ? '&search='.urlencode($search_query) : '' ?>"
           class="filter-tab <?= $filter_role === 'student' ? 'active' : '' ?>">Students</a>
        <a href="manage_users.php?role=lecturer<?= $search_query ? '&search='.urlencode($search_query) : '' ?>"
           class="filter-tab <?= $filter_role === 'lecturer' ? 'active' : '' ?>">Lecturers</a>
    </div>
    <div class="toolbar-right">
        <!-- Search -->
        <form method="GET" action="manage_users.php" style="display:contents">
            <input type="hidden" name="role" value="<?= htmlspecialchars($filter_role) ?>">
            <div class="search-box">
                <i class="bi bi-search"></i>
                <input type="text" name="search" placeholder="Search name or email…"
                       value="<?= htmlspecialchars($search_query) ?>">
            </div>
        </form>
        <span class="result-count"><?= $total_users ?> user<?= $total_users !== 1 ? 's' : '' ?></span>
        <!-- Add user button -->
        <button class="btn-add" onclick="openModal('addModal')">
            <i class="bi bi-person-plus-fill"></i> Add User
        </button>
    </div>
</div>

<!-- Users table -->
<div class="table-wrap">
    <table id="usersTable">
        <thead>
            <tr>
                <th>#</th>
                <th>User</th>
                <th>Role</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($users)): $i = 1;
            foreach ($users as $u): ?>
            <tr>
                <td style="font-family:'DM Mono',monospace;font-size:.77rem;color:#8b949e"><?= $i++ ?></td>
                <td class="td-user">
                    <strong><?= htmlspecialchars($u['name']) ?></strong>
                    <span><?= htmlspecialchars($u['email']) ?></span>
                </td>
                <td>
                    <span class="role-pill rp-<?= $u['role'] ?>">
                        <?= ucfirst($u['role']) ?>
                    </span>
                </td>
                <td>
                    <div style="display:flex;gap:.35rem">
                        <!-- Edit -->
                        <button class="act-btn" title="Edit"
                                onclick="openEdit(<?= htmlspecialchars(json_encode($u)) ?>)">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <!-- Reset Password -->
                        <button class="act-btn amber" title="Reset Password"
                                onclick="openReset(<?= $u['id'] ?>, '<?= addslashes($u['name']) ?>')">
                            <i class="bi bi-key"></i>
                        </button>
                        <!-- Delete -->
                        <form method="POST" action="manage_users.php" style="display:inline"
                              onsubmit="return confirm('Delete <?= addslashes($u['name']) ?>? This cannot be undone.')">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <button type="submit" name="delete_user" class="act-btn red" title="Delete">
                                <i class="bi bi-trash3"></i>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; else: ?>
            <tr class="empty-row">
                <td colspan="4">
                    <i class="bi bi-inbox"></i>
                    No users found<?= $search_query ? ' matching "'.htmlspecialchars($search_query).'"' : '' ?>.
                </td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- ── Add User Modal ── -->
<div class="modal-overlay" id="addModal">
    <div class="modal-box">
        <div class="modal-head">
            <h3><i class="bi bi-person-plus-fill" style="color:#58a6ff;margin-right:.4rem"></i>Add New User</h3>
            <button class="modal-close" onclick="closeModal('addModal')">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST" action="manage_users.php">
                <label class="f-label">Full Name</label>
                <input type="text" name="name" class="f-input" placeholder="e.g. John Mensah" required>

                <label class="f-label">Email Address</label>
                <input type="email" name="email" class="f-input" placeholder="e.g. john@example.com" required>

                <div class="f-row">
                    <div>
                        <label class="f-label">Role</label>
                        <select name="role" class="f-select" required>
                            <option value="">-- Select --</option>
                            <option value="student">Student</option>
                            <option value="lecturer">Lecturer</option>
                            <option value="admin">Admin</option> <!-- ✅ Added -->
                        </select>
                    </div>
                    <div>
                        <label class="f-label">Password</label>
                        <input type="password" name="password" class="f-input"
                               placeholder="Min 6 characters" required>
                    </div>
                </div>

                <button type="submit" name="add_user" class="btn-modal-submit">
                    <i class="bi bi-person-plus-fill"></i> Add User
                </button>
            </form>
        </div>
    </div>
</div>

<!-- ── Edit User Modal ── -->
<div class="modal-overlay" id="editModal">
    <div class="modal-box">
        <div class="modal-head">
            <h3><i class="bi bi-pencil-square" style="color:#3fb950;margin-right:.4rem"></i>Edit User</h3>
            <button class="modal-close" onclick="closeModal('editModal')">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST" action="manage_users.php">
                <input type="hidden" name="user_id" id="edit_user_id">

                <label class="f-label">Full Name</label>
                <input type="text" name="name" id="edit_name" class="f-input" required>

                <label class="f-label">Email Address</label>
                <input type="email" name="email" id="edit_email" class="f-input" required>

                <div class="f-row">
                    <div>
                        <label class="f-label">Role</label>
                        <select name="role" id="edit_role" class="f-select" required>
                            <option value="student">Student</option>
                            <option value="lecturer">Lecturer</option>
                            <option value="admin">Admin</option> <!-- ✅ Added -->
                        </select>
                    </div>
                    <div>
                        <label class="f-label">New Password <span style="font-weight:400;text-transform:none;font-size:.72rem">(leave blank to keep)</span></label>
                        <input type="password" name="new_password" class="f-input"
                               placeholder="Optional">
                    </div>
                </div>

                <button type="submit" name="edit_user" class="btn-modal-submit green">
                    <i class="bi bi-check-lg"></i> Save Changes
                </button>
            </form>
        </div>
    </div>
</div>

<!-- ── Reset Password Modal ── -->
<div class="modal-overlay" id="resetModal">
    <div class="modal-box">
        <div class="modal-head">
            <h3><i class="bi bi-key-fill" style="color:#d29922;margin-right:.4rem"></i>Reset Password</h3>
            <button class="modal-close" onclick="closeModal('resetModal')">&times;</button>
        </div>
        <div class="modal-body">
            <p style="font-size:.84rem;color:#8b949e;margin:0 0 1rem">
                Setting a new password for <strong id="reset_user_name" style="color:#e6edf3"></strong>.
            </p>
            <form method="POST" action="manage_users.php" onsubmit="return validateReset()">
                <input type="hidden" name="user_id" id="reset_user_id">

                <label class="f-label">New Password</label>
                <input type="password" name="new_password" id="reset_pw" class="f-input"
                       placeholder="Min 6 characters" required>

                <label class="f-label">Confirm Password</label>
                <input type="password" name="confirm_password" id="reset_pw2" class="f-input"
                       placeholder="Re-enter password" required>

                <div id="reset_pw_error" style="font-size:.8rem;color:#f85149;margin-top:-.5rem;margin-bottom:.8rem;display:none;">
                    <i class="bi bi-exclamation-circle"></i> Passwords do not match.
                </div>

                <button type="submit" name="reset_password" class="btn-modal-submit"
                        style="background:#d29922;">
                    <i class="bi bi-key"></i> Reset Password
                </button>
            </form>
        </div>
    </div>
</div>

<script>
// ── Modal controls ────────────────────────────────────────────────
function openModal(id) {
    document.getElementById(id).classList.add('open');
}
function closeModal(id) {
    document.getElementById(id).classList.remove('open');
}
// Close on overlay click
document.querySelectorAll('.modal-overlay').forEach(overlay => {
    overlay.addEventListener('click', function(e) {
        if (e.target === this) closeModal(this.id);
    });
});

// ── Populate edit modal ───────────────────────────────────────────
function openEdit(user) {
    document.getElementById('edit_user_id').value = user.id;
    document.getElementById('edit_name').value    = user.name;
    document.getElementById('edit_email').value   = user.email;
    document.getElementById('edit_role').value    = user.role;
    openModal('editModal');
}

// ── Populate reset modal ──────────────────────────────────────────
function openReset(uid, name) {
    document.getElementById('reset_user_id').value   = uid;
    document.getElementById('reset_user_name').textContent = name;
    document.getElementById('reset_pw').value        = '';
    document.getElementById('reset_pw2').value       = '';
    document.getElementById('reset_pw_error').style.display = 'none';
    openModal('resetModal');
}

// Live password match feedback
document.addEventListener('DOMContentLoaded', function() {
    const pw1 = document.getElementById('reset_pw');
    const pw2 = document.getElementById('reset_pw2');
    const err = document.getElementById('reset_pw_error');
    function checkMatch() {
        if (pw2.value && pw1.value !== pw2.value) {
            err.style.display = 'block';
        } else {
            err.style.display = 'none';
        }
    }
    pw1.addEventListener('input', checkMatch);
    pw2.addEventListener('input', checkMatch);
});

function validateReset() {
    const pw1 = document.getElementById('reset_pw').value;
    const pw2 = document.getElementById('reset_pw2').value;
    if (pw1 !== pw2) {
        document.getElementById('reset_pw_error').style.display = 'block';
        return false;
    }
    return true;
}

// ── Auto-open add modal if there was a validation error ───────────
<?php if ($error && isset($_POST['add_user'])): ?>
openModal('addModal');
<?php endif; ?>

<?php if ($edit_user): ?>
openEdit(<?= json_encode($edit_user) ?>);
<?php endif; ?>
</script>

<?php include "../includes/footer.php"; ?>