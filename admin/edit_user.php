<?php
session_start();
require_once "../config/db.php";

// Access control
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

// Get user ID
if (!isset($_GET['id'])) {
    header("Location: manage_users.php");
    exit();
}

$user_id = intval($_GET['id']);

// Fetch user data
$stmt = $conn->prepare("SELECT * FROM users WHERE id=?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    echo "<script>alert('User not found'); window.location='manage_users.php';</script>";
    exit();
}

// Update user
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $role = trim($_POST['role']);

    $stmt = $conn->prepare("UPDATE users SET name=?, email=?, role=? WHERE id=?");
    $stmt->bind_param("sssi", $name, $email, $role, $user_id);
    $stmt->execute();

    echo "<script>alert('User details updated successfully!'); window.location='manage_users.php';</script>";
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Edit User - Admin</title>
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
    backdrop-filter: blur(8px);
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
    max-width: 600px;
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

form {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

label {
    font-weight: 600;
    font-size: 1rem;
    color: var(--white);
}

input, select {
    padding: 12px;
    border-radius: 8px;
    border: 1px solid var(--glass-border);
    background: rgba(255,255,255,0.1);
    color: var(--white);
    font-size: 1rem;
    outline: none;
    transition: 0.3s;
    backdrop-filter: blur(8px);
}

input:focus, select:focus {
    border-color: var(--blue);
    background: rgba(255,255,255,0.2);
}

option {
    color: #000;
}

.submit-btn {
    background: linear-gradient(45deg, var(--blue), var(--blue-dark));
    color: var(--white);
    padding: 14px;
    border: none;
    border-radius: 10px;
    font-size: 1.1rem;
    font-weight: 600;
    cursor: pointer;
    transition: 0.3s;
    box-shadow: 0 0 15px rgba(0,123,255,0.5);
}

.submit-btn:hover {
    background: linear-gradient(45deg, var(--blue-dark), var(--blue));
    transform: scale(1.05);
    box-shadow: 0 0 25px rgba(0,123,255,0.8);
}

.cancel-btn {
    text-align: center;
    display: block;
    margin-top: 15px;
    color: var(--white);
    font-weight: 500;
    text-decoration: none;
    transition: 0.3s;
}

.cancel-btn:hover {
    color: var(--blue);
    text-shadow: 0 0 10px var(--blue);
}

footer {
    background: rgba(0, 123, 255, 0.85);
    color: var(--white);
    text-align: center;
    padding: 18px;
    font-size: 1rem;
    box-shadow: 0 -4px 15px rgba(0,0,0,0.3);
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
  <a href="manage_users.php" class="back-btn">← Back</a> Edit User - Admin Panel</header>

<div class="main-wrapper">
    <div class="container">
        <h2>Edit User Details</h2>
        <form method="POST">
            <label for="name">Full Name</label>
            <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($user['name']); ?>" required>

            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" required>

            <label for="role">Role</label>
            <select id="role" name="role" required>
                <option value="student" <?php if($user['role']=='student') echo 'selected'; ?>>Student</option>
                <option value="teacher" <?php if($user['role']=='teacher') echo 'selected'; ?>>Teacher</option>
                <option value="admin" <?php if($user['role']=='admin') echo 'selected'; ?>>Admin</option>
                <option value="hod" <?php if($user['role']=='hod') echo 'selected'; ?>>Hod</option>
                <option value="parent" <?php if($user['role']=='parent') echo 'selected'; ?>>Parent</option>
            </select>

            <button type="submit" class="submit-btn">💾 Update User</button>
        </form>

        <a href="manage_users.php" class="cancel-btn">⬅ Back to Manage Users</a>
    </div>
</div>

<footer>&copy; <?php echo date('Y'); ?> Student Management System</footer>

</body>
</html>
