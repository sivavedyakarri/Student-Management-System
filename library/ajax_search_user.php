<?php
// library/ajax_search_user.php
session_start();
require_once __DIR__ . '/../config/db.php';
header('Content-Type: application/json; charset=utf-8');

$q = trim($_GET['q'] ?? '');
$out = [];

if ($q === '') { echo json_encode($out); exit; }

$like = '%' . $q . '%';
$stmt = $conn->prepare("SELECT id, name, email, role FROM users WHERE name LIKE ? OR id LIKE ? OR email LIKE ? ORDER BY name LIMIT 12");
if ($stmt) {
    $stmt->bind_param('sss', $like, $like, $like);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $out[] = [
            'id' => (int)$r['id'],
            'label' => $r['id'] . ' — ' . $r['name'] . ($r['email'] ? ' (' . $r['email'] . ')' : ''),
            'email' => $r['email'],
            'role' => $r['role']
        ];
    }
    $stmt->close();
}

echo json_encode($out);
