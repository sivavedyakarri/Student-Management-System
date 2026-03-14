<?php
// parent/download_reports.php
// Parent download reports (Marks CSV, Attendance CSV) - themed
session_start();
require_once __DIR__ . '/../config/db.php';

// sanity
if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Database connection not initialized. Check ../config/db.php");
}
$conn->set_charset('utf8mb4');

// access control
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'parent' && $_SESSION['role'] !== 'admin')) {
    header('Location: ../index.php');
    exit();
}

// parent id detection
$parent_id = 0;
if (!empty($_SESSION['parent_id'])) $parent_id = (int)$_SESSION['parent_id'];
elseif (!empty($_SESSION['user_id'])) $parent_id = (int)$_SESSION['user_id'];
elseif (!empty($_SESSION['id'])) $parent_id = (int)$_SESSION['id'];
if ($parent_id <= 0) { echo "Please login."; exit(); }

function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// fetch children
$children_stmt = $conn->prepare("
    SELECT s.id, s.roll_no, COALESCE(u.name, '') AS student_name, s.class_id
    FROM students s
    LEFT JOIN users u ON s.user_id = u.id
    WHERE s.parent_id = ?
    ORDER BY COALESCE(u.name, '') ASC
");
$children_stmt->bind_param('i', $parent_id);
$children_stmt->execute();
$children = $children_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$children_stmt->close();

// map classes
$class_map = [];
$class_ids = array_unique(array_filter(array_column($children, 'class_id')));
if (!empty($class_ids)) {
    $in = implode(',', array_map('intval', $class_ids));
    $r = $conn->query("SELECT id, class_name FROM classes WHERE id IN ($in)");
    if ($r) while ($row = $r->fetch_assoc()) $class_map[$row['id']] = $row['class_name'];
}

// Handle download actions
$action = $_GET['action'] ?? '';
$child_id = isset($_GET['child_id']) && $_GET['child_id'] !== '' ? intval($_GET['child_id']) : 0;

// helper: check child belongs to parent (or zero means all)
function child_belongs($conn, $child_id, $parent_id) {
    if ($child_id === 0) return true;
    $s = $conn->prepare("SELECT id FROM students WHERE id = ? AND parent_id = ? LIMIT 1");
    $s->bind_param('ii', $child_id, $parent_id);
    $s->execute();
    $r = $s->get_result()->fetch_assoc();
    $s->close();
    return (bool)$r;
}

// CSV streaming helpers
function send_csv_headers($filename) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    // disable caching
    header('Pragma: no-cache');
    header('Expires: 0');
}

// Download marks CSV
if ($action === 'download_marks') {
    if (!child_belongs($conn, $child_id, $parent_id)) {
        $_SESSION['flash_error'] = "Selected child not linked to your account.";
        header("Location: " . strtok($_SERVER['REQUEST_URI'], '?'));
        exit();
    }

    // build query: join marks -> subjects -> students -> users -> classes
    $sql = "SELECT m.id AS mark_id, m.student_id, COALESCE(u.name,'') AS student_name, s.roll_no, c.class_name, sub.name AS subject_name,
                   m.exam_name, m.marks_obtained, m.total_marks, m.exam_date, m.created_at
            FROM marks m
            LEFT JOIN subjects sub ON m.subject_id = sub.id
            LEFT JOIN students s ON m.student_id = s.id
            LEFT JOIN users u ON s.user_id = u.id
            LEFT JOIN classes c ON s.class_id = c.id
            WHERE s.parent_id = ?";

    $types = 'i';
    $params = [$parent_id];
    if ($child_id > 0) {
        $sql .= " AND m.student_id = ?";
        $types .= 'i';
        $params[] = $child_id;
    }
    $sql .= " ORDER BY s.id ASC, m.exam_date ASC, m.id ASC";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['flash_error'] = "Failed to prepare marks query.";
        header("Location: " . strtok($_SERVER['REQUEST_URI'], '?'));
        exit();
    }
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows === 0) {
        $_SESSION['flash_error'] = "No marks found for selected child(s).";
        $stmt->close();
        header("Location: " . strtok($_SERVER['REQUEST_URI'], '?'));
        exit();
    }

    // stream CSV
    $filename = 'marks_' . ($child_id ? 'student_'.$child_id : 'all') . '_' . date('Ymd_His') . '.csv';
    send_csv_headers($filename);
    $out = fopen('php://output', 'w');
    // BOM for Excel compatibility
    fwrite($out, "\xEF\xBB\xBF");
    // header
    fputcsv($out, ['Student ID','Student Name','Roll No','Class','Subject','Exam Name','Marks Obtained','Total Marks','Exam Date','Recorded At']);
    while ($r = $res->fetch_assoc()) {
        fputcsv($out, [
            $r['student_id'],
            $r['student_name'],
            $r['roll_no'],
            $r['class_name'],
            $r['subject_name'],
            $r['exam_name'],
            $r['marks_obtained'],
            $r['total_marks'],
            $r['exam_date'],
            $r['created_at']
        ]);
    }
    fclose($out);
    $stmt->close();
    exit();
}

