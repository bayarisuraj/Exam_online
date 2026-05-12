<?php
/**
 * ajax/mark_notifications_seen.php
 * Updates session timestamp so bell badge resets to 0.
 * Called when user opens the bell dropdown panel.
 */

header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION['role'])) {
    echo json_encode(['success' => false]);
    exit;
}

// Set last_seen to now — next poll will count only notifications after this
$_SESSION['notif_last_seen'] = date('Y-m-d H:i:s');

echo json_encode(['success' => true]);