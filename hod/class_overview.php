<?php
session_start();
require_once "../config/db.php";

// Access control
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'hod') {
    header("Location: ../index.php");
    exit();
}

$hod_id = $_SESSION['user_id'];

// Fetch classes under this HOD
$stmt = $conn->prepare("
    SELECT c.id AS class_id, c.class_name, u.name AS class_teacher_name, 
           (SELECT COUNT(*) FROM students s WHERE s.class_id = c.id) AS total_students
    FROM classes c
    LEFT JOIN users u ON c.class_teacher_id = u.id
    WHERE c.hod_id = ?
    ORDER BY c.class_name ASC
");
$stmt->bind_param("i", $hod_id);
$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Class Overview</title>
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
  flex: 1;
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
.view-btn {
  padding: 7px 12px;
  border-radius: 6px;
  text-decoration: none;
  color: var(--white);
  font-weight: 500;
  background: #28a745;
  transition: 0.3s;
}
.view-btn:hover {
  background: #1e7e34;
  transform: scale(1.05);
}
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
  <a href="dashboard.php" class="back-btn">← Back</a>Class Overview</header>

<div class="main-wrapper">
  <div class="container">
    <h2>Classes Under Your Department</h2>
    <table>
      <tr>
        <th>ID</th>
        <th>Class Name</th>
        <th>Class Teacher</th>
        <th>Total Students</th>
        <th>Action</th>
      </tr>
      <?php while($row = $result->fetch_assoc()) { ?>
      <tr>
        <td><?= $row['class_id'] ?></td>
        <td><?= htmlspecialchars($row['class_name']) ?></td>
        <td><?= htmlspecialchars($row['class_teacher_name'] ?? 'N/A') ?></td>
        <td><?= $row['total_students'] ?></td>
        <td>
          <a class="view-btn" href="view_students.php?class_id=<?= $row['class_id'] ?>">View Students</a>
        </td>
      </tr>
      <?php } ?>
    </table>
  </div>
</div>

<footer>&copy; <?= date('Y'); ?> Student Management System</footer>

</body>
</html>
