<?php
session_start();
require_once "../config/db.php";

// ── Auth guard ────────────────────────────────────────────────────
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

$admin_id = (int)($_SESSION['user_id'] ?? 0);
// Fixed: column is 'name' not 'username'
$username = $_SESSION['name'] ?? $_SESSION['username'] ?? 'Administrator';

// ── System stats ──────────────────────────────────────────────────
// Fixed: all counts from 'users' table with role filter (no separate students/lecturers tables)
function getCount($conn, string $sql, string $types = '', array $params = []): int {
    $stmt = $conn->prepare($sql);
    if ($types && $params) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
}

$student_count    = getCount($conn, "SELECT COUNT(*) AS total FROM users WHERE role='student'");
$lecturer_count   = getCount($conn, "SELECT COUNT(*) AS total FROM users WHERE role='lecturer'");
$course_count     = getCount($conn, "SELECT COUNT(*) AS total FROM courses");
$exam_count       = getCount($conn, "SELECT COUNT(*) AS total FROM exams");
$enrollment_count = getCount($conn, "SELECT COUNT(*) AS total FROM course_enrollments");
$published_count  = getCount($conn, "SELECT COUNT(*) AS total FROM exams WHERE status='published'");
$attempt_count    = getCount($conn, "SELECT COUNT(*) AS total FROM exam_attempts WHERE status='completed'");

// ── Site name from settings (graceful fallback) ───────────────────
$site_name = 'Online Examination System';
$res = $conn->query("SELECT site_name FROM system_settings LIMIT 1");
if ($res && $row = $res->fetch_assoc()) {
    $site_name = $row['site_name'] ?? $site_name;
}

