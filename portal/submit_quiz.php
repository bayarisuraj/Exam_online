<?php
session_start();
date_default_timezone_set('Africa/Accra');
require_once "../config/db.php";

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../auth/login.php");
    exit();
}

$student_id = (int)$_SESSION['user_id'];
$quiz_id    = (int)$_POST['quiz_id'];

if (!$quiz_id) {
    header("Location: quizzes.php");
    exit();
}

// 1. Verify quiz exists and not already attempted
$att = $conn->prepare("SELECT id FROM quiz_attempts WHERE quiz_id = ? AND student_id = ? LIMIT 1");
$att->bind_param("ii", $quiz_id, $student_id);
$att->execute();
if ($att->get_result()->fetch_assoc()) {
    die("You have already attempted this quiz.");
}

// 2. Fetch questions and correct answers to calculate score
$qs = $conn->prepare("
    SELECT q.id, q.correct_option, qq.marks AS quiz_marks
    FROM questions q
    JOIN quiz_questions qq ON qq.question_id = q.id
    WHERE qq.quiz_id = ?
");
$qs->bind_param("i", $quiz_id);
$qs->execute();
$questions = $qs->get_result()->fetch_all(MYSQLI_ASSOC);

$total_score = 0;
$obtained_score = 0;

$answers = [];
foreach ($questions as $q) {
    $total_score += $q['quiz_marks'];
    $student_answer = $_POST['q_' . $q['id']] ?? '';
    $is_correct = (strtolower($student_answer) === strtolower($q['correct_option'])) ? 1 : 0;
    
    if ($is_correct) {
        $obtained_score += $q['quiz_marks'];
    }
    
    $answers[] = [
        'question_id' => $q['id'],
        'student_answer' => $student_answer,
        'is_correct' => $is_correct,
        'marks_earned' => $is_correct ? $q['quiz_marks'] : 0
    ];
}

// 3. Insert Attempt
$stmt = $conn->prepare("INSERT INTO quiz_attempts (quiz_id, student_id, score, total_marks, attempted_at) VALUES (?, ?, ?, ?, NOW())");
$stmt->bind_param("iidd", $quiz_id, $student_id, $obtained_score, $total_score);
$stmt->execute();
$attempt_id = $stmt->insert_id;
$stmt->close();

// 4. Insert Answers
$ans_stmt = $conn->prepare("INSERT INTO quiz_answers (attempt_id, question_id, student_answer, is_correct, marks_earned) VALUES (?, ?, ?, ?, ?)");
foreach ($answers as $a) {
    $ans_stmt->bind_param("iisid", $attempt_id, $a['question_id'], $a['student_answer'], $a['is_correct'], $a['marks_earned']);
    $ans_stmt->execute();
}
$ans_stmt->close();

// 5. Redirect to results or back to quizzes
header("Location: results.php?msg=Quiz submitted successfully! You scored {$obtained_score}/{$total_score}.");
exit();
