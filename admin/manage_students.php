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

// ── Handle Add Student ────────────────────────────────────────────
// Fixed: inserts into users table with role='student' (no separate students table)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_student'])) {
    $name     = trim($_POST['name']  ?? '');
    $email    = trim($_POST['email'] ?? '');

    if (!$name || !$email) {
        $error = "Name and email are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email address.";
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
            // Default password: 12345
            $hash = password_hash("12345", PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'student')");
            $stmt->bind_param("sss", $name, $email, $hash);
            if ($stmt->execute()) {
                $success = "Student <strong>" . htmlspecialchars($name) . "</strong> added. Default password: <code>12345</code>";
            } else {
                error_log("manage_students add failed: " . $conn->error);
                $error = "Failed to add student. Please try again.";
            }
            $stmt->close();
        }
    }
}

// ── Handle Edit Student ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_student'])) {
    $uid   = (int)($_POST['user_id'] ?? 0);
    $name  = trim($_POST['name']  ?? '');
    $email = trim($_POST['email'] ?? '');
    $pw    = trim($_POST['new_password'] ?? '');

    if (!$uid || !$name || !$email) {
        $error = "Invalid data.";
    } else {
        if ($pw !== '') {
            $hash = password_hash($pw, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET name=?, email=?, password=? WHERE id=? AND role='student'");
            $stmt->bind_param("sssi", $name, $email, $hash, $uid);
        } else {
            $stmt = $conn->prepare("UPDATE users SET name=?, email=? WHERE id=? AND role='student'");
            $stmt->bind_param("ssi", $name, $email, $uid);
        }
        $success = $stmt->execute() ? "Student updated." : "Failed to update.";
        $stmt->close();
    }
}

// ── Handle Delete Student ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_student'])) {
    $uid = (int)($_POST['user_id'] ?? 0);
    if ($uid) {
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND role = 'student'");
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        $stmt->close();
        header("Location: manage_students.php?deleted=1");
        exit();
    }
}

// ── Fetch + search ────────────────────────────────────────────────
$search = trim($_GET['search'] ?? '');
$sql    = "SELECT id, name, email FROM users WHERE role = 'student'";
$types  = '';
$params = [];

if ($search !== '') {
    $like     = "%$search%";
    $sql     .= " AND (name LIKE ? OR email LIKE ?)";
    $types    = 'ss';
    $params   = [$like, $like];
}
$sql .= " ORDER BY id DESC";

$stmt = $conn->prepare($sql);
if ($types) $stmt->bind_param($types, ...$params);
$stmt->execute();
$students      = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$total_students = count($students);
$stmt->close();

include "../includes/header.php";
?>

