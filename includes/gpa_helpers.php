<?php
// ═══════════════════════════════════════════════════
//  GPA & CLASS OF DEGREE HELPERS
//  Included by portal/transcript.php, lecturer/course_results.php
//  and any page that needs grading logic
// ═══════════════════════════════════════════════════

/**
 * Convert a percentage mark to a grade letter and grade point
 */
function getGradeFromMark(float $mark): array {
    if ($mark >= 80) return ['grade' => 'A',  'points' => 4.0];
    if ($mark >= 75) return ['grade' => 'B+', 'points' => 3.5];
    if ($mark >= 70) return ['grade' => 'B',  'points' => 3.0];
    if ($mark >= 65) return ['grade' => 'C+', 'points' => 2.5];
    if ($mark >= 60) return ['grade' => 'C',  'points' => 2.0];
    if ($mark >= 55) return ['grade' => 'D+', 'points' => 1.5];
    if ($mark >= 50) return ['grade' => 'D',  'points' => 1.0];
    return                  ['grade' => 'F',  'points' => 0.0];
}

/**
 * Convert a weighted average percentage to a Class of Degree
 */
function getClassOfDegree(float $weightedAvg): string {
    if ($weightedAvg >= 70) return 'First Class';
    if ($weightedAvg >= 60) return 'Second Class Upper';
    if ($weightedAvg >= 50) return 'Second Class Lower';
    if ($weightedAvg >= 45) return 'Third Class';
    if ($weightedAvg >= 40) return 'Pass';
    return 'Fail';
}

/**
 * Calculate GPA and Class of Degree from an array of course results
 *
 * @param array $courses  Each item: ['final_mark' => 72.5, 'credit_hours' => 3]
 * @return array
 */
function calculateGPA(array $courses): array {
    $totalPoints  = 0;
    $totalMark    = 0;
    $totalCredits = 0;

    foreach ($courses as $c) {
        $credit        = (int)   $c['credit_hours'];
        $mark          = (float) $c['final_mark'];
        $grade         = getGradeFromMark($mark);

        $totalPoints  += $grade['points'] * $credit;
        $totalMark    += $mark            * $credit;
        $totalCredits += $credit;
    }

    if ($totalCredits === 0) {
        return [
            'gpa'            => 0.00,
            'weighted_avg'   => 0.00,
            'class_of_degree'=> 'N/A',
            'total_credits'  => 0,
            'total_points'   => 0,
        ];
    }

    $gpa         = round($totalPoints / $totalCredits, 2);
    $weightedAvg = round($totalMark   / $totalCredits, 2);

    return [
        'gpa'             => $gpa,
        'weighted_avg'    => $weightedAvg,
        'class_of_degree' => getClassOfDegree($weightedAvg),
        'total_credits'   => $totalCredits,
        'total_points'    => round($totalPoints, 2),
    ];
}

/**
 * Save or update a student's GPA record for a given academic year
 */
function saveGPARecord(mysqli $conn, int $studentId, int $academicYearId): bool {
    // Pull all published course results for this student + year
    $stmt = $conn->prepare("
        SELECT cr.final_mark, c.credit_hours
        FROM   course_results cr
        JOIN   courses c ON c.id = cr.course_id
        WHERE  cr.student_id       = ?
          AND  cr.academic_year_id = ?
          AND  cr.is_published     = 1
    ");
    $stmt->bind_param('ii', $studentId, $academicYearId);
    $stmt->execute();
    $result  = $stmt->get_result();
    $courses = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if (empty($courses)) return false;

    $data = calculateGPA($courses);

    $stmt = $conn->prepare("
        INSERT INTO gpa_records
            (student_id, academic_year_id, total_credits, total_points, weighted_avg, gpa, class_of_degree)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            total_credits   = VALUES(total_credits),
            total_points    = VALUES(total_points),
            weighted_avg    = VALUES(weighted_avg),
            gpa             = VALUES(gpa),
            class_of_degree = VALUES(class_of_degree),
            calculated_at   = CURRENT_TIMESTAMP
    ");
    $stmt->bind_param(
        'iiiddds',
        $studentId,
        $academicYearId,
        $data['total_credits'],
        $data['total_points'],
        $data['weighted_avg'],
        $data['gpa'],
        $data['class_of_degree']
    );
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

/**
 * Get a badge colour class for a Class of Degree string
 */
function getClassBadge(string $class): string {
    return match($class) {
        'First Class'         => 'success',
        'Second Class Upper'  => 'primary',
        'Second Class Lower'  => 'info',
        'Third Class'         => 'warning',
        'Pass'                => 'secondary',
        default               => 'danger',
    };
}

/**
 * Get a badge colour for a grade letter
 */
function getGradeBadge(string $grade): string {
    return match($grade) {
        'A'        => 'success',
        'B+', 'B'  => 'primary',
        'C+', 'C'  => 'info',
        'D+', 'D'  => 'warning',
        default    => 'danger',
    };
}