<?php
session_start();
require_once "config/db.php";

$error = "";
$success = "";

if(isset($_POST['register'])){
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);
    $role = $_POST['role'];

    $stmt = $conn->prepare("SELECT id FROM users WHERE email=?");
    $stmt->bind_param("s",$email);
    $stmt->execute();
    $result = $stmt->get_result();
    if($result->num_rows > 0){
        $error = "Email already registered";
    } else {
        $stmt = $conn->prepare("INSERT INTO users (name,email,password_plain,role) VALUES (?,?,?,?)");
        $stmt->bind_param("ssss",$name,$email,$password,$role);
        if($stmt->execute()){
            $success = "Registration successful. <a href='index.php'>Login here</a>";
        } else {
            $error = "Registration failed. Try again!";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register - SMS</title>
<style>
body {
  margin: 0;
  padding: 0;
  font-family: 'Poppins', sans-serif;
  background: url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;
  background-size: cover;
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  color: black;
}
header, footer { background:#007BFF; color:white; padding:15px 20px; text-align:center;}
.container { width: 90%; max-width: 400px; margin: 50px auto; padding:20px; background:#fff; border-radius:10px; box-shadow:0 0 10px rgba(0,0,0,0.1);}
input, select { width: 100%; padding: 8px; margin:5px 0 15px 0; border-radius:5px; border:1px solid #ccc;}
button { background:#007BFF; color:white; border:none; padding:10px 20px; border-radius:5px; cursor:pointer;}
button:hover { background:#0056b3;}
a { color:#007BFF; text-decoration:none;}
a:hover { text-decoration: underline; }
</style>
</head>
<body>
<header><h1>Student Management System</h1></header>
<div class="container">
<h2>Register</h2>
<?php if($error!=""){ echo "<p style='color:red;'>$error</p>"; } ?>
<?php if($success!=""){ echo "<p style='color:green;'>$success</p>"; } ?>
<form method="POST">
<label>Name:</label>
<input type="text" name="name" required>
<label>Email:</label>
<input type="email" name="email" required>
<label>Password:</label>
<input type="password" name="password" required>
<label>Role:</label>
<select name="role" required>
<option value="">--Select Role--</option>
<option value="student">Student</option>
<option value="parent">Parent</option>
<option value="teacher">Teacher</option>
<option value="hod">HOD</option>
</select>
<button type="submit" name="register">Register</button>
</form>
<p>Already registered? <a href="index.php">Login here</a></p>
</div>
<footer>&copy; <?php echo date('Y'); ?> Student Management System</footer>
</body>
</html>
