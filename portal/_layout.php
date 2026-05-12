<?php
/**
 * PORTAL/_layout.php
 * Master layout for the Student Portal.
 * Usage: include at top after your page logic.
 *        Call portal_end() or include "../portal/_layout_end.php" to close.
 *
 * Required before include:
 *   $pageTitle  — tab title
 *   $activePage — matches nav item key (dashboard|courses|assignments|quizzes|attendance|results|transcript|timetable|announcements)
 */

if (session_status() === PHP_SESSION_NONE) session_start();
date_default_timezone_set('Africa/Accra');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit();
}

require_once "../config/db.php";

$student_id   = (int)($_SESSION['user_id'] ?? 0);
$student_name = htmlspecialchars($_SESSION['name'] ?? $_SESSION['username'] ?? 'Student');

if (!$student_id) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit();
}

// ── Fetch student record ──────────────────────────────────────────
$sr = $conn->prepare("SELECT name, email, student_number, program, avatar FROM students WHERE id = ?");
$sr->bind_param("i", $student_id);
$sr->execute();
$student = $sr->get_result()->fetch_assoc();

$avatar = $student['avatar'] ?? '';
$avatar = ltrim(preg_replace('#^(\.\./|\./)+#', '', $avatar), '/');
if ($avatar && file_exists('../' . $avatar)) {
    $avatarSrc = '../' . $avatar;
} else {
    $avatarSrc = '../assets/img/avatar.png';
}

// ── Unread notifications ──────────────────────────────────────────
$notif_count = 0;
$last_seen   = $_SESSION['notif_last_seen'] ?? '1970-01-01 00:00:00';
$ns = $conn->prepare("SELECT COUNT(*) AS cnt FROM notifications WHERE created_at > ?");
if ($ns) {
    $ns->bind_param("s", $last_seen);
    $ns->execute();
    $notif_count = (int)$ns->get_result()->fetch_assoc()['cnt'];
    $ns->close();
}

