<?php
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Fetch student details + class name
$student_query = $conn->prepare("
    SELECT 
        s.id,
        u.name,
        s.class_id,
        c.class_name
    FROM students s
    JOIN users u   ON s.user_id = u.id
    LEFT JOIN classes c ON s.class_id = c.id
    WHERE s.user_id = ?
");
$student_query->bind_param("i", $user_id);
$student_query->execute();
$student_res = $student_query->get_result();
$student = $student_res->fetch_assoc();

// If no student row found -> alert + redirect (no PHP warnings)
if (!$student) {
    echo "<script>
            alert('Student profile not found for this account. Please contact admin.');
            window.location.href = 'dashboard.php';
          </script>";
    exit();
}

$student_id   = $student['id'];
$student_name = $student['name'];
// Use classes.class_name directly; fallback only if null/empty
$class_name   = !empty($student['class_name']) ? $student['class_name'] : 'N/A';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $class_name        = $_POST['class_name'];
    $checkout_datetime = $_POST['checkout_datetime'];
    $checkin_datetime  = $_POST['checkin_datetime'];
    $reason            = $_POST['reason'];
    $place             = $_POST['place'];
    $letter            = null;

    // Handle file upload
    if (!empty($_FILES['letter']['name'])) {
        $target_dir = "../uploads/letters/";
        if (!file_exists($target_dir)) {
            mkdir($target_dir, 0777, true);
        }
        $file_name   = time() . "_" . basename($_FILES["letter"]["name"]);
        $target_file = $target_dir . $file_name;

        if (move_uploaded_file($_FILES["letter"]["tmp_name"], $target_file)) {
            $letter = $target_file;
        }
    }

    // Insert leave request
    $insert = $conn->prepare("INSERT INTO leave_requests 
        (student_id, class_name, checkout_datetime, checkin_datetime, reason, place, letter, hod_status, teacher_status)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', 'pending')");
    $insert->bind_param("issssss", $student_id, $class_name, $checkout_datetime, $checkin_datetime, $reason, $place, $letter);
    $insert->execute();

    echo "<script>alert('Leave request submitted successfully!'); window.location.href='leave_request.php';</script>";
    exit();
}

// Fetch student's previous requests
$requests = $conn->prepare("SELECT * FROM leave_requests WHERE student_id = ? ORDER BY created_at DESC");
$requests->bind_param("i", $student_id);
$requests->execute();
$result = $requests->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Leave Request</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root {
  --blue: #007BFF;
  --blue-dark: #0056b3;
  --white: #ffffff;
  --card-bg: rgba(255,255,255,0.95);
}

body {
  margin: 0;
  font-family: 'Poppins', sans-serif;
  background: url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;
  background-size: cover;
  color: #333;
  min-height: 100vh;
  display: flex;
  flex-direction: column;
}

header {
  background:rgba(0,123,255,0.85);
  color:var(--white);
  text-align:center;
  padding:25px;
  font-size:2rem;
  font-weight:600;
  letter-spacing:1px;
  box-shadow:0 4px 20px rgba(0,0,0,0.4);
  border-bottom:1px solid var(--glass-border);
  position:relative;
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

.container {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 40px 0;
}

.form-card {
  background: rgba(255, 255, 255, 0.3); /* transparent white */
  backdrop-filter: blur(10px); /* frosted glass */
  border-radius: 20px;
  box-shadow: 0 8px 30px rgba(0, 0, 0, 0.2);
  padding: 30px;
  width: 90%;
  max-width: 700px;
  margin-bottom: 40px;
  border: 1px solid rgba(255,255,255,0.2);
}

.form-card h2 {
  text-align: center;
  margin-bottom: 20px;
  color: var(--blue);
}

input, textarea, select {
  width: 100%;
  padding: 10px;
  border-radius: 10px;
  border: 1px solid #ccc;
  margin-bottom: 15px;
  font-size: 1rem;
}

button {
  background: var(--blue);
  color: var(--white);
  padding: 10px 20px;
  border: none;
  border-radius: 10px;
  cursor: pointer;
  font-size: 1rem;
  transition: 0.3s;
}

button:hover {
  background: var(--blue-dark);
}

.table-card {
  background: rgba(255, 255, 255, 0.3);
  border-radius: 20px;
  padding: 20px;
  width: 90%;
  max-width: 900px;
  box-shadow: 0 8px 30px rgba(0,0,0,0.2);
}

table {
  width: 100%;
  border-collapse: collapse;
  margin-top: 10px;
}

th, td {
  padding: 12px;
  text-align: center;
  border-bottom: 1px solid #ddd;
}

th {
  background: var(--blue);
  color: white;
}

.status {
  padding: 6px 10px;
  border-radius: 8px;
  color: #fff;
  font-weight: 600;
}

.pending { background: #ffc107; }
.approved { background: #28a745; }
.rejected { background: #dc3545; }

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
  <header>
    <a href="dashboard.php" class="back-btn">← Back</a>
    Leave Request
  </header>

<div class="container">

  <div class="form-card">
    <h2>Apply for Leave</h2>
    <form method="POST" enctype="multipart/form-data">
      <label>Student Name</label>
      <input type="text" value="<?= htmlspecialchars($student_name) ?>" readonly>

      <label>Class Name</label>
      <input type="text" name="class_name" value="<?= htmlspecialchars($class_name) ?>" required>

      <label>Check-out Date & Time</label>
      <input type="datetime-local" name="checkout_datetime" required>

      <label>Check-in Date & Time</label>
      <input type="datetime-local" name="checkin_datetime" required>

      <label>Reason</label>
      <textarea name="reason" rows="3" required></textarea>

      <label>Place</label>
      <input type="text" name="place" placeholder="Enter place" required>

      <label>Upload Leave Letter (optional)</label>
      <input type="file" name="letter" accept=".pdf,.jpg,.png,.jpeg">

      <button type="submit">Submit Request</button>
    </form>
  </div>

  <div class="table-card">
    <h2>My Leave Requests</h2>
    <table>
      <tr>
        <th>Class</th>
        <th>From</th>
        <th>To</th>
        <th>Reason</th>
        <th>Place</th>
        <th>Status</th>
      </tr>
      <?php while($row = $result->fetch_assoc()): ?>
        <tr>
          <td><?= htmlspecialchars($row['class_name']) ?></td>
          <td><?= htmlspecialchars($row['checkout_datetime']) ?></td>
          <td><?= htmlspecialchars($row['checkin_datetime']) ?></td>
          <td><?= htmlspecialchars($row['reason']) ?></td>
          <td><?= htmlspecialchars($row['place']) ?></td>
          <td>
            <span class="status 
              <?= ($row['hod_status']=='rejected' || $row['teacher_status']=='rejected')?'rejected':
                  (($row['hod_status']=='approved' && $row['teacher_status']=='approved')?'approved':'pending') ?>">
              <?= ($row['hod_status']=='rejected' || $row['teacher_status']=='rejected')?'Rejected':
                  (($row['hod_status']=='approved' && $row['teacher_status']=='approved')?'Approved':'Pending') ?>
            </span>
          </td>
        </tr>
      <?php endwhile; ?>
    </table>
  </div>

</div>

<footer>&copy; <?= date('Y'); ?> Student Management System</footer>
</body>
</html>
