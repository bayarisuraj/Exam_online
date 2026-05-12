<?php
$role = $_SESSION['role'] ?? 'student';
$current = basename($_SERVER['PHP_SELF']);
?>

<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>
:root {
    --teal:       #3ecfcf;
    --teal-glow:  rgba(62,207,207,.18);
    --teal-soft:  rgba(62,207,207,.08);
    --bg-deep:    #0d1f21;
    --bg-card:    #112628;
    --bg-hover:   #163234;
    --border:     rgba(62,207,207,.12);
    --text:       #d6f0f0;
    --muted:      rgba(180,220,220,.55);
    --section:    rgba(62,207,207,.5);
    --danger:     #ff6b6b;
    --sidebar-w:  260px;
}

/* ── SIDEBAR ── */
.sidebar {
    width: var(--sidebar-w);
    height: 100vh;
    position: fixed;
    left: 0; top: 0;
    background: var(--bg-deep);
    border-right: 1px solid var(--border);
    display: flex;
    flex-direction: column;
    overflow: hidden;
    z-index: 2000;
    font-family: 'Plus Jakarta Sans', sans-serif;
}

/* noise + glow */
.sidebar::before {
    content: '';
    position: absolute;
    inset: 0;
    background-image: url("data:image/svg+xml,%3Csvg viewBox='0 0 200 200' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)' opacity='0.03'/%3E%3C/svg%3E");
    pointer-events: none;
    z-index: 0; opacity: .6;
}
.sidebar::after {
    content: '';
    position: absolute;
    width: 180px; height: 180px;
    top: -60px; right: -60px;
    background: radial-gradient(circle, rgba(62,207,207,.12) 0%, transparent 70%);
    pointer-events: none;
    z-index: 0;
}

/* scrollable inner */
.sidebar-inner {
    position: relative;
    z-index: 1;
    display: flex;
    flex-direction: column;
    height: 100%;
    overflow-y: auto;
    padding: 1.4rem 1rem 1rem;
    scrollbar-width: thin;
    scrollbar-color: var(--teal) transparent;
}
.sidebar-inner::-webkit-scrollbar { width: 4px; }
.sidebar-inner::-webkit-scrollbar-thumb { background: var(--teal); border-radius: 99px; }

