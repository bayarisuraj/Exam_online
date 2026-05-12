<?php
session_start();
date_default_timezone_set('Africa/Accra');
require_once "../config/db.php";

// ── Auth guard ────────────────────────────────────────────────────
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

// ── Only accept POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: available_exams.php");
    exit();
}

$exam_id = (int)($_POST['exam_id'] ?? 0);
if (!$exam_id) {
    header("Location: available_exams.php");
    exit();
}

// ── Prevent double submission ─────────────────────────────────────
$stmt = $conn->prepare("
    SELECT id FROM exam_attempts
    WHERE exam_id = ? AND student_id = ? AND status = 'completed'
    LIMIT 1
");
$stmt->bind_param("ii", $exam_id, $student_id);
$stmt->execute();
$existing = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($existing) {
    header("Location: my_results.php?msg=already_submitted");
    exit();
}

// ── Verify exam is published and student is enrolled ──────────────
$stmt = $conn->prepare("
    SELECT e.id, e.duration, e.total_marks
    FROM exams e
    JOIN courses c ON c.id = e.course_id
    JOIN course_enrollments ce ON ce.course_id = c.id
    WHERE e.id          = ?
      AND ce.student_id = ?
      AND e.status      = 'published'
    LIMIT 1
");
$stmt->bind_param("ii", $exam_id, $student_id);
$stmt->execute();
$exam = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$exam) {
    header("Location: available_exams.php?error=not_found");
    exit();
}

// ── Fetch all questions for this exam ─────────────────────────────
$stmt = $conn->prepare("
    SELECT q.id AS question_id, q.correct_option
    FROM questions q
    JOIN exam_questions eq ON eq.question_id = q.id
    WHERE eq.exam_id = ?
    ORDER BY q.id ASC
");
$stmt->bind_param("i", $exam_id);
$stmt->execute();
$questions_raw = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$total_questions = count($questions_raw);
if ($total_questions === 0) {
    header("Location: available_exams.php?error=no_questions");
    exit();
}

// ── Parse submitted answers ───────────────────────────────────────
// take_exams.php radio value: "letter~questionId"  e.g. "b~42"
// $_POST['answers'][42] = "b~42"
$submitted_answers = $_POST['answers'] ?? [];

// ── Score the exam ────────────────────────────────────────────────
$correct_count = 0;
$wrong_count   = 0;
$skipped_count = 0;

$letter_to_int = [
    'a' => 1, 'b' => 2, 'c' => 3, 'd' => 4,
    'A' => 1, 'B' => 2, 'C' => 3, 'D' => 4,
];

$answer_records = [];

foreach ($questions_raw as $q) {
    $qid            = (int)$q['question_id'];
    $correct_letter = strtolower(trim($q['correct_option']));
    $raw_answer     = $submitted_answers[$qid] ?? null;

    if ($raw_answer === null || $raw_answer === '') {
        $skipped_count++;
        $selected_int = 0;
    } else {
        // Strip "~qid" suffix: "b~42" → "b"
        $letter = strtolower(trim(explode('~', $raw_answer)[0]));

        if (!in_array($letter, ['a','b','c','d'], true)) {
            $skipped_count++;
            $selected_int = 0;
        } else {
            $selected_int = $letter_to_int[$letter];
            if ($letter === $correct_letter) {
                $correct_count++;
            } else {
                $wrong_count++;
            }
        }
    }

    $answer_records[] = [
        'question_id'  => $qid,
        'selected_int' => $selected_int,
    ];
}

// ── Calculate percentage score ────────────────────────────────────
$score_pct = $total_questions > 0
    ? round(($correct_count / $total_questions) * 100, 2)
    : 0.00;

// ── Timing ───────────────────────────────────────────────────────
$end_time = date('Y-m-d H:i:s');
if (!empty($_SESSION['exam_start'][$exam_id])) {
    $start_time = date('Y-m-d H:i:s', (int)$_SESSION['exam_start'][$exam_id]);
    unset($_SESSION['exam_start'][$exam_id]);
} else {
    $start_time = $end_time;
}

// ── Insert into exam_attempts ─────────────────────────────────────
// 9 placeholders → type string must have exactly 9 chars: i i s s d i i i i
$stmt = $conn->prepare("
    INSERT INTO exam_attempts
        (exam_id, student_id, start_time, end_time, score, status,
         total_questions, correct_answers, wrong_answers, skipped_answers)
    VALUES (?, ?, ?, ?, ?, 'completed', ?, ?, ?, ?)
");
$stmt->bind_param(
    "iissdiiii",
    $exam_id,
    $student_id,
    $start_time,
    $end_time,
    $score_pct,
    $total_questions,
    $correct_count,
    $wrong_count,
    $skipped_count
);

if (!$stmt->execute()) {
    error_log("submit_exam INSERT exam_attempts failed: " . $stmt->error);
    $stmt->close();
    header("Location: available_exams.php?error=submit_failed");
    exit();
}

$attempt_id = (int)$conn->insert_id;
$stmt->close();

// ── Insert answers into student_answers ──────────────────────────
// Columns: attempt_id, question_id, selected_option
// 0 = skipped, 1=A, 2=B, 3=C, 4=D
$stmt = $conn->prepare("
    INSERT INTO student_answers (attempt_id, question_id, selected_option)
    VALUES (?, ?, ?)
");

foreach ($answer_records as $rec) {
    $stmt->bind_param("iii", $attempt_id, $rec['question_id'], $rec['selected_int']);
    $stmt->execute();
}
$stmt->close();

// ── Done — redirect to results ────────────────────────────────────
header("Location: my_results.php?msg=submitted");
exit();