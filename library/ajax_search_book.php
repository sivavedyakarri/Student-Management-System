<?php
// library/ajax_search_book.php
session_start();
require_once __DIR__ . '/../config/db.php';
header('Content-Type: application/json; charset=utf-8');

$q = trim($_GET['q'] ?? '');
$out = [];

if ($q === '') {
    echo json_encode($out);
    exit;
}

$like = '%' . $q . '%';
$stmt = $conn->prepare("SELECT id, title, author FROM subject_books WHERE title LIKE ? OR id LIKE ? ORDER BY created_at DESC LIMIT 12");
if ($stmt) {
    $stmt->bind_param('ss', $like, $like);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $out[] = [
            'id' => (int)$r['id'],
            'label' => $r['id'] . ' — ' . $r['title'] . ($r['author'] ? ' by ' . $r['author'] : '')
        ];
    }
    $stmt->close();
}

echo json_encode($out);
