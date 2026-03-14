<?php
session_start();
require_once "../config/db.php";

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'hod') {
    header("Location: ../index.php");
    exit();
}

// Handle delete
if (isset($_GET['delete_id'])) {
    $delete_id = intval($_GET['delete_id']);
    $stmt = $conn->prepare("DELETE FROM teacher_profiles WHERE user_id = ?");
    $stmt->bind_param("i", $delete_id);
    $stmt->execute();
    header("Location: teacher_profiles.php");
    exit();
}

// Handle form submission (Add / Update)
if (isset($_POST['save_profile'])) {
    $user_id = intval($_POST['user_id']);
    $degree = $_POST['degree'];
    $institution = $_POST['institution'];
    $graduation_year = intval($_POST['graduation_year']);
    $other_details = $_POST['other_details'];

    $check = $conn->prepare("SELECT id FROM teacher_profiles WHERE user_id = ?");
    $check->bind_param("i", $user_id);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
        $stmt = $conn->prepare("UPDATE teacher_profiles SET degree=?, institution=?, graduation_year=?, other_details=? WHERE user_id=?");
        $stmt->bind_param("ssisi", $degree, $institution, $graduation_year, $other_details, $user_id);
    } else {
        $stmt = $conn->prepare("INSERT INTO teacher_profiles (user_id, degree, institution, graduation_year, other_details) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("issis", $user_id, $degree, $institution, $graduation_year, $other_details);
    }
    $stmt->execute();
    header("Location: teacher_profiles.php");
    exit();
}

// Fetch teachers and their profiles
$query = "
SELECT u.id AS user_id, u.name AS teacher_name, tp.degree, tp.institution, tp.graduation_year, tp.other_details
FROM users u
LEFT JOIN teacher_profiles tp ON u.id = tp.user_id
WHERE u.role='teacher'
ORDER BY u.name ASC
";
$result = $conn->query($query);

// Store for autofill
$teacher_profiles = [];
while ($row = $result->fetch_assoc()) {
    $teacher_profiles[$row['user_id']] = $row;
}

// Re-fetch for table
$result = $conn->query($query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Teacher Profiles</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root { --blue:#007BFF; --white:#fff; --card-bg:rgba(255,255,255,0.15); --glass-border:rgba(255,255,255,0.3); }
body { margin:0; font-family:'Poppins',sans-serif; background:url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed; background-size:cover; color:#fff; display:flex; flex-direction:column;}
header{background:rgba(0,123,255,0.85);color:var(--white);text-align:center;padding:25px;font-size:2rem;font-weight:600;letter-spacing:1px;box-shadow:0 4px 20px rgba(0,0,0,0.4);border-bottom:1px solid var(--glass-border);position:relative;}
.main-wrapper{flex:1; display:flex; justify-content:center; padding:40px 0;}
.container{background:var(--card-bg);backdrop-filter:blur(12px);border-radius:20px;padding:40px 50px;width:90%;max-width:1000px;box-shadow:0 10px 30px rgba(0,0,0,0.3);border:1px solid var(--glass-border);}
h2{text-align:center;margin-bottom:25px;color:var(--blue);font-weight:700;text-shadow:0 0 10px rgba(0,123,255,0.6);}
form {margin-bottom:30px; display:grid; grid-template-columns:1fr 1fr; gap:20px; background:rgba(255,255,255,0.1); padding:20px; border-radius:15px;}
form input, form select, form textarea{padding:10px; border-radius:8px; border:none;}
form button{grid-column:span 2; padding:12px; border:none; background:var(--blue); color:#fff; font-weight:600; cursor:pointer; border-radius:8px;}
table{width:100%; border-collapse:collapse; background:rgba(255,255,255,0.08); border-radius:10px; overflow:hidden; color:#fff; box-shadow:0 0 15px rgba(0,0,0,0.3);}
th, td{border:1px solid rgba(255,255,255,0.2); padding:14px; text-align:center;}
th{background:rgba(0,123,255,0.7); font-weight:600; letter-spacing:0.5px;}
table tr:hover td{background:rgba(255,255,255,0.15);}
a.delete-btn{color:#ff4d4d; text-decoration:none; font-weight:600;}
a.delete-btn:hover{color:#ff0000; text-decoration:underline;}
footer{background:rgba(0,123,255,0.85); color:#fff; text-align:center; padding:18px; font-size:1rem; border-top:1px solid var(--glass-border); margin-top:auto;}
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
  <a href="dashboard.php" class="back-btn">← Back</a>
  Teacher Profiles
</header>

<div class="main-wrapper">
  <div class="container">
    <h2>Add / Update Teacher Profile</h2>
    <form method="post" id="profileForm">
      <select name="user_id" id="teacherSelect" required>
        <option value="">Select Teacher</option>
        <?php 
        $teachers = $conn->query("SELECT id, name FROM users WHERE role='teacher' ORDER BY name ASC");
        while($row = $teachers->fetch_assoc()) { ?>
          <option value="<?= $row['id'] ?>"><?= htmlspecialchars($row['name']) ?></option>
        <?php } ?>
      </select>
      <input type="text" name="degree" id="degree" placeholder="Degree (e.g., B.Tech, M.Tech)" required>
      <input type="text" name="institution" id="institution" placeholder="Institution Name" required>
      <input type="number" name="graduation_year" id="graduation_year" placeholder="Graduation Year" required>
      <textarea name="other_details" id="other_details" placeholder="Other Details"></textarea>
      <button type="submit" name="save_profile">Save Profile</button>
    </form>

    <h2>All Teachers</h2>
    <table>
      <tr>
        <th>ID</th>
        <th>Teacher Name</th>
        <th>Degree</th>
        <th>Institution</th>
        <th>Graduation Year</th>
        <th>Other Details</th>
        <th>Action</th>
      </tr>
      <?php
      $result = $conn->query($query);
      while($row = $result->fetch_assoc()) { ?>
      <tr>
        <td><?= $row['user_id'] ?></td>
        <td><?= htmlspecialchars($row['teacher_name']) ?></td>
        <td><?= htmlspecialchars($row['degree'] ?? 'N/A') ?></td>
        <td><?= htmlspecialchars($row['institution'] ?? 'N/A') ?></td>
        <td><?= htmlspecialchars($row['graduation_year'] ?? 'N/A') ?></td>
        <td><?= htmlspecialchars($row['other_details'] ?? 'N/A') ?></td>
        <td>
          <?php if ($row['degree']) { ?>
            <a href="?delete_id=<?= $row['user_id'] ?>" class="delete-btn" onclick="return confirm('Are you sure you want to delete this profile?');">Delete</a>
          <?php } else { echo '—'; } ?>
        </td>
      </tr>
      <?php } ?>
    </table>
  </div>
</div>

<footer>&copy; <?= date('Y'); ?> Student Management System</footer>

<script>
const teacherProfiles = <?php echo json_encode($teacher_profiles); ?>;

document.getElementById('teacherSelect').addEventListener('change', function() {
    const selectedId = this.value;
    if(selectedId && teacherProfiles[selectedId]){
        const profile = teacherProfiles[selectedId];
        document.getElementById('degree').value = profile.degree ?? '';
        document.getElementById('institution').value = profile.institution ?? '';
        document.getElementById('graduation_year').value = profile.graduation_year ?? '';
        document.getElementById('other_details').value = profile.other_details ?? '';
    } else {
        document.getElementById('degree').value = '';
        document.getElementById('institution').value = '';
        document.getElementById('graduation_year').value = '';
        document.getElementById('other_details').value = '';
    }
});
</script>

</body>
</html>
