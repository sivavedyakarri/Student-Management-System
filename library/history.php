<?php 
// library/history.php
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

// penalty settings (reference)
$PER_DAY_FINE = 10.00;
$GRACE_DAYS   = 0;

// CSRF token
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf_token'];

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function flash_get($k){ $v = $_SESSION['flash'][$k] ?? ''; unset($_SESSION['flash'][$k]); return $v; }
$flash_ok = flash_get('ok');
$flash_err = flash_get('err');

// Build filterable query from GET
$filters = [];
$where = [];
$types = '';
$params = [];

if (!empty($_GET['student_id'])) { $where[] = 'bi.issued_to = ?'; $types .= 'i'; $params[] = intval($_GET['student_id']); $filters['student_id'] = intval($_GET['student_id']); }
if (!empty($_GET['book_id'])) { $where[] = 'bi.book_id = ?'; $types .= 'i'; $params[] = intval($_GET['book_id']); $filters['book_id'] = intval($_GET['book_id']); }
if (!empty($_GET['status'])) { $where[] = 'bi.status = ?'; $types .= 's'; $params[] = $_GET['status']; $filters['status'] = $_GET['status']; }
if (!empty($_GET['start_date'])) {
    $where[] = 'bi.issue_at >= ?';
    $types .= 's';
    $params[] = date('Y-m-d 00:00:00', strtotime($_GET['start_date']));
    $filters['start_date'] = $_GET['start_date'];
}
if (!empty($_GET['end_date'])) {
    $where[] = 'bi.issue_at <= ?';
    $types .= 's';
    $params[] = date('Y-m-d 23:59:59', strtotime($_GET['end_date']));
    $filters['end_date'] = $_GET['end_date'];
}

$where_sql = '';
if (!empty($where)) $where_sql = 'WHERE ' . implode(' AND ', $where);

// Compose query
$sql = "SELECT bi.*, sb.title AS book_title, u_to.name AS to_name, u_by.name AS by_name
        FROM book_issues bi
        LEFT JOIN subject_books sb ON bi.book_id = sb.id
        LEFT JOIN users u_to ON bi.issued_to = u_to.id
        LEFT JOIN users u_by ON bi.issued_by = u_by.id
        $where_sql
        ORDER BY bi.created_at DESC
        LIMIT 1000";

$history = [];
if ($stmt = $conn->prepare($sql)) {
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) $history[] = $r;
    $stmt->close();
}

