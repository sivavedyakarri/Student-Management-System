<?php
// notifications/mark_notification_read.php
// Marks a notification as read for the logged-in user.
// Returns JSON: { ok: true } or { ok: false, error: "..." }

session_start();
header('Content-Type: application/json; charset=utf-8');

// require DB
require_once __DIR__ . '/../config/db.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database not initialized']);
    exit();
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Not authenticated']);
    exit();
}

$uid = (int) $_SESSION['user_id'];

// Accept id via POST (prefer) or raw input fallback
$id = 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['id'])) {
        $id = intval($_POST['id']);
    } else {
        // attempt to decode JSON body
        $raw = file_get_contents('php://input');
        if ($raw) {
            $data = json_decode($raw, true);
            if (is_array($data) && isset($data['id'])) $id = intval($data['id']);
        }
    }
}

if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid notification id']);
    exit();
}

// Prepare update
$stmt = $conn->prepare("UPDATE notifications SET read_status = 1 WHERE id = ? AND user_id = ?");
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DB prepare failed: ' . $conn->error]);
    exit();
}

if (! $stmt->bind_param('ii', $id, $uid)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DB bind failed: ' . $stmt->error]);
    $stmt->close();
    exit();
}

if (! $stmt->execute()) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DB execute failed: ' . $stmt->error]);
    $stmt->close();
    exit();
}

// Check that a row was actually updated
if ($stmt->affected_rows === 0) {
    // Either it was already read or it doesn't belong to this user / doesn't exist
    // We'll return ok with a note so client can handle it gracefully
    $stmt->close();
    echo json_encode(['ok' => true, 'note' => 'No rows updated (already read or not found)']);
    exit();
}

$stmt->close();
echo json_encode(['ok' => true]);
exit();
