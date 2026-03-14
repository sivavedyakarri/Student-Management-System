<?php
session_start();
require_once "../config/db.php";

// Access control
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

// Get class ID
if (!isset($_GET['id'])) {
    header("Location: manage_classes.php");
    exit();
}

$class_id = intval($_GET['id']);

// Fetch class data
$stmt = $conn->prepare("SELECT * FROM classes WHERE id = ?");
$stmt->bind_param("i", $class_id);
$stmt->execute();
$result = $stmt->get_result();
$class = $result->fetch_assoc();

if (!$class) {
    header("Location: manage_classes.php");
    exit();
}

// Fetch HODs and Teachers for dropdowns
$hods = $conn->query("SELECT id, name FROM users WHERE role='hod'");
$teachers = $conn->query("SELECT id, name FROM users WHERE role='teacher'");

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $class_name = trim($_POST['class_name']);
    $hod_id = intval($_POST['hod_id']);
    $teacher_id = intval($_POST['class_teacher_id']);

    if (!empty($class_name)) {
        $stmt = $conn->prepare("UPDATE classes SET class_name=?, hod_id=?, class_teacher_id=? WHERE id=?");
        $stmt->bind_param("siii", $class_name, $hod_id, $teacher_id, $class_id);
        $stmt->execute();
        header("Location: manage_classes.php");
        exit();
    } else {
        $error = "Please enter a class name.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Edit Class - Admin</title>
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
  align-items: center;
  padding: 40px 0;
}

.form-container {
  background: var(--card-bg);
  backdrop-filter: blur(12px);
  border-radius: 20px;
  padding: 40px 50px;
  width: 90%;
  max-width: 500px;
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

label {
  display: block;
  margin-bottom: 8px;
  font-weight: 500;
  color: #fff;
}

input[type="text"], select {
  width: 100%;
  padding: 12px;
  border-radius: 10px;
  border: 1px solid var(--glass-border);
  background: rgba(255,255,255,0.2);
  color: blue-dark;
  font-size: 1rem;
  margin-bottom: 18px;
  outline: none;
  transition: 0.3s;
}

input[type="text"]:focus, select:focus {
  border-color: var(--blue);
  box-shadow: 0 0 10px rgba(0,123,255,0.7);
}

button {
  display: block;
  width: 100%;
  padding: 14px;
  background: linear-gradient(45deg, var(--blue), var(--blue-dark));
  border: none;
  border-radius: 10px;
  color: var(--white);
  font-weight: 600;
  font-size: 1rem;
  cursor: pointer;
  transition: all 0.3s ease;
  box-shadow: 0 0 15px rgba(0,123,255,0.5);
}

button:hover {
  background: linear-gradient(45deg, var(--blue-dark), var(--blue));
  transform: scale(1.05);
  box-shadow: 0 0 25px rgba(0,123,255,0.8);
}

.error {
  color: #ff6b6b;
  text-align: center;
  margin-bottom: 15px;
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
  <a href="manage_classes.php" class="back-btn">← Back</a> Edit Class</header>

<div class="main-wrapper">
  <div class="form-container">
    <h2>Edit Class</h2>
    <?php if (!empty($error)) echo "<p class='error'>$error</p>"; ?>
    <form method="POST" action="">
      <label>Class Name:</label>
      <input type="text" name="class_name" value="<?= htmlspecialchars($class['class_name']); ?>" required>

      <label>Select HOD:</label>
      <select name="hod_id" required>
        <option value="">-- Select HOD --</option>
        <?php while($row = $hods->fetch_assoc()) { ?>
          <option value="<?= $row['id']; ?>" <?= $row['id'] == $class['hod_id'] ? 'selected' : ''; ?>>
            <?= htmlspecialchars($row['name']); ?>
          </option>
        <?php } ?>
      </select>

      <label>Select Class Teacher:</label>
      <select name="class_teacher_id" required>
        <option value="">-- Select Teacher --</option>
        <?php while($row = $teachers->fetch_assoc()) { ?>
          <option value="<?= $row['id']; ?>" <?= $row['id'] == $class['class_teacher_id'] ? 'selected' : ''; ?>>
            <?= htmlspecialchars($row['name']); ?>
          </option>
        <?php } ?>
      </select>

      <button type="submit">Update Class</button>
    </form>
  </div>
</div>

<footer>&copy; <?= date('Y'); ?> Student Management System</footer>

</body>
</html>
