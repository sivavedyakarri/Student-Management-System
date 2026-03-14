<?php
session_start();
require_once "../config/db.php";

// Access control
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'hod') {
    header("Location: ../index.php");
    exit();
}

// Get class ID from URL
$class_id = isset($_GET['class_id']) ? intval($_GET['class_id']) : 0;

if ($class_id <= 0) {
    die("Invalid Class ID.");
}

// Fetch class name
$stmt = $conn->prepare("SELECT class_name FROM classes WHERE id = ?");
$stmt->bind_param("i", $class_id);
$stmt->execute();
$class_result = $stmt->get_result();
$class_row = $class_result->fetch_assoc();
$class_name = $class_row['class_name'] ?? 'N/A';

// Fetch students in this class
$stmt = $conn->prepare("
    SELECT s.id, u.name AS student_name, s.roll_no, s.year, s.semester, 
           p.name AS parent_name, s.contact, s.address
    FROM students s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN users p ON s.parent_id = p.id
    WHERE s.class_id = ?
    ORDER BY s.roll_no ASC
");
$stmt->bind_param("i", $class_id);
$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Students in <?= htmlspecialchars($class_name) ?></title>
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
  display: flex;            /* Flex column to stick footer */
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
  flex: 1;                 /* Take remaining space */
  display: flex;
  justify-content: center;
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

footer {
  background: rgba(0, 123, 255, 0.85);
  color: var(--white);
  text-align: center;
  padding: 18px;
  font-size: 1rem;
  border-top: 1px solid var(--glass-border);
  margin-top: auto;           /* Stick footer to bottom */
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
<header><a href="class_overview.php" class="back-btn">← Back</a>Students in <?= htmlspecialchars($class_name) ?></header>

<div class="main-wrapper">
  <div class="container">
    <h2>Class: <?= htmlspecialchars($class_name) ?></h2>
    <table>
      <tr>
        <th>ID</th>
        <th>Roll No</th>
        <th>Student Name</th>
        <th>Year</th>
        <th>Semester</th>
        <th>Parent Name</th>
        <th>Contact</th>
        <th>Address</th>
      </tr>
      <?php while($row = $result->fetch_assoc()) { ?>
      <tr>
        <td><?= $row['id'] ?></td>
        <td><?= htmlspecialchars($row['roll_no']) ?></td>
        <td><?= htmlspecialchars($row['student_name']) ?></td>
        <td><?= $row['year'] ?></td>
        <td><?= $row['semester'] ?></td>
        <td><?= htmlspecialchars($row['parent_name'] ?? 'N/A') ?></td>
        <td><?= htmlspecialchars($row['contact']) ?></td>
        <td><?= htmlspecialchars($row['address']) ?></td>
      </tr>
      <?php } ?>
    </table>
  </div>
</div>

<footer>&copy; <?= date('Y'); ?> Student Management System</footer>

</body>
</html>
