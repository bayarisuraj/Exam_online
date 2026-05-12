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

    // Create Quiz
    if ($action === 'create') {
        $course_id    = (int)$_POST['course_id'];
        $title        = trim($_POST['title']);
        $instructions = trim($_POST['instructions'] ?? '');
        $total_marks  = (float)$_POST['total_marks'];
        $weight_in_ca = (float)$_POST['weight_in_ca'];
        $duration     = (int)$_POST['duration'];
        $available_from = $_POST['available_from'];
        $available_until = $_POST['available_until'];
        $status       = $_POST['status'] ?? 'draft';

        // Verify course ownership
        $chk = $conn->prepare("SELECT id FROM courses WHERE id = ? AND lecturer_id = ?");
        $chk->bind_param("ii", $course_id, $lecturer_id);
        $chk->execute();
        if (!$chk->get_result()->fetch_assoc()) {
            $msg = "Unauthorized."; $msg_type = 'danger';
        } elseif (empty($title) || $total_marks <= 0 || empty($available_from)) {
            $msg = "Title, total marks, and availability dates are required."; $msg_type = 'danger';
        } else {
            $ins = $conn->prepare("
                INSERT INTO quizzes (course_id, lecturer_id, title, instructions, total_marks, weight_in_ca, duration_minutes, available_from, available_until, status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $ins->bind_param("iissddisss", $course_id, $lecturer_id, $title, $instructions, $total_marks, $weight_in_ca, $duration, $available_from, $available_until, $status);
            if ($ins->execute()) {
                $new_id = $conn->insert_id;
                $msg = "Quiz created successfully. <a href='add_quiz_questions.php?quiz_id={$new_id}' style='font-weight:700'>Add questions now &rarr;</a>"; 
                $msg_type = 'success';
            } else {
                $msg = "Failed to create quiz: " . $conn->error; $msg_type = 'danger';
            }
        }
    }

    // Delete Quiz
    if ($action === 'delete') {
        $quiz_id = (int)$_POST['quiz_id'];
        $del = $conn->prepare("DELETE FROM quizzes WHERE id = ? AND lecturer_id = ?");
        $del->bind_param("ii", $quiz_id, $lecturer_id);
        if ($del->execute()) {
            $msg = "Quiz deleted."; $msg_type = 'success';
        }
    }

    // Toggle status
    if ($action === 'toggle_status') {
        $quiz_id    = (int)$_POST['quiz_id'];
        $new_status = $_POST['new_status'];
        if (in_array($new_status, ['draft','published','closed'])) {
            $upd = $conn->prepare("UPDATE quizzes SET status = ? WHERE id = ? AND lecturer_id = ?");
            $upd->bind_param("sii", $new_status, $quiz_id, $lecturer_id);
            $upd->execute();
            $msg = "Status updated to " . ucfirst($new_status) . "."; $msg_type = 'success';
        }
    }
}

// ── Filters ───────────────────────────────────────────────────────
$filter_course = (int)($_GET['course_id'] ?? ($courses[0]['id'] ?? 0));
$view_mode     = $_GET['view'] ?? 'list'; // list | create

// ── Quizzes for selected course ──────────────────────────────
$quizzes = [];
if ($filter_course) {
    $qz = $conn->prepare("
        SELECT q.*, c.course_name, c.course_code,
               (SELECT COUNT(*) FROM quiz_questions qq WHERE qq.quiz_id = q.id) AS question_count,
               (SELECT COUNT(*) FROM quiz_attempts qa WHERE qa.quiz_id = q.id) AS attempt_count
        FROM quizzes q
        JOIN courses c ON c.id = q.course_id
        WHERE q.course_id = ? AND q.lecturer_id = ?
        ORDER BY q.created_at DESC
    ");
    $qz->bind_param("ii", $filter_course, $lecturer_id);
    $qz->execute();
    $quizzes = $qz->get_result()->fetch_all(MYSQLI_ASSOC);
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
.qz-shell { max-width:1200px; margin:0 auto; padding:1.75rem 1.25rem 4rem; }
.page-title { font-size:1.35rem; font-weight:700; color:#1a2e35; margin-bottom:1.5rem; display:flex; align-items:center; gap:.5rem; }

/* Tabs */
.qz-tabs { display:flex; gap:.5rem; margin-bottom:1.5rem; flex-wrap:wrap; }
.qz-tab { padding:.45rem 1.1rem; border-radius:8px; border:1px solid var(--teal-border); background:#fff; color:#495057; font-size:.85rem; font-weight:600; text-decoration:none; transition:all .18s; }
.qz-tab.active, .qz-tab:hover { background:var(--teal); color:#fff; border-color:var(--teal); }

/* Panel */
.panel { background:#fff; border:1px solid var(--teal-border); border-radius:var(--radius); overflow:hidden; margin-bottom:1.5rem; }
.panel-head { display:flex; justify-content:space-between; align-items:center; padding:.85rem 1.1rem; border-bottom:1px solid var(--teal-border); background:var(--teal-pale); }
.panel-head h3 { font-size:.92rem; font-weight:700; color:var(--teal-dark); margin:0; }

/* Table */
.qz-table { width:100%; border-collapse:collapse; font-size:.86rem; }
.qz-table thead th { background:var(--teal-dark); color:#fff; padding:.6rem .9rem; text-align:left; font-size:.72rem; text-transform:uppercase; letter-spacing:.07em; font-weight:700; white-space:nowrap; }
.qz-table tbody tr { border-bottom:1px solid var(--teal-border); transition:background .15s; }
.qz-table tbody tr:hover { background:var(--teal-pale); }
.qz-table tbody td { padding:.7rem .9rem; vertical-align:middle; }

/* Status badge */
.sbadge { display:inline-block; padding:.2rem .6rem; border-radius:20px; font-size:.7rem; font-weight:700; text-transform:uppercase; }
.sb-draft     { background:#f0f0f0; color:#6b7c8d; }
.sb-published { background:#e8f5e9; color:#2e7d5e; }
.sb-closed    { background:#fdecea; color:#c0392b; }

/* Form */
.form-grid { display:grid; grid-template-columns:1fr 1fr; gap:1.1rem; }
@media (max-width:700px) { .form-grid { grid-template-columns:1fr; } }
.form-group label { font-size:.78rem; font-weight:700; color:#6b7c8d; text-transform:uppercase; letter-spacing:.05em; display:block; margin-bottom:.35rem; }
.form-group input, .form-group select, .form-group textarea {
    width:100%; border:1px solid var(--teal-border); border-radius:8px;
    padding:.5rem .75rem; font-size:.88rem; color:#1a2e35; background:#f8fafb;
}
.form-group textarea { min-height:100px; resize:vertical; }
.form-full { grid-column:1/-1; }

.btn-save { background:var(--teal); color:#fff; border:none; border-radius:9px; padding:.55rem 1.4rem; font-size:.88rem; font-weight:700; cursor:pointer; transition:background .18s; }
.btn-save:hover { background:var(--teal-dark); }
.btn-sm-teal { display:inline-flex; align-items:center; gap:.25rem; padding:.28rem .7rem; border-radius:6px; background:var(--teal); color:#fff; border:none; font-size:.75rem; font-weight:700; cursor:pointer; text-decoration:none; transition:background .18s; white-space:nowrap; }
.btn-sm-teal:hover { background:var(--teal-dark); color:#fff; }

.qz-alert { padding:.75rem 1.1rem; border-radius:9px; margin-bottom:1.25rem; font-size:.88rem; font-weight:600; }
.qz-alert.success { background:#e8f5e9; color:#2e7d5e; border:1px solid #c8e6c9; }
.qz-alert.danger  { background:#fdecea; color:#c0392b; border:1px solid #ffcdd2; }
</style>

<div class="qz-shell">

    <div class="page-title">
        <i class="bi bi-patch-question" style="color:var(--teal)"></i> Quizzes
    </div>

    <?php if ($msg): ?>
        <div class="qz-alert <?= $msg_type ?>"><?= $msg ?></div>
    <?php endif; ?>

    <div class="qz-tabs">
        <a href="?course_id=<?= $filter_course ?>&view=list" class="qz-tab <?= $view_mode==='list' ? 'active' : '' ?>">
            <i class="bi bi-list-ul me-1"></i> All Quizzes
        </a>
        <a href="?course_id=<?= $filter_course ?>&view=create" class="qz-tab <?= $view_mode==='create' ? 'active' : '' ?>">
            <i class="bi bi-plus-circle me-1"></i> Create Quiz
        </a>
    </div>

    <!-- Course filter -->
    <form method="GET" action="" style="display:inline">
        <div class="filter-bar" style="background:#fff; border:1px solid var(--teal-border); border-radius:var(--radius); padding:1rem; margin-bottom:1.5rem;">
            <label style="font-size:.75rem; font-weight:700; color:#6b7c8d; text-transform:uppercase; display:block; margin-bottom:.3rem;">Course</label>
            <select name="course_id" onchange="this.form.submit()" style="border:1px solid var(--teal-border); border-radius:8px; padding:.45rem .75rem; font-size:.88rem; min-width:220px;">
                <?php foreach ($courses as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $filter_course==$c['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['course_code'] . ' — ' . $c['course_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <input type="hidden" name="view" value="<?= htmlspecialchars($view_mode) ?>">
        </div>
    </form>

    <?php if ($view_mode === 'list'): ?>
        <div class="panel">
            <div class="panel-head">
                <h3><i class="bi bi-collection" style="color:var(--teal)"></i> Quizzes for Course</h3>
            </div>
            <div style="overflow-x:auto">
                <table class="qz-table">
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Availability</th>
                            <th>Questions</th>
                            <th>Attempts</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($quizzes as $q): ?>
                        <tr>
                            <td>
                                <div style="font-weight:600"><?= htmlspecialchars($q['title']) ?></div>
                                <div style="font-size:.75rem;color:#9aafb8"><?= $q['duration_minutes'] ?> mins · <?= $q['total_marks'] ?> marks</div>
                            </td>
                            <td>
                                <div style="font-size:.8rem"><?= date('d M, H:i', strtotime($q['available_from'])) ?></div>
                                <div style="font-size:.8rem;color:#9aafb8">to <?= date('d M, H:i', strtotime($q['available_until'])) ?></div>
                            </td>
                            <td style="font-weight:700"><?= $q['question_count'] ?></td>
                            <td style="font-weight:700"><?= $q['attempt_count'] ?></td>
                            <td><span class="sbadge sb-<?= $q['status'] ?>"><?= ucfirst($q['status']) ?></span></td>
                            <td>
                                <div style="display:flex;gap:.3rem">
                                    <a href="add_quiz_questions.php?quiz_id=<?= $q['id'] ?>" class="btn-sm-teal" title="Manage Questions">
                                        <i class="bi bi-question-circle"></i> Questions
                                    </a>
                                    <form method="POST" style="display:inline">
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="quiz_id" value="<?= $q['id'] ?>">
                                        <?php if ($q['status'] === 'draft'): ?>
                                            <input type="hidden" name="new_status" value="published">
                                            <button type="submit" class="btn-sm-teal" style="background:var(--amber)"><i class="bi bi-send"></i> Publish</button>
                                        <?php elseif ($q['status'] === 'published'): ?>
                                            <input type="hidden" name="new_status" value="closed">
                                            <button type="submit" class="btn-sm-teal" style="background:var(--amber)"><i class="bi bi-lock"></i> Close</button>
                                        <?php else: ?>
                                            <input type="hidden" name="new_status" value="published">
                                            <button type="submit" class="btn-sm-teal" style="background:var(--amber)"><i class="bi bi-arrow-repeat"></i> Reopen</button>
                                        <?php endif; ?>
                                    </form>
                                    <form method="POST" style="display:inline" onsubmit="return confirm('Delete this quiz?')">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="quiz_id" value="<?= $q['id'] ?>">
                                        <button type="submit" class="btn-sm-teal" style="background:var(--red)"><i class="bi bi-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($quizzes)): ?>
                        <tr><td colspan="6" style="text-align:center;padding:2rem;color:#9aafb8">No quizzes found for this course.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php elseif ($view_mode === 'create'): ?>
        <div class="panel">
            <div class="panel-head">
                <h3><i class="bi bi-plus-circle"></i> Create New Quiz</h3>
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
                            <label>Quiz Title</label>
                            <input type="text" name="title" placeholder="e.g. Weekly Quiz 1: Introduction" required>
                        </div>
                        <div class="form-group form-full">
                            <label>Instructions</label>
                            <textarea name="instructions" placeholder="Enter instructions for students..."></textarea>
                        </div>
                        <div class="form-group">
                            <label>Total Marks</label>
                            <input type="number" name="total_marks" min="1" value="10" required>
                        </div>
                        <div class="form-group">
                            <label>Weight in CA (%)</label>
                            <input type="number" name="weight_in_ca" min="0" max="100" value="5">
                        </div>
                        <div class="form-group">
                            <label>Duration (Minutes)</label>
                            <input type="number" name="duration" min="1" value="30" required>
                        </div>
                        <div class="form-group">
                            <label>Status</label>
                            <select name="status">
                                <option value="draft">Draft</option>
                                <option value="published">Published</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Available From</label>
                            <input type="datetime-local" name="available_from" required>
                        </div>
                        <div class="form-group">
                            <label>Available Until</label>
                            <input type="datetime-local" name="available_until" required>
                        </div>
                        <div class="form-full" style="display:flex;justify-content:flex-end;gap:.75rem;margin-top:1rem">
                            <a href="?course_id=<?= $filter_course ?>&view=list" class="qz-tab">Cancel</a>
                            <button type="submit" class="btn-save">Create Quiz</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php include "../includes/footer.php"; ?>
