<?php
// student/library.php — Student side: view available books, issue & return for themselves
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($conn) || !($conn instanceof mysqli)) die("DB not initialized");

// Only students
$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['user_id']) || $role !== 'student') {
    header("Location: ../index.php");
    exit();
}
$student_id = intval($_SESSION['user_id']);
$conn->set_charset('utf8mb4');

// Penalty settings (change as needed)
$PER_DAY_FINE = 10.00;   // ₹ per late day
$GRACE_DAYS   = 0;       // allowed days after expected_return_at before fine applies

// CSRF (shared pattern)
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf_token'];

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function flash_set($k, $v){ $_SESSION['flash'][$k] = $v; }
function flash_get($k){ $v = $_SESSION['flash'][$k] ?? ''; unset($_SESSION['flash'][$k]); return $v; }

$flash_ok = flash_get('ok');
$flash_err = flash_get('err');

// ---- Helpers ----
function book_is_available($conn, $bid){
    $st = $conn->prepare("SELECT id FROM book_issues WHERE book_id = ? AND status = 'issued' LIMIT 1");
    if (!$st) return false;
    $st->bind_param('i', $bid);
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    return empty($r);
}

function fetch_available_books($conn, $limit = 200) {
    $books = [];
    $q = $conn->prepare("
      SELECT sb.* 
      FROM subject_books sb
      LEFT JOIN (
        SELECT DISTINCT book_id FROM book_issues WHERE status = 'issued'
      ) bi ON sb.id = bi.book_id
      WHERE bi.book_id IS NULL
      ORDER BY sb.created_at DESC
      LIMIT ?
    ");
    if ($q) {
        $q->bind_param('i', $limit);
        $q->execute();
        $res = $q->get_result();
        while ($r = $res->fetch_assoc()) $books[] = $r;
        $q->close();
    }
    return $books;
}

function fetch_my_active($conn, $student_id) {
    $rows = [];
    $q2 = $conn->prepare("SELECT bi.*, sb.title AS book_title FROM book_issues bi LEFT JOIN subject_books sb ON bi.book_id = sb.id WHERE bi.issued_to = ? AND bi.status = 'issued' ORDER BY bi.issue_at DESC");
    if ($q2) {
        $q2->bind_param('i', $student_id);
        $q2->execute();
        $res = $q2->get_result();
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        $q2->close();
    }
    return $rows;
}

function fetch_my_history($conn, $student_id, $limit = 100) {
    $rows = [];
    $q3 = $conn->prepare("SELECT bi.*, sb.title AS book_title FROM book_issues bi LEFT JOIN subject_books sb ON bi.book_id = sb.id WHERE bi.issued_to = ? ORDER BY bi.created_at DESC LIMIT ?");
    if ($q3) {
        $q3->bind_param('ii', $student_id, $limit);
        $q3->execute();
        $res = $q3->get_result();
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        $q3->close();
    }
    return $rows;
}

// Default datasets
$available_books = fetch_available_books($conn);
$my_active = fetch_my_active($conn, $student_id);
$my_history = fetch_my_history($conn, $student_id);

// convenient defaults for forms
$default_expected_return = date('Y-m-d\TH:i', strtotime('+7 days'));

// ---- Handle student issue request ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'issue') {
    if (!isset($_POST['csrf']) || $_POST['csrf'] !== $csrf) {
        flash_set('err', "Invalid CSRF token.");
        header("Location: library.php");
        exit();
    }
    $book_id = intval($_POST['book_id'] ?? 0);
    $expected_return_raw = trim($_POST['expected_return_at'] ?? '');
    $note = trim($_POST['note'] ?? '');

    if ($book_id <= 0) {
        flash_set('err', "Enter a valid Book ID.");
        header("Location: library.php");
        exit();
    }
    // check book exists
    $st = $conn->prepare("SELECT id, title FROM subject_books WHERE id = ? LIMIT 1");
    if (!$st) { flash_set('err', "DB error."); header("Location: library.php"); exit(); }
    $st->bind_param('i', $book_id);
    $st->execute();
    $book = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$book) { flash_set('err', "Book ID not found."); header("Location: library.php"); exit(); }

    // availability
    if (!book_is_available($conn, $book_id)) {
        flash_set('err', "Sorry, this book is not available right now.");
        header("Location: library.php");
        exit();
    }
    if (!$expected_return_raw) {
        flash_set('err', "Please select expected return date/time.");
        header("Location: library.php");
        exit();
    }
    $expected_return_at = date('Y-m-d H:i:s', strtotime($expected_return_raw));
    $issue_at = date('Y-m-d H:i:s');

    // insert issue: issued_by = student_id, issued_to = student_id
    $ins = $conn->prepare("INSERT INTO book_issues (book_id, issued_by, issued_to, issue_at, expected_return_at, status, note, created_at) VALUES (?, ?, ?, ?, ?, 'issued', ?, NOW())");
    if (!$ins) { flash_set('err', "DB error: " . h($conn->error)); header("Location: library.php"); exit(); }
    $ins->bind_param('iiisss', $book_id, $student_id, $student_id, $issue_at, $expected_return_at, $note);
    if ($ins->execute()) {
        flash_set('ok', "Book issued successfully: " . h($book['title']));
    } else {
        flash_set('err', "Failed to issue: " . h($ins->error));
    }
    $ins->close();

    // refresh lists
    $available_books = fetch_available_books($conn);
    $my_active = fetch_my_active($conn, $student_id);
    $my_history = fetch_my_history($conn, $student_id);

    header("Location: library.php");
    exit();
}

