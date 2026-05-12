<?php
session_start();
date_default_timezone_set('Africa/Accra');
require_once "../config/db.php";

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit();
}

$student_id = (int)$_SESSION['user_id'];
$asgn_id    = (int)($_GET['id'] ?? 0);

if (!$asgn_id) {
    header("Location: assignments.php");
    exit();
}

// ── Fetch Assignment Details ──────────────────────────────────────
$as = $conn->prepare("
    SELECT a.*, c.course_name, c.course_code
    FROM assignments a
    JOIN courses c ON c.id = a.course_id
    JOIN enrollments ce ON ce.course_id = c.id
    WHERE a.id = ? AND ce.student_id = ? AND a.status = 'published'
    LIMIT 1
");
$as->bind_param("ii", $asgn_id, $student_id);
$as->execute();
$assignment = $as->get_result()->fetch_assoc();

if (!$assignment) {
    die("Assignment not found or not available.");
}

// Check if already submitted
$sub = $conn->prepare("SELECT * FROM assignment_submissions WHERE assignment_id = ? AND student_id = ? LIMIT 1");
$sub->bind_param("ii", $asgn_id, $student_id);
$sub->execute();
$submission = $sub->get_result()->fetch_assoc();

include "_layout.php";
?>

<style>
.asgn-container { max-width: 800px; margin: 2rem auto; padding: 0 1rem; }
.asgn-card { background: #fff; border-radius: 12px; border: 1px solid #e2e8f0; padding: 2rem; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
.asgn-header { border-bottom: 1px solid #f1f5f9; padding-bottom: 1.5rem; margin-bottom: 1.5rem; }
.asgn-title { font-size: 1.5rem; font-weight: 800; color: #1e293b; margin: 0; }
.asgn-meta { display: flex; gap: 1.5rem; margin-top: .75rem; font-size: .85rem; color: #64748b; }

.asgn-instructions { line-height: 1.6; color: #334155; margin-bottom: 2rem; white-space: pre-wrap; }

.submission-box { background: #f8fafc; border: 2px dashed #cbd5e1; border-radius: 12px; padding: 2rem; text-align: center; }
.submission-done { background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; padding: 1.5rem; border-radius: 12px; }

.btn-submit { background: #3d8b8d; color: #fff; border: none; padding: .75rem 2rem; border-radius: 8px; font-weight: 700; cursor: pointer; transition: .2s; }
.btn-submit:hover { background: #2d6e70; }
</style>

<div class="asgn-container">
    <div class="asgn-card">
        <div class="asgn-header">
            <h1 class="asgn-title"><?= htmlspecialchars($assignment['title']) ?></h1>
            <div class="asgn-meta">
                <span><i class="fa-solid fa-book me-1"></i> <?= htmlspecialchars($assignment['course_code']) ?></span>
                <span><i class="fa-solid fa-clock me-1"></i> Due: <?= date('d M Y, H:i', strtotime($assignment['due_date'])) ?></span>
                <span><i class="fa-solid fa-star me-1"></i> <?= $assignment['total_marks'] ?> Marks</span>
            </div>
        </div>

        <div class="asgn-instructions">
            <?= htmlspecialchars($assignment['description']) ?>
        </div>

        <?php if ($submission): ?>
            <div class="submission-done">
                <h4 style="margin:0 0 .5rem;"><i class="fa-solid fa-circle-check"></i> Submitted</h4>
                <p style="font-size:.85rem; margin:0;">You submitted this assignment on <?= date('d M Y, H:i', strtotime($submission['submitted_at'])) ?>.</p>
                <?php if ($submission['marks_obtained'] !== null): ?>
                    <div style="margin-top:1rem; padding-top:1rem; border-top:1px solid #bbf7d0;">
                        <strong>Grade: <?= $submission['marks_obtained'] ?> / <?= $assignment['total_marks'] ?></strong>
                        <p style="margin:.25rem 0 0; font-size:.85rem;">Feedback: <?= htmlspecialchars($submission['feedback'] ?? 'No feedback provided.') ?></p>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="submission-box">
                <form id="submitForm" enctype="multipart/form-data">
                    <input type="hidden" name="assignment_id" value="<?= $asgn_id ?>">
                    
                    <div style="margin-bottom:1.5rem; text-align:left;">
                        <label style="display:block; font-size:.85rem; font-weight:700; margin-bottom:.5rem;">Your Response (optional)</label>
                        <textarea name="submission_text" class="form-control" rows="5" placeholder="Type your response here..."></textarea>
                    </div>

                    <div style="margin-bottom:1.5rem; text-align:left;">
                        <label style="display:block; font-size:.85rem; font-weight:700; margin-bottom:.5rem;">Upload File (max 10MB)</label>
                        <input type="file" name="file" class="form-control">
                        <small style="color:#64748b;">Allowed types: PDF, DOCX, ZIP, JPG, PNG</small>
                    </div>

                    <button type="submit" class="btn-submit" id="submitBtn">Submit Assignment</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
const form = document.getElementById('submitForm');
if (form) {
    form.onsubmit = async (e) => {
        e.preventDefault();
        const btn = document.getElementById('submitBtn');
        btn.disabled = true;
        btn.textContent = 'Submitting...';

        const formData = new FormData(form);
        try {
            const res = await fetch('../lecturer/ajax/submit_assignment.php', {
                method: 'POST',
                body: formData
            });
            const data = await res.json();
            if (data.success) {
                alert('Assignment submitted successfully!');
                location.reload();
            } else {
                alert(data.message || 'Submission failed.');
                btn.disabled = false;
                btn.textContent = 'Submit Assignment';
            }
        } catch (err) {
            alert('An error occurred. Please try again.');
            btn.disabled = false;
            btn.textContent = 'Submit Assignment';
        }
    };
}
</script>

<?php include "../includes/footer.php"; ?>