// For "per-student chamber" quick list: group by student (show first 10 students with counts)
$student_chambers = [];
$q = $conn->query("SELECT u.id, u.name, COUNT(bi.id) AS total 
                   FROM users u 
                   LEFT JOIN book_issues bi ON bi.issued_to = u.id
                   GROUP BY u.id
                   ORDER BY u.name ASC
                   LIMIT 200");
if ($q) {
    while ($r = $q->fetch_assoc()) $student_chambers[] = $r;
}

?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>History — Library</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
/* consistent theme */
:root{ --blue:#007BFF; --green:#22c55e; --red:#dc3545; --white:#fff; --card-bg:rgba(255,255,255,0.12); --glass-border:rgba(255,255,255,0.18); --muted:#6b7280; }
*{box-sizing:border-box}
body{margin:0;font-family:'Poppins',sans-serif;background:url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;background-size:cover;color:#111;min-height:100vh;display:flex;flex-direction:column}
header{background:rgba(0,123,255,0.85);color:var(--white);padding:18px;text-align:center;position:relative}
.back-btn{position:absolute;left:16px;top:12px;background:rgba(255,255,255,0.12);color:#fff;padding:6px 10px;border-radius:6px;text-decoration:none;border:1px solid rgba(255,255,255,0.2)}
.container{width:92%;max-width:1180px;margin:26px auto;background:var(--card-bg);backdrop-filter:blur(10px);padding:22px;border-radius:14px;box-shadow:0 12px 40px rgba(0,0,0,0.25);flex:1}
.h2{font-size:1.4rem;color:#020617;margin:0 0 12px 0}
.card{background:rgba(255,255,255,0.96);padding:16px;border-radius:12px}
.form-row{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:10px}
@media(max-width:1100px){ .form-row{grid-template-columns:repeat(2,1fr)} }
@media(max-width:600px){ .form-row{grid-template-columns:1fr} }
.input, select{width:100%;padding:8px;border-radius:8px;border:1px solid #e5e7eb}
.btn{padding:9px 14px;border-radius:8px;background:var(--blue);color:#fff;border:none;cursor:pointer;font-weight:600}
.btn.ghost{background:#fff;border:1px solid #e5e7eb;color:#111827}
.table{width:100%;border-collapse:collapse;margin-top:12px;background:#fff;border-radius:8px;overflow:hidden}
.table th,.table td{padding:10px;border-bottom:1px solid #eef3ff;text-align:left;font-size:.9rem}
.table thead th{background:linear-gradient(90deg,#0f172a,#1d4ed8);color:#e5e7eb;font-size:.75rem;text-transform:uppercase}
.small{font-size:.85rem;color:var(--muted)}
.flash{padding:10px;border-radius:8px;margin-bottom:12px}
.flash.ok{background:#ecfdf5;color:#065f46}
.flash.err{background:#fff1f2;color:#991b1b}
.chambers{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px}
.chamber{background:#fff;padding:8px 10px;border-radius:8px;border:1px solid #e6eef5;min-width:160px}

/* REMOVE underlines everywhere and keep inherited colors */
a { text-decoration: none !important; color: inherit !important; }

/* ensure back button specifically keeps no underline and white text */
.back-btn { text-decoration: none !important; color: #fff !important; }

/* keep a hover visual cue (no underline) */
a:hover { opacity: 0.92; cursor: pointer; }

.footer{background:rgba(0,123,255,0.85);color:var(--white);padding:12px;text-align:center}
.no-underline a{ text-decoration:none; color:inherit; }
</style>
</head>
<body>
<header>
  <a class="back-btn" href="../<?php echo $role==='admin' ? 'admin' : 'hod'; ?>/dashboard.php">← Back</a>
  Library — Issue / Return History
</header>

<div class="container">
  <?php if ($flash_ok): ?><div class="flash ok" id="flashMsg">✔ <?php echo h($flash_ok); ?></div><?php endif; ?>
  <?php if ($flash_err): ?><div class="flash err" id="flashMsg">⚠ <?php echo h($flash_err); ?></div><?php endif; ?>

  <div class="card">
    <h3 class="h2">Filters</h3>
    <form method="get" action="history.php">
      <div class="form-row">
        <input class="input" type="number" name="student_id" placeholder="Student ID" value="<?php echo isset($filters['student_id']) ? h($filters['student_id']) : ''; ?>">
        <input class="input" type="number" name="book_id" placeholder="Book ID" value="<?php echo isset($filters['book_id']) ? h($filters['book_id']) : ''; ?>">
        <select class="input" name="status">
          <option value="">-- Status --</option>
          <option value="issued" <?php echo (isset($filters['status']) && $filters['status']=='issued') ? 'selected' : ''; ?>>Issued</option>
          <option value="returned" <?php echo (isset($filters['status']) && $filters['status']=='returned') ? 'selected' : ''; ?>>Returned</option>
          <option value="cancelled" <?php echo (isset($filters['status']) && $filters['status']=='cancelled') ? 'selected' : ''; ?>>Cancelled</option>
        </select>
        <input class="input" type="date" name="start_date" value="<?php echo isset($filters['start_date']) ? h($filters['start_date']) : ''; ?>">
        <input class="input" type="date" name="end_date" value="<?php echo isset($filters['end_date']) ? h($filters['end_date']) : ''; ?>">
        <div style="display:flex;gap:8px;align-items:center">
          <button class="btn" type="submit">Apply</button>
          <a class="btn ghost" href="history.php">Reset</a>
        </div>
      </div>
    </form>
  </div>

  <div style="height:12px"></div>

  <div class="card">
    <h3 class="h2">Student Chambers</h3>
    <div class="chambers">
      <?php if (empty($student_chambers)): ?>
        <div class="small">No students found.</div>
      <?php else: foreach ($student_chambers as $sc): ?>
        <div class="chamber no-underline">
          <div style="font-weight:600"><?php echo h($sc['name'] ?: 'ID '.(int)$sc['id']); ?></div>
          <div class="small">ID: <?php echo (int)$sc['id']; ?> • Issues: <?php echo (int)$sc['total']; ?></div>
          <div style="margin-top:8px">
            <a class="btn ghost" href="history.php?student_id=<?php echo (int)$sc['id']; ?>">View</a>
            <a class="btn" href="history.php?student_id=<?php echo (int)$sc['id']; ?>&status=returned">Returned</a>
          </div>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>

  <div style="height:12px"></div>

  <div class="card">
    <h3 class="h2">History Results (most recent first)</h3>
    <?php if (empty($history)): ?>
      <div class="small">No history records match the filters.</div>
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
            <th>Returned At</th>
            <th>Status</th>
            <th>Penalty</th>
            <th>Note</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($history as $h): ?>
            <tr>
              <td><?php echo (int)$h['id']; ?></td>
              <td>
                <?php echo h($h['book_title'] ?? '—'); ?>
                <div class="small">ID: <?php echo (int)$h['book_id']; ?></div>
              </td>
              <td><?php echo h($h['to_name'] ?? 'ID '.(int)$h['issued_to']); ?></td>
              <td><?php echo h($h['by_name'] ?? 'ID '.(int)$h['issued_by']); ?></td>
              <td><?php echo h(date('d M Y, h:i A', strtotime($h['issue_at']))); ?></td>
              <td><?php echo !empty($h['expected_return_at']) ? h(date('d M Y, h:i A', strtotime($h['expected_return_at']))) : '—'; ?></td>
              <td><?php echo !empty($h['returned_at']) ? h(date('d M Y, h:i A', strtotime($h['returned_at']))) : '—'; ?></td>
              <td><?php echo h(ucfirst($h['status'])); ?></td>
              <td>₹<?php echo number_format(floatval($h['penalty_amount'] ?? 0.0), 2); ?></td>
              <td style="max-width:260px;white-space:pre-wrap;"><?php echo h($h['note'] ?? ''); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <div style="height:12px"></div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="btn" href="add_book.php">Manage Books</a>
    <a class="btn ghost" href="issue_book.php">Issue Book</a>
    <a class="btn ghost" href="return_book.php">Return Book</a>
  </div>

</div>

<footer class="footer">© <?php echo date('Y'); ?> Student Management System</footer>

<script>
const f = document.getElementById('flashMsg');
if (f) {
  setTimeout(()=> { f.style.opacity='0'; f.style.transform='translateY(-8px)'; setTimeout(()=>f.remove(),600); }, 5000);
}
</script>
</body>
</html>
