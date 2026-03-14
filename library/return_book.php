<?php
// library/return_book.php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($conn) || !($conn instanceof mysqli)) die("DB not initialized");

// Access control: only hod or admin
$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['user_id']) || !in_array($role, ['hod','admin'])) {
    header("Location: ../index.php");
    exit();
}
$conn->set_charset('utf8mb4');

// penalty settings (same as student; change if needed)
$PER_DAY_FINE = 10.00; // ₹ per late day
$GRACE_DAYS   = 0;     // days grace

// CSRF token (reuse)
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf_token'];

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function flash_set($k,$v){ $_SESSION['flash'][$k] = $v; }
function flash_get($k){ $v = $_SESSION['flash'][$k] ?? ''; unset($_SESSION['flash'][$k]); return $v; }

$flash_ok = flash_get('ok');
$flash_err = flash_get('err');

// Helpers
function fetch_issue_by_filters($conn, $filters=[]){
    // Build dynamic query for active issues
    $conds = ["bi.status = 'issued'"];
    $types = '';
    $params = [];

    if (!empty($filters['issue_id'])) { $conds[] = 'bi.id = ?'; $types .= 'i'; $params[] = intval($filters['issue_id']); }
    if (!empty($filters['student_id'])) { $conds[] = 'bi.issued_to = ?'; $types .= 'i'; $params[] = intval($filters['student_id']); }
    if (!empty($filters['book_id'])) { $conds[] = 'bi.book_id = ?'; $types .= 'i'; $params[] = intval($filters['book_id']); }

    $sql = "SELECT bi.*, sb.title AS book_title, u_to.name AS to_name, u_by.name AS by_name
            FROM book_issues bi
            LEFT JOIN subject_books sb ON bi.book_id = sb.id
            LEFT JOIN users u_to ON bi.issued_to = u_to.id
            LEFT JOIN users u_by ON bi.issued_by = u_by.id
            WHERE " . implode(' AND ', $conds) . "
            ORDER BY bi.issue_at DESC
            LIMIT 500";

    if ($stmt = $conn->prepare($sql)) {
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        $stmt->close();
        return $rows;
    } else {
        return [];
    }
}

// Handle return action (HOD/Admin returning a book)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['return_issue'])) {
    if (!isset($_POST['csrf']) || $_POST['csrf'] !== $csrf) {
        flash_set('err', "Invalid CSRF token.");
        header("Location: return_book.php");
        exit();
    }

    $issue_id = intval($_POST['issue_id'] ?? 0);
    $returned_at_raw = trim($_POST['returned_at'] ?? '');
    $note = trim($_POST['note'] ?? '');

    if ($issue_id <= 0) {
        flash_set('err', "Invalid issue id.");
        header("Location: return_book.php");
        exit();
    }

    // fetch issue
    $st = $conn->prepare("SELECT * FROM book_issues WHERE id = ? LIMIT 1");
    if (!$st) { flash_set('err', "DB error."); header("Location: return_book.php"); exit(); }
    $st->bind_param('i', $issue_id);
    $st->execute();
    $issue = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$issue) { flash_set('err', "Issue not found."); header("Location: return_book.php"); exit(); }
    if ($issue['status'] !== 'issued') { flash_set('err', "This issue is not active."); header("Location: return_book.php"); exit(); }

    $returned_at = $returned_at_raw ? date('Y-m-d H:i:s', strtotime($returned_at_raw)) : date('Y-m-d H:i:s');

    // compute penalty
    $penalty = 0.00;
    if (!empty($issue['expected_return_at'])) {
        $exp_ts = strtotime($issue['expected_return_at']);
        $ret_ts = strtotime($returned_at);
        if ($ret_ts > $exp_ts) {
            $seconds_late = $ret_ts - $exp_ts;
            $days_late = (int) ceil($seconds_late / 86400);
            $effective_days = max(0, $days_late - intval($GRACE_DAYS));
            $penalty = $effective_days * floatval($PER_DAY_FINE);
        }
    }

    // perform update: set returned_at, returned_by (current user), penalty_amount, status = returned, append note
    $returned_by = intval($_SESSION['user_id']);
    $final_note = trim(($issue['note'] ?? '') . ($note ? "\n(HOD note) " . $note : ''));

    $up = $conn->prepare("UPDATE book_issues SET returned_at = ?, returned_by = ?, penalty_amount = ?, status = 'returned', note = ? WHERE id = ? LIMIT 1");
    if (!$up) { flash_set('err', "DB error: " . h($conn->error)); header("Location: return_book.php"); exit(); }
    // types: s d i s i -> 'sdisi' but penalty is decimal => 'sdiss' is wrong. Correct types: returned_at (s), penalty (d), returned_by (i), note (s), id(i)
    // We'll bind in order: returned_at (s), returned_by (i), penalty (d), note (s), id (i)
    $up->bind_param('sidsi', $returned_at, $returned_by, $penalty, $final_note, $issue_id);
    if ($up->execute()) {
        flash_set('ok', "Book returned successfully. Penalty: ₹" . number_format($penalty,2));
    } else {
        flash_set('err', "Failed to mark returned: " . h($up->error));
    }
    $up->close();
    header("Location: return_book.php");
    exit();
}