<style>
.page-header {
    display:flex; align-items:flex-start;
    justify-content:space-between;
    flex-wrap:wrap; gap:1rem; margin-bottom:1.75rem;
}
.page-header h1 { font-size:1.5rem; font-weight:700; color:#e6edf3; margin-bottom:.2rem; }
.page-header .sub { font-size:.83rem; color:#8b949e; }

.flash {
    display:flex; align-items:center; gap:.6rem;
    padding:.75rem 1rem; border-radius:9px;
    font-size:.85rem; margin-bottom:1.25rem;
    border:1px solid transparent;
}
.flash-success { background:#0d2818; border-color:#238636; color:#3fb950; }
.flash-error   { background:#1e1212; border-color:#6e2020; color:#f85149; }

.main-grid {
    display:grid; grid-template-columns:280px 1fr;
    gap:1.5rem; align-items:start;
}
@media (max-width:860px) { .main-grid { grid-template-columns:1fr; } }

/* Form panel */
.form-panel {
    background:#161b22; border:1px solid #30363d;
    border-radius:12px; overflow:hidden;
    position:sticky; top:1.5rem;
}
.panel-head {
    padding:.85rem 1.1rem; border-bottom:1px solid #30363d;
    background:#1c2330; font-size:.92rem; font-weight:700;
    color:#e6edf3; display:flex; align-items:center; gap:.45rem;
}
.panel-head i { color:#58a6ff; }
.panel-body { padding:1.1rem; }

.f-label {
    display:block; font-size:.74rem; font-weight:700;
    text-transform:uppercase; letter-spacing:.06em;
    color:#8b949e; margin-bottom:.35rem;
}
.f-input {
    width:100%; background:#1c2330; border:1px solid #30363d;
    border-radius:8px; padding:.52rem .85rem; color:#e6edf3;
    font-size:.86rem; font-family:inherit; outline:none;
    margin-bottom:.85rem; transition:border-color .2s;
}
.f-input::placeholder { color:#484f58; }
.f-input:focus { border-color:#58a6ff; }

.btn-add {
    width:100%; padding:.6rem; border-radius:9px; border:none;
    background:#58a6ff; color:#0d1117; font-size:.88rem;
    font-weight:700; cursor:pointer; font-family:inherit;
    display:flex; align-items:center; justify-content:center; gap:.4rem;
    transition:filter .18s;
}
.btn-add:hover { filter:brightness(1.1); }

.default-pw-note {
    background:#1c2330; border:1px solid #30363d; border-radius:8px;
    padding:.6rem .85rem; font-size:.78rem; color:#8b949e;
    margin-bottom:.85rem; display:flex; align-items:center; gap:.4rem;
}
.default-pw-note i { color:#d29922; }

/* Table side */
.table-panel {
    background:#161b22; border:1px solid #30363d;
    border-radius:12px; overflow:hidden;
}
.table-panel-head {
    display:flex; align-items:center; justify-content:space-between;
    padding:.85rem 1.1rem; border-bottom:1px solid #30363d;
    background:#1c2330; flex-wrap:wrap; gap:.6rem;
}
.table-panel-head h3 { font-size:.92rem; font-weight:700; color:#e6edf3; margin:0; }

.search-form { display:flex; gap:.5rem; }
.search-box { position:relative; }
.search-box i {
    position:absolute; left:.7rem; top:50%;
    transform:translateY(-50%);
    color:#8b949e; font-size:.8rem; pointer-events:none;
}
.search-box input {
    background:#0d1117; border:1px solid #30363d; border-radius:8px;
    padding:.42rem .8rem .42rem 2rem; color:#e6edf3;
    font-size:.82rem; outline:none; width:200px;
    transition:border-color .2s; font-family:inherit;
}
.search-box input:focus { border-color:#58a6ff; }
.search-box input::placeholder { color:#484f58; }
.btn-search {
    padding:.42rem .85rem; border-radius:8px; border:1px solid #30363d;
    background:#1c2330; color:#8b949e; font-size:.82rem; cursor:pointer;
    transition:all .18s;
}
.btn-search:hover { border-color:#58a6ff; color:#58a6ff; }

table { width:100%; border-collapse:collapse; font-size:.86rem; }
thead th {
    background:#1c2330; padding:.65rem 1rem; text-align:left;
    font-size:.7rem; text-transform:uppercase; letter-spacing:.07em;
    font-weight:700; color:#8b949e; border-bottom:1px solid #30363d;
    white-space:nowrap;
}
tbody tr { border-bottom:1px solid #30363d; transition:background .15s; }
tbody tr:last-child { border-bottom:none; }
tbody tr:hover { background:#1c2330; }
tbody td { padding:.72rem 1rem; color:#e6edf3; vertical-align:middle; }

.td-user strong { display:block; color:#e6edf3; font-size:.88rem; }
.td-user span   { font-size:.77rem; color:#8b949e; }

.act-btn {
    display:inline-flex; align-items:center; justify-content:center;
    width:30px; height:30px; border-radius:7px;
    border:1px solid #30363d; background:transparent;
    color:#8b949e; font-size:.82rem; cursor:pointer;
    transition:all .15s;
}
.act-btn:hover     { border-color:#58a6ff; color:#58a6ff; }
.act-btn.red:hover { border-color:#f85149; color:#f85149; }

.empty-row td {
    padding:3rem; text-align:center; color:#8b949e; font-size:.88rem;
}
.empty-row i { display:block; font-size:2rem; margin-bottom:.5rem; color:#30363d; }

.result-count { font-size:.8rem; color:#8b949e; }

/* Modal */
.modal-overlay {
    display:none; position:fixed; inset:0;
    background:rgba(13,17,23,.75); z-index:2000;
    align-items:center; justify-content:center;
    backdrop-filter:blur(3px);
}
.modal-overlay.open { display:flex; }
.modal-box {
    background:#161b22; border:1px solid #30363d;
    border-radius:14px; width:min(460px,94vw);
    box-shadow:0 24px 60px rgba(0,0,0,.5);
    animation:popIn .22s ease;
}
@keyframes popIn { from{opacity:0;transform:scale(.95)} to{opacity:1;transform:scale(1)} }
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
.btn-modal-save {
    width:100%; padding:.6rem; border-radius:9px; border:none;
    background:#3fb950; color:#0d1117; font-size:.88rem;
    font-weight:700; cursor:pointer; font-family:inherit;
    transition:filter .18s;
}
.btn-modal-save:hover { filter:brightness(1.1); }
</style>

<!-- Header -->
<div class="page-header">
    <div>
        <h1><i class="bi bi-people-fill" style="color:#58a6ff;margin-right:.4rem"></i>Manage Students</h1>
        <div class="sub"><?= $total_students ?> student<?= $total_students !== 1 ? 's' : '' ?> registered</div>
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
<div class="flash flash-success"><i class="bi bi-check-circle-fill"></i> Student deleted.</div>
<?php endif; ?>

<div class="main-grid">

    <!-- Add form -->
    <div class="form-panel">
        <div class="panel-head"><i class="bi bi-person-plus-fill"></i> Add New Student</div>
        <div class="panel-body">
            <form method="POST" action="manage_students.php">
                <label class="f-label">Full Name</label>
                <input type="text" name="name" class="f-input" placeholder="e.g. Kwame Mensah" required>

                <label class="f-label">Email Address</label>
                <input type="email" name="email" class="f-input" placeholder="e.g. kwame@example.com" required>

                <div class="default-pw-note">
                    <i class="bi bi-info-circle-fill"></i>
                    Default password will be set to <strong>12345</strong>. Student should change it after login.
                </div>

                <button type="submit" name="add_student" class="btn-add">
                    <i class="bi bi-person-plus-fill"></i> Add Student
                </button>
            </form>
        </div>
    </div>

    <!-- Students table -->
    <div class="table-panel">
        <div class="table-panel-head">
            <h3><i class="bi bi-people" style="color:#58a6ff;margin-right:.35rem"></i>All Students</h3>
            <div style="display:flex;align-items:center;gap:.6rem;flex-wrap:wrap">
                <form method="GET" action="manage_students.php" class="search-form">
                    <div class="search-box">
                        <i class="bi bi-search"></i>
                        <input type="text" name="search" placeholder="Search name or email…"
                               value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <button type="submit" class="btn-search"><i class="bi bi-search"></i></button>
                </form>
                <span class="result-count"><?= $total_students ?> found</span>
            </div>
        </div>

        <div style="overflow-x:auto">
            <table id="studentsTable">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Student</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($students)): $i = 1;
                    foreach ($students as $s): ?>
                    <tr>
                        <td style="font-family:'DM Mono',monospace;font-size:.77rem;color:#8b949e"><?= $i++ ?></td>
                        <td class="td-user">
                            <strong><?= htmlspecialchars($s['name']) ?></strong>
                            <span><?= htmlspecialchars($s['email']) ?></span>
                        </td>
                        <td>
                            <div style="display:flex;gap:.35rem">
                                <button class="act-btn" title="Edit"
                                        onclick="openEdit(<?= htmlspecialchars(json_encode($s)) ?>)">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" action="manage_students.php" style="display:inline"
                                      onsubmit="return confirm('Delete <?= addslashes($s['name']) ?>?')">
                                    <input type="hidden" name="user_id" value="<?= $s['id'] ?>">
                                    <button type="submit" name="delete_student" class="act-btn red" title="Delete">
                                        <i class="bi bi-trash3"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; else: ?>
                    <tr class="empty-row">
                        <td colspan="3">
                            <i class="bi bi-people"></i>
                            <?= $search ? 'No students match "'.htmlspecialchars($search).'"' : 'No students registered yet.' ?>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- Edit Modal -->
<div class="modal-overlay" id="editModal">
    <div class="modal-box">
        <div class="modal-head">
            <h3><i class="bi bi-pencil-square" style="color:#3fb950;margin-right:.4rem"></i>Edit Student</h3>
            <button class="modal-close" onclick="closeModal()">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST" action="manage_students.php">
                <input type="hidden" name="user_id" id="edit_id">
                <label class="f-label">Full Name</label>
                <input type="text" name="name" id="edit_name" class="f-input" required>
                <label class="f-label">Email Address</label>
                <input type="email" name="email" id="edit_email" class="f-input" required>
                <label class="f-label">New Password <span style="font-weight:400;text-transform:none;font-size:.72rem">(leave blank to keep)</span></label>
                <input type="password" name="new_password" class="f-input" placeholder="Optional">
                <button type="submit" name="edit_student" class="btn-modal-save">
                    <i class="bi bi-check-lg"></i> Save Changes
                </button>
            </form>
        </div>
    </div>
</div>

<script>
function openEdit(s) {
    document.getElementById('edit_id').value    = s.id;
    document.getElementById('edit_name').value  = s.name;
    document.getElementById('edit_email').value = s.email;
    document.getElementById('editModal').classList.add('open');
}
function closeModal() {
    document.getElementById('editModal').classList.remove('open');
}
document.getElementById('editModal').addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});
</script>

<?php include "../includes/footer.php"; ?>