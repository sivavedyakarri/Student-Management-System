<?php
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'teacher') {
    header('Location: ../login.php');
    exit();
}

$user_id = $_SESSION['user_id'];

// Fetch subjects for this teacher
$sub_stmt = $conn->prepare("SELECT id, name, code FROM subjects WHERE subject_teacher_id = ?");
$sub_stmt->bind_param("i", $user_id);
$sub_stmt->execute();
$sub_result = $sub_stmt->get_result();

$message = "";

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Handle new subject
    if (!empty($_POST['new_subject'])) {
        $new_subject = trim($_POST['new_subject']);

        $check_sub = $conn->prepare("SELECT id FROM subjects WHERE name=? AND subject_teacher_id=?");
        $check_sub->bind_param("si", $new_subject, $user_id);
        $check_sub->execute();
        $check_sub->store_result();
        $sub_id = null;

        if ($check_sub->num_rows > 0) {
            $check_sub->bind_result($sub_id);
            $check_sub->fetch();
        } else {
            $insert_sub = $conn->prepare("INSERT INTO subjects (name, code, subject_teacher_id, year, semester) VALUES (?,?,?,1,1)");
            $code = strtoupper(substr($new_subject, 0, 4));
            $insert_sub->bind_param("ssi", $new_subject, $code, $user_id);
            $insert_sub->execute();
            $sub_id = $conn->insert_id;
        }

        $subject_id = $sub_id;
    } else {
        $subject_id = $_POST['subject_id'];
    }

    $exam_name = $_POST['exam_name'];
    $exam_date = $_POST['exam_date'];
    $marks_data = $_POST['marks'];

    foreach ($marks_data as $student_id => $data) {
        $marks_obtained = $data['marks_obtained'];
        $total_marks = $data['total_marks'];

        if ($marks_obtained !== "" && $total_marks !== "") {
            $check = $conn->prepare("SELECT id FROM marks WHERE student_id=? AND subject_id=? AND exam_name=?");
            $check->bind_param("iis", $student_id, $subject_id, $exam_name);
            $check->execute();
            $check->store_result();

            if ($check->num_rows > 0) {
                $update = $conn->prepare("UPDATE marks SET marks_obtained=?, total_marks=?, exam_date=? WHERE student_id=? AND subject_id=? AND exam_name=?");
                $update->bind_param("ddsiis", $marks_obtained, $total_marks, $exam_date, $student_id, $subject_id, $exam_name);
                $update->execute();
            } else {
                $insert = $conn->prepare("INSERT INTO marks (student_id, subject_id, exam_name, marks_obtained, total_marks, exam_date) VALUES (?,?,?,?,?,?)");
                $insert->bind_param("iiddss", $student_id, $subject_id, $exam_name, $marks_obtained, $total_marks, $exam_date);
                $insert->execute();
            }
        }
    }

    $message = "Marks saved successfully!";
}

