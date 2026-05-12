<?php
session_start();
date_default_timezone_set('Africa/Accra');
require_once "../config/db.php";

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit();
}

$student_id = (int)($_SESSION['user_id'] ?? 0);
$exam_id    = (int)($_GET['exam_id'] ?? 0);

if (!$student_id) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit();
}

if (!$exam_id) {
    header("Location: available_exams.php");
    exit();
}

$stmt = $conn->prepare("
    SELECT
        e.id,
        e.title,
        e.duration,
        e.total_marks,
        e.exam_date,
        e.status,
        c.course_name
    FROM exams e
    JOIN courses c ON c.id = e.course_id
    JOIN course_enrollments ce ON ce.course_id = c.id AND ce.student_id = ?
    WHERE e.id = ?
      AND e.status = 'published'
    LIMIT 1
");
$stmt->bind_param("ii", $student_id, $exam_id);
$stmt->execute();
$exam = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$exam) {
    include "../includes/header.php";
    ?>
    <style>
    @import url('https://fonts.googleapis.com/css2?family=Sora:wght@600;700&family=DM+Sans:wght@400;500;600&display=swap');
    :root { --bg:#0d1117; --surface:#161b22; --border:#30363d; --text:#e6edf3; --muted:#8b949e; --accent:#58a6ff; --red:#f85149; --radius:12px; --sans:'DM Sans',sans-serif; --serif:'Sora',sans-serif; }
    .vq-shell { max-width: 720px; margin: 0 auto; padding: 2.5rem 1.25rem 4rem; font-family: var(--sans); color: var(--text); }
    .vq-error { background: var(--surface); border: 1px solid var(--border); border-left: 3px solid var(--red); border-radius: var(--radius); padding: 1.25rem 1.4rem; }
    .vq-error h1 { font-family: var(--serif); font-size: 1.15rem; margin-bottom: .5rem; }
    .vq-error p { color: var(--muted); font-size: .88rem; margin-bottom: 1rem; line-height: 1.5; }
    .vq-back { display: inline-flex; align-items: center; gap: .35rem; color: var(--accent); text-decoration: none; font-size: .85rem; font-weight: 600; }
    .vq-back:hover { text-decoration: underline; }
    </style>
    <div class="vq-shell">
        <div class="vq-error">
            <h1>Exam unavailable</h1>
            <p>This exam was not found, is not published, or you are not enrolled in its course.</p>
            <a class="vq-back" href="available_exams.php"><i class="bi bi-arrow-left"></i> Back to exams</a>
        </div>
    </div>
    <?php
    include "../includes/footer.php";
    exit();
}

$stmt = $conn->prepare("
    SELECT q.id, q.question_text, q.option_a, q.option_b, q.option_c, q.option_d
    FROM questions q
    JOIN exam_questions eq ON eq.question_id = q.id AND eq.exam_id = ?
    ORDER BY q.id ASC
");
$stmt->bind_param("i", $exam_id);
$stmt->execute();
$questions_res = $stmt->get_result();
$questions = [];
while ($row = $questions_res->fetch_assoc()) {
    $questions[] = $row;
}
$stmt->close();

$q_count = count($questions);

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
    --radius:   12px;
    --sans:     'DM Sans', sans-serif;
    --serif:    'Sora', sans-serif;
    --mono:     'DM Mono', monospace;
}

*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { background: var(--bg); color: var(--text); font-family: var(--sans); min-height: 100vh; }

.vq-shell { max-width: 800px; margin: 0 auto; padding: 2.5rem 1.25rem 5rem; }

.vq-back {
    display: inline-flex; align-items: center; gap: .35rem;
    font-size: .82rem; color: var(--muted); text-decoration: none;
    margin-bottom: 1.5rem; transition: color .18s;
}
.vq-back:hover { color: var(--accent); }

.vq-header { margin-bottom: 1.5rem; }
.vq-header h1 {
    font-family: var(--serif); font-size: 1.45rem; font-weight: 700;
    line-height: 1.25; margin-bottom: .4rem;
}
.vq-header .meta {
    font-size: .82rem; color: var(--muted);
    display: flex; flex-wrap: wrap; gap: .5rem; align-items: center;
}

.vq-meta-card {
    background: var(--surface); border: 1px solid var(--border);
    border-radius: var(--radius); padding: 1.1rem 1.35rem;
    margin-bottom: 1.75rem;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 1rem; align-items: center;
}
.vq-meta-item { text-align: center; }
.vq-meta-item .lbl {
    display: block; font-size: .68rem; text-transform: uppercase;
    letter-spacing: .08em; font-weight: 700; color: var(--muted); margin-bottom: .25rem;
}
.vq-meta-item .val { font-family: var(--mono); font-size: 1.2rem; font-weight: 600; color: var(--text); }
.vq-badge-wrap { grid-column: 1 / -1; text-align: center; padding-top: .35rem; border-top: 1px solid var(--border); }
.vq-badge {
    display: inline-flex; align-items: center; gap: .35rem;
    padding: .25rem .7rem; border-radius: 20px;
    font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em;
}
.vq-badge.published { background: #0d2818; color: var(--green); border: 1px solid #238636; }

.vq-qcard {
    background: var(--surface); border: 1px solid var(--border);
    border-radius: var(--radius); margin-bottom: 1rem; overflow: hidden;
    border-left: 3px solid var(--accent);
    transition: border-color .15s, box-shadow .2s;
}
.vq-qcard:hover { box-shadow: 0 8px 24px rgba(0,0,0,.25); border-left-color: #79b8ff; }

.vq-qhead {
    padding: .75rem 1.15rem; background: var(--surface2);
    border-bottom: 1px solid var(--border);
    font-family: var(--mono); font-size: .74rem; font-weight: 600;
    color: var(--accent); text-transform: uppercase; letter-spacing: .06em;
}

.vq-qbody { padding: 1.15rem 1.25rem 1.25rem; }
.vq-qtext {
    font-size: .95rem; line-height: 1.6; font-weight: 500;
    margin-bottom: 1rem; color: var(--text);
}

.vq-options { display: flex; flex-direction: column; gap: .45rem; }
.vq-opt {
    display: flex; align-items: flex-start; gap: .65rem;
    padding: .55rem .75rem; border-radius: 8px;
    background: var(--surface2); border: 1px solid transparent;
    font-size: .86rem; color: var(--muted); line-height: 1.45;
}
.vq-opt-key {
    font-family: var(--mono); font-weight: 700; font-size: .78rem;
    color: var(--accent); min-width: 22px; flex-shrink: 0;
}

.vq-empty {
    text-align: center; padding: 2.5rem 1.25rem;
    background: var(--surface); border: 1px dashed var(--border);
    border-radius: var(--radius); color: var(--muted); font-size: .9rem;
}
.vq-empty i { font-size: 2rem; display: block; margin-bottom: .65rem; color: var(--border); }

.vq-cta {
    margin-top: 2rem; text-align: center;
}
.vq-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: .5rem;
    padding: .75rem 1.75rem; border-radius: 10px; border: none;
    background: var(--green); color: #fff;
    font-family: var(--sans); font-size: .92rem; font-weight: 700;
    text-decoration: none; cursor: pointer;
    transition: filter .18s, transform .15s;
    box-shadow: 0 2px 12px rgba(63, 185, 80, .25);
}
.vq-btn:hover { filter: brightness(1.08); transform: translateY(-1px); color: #fff; }
.vq-btn:active { transform: scale(.98); }
.vq-btn i { font-size: 1.05rem; }

@media (max-width: 600px) {
    .vq-shell { padding: 1.25rem .85rem 4rem; }
    .vq-header h1 { font-size: 1.25rem; }
}
</style>

<div class="vq-shell">

    <a href="available_exams.php" class="vq-back">
        <i class="bi bi-arrow-left"></i> Back to exams
    </a>

    <header class="vq-header">
        <h1>
            <i class="bi bi-journal-text" style="color:var(--accent);margin-right:.35rem"></i>
            <?= htmlspecialchars($exam['title']) ?>
        </h1>
        <div class="meta">
            <i class="bi bi-book"></i> <?= htmlspecialchars($exam['course_name']) ?>
            <?php if (!empty($exam['exam_date'])): ?>
            <span>&bull;</span>
            <i class="bi bi-calendar3"></i> <?= date('d M Y', strtotime($exam['exam_date'])) ?>
            <?php endif; ?>
            <span>&bull;</span>
            <i class="bi bi-list-ol"></i> <?= $q_count ?> question<?= $q_count !== 1 ? 's' : '' ?>
        </div>
    </header>

    <div class="vq-meta-card">
        <div class="vq-meta-item">
            <span class="lbl">Total marks</span>
            <span class="val"><?= (int)$exam['total_marks'] ?></span>
        </div>
        <div class="vq-meta-item">
            <span class="lbl">Duration</span>
            <span class="val"><?= (int)$exam['duration'] ?> min</span>
        </div>
        <div class="vq-badge-wrap">
            <span class="vq-badge published"><i class="bi bi-check-circle-fill"></i> Published</span>
        </div>
    </div>

    <?php if ($q_count > 0): ?>
        <?php $i = 1; foreach ($questions as $q): ?>
        <article class="vq-qcard">
            <div class="vq-qhead">Question <?= $i++ ?></div>
            <div class="vq-qbody">
                <p class="vq-qtext"><?= nl2br(htmlspecialchars($q['question_text'])) ?></p>
                <div class="vq-options">
                    <?php
                    foreach (['A' => 'option_a', 'B' => 'option_b', 'C' => 'option_c', 'D' => 'option_d'] as $letter => $col):
                        $txt = trim((string)($q[$col] ?? ''));
                        if ($txt === '') continue;
                    ?>
                    <div class="vq-opt">
                        <span class="vq-opt-key"><?= $letter ?>.</span>
                        <span><?= htmlspecialchars($txt) ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </article>
        <?php endforeach; ?>

        <div class="vq-cta">
            <a href="take_exams.php?exam_id=<?= (int)$exam['id'] ?>" class="vq-btn">
                <i class="bi bi-pencil-square"></i> Start exam
            </a>
        </div>
    <?php else: ?>
        <div class="vq-empty">
            <i class="bi bi-inbox"></i>
            <p>No questions are linked to this exam yet.</p>
        </div>
    <?php endif; ?>

</div>

<?php include "../includes/footer.php"; ?>
