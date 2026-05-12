<?php
require_once "../config/db.php";
session_status() === PHP_SESSION_ACTIVE ?: session_start();
date_default_timezone_set('Africa/Accra');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'lecturer') {
    header("Location: ../auth/login.php");
    exit();
}



$lecturer_id = (int)($_SESSION['user_id'] ?? 0);
if (!$lecturer_id) { session_destroy(); header("Location: ../auth/login.php"); exit(); }

// ── Fetch lecturer's courses ──────────────────────────────────────
$courses_res = $conn->prepare("SELECT id, course_name, course_code FROM courses WHERE lecturer_id = ? ORDER BY course_name");
$courses_res->bind_param("i", $lecturer_id);
$courses_res->execute();
$courses = $courses_res->get_result()->fetch_all(MYSQLI_ASSOC);

// ── Handle POST: mark/update attendance ──────────────────────────
$msg = $msg_type = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    if ($_POST['action'] === 'mark') {
        $course_id    = (int)$_POST['course_id'];
        $session_date = $conn->real_escape_string($_POST['session_date']);
        $records      = $_POST['records'] ?? [];

        // Verify course belongs to lecturer
        $chk = $conn->prepare("SELECT id FROM courses WHERE id = ? AND lecturer_id = ?");
        $chk->bind_param("ii", $course_id, $lecturer_id);
        $chk->execute();
        if (!$chk->get_result()->fetch_assoc()) {
            $msg = "Unauthorized course."; $msg_type = 'danger';
        } else {
            $ins = $conn->prepare("
                INSERT INTO attendance (course_id, student_id, lecturer_id, session_date, status, remarks, marked_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE status = VALUES(status), remarks = VALUES(remarks), marked_at = NOW()
            ");
            $ok = 0;
            foreach ($records as $student_id => $data) {
                $student_id = (int)$student_id;
                $status  = in_array($data['status'], ['present','absent','late','excused']) ? $data['status'] : 'absent';
                $remarks = $conn->real_escape_string($data['remarks'] ?? '');
                $ins->bind_param("iiisss", $course_id, $student_id, $lecturer_id, $session_date, $status, $remarks);
                $ins->execute();
                $ok++;
            }
            $msg = "Attendance saved for {$ok} student(s)."; $msg_type = 'success';
        }
    }
}

// ── Filters ───────────────────────────────────────────────────────
$filter_course = (int)($_GET['course_id'] ?? ($courses[0]['id'] ?? 0));
$filter_date   = $_GET['session_date'] ?? '';
$view_mode     = $_GET['view'] ?? 'mark'; // mark | history

// ── Enrolled students for selected course ─────────────────────────
$enrolled = [];
if ($filter_course) {
    $es = $conn->prepare("
        SELECT s.id, s.name, s.student_id AS sid, s.student_number
        FROM course_enrollments ce
        JOIN students s ON s.id = ce.student_id
        WHERE ce.course_id = ?
        ORDER BY s.name
    ");
    $es->bind_param("i", $filter_course);
    $es->execute();
    $enrolled = $es->get_result()->fetch_all(MYSQLI_ASSOC);
}

// ── Existing attendance for selected date (for pre-fill) ──────────
$existing = [];
if ($filter_course && $filter_date) {
    $ex = $conn->prepare("SELECT student_id, status, remarks FROM attendance WHERE course_id = ? AND session_date = ?");
    $ex->bind_param("is", $filter_course, $filter_date);
    $ex->execute();
    foreach ($ex->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $existing[$row['student_id']] = $row;
    }
}

// ── Attendance history ────────────────────────────────────────────
$history = [];
$history_dates = [];
if ($view_mode === 'history' && $filter_course) {
    $hs = $conn->prepare("
        SELECT a.session_date, a.student_id, a.status, s.name, s.student_number
        FROM attendance a
        JOIN students s ON s.id = a.student_id
        WHERE a.course_id = ? AND a.lecturer_id = ?
        ORDER BY a.session_date DESC, s.name
    ");
    $hs->bind_param("ii", $filter_course, $lecturer_id);
    $hs->execute();
    foreach ($hs->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $history[$row['session_date']][] = $row;
        $history_dates[$row['session_date']] = true;
    }
    $history_dates = array_keys($history_dates);
}

// ── Summary stats per course ──────────────────────────────────────
$summary = [];
if ($filter_course) {
    $sm = $conn->prepare("
        SELECT status, COUNT(*) AS cnt
        FROM attendance
        WHERE course_id = ? AND lecturer_id = ?
        GROUP BY status
    ");
    $sm->bind_param("ii", $filter_course, $lecturer_id);
    $sm->execute();
    foreach ($sm->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $summary[$r['status']] = (int)$r['cnt'];
    }
}
$total_records = array_sum($summary);

include "../includes/header.php";
?>

<style>
:root {
    --teal:#3d8b8d; --teal-dark:#2d6e70; --teal-light:#56a8aa;
    --teal-pale:#eaf5f5; --teal-border:#c0dfe0;
    --amber:#d29922; --green:#2e7d5e; --red:#c0392b;
    --radius:12px;
}
.att-shell { max-width:1200px; margin:0 auto; padding:1.75rem 1.25rem 4rem; }
.page-title { font-size:1.35rem; font-weight:700; color:#1a2e35; margin-bottom:1.5rem; display:flex; align-items:center; gap:.5rem; }

/* Tabs */
.att-tabs { display:flex; gap:.5rem; margin-bottom:1.5rem; flex-wrap:wrap; }
.att-tab { padding:.45rem 1.1rem; border-radius:8px; border:1px solid var(--teal-border); background:#fff; color:#495057; font-size:.85rem; font-weight:600; text-decoration:none; transition:all .18s; }
.att-tab.active, .att-tab:hover { background:var(--teal); color:#fff; border-color:var(--teal); }

/* Filter bar */
.filter-bar { background:#fff; border:1px solid var(--teal-border); border-radius:var(--radius); padding:1rem 1.25rem; margin-bottom:1.5rem; display:flex; gap:.75rem; flex-wrap:wrap; align-items:flex-end; }
.filter-bar label { font-size:.75rem; font-weight:700; color:#6b7c8d; text-transform:uppercase; letter-spacing:.06em; display:block; margin-bottom:.3rem; }
.filter-bar select, .filter-bar input[type=date] { border:1px solid var(--teal-border); border-radius:8px; padding:.45rem .75rem; font-size:.88rem; color:#1a2e35; background:#f8fafb; min-width:180px; }
.filter-bar select:focus, .filter-bar input:focus { outline:none; border-color:var(--teal); box-shadow:0 0 0 3px rgba(61,139,141,.12); }

/* ───────── ADVANCED MOBILE UX ───────── */
@media (max-width: 768px) {

    .att-shell {
        padding: 1rem .6rem 3rem;
    }

    /* Convert table → card layout */
    .att-table thead {
        display: none;
    }

    .att-table tbody tr {
        display: block;
        background: #fff;
        border-radius: 14px;
        margin-bottom: 1rem;
        padding: .8rem .75rem;
        box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        border: 1px solid var(--teal-border);
    }

    .att-table tbody td {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        padding: .4rem 0;
        border: none;
    }

    .att-table tbody td::before {
        content: attr(data-label);
        font-size: .68rem;
        font-weight: 700;
        color: #7b8f99;
        margin-bottom: .15rem;
        text-transform: uppercase;
        letter-spacing: .05em;
    }

    /* STUDENT NAME emphasis */
    td[data-label="Student"] {
        font-size: .95rem;
        font-weight: 700;
        color: #1a2e35;
    }

    /* STATUS BUTTONS → modern grid */
    .status-group {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: .45rem;
        width: 100%;
        margin-top: .3rem;
    }

    .status-radio label {
        display: block;
        width: 100%;
        text-align: center;
        padding: .55rem 0;
        font-size: .78rem;
        font-weight: 700;
        border-radius: 10px;
        transition: all .2s ease;
        box-shadow: 0 2px 5px rgba(0,0,0,0.04);
    }

    /* Active press effect */
    .status-radio label:active {
        transform: scale(0.96);
    }

    /* Selected state glow */
    .status-radio input:checked + label {
        box-shadow: 0 0 0 2px rgba(0,0,0,0.08) inset, 0 4px 10px rgba(0,0,0,0.1);
    }

    /* Remarks full width */
    .remarks-input {
        width: 100%;
        margin-top: .3rem;
        padding: .5rem;
        font-size: .85rem;
    }

    /* Bulk buttons → stacked */
    .bulk-bar {
        flex-direction: column;
        gap: .5rem;
    }

    .bulk-btn {
        width: 100%;
        padding: .5rem;
        font-size: .85rem;
        border-radius: 9px;
    }

    /* Save button → sticky bottom feel */
    .btn-save {
        width: 100%;
        padding: .7rem;
        font-size: .95rem;
        border-radius: 12px;
    }

    /* Panel spacing */
    .panel {
        border-radius: 14px;
        overflow: visible;
    }

    /* Slight animation */
    .att-table tbody tr {
        animation: fadeInUp .3s ease;
    }

    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translateY(10px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
}
/* Summary pills */
.summary-pills { display:flex; gap:.6rem; flex-wrap:wrap; margin-bottom:1.5rem; }
.pill { display:inline-flex; align-items:center; gap:.4rem; padding:.35rem .85rem; border-radius:20px; font-size:.8rem; font-weight:700; }
.pill-present { background:#e8f5e9; color:#2e7d5e; }
.pill-absent  { background:#fdecea; color:#c0392b; }
.pill-late    { background:#fff8e1; color:#d29922; }
.pill-excused { background:#e3f2fd; color:#1565c0; }
.pill-total   { background:#eaf5f5; color:#2d6e70; }

/* Mark table */
.panel { background:#fff; border:1px solid var(--teal-border); border-radius:var(--radius); overflow:hidden; margin-bottom:1.5rem; }
.panel-head { display:flex; justify-content:space-between; align-items:center; padding:.85rem 1.1rem; border-bottom:1px solid var(--teal-border); background:var(--teal-pale); }
.panel-head h3 { font-size:.92rem; font-weight:700; color:var(--teal-dark); margin:0; }

.att-table { width:100%; border-collapse:collapse; font-size:.86rem; }
.att-table thead th { background:var(--teal-dark); color:#fff; padding:.6rem .9rem; text-align:left; font-size:.72rem; text-transform:uppercase; letter-spacing:.07em; font-weight:700; white-space:nowrap; }
.att-table tbody tr { border-bottom:1px solid var(--teal-border); transition:background .15s; }
.att-table tbody tr:hover { background:var(--teal-pale); }
.att-table tbody td { padding:.65rem .9rem; vertical-align:middle; }

/* Status radios */
.status-group { display:flex; gap:.35rem; flex-wrap:wrap; }
.status-radio input { display:none; }
.status-radio label { padding:.25rem .65rem; border-radius:6px; font-size:.75rem; font-weight:700; cursor:pointer; border:1.5px solid transparent; transition:all .15s; user-select:none; }
.status-radio input:checked + label { color:#fff; }
.s-present label { border-color:#c8e6c9; color:#2e7d5e; background:#f1f8f2; }
.s-present input:checked + label { background:#2e7d5e; border-color:#2e7d5e; }
.s-absent  label { border-color:#ffcdd2; color:#c0392b; background:#fff5f5; }
.s-absent  input:checked + label { background:#c0392b; border-color:#c0392b; }
.s-late    label { border-color:#ffe082; color:#d29922; background:#fffde7; }
.s-late    input:checked + label { background:#d29922; border-color:#d29922; }
.s-excused label { border-color:#bbdefb; color:#1565c0; background:#f0f7ff; }
.s-excused input:checked + label { background:#1565c0; border-color:#1565c0; }

.remarks-input { border:1px solid var(--teal-border); border-radius:6px; padding:.3rem .6rem; font-size:.8rem; width:140px; background:#f8fafb; }
.remarks-input:focus { outline:none; border-color:var(--teal); }

/* Bulk buttons */
.bulk-bar { display:flex; gap:.5rem; padding:.75rem 1rem; background:#f8fafb; border-bottom:1px solid var(--teal-border); flex-wrap:wrap; align-items:center; }
.bulk-btn { padding:.3rem .8rem; border-radius:7px; border:1px solid; font-size:.78rem; font-weight:700; cursor:pointer; transition:all .15s; }
.bulk-present { border-color:#c8e6c9; color:#2e7d5e; background:#f1f8f2; }
.bulk-present:hover { background:#2e7d5e; color:#fff; }
.bulk-absent  { border-color:#ffcdd2; color:#c0392b; background:#fff5f5; }
.bulk-absent:hover  { background:#c0392b; color:#fff; }
.bulk-late    { border-color:#ffe082; color:#d29922; background:#fffde7; }
.bulk-late:hover    { background:#d29922; color:#fff; }

/* Save button */
.btn-save { background:var(--teal); color:#fff; border:none; border-radius:9px; padding:.6rem 1.5rem; font-size:.9rem; font-weight:700; cursor:pointer; transition:background .18s; }
.btn-save:hover { background:var(--teal-dark); }

/* History badge */
.hbadge { display:inline-block; padding:.18rem .55rem; border-radius:20px; font-size:.7rem; font-weight:700; text-transform:uppercase; }
.hb-present { background:#e8f5e9; color:#2e7d5e; }
.hb-absent  { background:#fdecea; color:#c0392b; }
.hb-late    { background:#fff8e1; color:#d29922; }
.hb-excused { background:#e3f2fd; color:#1565c0; }

/* Alert */
.att-alert { padding:.75rem 1.1rem; border-radius:9px; margin-bottom:1.25rem; font-size:.88rem; font-weight:600; }
.att-alert.success { background:#e8f5e9; color:#2e7d5e; border:1px solid #c8e6c9; }
.att-alert.danger  { background:#fdecea; color:#c0392b; border:1px solid #ffcdd2; }

/* History date section */
.hist-date-header { background:var(--teal-pale); padding:.6rem 1rem; font-size:.82rem; font-weight:700; color:var(--teal-dark); border-bottom:1px solid var(--teal-border); display:flex; justify-content:space-between; align-items:center; }

/* Empty state */
.empty-state { text-align:center; padding:3rem 1rem; color:#9aafb8; }
.empty-state i { font-size:2.5rem; display:block; margin-bottom:.75rem; }
.empty-state p { font-size:.9rem; margin:0; }
</style>

<div class="att-shell">

    <div class="page-title">
        <i class="bi bi-person-check-fill" style="color:var(--teal)"></i> Attendance Management
    </div>

    <?php if ($msg): ?>
        <div class="att-alert <?= $msg_type ?>"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <!-- Tabs -->
    <div class="att-tabs">
        <a href="?course_id=<?= $filter_course ?>&view=mark" class="att-tab <?= $view_mode==='mark' ? 'active' : '' ?>">
            <i class="bi bi-pencil-square me-1"></i> Mark Attendance
        </a>
        <a href="?course_id=<?= $filter_course ?>&view=history" class="att-tab <?= $view_mode==='history' ? 'active' : '' ?>">
            <i class="bi bi-clock-history me-1"></i> Attendance History
        </a>
    </div>

    <!-- Filter bar -->
    <form method="GET" action="" id="attendanceForm">
        <input type="hidden" name="view" value="<?= htmlspecialchars($view_mode) ?>">
        <div class="filter-bar">
            <div>
                <label>Course</label>
                <select name="course_id" onchange="this.form.submit()">
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= $filter_course == $c['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['course_code'] . ' — ' . $c['course_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($view_mode === 'mark'): ?>
            <div>
                <label>Session Date</label>
                <input type="date" name="session_date" value="<?= htmlspecialchars($filter_date ?: date('Y-m-d')) ?>" max="<?= date('Y-m-d') ?>">
            </div>
            <div style="margin-top:auto">
                <button type="submit" class="btn-save" id="saveBtn">
                        <i class="bi bi-funnel me-1"></i> Load
                </button>
            </div>
            <?php endif; ?>
        </div>
    </form>

    <!-- Summary pills -->
    <?php if ($filter_course && $total_records > 0): ?>
    <div class="summary-pills">
        <span class="pill pill-total"><i class="bi bi-grid-3x3"></i> Total: <?= $total_records ?></span>
        <?php if (!empty($summary['present'])): ?><span class="pill pill-present"><i class="bi bi-check-circle"></i> Present: <?= $summary['present'] ?></span><?php endif; ?>
        <?php if (!empty($summary['absent'])):  ?><span class="pill pill-absent"><i class="bi bi-x-circle"></i> Absent: <?= $summary['absent'] ?></span><?php endif; ?>
        <?php if (!empty($summary['late'])):    ?><span class="pill pill-late"><i class="bi bi-clock"></i> Late: <?= $summary['late'] ?></span><?php endif; ?>
        <?php if (!empty($summary['excused'])): ?><span class="pill pill-excused"><i class="bi bi-shield-check"></i> Excused: <?= $summary['excused'] ?></span><?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- ── MARK ATTENDANCE ── -->
    <?php if ($view_mode === 'mark'): ?>

        <?php if (empty($enrolled)): ?>
            <div class="panel">
                <div class="empty-state">
                    <i class="bi bi-people"></i>
                    <p>No students enrolled in this course yet.</p>
                </div>
            </div>
        <?php else: ?>

        <form method="POST" action="">
            <input type="hidden" name="action" value="mark">
            <input type="hidden" name="course_id" value="<?= $filter_course ?>">
            <input type="hidden" name="session_date" value="<?= htmlspecialchars($filter_date ?: date('Y-m-d')) ?>">

            <div class="panel">
                <div class="panel-head">
                    <h3>
                        <i class="bi bi-calendar-check" style="color:var(--teal)"></i>
                        Mark Attendance — <?= date('l, d F Y', strtotime($filter_date ?: date('Y-m-d'))) ?>
                        <span style="font-size:.8rem;font-weight:500;color:#6b7c8d;margin-left:.5rem">(<?= count($enrolled) ?> students)</span>
                    </h3>
                </div>

                <!-- Bulk select bar -->
                <div class="bulk-bar">
                    <span style="font-size:.8rem;font-weight:600;color:#6b7c8d;margin-right:.25rem">Mark all as:</span>
                    <button type="button" class="bulk-btn bulk-present" onclick="markAll('present')"><i class="bi bi-check-circle me-1"></i>Present</button>
                    <button type="button" class="bulk-btn bulk-absent"  onclick="markAll('absent')"><i class="bi bi-x-circle me-1"></i>Absent</button>
                    <button type="button" class="bulk-btn bulk-late"    onclick="markAll('late')"><i class="bi bi-clock me-1"></i>Late</button>
                </div>

                <div style="overflow-x:auto">
                    <table class="att-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Student Name</th>
                                <th>Student ID</th>
                                <th>Status</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($enrolled as $i => $st): ?>
                            <?php $prev = $existing[$st['id']] ?? null; $def = $prev['status'] ?? 'present'; ?>
                            <tr>
                                <td style="color:#9aafb8;font-size:.8rem"><?= $i+1 ?></td>
                                <td data-label="Student"><?= htmlspecialchars($st['name']) ?></td>                                <td style="color:#6b7c8d;font-family:monospace;font-size:.82rem"><?= htmlspecialchars($st['student_number'] ?: $st['sid']) ?></td>
                                <td>
                                    <div class="status-group">
                                        <?php foreach (['present','absent','late','excused'] as $s): ?>
                                        <div class="status-radio s-<?= $s ?>">
                                            <input type="radio" name="records[<?= $st['id'] ?>][status]"
                                                   id="s_<?= $st['id'] ?>_<?= $s ?>" value="<?= $s ?>"
                                                   <?= $def===$s ? 'checked' : '' ?>>
                                            <label for="s_<?= $st['id'] ?>_<?= $s ?>"><?= ucfirst($s) ?></label>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                                <td>
                                    <input type="text" class="remarks-input"
                                           name="records[<?= $st['id'] ?>][remarks]"
                                           value="<?= htmlspecialchars($prev['remarks'] ?? '') ?>"
                                           placeholder="Optional remark">
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div style="padding:1rem 1.1rem;border-top:1px solid var(--teal-border);display:flex;justify-content:flex-end">
                    <button type="submit" class="btn-save">
                        <i class="bi bi-check2-all me-1"></i> Save Attendance
                    </button>
                </div>
            </div>
        </form>

        <?php endif; ?>

    <!-- ── HISTORY ── -->
    <?php else: ?>

        <?php if (empty($history)): ?>
            <div class="panel">
                <div class="empty-state">
                    <i class="bi bi-calendar-x"></i>
                    <p>No attendance records found for this course.</p>
                </div>
            </div>
        <?php else: ?>

        <div class="panel">
            <div class="panel-head">
                <h3><i class="bi bi-clock-history" style="color:var(--teal)"></i> Attendance History</h3>
                <span style="font-size:.8rem;color:#6b7c8d"><?= count($history_dates) ?> session(s) recorded</span>
            </div>

            <?php foreach ($history as $date => $records): ?>
            <?php
                $present = count(array_filter($records, fn($r) => $r['status']==='present'));
                $absent  = count(array_filter($records, fn($r) => $r['status']==='absent'));
                $late    = count(array_filter($records, fn($r) => $r['status']==='late'));
            ?>
            <div class="hist-date-header">
                <span><i class="bi bi-calendar3 me-1"></i><?= date('l, d F Y', strtotime($date)) ?></span>
                <span style="display:flex;gap:.5rem">
                    <span class="hbadge hb-present">✓ <?= $present ?></span>
                    <span class="hbadge hb-absent">✗ <?= $absent ?></span>
                    <?php if ($late): ?><span class="hbadge hb-late">⏱ <?= $late ?></span><?php endif; ?>
                    <a href="?course_id=<?= $filter_course ?>&view=mark&session_date=<?= $date ?>"
                       style="font-size:.72rem;color:var(--teal);font-weight:700;text-decoration:none">Edit</a>
                </span>
            </div>
            <div style="overflow-x:auto">
                <table class="att-table">
                    <thead>
                        <tr><th>Student</th><th>Student ID</th><th>Status</th><th>Remarks</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($records as $r): ?>
                        <tr>
                            <td style="font-weight:600"><?= htmlspecialchars($r['name']) ?></td>
                            <td style="color:#6b7c8d;font-family:monospace;font-size:.82rem"><?= htmlspecialchars($r['student_number']) ?></td>
                            <td><span class="hbadge hb-<?= $r['status'] ?>"><?= ucfirst($r['status']) ?></span></td>
                            <td style="color:#6b7c8d;font-size:.82rem"><?= htmlspecialchars($r['remarks'] ?? '—') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endforeach; ?>
        </div>

        <?php endif; ?>
    <?php endif; ?>

</div>

<script>
function markAll(status) {
    document.querySelectorAll(`input[type=radio][value="${status}"]`).forEach(r => r.checked = true);
}

// ✅ AJAX submit (keeps your PHP intact)
document.getElementById('attendanceForm')?.addEventListener('submit', function(e) {
    e.preventDefault(); // stop page reload

    const form = this;
    const formData = new FormData(form);

    fetch('', {
        method: 'POST',
        body: formData
    })
    .then(res => res.text()) // your PHP returns full HTML
    .then(html => {
        // Extract only the success message
        const parser = new DOMParser();
        const doc = parser.parseFromString(html, 'text/html');

        const newMsg = doc.querySelector('.att-alert');

        if (newMsg) {
            const oldMsg = document.querySelector('.att-alert');
            if (oldMsg) oldMsg.remove();

            document.querySelector('.att-shell').insertBefore(newMsg, document.querySelector('.att-shell').firstChild);
        }

        // Optional: show quick feedback
        alert("✅ Attendance saved successfully");
    })
    .catch(err => {
        console.error(err);
        alert("❌ Error saving attendance");
    });
});
</script>

<?php include "../includes/footer.php"; ?>