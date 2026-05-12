<?php
/**
 * ajax/get_notification_count.php
 * Returns unread notification count + latest notification for bell badge polling.
 * Called by header.php bell widget every 30s via fetch()
 */

header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) session_start();

// Auth guard
if (!isset($_SESSION['role'])) {
    echo json_encode(['count' => 0, 'latest' => null]);
    exit;
}

require_once '../config/db.php';

$role        = $_SESSION['role'];
$last_seen   = $_SESSION['notif_last_seen'] ?? '1970-01-01 00:00:00';

// ── Count unseen notifications ────────────────────────────────────
// notifications table has no student_id / user_id FK —
// it's a broadcast table (lecturer sends to all).
// Unseen = created_at > last_seen timestamp in session.

$stmt = $conn->prepare("
    SELECT COUNT(*) AS cnt
    FROM notifications
    WHERE created_at > ?
");

if (!$stmt) {
    echo json_encode(['count' => 0, 'latest' => null]);
    exit;
}

$stmt->bind_param("s", $last_seen);
$stmt->execute();
$count = (int)$stmt->get_result()->fetch_assoc()['cnt'];
$stmt->close();

// ── Fetch latest unseen notification for toast ────────────────────
$latest = null;
if ($count > 0) {
    $stmt2 = $conn->prepare("
        SELECT title, type
        FROM notifications
        WHERE created_at > ?
        ORDER BY created_at DESC
        LIMIT 1
    ");
    if ($stmt2) {
        $stmt2->bind_param("s", $last_seen);
        $stmt2->execute();
        $row = $stmt2->get_result()->fetch_assoc();
        if ($row) {
            $latest = [
                'title' => $row['title'],
                'type'  => $row['type'] ?? 'info',
            ];
        }
        $stmt2->close();
    }
}

echo json_encode([
    'count'  => $count,
    'latest' => $latest,
]);