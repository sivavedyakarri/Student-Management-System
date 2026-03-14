<?php
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'teacher') {
  header('Location: ../login.php');
  exit();
}

$user_id = $_SESSION['user_id'];

// Fetch all classes for dropdown
$class_query = $conn->query("SELECT id, class_name FROM classes ORDER BY class_name ASC");

$class_id = $_GET['class_id'] ?? '';
$students = [];
$message = '';

if (!empty($class_id)) {
  $stmt = $conn->prepare("
    SELECT s.id AS student_id, u.name AS student_name, s.roll_no,
           SUM(m.marks_obtained) AS total_obtained,
           SUM(m.total_marks) AS total_possible
    FROM students s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN marks m ON m.student_id = s.id
    WHERE s.class_id = ?
    GROUP BY s.id
    ORDER BY total_obtained DESC
  ");
  $stmt->bind_param("i", $class_id);
  $stmt->execute();
  $students = $stmt->get_result();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>View Marks - Class Performance</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root {
  --blue:#007BFF;
  --green:#28a745;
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
  text-align:center;
  padding:25px;
  font-size:2rem;
  font-weight:600;
  letter-spacing:1px;
  position:relative;
  box-shadow:0 4px 20px rgba(0,0,0,0.4);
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
  max-width:1100px;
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

form {
  text-align:center;
  margin-bottom:25px;
}

select {
  padding:10px;
  border-radius:8px;
  border:none;
  width:250px;
  background:rgba(255,255,255,0.15);
  color:#001f5c;
  font-weight:600;
}

button {
  padding:10px 20px;
  border:none;
  border-radius:10px;
  background:var(--green);
  color:#fff;
  font-weight:600;
  cursor:pointer;
  transition:0.3s;
}
button:hover { background:#218838; transform:scale(1.05); }

.table {
  width:100%;
  border-collapse:collapse;
  color:#fff;
  background:rgba(255,255,255,0.08);
  border-radius:10px;
  overflow:hidden;
}
.table th, .table td {
  padding:12px;
  border:1px solid rgba(255,255,255,0.2);
  text-align:center;
}
.table th {
  background:rgba(0,123,255,0.7);
}
.table tr:hover td {
  background:rgba(255,255,255,0.15);
}
.rank {
  font-size:1.3rem;
}
.gold { color:gold; }
.silver { color:silver; }
.bronze { color:#cd7f32; }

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
  <a href="marks.php" class="back-btn">← Back</a>
  View Marks
</header>

<div class="main-wrapper">
  <div class="container">
    <h2>🏫 Class Marks Overview</h2>

    <form method="GET">
      <select name="class_id" required>
        <option value="">Select Class</option>
        <?php while ($c = $class_query->fetch_assoc()): ?>
          <option value="<?= $c['id'] ?>" <?= ($class_id==$c['id'])?'selected':'' ?>>
            <?= htmlspecialchars($c['class_name']) ?>
          </option>
        <?php endwhile; ?>
      </select>
      <button type="submit">View</button>
    </form>

    <?php if ($class_id && $students->num_rows > 0): ?>
      <table class="table">
        <thead>
          <tr>
            <th>Rank</th>
            <th>Roll No</th>
            <th>Student Name</th>
            <th>Total Marks</th>
            <th>Percentage</th>
            <th>Grade</th>
          </tr>
        </thead>
        <tbody>
        <?php
          $rank = 1;
          while ($row = $students->fetch_assoc()):
            $obt = $row['total_obtained'] ?? 0;
            $total = $row['total_possible'] ?? 0;
            $percent = ($total > 0) ? round(($obt / $total) * 100, 2) : 0;
            if ($percent >= 90) $grade = "A+";
            elseif ($percent >= 75) $grade = "A";
            elseif ($percent >= 60) $grade = "B";
            elseif ($percent >= 50) $grade = "C";
            else $grade = "D";

            $medal = '';
            if ($rank == 1) $medal = '🥇';
            elseif ($rank == 2) $medal = '🥈';
            elseif ($rank == 3) $medal = '🥉';
        ?>
          <tr>
            <td class="rank <?= $rank==1?'gold':($rank==2?'silver':($rank==3?'bronze':'')) ?>">
              <?= $medal ?> <?= $rank ?>
            </td>
            <td><?= htmlspecialchars($row['roll_no']) ?></td>
            <td><?= htmlspecialchars($row['student_name']) ?></td>
            <td><?= $obt ?>/<?= $total ?></td>
            <td><?= $percent ?>%</td>
            <td><?= $grade ?></td>
          </tr>
        <?php $rank++; endwhile; ?>
        </tbody>
      </table>
    <?php elseif ($class_id): ?>
      <p style="text-align:center; font-weight:600;">No marks found for this class.</p>
    <?php endif; ?>
  </div>
</div>

<footer>&copy; <?= date('Y'); ?> Student Management System</footer>
</body>
</html>
