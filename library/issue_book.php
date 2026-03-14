<?php
// library/issue_book.php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($conn) || !($conn instanceof mysqli)) die("DB not initialized");

// Access control: only hod or admin can access this page
$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['user_id']) || !in_array($role, ['hod','admin'])) {
    header("Location: ../index.php");
    exit();
}

$conn->set_charset('utf8mb4');

// CSRF token (reuse pattern from add_book.php)
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf_token'];

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function flash_set($key, $val){ $_SESSION['flash'][$key] = $val; }
function flash_get($key){ $v = $_SESSION['flash'][$key] ?? ''; unset($_SESSION['flash'][$key]); return $v; }

$flash_ok = flash_get('ok');
$flash_err = flash_get('err');

// helpers
function user_exists($conn, $uid){
    $st = $conn->prepare("SELECT id, name FROM users WHERE id = ? LIMIT 1");
    if (!$st) return false;
    $st->bind_param('i', $uid);
    if (!$st->execute()) { $st->close(); return false; }
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    return $r ?: false;
}
function book_exists($conn, $bid){
    $st = $conn->prepare("SELECT id, title FROM subject_books WHERE id = ? LIMIT 1");
    if (!$st) return false;
    $st->bind_param('i', $bid);
    if (!$st->execute()) { $st->close(); return false; }
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    return $r ?: false;
}
function book_is_available($conn, $bid){
    // a book is unavailable if there's an active issue with status 'issued'
    $st = $conn->prepare("SELECT id FROM book_issues WHERE book_id = ? AND status = 'issued' LIMIT 1");
    if (!$st) return false; // be conservative on error
    $st->bind_param('i', $bid);
    if (!$st->execute()) { $st->close(); return false; }
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    return empty($r);
}

// Handle form submit - Issue book
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['issue'])) {
    // CSRF
    if (!isset($_POST['csrf']) || $_POST['csrf'] !== $csrf) {
        flash_set('err', "Invalid CSRF token.");
        header("Location: issue_book.php");
        exit();
    }

    $book_id = intval($_POST['book_id'] ?? 0);
    $issued_to = intval($_POST['issued_to'] ?? 0); // user id who receives book
    $issued_by = intval($_SESSION['user_id']);
    // issue_at can be provided or default to now
    $issue_at_raw = trim($_POST['issue_at'] ?? '');
    $expected_return_raw = trim($_POST['expected_return_at'] ?? '');
    $note = trim($_POST['note'] ?? '');

    $issue_at = $issue_at_raw ? date('Y-m-d H:i:s', strtotime($issue_at_raw)) : date('Y-m-d H:i:s');
    $expected_return_at = $expected_return_raw ? date('Y-m-d H:i:s', strtotime($expected_return_raw)) : '';

    // basic validations
    if ($book_id <= 0) {
        flash_set('err', "Enter a valid Book ID.");
        header("Location: issue_book.php");
        exit();
    }
    if ($issued_to <= 0) {
        flash_set('err', "Enter a valid User ID to issue to.");
        header("Location: issue_book.php");
        exit();
    }
    // fixed: call function name (no $)
    if (!book_exists($conn, $book_id)) {
        flash_set('err', "Book ID not found. Please check Book ID.");
        header("Location: issue_book.php");
        exit();
    }
    $issued_to_user = user_exists($conn, $issued_to);
    if (!$issued_to_user) {
        flash_set('err', "Issued-to User ID not found.");
        header("Location: issue_book.php");
        exit();
    }
    if (!book_is_available($conn, $book_id)) {
        flash_set('err', "Book is currently issued to someone else (not available).");
        header("Location: issue_book.php");
        exit();
    }
    if (empty($expected_return_at)) {
        flash_set('err', "Please provide expected return date/time.");
        header("Location: issue_book.php");
        exit();
    }

    // insert
    $stmt = $conn->prepare("INSERT INTO book_issues (book_id, issued_by, issued_to, issue_at, expected_return_at, status, note, created_at) VALUES (?, ?, ?, ?, ?, 'issued', ?, NOW())");
    if (!$stmt) {
        flash_set('err', "DB error: " . h($conn->error));
        header("Location: issue_book.php");
        exit();
    }
    $stmt->bind_param('iiisss', $book_id, $issued_by, $issued_to, $issue_at, $expected_return_at, $note);
    if ($stmt->execute()) {
        flash_set('ok', "Book issued successfully to " . h($issued_to_user['name']) . " (ID: $issued_to).");
    } else {
        flash_set('err', "Failed to issue: " . h($stmt->error));
    }
    $stmt->close();
    header("Location: issue_book.php");
    exit();
}

