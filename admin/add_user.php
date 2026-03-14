<?php
session_start();
require_once "../config/db.php";

// Access control
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

$message = "";

// Handle form submission
if (isset($_POST['add_user'])) {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);
    $role = $_POST['role'];

    // Check if email already exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE email=?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        $message = "Email already exists!";
    } else {
        // Insert new user
        $stmt = $conn->prepare("INSERT INTO users (name, email, password_plain, role) VALUES (?,?,?,?)");
        $stmt->bind_param("ssss", $name, $email, $password, $role);
        if ($stmt->execute()) {
            $message = "User added successfully!";
        } else {
            $message = "Error adding user!";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Add New User - Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root {
  --blue: #007BFF;
  --blue-dark: #0056b3;
  --white: #ffffff;
  --card-bg: rgba(255,255,255,0.25); /* glass effect */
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
    color: #333;
}

header {
    background: var(--blue);
    color: var(--white);
    text-align: center;
    padding: 20px;
    font-size: 1.8rem;
    box-shadow: 0 4px 15px rgba(0,0,0,0.3);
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
    backdrop-filter: blur(10px); /* glass effect */
    border-radius: 20px;
    padding: 30px 40px;
    width: 90%;
    max-width: 500px;
    box-shadow: 0 8px 25px rgba(0,0,0,0.2);
}

h2 {
    text-align: center;
    margin-bottom: 25px;
    color: var(--blue);
}

form label {
    display: block;
    margin-bottom: 8px;
    font-weight: 600;
    color: #fff;
}

form input, form select {
    width: 100%;
    padding: 10px;
    margin-bottom: 15px;
    border-radius: 8px;
    border: 1px solid rgba(255,255,255,0.5);
    background: rgba(255,255,255,0.15);
    color: blue-dark;
    font-weight: 500;
}

form input::placeholder {
    color: rgba(255,255,255,0.7);
}

button {
    width: 100%;
    padding: 12px;
    background: var(--blue);
    color: var(--white);
    border: none;
    border-radius: 8px;
    font-weight: 600;
    cursor: pointer;
    transition: 0.3s;
}

button:hover {
    background: var(--blue-dark);
}

.message {
    text-align: center;
    margin-bottom: 15px;
    font-weight: 600;
    color: #fff;
}

footer {
    background: var(--blue);
    color: var(--white);
    text-align: center;
    padding: 15px;
    font-size: 0.9rem;
    box-shadow: 0 -4px 15px rgba(0,0,0,0.3);
    margin-top: auto;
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
  <a href="manage_users.php" class="back-btn">← Back</a> Admin Dashboard - Add User</header>

<div class="main-wrapper">
    <div class="container">
        <h2>Add New User</h2>
        <?php if($message) echo "<div class='message'>$message</div>"; ?>
        <form method="POST">
            <label>Name</label>
            <input type="text" name="name" placeholder="Enter full name" required>
            
            <label>Email</label>
            <input type="email" name="email" placeholder="Enter email address" required>
            
            <label>Password</label>
            <input type="password" name="password" placeholder="Enter password" required>
            
            <label>Role</label>
            <select name="role" required>
                <option value="">Select Role</option>
                <option value="hod">HOD</option>
                <option value="teacher">Teacher</option>
                <option value="student">Student</option>
                <option value="parent">Parent</option>
            </select>
            
            <button type="submit" name="add_user">➕ Add User</button>
        </form>
    </div>
</div>

<footer>&copy; <?php echo date('Y'); ?> Student Management System</footer>

</body>
</html>
