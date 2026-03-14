<?php
// reply_notification.php
// Accepts POST: parent_id, student_id, subject, message, orig_notif
// Returns JSON { ok: true } or { ok: false, error: "..." }

session_start();

// require DB - adjust path if needed
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');

// helper to send JSON and exit
function json_err($msg, $code = 400) {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
}
function json_ok($data = []) {
    echo json_encode(array_merge(['ok' => true], $data));
    exit;
}

// basic checks
if (!isset($conn) || !($conn instanceof mysqli)) {
    json_err('Database not initialized', 500);
}
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    json_err('Not authenticated', 401);
}

$sender_id = (int) $_SESSION['user_id'];
$role = $_SESSION['role'];

// only teacher or hod may reply
if ($role !== 'teacher' && $role !== 'hod') {
    json_err('Only teachers or HOD can send replies', 403);
}

// read POST body (x-www-form-urlencoded)
$parent_id  = isset($_POST['parent_id'])  ? (int) $_POST['parent_id']  : 0;
$student_id = isset($_POST['student_id']) ? (int) $_POST['student_id'] : 0;
$subject    = isset($_POST['subject'])    ? trim((string) $_POST['subject'])    : '';
$message    = isset($_POST['message'])    ? trim((string) $_POST['message'])    : '';
$orig_notif = isset($_POST['orig_notif']) ? (int) $_POST['orig_notif'] : 0;

// validate
if ($parent_id <= 0) json_err('Invalid parent id');
if ($student_id <= 0) json_err('Invalid student id');
if ($subject === '') json_err('Subject required');
if ($message === '') json_err('Message required');

// verify parent exists
$pstmt = $conn->prepare("SELECT id, name, email FROM users WHERE id = ? LIMIT 1");
if (! $pstmt) json_err('DB prepare failed (parent lookup): ' . $conn->error, 500);
$pstmt->bind_param('i', $parent_id);
if (! $pstmt->execute()) { $pstmt->close(); json_err('DB execute failed (parent lookup)'); }
$parent_row = $pstmt->get_result()->fetch_assoc();
$pstmt->close();
if (! $parent_row) json_err('Parent not found', 404);

// verify student exists and fetch student's parent_id, user_id, class_id
$sstmt = $conn->prepare("SELECT s.id, s.user_id AS student_user_id, s.parent_id, s.class_id, COALESCE(u.name,'') AS student_name
                         FROM students s LEFT JOIN users u ON s.user_id = u.id WHERE s.id = ? LIMIT 1");
if (! $sstmt) json_err('DB prepare failed (student lookup): ' . $conn->error, 500);
$sstmt->bind_param('i', $student_id);
if (! $sstmt->execute()) { $sstmt->close(); json_err('DB execute failed (student lookup)'); }
$student_row = $sstmt->get_result()->fetch_assoc();
$sstmt->close();
if (! $student_row) json_err('Student not found', 404);

// ensure the parent_id matches the student's parent_id
if ((int)$student_row['parent_id'] !== $parent_id) {
    json_err('Parent is not linked to this student', 403);
}

// verify sender is authorized for this student's class (class teacher or hod)
$class_id = (int)$student_row['class_id'];
$authorized = false;
if ($class_id > 0) {
    $cstmt = $conn->prepare("SELECT class_teacher_id, hod_id FROM classes WHERE id = ? LIMIT 1");
    if (! $cstmt) json_err('DB prepare failed (class lookup): ' . $conn->error, 500);
    $cstmt->bind_param('i', $class_id);
    if (! $cstmt->execute()) { $cstmt->close(); json_err('DB execute failed (class lookup)'); }
    $class_row = $cstmt->get_result()->fetch_assoc();
    $cstmt->close();
    if ($class_row) {
        if ($role === 'teacher' && (int)$class_row['class_teacher_id'] === $sender_id) $authorized = true;
        if ($role === 'hod' && (int)$class_row['hod_id'] === $sender_id) $authorized = true;
    }
}
if (! $authorized) {
    json_err('You are not authorized to reply for this student', 403);
}

// Build notification to parent
$sender_stmt = $conn->prepare("SELECT name, email FROM users WHERE id = ? LIMIT 1");
if (! $sender_stmt) json_err('DB prepare failed (sender lookup): ' . $conn->error, 500);
$sender_stmt->bind_param('i', $sender_id);
if (! $sender_stmt->execute()) { $sender_stmt->close(); json_err('DB execute failed (sender lookup)'); }
$sender_info = $sender_stmt->get_result()->fetch_assoc();
$sender_stmt->close();

$sender_name = $sender_info['name'] ?? 'Staff';
$student_name = $student_row['student_name'] ?? ('Student #' . $student_id);

// Compose title & message
$clean_subject = mb_substr($subject, 0, 250);
$title = "Reply from {$sender_name}: {$clean_subject}";
$full_message = "Reply sent by: {$sender_name} ({$role})\nStudent: {$student_name} (ID: {$student_id})\n\n{$message}";

// Insert into notifications table for the parent only
$ins = $conn->prepare("INSERT INTO notifications (user_id, title, message, read_status, created_at) VALUES (?, ?, ?, 0, NOW())");
if (! $ins) json_err('DB prepare failed (insert notification): ' . $conn->error, 500);
$ins->bind_param('iss', $parent_id, $title, $full_message);
if (! $ins->execute()) {
    $err = $ins->error ?: 'Unknown';
    $ins->close();
    json_err('Failed to send notification: ' . $err, 500);
}
$ins->close();

// Mark original notification as read for the current user only if orig_notif belongs to the sender
if ($orig_notif > 0) {
    $chk = $conn->prepare("SELECT user_id FROM notifications WHERE id = ? LIMIT 1");
    if ($chk) {
        $chk->bind_param('i', $orig_notif);
        if ($chk->execute()) {
            $row = $chk->get_result()->fetch_assoc();
            if ($row && (int)$row['user_id'] === $sender_id) {
                $up = $conn->prepare("UPDATE notifications SET read_status = 1 WHERE id = ? LIMIT 1");
                if ($up) { $up->bind_param('i', $orig_notif); $up->execute(); $up->close(); }
            }
        }
        $chk->close();
    }
}

// Email parent (best-effort, silent)
if (!empty($parent_row['email']) && filter_var($parent_row['email'], FILTER_VALIDATE_EMAIL)) {
    $to = $parent_row['email'];
    $mail_subject = "[Reply] " . $clean_subject;
    $mail_body = $full_message . "\n\nLogin to the portal to view replies.";
    @mail($to, $mail_subject, $mail_body, "From: no-reply@" . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
}

json_ok(['message' => 'Reply sent to parent.']);