// Download attendance CSV
if ($action === 'download_attendance') {
    if (!child_belongs($conn, $child_id, $parent_id)) {
        $_SESSION['flash_error'] = "Selected child not linked to your account.";
        header("Location: " . strtok($_SERVER['REQUEST_URI'], '?'));
        exit();
    }

    $sql = "SELECT a.id AS att_id, a.student_id, COALESCE(u.name,'') AS student_name, s.roll_no, c.class_name, a.date, a.status, a.remark
            FROM attendance a
            LEFT JOIN students s ON a.student_id = s.id
            LEFT JOIN users u ON s.user_id = u.id
            LEFT JOIN classes c ON s.class_id = c.id
            WHERE s.parent_id = ?";

    $types = 'i';
    $params = [$parent_id];
    if ($child_id > 0) {
        $sql .= " AND a.student_id = ?";
        $types .= 'i';
        $params[] = $child_id;
    }
    $sql .= " ORDER BY s.id ASC, a.date ASC, a.id ASC";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $_SESSION['flash_error'] = "Failed to prepare attendance query.";
        header("Location: " . strtok($_SERVER['REQUEST_URI'], '?'));
        exit();
    }
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows === 0) {
        $_SESSION['flash_error'] = "No attendance records found for selected child(s).";
        $stmt->close();
        header("Location: " . strtok($_SERVER['REQUEST_URI'], '?'));
        exit();
    }

    $filename = 'attendance_' . ($child_id ? 'student_'.$child_id : 'all') . '_' . date('Ymd_His') . '.csv';
    send_csv_headers($filename);
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Student ID','Student Name','Roll No','Class','Date','Status','Remark']);
    while ($r = $res->fetch_assoc()) {
        fputcsv($out, [
            $r['student_id'],
            $r['student_name'],
            $r['roll_no'],
            $r['class_name'],
            $r['date'],
            $r['status'],
            $r['remark']
        ]);
    }
    fclose($out);
    $stmt->close();
    exit();
}

// flash messages for UI
$success = '';
$errors = [];
if (!empty($_SESSION['flash_success'])) { $success = $_SESSION['flash_success']; unset($_SESSION['flash_success']); }
if (!empty($_SESSION['flash_error'])) { $errors[] = $_SESSION['flash_error']; unset($_SESSION['flash_error']); }

