<?php
session_start();
require_once "../config/db.php";

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'lecturer') {
    header("Location: ../auth/login.php");
    exit();
}

$lecturer_id = (int)$_SESSION['user_id'];
$quiz_id     = (int)($_GET['quiz_id'] ?? 0);

if (!$quiz_id) {
    header("Location: quizzes.php");
    exit();
}

// ── Verify Quiz ownership ─────────────────────────────────────────
$qz = $conn->prepare("SELECT q.*, c.course_name FROM quizzes q JOIN courses c ON c.id = q.course_id WHERE q.id = ? AND q.lecturer_id = ?");
$qz->bind_param("ii", $quiz_id, $lecturer_id);
$qz->execute();
$quiz = $qz->get_result()->fetch_assoc();

if (!$quiz) {
    die("Quiz not found.");
}

$msg = '';

// ── Handle Actions ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Add New Question
    if ($action === 'add_new') {
        $text    = trim($_POST['question_text']);
        $type    = $_POST['question_type'];
        $optA    = $_POST['option_a'];
        $optB    = $_POST['option_b'];
        $optC    = $_POST['option_c'];
        $optD    = $_POST['option_d'];
        $correct = $_POST['correct_option'];
        $marks   = (float)$_POST['marks'];

        $ins = $conn->prepare("INSERT INTO questions (course_id, question_text, question_type, option_a, option_b, option_c, option_d, correct_option, marks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $ins->bind_param("isssssssd", $quiz['course_id'], $text, $type, $optA, $optB, $optC, $optD, $correct, $marks);
        if ($ins->execute()) {
            $qid = $conn->insert_id;
            $lnk = $conn->prepare("INSERT INTO quiz_questions (quiz_id, question_id, marks) VALUES (?, ?, ?)");
            $lnk->bind_param("iid", $quiz_id, $qid, $marks);
            $lnk->execute();
            $msg = "Question added successfully.";
        }
    }

    // Link Existing Question
    if ($action === 'link_existing') {
        $qid   = (int)$_POST['question_id'];
        $marks = (float)$_POST['marks'];
        $lnk = $conn->prepare("INSERT IGNORE INTO quiz_questions (quiz_id, question_id, marks) VALUES (?, ?, ?)");
        $lnk->bind_param("iid", $quiz_id, $qid, $marks);
        $lnk->execute();
        $msg = "Question linked.";
    }

    // Remove Question
    if ($action === 'remove') {
        $qid = (int)$_POST['question_id'];
        $rem = $conn->prepare("DELETE FROM quiz_questions WHERE quiz_id = ? AND question_id = ?");
        $rem->bind_param("ii", $quiz_id, $qid);
        $rem->execute();
        $msg = "Question removed from quiz.";
    }
}

