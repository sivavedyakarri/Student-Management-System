<?php
session_start();
require_once "../config/db.php";

// Access control
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'teacher') {
    header("Location: ../index.php");
    exit();
}

$teacher_id = $_SESSION['user_id'];

// Handle Approve/Reject actions
if(isset($_GET['approve_id'])){
    $id = intval($_GET['approve_id']);
    $conn->query("UPDATE leave_requests SET teacher_status='approved' WHERE id=$id");
    header("Location: approve_leaves.php");
    exit();
}

if(isset($_GET['reject_id'])){
    $id = intval($_GET['reject_id']);
    $conn->query("UPDATE leave_requests SET teacher_status='rejected' WHERE id=$id");
    header("Location: approve_leaves.php");
    exit();
}

// Fetch leave requests approved by HOD
$stmt = $conn->prepare("
    SELECT lr.id, u.name AS student_name, lr.class_name, lr.checkout_datetime, lr.checkin_datetime, lr.reason, lr.place, lr.letter, lr.hod_status, lr.teacher_status
    FROM leave_requests lr
    JOIN students s ON lr.student_id = s.id
    JOIN users u ON s.user_id = u.id
    WHERE lr.hod_status='approved' AND lr.teacher_status='pending'
    ORDER BY lr.created_at DESC
");
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Teacher - Approve Leaves</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root {
  --blue: #007BFF;
  --blue-dark: #0056b3;
  --white: #ffffff;
  --card-bg: rgba(255,255,255,0.15);
}
body {
  margin:0; padding:0;
  font-family:'Poppins',sans-serif;
  background:url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;
  background-size:cover; color:#fff;
  min-height:100vh; display:flex; flex-direction:column;
}
header {
  background:rgba(0,123,255,0.85); color:var(--white);
  text-align:center; padding:25px; font-size:2rem; font-weight:600;
}
.container { flex:1; display:flex; justify-content:center; align-items:flex-start; padding:40px 0; }
.table-card { background:var(--card-bg); backdrop-filter:blur(12px); border-radius:20px; padding:30px 40px; width:90%; max-width:1100px; box-shadow:0 10px 30px rgba(0,0,0,0.3); border:1px solid rgba(255,255,255,0.3); }
table { width:100%; border-collapse:collapse; margin-bottom:20px; color:#fff; }
table th, table td { border:1px solid rgba(255,255,255,0.2); padding:12px; text-align:center; }
table th { background: rgba(0,123,255,0.7); font-weight:600; letter-spacing:0.5px; }
table tr:hover td { background: rgba(255,255,255,0.15); }
.action-btn { padding:7px 12px; border-radius:6px; text-decoration:none; color:var(--white); font-weight:500; transition:0.3s; display:inline-block; margin:2px; }
.approve-btn { background:#28a745; } .approve-btn:hover { background:#1e7e34; transform:scale(1.05); }
.reject-btn { background:#dc3545; } .reject-btn:hover { background:#b02a37; transform:scale(1.05); }
.letter-link { color:#ffc107; text-decoration:underline; }
footer { background: rgba(0,123,255,0.85); color:var(--white); text-align:center; padding:18px; font-size:1rem; }
.back-btn{position:absolute;left:15px;top:18px;background:rgba(255,255,255,0.15);color:#fff;padding:6px 10px;border-radius:6px;text-decoration:none;font-weight:500;font-size:0.9rem;border:1px solid rgba(255,255,255,0.3);transition:0.3s;}
.back-btn:hover{background:#fff;color:#007BFF;}
</style>
</head>
<body>
<header>
  <a href="dashboard.php" class="back-btn">← Back</a> Teacher - Pending Leaves
</header>
<div class="container">
  <div class="table-card">
    <center><h2>Pending Leave Requests (HOD Approved)</h2></center>
    <table>
      <tr>
        <th>ID</th>
        <th>Student Name</th>
        <th>Class</th>
        <th>From</th>
        <th>To</th>
        <th>Reason</th>
        <th>Place</th>
        <th>Letter</th>
        <th>Actions</th>
      </tr>
      <?php while($row = $result->fetch_assoc()): ?>
      <tr>
        <td><?= $row['id'] ?></td>
        <td><?= htmlspecialchars($row['student_name']) ?></td>
        <td><?= htmlspecialchars($row['class_name']) ?></td>
        <td><?= $row['checkout_datetime'] ?></td>
        <td><?= $row['checkin_datetime'] ?></td>
        <td><?= htmlspecialchars($row['reason']) ?></td>
        <td><?= htmlspecialchars($row['place']) ?></td>
        <td>
          <?php if(!empty($row['letter']) && file_exists('../'.$row['letter'])): ?>
            <a href="../<?= $row['letter'] ?>" class="letter-link" target="_blank">View</a>
          <?php endif; ?>
        </td>
        <td>
          <a class="action-btn approve-btn" href="?approve_id=<?= $row['id'] ?>">Approve</a>
          <a class="action-btn reject-btn" href="?reject_id=<?= $row['id'] ?>">Reject</a>
        </td>
      </tr>
      <?php endwhile; ?>
    </table>
    <p style="text-align:center;">
      <a href="leave_history.php" style="color:#17a2b8; font-weight:600;">View Leave History</a>
    </p>
  </div>
</div>
<footer>&copy; <?= date('Y'); ?> Student Management System</footer>
</body>
</html>
