<?php
session_start();
date_default_timezone_set('Africa/Accra');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'lecturer') {
    header("Location: ../auth/login.php");
    exit();
}

require_once "../config/db.php";

$lecturer_id = (int)($_SESSION['user_id'] ?? 0);
if (!$lecturer_id) { session_destroy(); header("Location: ../auth/login.php"); exit(); }

$msg = $msg_type = '';

// ── Fetch lecturer's courses ──────────────────────────────────────
$courses_res = $conn->prepare("SELECT id, course_name, course_code FROM courses WHERE lecturer_id = ? ORDER BY course_name");
$courses_res->bind_param("i", $lecturer_id);
$courses_res->execute();
$courses = $courses_res->get_result()->fetch_all(MYSQLI_ASSOC);

// ── Handle POST ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Create assignment
    if ($action === 'create') {
        $course_id    = (int)$_POST['course_id'];
        $title        = trim($_POST['title']);
        $description  = trim($_POST['description'] ?? '');
        $total_marks  = (float)$_POST['total_marks'];
        $weight_in_ca = (float)$_POST['weight_in_ca'];
        $due_date     = $_POST['due_date'];
        $allow_late   = isset($_POST['allow_late']) ? 1 : 0;
        $status       = $_POST['status'] ?? 'draft';

        // Verify course ownership
        $chk = $conn->prepare("SELECT id FROM courses WHERE id = ? AND lecturer_id = ?");
        $chk->bind_param("ii", $course_id, $lecturer_id);
        $chk->execute();
        if (!$chk->get_result()->fetch_assoc()) {
            $msg = "Unauthorized."; $msg_type = 'danger';
        } elseif (empty($title) || $total_marks <= 0 || empty($due_date)) {
            $msg = "Title, total marks, and due date are required."; $msg_type = 'danger';
        } else {
            $ins = $conn->prepare("
                INSERT INTO assignments (course_id, lecturer_id, title, description, total_marks, weight_in_ca, due_date, allow_late, status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $ins->bind_param("iissddsss", $course_id, $lecturer_id, $title, $description, $total_marks, $weight_in_ca, $due_date, $allow_late, $status);
            if ($ins->execute()) {
                $msg = "Assignment created successfully."; $msg_type = 'success';
            } else {
                $msg = "Failed to create assignment."; $msg_type = 'danger';
            }
        }
    }

    // Grade a submission
    if ($action === 'grade') {
        $submission_id = (int)$_POST['submission_id'];
        $marks         = (float)$_POST['marks_obtained'];
        $feedback      = trim($_POST['feedback'] ?? '');

        $upd = $conn->prepare("
            UPDATE assignment_submissions
            SET marks_obtained = ?, feedback = ?, marked_by = ?, marked_at = NOW()
            WHERE id = ?
        ");
        $upd->bind_param("dsii", $marks, $feedback, $lecturer_id, $submission_id);
        if ($upd->execute()) {
            $msg = "Submission graded."; $msg_type = 'success';
        } else {
            $msg = "Failed to save grade."; $msg_type = 'danger';
        }
    }

    // Delete assignment
    if ($action === 'delete') {
        $asgn_id = (int)$_POST['assignment_id'];
        $del = $conn->prepare("DELETE FROM assignments WHERE id = ? AND lecturer_id = ?");
        $del->bind_param("ii", $asgn_id, $lecturer_id);
        if ($del->execute()) {
            $msg = "Assignment deleted."; $msg_type = 'success';
        }
    }

    // Toggle publish/draft
    if ($action === 'toggle_status') {
        $asgn_id    = (int)$_POST['assignment_id'];
        $new_status = $_POST['new_status'];
        if (in_array($new_status, ['draft','published','closed'])) {
            $upd = $conn->prepare("UPDATE assignments SET status = ? WHERE id = ? AND lecturer_id = ?");
            $upd->bind_param("sii", $new_status, $asgn_id, $lecturer_id);
            $upd->execute();
            $msg = "Status updated to " . ucfirst($new_status) . "."; $msg_type = 'success';
        }
    }
}

// ── Filters ───────────────────────────────────────────────────────
$filter_course = (int)($_GET['course_id'] ?? ($courses[0]['id'] ?? 0));
$view_mode     = $_GET['view'] ?? 'list'; // list | submissions | create

// ── Assignments for selected course ──────────────────────────────
$assignments = [];
if ($filter_course) {
    $as = $conn->prepare("
        SELECT a.*, c.course_name, c.course_code,
               COUNT(s.id) AS submission_count,
               SUM(CASE WHEN s.marks_obtained IS NOT NULL THEN 1 ELSE 0 END) AS graded_count
        FROM assignments a
        JOIN courses c ON c.id = a.course_id
        LEFT JOIN assignment_submissions s ON s.assignment_id = a.id
        WHERE a.course_id = ? AND a.lecturer_id = ?
        GROUP BY a.id
        ORDER BY a.due_date DESC
    ");
    $as->bind_param("ii", $filter_course, $lecturer_id);
    $as->execute();
    $assignments = $as->get_result()->fetch_all(MYSQLI_ASSOC);
}

// ── Submissions for a specific assignment ─────────────────────────
$selected_assignment = null;
$submissions = [];
if ($view_mode === 'submissions' && isset($_GET['assignment_id'])) {
    $asgn_id = (int)$_GET['assignment_id'];
    $sa = $conn->prepare("SELECT * FROM assignments WHERE id = ? AND lecturer_id = ?");
    $sa->bind_param("ii", $asgn_id, $lecturer_id);
    $sa->execute();
    $selected_assignment = $sa->get_result()->fetch_assoc();

    if ($selected_assignment) {
        $ss = $conn->prepare("
            SELECT sub.*, s.name AS student_name, s.student_number, s.email
            FROM assignment_submissions sub
            JOIN students s ON s.id = sub.student_id
            WHERE sub.assignment_id = ?
            ORDER BY sub.submitted_at DESC
        ");
        $ss->bind_param("i", $asgn_id);
        $ss->execute();
        $submissions = $ss->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

include "../includes/header.php";
?>

<style>
:root {
    --teal:#3d8b8d; --teal-dark:#2d6e70; --teal-light:#56a8aa;
    --teal-pale:#eaf5f5; --teal-border:#c0dfe0;
    --amber:#d29922; --green:#2e7d5e; --red:#c0392b;
    --radius:12px;
}
.asgn-shell { max-width:1200px; margin:0 auto; padding:1.75rem 1.25rem 4rem; }
.page-title { font-size:1.35rem; font-weight:700; color:#1a2e35; margin-bottom:1.5rem; display:flex; align-items:center; gap:.5rem; }

/* Tabs */
.asgn-tabs { display:flex; gap:.5rem; margin-bottom:1.5rem; flex-wrap:wrap; }
.asgn-tab { padding:.45rem 1.1rem; border-radius:8px; border:1px solid var(--teal-border); background:#fff; color:#495057; font-size:.85rem; font-weight:600; text-decoration:none; transition:all .18s; }
.asgn-tab.active, .asgn-tab:hover { background:var(--teal); color:#fff; border-color:var(--teal); }

/* Filter bar */
.filter-bar { background:#fff; border:1px solid var(--teal-border); border-radius:var(--radius); padding:1rem 1.25rem; margin-bottom:1.5rem; display:flex; gap:.75rem; flex-wrap:wrap; align-items:flex-end; }
.filter-bar label { font-size:.75rem; font-weight:700; color:#6b7c8d; text-transform:uppercase; letter-spacing:.06em; display:block; margin-bottom:.3rem; }
.filter-bar select { border:1px solid var(--teal-border); border-radius:8px; padding:.45rem .75rem; font-size:.88rem; color:#1a2e35; background:#f8fafb; min-width:220px; }
.filter-bar select:focus { outline:none; border-color:var(--teal); }

/* Panel */
.panel { background:#fff; border:1px solid var(--teal-border); border-radius:var(--radius); overflow:hidden; margin-bottom:1.5rem; }
.panel-head { display:flex; justify-content:space-between; align-items:center; padding:.85rem 1.1rem; border-bottom:1px solid var(--teal-border); background:var(--teal-pale); }
.panel-head h3 { font-size:.92rem; font-weight:700; color:var(--teal-dark); margin:0; }

/* Table */
.asgn-table { width:100%; border-collapse:collapse; font-size:.86rem; }
.asgn-table thead th { background:var(--teal-dark); color:#fff; padding:.6rem .9rem; text-align:left; font-size:.72rem; text-transform:uppercase; letter-spacing:.07em; font-weight:700; white-space:nowrap; }
.asgn-table tbody tr { border-bottom:1px solid var(--teal-border); transition:background .15s; }
.asgn-table tbody tr:hover { background:var(--teal-pale); }
.asgn-table tbody td { padding:.7rem .9rem; vertical-align:middle; }

/* Status badge */
.sbadge { display:inline-block; padding:.2rem .6rem; border-radius:20px; font-size:.7rem; font-weight:700; text-transform:uppercase; }
.sb-draft     { background:#f0f0f0; color:#6b7c8d; }
.sb-published { background:#e8f5e9; color:#2e7d5e; }
.sb-closed    { background:#fdecea; color:#c0392b; }
.sb-late      { background:#fff8e1; color:#d29922; }

/* Form */
.form-grid { display:grid; grid-template-columns:1fr 1fr; gap:1.1rem; }
@media (max-width:700px) { .form-grid { grid-template-columns:1fr; } }
.form-group label { font-size:.78rem; font-weight:700; color:#6b7c8d; text-transform:uppercase; letter-spacing:.05em; display:block; margin-bottom:.35rem; }
.form-group input, .form-group select, .form-group textarea {
    width:100%; border:1px solid var(--teal-border); border-radius:8px;
    padding:.5rem .75rem; font-size:.88rem; color:#1a2e35; background:#f8fafb;
}
.form-group input:focus, .form-group select:focus, .form-group textarea:focus {
    outline:none; border-color:var(--teal); box-shadow:0 0 0 3px rgba(61,139,141,.12); background:#fff;
}
.form-group textarea { min-height:100px; resize:vertical; }
.form-full { grid-column:1/-1; }

/* Buttons */
.btn-save { background:var(--teal); color:#fff; border:none; border-radius:9px; padding:.55rem 1.4rem; font-size:.88rem; font-weight:700; cursor:pointer; transition:background .18s; }
.btn-save:hover { background:var(--teal-dark); }
.btn-sm-teal { display:inline-flex; align-items:center; gap:.25rem; padding:.28rem .7rem; border-radius:6px; background:var(--teal); color:#fff; border:none; font-size:.75rem; font-weight:700; cursor:pointer; text-decoration:none; transition:background .18s; white-space:nowrap; }
.btn-sm-teal:hover { background:var(--teal-dark); color:#fff; }
.btn-sm-red { display:inline-flex; align-items:center; gap:.25rem; padding:.28rem .7rem; border-radius:6px; background:#fdecea; color:#c0392b; border:1px solid #ffcdd2; font-size:.75rem; font-weight:700; cursor:pointer; transition:all .15s; }
.btn-sm-red:hover { background:#c0392b; color:#fff; }
.btn-sm-amber { display:inline-flex; align-items:center; gap:.25rem; padding:.28rem .7rem; border-radius:6px; background:#fff8e1; color:#d29922; border:1px solid #ffe082; font-size:.75rem; font-weight:700; cursor:pointer; transition:all .15s; }
.btn-sm-amber:hover { background:#d29922; color:#fff; }

/* Progress bar */
.prog-wrap { background:#eee; border-radius:10px; height:7px; width:80px; overflow:hidden; display:inline-block; vertical-align:middle; margin-left:.4rem; }
.prog-fill  { height:100%; background:var(--teal); border-radius:10px; }

/* Alert */
.asgn-alert { padding:.75rem 1.1rem; border-radius:9px; margin-bottom:1.25rem; font-size:.88rem; font-weight:600; }
.asgn-alert.success { background:#e8f5e9; color:#2e7d5e; border:1px solid #c8e6c9; }
.asgn-alert.danger  { background:#fdecea; color:#c0392b; border:1px solid #ffcdd2; }

/* Grade modal */
.modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:9999; align-items:center; justify-content:center; }
.modal-overlay.show { display:flex; }
.modal-box { background:#fff; border-radius:var(--radius); padding:1.5rem; width:100%; max-width:480px; box-shadow:0 20px 60px rgba(0,0,0,.2); }
.modal-box h4 { font-size:1rem; font-weight:700; color:#1a2e35; margin:0 0 1rem; }
.modal-close { float:right; background:none; border:none; font-size:1.2rem; cursor:pointer; color:#6b7c8d; margin-top:-.25rem; }

.empty-state { text-align:center; padding:3rem 1rem; color:#9aafb8; }
.empty-state i { font-size:2.5rem; display:block; margin-bottom:.75rem; }
.empty-state p { font-size:.9rem; margin:0; }
</style>

<div class="asgn-shell">

    <div class="page-title">
        <i class="bi bi-journal-text" style="color:var(--teal)"></i> Assignments
    </div>

    <?php if ($msg): ?>
        <div class="asgn-alert <?= $msg_type ?>"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <!-- Tabs -->
    <div class="asgn-tabs">
        <a href="?course_id=<?= $filter_course ?>&view=list" class="asgn-tab <?= $view_mode==='list' ? 'active' : '' ?>">
            <i class="bi bi-list-ul me-1"></i> All Assignments
        </a>
        <a href="?course_id=<?= $filter_course ?>&view=create" class="asgn-tab <?= $view_mode==='create' ? 'active' : '' ?>">
            <i class="bi bi-plus-circle me-1"></i> Create Assignment
        </a>
    </div>

    <!-- Course filter -->
    <form method="GET" action="" style="display:inline">
        <input type="hidden" name="view" value="<?= htmlspecialchars($view_mode) ?>">
        <div class="filter-bar">
            <div>
                <label>Course</label>
                <select name="course_id" onchange="this.form.submit()">
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= $filter_course==$c['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['course_code'] . ' — ' . $c['course_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </form>

    <!-- ── LIST VIEW ── -->
    <?php if ($view_mode === 'list'): ?>

        <div class="panel">
            <div class="panel-head">
                <h3><i class="bi bi-journal-text" style="color:var(--teal)"></i> Assignments</h3>
                <span style="font-size:.8rem;color:#6b7c8d"><?= count($assignments) ?> total</span>
            </div>

            <?php if (empty($assignments)): ?>
                <div class="empty-state">
                    <i class="bi bi-journal-x"></i>
                    <p>No assignments yet. <a href="?course_id=<?= $filter_course ?>&view=create" style="color:var(--teal)">Create one</a>.</p>
                </div>
            <?php else: ?>
            <div style="overflow-x:auto">
                <table class="asgn-table">
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Due Date</th>
                            <th>Marks</th>
                            <th>CA Weight</th>
                            <th>Submissions</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($assignments as $a): ?>
                        <?php
                            $pct = $a['submission_count'] > 0 ? round(($a['graded_count']/$a['submission_count'])*100) : 0;
                            $overdue = strtotime($a['due_date']) < time() && $a['status'] === 'published';
                        ?>
                        <tr>
                            <td>
                                <div style="font-weight:600"><?= htmlspecialchars($a['title']) ?></div>
                                <?php if ($a['description']): ?>
                                <div style="font-size:.75rem;color:#9aafb8;margin-top:.15rem"><?= htmlspecialchars(substr($a['description'],0,60)) ?>...</div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="font-size:.85rem"><?= date('d M Y', strtotime($a['due_date'])) ?></div>
                                <div style="font-size:.75rem;color:<?= $overdue ? '#c0392b' : '#9aafb8' ?>"><?= date('H:i', strtotime($a['due_date'])) ?><?= $overdue ? ' · Overdue' : '' ?></div>
                            </td>
                            <td style="font-weight:700;font-family:monospace"><?= $a['total_marks'] ?></td>
                            <td><?= $a['weight_in_ca'] ?>%</td>
                            <td>
                                <span style="font-weight:700"><?= $a['submission_count'] ?></span> submitted
                                <span style="color:#6b7c8d">(<?= $a['graded_count'] ?> graded)</span>
                                <?php if ($a['submission_count'] > 0): ?>
                                <div class="prog-wrap"><div class="prog-fill" style="width:<?= $pct ?>%"></div></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="sbadge sb-<?= $a['status'] ?>"><?= ucfirst($a['status']) ?></span></td>
                            <td>
                                <div style="display:flex;gap:.3rem;flex-wrap:wrap">
                                    <a href="?course_id=<?= $filter_course ?>&view=submissions&assignment_id=<?= $a['id'] ?>" class="btn-sm-teal">
                                        <i class="bi bi-eye"></i> Submissions
                                    </a>
                                    <!-- Toggle publish/draft -->
                                    <form method="POST" style="display:inline">
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="assignment_id" value="<?= $a['id'] ?>">
                                        <?php if ($a['status'] === 'draft'): ?>
                                            <input type="hidden" name="new_status" value="published">
                                            <button type="submit" class="btn-sm-amber"><i class="bi bi-send"></i> Publish</button>
                                        <?php elseif ($a['status'] === 'published'): ?>
                                            <input type="hidden" name="new_status" value="closed">
                                            <button type="submit" class="btn-sm-amber"><i class="bi bi-lock"></i> Close</button>
                                        <?php else: ?>
                                            <input type="hidden" name="new_status" value="published">
                                            <button type="submit" class="btn-sm-amber"><i class="bi bi-arrow-repeat"></i> Reopen</button>
                                        <?php endif; ?>
                                    </form>
                                    <form method="POST" style="display:inline" onsubmit="return confirm('Delete this assignment?')">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="assignment_id" value="<?= $a['id'] ?>">
                                        <button type="submit" class="btn-sm-red"><i class="bi bi-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>

    <!-- ── SUBMISSIONS VIEW ── -->
    <?php elseif ($view_mode === 'submissions' && $selected_assignment): ?>

        <div style="margin-bottom:1rem">
            <a href="?course_id=<?= $filter_course ?>&view=list" style="color:var(--teal);font-size:.85rem;font-weight:600;text-decoration:none">
                <i class="bi bi-arrow-left me-1"></i> Back to Assignments
            </a>
        </div>

        <!-- Assignment info card -->
        <div class="panel" style="margin-bottom:1.25rem">
            <div class="panel-head">
                <h3><i class="bi bi-journal-check" style="color:var(--teal)"></i> <?= htmlspecialchars($selected_assignment['title']) ?></h3>
                <span class="sbadge sb-<?= $selected_assignment['status'] ?>"><?= ucfirst($selected_assignment['status']) ?></span>
            </div>
            <div style="padding:1rem 1.1rem;display:flex;gap:2rem;flex-wrap:wrap;font-size:.86rem">
                <div><span style="color:#6b7c8d">Total Marks:</span> <strong><?= $selected_assignment['total_marks'] ?></strong></div>
                <div><span style="color:#6b7c8d">CA Weight:</span> <strong><?= $selected_assignment['weight_in_ca'] ?>%</strong></div>
                <div><span style="color:#6b7c8d">Due:</span> <strong><?= date('d M Y H:i', strtotime($selected_assignment['due_date'])) ?></strong></div>
                <div><span style="color:#6b7c8d">Late Allowed:</span> <strong><?= $selected_assignment['allow_late'] ? 'Yes' : 'No' ?></strong></div>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head">
                <h3><i class="bi bi-people" style="color:var(--teal)"></i> Submissions</h3>
                <span style="font-size:.8rem;color:#6b7c8d"><?= count($submissions) ?> received</span>
            </div>

            <?php if (empty($submissions)): ?>
                <div class="empty-state">
                    <i class="bi bi-inbox"></i>
                    <p>No submissions yet.</p>
                </div>
            <?php else: ?>
            <div style="overflow-x:auto">
                <table class="asgn-table">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Submitted At</th>
                            <th>Late?</th>
                            <th>File / Text</th>
                            <th>Marks</th>
                            <th>Feedback</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($submissions as $sub): ?>
                        <tr>
                            <td>
                                <div style="font-weight:600"><?= htmlspecialchars($sub['student_name']) ?></div>
                                <div style="font-size:.75rem;color:#9aafb8"><?= htmlspecialchars($sub['student_number']) ?></div>
                            </td>
                            <td style="font-size:.83rem"><?= date('d M Y H:i', strtotime($sub['submitted_at'])) ?></td>
                            <td><?= $sub['is_late'] ? '<span class="sbadge sb-late">Late</span>' : '—' ?></td>
                            <td>
                                <?php if ($sub['file_path']): ?>
                                    <a href="../<?= htmlspecialchars($sub['file_path']) ?>" target="_blank" class="btn-sm-teal" style="font-size:.75rem"><i class="bi bi-download"></i> File</a>
                                <?php elseif ($sub['submission_text']): ?>
                                    <span style="font-size:.8rem;color:#6b7c8d" title="<?= htmlspecialchars($sub['submission_text']) ?>">Text (<?= strlen($sub['submission_text']) ?> chars)</span>
                                <?php else: ?>
                                    <span style="color:#9aafb8">—</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-weight:700;font-family:monospace">
                                <?= $sub['marks_obtained'] !== null ? $sub['marks_obtained'] . ' / ' . $selected_assignment['total_marks'] : '<span style="color:#9aafb8">Ungraded</span>' ?>
                            </td>
                            <td style="font-size:.8rem;color:#6b7c8d;max-width:140px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                                <?= $sub['feedback'] ? htmlspecialchars($sub['feedback']) : '—' ?>
                            </td>
                            <td>
                                <button class="btn-sm-teal" onclick="openGrade(<?= $sub['id'] ?>, '<?= htmlspecialchars(addslashes($sub['student_name'])) ?>', <?= $sub['marks_obtained'] ?? 'null' ?>, '<?= htmlspecialchars(addslashes($sub['feedback'] ?? '')) ?>', <?= $selected_assignment['total_marks'] ?>)">
                                    <i class="bi bi-pencil"></i> Grade
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>

    <!-- ── CREATE VIEW ── -->
    <?php elseif ($view_mode === 'create'): ?>

        <div class="panel">
            <div class="panel-head">
                <h3><i class="bi bi-plus-circle" style="color:var(--teal)"></i> Create New Assignment</h3>
            </div>
            <div style="padding:1.5rem">
                <form method="POST">
                    <input type="hidden" name="action" value="create">
                    <div class="form-grid">
                        <div class="form-group form-full">
                            <label>Course</label>
                            <select name="course_id" required>
                                <?php foreach ($courses as $c): ?>
                                    <option value="<?= $c['id'] ?>" <?= $filter_course==$c['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($c['course_code'] . ' — ' . $c['course_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group form-full">
                            <label>Assignment Title</label>
                            <input type="text" name="title" placeholder="e.g. Research Paper on TCP/IP" required>
                        </div>
                        <div class="form-group form-full">
                            <label>Description / Instructions</label>
                            <textarea name="description" placeholder="Describe what students should do..."></textarea>
                        </div>
                        <div class="form-group">
                            <label>Total Marks</label>
                            <input type="number" name="total_marks" min="1" step="0.5" placeholder="e.g. 20" required>
                        </div>
                        <div class="form-group">
                            <label>Weight in CA (%)</label>
                            <input type="number" name="weight_in_ca" min="0" max="100" step="0.5" placeholder="e.g. 30">
                        </div>
                        <div class="form-group">
                            <label>Due Date & Time</label>
                            <input type="datetime-local" name="due_date" required>
                        </div>
                        <div class="form-group">
                            <label>Status</label>
                            <select name="status">
                                <option value="draft">Draft</option>
                                <option value="published">Published</option>
                            </select>
                        </div>
                        <div class="form-group form-full" style="display:flex;align-items:center;gap:.6rem">
                            <input type="checkbox" name="allow_late" id="allow_late" style="width:auto">
                            <label for="allow_late" style="margin:0;text-transform:none;letter-spacing:0;font-size:.88rem;font-weight:600;color:#1a2e35;cursor:pointer">Allow late submissions</label>
                        </div>
                        <div class="form-full" style="display:flex;justify-content:flex-end;gap:.75rem">
                            <a href="?course_id=<?= $filter_course ?>&view=list" class="btn-sm-red" style="padding:.5rem 1.1rem;font-size:.88rem">Cancel</a>
                            <button type="submit" class="btn-save">
                                <i class="bi bi-check2 me-1"></i> Create Assignment
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

    <?php endif; ?>

</div>

<!-- Grade Modal -->
<div class="modal-overlay" id="gradeModal">
    <div class="modal-box">
        <h4>
            <i class="bi bi-pencil-square" style="color:var(--teal)"></i>
            Grade Submission
            <button class="modal-close" onclick="closeGrade()">&times;</button>
        </h4>
        <form method="POST">
            <input type="hidden" name="action" value="grade">
            <input type="hidden" name="submission_id" id="grade_sub_id">
            <div class="form-group" style="margin-bottom:.85rem">
                <label>Student</label>
                <input type="text" id="grade_student_name" readonly style="background:#f0f0f0">
            </div>
            <div class="form-group" style="margin-bottom:.85rem">
                <label>Marks Obtained (out of <span id="grade_total"></span>)</label>
                <input type="number" name="marks_obtained" id="grade_marks" min="0" step="0.5" required>
            </div>
            <div class="form-group" style="margin-bottom:1.1rem">
                <label>Feedback</label>
                <textarea name="feedback" id="grade_feedback" placeholder="Optional feedback for student..." style="min-height:80px"></textarea>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:.6rem">
                <button type="button" class="btn-sm-red" onclick="closeGrade()" style="padding:.45rem 1rem;font-size:.86rem">Cancel</button>
                <button type="submit" class="btn-save" style="padding:.45rem 1.2rem">Save Grade</button>
            </div>
        </form>
    </div>
</div>

<script>
function openGrade(subId, name, marks, feedback, total) {
    document.getElementById('grade_sub_id').value    = subId;
    document.getElementById('grade_student_name').value = name;
    document.getElementById('grade_marks').value     = marks ?? '';
    document.getElementById('grade_marks').max       = total;
    document.getElementById('grade_feedback').value  = feedback;
    document.getElementById('grade_total').textContent = total;
    document.getElementById('gradeModal').classList.add('show');
}
function closeGrade() {
    document.getElementById('gradeModal').classList.remove('show');
}
document.getElementById('gradeModal').addEventListener('click', function(e) {
    if (e.target === this) closeGrade();
});
</script>

<?php include "../includes/footer.php"; ?>