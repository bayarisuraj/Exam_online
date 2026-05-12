<?php
session_start();
date_default_timezone_set('Africa/Accra');
require_once "../config/db.php";

// ── Auth guard: students only ─────────────────────────────────────
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit();
}

$student_id = (int)($_SESSION['user_id'] ?? 0);
if (!$student_id) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit();
}

$attempt_id = (int)($_GET['attempt_id'] ?? 0);
if (!$attempt_id) {
    header("Location: my_results.php");
    exit();
}

// ── Fetch attempt — must belong to THIS student + be completed ────
$stmt = $conn->prepare("
    SELECT
        a.id              AS attempt_id,
        a.score,
        a.correct_answers,
        a.wrong_answers,
        a.skipped_answers,
        a.total_questions,
        a.start_time,
        a.end_time,
        a.status,
        e.id              AS exam_id,
        e.title           AS exam_title,
        e.duration,
        e.exam_date,
        e.result_published,
        c.course_name
    FROM exam_attempts a
    JOIN exams   e ON e.id = a.exam_id
    JOIN courses c ON c.id = e.course_id
    WHERE a.id         = ?
      AND a.student_id = ?
      AND a.status     = 'completed'
    LIMIT 1
");
$stmt->bind_param("ii", $attempt_id, $student_id);
$stmt->execute();
$attempt = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$attempt) {
    header("Location: my_results.php");
    exit();
}

// ── Block if result not published yet ────────────────────────────
if (!(int)$attempt['result_published']) {
    header("Location: my_results.php?msg=not_published");
    exit();
}

// ── Time spent ────────────────────────────────────────────────────
$time_spent_sec = 0;
if ($attempt['start_time'] && $attempt['end_time']) {
    $time_spent_sec = max(0, strtotime($attempt['end_time']) - strtotime($attempt['start_time']));
}
$hours   = floor($time_spent_sec / 3600);
$minutes = floor(($time_spent_sec % 3600) / 60);
$seconds = $time_spent_sec % 60;

$time_spent_fmt = ($hours > 0)
    ? sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds)
    : sprintf('%02d:%02d', $minutes, $seconds);

