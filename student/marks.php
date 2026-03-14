<?php
session_start();
require_once '../config/db.php';

// Allow only logged-in students
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php');
    exit();
}

$user_id = $_SESSION['user_id'];

// ✅ Get the correct student_id from students table
$stu = $conn->prepare("SELECT id FROM students WHERE user_id = ? LIMIT 1");
$stu->bind_param("i", $user_id);
$stu->execute();
$stu_res = $stu->get_result();

if ($stu_res->num_rows === 0) {
    die("❌ Student record not found for this account.");
}

$student_row = $stu_res->fetch_assoc();
$student_id = $student_row['id']; // real student_id

// Fetch marks
$stmt = $conn->prepare("
    SELECT m.*, s.name AS subject_name, s.code AS subject_code
    FROM marks m
    JOIN subjects s ON m.subject_id = s.id
    WHERE m.student_id = ?
    ORDER BY m.exam_date DESC
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Marks</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root { --blue:#007BFF; --green:#28a745; --white:#fff; --card-bg:rgba(255,255,255,0.15); --glass-border:rgba(255,255,255,0.3);}
body{margin:0;font-family:'Poppins',sans-serif;background:url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;background-size:cover;color:#fff;min-height:100vh;display:flex;flex-direction:column;}
header{background:rgba(0,123,255,0.85);color:var(--white);text-align:center;padding:25px;font-size:2rem;font-weight:600;letter-spacing:1px;box-shadow:0 4px 20px rgba(0,0,0,0.4);position:relative;border-bottom:1px solid var(--glass-border);}
.back-btn{position:absolute;left:15px;top:18px;background:rgba(255,255,255,0.15);color:#fff;padding:6px 10px;border-radius:6px;text-decoration:none;font-weight:500;font-size:0.9rem;border:1px solid rgba(255,255,255,0.3);transition:0.3s;}
.back-btn:hover{background:#fff;color:#007BFF;}
.main-wrapper{flex:1;display:flex;justify-content:center;padding:40px 20px;}
.container{width:100%;max-width:1200px;background:var(--card-bg);backdrop-filter:blur(12px);border-radius:20px;padding:35px;box-shadow:0 8px 25px rgba(0,0,0,0.3);border:1px solid var(--glass-border);}
h2{text-align:center;margin-bottom:25px;color:var(--blue);font-weight:700;text-shadow:0 0 10px rgba(0,123,255,0.6);}
.table{width:100%;border-collapse:collapse;color:#fff;background:rgba(255,255,255,0.08);border-radius:10px;overflow:hidden;}
.table th,.table td{padding:12px;border:1px solid rgba(255,255,255,0.2);text-align:center;}
.table th{background:rgba(0,123,255,0.7);}
.table tr:hover td{background:rgba(255,255,255,0.15);}
.progress{height:16px;border-radius:10px;overflow:hidden;background:rgba(255,255,255,0.2);margin-top:5px;position:relative;}
.progress-bar{background: linear-gradient(90deg,#00b3ff,#007bff);width:0%;height:100%;transition:0.3s;border-radius:10px;font-weight:600;text-align:center;color:#fff;line-height:16px;font-size:0.9rem;}
footer{background:rgba(0,123,255,0.85);color:#fff;text-align:center;padding:18px;font-size:1rem;border-top:1px solid var(--glass-border);margin-top:auto;}
</style>
</head>
<body>

<header>
  <a href="dashboard.php" class="back-btn">← Back</a>
  My Marks
</header>

<div class="main-wrapper">
  <div class="container">
    <h2>📊 My Exam Marks</h2>
    <table class="table">
      <thead>
        <tr>
          <th>Exam</th>
          <th>Subject</th>
          <th>Code</th>
          <th>Date</th>
          <th>Marks Obtained</th>
          <th>Total Marks</th>
          <th>Percentage</th>
        </tr>
      </thead>
      <tbody>
        <?php if($result->num_rows > 0): ?>
          <?php while($row = $result->fetch_assoc()):
            $percentage = $row['total_marks'] > 0
                ? ($row['marks_obtained']/$row['total_marks'])*100 : 0;
          ?>
            <tr>
              <td><?= htmlspecialchars($row['exam_name']) ?></td>
              <td><?= htmlspecialchars($row['subject_name']) ?></td>
              <td><?= htmlspecialchars($row['subject_code']) ?></td>
              <td><?= htmlspecialchars($row['exam_date']) ?></td>
              <td><?= htmlspecialchars($row['marks_obtained']) ?></td>
              <td><?= htmlspecialchars($row['total_marks']) ?></td>
              <td>
                <div class="progress">
                  <div class="progress-bar"
                  style="width:<?= round($percentage,1) ?>%;
                         background:<?= $percentage>=75
                            ? 'linear-gradient(90deg,#28a745,#00ff99)'
                            : ($percentage>=50
                                ? 'linear-gradient(90deg,#ffc107,#ffeb3b)'
                                : 'linear-gradient(90deg,#dc3545,#ff6b6b)') ?>;">
                    <?= round($percentage,1) ?>%
                  </div>
                </div>
              </td>
            </tr>
          <?php endwhile; ?>
        <?php else: ?>
          <tr><td colspan="7">No marks found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<footer>&copy; <?= date('Y'); ?> Student Management System</footer>

</body>
</html>