// ── Recent registrations ──────────────────────────────────────────
// Fixed: reads from users table
$stmt = $conn->prepare("
    SELECT id, name, email, role, created_at
    FROM users
    WHERE role IN ('student','lecturer')
    ORDER BY created_at DESC
    LIMIT 8
");
$stmt->execute();
$recent_users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ── Recent exams ──────────────────────────────────────────────────
$stmt = $conn->prepare("
    SELECT e.id, e.title, e.exam_date, e.status, c.course_name,
           u.name AS lecturer_name
    FROM exams e
    JOIN courses c ON c.id = e.course_id
    JOIN users u   ON u.id = e.lecturer_id
    ORDER BY e.created_at DESC
    LIMIT 6
");
$stmt->execute();
$recent_exams = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ── Chart: student + lecturer growth (last 30 days) ───────────────
$growth = ['labels' => [], 'students' => [], 'lecturers' => []];
$res = $conn->query("
    SELECT DATE(created_at) AS day,
           SUM(role='student')  AS students,
           SUM(role='lecturer') AS lecturers
    FROM users
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY DATE(created_at)
    ORDER BY day ASC
");
while ($row = $res->fetch_assoc()) {
    $growth['labels'][]    = date('d M', strtotime($row['day']));
    $growth['students'][]  = (int)$row['students'];
    $growth['lecturers'][] = (int)$row['lecturers'];
}

// ── Chart: enrollments per course (top 8) ────────────────────────
// Fixed: uses course_enrollments not enrollments
$dist = ['labels' => [], 'data' => []];
$res = $conn->query("
    SELECT c.course_name, COUNT(ce.student_id) AS enrolled
    FROM courses c
    LEFT JOIN course_enrollments ce ON ce.course_id = c.id
    GROUP BY c.id, c.course_name
    ORDER BY enrolled DESC
    LIMIT 8
");
while ($row = $res->fetch_assoc()) {
    $dist['labels'][] = $row['course_name'];
    $dist['data'][]   = (int)$row['enrolled'];
}

// ── Chart: exam status breakdown ─────────────────────────────────
$exam_status = ['labels' => ['Draft', 'Published'], 'data' => [
    getCount($conn, "SELECT COUNT(*) AS total FROM exams WHERE status='draft'"),
    $published_count,
]];

$current_page = basename($_SERVER['PHP_SELF']);
include "../includes/header.php";
?>

<style>
/* ── Stat grid ── */
.stat-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: .85rem;
    margin-bottom: 2rem;
}
.stat-card {
    background: #161b22;
    border: 1px solid #30363d;
    border-radius: 12px;
    padding: 1.1rem 1.15rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    text-decoration: none;
    color: inherit;
    transition: transform .25s, box-shadow .25s, border-color .25s;
    animation: fadeUp .4s ease both;
}
.stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 24px rgba(0,0,0,.4);
    border-color: var(--c, #30363d);
    color: inherit;
}
@keyframes fadeUp {
    from { opacity:0; transform:translateY(12px); }
    to   { opacity:1; transform:translateY(0); }
}
.stat-card:nth-child(1){animation-delay:.04s}
.stat-card:nth-child(2){animation-delay:.08s}
.stat-card:nth-child(3){animation-delay:.12s}
.stat-card:nth-child(4){animation-delay:.16s}
.stat-card:nth-child(5){animation-delay:.20s}
.stat-card:nth-child(6){animation-delay:.24s}
.stat-card:nth-child(7){animation-delay:.28s}

.stat-left .s-label {
    font-size: .7rem; font-weight: 700;
    text-transform: uppercase; letter-spacing: .08em;
    color: #8b949e; margin-bottom: .25rem;
}
.stat-left .s-val {
    font-family: 'DM Mono', monospace;
    font-size: 1.6rem; font-weight: 700;
}
.stat-icon { font-size: 1.7rem; opacity: .25; }

/* ── Two-col layout ── */
.dash-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1.25rem;
    margin-bottom: 1.5rem;
}
@media (max-width: 860px) { .dash-grid { grid-template-columns: 1fr; } }

/* ── Panels ── */
.dash-panel {
    background: #161b22;
    border: 1px solid #30363d;
    border-radius: 12px;
    overflow: hidden;
    margin-bottom: 1.5rem;
}
.panel-head {
    display: flex; align-items: center; justify-content: space-between;
    padding: .8rem 1.1rem;
    border-bottom: 1px solid #30363d;
    background: #1c2330;
}
.panel-head h3 {
    font-size: .92rem; font-weight: 700;
    color: #e6edf3; margin: 0;
    display: flex; align-items: center; gap: .4rem;
}
.btn-view-all {
    font-size: .77rem; font-weight: 600;
    color: #58a6ff; text-decoration: none;
    padding: .25rem .65rem;
    border-radius: 6px; border: 1px solid #30363d;
    transition: all .18s;
}
.btn-view-all:hover { background: #58a6ff; color: #0d1117; border-color: #58a6ff; }

/* ── Tables ── */
.dash-table { width: 100%; border-collapse: collapse; font-size: .85rem; }
.dash-table thead th {
    background: #1c2330; padding: .6rem 1rem;
    text-align: left; font-size: .69rem;
    text-transform: uppercase; letter-spacing: .07em;
    font-weight: 700; color: #8b949e;
    border-bottom: 1px solid #30363d; white-space: nowrap;
}
.dash-table tbody tr { border-bottom: 1px solid #30363d; transition: background .15s; }
.dash-table tbody tr:last-child { border-bottom: none; }
.dash-table tbody tr:hover { background: #1c2330; }
.dash-table tbody td { padding: .65rem 1rem; color: #e6edf3; vertical-align: middle; }

.role-pill {
    display: inline-block; padding: .18rem .55rem;
    border-radius: 20px; font-size: .7rem; font-weight: 700;
    text-transform: uppercase;
}
.rp-student  { background: #131c2b; color: #58a6ff; border: 1px solid #1d3050; }
.rp-lecturer { background: #261a40; color: #bc8cff; border: 1px solid #3d1f6e; }

.status-pill {
    display: inline-block; padding: .18rem .55rem;
    border-radius: 20px; font-size: .7rem; font-weight: 700;
    text-transform: uppercase;
}
.sp-published { background: #0d2818; color: #3fb950; border: 1px solid #238636; }
.sp-draft     { background: #1c2330; color: #8b949e; border: 1px solid #30363d; }

.td-date { font-family: 'DM Mono',monospace; font-size: .76rem; color: #8b949e; }

.empty-row td {
    padding: 2.5rem; text-align: center;
    color: #8b949e; font-size: .87rem;
}
.empty-row i { display:block; font-size:1.8rem; margin-bottom:.4rem; color:#30363d; }

/* ── Chart cards ── */
.chart-card {
    background: #161b22;
    border: 1px solid #30363d;
    border-radius: 12px;
    overflow: hidden;
}
.chart-head {
    padding: .8rem 1.1rem;
    border-bottom: 1px solid #30363d;
    background: #1c2330;
    font-size: .9rem; font-weight: 700; color: #e6edf3;
    display: flex; align-items: center; gap: .4rem;
}
.chart-head i { color: #58a6ff; }
.chart-body { padding: 1.1rem; }

/* Quick links */
.quick-links {
    display: flex; flex-wrap: wrap; gap: .65rem;
    padding: 1rem 1.1rem;
}
.ql-btn {
    display: inline-flex; align-items: center; gap: .4rem;
    padding: .48rem 1rem;
    border-radius: 8px; border: 1px solid #30363d;
    background: transparent; color: #8b949e;
    font-size: .83rem; font-weight: 600;
    text-decoration: none; transition: all .18s; cursor: pointer;
}
.ql-btn:hover { background: #1c2330; color: #e6edf3; border-color: #58a6ff; }

@media (max-width: 600px) {
    .stat-grid { grid-template-columns: 1fr 1fr; }
}
</style>

<!-- ── Stat cards ── -->
<div class="stat-grid">

    <a href="manage_students.php" class="stat-card" style="--c:#58a6ff">
        <div class="stat-left">
            <div class="s-label">Students</div>
            <div class="s-val" style="color:#58a6ff"><?= $student_count ?></div>
        </div>
        <i class="bi bi-people stat-icon" style="color:#58a6ff"></i>
    </a>

    <a href="manage_lecturers.php" class="stat-card" style="--c:#bc8cff">
        <div class="stat-left">
            <div class="s-label">Lecturers</div>
            <div class="s-val" style="color:#bc8cff"><?= $lecturer_count ?></div>
        </div>
        <i class="bi bi-person-badge stat-icon" style="color:#bc8cff"></i>
    </a>

    <a href="manage_courses.php" class="stat-card" style="--c:#d29922">
        <div class="stat-left">
            <div class="s-label">Courses</div>
            <div class="s-val" style="color:#d29922"><?= $course_count ?></div>
        </div>
        <i class="bi bi-journal-bookmark stat-icon" style="color:#d29922"></i>
    </a>

    <a href="manage_exams.php" class="stat-card" style="--c:#f85149">
        <div class="stat-left">
            <div class="s-label">Total Exams</div>
            <div class="s-val" style="color:#f85149"><?= $exam_count ?></div>
        </div>
        <i class="bi bi-pencil-square stat-icon" style="color:#f85149"></i>
    </a>

    <div class="stat-card" style="--c:#3fb950">
        <div class="stat-left">
            <div class="s-label">Enrollments</div>
            <div class="s-val" style="color:#3fb950"><?= $enrollment_count ?></div>
        </div>
        <i class="bi bi-journal-check stat-icon" style="color:#3fb950"></i>
    </div>

    <div class="stat-card" style="--c:#f0883e">
        <div class="stat-left">
            <div class="s-label">Published</div>
            <div class="s-val" style="color:#f0883e"><?= $published_count ?></div>
        </div>
        <i class="bi bi-broadcast stat-icon" style="color:#f0883e"></i>
    </div>

    <div class="stat-card" style="--c:#39d353">
        <div class="stat-left">
            <div class="s-label">Attempts</div>
            <div class="s-val" style="color:#39d353"><?= $attempt_count ?></div>
        </div>
        <i class="bi bi-check-circle stat-icon" style="color:#39d353"></i>
    </div>

</div>

<!-- ── Quick actions ── -->
<div class="dash-panel" style="margin-bottom:1.5rem">
    <div class="panel-head">
        <h3><i class="bi bi-lightning-charge-fill" style="color:#d29922"></i> Quick Actions</h3>
    </div>
    <div class="quick-links">
        <a href="manage_students.php"  class="ql-btn"><i class="bi bi-people"></i> Students</a>
        <a href="manage_lecturers.php" class="ql-btn"><i class="bi bi-person-badge"></i> Lecturers</a>
        <a href="manage_courses.php"   class="ql-btn"><i class="bi bi-journal-bookmark"></i> Courses</a>
        <a href="manage_exams.php"     class="ql-btn"><i class="bi bi-pencil-square"></i> Exams</a>
        <a href="manage_results.php"   class="ql-btn"><i class="bi bi-bar-chart"></i> Results</a>
        <a href="analytics.php"        class="ql-btn"><i class="bi bi-graph-up"></i> Analytics</a>
        <a href="settings.php"         class="ql-btn"><i class="bi bi-gear"></i> Settings</a>
    </div>
</div>

<!-- ── Charts row ── -->
<div class="dash-grid" style="margin-bottom:1.5rem">
    <div class="chart-card">
        <div class="chart-head"><i class="bi bi-graph-up"></i> User Growth (Last 30 Days)</div>
        <div class="chart-body"><canvas id="growthChart" height="180"></canvas></div>
    </div>
    <div class="chart-card">
        <div class="chart-head"><i class="bi bi-bar-chart-line"></i> Enrollments per Course</div>
        <div class="chart-body"><canvas id="courseChart" height="180"></canvas></div>
    </div>
</div>

<div class="dash-grid" style="margin-bottom:1.5rem">
    <!-- Recent users -->
    <div class="dash-panel" style="margin-bottom:0">
        <div class="panel-head">
            <h3><i class="bi bi-person-plus" style="color:#58a6ff"></i> Recent Registrations</h3>
            <a href="manage_students.php" class="btn-view-all">View All</a>
        </div>
        <div style="overflow-x:auto">
            <table class="dash-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Joined</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($recent_users)): $i = 1;
                    foreach ($recent_users as $u): ?>
                    <tr>
                        <td class="td-date"><?= $i++ ?></td>
                        <td><?= htmlspecialchars($u['name']) ?></td>
                        <td style="font-size:.78rem;color:#8b949e"><?= htmlspecialchars($u['email']) ?></td>
                        <td>
                            <span class="role-pill rp-<?= $u['role'] ?>">
                                <?= ucfirst($u['role']) ?>
                            </span>
                        </td>
                        <td class="td-date"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
                    </tr>
                    <?php endforeach; else: ?>
                    <tr class="empty-row"><td colspan="5">
                        <i class="bi bi-inbox"></i> No users yet
                    </td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Recent exams -->
    <div class="dash-panel" style="margin-bottom:0">
        <div class="panel-head">
            <h3><i class="bi bi-clock-history" style="color:#bc8cff"></i> Recent Exams</h3>
            <a href="manage_exams.php" class="btn-view-all">View All</a>
        </div>
        <div style="overflow-x:auto">
            <table class="dash-table">
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Course</th>
                        <th>Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($recent_exams)):
                    foreach ($recent_exams as $ex): ?>
                    <tr>
                        <td><?= htmlspecialchars($ex['title']) ?></td>
                        <td style="font-size:.78rem;color:#8b949e"><?= htmlspecialchars($ex['course_name']) ?></td>
                        <td class="td-date"><?= date('d M Y', strtotime($ex['exam_date'])) ?></td>
                        <td>
                            <span class="status-pill sp-<?= $ex['status'] ?>">
                                <?= ucfirst($ex['status']) ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; else: ?>
                    <tr class="empty-row"><td colspan="4">
                        <i class="bi bi-inbox"></i> No exams yet
                    </td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const growthData = <?= json_encode($growth) ?>;
const courseData = <?= json_encode($dist) ?>;

// ── Growth line chart ─────────────────────────────────────────────
new Chart(document.getElementById('growthChart'), {
    type: 'line',
    data: {
        labels: growthData.labels,
        datasets: [
            {
                label: 'Students',
                data: growthData.students,
                borderColor: '#58a6ff',
                backgroundColor: 'rgba(88,166,255,.12)',
                fill: true, tension: .4, pointRadius: 3,
            },
            {
                label: 'Lecturers',
                data: growthData.lecturers,
                borderColor: '#bc8cff',
                backgroundColor: 'rgba(188,140,255,.1)',
                fill: true, tension: .4, pointRadius: 3,
            }
        ]
    },
    options: {
        responsive: true,
        plugins: { legend: { labels: { color: '#8b949e', font: { size: 11 } } } },
        scales: {
            x: { ticks: { color: '#8b949e', font: { size: 10 } }, grid: { color: '#21262d' } },
            y: { ticks: { color: '#8b949e', font: { size: 10 } }, grid: { color: '#21262d' }, beginAtZero: true }
        }
    }
});

// ── Enrollments bar chart ─────────────────────────────────────────
new Chart(document.getElementById('courseChart'), {
    type: 'bar',
    data: {
        labels: courseData.labels,
        datasets: [{
            label: 'Enrollments',
            data: courseData.data,
            backgroundColor: 'rgba(63,185,80,.7)',
            borderColor: '#3fb950',
            borderWidth: 1,
            borderRadius: 5,
        }]
    },
    options: {
        responsive: true,
        plugins: { legend: { labels: { color: '#8b949e', font: { size: 11 } } } },
        scales: {
            x: { ticks: { color: '#8b949e', font: { size: 10 } }, grid: { color: '#21262d' } },
            y: { ticks: { color: '#8b949e', font: { size: 10 } }, grid: { color: '#21262d' }, beginAtZero: true }
        }
    }
});
</script>

<?php include "../includes/footer.php"; ?>