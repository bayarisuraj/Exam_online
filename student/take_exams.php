<?php
session_start();
date_default_timezone_set('Africa/Accra');
require_once "../config/db.php";

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit();
}

$student_id   = (int)($_SESSION['user_id'] ?? 0);
$student_name = htmlspecialchars($_SESSION['name'] ?? $_SESSION['username'] ?? 'Student');
if (!$student_id) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit();
}

$exam_id = (int)($_GET['exam_id'] ?? 0);
if (!$exam_id) {
    header("Location: available_exams.php");
    exit();
}

// Verify exam is published and student is enrolled
$stmt = $conn->prepare("
    SELECT e.*, c.course_name
    FROM exams e
    JOIN courses c ON e.course_id = c.id
    JOIN course_enrollments ce ON ce.course_id = c.id
    WHERE e.id = ?
      AND ce.student_id = ?
      AND e.status = 'published'
    LIMIT 1
");
$stmt->bind_param("ii", $exam_id, $student_id);
$stmt->execute();
$exam_result = $stmt->get_result();
if ($exam_result->num_rows === 0) {
    header("Location: available_exams.php?error=not_found");
    exit();
}
$exam = $exam_result->fetch_assoc();
$stmt->close();

// Already completed? Redirect to their result
$stmt = $conn->prepare("
    SELECT id FROM exam_attempts
    WHERE exam_id = ? AND student_id = ? AND status = 'completed'
    LIMIT 1
");
$stmt->bind_param("ii", $exam_id, $student_id);
$stmt->execute();
$done = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($done) {
    header("Location: view_result.php?attempt_id={$done['id']}&info=already_done");
    exit();
}

// First load of this exam attempt — record wall-clock start for time spent on submit
if (empty($_SESSION['exam_start'][$exam_id])) {
    $_SESSION['exam_start'][$exam_id] = time();
}

// Compute time remaining
$now     = new DateTime('now');
$exam_dt = DateTime::createFromFormat('Y-m-d H:i:s', $exam['exam_date']);
if (!$exam_dt) $exam_dt = new DateTime($exam['exam_date']);
$end_dt  = clone $exam_dt;
$end_dt->modify('+' . (int)$exam['duration'] . ' minutes');

$seconds_left = max(60, $end_dt->getTimestamp() - $now->getTimestamp());

// Fetch questions & options
$stmt = $conn->prepare("
    SELECT q.id AS question_id, q.question_text,
           q.option_a, q.option_b, q.option_c, q.option_d,
           q.correct_option, q.image_path
    FROM questions q
    JOIN exam_questions eq ON eq.question_id = q.id
    WHERE eq.exam_id = ?
    ORDER BY q.id ASC
");
$stmt->bind_param("i", $exam_id);
$stmt->execute();
$res = $stmt->get_result();
$stmt->close();

$questions = [];
while ($row = $res->fetch_assoc()) {
    $qid     = $row['question_id'];
    $options = [];
    foreach (['a','b','c','d'] as $letter) {
        $text = $row['option_' . $letter] ?? '';
        if ($text !== '' && $text !== null) {
            $options[$letter . '~' . $qid] = $text;
        }
    }
    $questions[$qid] = [
        'text'    => $row['question_text'],
        'options' => $options,
        'image_path' => $row['image_path'] ?? '',
    ];
}

$total        = count($questions);
$question_ids = array_keys($questions);

if ($total === 0) {
    header("Location: available_exams.php?error=no_questions");
    exit();
}

include "../includes/header.php";
?>

<style>
@import url('https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=DM+Mono:wght@400;500&family=Outfit:wght@400;500;600;700&display=swap');

:root {
    --bg:      #f4f1eb;
    --surface: #fffdf8;
    --border:  #ddd9cf;
    --text:    #1a1814;
    --muted:   #7a7469;
    --accent:  #c0392b;
    --accent2: #2563eb;
    --green:   #16a34a;
    --amber:   #d97706;
    --radius:  12px;
    --mono:    'DM Mono', monospace;
    --serif:   'Instrument Serif', serif;
    --sans:    'Outfit', sans-serif;
}

*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { background: var(--bg); color: var(--text); font-family: var(--sans); min-height: 100vh; }

/* ─── TOPBAR ─────────────────────────────────────────────────────────── */
.exam-topbar {
    position: sticky; top: 0; z-index: 100;
    background: var(--surface); border-bottom: 1px solid var(--border);
    display: flex; align-items: center; justify-content: space-between;
    padding: .75rem 1.5rem; gap: .75rem;
    box-shadow: 0 2px 12px rgba(0,0,0,.06);
    flex-wrap: wrap;
}
.exam-topbar .title-area { flex: 1; min-width: 0; }
.exam-topbar .title-area h2 {
    font-family: var(--serif); font-size: 1.15rem; font-style: italic;
    color: var(--text); line-height: 1.2;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.exam-topbar .title-area span { font-size: .75rem; color: var(--muted); white-space: nowrap; }

.timer-wrap {
    display: flex; align-items: center; gap: .4rem;
    background: #fff5f5; border: 1px solid #fca5a5;
    border-radius: 8px; padding: .35rem .8rem;
    flex-shrink: 0;
}
.timer-icon { color: var(--accent); font-size: .9rem; }
#timer {
    font-family: var(--mono); font-size: 1.1rem; font-weight: 600;
    color: var(--accent); letter-spacing: .05em; min-width: 5ch;
}
.timer-wrap.warning { background: #fff7ed; border-color: #fdba74; }
.timer-wrap.warning #timer { color: var(--amber); }

/* ─── PROGRESS ───────────────────────────────────────────────────────── */
.progress-rail { position: sticky; top: 57px; z-index: 99; height: 3px; background: var(--border); }
.progress-fill { height: 100%; background: var(--accent2); transition: width .4s ease; }

/* ─── SHELL ──────────────────────────────────────────────────────────── */
.exam-shell { max-width: 860px; margin: 0 auto; padding: 1.5rem 1rem 7rem; }

/* ─── QUESTION BUBBLE NAV ────────────────────────────────────────────── */
.q-nav { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: 1.5rem; }
.q-bubble {
    width: 32px; height: 32px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: .75rem; font-weight: 700; font-family: var(--mono);
    border: 2px solid var(--border); background: var(--surface); color: var(--muted);
    cursor: pointer; transition: all .2s; flex-shrink: 0;
}
.q-bubble:hover           { border-color: var(--accent2); color: var(--accent2); }
.q-bubble.active          { border-color: var(--accent2); background: var(--accent2); color: #fff; }
.q-bubble.answered        { border-color: var(--green);   background: var(--green);   color: #fff; }
.q-bubble.active.answered { border-color: var(--green);   background: var(--green);   color: #fff; box-shadow: 0 0 0 3px rgba(22,163,74,.25); }

/* ─── QUESTION CARD ──────────────────────────────────────────────────── */
.q-card {
    background: var(--surface); border: 1px solid var(--border);
    border-radius: var(--radius); overflow: hidden;
    display: none; animation: slideIn .3s ease;
}
.q-card.active { display: block; }
@keyframes slideIn { from{opacity:0;transform:translateX(14px)} to{opacity:1;transform:translateX(0)} }

.q-card-header {
    display: flex; align-items: center; justify-content: space-between;
    padding: .85rem 1.1rem; border-bottom: 1px solid var(--border); background: #faf9f6;
}
.q-label  { font-size: .76rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--muted); }
.q-counter{ font-family: var(--mono); font-size: .8rem; color: var(--muted); }

.q-body { padding: 1.25rem 1.1rem; }
.q-text { font-family: var(--serif); font-size: 1.1rem; line-height: 1.6; color: var(--text); margin-bottom: 1.25rem; }

.option-list { display: flex; flex-direction: column; gap: .55rem; }
.option-item {
    display: flex; align-items: center; gap: .65rem;
    padding: .7rem .9rem; border: 1.5px solid var(--border);
    border-radius: 9px; cursor: pointer;
    transition: border-color .18s, background .18s; user-select: none;
}
.option-item:hover { border-color: var(--accent2); background: #eff6ff; }
.option-item input[type=radio] { display: none; }
.option-letter {
    width: 26px; height: 26px; border-radius: 50%; border: 2px solid var(--border);
    display: flex; align-items: center; justify-content: center;
    font-family: var(--mono); font-size: .73rem; font-weight: 700; color: var(--muted);
    flex-shrink: 0; transition: all .18s;
}
.option-text { font-size: .9rem; line-height: 1.4; color: var(--text); }
.option-item.selected { border-color: var(--accent2); background: #eff6ff; }
.option-item.selected .option-letter { border-color: var(--accent2); background: var(--accent2); color: #fff; }

/* ─── QUESTION NAV BUTTONS ───────────────────────────────────────────── */
/*
 *  KEY FIX: was using justify-content:space-between which caused the middle
 *  "Review" button to get hidden behind the submit bar on small screens.
 *  Now uses a 3-column grid so every button always has equal guaranteed space.
 */
.q-nav-btns {
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    align-items: center;
    gap: .5rem;
    padding: .85rem 1.1rem;
    border-top: 1px solid var(--border);
    background: #faf9f6;
}

/* Prev sits in col-1, Review in col-2 (centre), Next in col-3 */
.btn-nav.prev-btn { justify-self: start; }
.btn-review       { justify-self: center; }
.btn-nav.next-btn { justify-self: end; }

.btn-nav {
    display: inline-flex; align-items: center; gap: .35rem;
    padding: .5rem .9rem; border-radius: 8px;
    border: 1.5px solid var(--border); background: var(--surface);
    color: var(--muted); font-size: .82rem; font-weight: 600;
    font-family: var(--sans); cursor: pointer; transition: all .18s;
    white-space: nowrap;
}
.btn-nav:not(:disabled):hover { border-color: var(--accent2); color: var(--accent2); }
.btn-nav:disabled { opacity: .4; cursor: not-allowed; }

.btn-review {
    display: inline-flex; align-items: center; gap: .35rem;
    padding: .5rem .9rem; border-radius: 8px;
    border: 1.5px solid var(--accent2); background: transparent;
    color: var(--accent2); font-size: .82rem; font-weight: 600;
    font-family: var(--sans); cursor: pointer; transition: all .18s;
    white-space: nowrap;
}
.btn-review:hover { background: var(--accent2); color: #fff; }

/* ─── SUBMIT BAR ─────────────────────────────────────────────────────── */
/*
 *  KEY FIX: on very small screens the student name + progress stat would
 *  push the submit button off-screen. Now wraps cleanly and the submit
 *  button always shows in full.
 */
.submit-bar {
    position: fixed; bottom: 0; left: 0; right: 0; z-index: 200;
    background: var(--surface); border-top: 1px solid var(--border);
    padding: .7rem 1.25rem;
    display: flex; align-items: center; justify-content: space-between;
    gap: .75rem; flex-wrap: wrap;
    box-shadow: 0 -4px 24px rgba(0,0,0,.1);
}
.submit-meta {
    display: flex; align-items: center; gap: .6rem; flex-wrap: wrap;
    font-size: .82rem; color: var(--muted); flex: 1; min-width: 0;
}
.meta-name {
    font-weight: 600; color: var(--text);
    display: flex; align-items: center; gap: .3rem;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    max-width: 160px;
}
.meta-name i { color: var(--accent2); }
.meta-divider { width: 1px; height: 14px; background: var(--border); flex-shrink: 0; }
.meta-progress { white-space: nowrap; }
.meta-progress strong { color: var(--green); font-size: .9rem; }

.btn-submit {
    display: inline-flex; align-items: center; gap: .45rem;
    padding: .65rem 1.4rem; border-radius: 10px;
    border: none; background: var(--accent); color: #fff;
    font-size: .88rem; font-weight: 700; font-family: var(--sans);
    cursor: pointer; transition: filter .2s, transform .15s;
    flex-shrink: 0; white-space: nowrap;
}
.btn-submit:hover  { filter: brightness(1.1); transform: translateY(-1px); }
.btn-submit:active { transform: scale(.97); }

/* ─── MODALS ─────────────────────────────────────────────────────────── */
.modal-overlay {
    display: none; position: fixed; inset: 0;
    background: rgba(26,24,20,.55); z-index: 300;
    align-items: center; justify-content: center;
    backdrop-filter: blur(3px); padding: 1rem;
}
.modal-overlay.open { display: flex; }
.modal-box {
    background: var(--surface); border: 1px solid var(--border);
    border-radius: 16px; width: min(640px,94vw);
    max-height: 80vh; display: flex; flex-direction: column;
    overflow: hidden; animation: popIn .25s ease;
}
@keyframes popIn { from{opacity:0;transform:scale(.95)} to{opacity:1;transform:scale(1)} }
.modal-head {
    display: flex; align-items: center; justify-content: space-between;
    padding: 1rem 1.1rem; border-bottom: 1px solid var(--border);
}
.modal-head h3 { font-family: var(--serif); font-style: italic; font-size: 1.05rem; }
.modal-close {
    background: none; border: none; font-size: 1.25rem; color: var(--muted);
    cursor: pointer; padding: .2rem .4rem; border-radius: 6px; transition: background .15s;
}
.modal-close:hover { background: var(--border); }
.modal-scroll { overflow-y: auto; flex: 1; padding: .85rem 1.1rem; }
.review-row {
    display: flex; align-items: center; justify-content: space-between;
    padding: .65rem .8rem; border-radius: 8px; border: 1px solid var(--border);
    margin-bottom: .45rem; cursor: pointer; transition: background .15s; gap: .65rem;
}
.review-row:hover { background: var(--bg); }
.review-q-text { font-size: .84rem; color: var(--text); flex: 1; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.review-q-num  { font-family: var(--mono); font-size: .76rem; font-weight: 700; color: var(--muted); flex-shrink: 0; }
.review-badge  { flex-shrink: 0; padding: .18rem .55rem; border-radius: 20px; font-size: .7rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; }
.badge-answered{ background: #dcfce7; color: var(--green); }
.badge-pending { background: #f3f4f6; color: var(--muted); }
.modal-foot {
    padding: .8rem 1.1rem; border-top: 1px solid var(--border);
    display: flex; justify-content: space-between; align-items: center;
    gap: .65rem; flex-wrap: wrap;
}
.modal-stat { font-size: .81rem; color: var(--muted); }
.modal-stat strong { color: var(--green); }
.btn-modal-close {
    padding: .48rem 1rem; border-radius: 8px; border: 1.5px solid var(--border);
    background: var(--surface); color: var(--muted); font-size: .82rem;
    font-weight: 600; cursor: pointer; transition: all .15s;
}
.btn-modal-close:hover { border-color: var(--text); color: var(--text); }

/* ─── SUBMIT CONFIRM ─────────────────────────────────────────────────── */
.submit-confirm-box { max-width: 420px !important; text-align: center; }
.sc-icon-wrap { padding: 1.5rem 2rem 0; display: flex; justify-content: center; }
.sc-icon {
    width: 64px; height: 64px; border-radius: 50%;
    background: #fff5f5; border: 2px solid #fca5a5;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.6rem; color: var(--accent);
    animation: scPop .4s cubic-bezier(.175,.885,.32,1.275) both;
}
@keyframes scPop { from{opacity:0;transform:scale(.5)} to{opacity:1;transform:scale(1)} }
.sc-body  { padding: 1.1rem 1.5rem .4rem; }
.sc-title { font-family: var(--serif); font-style: italic; font-size: 1.25rem; color: var(--text); margin-bottom: .35rem; }
.sc-sub   { font-size: .83rem; color: var(--muted); margin-bottom: 1.1rem; line-height: 1.5; }
.sc-stats { display: flex; gap: .6rem; justify-content: center; margin-bottom: .85rem; }
.sc-stat  { flex: 1; padding: .65rem .4rem; border-radius: 10px; border: 1px solid var(--border); display: flex; flex-direction: column; align-items: center; gap: .18rem; }
.sc-num   { font-size: 1.5rem; font-weight: 700; font-family: var(--mono); line-height: 1; }
.sc-lbl   { font-size: .68rem; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); font-weight: 700; }
.sc-answered { background: #f0fdf4; border-color: #bbf7d0; }
.sc-answered .sc-num { color: var(--green); }
.sc-skipped  { background: #fff7ed; border-color: #fed7aa; }
.sc-skipped  .sc-num { color: var(--amber); }
.sc-total    { background: #f0f9ff; border-color: #bae6fd; }
.sc-total    .sc-num { color: var(--accent2); }
.sc-warning  {
    display: flex; align-items: center; gap: .45rem;
    background: #fff7ed; border: 1px solid #fed7aa; border-radius: 8px;
    padding: .55rem .8rem; font-size: .8rem; color: var(--amber);
    margin-bottom: .65rem; text-align: left;
}
.sc-time-note { display: flex; align-items: center; justify-content: center; gap: .35rem; font-size: .78rem; color: var(--muted); padding-bottom: .4rem; }
.sc-actions   { display: flex; gap: .6rem; padding: .85rem 1.5rem 1.25rem; }
.sc-btn-cancel {
    flex: 1; padding: .6rem; border-radius: 9px;
    border: 1.5px solid var(--border); background: var(--surface);
    color: var(--muted); font-size: .86rem; font-weight: 600;
    font-family: var(--sans); cursor: pointer;
    display: flex; align-items: center; justify-content: center; gap: .35rem;
    transition: all .18s; white-space: nowrap;
}
.sc-btn-cancel:hover { border-color: var(--text); color: var(--text); }
.sc-btn-confirm {
    flex: 1.4; padding: .6rem; border-radius: 9px;
    border: none; background: var(--accent); color: #fff;
    font-size: .88rem; font-weight: 700; font-family: var(--sans);
    cursor: pointer; display: flex; align-items: center;
    justify-content: center; gap: .35rem;
    transition: filter .18s, transform .15s; white-space: nowrap;
}
.sc-btn-confirm:hover  { filter: brightness(1.1); transform: translateY(-1px); }
.sc-btn-confirm:active { transform: scale(.97); }

/* ─── RESPONSIVE OVERRIDES ───────────────────────────────────────────── */

/* Tablet-ish: 480px–767px */
@media (max-width: 767px) {
    .exam-topbar { padding: .6rem 1rem; }
    .exam-topbar .title-area h2 { font-size: 1rem; }
    .exam-shell { padding: 1rem .75rem 7rem; }

    /* Shrink nav buttons label on tight screens */
    .btn-nav { padding: .48rem .7rem; font-size: .78rem; }
    .btn-review { padding: .48rem .7rem; font-size: .78rem; }

    .submit-bar { padding: .6rem 1rem; }
    .meta-name  { max-width: 120px; }
    .btn-submit { padding: .6rem 1.1rem; font-size: .84rem; }
}

/* Mobile: ≤479px — most critical breakpoint */
@media (max-width: 479px) {
    .exam-topbar { padding: .5rem .75rem; gap: .5rem; }
    .exam-topbar .title-area h2 { font-size: .92rem; }
    .exam-topbar .title-area span { display: none; }   /* hide subtitle to save space */
    #timer { font-size: 1rem; }

    .exam-shell { padding: .85rem .6rem 8rem; }

    /* Bubble nav: smaller dots */
    .q-bubble { width: 28px; height: 28px; font-size: .7rem; }

    /* 3-col grid still works; just reduce padding */
    .q-nav-btns { padding: .7rem .75rem; gap: .35rem; }

    /* Icon-only Prev/Next on very small screens, keep label for Review */
    .btn-nav .btn-label { display: none; }
    .btn-nav { padding: .48rem .65rem; min-width: 36px; justify-content: center; }
    .btn-review { padding: .48rem .7rem; font-size: .78rem; }

    /* Submit bar: stack meta above button when too tight */
    .submit-bar { flex-direction: column; align-items: stretch; gap: .5rem; padding: .6rem .75rem; }
    .submit-meta { justify-content: center; }
    .btn-submit  { width: 100%; justify-content: center; }

    .meta-name   { max-width: 100%; }
}

/* Extra-tiny: ≤359px */
@media (max-width: 359px) {
    .q-bubble { width: 26px; height: 26px; font-size: .66rem; }
    .q-text   { font-size: 1rem; }
    .sc-stats { gap: .4rem; }
    .sc-num   { font-size: 1.25rem; }
    .sc-actions { padding: .75rem 1rem 1.1rem; }
}
</style>

<?php $letters = ['A','B','C','D']; ?>

<div class="exam-topbar">
    <div class="title-area">
        <h2><?= htmlspecialchars($exam['title']) ?></h2>
        <span><?= htmlspecialchars($exam['course_name']) ?> &nbsp;&bull;&nbsp; <?= $total ?> questions &nbsp;&bull;&nbsp; <?= (int)$exam['duration'] ?> min</span>
    </div>
    <div class="timer-wrap" id="timerWrap">
        <i class="bi bi-alarm timer-icon"></i>
        <span id="timer">--:--</span>
    </div>
</div>

<div class="progress-rail">
    <div class="progress-fill" id="progressFill" style="width:0%"></div>
</div>

<div class="exam-shell">
    <div class="q-nav" id="qNav">
        <?php for ($n = 0; $n < $total; $n++): ?>
        <div class="q-bubble<?= $n === 0 ? ' active' : '' ?>" data-idx="<?= $n ?>"><?= $n+1 ?></div>
        <?php endfor; ?>
    </div>

    <form id="examForm" method="POST" action="submit_exam.php">
        <input type="hidden" name="exam_id" value="<?= $exam_id ?>">

        <?php $idx = 0; foreach ($questions as $qid => $q): ?>
        <div class="q-card<?= $idx === 0 ? ' active' : '' ?>" data-idx="<?= $idx ?>" data-qid="<?= $qid ?>">
            <div class="q-card-header">
                <span class="q-label">Question <?= $idx+1 ?></span>
                <span class="q-counter"><?= $idx+1 ?> / <?= $total ?></span>
            </div>
            <div class="q-body">
                <p class="q-text"><?= htmlspecialchars($q['text']) ?></p>

                <?php if (!empty($q['image_path'])): ?>
                <div style="margin-bottom:1.1rem">
                    <img src="../uploads/question_images/<?= htmlspecialchars($q['image_path']) ?>"
                         alt="Question image"
                         onclick="openImgZoom(this.src)"
                         style="max-width:100%; max-height:300px; object-fit:contain;
                                border:1px solid var(--border); border-radius:10px;
                                background:#faf9f6; padding:.5rem; cursor:zoom-in; display:block;">
                    <span style="font-size:.7rem;color:var(--muted);margin-top:.3rem;display:inline-block;">
                        <i class="bi bi-zoom-in"></i> Click image to enlarge
                    </span>
                </div>
                <?php endif; ?>

                <div class="option-list">
                    <?php $li = 0; foreach ($q['options'] as $oid => $otext): ?>
                    <label class="option-item" data-qid="<?= $qid ?>" data-oid="<?= $oid ?>">
                        <input type="radio" name="answers[<?= $qid ?>]" value="<?= $oid ?>">
                        <span class="option-letter"><?= $letters[$li] ?? chr(65+$li) ?></span>
                        <span class="option-text"><?= htmlspecialchars($otext) ?></span>
                    </label>
                    <?php $li++; endforeach; ?>
                </div>
            </div><!-- /.q-body -->

            <div class="q-nav-btns">
                <!-- col-1: Previous -->
                <button type="button" class="btn-nav prev-btn" <?= $idx===0 ? 'disabled' : '' ?>>
                    <i class="bi bi-arrow-left"></i><span class="btn-label"> Previous</span>
                </button>

                <!-- col-2: Review (always centred) -->
                <button type="button" class="btn-review" onclick="openReview()">
                    <i class="bi bi-list-check"></i> Review
                </button>

                <!-- col-3: Next -->
                <?php if ($idx < $total - 1): ?>
                <button type="button" class="btn-nav next-btn">
                    <span class="btn-label">Next </span><i class="bi bi-arrow-right"></i>
                </button>
                <?php else: ?>
                <button type="button" class="btn-nav next-btn" disabled>
                    <span class="btn-label">Next </span><i class="bi bi-arrow-right"></i>
                </button>
                <?php endif; ?>
            </div>
        </div><!-- /.q-card -->
        <?php $idx++; endforeach; ?>
    </form>
</div>

<div class="submit-bar">
    <div class="submit-meta">
        <span class="meta-name"><i class="bi bi-person-circle"></i> <?= $student_name ?></span>
        <span class="meta-divider"></span>
        <span class="meta-progress"><strong id="answeredCount">0</strong> / <?= $total ?> answered</span>
    </div>
    <button type="button" class="btn-submit" onclick="openSubmitModal()">
        <i class="bi bi-send-check-fill"></i> Submit Exam
    </button>
</div>

<!-- Review Modal -->
<div class="modal-overlay" id="reviewModal">
    <div class="modal-box">
        <div class="modal-head">
            <h3>Review Answers</h3>
            <button class="modal-close" onclick="closeReview()">&times;</button>
        </div>
        <div class="modal-scroll" id="reviewList"></div>
        <div class="modal-foot">
            <div class="modal-stat">Answered: <strong id="modalAnsweredCount">0</strong> of <?= $total ?></div>
            <button class="btn-modal-close" onclick="closeReview()">Back to Exam</button>
        </div>
    </div>
</div>

<!-- Submit Confirm Modal -->
<div class="modal-overlay" id="submitModal">
    <div class="modal-box submit-confirm-box">
        <div class="sc-icon-wrap">
            <div class="sc-icon" id="scIcon"><i class="bi bi-send-check-fill"></i></div>
        </div>
        <div class="sc-body">
            <h3 class="sc-title">Ready to submit?</h3>
            <p class="sc-sub">Review your progress before final submission.</p>
            <div class="sc-stats">
                <div class="sc-stat sc-answered"><span class="sc-num" id="scAnswered">0</span><span class="sc-lbl">Answered</span></div>
                <div class="sc-stat sc-skipped"> <span class="sc-num" id="scSkipped">0</span> <span class="sc-lbl">Skipped</span></div>
                <div class="sc-stat sc-total">   <span class="sc-num"><?= $total ?></span>    <span class="sc-lbl">Total</span></div>
            </div>
            <div class="sc-warning" id="scWarning" style="display:none">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <span id="scWarningText"></span>
            </div>
            <div class="sc-time-note">
                <i class="bi bi-clock-fill"></i>
                <span id="scTimeLeft"></span>
            </div>
        </div>
        <div class="sc-actions">
            <button type="button" class="sc-btn-cancel"  onclick="closeSubmitModal()"><i class="bi bi-arrow-left"></i> Back</button>
            <button type="button" class="sc-btn-confirm" onclick="doSubmit()"><i class="bi bi-send-check-fill"></i> Yes, Submit Now</button>
        </div>
    </div>
</div>

<script>
const TOTAL        = <?= $total ?>;
const QUESTION_IDS = <?= json_encode($question_ids) ?>;
let secondsLeft    = <?= $seconds_left ?>;
let currentIdx     = 0;
const answered     = new Set();

const timerEl   = document.getElementById('timer');
const timerWrap = document.getElementById('timerWrap');

function fmtTime(s) {
    const m = Math.floor(s/60), sec = s%60;
    return `${String(m).padStart(2,'0')}:${String(sec).padStart(2,'0')}`;
}
timerEl.textContent = fmtTime(secondsLeft);

const countdown = setInterval(() => {
    secondsLeft--;
    timerEl.textContent = fmtTime(Math.max(0, secondsLeft));
    if (secondsLeft <= 300) timerWrap.classList.add('warning');
    if (secondsLeft <= 0)   { clearInterval(countdown); document.getElementById('examForm').submit(); }
}, 1000);

const cards    = document.querySelectorAll('.q-card');
const bubbles  = document.querySelectorAll('.q-bubble');
const progress = document.getElementById('progressFill');

function showQ(idx) {
    if (idx < 0 || idx >= TOTAL) return;
    cards.forEach(c => c.classList.remove('active'));
    bubbles.forEach(b => b.classList.remove('active'));
    cards[idx].classList.add('active');
    bubbles[idx].classList.add('active');
    currentIdx = idx;
    progress.style.width = `${((idx+1)/TOTAL)*100}%`;
}

document.querySelectorAll('.next-btn').forEach(b => b.addEventListener('click', () => showQ(currentIdx+1)));
document.querySelectorAll('.prev-btn').forEach(b => b.addEventListener('click', () => showQ(currentIdx-1)));
bubbles.forEach((b, i) => b.addEventListener('click', () => showQ(i)));

document.querySelectorAll('.option-item').forEach(label => {
    label.addEventListener('click', () => {
        const qid = label.dataset.qid;
        document.querySelectorAll(`.option-item[data-qid="${qid}"]`).forEach(l => l.classList.remove('selected'));
        label.classList.add('selected');
        label.querySelector('input[type=radio]').checked = true;
        const idx = parseInt(label.closest('.q-card').dataset.idx);
        answered.add(idx);
        bubbles[idx].classList.add('answered');
        updateAnsweredCount();
    });
});

function updateAnsweredCount() {
    const n = answered.size;
    document.getElementById('answeredCount').textContent = n;
    document.getElementById('modalAnsweredCount').textContent = n;
}

function openReview() {
    buildReviewList();
    document.getElementById('reviewModal').classList.add('open');
}
function closeReview() { document.getElementById('reviewModal').classList.remove('open'); }
document.getElementById('reviewModal').addEventListener('click', function(e) { if (e.target===this) closeReview(); });

function buildReviewList() {
    const list = document.getElementById('reviewList');
    list.innerHTML = '';
    QUESTION_IDS.forEach((qid, idx) => {
        const isAnswered = answered.has(idx);
        const card = document.querySelector(`.q-card[data-qid="${qid}"]`);
        const qText = card ? card.querySelector('.q-text').textContent.trim() : '';
        const preview = qText.length > 70 ? qText.slice(0,70)+'…' : qText;
        const row = document.createElement('div');
        row.className = 'review-row';
        row.innerHTML = `<span class="review-q-num">Q${idx+1}</span><span class="review-q-text">${preview}</span><span class="review-badge ${isAnswered?'badge-answered':'badge-pending'}">${isAnswered?'Answered':'Pending'}</span>`;
        row.addEventListener('click', () => { closeReview(); showQ(idx); });
        list.appendChild(row);
    });
}

function openSubmitModal() {
    const answeredN = answered.size;
    const skippedN  = TOTAL - answeredN;
    document.getElementById('scAnswered').textContent = answeredN;
    document.getElementById('scSkipped').textContent  = skippedN;
    const warn = document.getElementById('scWarning');
    if (skippedN > 0) {
        document.getElementById('scWarningText').textContent = skippedN + ' question' + (skippedN>1?'s are':' is') + ' unanswered and will be marked as skipped.';
        warn.style.display = 'flex';
    } else { warn.style.display = 'none'; }
    const m = Math.floor(secondsLeft/60), s = secondsLeft%60;
    document.getElementById('scTimeLeft').textContent = secondsLeft <= 0 ? 'Time is up!' : (m>0 ? m+'m '+String(s).padStart(2,'0')+'s remaining' : s+'s remaining');
    document.getElementById('submitModal').classList.add('open');
}
function closeSubmitModal() { document.getElementById('submitModal').classList.remove('open'); }
document.getElementById('submitModal').addEventListener('click', function(e) { if (e.target===this) closeSubmitModal(); });

function doSubmit() {
    clearInterval(countdown);
    const btn = document.querySelector('.sc-btn-confirm');
    if (btn) { btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Submitting…'; btn.disabled = true; }
    document.getElementById('examForm').submit();
}

function openImgZoom(src) {
    let lb = document.getElementById('student-lightbox');
    if (!lb) {
        lb = document.createElement('div');
        lb.id = 'student-lightbox';
        lb.style.cssText = 'display:none;position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.88);backdrop-filter:blur(4px);align-items:center;justify-content:center;cursor:zoom-out;';
        lb.innerHTML = '<img id="slb-img" style="max-width:92vw;max-height:90vh;object-fit:contain;border-radius:10px;box-shadow:0 20px 60px rgba(0,0,0,.6);"><button onclick="closeImgZoom()" style="position:absolute;top:1rem;right:1rem;background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.25);color:#fff;border-radius:8px;padding:.4rem .9rem;font-size:.85rem;cursor:pointer;"><i class="bi bi-x-lg"></i> Close</button>';
        lb.addEventListener('click', e => { if (e.target === lb) closeImgZoom(); });
        document.body.appendChild(lb);
    }
    document.getElementById('slb-img').src = src;
    lb.style.display = 'flex';
    document.body.style.overflow = 'hidden';
}
function closeImgZoom() {
    const lb = document.getElementById('student-lightbox');
    if (lb) lb.style.display = 'none';
    document.body.style.overflow = '';
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeImgZoom(); });
</script>

<?php include "../includes/footer.php"; ?>