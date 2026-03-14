<?php
session_start();
require_once "config/db.php";

$message = "";

if (isset($_POST['login'])) {
    $email = $_POST['email'];
    $password = $_POST['password'];

    $stmt = $conn->prepare("SELECT * FROM users WHERE email=? AND password_plain=?");
    $stmt->bind_param("ss", $email, $password);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows == 1) {
        $user = $result->fetch_assoc();
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['role'] = $user['role'];

        // Redirect based on role
        switch ($user['role']) {
            case 'admin':
                header("Location: admin/dashboard.php");
                break;
            case 'hod':
                header("Location: hod/dashboard.php");
                break;
            case 'teacher':
                header("Location: teacher/dashboard.php");
                break;
            case 'student':
                header("Location: student/dashboard.php");
                break;
            case 'parent':
                header("Location: parent/dashboard.php");
                break;
            default:
                header("Location: dashboard.php");
        }
        exit();
    } else {
        $message = "❌ Invalid email or password!";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Login - Student Management System</title>
<link rel="stylesheet" href="assets/css/style.css">
<style>
body {
    margin: 0;
    padding: 0;
    font-family: 'Poppins', sans-serif;
    background: url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;
    background-size: cover;
    display: flex;
    flex-direction: column;
    min-height: 100vh;
}
header {
    text-align: center;
    color: white;
    padding: 20px;
    background: rgba(0, 0, 50, 0.6);
    font-size: 1.8rem;
}
.container {
    flex: 1;
    display: flex;
    justify-content: center;
    align-items: center;
}
.login-box {
    background: rgba(255,255,255,0.9);
    padding: 40px;
    border-radius: 15px;
    width: 350px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.3);
}
.login-box h2 {
    text-align: center;
    margin-bottom: 25px;
    color: #0a3d62;
}
.login-box label {
    display: block;
    margin-bottom: 5px;
    color: #333;
}
.login-box input {
    width: 100%;
    padding: 10px;
    margin-bottom: 20px;
    border: 1px solid #ccc;
    border-radius: 8px;
    transition: border 0.3s;
}
.login-box input:focus {
    border-color: #007BFF;
    outline: none;
}
button {
    width: 100%;
    padding: 10px;
    background: #007BFF;
    color: white;
    border: none;
    border-radius: 8px;
    font-size: 1rem;
    cursor: pointer;
    transition: background 0.3s;
}
button:hover {
    background: #0056b3;
}
.links {
    text-align: center;
    margin-top: 15px;
}
.links a {
    color: #007BFF;
    text-decoration: none;
    margin: 0 5px;
}
.links a:hover {
    text-decoration: underline;
}
footer {
    text-align: center;
    color: white;
    padding: 15px;
    background: rgba(0,0,50,0.7);
}
</style>
</head>
<body>
<header>
    <h1>Student Management System</h1>
</header>

<div class="container">
    <div class="login-box">
        <h2>Login</h2>
        <?php if($message) echo "<p style='color:red;text-align:center;'>$message</p>"; ?>
        <form method="POST">
            <label>Email</label>
            <input type="email" name="email" required placeholder="Enter your email">

            <label>Password</label>
            <input type="password" name="password" required placeholder="Enter your password">

            <button type="submit" name="login">Login</button>
        </form>
        <div class="links">
            <a href="register.php">Register</a> |
            <a href="forgot_password.php">Forgot Password?</a>
        </div>
    </div>
</div>

<footer>
    &copy; <?php echo date('Y'); ?> Student Management System 
</footer>
</body>
</html>
