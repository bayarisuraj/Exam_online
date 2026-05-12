<?php
session_start();

// ── Auth guard ────────────────────────────────────────────────────
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit();
}

$student_id = (int)($_SESSION['user_id'] ?? 0);
$username   = htmlspecialchars($_SESSION['username'] ?? 'Student');

if (!$student_id) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit();
}

require_once "../config/db.php";

// ── Flash messages ────────────────────────────────────────────────
$success = $_SESSION['success'] ?? '';
$error   = $_SESSION['error']   ?? '';
unset($_SESSION['success'], $_SESSION['error']);

if (isset($_GET['enroll_success'])) $success = "Successfully enrolled in the course!";
if (isset($_GET['enroll_error']))   $error   = htmlspecialchars($_GET['enroll_error']);

// ── Enrolled courses count ────────────────────────────────────────
$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM course_enrollments
    WHERE student_id = ?
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$course_count = (int)$stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

// ── Available exams count ─────────────────────────────────────────
$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM exams e
    JOIN course_enrollments ce ON ce.course_id = e.course_id
    WHERE ce.student_id = ?
      AND e.status = 'published'
      AND e.id NOT IN (
          SELECT exam_id FROM exam_attempts
          WHERE student_id = ?
      )
");
$stmt->bind_param("ii", $student_id, $student_id);
$stmt->execute();
$exam_count = (int)$stmt->get_result()->fetch_assoc()['total'];
$stmt->close();
// ── Completed exams count ─────────────────────────────────────────
$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM exam_attempts
    WHERE student_id = ? AND status = 'completed'
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result_count = (int)$stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