// ---- Handle student return request (student returns their own active issue) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'return') {
    if (!isset($_POST['csrf']) || $_POST['csrf'] !== $csrf) {
        flash_set('err', "Invalid CSRF token.");
        header("Location: library.php");
        exit();
    }
    $issue_id = intval($_POST['issue_id'] ?? 0);
    $returned_at_raw = trim($_POST['returned_at'] ?? '');

    if ($issue_id <= 0) { flash_set('err', "Invalid issue id."); header("Location: library.php"); exit(); }
    // fetch issue and verify ownership
    $st = $conn->prepare("SELECT * FROM book_issues WHERE id = ? AND issued_to = ? LIMIT 1");
    if (!$st) { flash_set('err', "DB error."); header("Location: library.php"); exit(); }
    $st->bind_param('ii', $issue_id, $student_id);
    $st->execute();
    $issue = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$issue) { flash_set('err', "Issue not found or not yours."); header("Location: library.php"); exit(); }
    if ($issue['status'] !== 'issued') { flash_set('err', "This issue is not active."); header("Location: library.php"); exit(); }

    $returned_at = $returned_at_raw ? date('Y-m-d H:i:s', strtotime($returned_at_raw)) : date('Y-m-d H:i:s');

    // compute penalty
    $penalty = 0.00;
    if (!empty($issue['expected_return_at'])) {
        $exp_ts = strtotime($issue['expected_return_at']);
        $ret_ts = strtotime($returned_at);
        if ($ret_ts > $exp_ts) {
            $seconds_late = $ret_ts - $exp_ts;
            $days_late = (int) ceil($seconds_late / 86400); // partial day counts as a day
            $effective_days = max(0, $days_late - intval($GRACE_DAYS));
            $penalty = $effective_days * floatval($PER_DAY_FINE);
        }
    }

    // update issue row: returned_at, returned_by(student), penalty, status = returned
    $up = $conn->prepare("UPDATE book_issues SET returned_at = ?, returned_by = ?, penalty_amount = ?, status = 'returned' WHERE id = ? AND issued_to = ?");
    if (!$up) { flash_set('err', "DB error: " . h($conn->error)); header("Location: library.php"); exit(); }
    // types: s d i i i  -> 'sdiii'
    $up->bind_param('sdiii', $returned_at, $student_id, $penalty, $issue_id, $student_id);
    if ($up->execute()) {
        $msg = "Book returned successfully.";
        if ($penalty > 0) $msg .= " Penalty: ₹" . number_format($penalty,2);
        flash_set('ok', $msg);
    } else {
        flash_set('err', "Failed to return: " . h($up->error));
    }
    $up->close();

    // refresh lists
    $available_books = fetch_available_books($conn);
    $my_active = fetch_my_active($conn, $student_id);
    $my_history = fetch_my_history($conn, $student_id);

    header("Location: library.php");
    exit();
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Library — My Books</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root{ --blue:#007BFF; --green:#22c55e; --red:#dc3545; --white:#fff; --card-bg:rgba(255,255,255,0.12); --glass-border:rgba(255,255,255,0.18); --muted:#6b7280; }
*{box-sizing:border-box}
body{margin:0;font-family:'Poppins',sans-serif;background: url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;background-size:cover;color:#111;min-height:100vh;display:flex;flex-direction:column}
header{background:rgba(0,123,255,0.85);color:var(--white);padding:18px;text-align:center;position:relative}
.back-btn{position:absolute;left:16px;top:12px;background:rgba(255,255,255,0.12);color:#fff;padding:6px 10px;border-radius:6px;text-decoration:none;border:1px solid rgba(255,255,255,0.2)}
.container{width:92%;max-width:1180px;margin:26px auto;background:var(--card-bg);backdrop-filter:blur(10px);padding:22px;border-radius:14px;box-shadow:0 12px 40px rgba(0,0,0,0.25);flex:1}
.h2{font-size:1.4rem;color:#020617;margin:0 0 12px 0}
.card{background:rgba(255,255,255,0.96);padding:16px;border-radius:12px}
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px}
@media(max-width:780px){ .form-row{grid-template-columns:1fr} }
.input, textarea, select{width:100%;padding:8px;border-radius:8px;border:1px solid #e5e7eb}
.btn{padding:9px 14px;border-radius:8px;background:var(--blue);color:#fff;border:none;cursor:pointer;font-weight:600}
.btn.ghost{background:#fff;border:1px solid #e5e7eb;color:#111827}
.table{width:100%;border-collapse:collapse;margin-top:12px;background:#fff;border-radius:8px;overflow:hidden}
.table th,.table td{padding:10px;border-bottom:1px solid #eef3ff;text-align:left;font-size:.9rem}
.table thead th{background:linear-gradient(90deg,#0f172a,#1d4ed8);color:#e5e7eb;font-size:.75rem;text-transform:uppercase}
.small{font-size:.85rem;color:var(--muted)}
.flash{padding:10px;border-radius:8px;margin-bottom:12px}
.flash.ok{background:#ecfdf5;color:#065f46}
.flash.err{background:#fff1f2;color:#991b1b}
a{ text-decoration:none; color:inherit; } /* remove underline and keep text color */
.footer{background:rgba(0,123,255,0.85);color:var(--white);padding:12px;text-align:center}
.badge{display:inline-block;padding:4px 8px;border-radius:8px;font-size:.78rem}
.badge-available{background:#e6ffed;color:#11632a}
.badge-issued{background:#fff4e6;color:#7a4b00}
.form-inline{display:flex;gap:6px;align-items:center}
.form-inline input[type="datetime-local"]{padding:6px;border-radius:6px;border:1px solid #e5e7eb}
</style>
</head>
<body>
<header>
  <a class="back-btn" href="../student/dashboard.php">← Back</a>
  Library — My Account
</header>

<div class="container">
  <?php if ($flash_ok): ?><div class="flash ok" id="flashMsg">✔ <?php echo h($flash_ok); ?></div><?php endif; ?>
  <?php if ($flash_err): ?><div class="flash err" id="flashMsg">⚠ <?php echo h($flash_err); ?></div><?php endif; ?>

  <div class="card">
    <h3 class="h2">Available Books</h3>
    <?php if (empty($available_books)): ?>
      <div class="small">No books available right now.</div>
    <?php else: ?>
      <table class="table" role="table">
        <thead>
          <tr><th>#</th><th>Title</th><th>Author</th><th>Year/Sem</th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($available_books as $b): ?>
            <tr>
              <td><?php echo (int)$b['id']; ?></td>
              <td style="font-weight:600"><?php echo h($b['title']); ?></td>
              <td><?php echo h($b['author']); ?></td>
              <td><?php echo ($b['year'] ? h($b['year']) : '-') . ($b['sem'] ? ' / '.h($b['sem']) : ''); ?></td>
              <td>
                <!-- Issue quick form: choose expected return date and issue -->
                <form method="post" action="library.php" class="form-inline" style="margin:0;">
                  <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
                  <input type="hidden" name="action" value="issue">
                  <input type="hidden" name="book_id" value="<?php echo (int)$b['id']; ?>">
                  <input type="datetime-local" name="expected_return_at" required value="<?php echo $default_expected_return; ?>">
                  <button class="btn" type="submit">Issue</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <div style="height:16px"></div>

  <div class="card">
    <h3 class="h2">My Active Issues</h3>
    <?php if (empty($my_active)): ?>
      <div class="small">You have no active issued books.</div>
    <?php else: ?>
      <table class="table">
        <thead><tr><th>Issue ID</th><th>Book</th><th>Issued At</th><th>Expected Return</th><th>Action</th></tr></thead>
        <tbody>
          <?php foreach ($my_active as $ai): ?>
            <tr>
              <td><?php echo (int)$ai['id']; ?></td>
              <td><?php echo h($ai['book_title'] ?? 'ID '.(int)$ai['book_id']); ?></td>
              <td><?php echo h(date('d M Y, h:i A', strtotime($ai['issue_at']))); ?></td>
              <td><?php echo h(date('d M Y, h:i A', strtotime($ai['expected_return_at']))); ?></td>
              <td>
                <form method="post" action="library.php" style="display:inline-block;margin:0;">
                  <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
                  <input type="hidden" name="action" value="return">
                  <input type="hidden" name="issue_id" value="<?php echo (int)$ai['id']; ?>">
                  <input type="hidden" name="returned_at" value="<?php echo date('Y-m-d H:i:s'); ?>">
                  <button class="btn ghost" type="submit">Return</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <div style="height:16px"></div>

  <div class="card">
    <h3 class="h2">My Borrowing History</h3>
    <?php if (empty($my_history)): ?>
      <div class="small">No history yet.</div>
    <?php else: ?>
      <table class="table">
        <thead><tr><th>#</th><th>Book</th><th>Issue At</th><th>Returned At</th><th>Status</th><th>Penalty</th></tr></thead>
        <tbody>
          <?php foreach ($my_history as $h): ?>
            <tr>
              <td><?php echo (int)$h['id']; ?></td>
              <td><?php echo h($h['book_title'] ?? 'ID '.(int)$h['book_id']); ?></td>
              <td><?php echo h(date('d M Y, h:i A', strtotime($h['issue_at']))); ?></td>
              <td><?php echo $h['returned_at'] ? h(date('d M Y, h:i A', strtotime($h['returned_at']))) : '—'; ?></td>
              <td><?php echo h(ucfirst($h['status'])); ?></td>
              <td>₹<?php echo number_format(floatval($h['penalty_amount'] ?? 0.0), 2); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

</div>

<footer class="footer">© <?php echo date('Y'); ?> Student Management System</footer>

<script>
// auto-dismiss flash after 5 seconds
const f = document.getElementById('flashMsg');
if (f) {
  setTimeout(()=> { f.style.opacity='0'; f.style.transform='translateY(-8px)'; setTimeout(()=>f.remove(),600); }, 5000);
}
</script>
</body>
</html>
