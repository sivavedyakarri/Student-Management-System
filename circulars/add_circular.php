<?php
// circulars/add_circular.php
// HOD: add/delete circulars. Others: view only.
// Place in circulars/add_circular.php
session_start();
require_once __DIR__ . '/../config/db.php'; // adjust if your config path differs

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500); echo "DB not initialized"; exit;
}
$conn->set_charset('utf8mb4');

// simple helper
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// Must be logged in
if (!isset($_SESSION['user_id'])) {
    // Not logged in — redirect to login or show friendly message
    header('Location: ../index.php'); exit();
}

$uid = (int)$_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';

// CSRF token
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf_token'];

// flash handling
if (!isset($_SESSION['flash'])) $_SESSION['flash'] = [];
function flash_set($type, $msg){
    $_SESSION['flash'][] = ['type'=>$type,'msg'=>$msg];
}
function flash_get_all(){
    $all = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $all;
}

// Handle POST add
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    // only hod allowed
    if ($role !== 'hod') {
        flash_set('error', 'Not authorized.');
        header('Location: add_circular.php'); exit();
    }
    if (!isset($_POST['csrf']) || $_POST['csrf'] !== $csrf) {
        flash_set('error', 'Invalid CSRF token.');
        header('Location: add_circular.php'); exit();
    }

    $title = trim((string)($_POST['title'] ?? ''));
    $body  = trim((string)($_POST['body'] ?? ''));
    $publish_date = trim((string)($_POST['publish_date'] ?? ''));
    $target_roles = trim((string)($_POST['target_roles'] ?? 'all')); // 'all' or comma-separated roles

    if ($title === '' || $body === '') {
        flash_set('error', 'Title and body are required.');
        header('Location: add_circular.php'); exit();
    }
    // normalize target_roles: allow single values: all, admin, teacher, hod, student, parent, or comma list
    if ($target_roles === '') $target_roles = 'all';
    $allowed_roles = ['admin','teacher','hod','student','parent','all'];
    // If user typed comma list, keep only known roles (or 'all' if present)
    $tr_list = array_map('trim', explode(',', $target_roles));
    $tr_list = array_filter($tr_list, function($r) use ($allowed_roles){ return $r !== '' && in_array($r, $allowed_roles); });
    if (empty($tr_list)) $tr_list = ['all'];
    if (in_array('all', $tr_list)) $target_roles = 'all'; else $target_roles = implode(',', array_unique($tr_list));

    // publish date fallback
    if ($publish_date === '') $publish_date = date('Y-m-d');
    // insert
    $ins = $conn->prepare("INSERT INTO circulars (title, body, target_roles, publish_date, created_by) VALUES (?, ?, ?, ?, ?)");
    if (!$ins) {
        flash_set('error', 'DB error: ' . $conn->error);
        header('Location: add_circular.php'); exit();
    }
    $ins->bind_param('ssssi', $title, $body, $target_roles, $publish_date, $uid);
    if ($ins->execute()) {
        flash_set('success', 'Circular added successfully.');
    } else {
        flash_set('error', 'Failed to add: ' . $ins->error);
    }
    $ins->close();
    header('Location: add_circular.php'); exit();
}

// Handle POST delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    if ($role !== 'hod') {
        flash_set('error', 'Not authorized.');
        header('Location: add_circular.php'); exit();
    }
    if (!isset($_POST['csrf']) || $_POST['csrf'] !== $csrf) {
        flash_set('error', 'Invalid CSRF token.');
        header('Location: add_circular.php'); exit();
    }
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    if ($id <= 0) {
        flash_set('error', 'Invalid id.');
        header('Location: add_circular.php'); exit();
    }
    $d = $conn->prepare("DELETE FROM circulars WHERE id = ? LIMIT 1");
    if (!$d) {
        flash_set('error','DB error: ' . $conn->error);
    } else {
        $d->bind_param('i', $id);
        if ($d->execute()) flash_set('success','Circular deleted.');
        else flash_set('error','Delete failed: ' . $d->error);
        $d->close();
    }
    header('Location: add_circular.php'); exit();
}

// Fetch circulars visible to current role
// If target_roles='all' show to everyone; otherwise show if current role in target_roles
$sql = "SELECT c.id, c.title, c.body, c.target_roles, c.publish_date, c.created_by, c.created_at, COALESCE(u.name,'Unknown') AS creator_name
        FROM circulars c
        LEFT JOIN users u ON c.created_by = u.id
        ORDER BY c.publish_date DESC, c.created_at DESC";