// ── Average score ─────────────────────────────────────────────────
$stmt = $conn->prepare("
    SELECT ROUND(AVG(score), 1) AS avg_score
    FROM exam_attempts
    WHERE student_id = ? AND status = 'completed'
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$avg_score = $stmt->get_result()->fetch_assoc()['avg_score'] ?? 0;
$stmt->close();

// ── Upcoming & active exams ───────────────────────────────────────
// ── Fetch upcoming exams for dashboard table ───────────────────────
$stmt = $conn->prepare("
    SELECT e.id, e.title, e.exam_date, e.duration, c.course_name
    FROM exams e
    JOIN courses c ON e.course_id = c.id
    JOIN course_enrollments ce ON ce.course_id = c.id
    WHERE ce.student_id = ?
      AND e.status = 'published'
      AND e.id NOT IN (
          SELECT exam_id FROM exam_attempts
          WHERE student_id = ?
      )
    ORDER BY e.exam_date ASC
    LIMIT 10
");
$stmt->bind_param("ii", $student_id, $student_id);
$stmt->execute();
$exams = $stmt->get_result();
$stmt->close();

// ── Recent results — FIX: use end_time column ─────────────────────
$stmt = $conn->prepare("
    SELECT
        a.score,
        a.total_questions,
        a.correct_answers,
        a.end_time,
        e.title  AS exam_title,
        c.course_name
    FROM exam_attempts a
    JOIN exams e   ON e.id = a.exam_id
    JOIN courses c ON c.id = e.course_id
    WHERE a.student_id = ? AND a.status = 'completed'
    ORDER BY a.end_time DESC
    LIMIT 5
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$recent_results = $stmt->get_result();
$stmt->close();

include "../includes/header.php";
?>

<style>
:root {
    --teal:        #3d8b8d;
    --teal-dark:   #2d6e70;
    --teal-light:  #56a8aa;
    --teal-pale:   #eaf5f5;
    --teal-border: #c0dfe0;
    --teal-glow:   rgba(61,139,141,.12);
    --amber:       #d29922;
    --green:       #2e7d5e;
    --green-light: #3fb950;
    --red:         #c0392b;
    --surface:     #ffffff;
    --surface2:    #f8fafb;
    --border:      #e0e7ea;
    --text:        #1a2e35;
    --muted:       #6b7c8d;
    --radius:      12px;
}

*, *::before, *::after { box-sizing: border-box; }

.dash-shell {
    max-width: 1200px;
    margin: 0 auto;
    padding: 1.75rem 1.25rem 4rem;
}

/* ── Welcome bar ── */
.welcome-bar {
    display: flex; align-items: center;
    justify-content: space-between;
    flex-wrap: wrap; gap: .75rem;
    margin-bottom: 1.75rem;
}
.welcome-bar h1 { font-size: 1.45rem; font-weight: 700; color: var(--text); margin: 0 0 .2rem; }
.welcome-bar .date-line { font-size: .82rem; color: var(--muted); }

.enroll-form { display: flex; gap: .5rem; flex-wrap: wrap; }
.enroll-input {
    background: var(--surface); border: 1.5px solid var(--teal-border);
    border-radius: 8px; padding: .48rem .9rem;
    color: var(--text); font-size: .85rem; outline: none;
    width: 220px; transition: border-color .2s, box-shadow .2s;
}
.enroll-input::placeholder { color: var(--muted); }
.enroll-input:focus { border-color: var(--teal); box-shadow: 0 0 0 3px var(--teal-glow); }
.btn-enroll {
    display: inline-flex; align-items: center; gap: .4rem;
    padding: .48rem 1rem; border-radius: 8px; border: none;
    background: var(--teal); color: #fff;
    font-size: .85rem; font-weight: 700;
    cursor: pointer; transition: background .18s;
}
.btn-enroll:hover { background: var(--teal-dark); }

/* ── Flash alerts ── */
.flash {
    display: flex; align-items: center; gap: .6rem;
    padding: .75rem 1rem; border-radius: 9px;
    font-size: .85rem; font-weight: 500;
    margin-bottom: 1.25rem; border: 1px solid transparent;
    border-left-width: 4px;
}
.flash-success { background: #f0fdf4; border-color: #86efac; border-left-color: #166534; color: #166534; }
.flash-error   { background: #fef2f2; border-color: #fca5a5; border-left-color: #b91c1c; color: #b91c1c; }

/* ── Stat grid ── */
.stat-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: .85rem; margin-bottom: 2rem;
}
.stat-card {
    background: var(--surface); border: 1px solid var(--teal-border);
    border-radius: var(--radius); overflow: hidden;
    transition: transform .25s, box-shadow .25s;
    animation: fadeUp .4s ease both;
}
.stat-card:hover { transform: translateY(-3px); box-shadow: 0 8px 24px rgba(61,139,141,.15); }
@keyframes fadeUp { from{opacity:0;transform:translateY(14px)} to{opacity:1;transform:translateY(0)} }
.stat-card:nth-child(1){animation-delay:.05s}
.stat-card:nth-child(2){animation-delay:.10s}
.stat-card:nth-child(3){animation-delay:.15s}
.stat-card:nth-child(4){animation-delay:.20s}

.stat-accent { height: 3px; }
.stat-body { display: flex; align-items: center; justify-content: space-between; padding: 1.1rem 1.1rem .5rem; }
.stat-left .s-label { font-size: .7rem; text-transform: uppercase; letter-spacing: .08em; font-weight: 700; color: var(--muted); margin-bottom: .25rem; }
.stat-left .s-val   { font-size: 1.65rem; font-weight: 700; font-family: monospace; }
.stat-icon  { font-size: 1.6rem; opacity: .25; }
.stat-footer {
    display: block; padding: .45rem 1.1rem .65rem;
    font-size: .78rem; font-weight: 600; text-decoration: none;
    border-top: 1px solid var(--teal-border); color: var(--muted);
    transition: color .18s;
}
.stat-footer:hover { color: var(--teal); }

/* ── Main grid ── */
.main-grid { display: grid; grid-template-columns: 1fr 340px; gap: 1.25rem; align-items: start; }
@media (max-width: 900px) { .main-grid { grid-template-columns: 1fr; } }

/* ── Panel ── */
.panel { background: var(--surface); border: 1px solid var(--teal-border); border-radius: var(--radius); overflow: hidden; margin-bottom: 1.25rem; }
.panel-head { display: flex; align-items: center; justify-content: space-between; padding: .85rem 1.1rem; border-bottom: 1px solid var(--teal-border); background: var(--teal-pale); }
.panel-head h3 { font-size: .92rem; font-weight: 700; color: var(--teal-dark); margin: 0; display: flex; align-items: center; gap: .4rem; }
.btn-view-all { font-size: .78rem; font-weight: 600; color: var(--teal); text-decoration: none; padding: .25rem .65rem; border-radius: 6px; border: 1px solid var(--teal-border); transition: all .18s; }
.btn-view-all:hover { background: var(--teal); color: #fff; border-color: var(--teal); }

.panel-search { padding: .75rem 1rem; border-bottom: 1px solid var(--teal-border); background: var(--surface2); }
.panel-search input { width: 100%; background: var(--surface); border: 1.5px solid var(--teal-border); border-radius: 7px; padding: .45rem .8rem; color: var(--text); font-size: .83rem; outline: none; transition: border-color .18s, box-shadow .18s; }
.panel-search input::placeholder { color: var(--muted); }
.panel-search input:focus { border-color: var(--teal); box-shadow: 0 0 0 3px var(--teal-glow); }

/* ── Exam table ── */
.exam-table { width: 100%; border-collapse: collapse; font-size: .85rem; }
.exam-table thead th { background: var(--teal-dark); color: #fff; padding: .6rem .9rem; text-align: left; font-size: .7rem; text-transform: uppercase; letter-spacing: .07em; font-weight: 700; white-space: nowrap; }
.exam-table tbody tr { border-bottom: 1px solid var(--border); transition: background .15s; }
.exam-table tbody tr:last-child { border-bottom: none; }
.exam-table tbody tr:hover { background: var(--teal-pale); }
.exam-table tbody td { padding: .7rem .9rem; vertical-align: middle; color: var(--text); }

.status-badge { display: inline-block; padding: .2rem .6rem; border-radius: 20px; font-size: .7rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; }
.badge-active   { background: #f0fdf4; color: #166534; border: 1px solid #86efac; }
.badge-upcoming { background: var(--teal-pale); color: var(--teal-dark); border: 1px solid var(--teal-border); }
.badge-expired  { background: #fef2f2; color: #b91c1c; border: 1px solid #fca5a5; }

.btn-take { display: inline-flex; align-items: center; gap: .3rem; padding: .3rem .75rem; border-radius: 7px; border: none; background: var(--teal); color: #fff; font-size: .78rem; font-weight: 700; text-decoration: none; transition: background .18s; white-space: nowrap; }
.btn-take:hover { background: var(--teal-dark); color: #fff; }
.btn-disabled { display: inline-block; padding: .3rem .75rem; border-radius: 7px; border: 1px solid var(--teal-border); background: transparent; color: var(--muted); font-size: .78rem; font-weight: 600; cursor: not-allowed; white-space: nowrap; }

.empty-row td { padding: 2.5rem 1rem; text-align: center; color: var(--muted); font-size: .88rem; }
.empty-row i   { display: block; font-size: 2rem; margin-bottom: .5rem; color: var(--teal-border); }

/* ── Recent results ── */
.result-item { display: flex; align-items: center; justify-content: space-between; padding: .75rem 1rem; border-bottom: 1px solid var(--border); gap: .75rem; transition: background .15s; }
.result-item:last-child { border-bottom: none; }
.result-item:hover { background: var(--teal-pale); }
.result-left strong { display: block; font-size: .87rem; color: var(--text); }
.result-left span   { font-size: .75rem; color: var(--muted); }

.score-pill { font-size: .8rem; font-weight: 700; padding: .22rem .65rem; border-radius: 20px; white-space: nowrap; flex-shrink: 0; }
.pill-pass { background: #f0fdf4; color: #166534; border: 1px solid #86efac; }
.pill-avg  { background: #fffbeb; color: #92400e; border: 1px solid #fcd34d; }
.pill-fail { background: #fef2f2; color: #b91c1c; border: 1px solid #fca5a5; }

/* ── Quick links ── */
.quick-link { display: flex; align-items: center; gap: .75rem; padding: .75rem 1rem; border-bottom: 1px solid var(--border); color: var(--muted); text-decoration: none; font-size: .88rem; font-weight: 500; transition: background .15s, color .15s; }
.quick-link:last-child { border-bottom: none; }
.quick-link:hover { background: var(--teal-pale); color: var(--teal-dark); }
.quick-link i { font-size: 1rem; width: 20px; text-align: center; }

@media (max-width: 600px) {
    .dash-shell { padding: 1.25rem .75rem 4rem; }
    .stat-grid  { grid-template-columns: 1fr 1fr; }
    .welcome-bar h1 { font-size: 1.25rem; }
}
</style>

<div class="dash-shell">

    <!-- Welcome bar -->
    <div class="welcome-bar">
        <div>
            <h1>Welcome back, <?= $username ?></h1>
            <div class="date-line"><?= date('l, d F Y') ?> &mdash; Student Dashboard</div>
        </div>
        <form method="POST" action="enroll_course.php" class="enroll-form">
            <input type="text" name="course_code" class="enroll-input"
                   placeholder="Course code e.g. CS101" required>
            <button type="submit" class="btn-enroll">
                <i class="bi bi-plus-circle-fill"></i> Enroll
            </button>
        </form>
    </div>

    <!-- Flash messages -->
    <?php if ($success): ?>
    <div class="flash flash-success"><i class="bi bi-check-circle-fill"></i> <?= $success ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="flash flash-error"><i class="bi bi-exclamation-triangle-fill"></i> <?= $error ?></div>
    <?php endif; ?>

    <!-- Stat cards -->
    <div class="stat-grid">

        <div class="stat-card">
            <div class="stat-accent" style="background:var(--teal)"></div>
            <div class="stat-body">
                <div class="stat-left">
                    <div class="s-label">My Courses</div>
                    <div class="s-val" style="color:var(--teal)"><?= $course_count ?></div>
                </div>
                <i class="bi bi-journal-bookmark stat-icon" style="color:var(--teal)"></i>
            </div>
            <a href="my_courses.php" class="stat-footer">View Courses <i class="bi bi-arrow-right"></i></a>
        </div>

        <div class="stat-card">
            <div class="stat-accent" style="background:var(--teal-dark)"></div>
            <div class="stat-body">
                <div class="stat-left">
                    <div class="s-label">Available Exams</div>
                    <div class="s-val" style="color:var(--teal-dark)"><?= $exam_count ?></div>
                </div>
                <i class="bi bi-pencil-square stat-icon" style="color:var(--teal-dark)"></i>
            </div>
            <a href="available_exams.php" class="stat-footer">Take Exams <i class="bi bi-arrow-right"></i></a>
        </div>

        <div class="stat-card">
            <div class="stat-accent" style="background:var(--teal-light)"></div>
            <div class="stat-body">
                <div class="stat-left">
                    <div class="s-label">Completed</div>
                    <!-- FIX: was my_results.php → my_results.php -->
                    <div class="s-val" style="color:var(--teal-light)"><?= $result_count ?></div>
                </div>
                <i class="bi bi-check-circle stat-icon" style="color:var(--teal-light)"></i>
            </div>
            <a href="my_results.php" class="stat-footer">View Results <i class="bi bi-arrow-right"></i></a>
        </div>

        <div class="stat-card">
            <div class="stat-accent" style="background:var(--amber)"></div>
            <div class="stat-body">
                <div class="stat-left">
                    <div class="s-label">Avg Score</div>
                    <div class="s-val" style="color:var(--amber)"><?= $avg_score ? $avg_score . '%' : '—' ?></div>
                </div>
                <i class="bi bi-bar-chart stat-icon" style="color:var(--amber)"></i>
            </div>
            <a href="my_results.php" class="stat-footer">My Results <i class="bi bi-arrow-right"></i></a>
        </div>

    </div>

    <!-- Main grid -->
    <div class="main-grid">

        <!-- LEFT: Upcoming exams -->
        <div>
            <div class="panel">
                <div class="panel-head">
                    <h3><i class="bi bi-calendar2-event-fill" style="color:var(--teal)"></i> Upcoming Exams</h3>
                    <a href="available_exams.php" class="btn-view-all">View All</a>
                </div>
                <div class="panel-search">
                    <input type="text" id="examSearch" placeholder="Search exam or course…">
                </div>
                <div style="overflow-x:auto">
                    <table class="exam-table" id="examsTable">
                        <thead>
                            <tr>
                                <th>Course</th>
                                <th>Exam</th>
                                <th>Date</th>
                                <th>Duration</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $now = new DateTime();
                            $has_exams = false;
                            while ($exam = $exams->fetch_assoc()):
                                $has_exams = true;
                                $start = new DateTime($exam['exam_date']);
                                $end   = (clone $start)->modify("+{$exam['duration']} minutes");

                                if ($now < $start) {
                                    $status_cls = 'badge-upcoming';
                                    $status_txt = 'Upcoming';
                                    $can_take   = false;
                                } elseif ($now >= $start && $now <= $end) {
                                    $status_cls = 'badge-active';
                                    $status_txt = 'Live';
                                    $can_take   = true;
                                } else {
                                    $status_cls = 'badge-expired';
                                    $status_txt = 'Expired';
                                    $can_take   = false;
                                }
                            ?>
                            <tr>
                                <td><?= htmlspecialchars($exam['course_name']) ?></td>
                                <td><?= htmlspecialchars($exam['title']) ?></td>
                                <td style="font-family:monospace;font-size:.78rem;white-space:nowrap">
                                    <?= date('d M Y', strtotime($exam['exam_date'])) ?><br>
                                    <span style="color:var(--muted)"><?= date('H:i', strtotime($exam['exam_date'])) ?></span>
                                </td>
                                <td style="font-family:monospace;font-size:.8rem;color:var(--muted);white-space:nowrap">
                                    <?= (int)$exam['duration'] ?> min
                                </td>
                                <td><span class="status-badge <?= $status_cls ?>"><?= $status_txt ?></span></td>
                                <td>
                                    <?php if ($can_take): ?>
                                        <!-- FIX: was take_exam.php → take_exams.php -->
                                        <a href="take_exams.php?exam_id=<?= (int)$exam['id'] ?>" class="btn-take">
                                            <i class="bi bi-pencil-fill"></i> Start
                                        </a>
                                    <?php else: ?>
                                        <span class="btn-disabled"><?= $status_txt ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                            <?php if (!$has_exams): ?>
                            <tr class="empty-row">
                                <td colspan="6">
                                    <i class="bi bi-calendar-x"></i>
                                    No upcoming exams at the moment
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- RIGHT: Recent results + Quick links -->
        <div>

            <div class="panel">
                <div class="panel-head">
                    <h3><i class="bi bi-bar-chart-fill" style="color:var(--teal)"></i> Recent Results</h3>
                    <!-- FIX: was my_results.php → my_results.php -->
                    <a href="my_results.php" class="btn-view-all">View All</a>
                </div>

                <?php
                $has_results = false;
                while ($r = $recent_results->fetch_assoc()):
                    $has_results = true;
                    $pct  = (float)$r['score'];
                    $pill = $pct >= 70 ? 'pill-pass' : ($pct >= 50 ? 'pill-avg' : 'pill-fail');
                ?>
                <div class="result-item">
                    <div class="result-left">
                        <strong><?= htmlspecialchars($r['exam_title']) ?></strong>
                        <!-- FIX: was $r['date_submitted'] → $r['end_time'] -->
                        <span><?= htmlspecialchars($r['course_name']) ?> &bull; <?= date('d M Y', strtotime($r['end_time'])) ?></span>
                    </div>
                    <span class="score-pill <?= $pill ?>"><?= number_format($pct, 1) ?>%</span>
                </div>
                <?php endwhile; ?>

                <?php if (!$has_results): ?>
                <div style="padding:2rem;text-align:center;color:var(--muted);font-size:.88rem">
                    <i class="bi bi-inbox" style="display:block;font-size:2rem;margin-bottom:.5rem;color:var(--teal-border)"></i>
                    No results yet
                </div>
                <?php endif; ?>
            </div>

            <!-- Quick links -->
            <div class="panel">
                <div class="panel-head">
                    <h3><i class="bi bi-lightning-charge-fill" style="color:var(--amber)"></i> Quick Links</h3>
                </div>
                <a href="my_courses.php"      class="quick-link"><i class="bi bi-journal-bookmark" style="color:var(--teal)"></i> My Courses</a>
                <a href="available_exams.php" class="quick-link"><i class="bi bi-pencil-square"    style="color:var(--teal-dark)"></i> Available Exams</a>
                <!-- FIX: was my_results.php → my_results.php -->
                <a href="my_results.php" class="quick-link"><i class="bi bi-bar-chart"        style="color:var(--amber)"></i> My Results</a>
                <a href="view_profile.php"    class="quick-link"><i class="bi bi-person-circle"    style="color:var(--teal-light)"></i> My Profile</a>
                <a href="change_password.php" class="quick-link"><i class="bi bi-lock-fill"        style="color:#c0392b"></i> Change Password</a>
            </div>

        </div>
    </div>

</div>

<script>
document.getElementById('examSearch').addEventListener('input', function () {
    const q = this.value.toLowerCase();
    document.querySelectorAll('#examsTable tbody tr:not(.empty-row)').forEach(tr => {
        const course = tr.cells[0]?.textContent.toLowerCase() || '';
        const title  = tr.cells[1]?.textContent.toLowerCase() || '';
        tr.style.display = (!q || course.includes(q) || title.includes(q)) ? '' : 'none';
    });
});
</script>

<?php include "../includes/footer.php"; ?>