// ── Bell preview (latest 5) ───────────────────────────────────────
$bell_notifs = [];
$bn = $conn->prepare("
    SELECT n.title, n.message, n.type, n.created_at, l.name AS sender
    FROM notifications n
    JOIN lecturers l ON l.id = n.lecturer_id
    ORDER BY n.created_at DESC
    LIMIT 5
");
if ($bn) { $bn->execute(); $bell_notifs = $bn->get_result()->fetch_all(MYSQLI_ASSOC); $bn->close(); }

// ── Pending assignments count (due & unsubmitted) ─────────────────
$pending_asgn = 0;
$pa = $conn->prepare("
    SELECT COUNT(*) AS cnt
    FROM assignments a
    JOIN course_enrollments ce ON ce.course_id = a.course_id AND ce.student_id = ?
    WHERE a.status = 'published'
      AND a.due_date > NOW()
      AND NOT EXISTS (
          SELECT 1 FROM assignment_submissions s
          WHERE s.assignment_id = a.id AND s.student_id = ?
      )
");
if ($pa) { $pa->bind_param("ii", $student_id, $student_id); $pa->execute(); $pending_asgn = (int)$pa->get_result()->fetch_assoc()['cnt']; $pa->close(); }

// ── Nav definition ────────────────────────────────────────────────
$nav = [
    ['key'=>'dashboard',     'icon'=>'bi-house-door-fill',    'label'=>'Dashboard',     'url'=>'dashboard.php'],
    ['key'=>'courses',       'icon'=>'bi-journal-bookmark-fill','label'=>'My Courses',   'url'=>'courses.php'],
    ['key'=>'assignments',   'icon'=>'bi-journal-text',        'label'=>'Assignments',   'url'=>'assignments.php', 'badge'=>$pending_asgn],
    ['key'=>'quizzes',       'icon'=>'bi-lightning-charge-fill','label'=>'Quizzes',      'url'=>'quizzes.php'],
    ['key'=>'attendance',    'icon'=>'bi-person-check-fill',   'label'=>'Attendance',    'url'=>'attendance.php'],
    ['key'=>'results',       'icon'=>'bi-bar-chart-line-fill', 'label'=>'Results & CA',  'url'=>'results.php'],
    ['key'=>'transcript',    'icon'=>'bi-file-earmark-ruled',  'label'=>'Transcript',    'url'=>'transcript.php'],
    ['key'=>'timetable',     'icon'=>'bi-calendar3',           'label'=>'Timetable',     'url'=>'timetable.php'],
    ['key'=>'announcements', 'icon'=>'bi-megaphone-fill',      'label'=>'Announcements', 'url'=>'announcements.php'],
];

$activePage = $activePage ?? 'dashboard';
$pageTitle  = ($pageTitle ?? 'Student Portal') . ' — OES';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($pageTitle) ?></title>
<link rel="stylesheet" href="../assets/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
<style>
/* ═══════════════════════════════════════════════════════════
   PORTAL DESIGN SYSTEM — USTED OES Student Portal
   Theme: Refined Academic / Clean Authority
   ═══════════════════════════════════════════════════════════ */
:root {
    --teal:         #3d8b8d;
    --teal-dark:    #2d6e70;
    --teal-deep:    #1e5153;
    --teal-light:   #56a8aa;
    --teal-pale:    #eaf5f5;
    --teal-border:  #c0dfe0;
    --teal-glow:    rgba(61,139,141,.18);

    --sidebar-w:    252px;
    --nav-h:        58px;

    --surface:      #ffffff;
    --surface2:     #f7fafa;
    --surface3:     #eef4f4;
    --border:       #e2ecec;
    --text:         #0f2022;
    --text2:        #3a5255;
    --muted:        #7a9a9c;
    --radius:       14px;
    --radius-sm:    8px;

    --amber:        #c97c10;
    --green:        #267a52;
    --red:          #b83232;
    --blue:         #2255a4;

    --shadow-sm:    0 1px 4px rgba(0,0,0,.06);
    --shadow:       0 4px 16px rgba(0,0,0,.08);
    --shadow-lg:    0 12px 40px rgba(0,0,0,.12);

    font-family: 'DM Sans', system-ui, sans-serif;
}

*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
html { scroll-behavior: smooth; }
body { background: var(--surface2); color: var(--text); min-height: 100vh; }

/* ── Scrollbar ── */
::-webkit-scrollbar { width: 5px; height: 5px; }
::-webkit-scrollbar-track { background: transparent; }
::-webkit-scrollbar-thumb { background: var(--teal-border); border-radius: 10px; }
::-webkit-scrollbar-thumb:hover { background: var(--teal-light); }

/* ══════════════ TOP NAVBAR ══════════════ */
.p-navbar {
    position: fixed; top: 0; left: 0; right: 0; height: var(--nav-h);
    background: var(--teal-deep);
    display: flex; align-items: center;
    padding: 0 1.25rem 0 0;
    z-index: 1050;
    box-shadow: 0 2px 12px rgba(0,0,0,.18);
}

.p-navbar::after {
    content: ''; position: absolute; bottom: 0; left: 0; right: 0;
    height: 2px;
    background: linear-gradient(90deg, var(--teal-light), var(--teal), transparent);
}

.p-brand {
    width: var(--sidebar-w);
    display: flex; align-items: center; gap: .65rem;
    padding: 0 1.1rem;
    flex-shrink: 0;
    text-decoration: none;
}
.p-brand-icon {
    width: 36px; height: 36px;
    background: rgba(255,255,255,.12);
    border: 1px solid rgba(255,255,255,.2);
    border-radius: 10px;
    display: grid; place-items: center;
    color: #fff; font-size: 1.05rem;
    flex-shrink: 0;
}
.p-brand-text .uni { font-size: .58rem; font-weight: 600; letter-spacing: .1em; text-transform: uppercase; color: rgba(255,255,255,.55); line-height: 1; }
.p-brand-text .sys { font-size: .9rem; font-weight: 700; color: #fff; line-height: 1.4; }

.p-navbar-right { margin-left: auto; display: flex; align-items: center; gap: .6rem; }

/* ── Hamburger ── */
.p-hamburger {
    display: none; background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.2);
    color: #fff; border-radius: var(--radius-sm); width: 36px; height: 36px;
    align-items: center; justify-content: center; cursor: pointer; font-size: 1.1rem;
    margin-right: .5rem;
}

/* ── Bell ── */
.p-bell-wrap { position: relative; }
.p-bell-btn {
    width: 38px; height: 38px; border-radius: var(--radius-sm);
    background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.18);
    color: #fff; font-size: .95rem; cursor: pointer;
    display: grid; place-items: center; position: relative; transition: background .18s;
}
.p-bell-btn:hover, .p-bell-btn.open { background: rgba(255,255,255,.2); }
.p-bell-badge {
    position: absolute; top: -5px; right: -5px;
    background: #e85555; color: #fff;
    font-size: .55rem; font-weight: 700;
    min-width: 17px; height: 17px; border-radius: 20px;
    display: flex; align-items: center; justify-content: center;
    padding: 0 3px; pointer-events: none;
    border: 2px solid var(--teal-deep);
}

/* Bell panel */
.p-bell-panel {
    display: none; position: absolute; top: calc(100% + 10px); right: 0;
    width: 310px;
    background: #131c24; border: 1px solid #243040;
    border-radius: var(--radius); box-shadow: var(--shadow-lg);
    z-index: 9999; overflow: hidden;
    animation: dropIn .2s ease both;
}
.p-bell-panel.show { display: block; }
@keyframes dropIn { from { opacity:0; transform:translateY(-8px); } to { opacity:1; transform:none; } }

.p-bell-head {
    display: flex; justify-content: space-between; align-items: center;
    padding: .7rem 1rem; border-bottom: 1px solid #243040; background: #19242e;
}
.p-bell-head span { font-size: .8rem; font-weight: 700; color: #e6edf3; }
.p-bell-head a    { font-size: .74rem; color: #4da6ff; text-decoration: none; font-weight: 600; }
.p-bell-list { max-height: 280px; overflow-y: auto; }
.p-bell-item { display: flex; gap: .65rem; padding: .7rem 1rem; border-bottom: 1px solid #1e2d3a; transition: background .15s; align-items: flex-start; }
.p-bell-item:last-child { border-bottom: none; }
.p-bell-item:hover { background: #19242e; }
.p-bell-dot { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; margin-top: 5px; }
.p-bell-dot.info    { background: #58a6ff; }
.p-bell-dot.success { background: #3fb950; }
.p-bell-dot.warning { background: #d29922; }
.p-bell-dot.danger  { background: #f85149; }
.p-bell-title { font-size: .82rem; font-weight: 700; color: #e6edf3; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.p-bell-msg   { font-size: .74rem; color: #8b949e; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: .1rem; }
.p-bell-time  { font-size: .67rem; color: #485058; margin-top: .2rem; }
.p-bell-foot { padding: .6rem 1rem; border-top: 1px solid #243040; background: #19242e; text-align: center; }
.p-bell-foot a { font-size: .79rem; color: #4da6ff; text-decoration: none; font-weight: 600; }
.p-bell-empty { padding: 2rem 1rem; text-align: center; color: #485058; }
.p-bell-empty i { font-size: 1.8rem; display: block; margin-bottom: .5rem; }
.p-bell-empty p { font-size: .79rem; margin: 0; }

/* ── Profile dropdown ── */
.p-profile-btn {
    display: flex; align-items: center; gap: .55rem;
    background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.18);
    border-radius: 30px; padding: .3rem .75rem .3rem .3rem;
    cursor: pointer; transition: background .18s; color: #fff; font-size: .85rem; font-weight: 600;
}
.p-profile-btn:hover { background: rgba(255,255,255,.2); }
.p-profile-btn img { width: 30px; height: 30px; border-radius: 50%; object-fit: cover; border: 2px solid rgba(255,255,255,.3); }
.p-profile-btn .p-uname { max-width: 110px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

/* ══════════════ SIDEBAR ══════════════ */
.p-sidebar {
    position: fixed; top: var(--nav-h); left: 0;
    width: var(--sidebar-w);
    height: calc(100vh - var(--nav-h));
    background: var(--surface);
    border-right: 1px solid var(--border);
    overflow-y: auto; overflow-x: hidden;
    z-index: 1040;
    transition: transform .28s cubic-bezier(.4,0,.2,1);
    padding: 1rem 0 2rem;
    display: flex; flex-direction: column;
}

/* Student card in sidebar */
.p-student-card {
    margin: 0 .85rem 1rem;
    background: linear-gradient(135deg, var(--teal-deep), var(--teal));
    border-radius: var(--radius);
    padding: 1rem;
    color: #fff;
    position: relative;
    overflow: hidden;
}
.p-student-card::before {
    content: '';
    position: absolute; top: -20px; right: -20px;
    width: 80px; height: 80px;
    background: rgba(255,255,255,.07);
    border-radius: 50%;
}
.p-student-card::after {
    content: '';
    position: absolute; bottom: -25px; left: -10px;
    width: 60px; height: 60px;
    background: rgba(255,255,255,.05);
    border-radius: 50%;
}
.p-student-card img { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; border: 2px solid rgba(255,255,255,.4); margin-bottom: .6rem; }
.p-student-card .s-name { font-size: .88rem; font-weight: 700; line-height: 1.2; margin-bottom: .15rem; }
.p-student-card .s-id   { font-size: .7rem; opacity: .75; font-family: 'DM Mono', monospace; }
.p-student-card .s-prog { font-size: .68rem; opacity: .65; margin-top: .1rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

/* Nav items */
.p-nav { list-style: none; padding: 0 .75rem; flex: 1; }
.p-nav li + li { margin-top: .15rem; }

.p-nav-link {
    display: flex; align-items: center; gap: .7rem;
    padding: .58rem .9rem;
    border-radius: var(--radius-sm);
    color: var(--text2); font-size: .87rem; font-weight: 500;
    text-decoration: none;
    transition: background .18s, color .18s;
    position: relative;
}
.p-nav-link i { font-size: 1rem; width: 20px; text-align: center; flex-shrink: 0; }
.p-nav-link:hover { background: var(--surface3); color: var(--teal); }
.p-nav-link.active {
    background: var(--teal-pale);
    color: var(--teal-dark);
    font-weight: 700;
}
.p-nav-link.active::before {
    content: '';
    position: absolute; left: 0; top: 20%; bottom: 20%;
    width: 3px; background: var(--teal); border-radius: 0 3px 3px 0;
}
.p-nav-badge {
    margin-left: auto;
    background: var(--amber); color: #fff;
    font-size: .62rem; font-weight: 700;
    min-width: 18px; height: 18px; border-radius: 20px;
    display: flex; align-items: center; justify-content: center; padding: 0 4px;
}

/* Divider */
.p-nav-divider {
    height: 1px; background: var(--border);
    margin: .75rem .9rem; border: none;
}

/* Logout */
.p-logout-link {
    display: flex; align-items: center; gap: .7rem;
    margin: 0 .75rem; padding: .55rem .9rem;
    border-radius: var(--radius-sm);
    color: #b83232; font-size: .87rem; font-weight: 500;
    text-decoration: none;
    transition: background .18s;
}
.p-logout-link:hover { background: #fdecea; }

/* ══════════════ MAIN CONTENT ══════════════ */
.p-main {
    margin-left: var(--sidebar-w);
    margin-top: var(--nav-h);
    min-height: calc(100vh - var(--nav-h));
    padding: 1.75rem 1.5rem 3rem;
    transition: margin-left .28s cubic-bezier(.4,0,.2,1);
}

/* ── Page header ── */
.p-page-header {
    display: flex; justify-content: space-between; align-items: flex-start;
    flex-wrap: wrap; gap: .75rem; margin-bottom: 1.75rem;
}
.p-page-title { font-size: 1.35rem; font-weight: 700; color: var(--text); line-height: 1.2; }
.p-page-sub   { font-size: .82rem; color: var(--muted); margin-top: .2rem; }

/* ── Shared Card ── */
.p-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    overflow: hidden;
    box-shadow: var(--shadow-sm);
}
.p-card-head {
    display: flex; justify-content: space-between; align-items: center;
    padding: .9rem 1.2rem;
    border-bottom: 1px solid var(--border);
    background: var(--surface);
}
.p-card-title { font-size: .92rem; font-weight: 700; color: var(--text); display: flex; align-items: center; gap: .45rem; }
.p-card-title i { color: var(--teal); }

/* ── Shared Table ── */
.p-table { width: 100%; border-collapse: collapse; font-size: .86rem; }
.p-table thead th {
    background: var(--teal-deep); color: rgba(255,255,255,.9);
    padding: .65rem 1rem; text-align: left;
    font-size: .7rem; text-transform: uppercase; letter-spacing: .08em; font-weight: 600;
    white-space: nowrap;
}
.p-table thead th:first-child { border-radius: 0; }
.p-table tbody tr { border-bottom: 1px solid var(--border); transition: background .14s; }
.p-table tbody tr:last-child { border-bottom: none; }
.p-table tbody tr:hover { background: var(--surface3); }
.p-table tbody td { padding: .75rem 1rem; vertical-align: middle; color: var(--text); }

/* ── Badges ── */
.p-badge { display: inline-block; padding: .2rem .65rem; border-radius: 20px; font-size: .7rem; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; }
.pb-success  { background: #e8f5e9; color: #267a52; }
.pb-warning  { background: #fff8e1; color: #c97c10; }
.pb-danger   { background: #fdecea; color: #b83232; }
.pb-info     { background: #e3f0ff; color: #2255a4; }
.pb-muted    { background: #f0f4f4; color: #7a9a9c; }
.pb-teal     { background: var(--teal-pale); color: var(--teal-dark); }

/* ── Buttons ── */
.p-btn {
    display: inline-flex; align-items: center; gap: .4rem;
    padding: .5rem 1.1rem; border-radius: var(--radius-sm);
    font-size: .85rem; font-weight: 600; cursor: pointer;
    border: none; text-decoration: none; transition: all .18s; white-space: nowrap;
}
.p-btn-primary { background: var(--teal); color: #fff; }
.p-btn-primary:hover { background: var(--teal-dark); color: #fff; }
.p-btn-outline { background: transparent; border: 1px solid var(--teal-border); color: var(--teal); }
.p-btn-outline:hover { background: var(--teal-pale); }
.p-btn-sm { padding: .3rem .8rem; font-size: .78rem; }
.p-btn-danger { background: #fdecea; color: var(--red); border: 1px solid #ffcdd2; }
.p-btn-danger:hover { background: var(--red); color: #fff; }

/* ── Alert ── */
.p-alert { padding: .8rem 1.1rem; border-radius: var(--radius-sm); font-size: .87rem; font-weight: 500; margin-bottom: 1.25rem; display: flex; align-items: center; gap: .55rem; }
.p-alert-success { background: #e8f5e9; color: #267a52; border: 1px solid #c8e6c9; }
.p-alert-danger  { background: #fdecea; color: #b83232; border: 1px solid #ffcdd2; }
.p-alert-warning { background: #fff8e1; color: #c97c10; border: 1px solid #ffe082; }
.p-alert-info    { background: #e3f0ff; color: #2255a4; border: 1px solid #bbdefb; }

/* ── Score / Progress Bar ── */
.p-prog-wrap { background: #e8eeee; border-radius: 10px; overflow: hidden; height: 7px; }
.p-prog-fill { height: 100%; border-radius: 10px; transition: width .5s ease; }
.fill-high   { background: var(--green); }
.fill-mid    { background: var(--amber); }
.fill-low    { background: var(--red); }

/* ── Empty state ── */
.p-empty { text-align: center; padding: 3.5rem 1rem; color: var(--muted); }
.p-empty i { font-size: 2.5rem; display: block; margin-bottom: .75rem; opacity: .5; }
.p-empty p { font-size: .9rem; margin: 0; }

/* ══════════════ TOAST ══════════════ */
#p-toast-wrap { position: fixed; bottom: 1.5rem; right: 1.5rem; z-index: 99999; display: flex; flex-direction: column; gap: .55rem; pointer-events: none; }
.p-toast {
    background: #131c24; border: 1px solid #243040; border-radius: var(--radius);
    padding: .75rem 1rem; display: flex; gap: .6rem; align-items: flex-start;
    min-width: 255px; max-width: 310px;
    pointer-events: all; box-shadow: var(--shadow-lg);
    animation: toastIn .3s ease both;
}
@keyframes toastIn  { from { opacity:0; transform:translateX(40px); } to { opacity:1; transform:none; } }
@keyframes toastOut { from { opacity:1; } to { opacity:0; transform:translateX(40px); } }
.p-toast-icon { width: 30px; height: 30px; border-radius: 8px; display: grid; place-items: center; font-size: .9rem; flex-shrink: 0; }
.p-toast-icon.info    { background: rgba(88,166,255,.15); color: #58a6ff; }
.p-toast-icon.success { background: rgba(63,185,80,.15);  color: #3fb950; }
.p-toast-icon.warning { background: rgba(210,153,34,.15); color: #d29922; }
.p-toast-icon.danger  { background: rgba(248,81,73,.15);  color: #f85149; }
.p-toast-label { font-size: .62rem; text-transform: uppercase; letter-spacing: .07em; font-weight: 700; color: #8b949e; margin-bottom: .1rem; }
.p-toast-title { font-size: .83rem; font-weight: 700; color: #e6edf3; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

/* ══════════════ SIDEBAR OVERLAY (mobile) ══════════════ */
.p-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.45); z-index: 1039; }
.p-overlay.show { display: block; }

/* ══════════════ RESPONSIVE ══════════════ */
@media (max-width: 900px) {
    .p-sidebar { transform: translateX(-100%); }
    .p-sidebar.show { transform: none; box-shadow: 4px 0 24px rgba(0,0,0,.2); }
    .p-main { margin-left: 0; }
    .p-brand { width: auto; }
    .p-hamburger { display: flex; }
    .p-uname { display: none !important; }
}
@media (max-width: 576px) {
    .p-main { padding: 1.1rem .85rem 3rem; }
    .p-page-title { font-size: 1.15rem; }
}

/* ══════════════ UTILITY ══════════════ */
.mono { font-family: 'DM Mono', monospace; }
.text-muted-p { color: var(--muted); }
.fw-7 { font-weight: 700; }
.fw-6 { font-weight: 600; }
.gap-grid-sm  { display: grid; gap: .85rem; }
.gap-grid-md  { display: grid; gap: 1.25rem; }
</style>
</head>
<body>

<!-- Toast container -->
<div id="p-toast-wrap"></div>

<!-- ══ TOP NAVBAR ══ -->
<nav class="p-navbar">
    <a class="p-brand" href="../student/dashboard.php">
        <div class="p-brand-icon"><i class="bi bi-mortarboard-fill"></i></div>
        <div class="p-brand-text">
            <div class="uni">USTED — OES</div>
            <div class="sys">Student Portal</div>
        </div>
    </a>

    <button class="p-hamburger" id="pHamburger" type="button">
        <i class="bi bi-list"></i>
    </button>

    <div class="p-navbar-right">

        <!-- Bell -->
        <div class="p-bell-wrap" id="pBellWrap">
            <button class="p-bell-btn" id="pBellBtn" type="button" title="Notifications">
                <i class="bi bi-bell-fill"></i>
                <span class="p-bell-badge" id="pBellBadge"
                      style="display:<?= $notif_count > 0 ? 'flex' : 'none' ?>">
                    <?= $notif_count > 99 ? '99+' : $notif_count ?>
                </span>
            </button>
            <div class="p-bell-panel" id="pBellPanel">
                <div class="p-bell-head">
                    <span><i class="bi bi-bell-fill me-1"></i> Notifications</span>
                    <a href="announcements.php">View all</a>
                </div>
                <div class="p-bell-list">
                    <?php if (empty($bell_notifs)): ?>
                        <div class="p-bell-empty"><i class="bi bi-bell-slash"></i><p>No notifications yet.</p></div>
                    <?php else: ?>
                        <?php foreach ($bell_notifs as $n): ?>
                        <div class="p-bell-item">
                            <div class="p-bell-dot <?= htmlspecialchars($n['type'] ?? 'info') ?>"></div>
                            <div style="flex:1;min-width:0">
                                <div class="p-bell-title"><?= htmlspecialchars($n['title']) ?></div>
                                <div class="p-bell-msg"><?= htmlspecialchars($n['message']) ?></div>
                                <div class="p-bell-time"><?= htmlspecialchars($n['sender']) ?> · <?= date('d M, H:i', strtotime($n['created_at'])) ?></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="p-bell-foot"><a href="announcements.php"><i class="bi bi-arrow-right-circle me-1"></i>See all notifications</a></div>
            </div>
        </div>

        <!-- Profile -->
        <div class="dropdown">
            <button class="p-profile-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <img src="<?= htmlspecialchars($avatarSrc) ?>" alt="avatar">
                <span class="p-uname"><?= $student_name ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="border:1px solid var(--border);border-radius:var(--radius);font-size:.88rem">
                <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person-circle me-2 text-muted"></i>My Profile</a></li>
                <li><a class="dropdown-item" href="change_password.php"><i class="bi bi-lock me-2 text-muted"></i>Change Password</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item text-danger" href="../auth/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
            </ul>
        </div>

    </div>
</nav>

<!-- ══ SIDEBAR ══ -->
<aside class="p-sidebar" id="pSidebar">

    <!-- Student card -->
    <div class="p-student-card">
        <img src="<?= htmlspecialchars($avatarSrc) ?>" alt="avatar">
        <div class="s-name"><?= $student_name ?></div>
        <div class="s-id"><?= htmlspecialchars($student['student_number'] ?? '—') ?></div>
        <div class="s-prog"><?= htmlspecialchars($student['program'] ?? '') ?></div>
    </div>

    <ul class="p-nav">
        <?php foreach ($nav as $item): ?>
        <li>
            <a href="<?= $item['url'] ?>"
               class="p-nav-link <?= $activePage === $item['key'] ? 'active' : '' ?>">
                <i class="bi <?= $item['icon'] ?>"></i>
                <span><?= $item['label'] ?></span>
                <?php if (!empty($item['badge']) && $item['badge'] > 0): ?>
                    <span class="p-nav-badge"><?= $item['badge'] ?></span>
                <?php endif; ?>
            </a>
        </li>
        <?php endforeach; ?>
    </ul>

    <hr class="p-nav-divider">
    <a href="../auth/logout.php" class="p-logout-link">
        <i class="bi bi-box-arrow-right"></i> Logout
    </a>
</aside>

<!-- Mobile overlay -->
<div class="p-overlay" id="pOverlay"></div>

<!-- ══ MAIN CONTENT OPENS HERE ══ (closed in _layout_end.php) -->
<main class="p-main" id="pMain">

<script src="../assets/js/bootstrap.bundle.min.js"></script>
<script>
// ── Sidebar toggle ────────────────────────────────────────────────
const pSidebar  = document.getElementById('pSidebar');
const pOverlay  = document.getElementById('pOverlay');
const pHamburger= document.getElementById('pHamburger');

pHamburger.addEventListener('click', () => {
    pSidebar.classList.toggle('show');
    pOverlay.classList.toggle('show');
});
pOverlay.addEventListener('click', () => {
    pSidebar.classList.remove('show');
    pOverlay.classList.remove('show');
});

// ── Bell ──────────────────────────────────────────────────────────
const pBellBtn   = document.getElementById('pBellBtn');
const pBellPanel = document.getElementById('pBellPanel');
const pBellWrap  = document.getElementById('pBellWrap');
const pBellBadge = document.getElementById('pBellBadge');

pBellBtn.addEventListener('click', e => {
    e.stopPropagation();
    const open = pBellPanel.classList.toggle('show');
    pBellBtn.classList.toggle('open', open);
    if (open) {
        fetch('../lecturer/ajax/mark_notifications_seen.php').catch(() => {});
        pBellBadge.style.display = 'none';
    }
});
document.addEventListener('click', e => {
    if (!pBellWrap.contains(e.target)) {
        pBellPanel.classList.remove('show');
        pBellBtn.classList.remove('open');
    }
});

// ── Toast system ──────────────────────────────────────────────────
const pToastWrap = document.getElementById('p-toast-wrap');
const _toastIcons = { info:'bi-info-circle-fill', success:'bi-check-circle-fill', warning:'bi-exclamation-triangle-fill', danger:'bi-x-octagon-fill' };

function showPToast(title, type = 'info') {
    const t = _toastIcons[type] ? type : 'info';
    const el = document.createElement('div');
    el.className = 'p-toast';
    el.innerHTML = `<div class="p-toast-icon ${t}"><i class="bi ${_toastIcons[t]}"></i></div><div class="p-toast-body"><div class="p-toast-label">Notification</div><div class="p-toast-title">${escH(title)}</div></div>`;
    pToastWrap.appendChild(el);
    setTimeout(() => { el.style.animation='toastOut .3s ease forwards'; setTimeout(() => el.remove(), 320); }, 5000);
}
function escH(s) { const d=document.createElement('div'); d.textContent=s||''; return d.innerHTML; }

// ── Notification poll (30s) ───────────────────────────────────────
let _lastCount = <?= $notif_count ?>;
(function pollBell() {
    fetch('../lecturer/ajax/get_notification_count.php')
        .then(r => r.json()).then(data => {
            const c = data.count ?? 0;
            if (!pBellPanel.classList.contains('show')) {
                pBellBadge.textContent = c > 99 ? '99+' : c;
                pBellBadge.style.display = c > 0 ? 'flex' : 'none';
            }
            if (c > _lastCount && data.latest?.title && !pBellPanel.classList.contains('show')) {
                showPToast(data.latest.title, data.latest.type);
            }
            _lastCount = c;
        }).catch(() => {});
    setTimeout(pollBell, 30000);
})();
</script>