<?php
// notifications/circulars.php  (defensive version, keeps your theme)
// Shows circulars to all logged-in users. HOD can add/delete.
// If session appears missing this file will display a friendly message and log details
session_start();

// adjust path if your config is elsewhere
require_once __DIR__ . '/../config/db.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    // If DB missing, show friendly error (keeping theme)
    http_response_code(500);
    echo "Database not initialized. Please check config/db.php";
    exit;
}
$conn->set_charset('utf8mb4');

// --- Session & auth check (defensive) ---
$session_ok = isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
$uid = $session_ok ? (int) $_SESSION['user_id'] : 0;
$role = $session_ok ? ($_SESSION['role'] ?? '') : '';

// Helpful debug logging when session not present
if (!$session_ok) {
    // Log server-side info to help debugging
    error_log("[circulars.php] Access with no session. Cookie: " . json_encode($_COOKIE) . " | PHPSESSID: " . (session_id() ?: '<none>') . " | RemoteAddr: " . ($_SERVER['REMOTE_ADDR'] ?? ''));
    // You can optionally dump $_SESSION to the page for short-term debug (uncomment during debugging only):
    // echo '<pre>'.htmlspecialchars(print_r($_SESSION, true)).'</pre>';
}

// If not logged in, show a friendly page (do NOT silently redirect)
if (!$session_ok) {
    // minimal page using your theme so the behaviour is visible and debuggable
    ?><!doctype html>
    <html><head><meta charset="utf-8"><title>Circulars — Login required</title>
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
    <style>
      body{font-family:'Poppins',sans-serif;background:#f3f6f8;margin:0;padding:40px;color:#111}
      .card{max-width:900px;margin:40px auto;background:#fff;padding:22px;border-radius:12px;box-shadow:0 10px 30px rgba(0,0,0,0.08)}
      a.btn{display:inline-block;padding:10px 14px;background:#007bff;color:#fff;border-radius:8px;text-decoration:none}
      pre{background:#fafafa;padding:10px;border-radius:8px;overflow:auto}
    </style>
    </head><body>
      <div class="card">
        <h2>Login required to view circulars</h2>
        <p>It looks like your session is not present when visiting this page. This can happen if:</p>
        <ul>
          <li>Your login session expired or wasn't created.</li>
          <li>Session cookie/path differences between pages (e.g. different folders).</li>
          <li>One of the pages forgot to call <code>session_start()</code>.</li>
        </ul>

        <p>Actions you can take:</p>
        <ol>
          <li>Ensure you call <code>session_start()</code> at the top of your login handler and at the top of pages that read <code>$_SESSION</code>.</li>
          <li>Check your browser cookies for <code>PHPSESSID</code> and that it's sent to the site.</li>
          <li>Try logging in again using the main login page: <a class="btn" href="../index.php">Login</a></li>
        </ol>

        <p style="margin-top:18px;color:#666"><strong>Server debug (logged):</strong> We wrote helpful debug info to the PHP error log. If you want to see the server-side session content here (temporarily), enable the debug line in the file.</p>
      </div>
    </body></html><?php
    exit;
}

// --- at this point user is logged in ---
$uid = (int) $_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';

// CSRF token for delete (HOD)
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf_token'];

// Handle delete request (only HOD)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    if ($role !== 'hod') {
        $_SESSION['flash_error'] = "Not authorized to delete circulars.";
        header('Location: circulars.php');
        exit;
    }
    if (!isset($_POST['csrf']) || $_POST['csrf'] !== $csrf) {
        $_SESSION['flash_error'] = "Invalid CSRF token.";
        header('Location: circulars.php');
        exit;
    }
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    if ($id > 0) {
        $d = $conn->prepare("DELETE FROM circulars WHERE id = ? LIMIT 1");
        if ($d) {
            $d->bind_param('i', $id);
            $ok = $d->execute();
            $d->close();
            $_SESSION['flash_success'] = $ok ? 'Circular deleted.' : 'Failed to delete circular.';
        } else {
            $_SESSION['flash_error'] = 'DB error: ' . $conn->error;
        }
    }
    header('Location: circulars.php');
    exit;
}

// fetch circulars visible to this user
// If you later store comma-separated target_roles, you can filter by that column.
// For now we show all (as HOD's circulars are for all in your flow)
$stmt = $conn->prepare("
    SELECT c.id, c.title, c.body, c.target_roles, c.publish_date, c.created_at, c.created_by,
           COALESCE(u.name, 'Unknown') AS creator_name
    FROM circulars c
    LEFT JOIN users u ON c.created_by = u.id
    ORDER BY c.created_at DESC
");
if (!$stmt) {
    die("DB error: " . $conn->error);
}
$stmt->execute();
$res = $stmt->get_result();
$circulars = $res->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// role-aware back link (keeps your theme)
$back_link = "../";
if ($role === 'teacher') $back_link = "../teacher/dashboard.php";
elseif ($role === 'hod') $back_link = "../hod/dashboard.php";
elseif ($role === 'student') $back_link = "../student/dashboard.php";
elseif ($role === 'parent') $back_link = "../parent/dashboard.php";
elseif ($role === 'admin') $back_link = "../admin/dashboard.php";

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
$flash_success = $_SESSION['flash_success'] ?? '';
$flash_error = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Circulars</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root{ --blue:#007BFF; --glass:rgba(255,255,255,0.12) }
*{box-sizing:border-box}
html,body{height:100%;margin:0;font-family:'Poppins',sans-serif}
body{
  background:url("https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=2000&q=80") no-repeat center center fixed;
  background-size:cover; display:flex; flex-direction:column; min-height:100vh;
}
header{background:var(--blue);color:#fff;padding:18px;text-align:center;position:relative;box-shadow:0 4px 18px rgba(0,0,0,0.3)}
.back-btn{position:absolute;left:12px;top:12px;background:rgba(255,255,255,0.14);padding:8px 10px;border-radius:6px;color:#fff;text-decoration:none;font-weight:600}
.container{width:92%;max-width:1000px;margin:26px auto;background:var(--glass);backdrop-filter:blur(10px);padding:22px;border-radius:14px;box-shadow:0 10px 30px rgba(0,0,0,0.25);flex:1}
.circ{background:#fff;padding:14px;border-radius:10px;margin-bottom:12px;display:flex;justify-content:space-between;gap:12px;align-items:flex-start}
.circ .left{flex:1}
.circ h3{margin:0;color:#0b1720}
.circ p{margin:8px 0;color:#333;white-space:pre-line}
.meta{font-size:0.9rem;color:#666;margin-top:8px}
.btn{padding:8px 12px;border-radius:8px;background:var(--blue);color:#fff;border:none;cursor:pointer;font-weight:700}
.btn.ghost{padding:8px 12px;border-radius:8px;background:transparent;border:1px solid rgba(0,0,0,0.06);color:var(--blue)}
.actions{width:160px;text-align:right}
.flash{padding:10px;border-radius:8px;margin-bottom:12px;font-weight:700}
.flash.success{background:#d1fae5;color:#065f46}
.flash.error{background:#fee2e2;color:#7f1d1d}
.small{font-size:0.92rem;color:#444}
</style>
</head>
<body>
<header>
  <a class="back-btn" href="<?= h($back_link) ?>">← Back</a>
  Circulars
</header>

<div class="container">
  <?php if ($flash_success): ?><div class="flash success"><?= h($flash_success) ?></div><?php endif; ?>
  <?php if ($flash_error): ?><div class="flash error"><?= h($flash_error) ?></div><?php endif; ?>

  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
    <h2 style="margin:0;color:#fff">All Circulars</h2>
    <div>
      <?php if ($role === 'hod'): ?>
        <a href="../circulars/add_circular.php" class="btn">+ Add Circular</a>
      <?php endif; ?>
    </div>
  </div>

  <?php if (empty($circulars)): ?>
    <p style="color:#fff">No circulars published yet.</p>
  <?php else: foreach($circulars as $c): ?>
    <div class="circ" id="circ-<?= (int)$c['id'] ?>">
      <div class="left">
        <h3><?= h($c['title']) ?></h3>
        <div class="meta">📅 Published: <?= h($c['publish_date'] ?: substr($c['created_at'],0,10)) ?> — By: <?= h($c['creator_name']) ?></div>
        <p><?= h($c['body']) ?></p>
        <?php if (!empty($c['target_roles']) && $c['target_roles'] !== 'all'): ?>
            <div class="small">Target: <?= h($c['target_roles']) ?></div>
        <?php endif; ?>
      </div>

      <div class="actions">
        <?php if ($role === 'hod'): ?>
          <form method="post" style="display:inline-block" onsubmit="return confirm('Delete this circular?');">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <button type="submit" class="btn ghost">Delete</button>
          </form>
        <?php else: ?>
          <div class="small" style="color:#0b1720;font-weight:700">View only</div>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; endif; ?>

</div>

<footer style="background:var(--blue);color:#fff;padding:12px;text-align:center">© <?= date('Y') ?> Student Management System</footer>

<script>
// auto-hide flashes after 5s
setTimeout(function(){
  document.querySelectorAll('.flash').forEach(function(el){ if (el) el.style.display='none'; });
}, 5000);
</script>
</body>
</html>
