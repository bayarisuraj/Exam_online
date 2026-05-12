<?php
session_start();
date_default_timezone_set('Africa/Accra');
require_once "../config/db.php";

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit();
}

$student_id = (int)$_SESSION['user_id'];
$quiz_id    = (int)($_GET['id'] ?? 0);

if (!$quiz_id) {
    header("Location: quizzes.php");
    exit();
}

// ── Fetch Quiz Details ────────────────────────────────────────────
$qz = $conn->prepare("
    SELECT q.*, c.course_name, c.course_code
    FROM quizzes q
    JOIN courses c ON c.id = q.course_id
    JOIN enrollments ce ON ce.course_id = c.id
    WHERE q.id = ? AND ce.student_id = ? AND q.status = 'published'
    LIMIT 1
");
$qz->bind_param("ii", $quiz_id, $student_id);
$qz->execute();
$quiz = $qz->get_result()->fetch_assoc();

if (!$quiz) {
    die("Quiz not found or not available.");
}

// Check availability
$now = time();
$start = strtotime($quiz['available_from']);
$end   = strtotime($quiz['available_until']);

if ($now < $start) {
    die("This quiz is not yet available. It starts at " . $quiz['available_from']);
}
if ($now > $end) {
    die("This quiz has ended.");
}

// Check if already attempted
$att = $conn->prepare("SELECT id FROM quiz_attempts WHERE quiz_id = ? AND student_id = ? LIMIT 1");
$att->bind_param("ii", $quiz_id, $student_id);
$att->execute();
if ($att->get_result()->fetch_assoc()) {
    die("You have already attempted this quiz.");
}

// ── Fetch Questions ───────────────────────────────────────────────
$qs = $conn->prepare("
    SELECT q.*, qq.marks AS quiz_marks
    FROM questions q
    JOIN quiz_questions qq ON qq.question_id = q.id
    WHERE qq.quiz_id = ?
    ORDER BY q.id ASC
");
$qs->bind_param("i", $quiz_id);
$qs->execute();
$questions = $qs->get_result()->fetch_all(MYSQLI_ASSOC);

if (empty($questions)) {
    die("This quiz has no questions yet.");
}

include "_layout.php";
?>

<style>
.quiz-container { max-width: 850px; margin: 2rem auto; padding: 0 1rem; font-family: 'Inter', sans-serif; }
.qz-header { background: #1a2e35; color: #fff; padding: 1.5rem; border-radius: 12px; margin-bottom: 2rem; position: relative; }
.qz-timer { position: absolute; top: 1.5rem; right: 1.5rem; background: rgba(255,255,255,0.1); padding: .5rem 1rem; border-radius: 8px; font-family: 'DM Mono', monospace; font-weight: 700; font-size: 1.2rem; }

.q-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1.5rem; margin-bottom: 1.5rem; box-shadow: 0 2px 8px rgba(0,0,0,0.04); }
.q-text { font-size: 1.05rem; font-weight: 600; color: #1e293b; margin-bottom: 1.2rem; }
.opt-label { display: flex; align-items: center; gap: .75rem; padding: .75rem 1rem; border: 1.5px solid #f1f5f9; border-radius: 9px; margin-bottom: .6rem; cursor: pointer; transition: .15s; }
.opt-label:hover { background: #f8fafc; border-color: #cbd5e1; }
.opt-label input { width: 18px; height: 18px; }
.opt-label input:checked + .opt-text { font-weight: 700; color: #3d8b8d; }

.submit-btn { width: 100%; padding: 1rem; background: #3d8b8d; color: #fff; border: none; border-radius: 12px; font-size: 1rem; font-weight: 700; cursor: pointer; transition: .2s; margin-top: 1rem; }
.submit-btn:hover { background: #2d6e70; }
</style>

<div class="quiz-container">

    <div class="qz-header">
        <h1 style="font-size: 1.4rem; margin: 0;"><?= htmlspecialchars($quiz['title']) ?></h1>
        <p style="font-size: .85rem; opacity: .8; margin: .5rem 0 0;"><?= htmlspecialchars($quiz['course_code']) ?> — <?= htmlspecialchars($quiz['course_name']) ?></p>
        
        <div class="qz-timer" id="timer">--:--</div>
    </div>

    <form id="quizForm" action="submit_quiz.php" method="POST">
        <input type="hidden" name="quiz_id" value="<?= $quiz_id ?>">

        <?php foreach ($questions as $index => $q): ?>
            <div class="q-card">
                <div class="q-text">
                    <span style="color: #3d8b8d; margin-right: .5rem;">Q<?= $index + 1 ?>.</span>
                    <?= htmlspecialchars($q['question_text']) ?>
                    <span style="float: right; font-size: .8rem; color: #64748b;">(<?= $q['quiz_marks'] ?> marks)</span>
                </div>

                <?php if ($q['question_type'] === 'mcq' || $q['question_type'] === 'truefalse'): ?>
                    <?php 
                    $options = [];
                    if ($q['question_type'] === 'mcq') {
                        $options = [
                            'a' => $q['option_a'],
                            'b' => $q['option_b'],
                            'c' => $q['option_c'],
                            'd' => $q['option_d']
                        ];
                    } else {
                        $options = ['true' => 'True', 'false' => 'False'];
                    }
                    ?>
                    
                    <?php foreach ($options as $key => $val): ?>
                        <?php if (empty($val) && $q['question_type'] === 'mcq') continue; ?>
                        <label class="opt-label">
                            <input type="radio" name="q_<?= $q['id'] ?>" value="<?= $key ?>" required>
                            <span class="opt-text"><?= htmlspecialchars($val) ?></span>
                        </label>
                    <?php endforeach; ?>

                <?php else: ?>
                    <textarea name="q_<?= $q['id'] ?>" class="form-control" rows="4" placeholder="Enter your answer here..." required></textarea>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <button type="submit" class="submit-btn" id="submitBtn">
            Submit Quiz
        </button>
    </form>

</div>

<script>
// Timer Logic
let timeLeft = <?= $quiz['duration_minutes'] * 60 ?>;
const timerDisplay = document.getElementById('timer');
const form = document.getElementById('quizForm');

function updateTimer() {
    const minutes = Math.floor(timeLeft / 60);
    const seconds = timeLeft % 60;
    timerDisplay.textContent = String(minutes).padStart(2, '0') + ':' + String(seconds).padStart(2, '0');
    
    if (timeLeft <= 0) {
        clearInterval(timerInterval);
        alert('Time is up! Your quiz will be submitted automatically.');
        form.submit();
    }
    
    if (timeLeft <= 60) {
        timerDisplay.style.color = '#ef4444';
        timerDisplay.style.animation = 'pulse 1s infinite alternate';
    }
    
    timeLeft--;
}

const timerInterval = setInterval(updateTimer, 1000);
updateTimer();

// Prevent accidental navigation
window.onbeforeunload = function() {
    return "Are you sure you want to leave? Your progress will be lost.";
};

form.onsubmit = function() {
    window.onbeforeunload = null;
    document.getElementById('submitBtn').disabled = true;
    document.getElementById('submitBtn').textContent = 'Submitting...';
};
</script>

<?php include "../includes/footer.php"; ?>
