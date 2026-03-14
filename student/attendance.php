<?php
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'student') {
    header("Location: ../login.php");
    exit();
}

$login_user_id = (int)$_SESSION['user_id'];

/* users.id → students.id */
$stmt = $conn->prepare("SELECT id FROM students WHERE user_id = ?");
$stmt->bind_param("i", $login_user_id);
$stmt->execute();
$stmt->bind_result($student_id);
if (!$stmt->fetch()) {
    $stmt->close();
    die("Student profile not found for this user.");
}
$stmt->close();

/* Subjects list */
$subjects_res = $conn->query("SELECT id, name, year, semester FROM subjects ORDER BY year, semester, name");
if (!$subjects_res) {
    die("Failed to load subjects: " . $conn->error);
}

/* Attendance calculations */
$attendance_data = [];
$total_present = 0;
$total_classes = 0;

while ($sub = $subjects_res->fetch_assoc()) {
    $subject_id = (int)$sub['id'];

    // Total classes
    $stmt = $conn->prepare("
        SELECT COUNT(*) 
        FROM attendance 
        WHERE student_id = ? AND subject_id = ?
    ");
    $stmt->bind_param("ii", $student_id, $subject_id);
    $stmt->execute();
    $stmt->bind_result($subject_total);
    $stmt->fetch();
    $stmt->close();

    // Present classes
    $stmt = $conn->prepare("
        SELECT COUNT(*) 
        FROM attendance 
        WHERE student_id = ? AND subject_id = ? AND status = 'present'
    ");
    $stmt->bind_param("ii", $student_id, $subject_id);
    $stmt->execute();
    $stmt->bind_result($subject_present);
    $stmt->fetch();
    $stmt->close();

    $percentage = $subject_total > 0 ? ($subject_present / $subject_total) * 100 : 0;

    $attendance_data[] = [
        'subject_name' => $sub['name'],
        'present'      => (int)$subject_present,
        'total'        => (int)$subject_total,
        'percentage'   => $percentage
    ];

    $total_present  += (int)$subject_present;
    $total_classes  += (int)$subject_total;
}

/* Overall */
$overall_percentage = $total_classes > 0 ? ($total_present / $total_classes) * 100 : 0;

if ($overall_percentage >= 90) {
    $medal = "🥇 Gold Medal";
} elseif ($overall_percentage >= 75) {
    $medal = "🥈 Silver Medal";
} elseif ($overall_percentage >= 50) {
    $medal = "🥉 Bronze Medal";
} else {
    $medal = "❌ No Medal";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Attendance | Student Panel</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root {
  --blue:#007BFF;
  --green:#28a745;
  --yellow:#ffc107;
  --red:#dc3545;
  --white:#fff;
  --card-bg:rgba(255,255,255,0.15);
  --glass-border:rgba(255,255,255,0.3);
}
body {
  margin:0;
  font-family:'Poppins',sans-serif;
  background:url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;
  background-size:cover;
  color:#fff;
  min-height:100vh;
  display:flex;
  flex-direction:column;
}
header {
  background:rgba(0,123,255,0.85);
  color:var(--white);
  text-align:center;
  padding:25px;
  font-size:2rem;
  font-weight:600;
  letter-spacing:1px;
  box-shadow:0 4px 20px rgba(0,0,0,0.4);
  border-bottom:1px solid var(--glass-border);
  position:relative;
}
.back-btn {
  position:absolute;
  left:15px;
  top:18px;
  background:rgba(255,255,255,0.15);
  color:#fff;
  padding:6px 10px;
  border-radius:6px;
  text-decoration:none;
  font-weight:500;
  font-size:0.9rem;
  border:1px solid rgba(255,255,255,0.3);
  transition:0.3s;
}
.back-btn:hover { background:#fff;color:#007BFF; }
.main-wrapper {
  flex:1;
  display:flex;
  justify-content:center;
  padding:40px 20px;
}
.container {
  width:100%;
  max-width:1200px;
  background:var(--card-bg);
  backdrop-filter:blur(12px);
  border-radius:20px;
  padding:35px;
  box-shadow:0 8px 25px rgba(0,0,0,0.3);
  border:1px solid var(--glass-border);
}
h2 {
  text-align:center;
  margin-bottom:25px;
  color:var(--blue);
  font-weight:700;
  text-shadow:0 0 10px rgba(0,123,255,0.6);
}
.table {
  width:100%;
  border-collapse:collapse;
  color:#fff;
  background:rgba(255,255,255,0.08);
  border-radius:10px;
  overflow:hidden;
  margin-bottom:25px;
}
.table th, .table td {
  padding:12px;
  border:1px solid rgba(255,255,255,0.2);
  text-align:center;
}
.table th {
  background:rgba(0,123,255,0.7);
}
.progress {
  height:20px;
  border-radius:10px;
  overflow:hidden;
  background:rgba(255,255,255,0.2);
  position:relative;
}
.progress-bar {
  width:0%;
  height:100%;
  text-align:center;
  line-height:20px;
  font-weight:600;
  color:#fff;
  border-radius:10px;
  transition:0.5s;
}
footer {
  background:rgba(0,123,255,0.85);
  color:#fff;
  text-align:center;
  padding:18px;
  font-size:1rem;
  border-top:1px solid var(--glass-border);
  margin-top:auto;
}
</style>
</head>
<body>

<header>
  <a href="dashboard.php" class="back-btn">← Back</a>
  My Attendance
</header>

<div class="main-wrapper">
  <div class="container">
    <h2>📋 Attendance Overview</h2>

    <table class="table">
      <thead>
        <tr>
          <th>Subject</th>
          <th>Present</th>
          <th>Total Classes</th>
          <th>Attendance %</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($attendance_data)): ?>
          <tr>
            <td colspan="4">No attendance records found.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($attendance_data as $a): 
              $color = $a['percentage'] >= 75 ? 'var(--green)' : ($a['percentage'] >= 50 ? 'var(--yellow)' : 'var(--red)');
          ?>
          <tr>
            <td><?= htmlspecialchars($a['subject_name']) ?></td>
            <td><?= (int)$a['present'] ?></td>
            <td><?= (int)$a['total'] ?></td>
            <td>
              <div class="progress">
                <div class="progress-bar" style="width:<?= round($a['percentage'],1) ?>%; background:<?= $color ?>;">
                  <?= round($a['percentage'],1) ?>%
                </div>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>

    <h2>🏅 Overall Attendance: <?= round($overall_percentage,1) ?>% - <?= $medal ?></h2>
    <div class="progress" style="height:30px;">
      <?php 
        $color = $overall_percentage >= 75 ? 'var(--green)' : ($overall_percentage >= 50 ? 'var(--yellow)' : 'var(--red)');
      ?>
      <div class="progress-bar" style="width:<?= round($overall_percentage,1) ?>%; background:<?= $color ?>;">
        <?= round($overall_percentage,1) ?>%
      </div>
    </div>
  </div>
</div>

<footer>&copy; <?= date('Y'); ?> Student Management System</footer>

</body>
</html>