$res = $conn->query($sql);
$circulars = [];
if ($res) {
    while ($r = $res->fetch_assoc()) $circulars[] = $r;
}
$flashes = flash_get_all();
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Add Circular</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root{--blue:#007BFF;--glass:rgba(255,255,255,0.12)}
*{box-sizing:border-box}
html,body{height:100%;margin:0;font-family:'Poppins',sans-serif}
body{
  background:url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;
  background-size:cover; display:flex; flex-direction:column; min-height:100vh;
}
header{background:var(--blue);
    color:#fff;
    padding:18px;
    text-align:center;
    position:relative;
    box-shadow:0 4px 18px rgba(0,0,0,0.3);
    font-size:1.5rem;
}
.back-btn { position:absolute; left:15px; top:18px; background:rgba(255,255,255,0.15); color:#fff; padding:6px 10px; border-radius:6px; text-decoration:none; font-weight:500; font-size:0.9rem; border:1px solid rgba(255,255,255,0.3); transition:0.3s; }
.back-btn:hover { background:#fff; color:#007BFF; }
.container{width:92%;max-width:1000px;margin:26px auto;background:var(--glass);backdrop-filter:blur(10px);padding:22px;border-radius:14px;box-shadow:0 10px 30px rgba(0,0,0,0.25);flex:1;color:#111}
.form-card{background:#fff;padding:14px;border-radius:10px;margin-bottom:16px}
label{display:block;margin-bottom:6px;font-weight:600;color:#0b1720}
input[type=text], textarea, input[type=date], select {width:100%;padding:10px;border-radius:8px;border:1px solid #e6eef5;margin-bottom:10px;font-size:1rem}
.btn{padding:8px 12px;border-radius:8px;background:var(--blue);color:#fff;border:none;cursor:pointer;font-weight:700}
.btn.ghost{background:transparent;border:1px solid #dfefff;color:var(--blue)}
.circ{background:#fff;padding:14px;border-radius:10px;margin-bottom:12px;display:flex;justify-content:space-between;gap:12px;align-items:flex-start}
.circ h3{margin:0;color:#0b1720}
.circ p{margin:8px 0;color:#333;white-space:pre-line}
.meta{font-size:0.9rem;color:#666;margin-top:8px}
.small{font-size:0.9rem;color:#444}
.flash{padding:10px;border-radius:8px;margin-bottom:12px;font-weight:700}
.flash.success{background:#ecfdf5;color:#065f46}
.flash.error{background:#fff1f2;color:#651a1a}
.footer{background:var(--blue);color:#fff;padding:12px;text-align:center}
</style>
</head>
<body>
<header>
  <a class="back-btn" href="<?php
    $back='../index.php';
    if ($role === 'teacher') $back='../teacher/dashboard.php';
    elseif ($role === 'hod') $back='../hod/dashboard.php';
    elseif ($role === 'student') $back='../student/dashboard.php';
    elseif ($role === 'parent') $back='../parent/dashboard.php';
    elseif ($role === 'admin') $back='../admin/dashboard.php';
    echo h($back);
  ?>">← Back</a>
  Circulars
</header>

<div class="container">
  <?php foreach($flashes as $f): ?>
    <div class="flash <?= $f['type'] === 'success' ? 'success' : 'error' ?>"><?= h($f['msg']) ?></div>
  <?php endforeach; ?>

  <?php if ($role === 'hod'): ?>
  <div class="form-card">
    <h3 style="margin-top:0;color:#0b1720">Add Circular</h3>
    <form method="post" action="add_circular.php">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="add">
      <label>Title</label>
      <input type="text" name="title" maxlength="255" required>

      <label>Body</label>
      <textarea name="body" rows="6" required></textarea>

      <label>Publish Date</label>
      <input type="date" name="publish_date" value="<?= date('Y-m-d') ?>">

      <label>Target Roles <span class="small">(type comma-separated roles or choose 'all'). Allowed: all, admin, teacher, hod, student, parent</span></label>
      <input type="text" name="target_roles" placeholder="e.g. all  OR teacher,student" value="all">

      <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:8px">
        <button type="submit" class="btn">Publish</button>
        <button type="reset" class="btn ghost" onclick="this.form.target_roles.value='all'">Reset</button>
      </div>
    </form>
  </div>
  <?php endif; ?>

  <h2 style="color:#fff;margin-top:6px">Latest Circulars</h2>

  <?php if (empty($circulars)): ?>
    <p style="color:#fff">No circulars yet.</p>
  <?php else: foreach($circulars as $c): 
        // decide visibility
        $visible = false;
        $tr = trim($c['target_roles'] ?? 'all');
        if ($tr === 'all') $visible = true;
        else {
            $arr = array_map('trim', explode(',', $tr));
            if (in_array($role, $arr)) $visible = true;
            // also show to admin always (if required) - but we'll rely on target_roles
        }
        if (!$visible) continue;
  ?>
    <div class="circ" id="circ-<?= (int)$c['id'] ?>">
      <div style="flex:1">
        <h3><?= h($c['title']) ?></h3>
        <div class="meta">📅 <?= h($c['publish_date'] ?: substr($c['created_at'],0,10)) ?> — By: <?= h($c['creator_name']) ?></div>
        <p><?= h($c['body']) ?></p>
        <?php if (!empty($c['target_roles']) && $c['target_roles'] !== 'all'): ?>
          <div class="small">Target: <?= h($c['target_roles']) ?></div>
        <?php endif; ?>
      </div>

      <div style="width:150px;text-align:right">
        <?php if ($role === 'hod'): ?>
          <form method="post" onsubmit="return confirm('Delete this circular?');">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <button type="submit" class="btn ghost">Delete</button>
          </form>
        <?php else: ?>
          <div class="small" style="font-weight:700;color:#0b1720">View only</div>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; endif; ?>

</div>

<footer class="footer">© <?= date('Y') ?> Student Management System</footer>

<script>
// auto-hide flashes after 5s
setTimeout(()=> {
  document.querySelectorAll('.flash').forEach(el => el.style.display='none');
}, 5000);
</script>
</body>
</html>
