<?php
// ═══════════════════════════════════════════════════
//  CONTINUOUS ASSESSMENT (CA) HELPERS
//  Handles quiz + assignment weighted CA calculation
//  and final mark computation
// ═══════════════════════════════════════════════════

/**
 * Calculate weighted CA score for one student in one course
 *
 * Formula:
 *   quiz_contribution       = Σ( (score/total) * weight_in_ca ) / Σ weights   → out of 100
 *   assignment_contribution = Σ( (score/total) * weight_in_ca ) / Σ weights   → out of 100
 *   ca_total = quiz_contribution + assignment_contribution  (they sum to 100 together)
 *
 * @return array ['quiz_avg', 'assignment_avg', 'ca_total']
 */
function calculateCAScore(mysqli $conn, int $studentId, int $courseId, int $academicYearId): array {

    // ── Quiz contribution ──────────────────────────────
    $stmt = $conn->prepare("
        SELECT  q.weight_in_ca,
                qa.percentage
        FROM    quiz_attempts qa
        JOIN    quizzes q ON q.id = qa.quiz_id
        WHERE   q.course_id        = ?
          AND   q.academic_year_id = ?
          AND   qa.student_id      = ?
          AND   qa.status          = 'submitted'
          AND   q.status           = 'closed'
    ");
    $stmt->bind_param('iii', $courseId, $academicYearId, $studentId);
    $stmt->execute();
    $quizRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $quizWeightSum = 0;
    $quizScoreSum  = 0;
    foreach ($quizRows as $row) {
        $quizWeightSum += $row['weight_in_ca'];
        $quizScoreSum  += $row['percentage'] * $row['weight_in_ca'];
    }
    $quizAvg = $quizWeightSum > 0 ? round($quizScoreSum / $quizWeightSum, 2) : 0;

    // ── Assignment contribution ────────────────────────
    $stmt = $conn->prepare("
        SELECT  a.weight_in_ca,
                a.total_marks,
                s.marks_obtained
        FROM    assignment_submissions s
        JOIN    assignments a ON a.id = s.assignment_id
        WHERE   a.course_id        = ?
          AND   a.academic_year_id = ?
          AND   s.student_id       = ?
          AND   s.marks_obtained   IS NOT NULL
          AND   a.status           = 'closed'
    ");
    $stmt->bind_param('iii', $courseId, $academicYearId, $studentId);
    $stmt->execute();
    $assignRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $assignWeightSum = 0;
    $assignScoreSum  = 0;
    foreach ($assignRows as $row) {
        $pct              = $row['total_marks'] > 0
                            ? ($row['marks_obtained'] / $row['total_marks']) * 100
                            : 0;
        $assignWeightSum += $row['weight_in_ca'];
        $assignScoreSum  += $pct * $row['weight_in_ca'];
    }
    $assignAvg = $assignWeightSum > 0 ? round($assignScoreSum / $assignWeightSum, 2) : 0;

    // ── Combine: each avg is already out of 100
    //    Split evenly between quiz and assignment portions of CA
    $totalWeightSum = $quizWeightSum + $assignWeightSum;
    if ($totalWeightSum > 0) {
        $caTotal = round(
            (($quizScoreSum + $assignScoreSum) / $totalWeightSum),
            2
        );
    } else {
        $caTotal = 0;
    }

    return [
        'quiz_avg'       => $quizAvg,
        'assignment_avg' => $assignAvg,
        'ca_total'       => $caTotal,
    ];
}

/**
 * Save or update CA score in ca_scores table
 */
function saveCAScore(mysqli $conn, int $studentId, int $courseId, int $academicYearId): array {
    $ca = calculateCAScore($conn, $studentId, $courseId, $academicYearId);

    $stmt = $conn->prepare("
        INSERT INTO ca_scores
            (student_id, course_id, academic_year_id, quiz_avg, assignment_avg, ca_total)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            quiz_avg       = VALUES(quiz_avg),
            assignment_avg = VALUES(assignment_avg),
            ca_total       = VALUES(ca_total),
            last_calculated = CURRENT_TIMESTAMP
    ");
    $stmt->bind_param('iiiddd', $studentId, $courseId, $academicYearId,
                      $ca['quiz_avg'], $ca['assignment_avg'], $ca['ca_total']);
    $stmt->execute();
    $stmt->close();

    return $ca;
}

/**
 * Calculate final mark from CA and Exam scores
 * Formula: (CA × 0.40) + (Exam × 0.60)
 */
function calculateFinalMark(float $caScore, float $examScore): float {
    return round(($caScore * 0.40) + ($examScore * 0.60), 2);
}

/**
 * Save or update a course_result row for one student
 * Pulls exam score from exam_attempts automatically
 */
function saveCourseResult(mysqli $conn, int $studentId, int $courseId, int $academicYearId): bool {
    require_once __DIR__ . '/../includes/gpa_helpers.php';

    // Get CA
    $ca = saveCAScore($conn, $studentId, $courseId, $academicYearId);

    // Get exam score (best submitted attempt for this course)
    $stmt = $conn->prepare("
        SELECT  ea.score, ea.final_score,
                (SELECT SUM(marks) FROM questions q
                 JOIN   exam_questions eq ON eq.question_id = q.id
                 WHERE  eq.exam_id = ea.exam_id) AS total_marks
        FROM    exam_attempts ea
        JOIN    exams e ON e.id = ea.exam_id
        WHERE   e.course_id  = ?
          AND   ea.student_id = ?
          AND   ea.status    IN ('submitted','graded','published')
        ORDER BY ea.submitted_at DESC
        LIMIT 1
    ");
    $stmt->bind_param('ii', $courseId, $studentId);
    $stmt->execute();
    $examRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $examPct = 0;
    if ($examRow) {
        $rawScore   = $examRow['final_score'] ?? $examRow['score'] ?? 0;
        $totalMarks = $examRow['total_marks'] ?? 100;
        $examPct    = $totalMarks > 0 ? round(($rawScore / $totalMarks) * 100, 2) : 0;
    }

    $finalMark  = calculateFinalMark($ca['ca_total'], $examPct);
    $gradeData  = getGradeFromMark($finalMark);

    $stmt = $conn->prepare("
        INSERT INTO course_results
            (student_id, course_id, academic_year_id, ca_score, exam_score, final_mark, grade, grade_point)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            ca_score    = VALUES(ca_score),
            exam_score  = VALUES(exam_score),
            final_mark  = VALUES(final_mark),
            grade       = VALUES(grade),
            grade_point = VALUES(grade_point)
    ");
    $stmt->bind_param('iiidddsd',
        $studentId, $courseId, $academicYearId,
        $ca['ca_total'], $examPct, $finalMark,
        $gradeData['grade'], $gradeData['points']
    );
    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

/**
 * Get current academic year id
 */
function getCurrentAcademicYearId(mysqli $conn): ?int {
    $result = $conn->query("SELECT id FROM academic_years WHERE is_current = 1 LIMIT 1");
    $row    = $result ? $result->fetch_assoc() : null;
    return $row ? (int)$row['id'] : null;
}

/**
 * Get attendance percentage for a student in a course
 */
function getAttendancePercent(mysqli $conn, int $studentId, int $courseId): float {
    $stmt = $conn->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(status = 'present') AS present
        FROM attendance
        WHERE student_id = ? AND course_id = ?
    ");
    $stmt->bind_param('ii', $studentId, $courseId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row || $row['total'] == 0) return 0.0;
    return round(($row['present'] / $row['total']) * 100, 1);
}