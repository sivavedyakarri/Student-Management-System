<?php
// teacher/attendance.php
session_start();
require_once __DIR__ . '/../config/db.php';

/* Debug kosam – problem unte uncomment chey:
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
error_reporting(E_ALL);
ini_set('display_errors', 1);
*/

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'teacher') {
    header("Location: ../index.php");
    exit();
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Database connection not initialized. Check config/db.php");
}

$conn->set_charset('utf8mb4');

$teacher_id = (int)$_SESSION['user_id'];

// 1) Subjects – ideally teacher ki assign ayyina subjects matrame
$subjects = [];
$subStmt = $conn->prepare("SELECT id, name FROM subjects WHERE subject_teacher_id = ? ORDER BY name ASC");
$subStmt->bind_param("i", $teacher_id);
$subStmt->execute();
$res = $subStmt->get_result();
while ($row = $res->fetch_assoc()) {
    $subjects[] = $row;
}
$subStmt->close();

// If no subjects for this teacher, show message
if (empty($subjects)) {
    // fallback: all subjects chupinchali ante, ee block lo replace chey
    $q = $conn->query("SELECT id, name FROM subjects ORDER BY name ASC");
    while ($row = $q->fetch_assoc()) {
        $subjects[] = $row;
    }
}

// 2) Students list (all) – need students.id for attendance
$students_q = $conn->query("
    SELECT 
        s.id   AS student_id,
        s.roll_no,
        u.name AS student_name
    FROM students s
    LEFT JOIN users u ON s.user_id = u.id
    ORDER BY COALESCE(s.roll_no, '99999'), u.name
");
if (!$students_q) {
    die("Failed to load students: " . $conn->error);
}

// Date & subject from GET|POST
$attendance_date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');
$attendance_date = isset($_POST['date']) ? $_POST['date'] : $attendance_date;

$selected_subject_id = 0;
if (isset($_GET['subject_id'])) {
    $selected_subject_id = (int)$_GET['subject_id'];
}
if (isset($_POST['subject_id'])) {
    $selected_subject_id = (int)$_POST['subject_id'];
}

// Flash messages
$success = $_SESSION['att_success'] ?? '';
$error   = $_SESSION['att_error'] ?? '';
unset($_SESSION['att_success'], $_SESSION['att_error']);

// 3) Handle form submit (SAVE)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_attendance'])) {

    $attendance_date = trim($_POST['date'] ?? '');
    $selected_subject_id = (int)($_POST['subject_id'] ?? 0);
    $posted_student_ids = $_POST['student_id'] ?? [];
    $posted_status      = $_POST['status'] ?? [];
    $posted_remark      = $_POST['remark'] ?? [];

    if ($attendance_date === '') {
        $_SESSION['att_error'] = "Please select a date.";
        header("Location: attendance.php?subject_id={$selected_subject_id}&date=" . urlencode($attendance_date));
        exit();
    }
    if ($selected_subject_id <= 0) {
        $_SESSION['att_error'] = "Please select a subject.";
        header("Location: attendance.php?date=" . urlencode($attendance_date));
        exit();
    }
    if (!is_array($posted_student_ids) || count($posted_student_ids) === 0) {
        $_SESSION['att_error'] = "No students to save.";
        header("Location: attendance.php?subject_id={$selected_subject_id}&date=" . urlencode($attendance_date));
        exit();
    }

    try {
        $conn->begin_transaction();

        // Single upsert statement (INSERT ... ON DUPLICATE KEY UPDATE)
        $stmt = $conn->prepare("
            INSERT INTO attendance (student_id, subject_id, date, status, remark)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                status = VALUES(status),
                remark = VALUES(remark)
        ");
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }

        $saved = 0;

        foreach ($posted_student_ids as $sidRaw) {
            $sid = (int)$sidRaw;
            if ($sid <= 0) continue;

            $status = $posted_status[$sid] ?? 'present';
            $status = in_array($status, ['present', 'absent', 'late'], true) ? $status : 'present';

            $remark = trim($posted_remark[$sid] ?? '');
            if ($remark === '') $remark = null;

            $stmt->bind_param("iisss", $sid, $selected_subject_id, $attendance_date, $status, $remark);
            if (!$stmt->execute()) {
                throw new Exception("Failed to save for student {$sid}: " . $stmt->error);
            }
            $saved++;
        }

        $stmt->close();
        $conn->commit();

        $_SESSION['att_success'] = "Attendance saved for {$saved} students.";
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['att_error'] = "Error saving attendance: " . $e->getMessage();
    }

    header("Location: attendance.php?subject_id={$selected_subject_id}&date=" . urlencode($attendance_date));
    exit();
}