/* ── BRAND ── */
.sb-brand {
    display: flex;
    align-items: center;
    gap: .65rem;
    padding: .5rem .6rem 1.5rem;
    border-bottom: 1px solid var(--border);
    margin-bottom: .8rem;
}
.sb-brand-icon {
    width: 38px; height: 38px;
    background: linear-gradient(135deg, var(--teal), #1fa8a8);
    border-radius: 10px;
    display: grid;
    place-items: center;
    font-size: 1rem;
    flex-shrink: 0;
    box-shadow: 0 4px 14px rgba(62,207,207,.35);
}
.sb-brand-text { display: flex; flex-direction: column; line-height: 1.2; }
.sb-brand-text .t1 { font-size: .95rem; font-weight: 800; color: #fff; letter-spacing: -.02em; }
.sb-brand-text .t2 { font-size: .68rem; color: var(--muted); font-weight: 500; letter-spacing: .04em; text-transform: uppercase; }

/* ── SECTION LABEL ── */
.sb-section {
    font-size: .63rem;
    font-weight: 700;
    letter-spacing: .14em;
    text-transform: uppercase;
    color: var(--section);
    padding: .9rem .6rem .35rem;
    display: flex;
    align-items: center;
    gap: .5rem;
}
.sb-section::after {
    content: '';
    flex: 1;
    height: 1px;
    background: var(--border);
}

/* ── NAV LINK ── */
.sb-nav { flex: 1; }

.sb-link {
    display: flex;
    align-items: center;
    gap: .75rem;
    padding: .62rem .75rem;
    margin-bottom: .15rem;
    border-radius: 9px;
    text-decoration: none;
    color: var(--muted);
    font-size: .875rem;
    font-weight: 500;
    position: relative;
    transition: all .18s ease;
}
.sb-link .sb-icon {
    width: 30px; height: 30px;
    border-radius: 8px;
    background: var(--teal-soft);
    display: grid;
    place-items: center;
    flex-shrink: 0;
    font-size: .8rem;
    color: var(--teal);
    transition: all .18s ease;
}
.sb-link:hover { background: var(--bg-hover); color: var(--text); }
.sb-link:hover .sb-icon { background: var(--teal-glow); box-shadow: 0 0 12px rgba(62,207,207,.2); }

.sb-link.active {
    background: linear-gradient(90deg, rgba(62,207,207,.18), rgba(62,207,207,.05));
    color: #fff;
    font-weight: 600;
}
.sb-link.active .sb-icon { background: var(--teal); color: #0d1f21; box-shadow: 0 3px 12px rgba(62,207,207,.45); }
.sb-link.active::before {
    content: '';
    position: absolute;
    left: 0; top: 20%; bottom: 20%;
    width: 3px;
    background: var(--teal);
    border-radius: 0 3px 3px 0;
    box-shadow: 0 0 8px var(--teal);
}

.sb-badge {
    margin-left: auto;
    background: var(--teal);
    color: #0d1f21;
    font-size: .6rem;
    font-weight: 800;
    padding: 1px 6px;
    border-radius: 99px;
}

/* ── DIVIDER ── */
.sb-divider { height: 1px; background: var(--border); margin: .6rem 0; }

/* ── USER CARD ── */
.sb-user {
    display: flex;
    align-items: center;
    gap: .65rem;
    padding: .9rem .75rem;
    background: var(--bg-card);
    border-radius: 10px;
    border: 1px solid var(--border);
    margin-top: auto;
}
.sb-avatar {
    width: 36px; height: 36px;
    border-radius: 50%;
    background: linear-gradient(135deg, var(--teal), #1fa8a8);
    display: grid;
    place-items: center;
    font-size: .85rem;
    font-weight: 800;
    color: #0d1f21;
    flex-shrink: 0;
    box-shadow: 0 2px 8px rgba(62,207,207,.3);
    text-transform: uppercase;
}
.sb-user-info { flex: 1; min-width: 0; }
.sb-user-name { font-size: .82rem; font-weight: 700; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sb-user-role { font-size: .68rem; color: var(--muted); text-transform: capitalize; }

.sb-logout {
    background: none;
    border: none;
    cursor: pointer;
    color: var(--muted);
    font-size: .82rem;
    padding: 4px;
    border-radius: 6px;
    transition: all .18s;
    display: grid;
    place-items: center;
    text-decoration: none;
}
.sb-logout:hover { color: var(--danger); background: rgba(255,107,107,.1); }

/* ── MOBILE ── */
@media (max-width: 768px) {
    .sidebar { transform: translateX(-100%); transition: transform .25s ease; }
    .sidebar.open { transform: translateX(0); }
}
</style>

<?php
function sb_link(string $href, string $icon, string $label, string $current, ?int $badge = null): void {
    $active = ($current === basename($href)) ? ' active' : '';
    $bdg    = $badge ? "<span class='sb-badge'>{$badge}</span>" : '';
    echo "<a class='sb-link{$active}' href='{$href}'>
            <span class='sb-icon'><i class='fa-solid {$icon}'></i></span>
            {$label}{$bdg}
          </a>";
}

// Pull name initial from session; fallback to 'S'
$initial = strtoupper(substr($_SESSION['name'] ?? 'S', 0, 1));
$name    = htmlspecialchars($_SESSION['name'] ?? 'Student');
?>

<div class="sidebar" id="sidebar">
  <div class="sidebar-inner">

    <!-- Brand -->
    <div class="sb-brand">
      <div class="sb-brand-icon">🎓</div>
      <div class="sb-brand-text">
        <span class="t1">OES Portal</span>
        <span class="t2">USTED · Student</span>
      </div>
    </div>

    <!-- Nav -->
    <nav class="sb-nav">

      <?php sb_link('../student/dashboard.php', 'fa-gauge-high',    'Dashboard',     $current); ?>

      <div class="sb-section">Academic</div>
      <?php sb_link('courses.php',     'fa-book-open',    'Courses',       $current); ?>
      <?php sb_link('attendance.php',  'fa-calendar-check','Attendance',   $current); ?>
      <?php sb_link('assignments.php', 'fa-folder-open',  'Assignments',   $current, 3); ?>
      <?php sb_link('quizzes.php',     'fa-brain',        'Quizzes',       $current); ?>

      <div class="sb-section">Performance</div>
      <?php sb_link('results.php',     'fa-chart-line',   'Results',       $current); ?>
      <?php sb_link('transcript.php',  'fa-file-lines',   'Transcript',    $current); ?>
      <?php sb_link('timetable.php',   'fa-clock',        'Timetable',     $current); ?>

      <div class="sb-section">System</div>
      <?php sb_link('announcements.php','fa-bullhorn',    'Announcements', $current, 2); ?>

    </nav>

    <div class="sb-divider" style="margin-top:1rem;"></div>

    <!-- User card -->
    <div style="padding:.5rem 0 .2rem;">
      <div class="sb-user">
        <div class="sb-user-info">
          <div class="sb-user-name"><?= $name ?></div>
          <div class="sb-user-role">Student · Level 300</div>
        </div>
        <a class="sb-logout" href="../auth/logout.php" title="Logout">
          <i class="fa-solid fa-right-from-bracket"></i>
        </a>
      </div>
    </div>

  </div>
</div>