// ── Fetch question-level answers ──────────────────────────────────
$stmt = $conn->prepare("
    SELECT
        q.id              AS question_id,
        q.question_text,
        q.option_a,
        q.option_b,
        q.option_c,
        q.option_d,
        q.correct_option,
        sa.selected_option
    FROM questions q
    JOIN exam_questions eq ON eq.question_id = q.id
                          AND eq.exam_id     = ?
    LEFT JOIN student_answers sa ON sa.question_id = q.id
                                AND sa.attempt_id  = ?
    ORDER BY q.id ASC
");
$stmt->bind_param("ii", $attempt['exam_id'], $attempt_id);
$stmt->execute();
$answers_raw = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ── Map selected_option / correct_option → letters (see submit_exam.php) ──
function normalize_option_to_letter($val): ?string {
    if ($val === null) return null;

    if (is_string($val)) {
        $val = trim($val);
        if ($val === '') return null;
    }

    if (is_numeric($val)) {
        $i = (int)$val;
        if ($i <= 0) return null;
        return match ($i) {
            1 => 'A',
            2 => 'B',
            3 => 'C',
            4 => 'D',
            default => null
        };
    }

    $s = strtoupper(trim((string)$val));
    if ($s === '') return null;
    $ch = $s[0] ?? '';
    return in_array($ch, ['A', 'B', 'C', 'D'], true) ? $ch : null;
}

$answers = [];
foreach ($answers_raw as $ans) {
    $selected    = normalize_option_to_letter($ans['selected_option'] ?? null);
    $correct_ans = normalize_option_to_letter($ans['correct_option'] ?? null);

    $is_correct = ($selected !== null && $correct_ans !== null && $selected === $correct_ans);
    $is_skipped = ($selected === null);

    $ans['selected']    = $selected;
    $ans['correct_ans'] = $correct_ans;
    $ans['is_correct']  = $is_correct;
    $ans['is_skipped']  = $is_skipped;
    $answers[]          = $ans;
}

$total_q = count($answers);
$correct = (int)$attempt['correct_answers'];
$wrong   = (int)$attempt['wrong_answers'];
$skipped = (int)$attempt['skipped_answers'];
$score   = (float)$attempt['score'];

// ── Grade helpers ─────────────────────────────────────────────────
function grade_label(float $s): string {
    if ($s >= 80) return 'A';
    if ($s >= 70) return 'B';
    if ($s >= 60) return 'C';
    if ($s >= 50) return 'D';
    return 'F';
}
function grade_color(float $s): string {
    if ($s >= 80) return '#3fb950';
    if ($s >= 70) return '#58a6ff';
    if ($s >= 60) return '#d29922';
    if ($s >= 50) return '#f59e0b';
    return '#f85149';
}
function grade_remark(float $s): string {
    if ($s >= 80) return 'Excellent';
    if ($s >= 70) return 'Good';
    if ($s >= 60) return 'Average';
    if ($s >= 50) return 'Pass';
    return 'Fail';
}

$grade     = grade_label($score);
$grade_clr = grade_color($score);
$remark    = grade_remark($score);

include "../includes/header.php";
?>


<style>
@import url('https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700&family=DM+Mono:wght@400;500&family=DM+Sans:wght@400;500;600&display=swap');

:root {
    --bg:       #0d1117;
    --surface:  #161b22;
    --surface2: #1c2330;
    --border:   #30363d;
    --text:     #e6edf3;
    --muted:    #8b949e;
    --accent:   #58a6ff;
    --green:    #3fb950;
    --red:      #f85149;
    --amber:    #d29922;
    --radius:   12px;
    --sans:     'DM Sans', sans-serif;
    --serif:    'Sora', sans-serif;
    --mono:     'DM Mono', monospace;
}

*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { background: var(--bg); color: var(--text); font-family: var(--sans); min-height: 100vh; }
.page-shell { max-width: 900px; margin: 0 auto; padding: 2.5rem 1.25rem 5rem; }

.flash-msg {
    display: flex; align-items: center; gap: .6rem;
    background: linear-gradient(135deg, #131c2b 0%, #1c2330 100%);
    border: 1px solid var(--accent);
    color: var(--text);
    padding: .85rem 1.1rem;
    border-radius: var(--radius);
    margin-bottom: 1.5rem;
    font-size: .88rem;
    font-weight: 600;
    box-shadow: 0 0 0 1px rgba(88, 166, 255, .12);
}
.flash-msg i { color: var(--accent); font-size: 1.1rem; }

.back-link {
    display: inline-flex; align-items: center; gap: .35rem;
    font-size: .82rem; color: var(--muted); text-decoration: none;
    margin-bottom: 1.5rem; transition: color .18s;
}
.back-link:hover { color: var(--accent); }

.page-header { margin-bottom: 1.75rem; }
.page-header h1 {
    font-family: var(--serif); font-size: 1.5rem;
    font-weight: 700; margin-bottom: .25rem; line-height: 1.25;
}
.page-header .meta {
    font-size: .82rem; color: var(--muted);
    display: flex; gap: .5rem; flex-wrap: wrap; align-items: center;
}

.result-banner {
    background: var(--surface); border: 1px solid var(--border);
    border-radius: var(--radius); padding: 1.4rem 1.6rem;
    margin-bottom: 1.75rem;
    display: flex; align-items: center;
    justify-content: space-between; flex-wrap: wrap; gap: 1.25rem;
}
.rb-left h2 {
    font-family: var(--serif); font-size: 1.1rem;
    font-weight: 700; color: var(--text); margin-bottom: .2rem;
}
.rb-left .sub { font-size: .8rem; color: var(--muted); }
.rb-right { display: flex; align-items: center; gap: 1.25rem; flex-wrap: wrap; }
.score-big .val {
    font-family: var(--mono); font-size: 2.2rem;
    font-weight: 700; display: block; line-height: 1;
}
.score-big .lbl { font-size: .72rem; color: var(--muted); text-transform: uppercase; letter-spacing: .07em; }
.grade-big {
    font-family: var(--mono); font-size: 2rem; font-weight: 700;
    padding: .3rem .9rem; border-radius: 10px; border: 2px solid;
}
.remark-pill {
    padding: .3rem .85rem; border-radius: 20px;
    font-size: .8rem; font-weight: 700;
    background: var(--surface2); border: 1px solid var(--border);
}

.detail-link {
    display: inline-flex; align-items: center; gap: .4rem;
    margin-top: 1rem; font-size: .82rem; font-weight: 600;
    color: var(--accent); text-decoration: none;
    transition: color .15s, gap .15s;
}
.detail-link:hover { color: #79b8ff; gap: .55rem; }

.stat-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
    gap: .8rem; margin-bottom: 2rem;
}
.stat-card {
    background: var(--surface); border: 1px solid var(--border);
    border-radius: var(--radius); padding: .9rem 1rem;
    display: flex; flex-direction: column; gap: .25rem;
}
.s-label { font-size: .7rem; text-transform: uppercase; letter-spacing: .08em; font-weight: 700; color: var(--muted); }
.s-val   { font-family: var(--mono); font-size: 1.35rem; font-weight: 600; }
.sc-correct .s-val { color: var(--green); }
.sc-wrong   .s-val { color: var(--red); }
.sc-skip    .s-val { color: var(--muted); }
.sc-time    .s-val { color: var(--accent); }

.donut-wrap {
    background: var(--surface); border: 1px solid var(--border);
    border-radius: var(--radius); padding: 1.25rem;
    margin-bottom: 2rem;
    display: flex; align-items: center;
    gap: 2rem; flex-wrap: wrap;
}
.donut-wrap h3 {
    width: 100%; font-family: var(--serif);
    font-size: .95rem; font-weight: 700; color: var(--text);
    margin-bottom: -.5rem;
}
.donut-svg { flex-shrink: 0; }
.donut-legend { display: flex; flex-direction: column; gap: .6rem; }
.legend-item { display: flex; align-items: center; gap: .55rem; font-size: .83rem; color: var(--muted); }
.legend-dot { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }

.filter-bar {
    display: flex; gap: .6rem; flex-wrap: wrap;
    margin-bottom: 1.1rem; align-items: center;
}
.filter-btn {
    display: inline-flex; align-items: center; gap: .3rem;
    padding: .35rem .85rem; border-radius: 20px;
    border: 1px solid var(--border); background: transparent;
    color: var(--muted); font-size: .8rem; font-weight: 600;
    cursor: pointer; transition: all .18s;
}
.filter-btn:hover { border-color: var(--accent); color: var(--accent); }
.filter-btn.active    { border-color: var(--accent); color: var(--accent); background: #131c2b; }
.filter-btn.f-correct.active { border-color: var(--green); color: var(--green); background: #0d2818; }
.filter-btn.f-wrong.active   { border-color: var(--red);   color: var(--red);   background: #2a0e0e; }
.filter-btn.f-skip.active    { border-color: var(--muted); color: var(--text);  background: var(--surface2); }
.q-count { font-size: .81rem; color: var(--muted); margin-left: auto; }

.q-card {
    background: var(--surface); border: 1px solid var(--border);
    border-radius: var(--radius); padding: 1.2rem 1.4rem;
    margin-bottom: .85rem; transition: border-color .15s;
}
.q-card.q-correct { border-left: 3px solid var(--green); }
.q-card.q-wrong   { border-left: 3px solid var(--red); }
.q-card.q-skipped { border-left: 3px solid var(--border); }

.q-header {
    display: flex; align-items: flex-start;
    justify-content: space-between; gap: .75rem;
    margin-bottom: .85rem; flex-wrap: wrap;
}
.q-num { font-family: var(--mono); font-size: .75rem; color: var(--muted); white-space: nowrap; }

.q-text {
    font-size: .92rem; color: var(--text);
    line-height: 1.6; margin-bottom: 1rem; font-weight: 500;
}

.options-grid { display: flex; flex-direction: column; gap: .5rem; }
.option-row {
    display: flex; align-items: flex-start; gap: .65rem;
    padding: .5rem .75rem; border-radius: 8px;
    border: 1px solid transparent; font-size: .85rem;
    color: var(--muted); line-height: 1.5;
}
.option-row.opt-correct        { background: #0d2818; border-color: #238636; color: var(--green); }
.option-row.opt-selected-wrong { background: #2a0e0e; border-color: #6e2323; color: var(--red); }
.option-row.opt-default        { background: var(--surface2); }
.opt-key  { font-family: var(--mono); font-size: .78rem; font-weight: 700; min-width: 22px; padding-top: .05rem; }
.opt-text { flex: 1; }
.opt-icon { margin-left: auto; font-size: .85rem; padding-top: .05rem; }

.q-answer-foot {
    margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--border);
    font-size: .82rem; color: var(--muted); line-height: 1.55;
}
.q-foot-your-block { font-family: var(--mono); font-size: .78rem; color: var(--muted); }
.q-foot-your-block .q-foot-qnum {
    display: block; font-weight: 700; color: var(--text); margin-bottom: .4rem;
    font-family: var(--sans); font-size: .8rem;
}
.q-foot-your-block .q-foot-line { margin: 0 0 .3rem; }
.q-foot-your-block .q-foot-line:last-of-type { margin-bottom: 0; }
.q-foot-your-block .q-foot-right-label { color: var(--muted); margin-right: .25rem; }

.empty-q { text-align: center; padding: 3rem 1rem; color: var(--muted); }
.empty-q i { font-size: 2rem; display: block; margin-bottom: .6rem; color: var(--border); }

@media (max-width: 600px) {
    .page-shell { padding: 1.25rem .75rem 4rem; }
    .score-big .val { font-size: 1.6rem; }
    .grade-big { font-size: 1.5rem; }
    .result-banner { flex-direction: column; }
    .rb-right { width: 100%; justify-content: flex-start; }
}
</style>

<div class="page-shell">

    <?php if (isset($_GET['submitted'])): ?>
    <div class="flash-msg" role="status">
        <i class="bi bi-check-circle-fill"></i>
        <span>Exam submitted successfully. Your results are below.</span>
    </div>
    <?php endif; ?>

    <?php if (isset($_GET['info']) && $_GET['info'] === 'already_done'): ?>
    <div class="flash-msg" role="status">
        <i class="bi bi-info-circle-fill"></i>
        <span>You have already completed this exam. Here is your result.</span>
    </div>
    <?php endif; ?>

    <a href="my_results.php" class="back-link">
        <i class="bi bi-arrow-left"></i> Back to My Results
    </a>

    <div class="page-header">
        <h1>
            <i class="bi bi-file-earmark-text" style="color:var(--accent);margin-right:.4rem"></i>
            <?= htmlspecialchars($attempt['exam_title']) ?>
        </h1>
        <div class="meta">
            <i class="bi bi-book"></i> <?= htmlspecialchars($attempt['course_name']) ?>
            <span>&bull;</span>
            <i class="bi bi-calendar3"></i> <?= date('d M Y', strtotime($attempt['exam_date'])) ?>
            <span>&bull;</span>
            <i class="bi bi-clock"></i> Submitted: <?= date('d M Y, H:i', strtotime($attempt['end_time'])) ?>
        </div>
    </div>

    <div class="result-banner">
        <div class="rb-left">
            <h2>Your Result</h2>
            <div class="sub"><?= htmlspecialchars($attempt['course_name']) ?> &bull; <?= htmlspecialchars($attempt['exam_title']) ?></div>
            <a class="detail-link" href="view_result_detail.php?attempt_id=<?= (int)$attempt_id ?>">
                <i class="bi bi-layout-text-sidebar-reverse"></i> Open full review layout
            </a>
        </div>
        <div class="rb-right">
            <div class="score-big">
                <span class="val" style="color:<?= htmlspecialchars($grade_clr) ?>"><?= number_format($score, 1) ?>%</span>
                <span class="lbl">Score</span>
            </div>
            <div class="grade-big" style="color:<?= htmlspecialchars($grade_clr) ?>;border-color:<?= htmlspecialchars($grade_clr) ?>33">
                <?= htmlspecialchars($grade) ?>
            </div>
            <span class="remark-pill" style="color:<?= htmlspecialchars($grade_clr) ?>;border-color:<?= htmlspecialchars($grade_clr) ?>44">
                <?= htmlspecialchars($remark) ?>
            </span>
        </div>
    </div>

    <div class="stat-grid">
        <div class="stat-card sc-correct">
            <span class="s-label">Correct</span>
            <span class="s-val"><?= $correct ?></span>
        </div>
        <div class="stat-card sc-wrong">
            <span class="s-label">Wrong</span>
            <span class="s-val"><?= $wrong ?></span>
        </div>
        <div class="stat-card sc-skip">
            <span class="s-label">Skipped</span>
            <span class="s-val"><?= $skipped ?></span>
        </div>
        <div class="stat-card sc-time">
            <span class="s-label">Time Spent</span>
            <span class="s-val"><?= htmlspecialchars($time_spent_fmt) ?></span>
        </div>
        <div class="stat-card">
            <span class="s-label">Result</span>
            <span class="s-val" style="color:<?= $score >= 50 ? 'var(--green)' : 'var(--red)' ?>">
                <?= $score >= 50 ? 'Pass' : 'Fail' ?>
            </span>
        </div>
        <div class="stat-card">
            <span class="s-label">Total Questions</span>
            <span class="s-val" style="color:var(--muted)"><?= $total_q ?></span>
        </div>
    </div>

    <?php if ($total_q > 0):
        $r_val  = 40;
        $cx = 56;
        $cy = 56;
        $stroke = 14;
        $circ   = 2 * M_PI * $r_val;
        $pct_c  = $total_q ? ($correct / $total_q) : 0;
        $pct_w  = $total_q ? ($wrong   / $total_q) : 0;
        $pct_s  = $total_q ? ($skipped / $total_q) : 0;
        $dash_c = round($pct_c * $circ, 2);
        $dash_w = round($pct_w * $circ, 2);
        $dash_s = round($pct_s * $circ, 2);
    ?>
    <div class="donut-wrap">
        <h3><i class="bi bi-pie-chart-fill" style="color:var(--accent);margin-right:.4rem"></i>Answer Breakdown</h3>
        <svg class="donut-svg" width="112" height="112" viewBox="0 0 112 112" aria-hidden="true">
            <circle cx="<?= $cx ?>" cy="<?= $cy ?>" r="<?= $r_val ?>"
                    fill="none" stroke="#30363d" stroke-width="<?= $stroke ?>"/>
            <?php if ($pct_c > 0): ?>
            <circle cx="<?= $cx ?>" cy="<?= $cy ?>" r="<?= $r_val ?>"
                    fill="none" stroke="#3fb950" stroke-width="<?= $stroke ?>"
                    stroke-dasharray="<?= $dash_c ?> <?= $circ ?>"
                    stroke-dashoffset="<?= round($circ * 0.25, 2) ?>"
                    transform="rotate(-90 <?= $cx ?> <?= $cy ?>)"/>
            <?php endif; ?>
            <?php if ($pct_w > 0): ?>
            <circle cx="<?= $cx ?>" cy="<?= $cy ?>" r="<?= $r_val ?>"
                    fill="none" stroke="#f85149" stroke-width="<?= $stroke ?>"
                    stroke-dasharray="<?= $dash_w ?> <?= $circ ?>"
                    stroke-dashoffset="<?= round($circ * 0.25 - $dash_c, 2) ?>"
                    transform="rotate(-90 <?= $cx ?> <?= $cy ?>)"/>
            <?php endif; ?>
            <?php if ($pct_s > 0): ?>
            <circle cx="<?= $cx ?>" cy="<?= $cy ?>" r="<?= $r_val ?>"
                    fill="none" stroke="#8b949e" stroke-width="<?= $stroke ?>"
                    stroke-dasharray="<?= $dash_s ?> <?= $circ ?>"
                    stroke-dashoffset="<?= round($circ * 0.25 - $dash_c - $dash_w, 2) ?>"
                    transform="rotate(-90 <?= $cx ?> <?= $cy ?>)"/>
            <?php endif; ?>
            <text x="<?= $cx ?>" y="<?= $cy + 5 ?>"
                  text-anchor="middle" fill="<?= htmlspecialchars($grade_clr) ?>"
                  font-family="'DM Mono',monospace" font-size="14" font-weight="600">
                <?= number_format($score, 0) ?>%
            </text>
        </svg>
        <div class="donut-legend">
            <div class="legend-item">
                <span class="legend-dot" style="background:#3fb950"></span>
                Correct — <?= $correct ?> (<?= $total_q ? round($pct_c * 100) : 0 ?>%)
            </div>
            <div class="legend-item">
                <span class="legend-dot" style="background:#f85149"></span>
                Wrong — <?= $wrong ?> (<?= $total_q ? round($pct_w * 100) : 0 ?>%)
            </div>
            <div class="legend-item">
                <span class="legend-dot" style="background:#8b949e"></span>
                Skipped — <?= $skipped ?> (<?= $total_q ? round($pct_s * 100) : 0 ?>%)
            </div>
            <div class="legend-item" style="margin-top:.3rem;font-family:var(--mono);font-size:.77rem;">
                <i class="bi bi-stopwatch" style="color:var(--accent)"></i>
                Time: <?= htmlspecialchars($time_spent_fmt) ?> / <?= (int)$attempt['duration'] ?>min allowed
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="filter-bar">
        <button type="button" class="filter-btn active"    onclick="filterQ('all',this)">
            <i class="bi bi-list-ul"></i> All (<?= $total_q ?>)
        </button>
        <button type="button" class="filter-btn f-correct" onclick="filterQ('correct',this)">
            <i class="bi bi-check-lg"></i> Correct (<?= $correct ?>)
        </button>
        <button type="button" class="filter-btn f-wrong"   onclick="filterQ('wrong',this)">
            <i class="bi bi-x-lg"></i> Wrong (<?= $wrong ?>)
        </button>
        <button type="button" class="filter-btn f-skip"    onclick="filterQ('skipped',this)">
            <i class="bi bi-dash"></i> Skipped (<?= $skipped ?>)
        </button>
        <span class="q-count" id="qCount"><?= $total_q ?> question<?= $total_q !== 1 ? 's' : '' ?></span>
    </div>

    <div id="questionsContainer">
        <?php if (!empty($answers)):
            $qi = 0;
            foreach ($answers as $ans):
                $selected    = $ans['selected'];
                $correct_ans = $ans['correct_ans'];
                $is_correct  = $ans['is_correct'];
                $is_skipped  = $ans['is_skipped'];

                if ($is_skipped)     { $state = 'skipped'; $card_cls = 'q-skipped'; }
                elseif ($is_correct) { $state = 'correct'; $card_cls = 'q-correct'; }
                else                 { $state = 'wrong';   $card_cls = 'q-wrong';   }

                $options = [
                    'A' => $ans['option_a'] ?? '',
                    'B' => $ans['option_b'] ?? '',
                    'C' => $ans['option_c'] ?? '',
                    'D' => $ans['option_d'] ?? '',
                ];
                $qi++;
        ?>
        <div class="q-card <?= htmlspecialchars($card_cls) ?>" data-state="<?= htmlspecialchars($state) ?>">
            <div class="q-header">
                <span class="q-num">Question <?= $qi ?> of <?= $total_q ?></span>
            </div>

            <div class="q-text"><?= nl2br(htmlspecialchars($ans['question_text'])) ?></div>

            <div class="options-grid">
                <?php foreach ($options as $key => $text):
                    if ($text === '' || $text === null) continue;
                    $is_the_correct  = ($correct_ans !== null && $key === $correct_ans);
                    $is_the_selected = ($selected !== null && $key === $selected);

                    if ($is_the_correct) {
                        $cls  = 'opt-correct';
                        $icon = '<i class="bi bi-check-lg opt-icon" style="color:var(--green)"></i>';
                    } elseif ($is_the_selected && !$is_the_correct) {
                        $cls  = 'opt-selected-wrong';
                        $icon = '<i class="bi bi-x-lg opt-icon" style="color:var(--red)"></i>';
                    } else {
                        $cls  = 'opt-default';
                        $icon = '';
                    }
                ?>
                <div class="option-row <?= htmlspecialchars($cls) ?>">
                    <span class="opt-key"><?= htmlspecialchars($key) ?>.</span>
                    <span class="opt-text"><?= htmlspecialchars($text) ?></span>
                    <?= $icon ?>
                </div>
                <?php endforeach; ?>
            </div>

            <?php if (!$is_correct): ?>
            <div class="q-answer-foot">
                <?php if ($is_skipped): ?>
                <?php
                    $correct_opt_text_sk = trim((string)($options[$correct_ans] ?? ''));
                    $ca_disp = $correct_ans ?? '?';
                ?>
                <div class="q-foot-your-block">
                    <span class="q-foot-qnum">Question <?= (int)$qi ?></span>
                    <p class="q-foot-line">You did not answer this question.</p>
                    <p class="q-foot-line">
                        <span class="q-foot-right-label">Right option:</span>
                        <strong style="color:var(--green)"><?= htmlspecialchars((string)$ca_disp) ?>.</strong>
                        <?php if ($correct_opt_text_sk !== ''): ?>
                        <?= htmlspecialchars($correct_opt_text_sk) ?>
                        <?php endif; ?>
                    </p>
                </div>
                <?php else: ?>
                <?php
                    $correct_opt_text = trim((string)($options[$correct_ans] ?? ''));
                    $selected_opt_text = $selected !== null ? trim((string)($options[$selected] ?? '')) : '';
                    $ca_disp = $correct_ans ?? '?';
                    $sel_disp = $selected ?? '';
                ?>
                <div class="q-foot-your-block">
                    <span class="q-foot-qnum">Question <?= (int)$qi ?></span>
                    <p class="q-foot-line">
                        Your answer:
                        <strong style="color:var(--red)"><?= htmlspecialchars((string)$sel_disp) ?>.</strong>
                        <?php if ($selected_opt_text !== ''): ?>
                        <?= htmlspecialchars($selected_opt_text) ?>
                        <?php endif; ?>
                    </p>
                    <p class="q-foot-line">
                        <span class="q-foot-right-label">Right option:</span>
                        <strong style="color:var(--green)"><?= htmlspecialchars((string)$ca_disp) ?>.</strong>
                        <?= $correct_opt_text !== '' ? htmlspecialchars($correct_opt_text) : '—' ?>
                    </p>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach;
        else: ?>
        <div class="empty-q">
            <i class="bi bi-journal-x"></i>
            <p>No question detail available for this attempt.</p>
        </div>
        <?php endif; ?>
    </div>

</div><!-- /page-shell -->

<script>
function filterQ(state, btn) {
    document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    let visible = 0;
    document.querySelectorAll('.q-card').forEach(card => {
        const show = state === 'all' || card.dataset.state === state;
        card.style.display = show ? '' : 'none';
        if (show) visible++;
    });
    document.getElementById('qCount').textContent =
        visible + ' question' + (visible !== 1 ? 's' : '');
}
</script>

<?php include "../includes/footer.php"; ?>
