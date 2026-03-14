<?php
session_start();
require_once "../config/db.php";

if(!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin'){
    header("Location: ../index.php");
    exit();
}

// Get subject ID
if(!isset($_GET['id'])){
    header("Location: manage_subjects.php");
    exit();
}

$subject_id = intval($_GET['id']);

// Fetch subject details
$stmt = $conn->prepare("SELECT * FROM subjects WHERE id=?");
$stmt->bind_param("i", $subject_id);
$stmt->execute();
$result = $stmt->get_result();
$subject = $result->fetch_assoc();

if(!$subject){
    header("Location: manage_subjects.php");
    exit();
}

// Fetch classes and teachers
$classes = $conn->query("SELECT id, class_name FROM classes");
$teachers = $conn->query("SELECT id, name FROM users WHERE role='teacher'");

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $name = trim($_POST['name']);
    $code = trim($_POST['code']);
    $year = intval($_POST['year']);
    $semester = intval($_POST['semester']);
    $class_id = intval($_POST['class_id']); // Optional if needed
    $teacher_id = intval($_POST['teacher_id']);

    if (!empty($name) && !empty($code)) {
        $stmt = $conn->prepare("UPDATE subjects SET name=?, code=?, year=?, semester=?, subject_teacher_id=? WHERE id=?");
        $stmt->bind_param("ssiiii", $name, $code, $year, $semester, $teacher_id, $subject_id);
        $stmt->execute();
        header("Location: manage_subjects.php");
        exit();
    } else {
        $error = "Please fill all required fields.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Edit Subject - Admin</title>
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

input[type="text"], input[type="number"], select {
  width: 100%;
  padding: 12px;
  border-radius: 10px;
  border: 1px solid var(--glass-border);
  background: rgba(255,255,255,0.2);
  color: #000;
  font-size: 1rem;
  margin-bottom: 18px;
  outline: none;
  transition: 0.3s;
}

input[type="text"]:focus, input[type="number"]:focus, select:focus {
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
  <a href="manage_subjects.php" class="back-btn">← Back</a> Edit Subject</header>

<div class="main-wrapper">
  <div class="form-container">
    <h2>Edit Subject</h2>
    <?php if (!empty($error)) echo "<p class='error'>$error</p>"; ?>
    <form method="POST" action="">
      <label>Subject Name:</label>
      <input type="text" name="name" value="<?= htmlspecialchars($subject['name']); ?>" required>

      <label>Code:</label>
      <input type="text" name="code" value="<?= htmlspecialchars($subject['code']); ?>" required>

      <label>Year:</label>
      <input type="number" name="year" value="<?= $subject['year']; ?>" required>

      <label>Semester:</label>
      <input type="number" name="semester" value="<?= $subject['semester']; ?>" required>

      <label>Class:</label>
      <select name="class_id" required>
        <option value="">-- Select Class --</option>
        <?php while($row = $classes->fetch_assoc()){ ?>
        <option value="<?= $row['id']; ?>" <?= ($row['id']==$subject['class_id']??0)?'selected':''; ?>>
            <?= htmlspecialchars($row['class_name']); ?>
        </option>
        <?php } ?>
      </select>

      <label>Teacher:</label>
      <select name="teacher_id" required>
        <option value="">-- Select Teacher --</option>
        <?php while($row = $teachers->fetch_assoc()){ ?>
        <option value="<?= $row['id']; ?>" <?= ($row['id']==$subject['subject_teacher_id'])?'selected':''; ?>>
            <?= htmlspecialchars($row['name']); ?>
        </option>
        <?php } ?>
      </select>

      <button type="submit">Update Subject</button>
    </form>
  </div>
</div>

<footer>&copy; <?= date('Y'); ?> Student Management System</footer>

</body>
</html>