$students = $conn->query("SELECT * FROM students ORDER BY roll_no ASC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Marks Management</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
/* --- Your same CSS --- */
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
.main-wrapper {
  flex:1;
  display:flex;
  justify-content:center;
  padding:40px 20px;
}
.container {
  width:100%;
  max-width:1200px;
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
.form-section {
  display:flex;
  flex-wrap:wrap;
  gap:15px;
  margin-bottom:25px;
  justify-content:center;
}
.form-section select, .form-section input[type="text"], .form-section input[type="date"] {
  padding:10px;
  border-radius:8px;
  border:none;
  width:220px;
  background:rgba(255,255,255,0.15);
  color:darkblue;
}
.alert {
  text-align:center;
  border-radius:15px;
  font-weight:500;
  animation: fadeOut 1s ease-in-out 4s forwards;
  margin-bottom:15px;
  padding:10px;
  background: rgba(40,167,69,0.2);
  color: var(--green);
}
@keyframes fadeOut { to { opacity:0; visibility:hidden; } }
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
.progress {
  height:16px;
  border-radius:10px;
  overflow:hidden;
  background:rgba(255,255,255,0.2);
  margin-top:5px;
  position:relative;
}
.progress-bar {
  background: linear-gradient(90deg,#00b3ff,#007bff);
  width:0%;
  height:100%;
  transition:0.3s;
  border-radius:10px;
  font-weight:600;
  text-align:center;
  color:#fff;
  line-height:16px;
  font-size:0.9rem;
}
.save-btn {
  display:block;
  margin:30px auto 0 auto;
  background:var(--green);
  color:#fff;
  border:none;
  padding:12px 25px;
  border-radius:10px;
  font-weight:600;
  cursor:pointer;
  transition:0.3s;
}
.save-btn:hover { background:#218838; transform:scale(1.05); }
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
  <a href="dashboard.php" class="back-btn">← Back</a>
  Marks Management
</header>

<div class="main-wrapper">
  <div class="container">
    <h2>📊 Enter Student Marks</h2>

    <?php if($message): ?>
      <div class="alert"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <form method="POST">
      <div class="form-section">
        <select name="subject_id" id="subject_select">
          <option value="">Select Subject</option>
          <?php while($sub = $sub_result->fetch_assoc()): ?>
            <option value="<?= $sub['id'] ?>"><?= htmlspecialchars($sub['name']) ?> (<?= htmlspecialchars($sub['code']) ?>)</option>
          <?php endwhile; ?>
        </select>
        <input type="text" name="new_subject" id="new_subject" placeholder="Or enter new subject">
        <button type="button" id="view_marks_btn" style="padding:10px 15px; border-radius:6px; background:#ffc107; border:none; cursor:pointer; color:#000;">👁 View Marks</button>
        <input type="text" name="exam_name" placeholder="Exam Name" required>
        <input type="date" name="exam_date" required>
      </div>

      <table class="table">
        <thead>
          <tr>
            <th>Roll No</th>
            <th>Student ID</th>
            <th>Marks Obtained</th>
            <th>Total Marks</th>
            <th>Percentage</th>
          </tr>
        </thead>
        <tbody>
          <?php if($students->num_rows > 0): ?>
            <?php while($stu = $students->fetch_assoc()): ?>
              <tr>
                <td><?= htmlspecialchars($stu['roll_no']) ?></td>
                <td><?= htmlspecialchars($stu['id'] ?? 'N/A') ?></td>
                <td><input type="number" step="0.01" name="marks[<?= $stu['id'] ?>][marks_obtained]" class="marks-obtained" placeholder="Obtained"></td>
                <td><input type="number" step="0.01" name="marks[<?= $stu['id'] ?>][total_marks]" class="total-marks" placeholder="Total"></td>
                <td>
                  <div class="progress">
                    <div class="progress-bar">0%</div>
                  </div>
                </td>
              </tr>
            <?php endwhile; ?>
          <?php else: ?>
            <tr><td colspan="5">No students found.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>

      <?php if($students->num_rows > 0): ?>
        <button type="submit" class="save-btn">💾 Save Marks</button>
      <?php endif; ?>
    </form>
  </div>
</div>

<footer>&copy; <?= date('Y'); ?> Student Management System</footer>

<script>
// Live percentage calculation
document.querySelectorAll('tbody tr').forEach(row=>{
  const marksObt = row.querySelector('.marks-obtained');
  const totalMarks = row.querySelector('.total-marks');
  const bar = row.querySelector('.progress-bar');

  function updatePercentage(){
    const m = parseFloat(marksObt.value);
    const t = parseFloat(totalMarks.value);
    if(t>0 && m>=0){
      const p = Math.min(100,(m/t)*100);
      bar.style.width = p+'%';
      bar.textContent = p.toFixed(1)+'%';
      
      if(p>=75) bar.style.background='linear-gradient(90deg,#28a745,#00ff99)';
      else if(p>=50) bar.style.background='linear-gradient(90deg,#ffc107,#ffeb3b)';
      else bar.style.background='linear-gradient(90deg,#dc3545,#ff6b6b)';
      
    } else {
      bar.style.width='0%';
      bar.textContent='0%';
      bar.style.background='linear-gradient(90deg,#00b3ff,#007bff)';
    }
  }

  marksObt.addEventListener('input', updatePercentage);
  totalMarks.addEventListener('input', updatePercentage);
});

// Redirect button for viewing marks
document.getElementById('view_marks_btn')?.addEventListener('click', function() {
  const select = document.getElementById('subject_select');
  const subject_id = select.value;
  if(subject_id) {
    window.location.href = `view_marks.php?subject_id=${subject_id}`;
  } else {
    alert('Please select a subject first!');
  }
});
</script>

</body>
</html>
