<?php
session_start();
require_once '../config/db.php';

if(!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student'){
    header("Location: ../index.php");
    exit();
}

$student_id = $_SESSION['user_id'];

// Get the student table ID
$student_q = $conn->prepare("SELECT id FROM students WHERE user_id=?");
$student_q->bind_param("i", $student_id);
$student_q->execute();
$student_res = $student_q->get_result();
$student = $student_res->fetch_assoc();
$stu_id = $student['id'] ?? 0;

// Fetch counts
$pending_leaves_q = $conn->prepare("SELECT COUNT(*) as count FROM leave_requests WHERE student_id=? AND (hod_status='pending' OR teacher_status='pending')");
$pending_leaves_q->bind_param("i", $stu_id);
$pending_leaves_q->execute();
$pending_leaves_res = $pending_leaves_q->get_result()->fetch_assoc();
$pending_leaves = $pending_leaves_res['count'];

$approved_leaves_q = $conn->prepare("SELECT COUNT(*) as count FROM leave_requests WHERE student_id=? AND hod_status='approved' AND teacher_status='approved'");
$approved_leaves_q->bind_param("i", $stu_id);
$approved_leaves_q->execute();
$approved_leaves_res = $approved_leaves_q->get_result()->fetch_assoc();
$approved_leaves = $approved_leaves_res['count'];

$rejected_leaves_q = $conn->prepare("SELECT COUNT(*) as count FROM leave_requests WHERE student_id=? AND (hod_status='rejected' OR teacher_status='rejected')");
$rejected_leaves_q->bind_param("i", $stu_id);
$rejected_leaves_q->execute();
$rejected_leaves_res = $rejected_leaves_q->get_result()->fetch_assoc();
$rejected_leaves = $rejected_leaves_res['count'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Student Dashboard</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root {
  --blue: #007BFF;
  --blue-dark: #0056b3;
  --white: #ffffff;
  --card-bg: rgba(255,255,255,0.95);
  --bg-light: #f5faff;
}
body {
  margin: 0;
  padding: 0;
  font-family: 'Poppins', sans-serif;
  background: url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;
  background-size: cover;
  color: #333;
  min-height: 100vh;
  display: flex;
  flex-direction: column;
}
header {
  background: var(--blue);
  color: var(--white);
  text-align: center;
  padding: 20px;
  font-size: 1.8rem;
  box-shadow: 0 4px 15px rgba(0,0,0,0.3);
}
.dashboard-wrapper {
  flex: 1;
  display: flex;
  justify-content: center;
  align-items: center;
  padding: 40px 0;
}
.dashboard-container {
  background: var(--card-bg);
  border-radius: 20px;
  padding: 40px;
  box-shadow: 0 8px 30px rgba(0, 0, 0, 0.2);
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 25px;
  width: 90%;
  max-width: 900px;
  text-align: center;
}
.card {
  background: var(--white);
  border-radius: 15px;
  padding: 30px 10px;
  box-shadow: 0 3px 8px rgba(0,0,0,0.15);
  transition: all 0.3s ease;
  cursor: pointer;
  color: var(--blue);
  font-weight: 600;
}
.card:hover {
  transform: translateY(-6px);
  background: var(--blue);
  color: var(--white);
  box-shadow: 0 8px 20px rgba(0,123,255,0.5);
}
.card a {
  text-decoration: none;
  color: inherit;
}
footer {
  background: var(--blue);
  color: var(--white);
  text-align: center;
  padding: 15px;
  font-size: 0.9rem;
  box-shadow: 0 -4px 15px rgba(0,0,0,0.3);
}
</style>
</head>
<body>
<header>Student Dashboard</header>
<div class="dashboard-wrapper">
  <div class="dashboard-container">
    <div class="card"><a href="leave_request.php">📝 My Leave Requests<br>(Pending: <?= $pending_leaves ?>)</a></div>
    <div class="card"><a href="attendance.php">📅 Attendance</a></div>
    <div class="card"><a href="marks.php">📊 Marks</a></div>
    <div class="card"><a href="subject_books.php">📚 Subject Books</a></div>
    <div class="card"><a href="../circulars/add_circular.php">📢 Circulars</a></div>
    <div class="card"><a href="library.php">🏛️ Library</a></div>
    <div class="card"><a href="../notifications/view_notifications.php">🔔 Notifications</a></div>
    <div class="card"><a href="../logout.php">🚪 Logout</a></div>
  </div>
</div>
<footer>&copy; <?= date('Y'); ?> Student Management System</footer>
</body>
</html>