// 4) Load existing attendance for selected date + subject (for prefill)
$attendance_records = []; // [ student_id => ['status'=>..,'remark'=>..] ]
if ($attendance_date && $selected_subject_id) {
    $stmt = $conn->prepare("
        SELECT student_id, status, remark
        FROM attendance
        WHERE date = ? AND subject_id = ?
    ");
    $stmt->bind_param("si", $attendance_date, $selected_subject_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $sid = (int)$row['student_id'];
        $attendance_records[$sid] = [
            'status' => $row['status'],
            'remark' => $row['remark']
        ];
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8" />
<title>Teacher | Attendance</title>
<meta name="viewport" content="width=device-width,initial-scale=1" />
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root { --blue:#007BFF; --green:#28a745; --white:#fff; --card-bg:rgba(255,255,255,0.12); --glass-border:rgba(255,255,255,0.28); }
*{box-sizing:border-box}
body{margin:0;font-family:'Poppins',sans-serif;background:url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;background-size:cover;color:#111;min-height:100vh;display:flex;flex-direction:column;}
header{background:rgba(0,123,255,0.85);color:var(--white);text-align:center;padding:22px;font-size:1.6rem;font-weight:600;position:relative;box-shadow:0 4px 18px rgba(0,0,0,0.3)}
.back-btn{position:absolute;left:15px;top:18px;background:rgba(255,255,255,0.15);color:#fff;padding:6px 10px;border-radius:6px;text-decoration:none;font-weight:500;font-size:0.9rem;border:1px solid rgba(255,255,255,0.3);transition:0.3s;}
.back-btn:hover{background:#fff;color:#007BFF;}
.main-wrap{display:flex;justify-content:center;padding:30px 16px;flex:1}
.container{width:95%;max-width:1100px;background:var(--card-bg);border-radius:14px;padding:22px;backdrop-filter:blur(10px);box-shadow:0 12px 40px rgba(0,0,0,0.25)}
h2{color:var(--blue);margin:0 0 14px 0}
.controls{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-bottom:14px}
select,input[type="date"]{padding:8px 10px;border-radius:8px;border:1px solid rgba(0,0,0,0.06);background:#fff}
table{width:100%;border-collapse:collapse;margin-top:12px;border-radius:8px;overflow:hidden}
table th, table td{padding:12px;border-bottom:1px solid rgba(0,0,0,0.06);text-align:left;background:rgba(255,255,255,0.95)}
table th{background:rgba(0,123,255,0.08);color:#0b1720}
.row-actions{display:flex;gap:8px;justify-content:flex-end}
.success{background:#ecfdf5;color:#065f46;padding:10px;border-radius:8px;margin-bottom:12px}
.error{background:#fff1f2;color:#651a1a;padding:10px;border-radius:8px;margin-bottom:12px}
.save-row{display:flex;justify-content:flex-end;margin-top:14px}
button.btn{padding:8px 12px;border-radius:8px;border:none;background:linear-gradient(45deg,var(--blue),#0056b3);color:#fff;font-weight:600;cursor:pointer}
button.ghost{background:transparent;border:1px solid rgba(0,0,0,0.08);color:var(--blue);padding:8px 12px;border-radius:8px}
.note{color:#444;font-size:0.95rem;margin-top:8px}
footer{background:var(--blue);color:#fff;padding:12px;text-align:center;margin-top:20px}
@media(max-width:900px){ .controls{flex-direction:column;align-items:stretch} table th, table td{font-size:0.95rem} }
</style>
</head>
<body>
<header>
  <a class="back-btn" href="../teacher/dashboard.php">← Back</a>
  Teacher — Attendance
</header>

<div class="main-wrap">
  <div class="container">
    <h2>Mark Attendance</h2>

    <?php if ($success): ?>
      <div class="success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" action="attendance.php">
      <div class="controls">
        <label>
          Date:
          <input type="date" name="date" value="<?= htmlspecialchars($attendance_date) ?>" required>
        </label>

        <label>
          Subject:
          <select name="subject_id" required>
            <option value="">-- Select subject --</option>
            <?php foreach ($subjects as $s): ?>
              <option value="<?= (int)$s['id'] ?>" <?= ($selected_subject_id == $s['id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($s['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <div style="margin-left:auto" class="row-actions">
          <button type="submit" name="save_attendance" class="btn">Save Attendance</button>
          <button type="button" class="ghost" onclick="location.href='attendance.php'">Clear</button>
        </div>
      </div>

      <table>
        <thead>
          <tr>
            <th style="width:12%">Roll No</th>
            <th style="width:40%">Student Name</th>
            <th style="width:24%">Status</th>
            <th style="width:24%">Remark</th>
          </tr>
        </thead>
        <tbody>
          <?php
          if ($students_q && $students_q->num_rows > 0):
              $students_q->data_seek(0);
              while ($row = $students_q->fetch_assoc()):
                  $sid = (int)$row['student_id'];
                  $pref = $attendance_records[$sid] ?? ['status'=>'present','remark'=>''];
                  $status_val = $pref['status'] ?? 'present';
                  $remark_val = $pref['remark'] ?? '';
          ?>
          <tr>
            <td><?= htmlspecialchars($row['roll_no'] ?? '—') ?></td>
            <td><?= htmlspecialchars($row['student_name'] ?? '—') ?></td>
            <td>
              <select name="status[<?= $sid ?>]" required>
                <option value="present" <?= ($status_val === 'present') ? 'selected' : '' ?>>Present</option>
                <option value="absent"  <?= ($status_val === 'absent')  ? 'selected' : '' ?>>Absent</option>
                <option value="late"    <?= ($status_val === 'late')    ? 'selected' : '' ?>>Late</option>
              </select>
              <input type="hidden" name="student_id[]" value="<?= $sid ?>">
            </td>
            <td>
              <input type="text" name="remark[<?= $sid ?>]" value="<?= htmlspecialchars($remark_val) ?>" placeholder="Optional remark">
            </td>
          </tr>
          <?php
              endwhile;
          else:
          ?>
          <tr>
            <td colspan="4">No students found.</td>
          </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </form>

    <div class="note">Note: Attendance is saved per <b>Subject + Date + Student</b>. You can reopen the same date+subject to edit.</div>
  </div>
</div>

<footer>© <?= date('Y'); ?> Student Management System</footer>
</body>
</html>