// Fetch active issues (status = issued)
$active_issues = [];
$q = $conn->prepare("SELECT bi.*, sb.title AS book_title, u_to.name AS to_name, u_by.name AS by_name
                     FROM book_issues bi
                     LEFT JOIN subject_books sb ON bi.book_id = sb.id
                     LEFT JOIN users u_to ON bi.issued_to = u_to.id
                     LEFT JOIN users u_by ON bi.issued_by = u_by.id
                     WHERE bi.status = 'issued'
                     ORDER BY bi.issue_at DESC
                     LIMIT 200");
if ($q) {
    $q->execute();
    $res = $q->get_result();
    while ($r = $res->fetch_assoc()) $active_issues[] = $r;
    $q->close();
}

// Fetch recent history (last 30)
$history = [];
$q2 = $conn->prepare("SELECT bi.*, sb.title AS book_title, u_to.name AS to_name, u_by.name AS by_name
                      FROM book_issues bi
                      LEFT JOIN subject_books sb ON bi.book_id = sb.id
                      LEFT JOIN users u_to ON bi.issued_to = u_to.id
                      LEFT JOIN users u_by ON bi.issued_by = u_by.id
                      ORDER BY bi.created_at DESC
                      LIMIT 30");
if ($q2) {
    $q2->execute();
    $res = $q2->get_result();
    while ($r = $res->fetch_assoc()) $history[] = $r;
    $q2->close();
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Issue Book — Library</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
/* keep styling consistent with add_book.php theme */
:root{
  --blue:#007BFF;
  --green:#22c55e;
  --red:#dc3545;
  --white:#fff;
  --card-bg:rgba(255,255,255,0.12);
  --glass-border:rgba(255,255,255,0.18);
  --muted:#6b7280;
}
*{box-sizing:border-box}
body{margin:0;font-family:'Poppins',sans-serif;background:url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;background-size:cover;color:#111;min-height:100vh;display:flex;flex-direction:column}
header{background:rgba(0,123,255,0.85);color:var(--white);padding:18px;text-align:center;position:relative}
header .back-btn{position:absolute;left:16px;top:12px;background:rgba(255,255,255,0.12);color:#fff;padding:6px 10px;border-radius:6px;text-decoration:none;border:1px solid rgba(255,255,255,0.2)}
.container{width:92%;max-width:1180px;margin:26px auto;background:var(--card-bg);backdrop-filter:blur(10px);padding:22px;border-radius:14px;box-shadow:0 12px 40px rgba(0,0,0,0.25);flex:1}
.h2{font-size:1.4rem;color:#020617;margin:0 0 12px 0}
.card{background:rgba(255,255,255,0.96);padding:16px;border-radius:12px}
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px}
@media(max-width:780px){ .form-row{grid-template-columns:1fr} }
.input, textarea, select{width:100%;padding:8px;border-radius:8px;border:1px solid #e5e7eb}
.btn{padding:9px 14px;border-radius:8px;background:var(--blue);color:#fff;border:none;cursor:pointer;font-weight:600}
.btn.ghost{background:#fff;border:1px solid #e5e7eb;color:#111827}
.quick-actions{display:flex;gap:10px;margin-bottom:12px;flex-wrap:wrap}
.quick-actions a{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:8px;background:#fff;color:#111;text-decoration:none;border:1px solid #e5e7eb}
.quick-actions a:hover{opacity:.95}
/* remove underline from anchors globally in this area */
a { text-decoration:none; }

/* table */
.table{width:100%;border-collapse:collapse;margin-top:12px;background:#fff;border-radius:8px;overflow:hidden}
.table th,.table td{padding:10px;border-bottom:1px solid #eef3ff;text-align:left;font-size:.9rem}
.table thead th{background:linear-gradient(90deg,#0f172a,#1d4ed8);color:#e5e7eb;font-size:.75rem;text-transform:uppercase}
.badge{display:inline-block;padding:4px 8px;border-radius:999px;font-size:.75rem}
.badge.green{background:#ecfdf5;color:#166534}
.badge.gray{background:#f3f4f6;color:#374151}
.small{font-size:.85rem;color:var(--muted)}
.flash{padding:10px;border-radius:8px;margin-bottom:12px}
.flash.ok{background:#ecfdf5;color:#065f46}
.flash.err{background:#fff1f2;color:#991b1b}
.footer{background:rgba(0,123,255,0.85);color:var(--white);padding:12px;text-align:center}
.form-note{font-size:.82rem;color:#6b7280;margin-top:6px}
</style>
</head>
<body>
<header>
  <a class="back-btn" href="../<?php echo $role==='admin' ? 'admin' : 'hod'; ?>/dashboard.php">← Back</a>
  Library — Issue Book
</header>

<div class="container">
  <?php if ($flash_ok): ?><div class="flash ok" id="flashMsg">✔ <?php echo h($flash_ok); ?></div><?php endif; ?>
  <?php if ($flash_err): ?><div class="flash err" id="flashMsg">⚠ <?php echo h($flash_err); ?></div><?php endif; ?>

  <div class="quick-actions">
    <a href="issue_book.php" class="btn">📚 Issue Book</a>
    <a href="return_book.php" class="btn ghost">↩️ Return Book</a>
    <a href="history.php" class="btn ghost">📄 View History</a>
  </div>

  <div class="card">
    <h3 class="h2">Issue a Book</h3>

    <form method="post" action="issue_book.php">
      <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
      <!-- Book ID & Issued To -->
      <div class="form-row">
        <div>
          <label>Book ID (enter numeric)</label>
          <input class="input" type="number" name="book_id" placeholder="e.g. 10" required>
          <div class="form-note">Tip: Use the Existing Books page to find Book ID.</div>
        </div>
        <div>
          <label>Issue To (User ID)</label>
          <input class="input" type="number" name="issued_to" placeholder="Student or HOD user id" required>
          <div class="form-note">Enter the user's numeric ID (no select). Student must exist in users table.</div>
        </div>
      </div>

      <div class="form-row">
        <div>
          <label>Issue Date & Time</label>
          <input class="input" type="datetime-local" name="issue_at" value="<?php echo date('Y-m-d\TH:i'); ?>">
        </div>
        <div>
          <label>Expected Return Date & Time</label>
          <input class="input" type="datetime-local" name="expected_return_at" required>
        </div>
      </div>

      <div style="margin-bottom:10px">
        <label>Note (optional)</label>
        <input class="input" type="text" name="note" placeholder="Any comment">
      </div>

      <div style="display:flex;justify-content:flex-end;gap:8px">
        <button type="submit" name="issue" class="btn">＋ Issue Book</button>
      </div>
    </form>
  </div>

  <div style="height:16px"></div>

  <div class="card">
    <h3 class="h2">Active Issued Books</h3>
    <?php if (empty($active_issues)): ?>
      <div class="small">No active issues currently.</div>
    <?php else: ?>
      <table class="table" role="table">
        <thead>
          <tr>
            <th>#</th>
            <th>Book</th>
            <th>Issued To</th>
            <th>Issued By</th>
            <th>Issue At</th>
            <th>Expected Return</th>
            <th>Note</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($active_issues as $ai): ?>
            <tr>
              <td><?php echo (int)$ai['id']; ?></td>
              <td>
                <div style="font-weight:600"><?php echo h($ai['book_title'] ?? '—'); ?></div>
                <div class="small">Book ID: <?php echo (int)$ai['book_id']; ?></div>
              </td>
              <td><?php echo h($ai['to_name'] ?? 'User ID ' . (int)$ai['issued_to']); ?></td>
              <td><?php echo h($ai['by_name'] ?? 'User ID ' . (int)$ai['issued_by']); ?></td>
              <td><?php echo h(date('d M Y, h:i A', strtotime($ai['issue_at']))); ?></td>
              <td><?php echo h(date('d M Y, h:i A', strtotime($ai['expected_return_at']))); ?></td>
              <td><?php echo h($ai['note']); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <div style="height:16px"></div>

  <div class="card">
    <h3 class="h2">Recent Book Issue History</h3>
    <?php if (empty($history)): ?>
      <div class="small">History is empty.</div>
    <?php else: ?>
      <table class="table" role="table">
        <thead>
          <tr>
            <th>#</th>
            <th>Book</th>
            <th>Issued To</th>
            <th>Issued By</th>
            <th>Issue At</th>
            <th>Returned At</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($history as $h): ?>
            <tr>
              <td><?php echo (int)$h['id']; ?></td>
              <td><?php echo h($h['book_title'] ?? '—'); ?> <div class="small">ID: <?php echo (int)$h['book_id']; ?></div></td>
              <td><?php echo h($h['to_name'] ?? 'ID '.(int)$h['issued_to']); ?></td>
              <td><?php echo h($h['by_name'] ?? 'ID '.(int)$h['issued_by']); ?></td>
              <td><?php echo h(date('d M Y, h:i A', strtotime($h['issue_at']))); ?></td>
              <td><?php echo $h['returned_at'] ? h(date('d M Y, h:i A', strtotime($h['returned_at']))) : '—'; ?></td>
              <td>
                <?php if ($h['status']=='issued'): ?>
                  <span class="badge green">Issued</span>
                <?php elseif ($h['status']=='returned'): ?>
                  <span class="badge gray">Returned</span>
                <?php else: ?>
                  <span class="badge"><?php echo h($h['status']); ?></span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

</div>

<footer class="footer">© <?php echo date('Y'); ?> Student Management System</footer>

<script>
// flash auto-dismiss after 5 seconds
const f = document.getElementById('flashMsg');
if (f) {
  setTimeout(()=> {
    f.style.opacity = '0';
    f.style.transform = 'translateY(-8px)';
    setTimeout(()=> f.remove(), 600);
  }, 5000);
}
</script>
</body>
</html>