// Fetch active issues with optional filters from GET
$filters = [
    'issue_id' => isset($_GET['issue_id']) ? intval($_GET['issue_id']) : 0,
    'student_id' => isset($_GET['student_id']) ? intval($_GET['student_id']) : 0,
    'book_id' => isset($_GET['book_id']) ? intval($_GET['book_id']) : 0
];
$active_issues = fetch_issue_by_filters($conn, $filters);

?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Return Book — Library</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
/* same theme as other library pages */
:root{ --blue:#007BFF; --green:#22c55e; --red:#dc3545; --white:#fff; --card-bg:rgba(255,255,255,0.12); --glass-border:rgba(255,255,255,0.18); --muted:#6b7280; }
*{box-sizing:border-box}
body{margin:0;font-family:'Poppins',sans-serif;background:url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;background-size:cover;color:#111;min-height:100vh;display:flex;flex-direction:column}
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
a{ text-decoration:none; color:inherit; }
.footer{background:rgba(0,123,255,0.85);color:var(--white);padding:12px;text-align:center}
.badge{display:inline-block;padding:4px 8px;border-radius:8px;font-size:.78rem}
</style>
</head>
<body>
<header>
  <a class="back-btn" href="../<?php echo $role==='admin' ? 'admin' : 'hod'; ?>/dashboard.php">← Back</a>
  Library — Return Book
</header>

<div class="container">
  <?php if ($flash_ok): ?><div class="flash ok" id="flashMsg">✔ <?php echo h($flash_ok); ?></div><?php endif; ?>
  <?php if ($flash_err): ?><div class="flash err" id="flashMsg">⚠ <?php echo h($flash_err); ?></div><?php endif; ?>

  <div class="card">
    <h3 class="h2">Search Active Issues (to return)</h3>
    <form method="get" action="return_book.php" style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
      <input class="input" type="number" name="issue_id" placeholder="Issue ID">
      <input class="input" type="number" name="student_id" placeholder="Student ID">
      <input class="input" type="number" name="book_id" placeholder="Book ID">
      <div style="display:flex;gap:8px;align-items:center">
        <button class="btn" type="submit">Search</button>
        <a class="btn ghost" href="return_book.php">Reset</a>
      </div>
    </form>
  </div>

  <div style="height:16px"></div>

  <div class="card">
    <h3 class="h2">Active Issued Books</h3>
    <?php if (empty($active_issues)): ?>
      <div class="small">No active issued books match your search.</div>
    <?php else: ?>
      <table class="table" role="table">
        <thead>
          <tr><th>#</th><th>Book</th><th>Issued To</th><th>Issued By</th><th>Issue At</th><th>Expected Return</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($active_issues as $ai): ?>
            <tr>
              <td><?php echo (int)$ai['id']; ?></td>
              <td>
                <div style="font-weight:600"><?php echo h($ai['book_title'] ?? '—'); ?></div>
                <div class="small">Book ID: <?php echo (int)$ai['book_id']; ?></div>
              </td>
              <td><?php echo h($ai['to_name'] ?? 'ID '.(int)$ai['issued_to']); ?></td>
              <td><?php echo h($ai['by_name'] ?? 'ID '.(int)$ai['issued_by']); ?></td>
              <td><?php echo h(date('d M Y, h:i A', strtotime($ai['issue_at']))); ?></td>
              <td><?php echo h(date('d M Y, h:i A', strtotime($ai['expected_return_at']))); ?></td>
              <td>
                <!-- Return modal / inline form -->
                <form method="post" action="return_book.php" style="display:flex;flex-direction:column;gap:6px;min-width:220px">
                  <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
                  <input type="hidden" name="issue_id" value="<?php echo (int)$ai['id']; ?>">
                  <input class="input" type="datetime-local" name="returned_at" value="<?php echo date('Y-m-d\TH:i', time()); ?>">
                  <input class="input" type="text" name="note" placeholder="Optional note">
                  <div style="display:flex;gap:6px">
                    <button class="btn" type="submit" name="return_issue">Return Now</button>
                  </div>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <div style="height:14px"></div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="btn" href="issue_book.php">Issue Book</a>
    <a class="btn ghost" href="history.php">View History</a>
    <a class="btn ghost" href="add_book.php">Manage Books</a>
  </div>

</div>

<footer class="footer">© <?php echo date('Y'); ?> Student Management System</footer>

<script>
// flash auto-dismiss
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
