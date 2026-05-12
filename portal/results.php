<?php 
include "_layout.php"; 
require_once "../config/db.php";

$user_id = $_SESSION['user_id'];
?>

<style>
:root {
    --teal:#3d8b8d;
    --teal-dark:#2d6e70;
    --teal-pale:#eaf5f5;
    --border:#c0dfe0;
}

.page-title {
    font-size: 1.4rem;
    font-weight: 700;
    margin: 1.5rem 0 1rem;
    color: #1a2e35;
}

/* GRID */
.results-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 1rem;
    margin-bottom: 2rem;
}

/* CARD */
.result-card {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 1.2rem;
    box-shadow: 0 3px 10px rgba(0,0,0,0.05);
    transition: 0.2s ease;
}

.result-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 6px 18px rgba(0,0,0,0.08);
}

/* HEADER */
.course {
    font-size: .85rem;
    font-weight: 700;
    color: var(--teal-dark);
    margin-bottom: .4rem;
    text-transform: uppercase;
    letter-spacing: .02em;
}

.item-title {
    font-weight: 600;
    color: #1e293b;
    margin-bottom: .75rem;
    font-size: 1rem;
}

/* SCORE BADGE */
.score {
    display: inline-flex;
    align-items: center;
    gap: .5rem;
    padding: .35rem .8rem;
    border-radius: 20px;
    font-weight: 700;
    font-size: .85rem;
    background: var(--teal-pale);
    color: var(--teal);
}

/* STATUS */
.status {
    margin-top: .75rem;
    font-size: .8rem;
    color: #64748b;
}

.pass { color: #10b981; font-weight: 700; }
.fail { color: #ef4444; font-weight: 700; }

/* EMPTY */
.empty {
    padding: 2.5rem;
    text-align: center;
    color: #94a3b8;
    background: #fff;
    border-radius: 12px;
    border: 1px dashed var(--border);
    grid-column: 1 / -1;
}
</style>

<?php if (isset($_GET['msg'])): ?>
    <div style="padding: 1rem; background: #ecfdf5; color: #065f46; border-radius: 12px; margin-bottom: 1.5rem; font-weight: 600;">
        <?= htmlspecialchars($_GET['msg']) ?>
    </div>
<?php endif; ?>

<!-- ── QUIZ RESULTS ── -->
<div class="page-title">🧪 Quiz Results</div>
<div class="results-grid">
<?php
$qz_query = $conn->prepare("
    SELECT qa.*, q.title, c.course_name, c.course_code
    FROM quiz_attempts qa
    JOIN quizzes q ON q.id = qa.quiz_id
    JOIN courses c ON c.id = q.course_id
    WHERE qa.student_id = ?
    ORDER BY qa.attempted_at DESC
");
$qz_query->bind_param("i", $user_id);
$qz_query->execute();
$qz_res = $qz_query->get_result();

if ($qz_res->num_rows == 0): ?>
    <div class="empty">No quiz attempts found.</div>
<?php else: ?>
    <?php while ($r = $qz_res->fetch_assoc()): 
        $pct = ($r['total_marks'] > 0) ? ($r['score'] / $r['total_marks'] * 100) : 0;
        $status = $pct >= 50 ? "PASS" : "FAIL";
    ?>
        <div class="result-card">
            <div class="course"><?= htmlspecialchars($r['course_code']) ?></div>
            <div class="item-title"><?= htmlspecialchars($r['title']) ?></div>
            <div class="score">
                Score: <?= number_format($r['score'], 1) ?> / <?= $r['total_marks'] ?>
                <small style="opacity:.7;">(<?= round($pct) ?>%)</small>
            </div>
            <div class="status">
                Status: <span class="<?= $status == 'PASS' ? 'pass' : 'fail' ?>"><?= $status ?></span>
                <span style="float:right; opacity:.6;"><?= date('d M Y', strtotime($r['attempted_at'])) ?></span>
            </div>
        </div>
    <?php endwhile; ?>
<?php endif; ?>
</div>

<!-- ── EXAM RESULTS ── -->
<div class="page-title">📊 Exam Results</div>
<div class="results-grid">
<?php
// Note: using 'results' table if it exists, otherwise fall back to exam_attempts
$ex_query = $conn->prepare("
    SELECT r.*, c.course_name, c.course_code
    FROM results r
    LEFT JOIN exams e ON e.id = r.exam_id
    LEFT JOIN courses c ON c.id = e.course_id
    WHERE r.student_id = ?
    ORDER BY r.id DESC
");
$ex_query->bind_param("i", $user_id);
$ex_query->execute();
$ex_res = $ex_query->get_result();

if ($ex_res->num_rows == 0): ?>
    <div class="empty">No exam results available yet.</div>
<?php else: ?>
    <?php while ($r = $ex_res->fetch_assoc()): 
        $score = (int)$r['score'];
        $status = $score >= 50 ? "PASS" : "FAIL";
    ?>
        <div class="result-card">
            <div class="course"><?= htmlspecialchars($r['course_code'] ?? 'EXAM') ?></div>
            <div class="item-title"><?= htmlspecialchars($r['course_name'] ?? 'Final Exam') ?></div>
            <div class="score">Score: <?= $score ?>%</div>
            <div class="status">
                Status: <span class="<?= $status == 'PASS' ? 'pass' : 'fail' ?>"><?= $status ?></span>
            </div>
        </div>
    <?php endwhile; ?>
<?php endif; ?>
</div>

<?php include "../includes/footer.php"; ?>
