<?php
session_start();
require_once "../config/db.php";

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

// Handle delete
if (isset($_GET['delete_id'])) {
    $delete_id = intval($_GET['delete_id']);
    $stmt = $conn->prepare("DELETE FROM classes WHERE id=?");
    $stmt->bind_param("i", $delete_id);
    $stmt->execute();
    header("Location: manage_classes.php");
    exit();
}

// Fetch classes with HOD and Class Teacher names
$sql = "SELECT c.id, c.class_name, 
               h.name AS hod_name, 
               t.name AS teacher_name, 
               c.created_at
        FROM classes c
        LEFT JOIN users h ON c.hod_id = h.id
        LEFT JOIN users t ON c.class_teacher_id = t.id
        ORDER BY c.id DESC";
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Manage Classes - Admin</title>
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
  max-width: 950px;
  box-shadow: 0 10px 30px rgba(0,0,0,0.3);
  border: 1px solid var(--glass-border);
  animation: fadeIn 1s ease-in-out;
}
@keyframes fadeIn {
  from {opacity: 0; transform: translateY(15px);}
  to {opacity: 1; transform: translateY(0);}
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
  transition: 0.3s;
}
table th {
  background: rgba(0, 123, 255, 0.7);
  font-weight: 600;
  letter-spacing: 0.5px;
}
table tr:hover td {
  background: rgba(255,255,255,0.15);
}
.add-btn {
  display: block;
  width: 220px;
  margin: 0 auto 25px auto;
  padding: 14px;
  text-align: center;
  background: linear-gradient(45deg, var(--blue), var(--blue-dark));
  color: var(--white);
  text-decoration: none;
  border-radius: 10px;
  font-weight: 600;
  transition: all 0.3s ease;
  box-shadow: 0 0 15px rgba(0,123,255,0.5);
}
.add-btn:hover {
  background: linear-gradient(45deg, var(--blue-dark), var(--blue));
  transform: scale(1.05);
  box-shadow: 0 0 25px rgba(0,123,255,0.8);
}
.role-cell {
  color: var(--blue);
  font-weight: 600;
  text-transform: capitalize;
  transition: 0.3s;
}
.role-cell:hover {
  color: #fff;
  text-shadow: 0 0 10px var(--blue);
}
.action-btn {
  padding: 7px 12px;
  border-radius: 6px;
  text-decoration: none;
  color: var(--white);
  font-weight: 500;
  transition: 0.3s;
}
.edit-btn { background: #28a745; }
.edit-btn:hover { background: #1e7e34; transform: scale(1.1); }
.delete-btn { background: #dc3545; }
.delete-btn:hover { background: #b02a37; transform: scale(1.1); }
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
  <a href="dashboard.php" class="back-btn">← Back</a> Admin Manage Classes</header>

<div class="main-wrapper">
  <div class="container">
    <h2>Classes</h2>
    <a href="add_class.php" class="add-btn">➕ Add New Class</a>
    <table>
      <tr>
        <th>ID</th>
        <th>Class Name</th>
        <th>HOD</th>
        <th>Class Teacher</th>
        <th>Actions</th>
      </tr>
      <?php while($row = $result->fetch_assoc()) { ?>
      <tr>
        <td><?= $row['id']; ?></td>
        <td><?= htmlspecialchars($row['class_name']); ?></td>
        <td><?= htmlspecialchars($row['hod_name'] ?? '—'); ?></td>
        <td><?= htmlspecialchars($row['teacher_name'] ?? '—'); ?></td>
        <td>
          <a class="action-btn edit-btn" href="edit_class.php?id=<?= $row['id']; ?>">Edit</a>
          <a class="action-btn delete-btn" href="manage_classes.php?delete_id=<?= $row['id']; ?>" onclick="return confirm('Delete this class?');">Delete</a>
        </td>
      </tr>
      <?php } ?>
    </table>
  </div>
</div>

<footer>&copy; <?= date('Y'); ?> Student Management System</footer>

</body>
</html>