// ── Fetch Linked Questions ────────────────────────────────────────
$linked_qs = $conn->prepare("
    SELECT q.*, qq.marks AS quiz_marks
    FROM questions q
    JOIN quiz_questions qq ON qq.question_id = q.id
    WHERE qq.quiz_id = ?
");
$linked_qs->bind_param("i", $quiz_id);
$linked_qs->execute();
$questions = $linked_qs->get_result()->fetch_all(MYSQLI_ASSOC);

// ── Fetch Bank Questions (from same course) ───────────────────────
$bank_qs = $conn->prepare("
    SELECT * FROM questions 
    WHERE course_id = ? 
    AND id NOT IN (SELECT question_id FROM quiz_questions WHERE quiz_id = ?)
");
$bank_qs->bind_param("ii", $quiz['course_id'], $quiz_id);
$bank_qs->execute();
$bank = $bank_qs->get_result()->fetch_all(MYSQLI_ASSOC);

include "../includes/header.php";
?>

<style>
.container { max-width: 1100px; margin: 2rem auto; }
.card { background: #fff; border-radius: 12px; border: 1px solid #e2e8f0; margin-bottom: 1.5rem; }
.card-header { padding: 1rem 1.5rem; border-bottom: 1px solid #f1f5f9; display: flex; justify-content: space-between; align-items: center; }
.card-body { padding: 1.5rem; }
.btn-teal { background: #3d8b8d; color: #fff; border: none; padding: .5rem 1rem; border-radius: 8px; cursor: pointer; text-decoration: none; }
.btn-red { background: #ef4444; color: #fff; border: none; padding: .5rem 1rem; border-radius: 8px; cursor: pointer; }
.form-group { margin-bottom: 1rem; }
.form-group label { display: block; font-size: .85rem; font-weight: 700; margin-bottom: .4rem; color: #64748b; }
.form-control { width: 100%; border: 1px solid #e2e8f0; border-radius: 8px; padding: .6rem; }
</style>

<div class="container">
    
    <div style="margin-bottom: 1rem;">
        <a href="quizzes.php?course_id=<?= $quiz['course_id'] ?>" style="color: #3d8b8d; text-decoration: none; font-weight: 600;">&larr; Back to Quizzes</a>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 style="font-size: 1.2rem; margin: 0;">Manage Questions: <?= htmlspecialchars($quiz['title']) ?></h2>
            <div style="font-size: .85rem; color: #64748b;">Course: <?= htmlspecialchars($quiz['course_name']) ?></div>
        </div>
        <div class="card-body">
            
            <?php if ($msg): ?>
                <div style="padding: 1rem; background: #ecfdf5; color: #065f46; border-radius: 8px; margin-bottom: 1rem;"><?= $msg ?></div>
            <?php endif; ?>

            <h3 style="font-size: 1rem; margin-bottom: 1rem;">Linked Questions (<?= count($questions) ?>)</h3>
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="text-align: left; border-bottom: 2px solid #f1f5f9;">
                        <th style="padding: .75rem;">Question</th>
                        <th style="padding: .75rem;">Type</th>
                        <th style="padding: .75rem;">Marks</th>
                        <th style="padding: .75rem;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($questions as $q): ?>
                        <tr style="border-bottom: 1px solid #f1f5f9;">
                            <td style="padding: .75rem;"><?= htmlspecialchars($q['question_text']) ?></td>
                            <td style="padding: .75rem;"><?= strtoupper($q['question_type']) ?></td>
                            <td style="padding: .75rem; font-weight: 700;"><?= $q['quiz_marks'] ?></td>
                            <td style="padding: .75rem;">
                                <form method="POST" style="display:inline">
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="question_id" value="<?= $q['id'] ?>">
                                    <button type="submit" class="btn-red" style="padding: .3rem .6rem; font-size: .75rem;">Remove</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($questions)): ?>
                        <tr><td colspan="4" style="text-align: center; padding: 2rem; color: #94a3b8;">No questions linked yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem;">
        
        <!-- Add New -->
        <div class="card">
            <div class="card-header"><h3 style="font-size: 1rem; margin: 0;">Add New Question</h3></div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="action" value="add_new">
                    <div class="form-group">
                        <label>Question Text</label>
                        <textarea name="question_text" class="form-control" rows="3" required></textarea>
                    </div>
                    <div class="form-group">
                        <label>Type</label>
                        <select name="question_type" class="form-control" id="q_type" onchange="toggleMCQ()">
                            <option value="mcq">Multiple Choice</option>
                            <option value="truefalse">True / False</option>
                        </select>
                    </div>
                    <div id="mcq_options">
                        <div class="form-group">
                            <label>Option A</label>
                            <input type="text" name="option_a" class="form-control">
                        </div>
                        <div class="form-group">
                            <label>Option B</label>
                            <input type="text" name="option_b" class="form-control">
                        </div>
                        <div class="form-group">
                            <label>Option C</label>
                            <input type="text" name="option_c" class="form-control">
                        </div>
                        <div class="form-group">
                            <label>Option D</label>
                            <input type="text" name="option_d" class="form-control">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Correct Answer</label>
                        <input type="text" name="correct_option" class="form-control" placeholder="A, B, C, D or true/false" required>
                    </div>
                    <div class="form-group">
                        <label>Marks</label>
                        <input type="number" name="marks" class="form-control" step="0.5" value="1" required>
                    </div>
                    <button type="submit" class="btn-teal" style="width: 100%;">Add Question</button>
                </form>
            </div>
        </div>

        <!-- From Bank -->
        <div class="card">
            <div class="card-header"><h3 style="font-size: 1rem; margin: 0;">Import from Bank</h3></div>
            <div class="card-body">
                <p style="font-size: .8rem; color: #64748b; margin-bottom: 1rem;">Questions already existing for this course.</p>
                <div style="max-height: 400px; overflow-y: auto;">
                    <?php foreach ($bank as $bq): ?>
                        <div style="padding: .75rem; border: 1px solid #f1f5f9; border-radius: 8px; margin-bottom: .75rem;">
                            <div style="font-size: .85rem; margin-bottom: .5rem;"><?= htmlspecialchars($bq['question_text']) ?></div>
                            <form method="POST">
                                <input type="hidden" name="action" value="link_existing">
                                <input type="hidden" name="question_id" value="<?= $bq['id'] ?>">
                                <div style="display: flex; gap: .5rem; align-items: center;">
                                    <input type="number" name="marks" value="<?= $bq['marks'] ?>" step="0.5" class="form-control" style="width: 70px; padding: .3rem;">
                                    <button type="submit" class="btn-teal" style="padding: .3rem .75rem; font-size: .8rem;">Add to Quiz</button>
                                </div>
                            </form>
                        </div>
                    <?php endforeach; ?>
                    <?php if (empty($bank)): ?>
                        <div style="text-align: center; color: #94a3b8; padding: 2rem;">No additional questions in bank.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
function toggleMCQ() {
    const type = document.getElementById('q_type').value;
    document.getElementById('mcq_options').style.display = (type === 'mcq') ? 'block' : 'none';
}
</script>

<?php include "../includes/footer.php"; ?>
