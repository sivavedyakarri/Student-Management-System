<?php 
session_start();
require_once "../config/db.php";

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'hod') {
    header("Location: ../index.php");
    exit();
}

$hod_id = $_SESSION['user_id'];

// Fetch processed leave requests
$stmt = $conn->prepare("
SELECT lr.id, u.name AS student_name, lr.class_name, lr.checkout_datetime, lr.checkin_datetime, lr.reason, lr.hod_status, lr.teacher_status, lr.created_at
FROM leave_requests lr
JOIN students s ON lr.student_id = s.id
JOIN users u ON s.user_id = u.id
WHERE lr.hod_status != 'pending'
ORDER BY lr.created_at DESC
");
$stmt->execute();
$history_result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Leave History</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root {
  --blue: #007BFF;
  --blue-dark: #0056b3;
  --white: #ffffff;
  --card-bg: rgba(255,255,255,0.15);
  --glass-border: rgba(255,255,255,0.3);
}

body {
  margin: 0;
  padding: 0;
  font-family: 'Poppins', sans-serif;
  background: url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;
  background-size: cover;
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  color: #fff;
}

header {
  background: rgba(0, 123, 255, 0.85);
  color: var(--white);
  text-align: center;
  padding: 25px;
  font-size: 2rem;
  font-weight: 600;
  letter-spacing: 1px;
  box-shadow: 0 4px 20px rgba(0,0,0,0.4);
  border-bottom: 1px solid var(--glass-border);
}

.main-wrapper {
  flex: 1;
  display: flex;
  justify-content: center;
  align-items: flex-start;
  padding: 40px 0;
}

.container {
  background: var(--card-bg);
  backdrop-filter: blur(12px);
  border-radius: 20px;
  padding: 40px 50px;
  width: 90%;
  max-width: 1000px;
  box-shadow: 0 10px 30px rgba(0,0,0,0.3);
  border: 1px solid var(--glass-border);
}

h2 {
  text-align: center;
  margin-bottom: 25px;
  color: var(--blue);
  font-weight: 700;
  text-shadow: 0 0 10px rgba(0,123,255,0.6);
}

table {
  width: 100%;
  border-collapse: collapse;
  margin-bottom: 20px;
  background: rgba(255,255,255,0.08);
  border-radius: 10px;
  overflow: hidden;
  color: #fff;
  box-shadow: 0 0 15px rgba(0,0,0,0.3);
}

table th, table td {
  border: 1px solid rgba(255,255,255,0.2);
  padding: 14px;
  text-align: center;
}

table th {
  background: rgba(0, 123, 255, 0.7);
  font-weight: 600;
  letter-spacing: 0.5px;
}

table tr:hover td {
  background: rgba(255,255,255,0.15);
}

.status-approved { color: #28a745; font-weight:600; }
.status-rejected { color: #dc3545; font-weight:600; }

footer {
  background: rgba(0, 123, 255, 0.85);
  color: var(--white);
  text-align: center;
  padding: 18px;
  font-size: 1rem;
  border-top: 1px solid var(--glass-border);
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
.back-btn:hover {
  background:#fff;
  color:#007BFF;
}
</style>
</head>
<body>

<header>
  <a href="approve_leaves.php" class="back-btn">← Back</a> HOD - Leave History
</header>

<div class="main-wrapper">
  <div class="container">
    <h2>Processed Leave Requests</h2>
    <table>
      <tr>
        <th>ID</th>
        <th>Student Name</th>
        <th>Class</th>
        <th>From</th>
        <th>To</th>
        <th>Reason</th>
        <th>HOD Status</th>
        <th>Teacher Status</th>
        <th>Created At</th>
      </tr>
      <?php while($row = $history_result->fetch_assoc()) { ?>
      <tr>
        <td><?= $row['id'] ?></td>
        <td><?= htmlspecialchars($row['student_name']) ?></td>
        <td><?= htmlspecialchars($row['class_name']) ?></td>
        <td><?= $row['checkout_datetime'] ?></td>
        <td><?= $row['checkin_datetime'] ?></td>
        <td><?= htmlspecialchars($row['reason']) ?></td>
        <td class="status-<?= $row['hod_status'] ?>"><?= ucfirst($row['hod_status']) ?></td>
        <td class="status-<?= $row['teacher_status'] ?>"><?= ucfirst($row['teacher_status']) ?></td>
        <td><?= $row['created_at'] ?></td>
      </tr>
      <?php } ?>
    </table>
  </div>
</div>

<footer>&copy; <?= date('Y'); ?> Student Management System</footer>

</body>
</html>