?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Download Reports</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root{ --blue:#007BFF; --blue-dark:#0056b3; --glass-border: rgba(255,255,255,0.28); }
*{box-sizing:border-box}
body{
  margin:0;
  font-family:'Poppins',sans-serif;
  background: url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;
  background-size:cover;
  color:#111;
  display:flex;
  flex-direction:column;
  min-height:100vh;
}
header{ background:var(--blue); color:#fff; padding:18px; text-align:center; font-weight:600; position:relative }
.back-btn{ position:absolute; left:16px; top:12px; background:rgba(255,255,255,0.12); color:#fff; padding:6px 10px; border-radius:6px; text-decoration:none; border:1px solid rgba(255,255,255,0.2) }

.main-wrap{ display:flex; justify-content:center; padding:28px 16px; flex:1 }
.container{ width:95%; max-width:1100px; background: rgba(255,255,255,0.12); border-radius:12px; padding:18px; backdrop-filter: blur(8px); box-shadow:0 10px 30px rgba(10,30,60,0.08) }

.card{ background: rgba(255,255,255,0.95); padding:16px; border-radius:10px; border:1px solid rgba(0,0,0,0.03) }
.controls{ display:flex; gap:10px; align-items:center; margin-bottom:12px; flex-wrap:wrap }
select,input{ padding:8px 10px; border-radius:8px; border:1px solid #e6eef5; background:#fff; min-width:180px }
.label{ font-weight:600; color:var(--blue); margin-bottom:6px; display:block }
.btn{ display:inline-block; padding:10px 14px; border-radius:8px; background:linear-gradient(45deg,var(--blue),var(--blue-dark)); color:#fff; font-weight:600; border:none; cursor:pointer; text-decoration:none }
.btn.secondary{ background:transparent; color:var(--blue); border:1px solid #e6eef5 }
.small{ color:#666; font-size:0.95rem }
.alert{ padding:10px; border-radius:8px; margin-bottom:12px; opacity:1; transition: opacity 0.5s; }
.alert.success{ background:#ecfdf5; color:#065f46 }
.alert.error{ background:#fff1f2; color:#651a1a }
.note{ font-size:0.9rem; color:#666; margin-top:8px }
.actions{ display:flex; gap:10px; flex-wrap:wrap; margin-top:12px }
</style>
</head>
<body>
<header>
  <a class="back-btn" href="dashboard.php">← Back</a>
  Download Reports
</header>

<div class="main-wrap">
  <div class="container card">
    <h2 style="margin-top:0;color:var(--blue)">Download Student Reports</h2>

    <?php if (!empty($errors)): ?>
      <div class="alert error"><?php foreach ($errors as $err) echo e($err) . "<br>"; ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
      <div class="alert success"><?php echo e($success); ?></div>
    <?php endif; ?>

    <div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">
      <div style="min-width:260px">
        <label class="label">Select child</label>
        <form id="childForm" method="get" action="">
          <select name="child_id" onchange="document.getElementById('childForm').submit()">
            <option value="">— All children —</option>
            <?php foreach ($children as $ch): $cid = (int)$ch['id']; ?>
              <option value="<?php echo $cid; ?>" <?php echo (isset($child_id) && $child_id==$cid) ? 'selected' : ''; ?>>
                <?php echo e($ch['student_name']) . ' — ' . e($ch['roll_no']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </form>
        <div class="small" style="margin-top:8px">Class: <?php echo e($class_map[$children[0]['class_id']] ?? '—'); ?></div>
      </div>

      <div style="margin-left:auto" class="actions">
        <a class="btn" href="?action=download_marks<?php echo $child_id ? '&child_id='.intval($child_id) : ''; ?>">Download Marks CSV</a>
        <a class="btn secondary" href="?action=download_attendance<?php echo $child_id ? '&child_id='.intval($child_id) : ''; ?>">Download Attendance CSV</a>
      </div>
    </div>

    <hr style="margin:18px 0;border:none;border-top:1px solid rgba(0,0,0,0.04)">

    <div>
      <h4 style="margin:6px 0;color:var(--blue)">Notes</h4>
      <ul>
        <li class="small">CSV files include all records available in the database for the selected child(s).</li>
        <li class="small">If you choose <strong>All children</strong>, the report contains rows for each child linked to your account.</li>
        <li class="small">If no data is available, you’ll receive a message instead of a download.</li>
      </ul>
    </div>
  </div>
</div>

<footer style="background:var(--blue);color:#fff;padding:12px;text-align:center;">
  &copy; <?php echo date('Y'); ?> Student Management System
</footer>

<!-- auto-hide alerts -->
<script>
document.addEventListener("DOMContentLoaded", function() {
    const alerts = document.querySelectorAll(".alert");
    if (alerts.length > 0) {
        setTimeout(() => {
            alerts.forEach(a => {
                a.style.transition = "opacity 0.5s, transform 0.5s";
                a.style.opacity = "0";
                a.style.transform = "translateY(-8px)";
                setTimeout(() => { try { a.remove(); } catch(e){} }, 600);
            });
        }, 5000);
    }
});
</script>
</body>
</html>
