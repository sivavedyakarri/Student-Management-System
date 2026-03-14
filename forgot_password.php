<?php
session_start();
require_once "config/db.php";

$conn->set_charset('utf8mb4');

function h($s){ return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

$error   = $_SESSION['err']     ?? "";
$success = $_SESSION['success'] ?? "";
unset($_SESSION['err'], $_SESSION['success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if ($email === '') {
        $_SESSION['err'] = "Please enter your registered email.";
        header("Location: forgot_password.php");
        exit;
    }

    // Find user (check if email exists in database)
    $stmt = $conn->prepare("SELECT id, name FROM users WHERE email = ? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $res  = $stmt->get_result();
    $user = $res->fetch_assoc();
    $stmt->close();

    if (!$user) {
        // Email not found
        $_SESSION['err'] = "Email not found. Please enter a registered email.";
        header("Location: forgot_password.php");
        exit;
    }

    // Email exists -> allow reset
    $_SESSION['reset_user_id'] = (int)$user['id'];

    // Optional: if you want a success message on reset page, use:
    // $_SESSION['success'] = "Email verified. Please set your new password.";

    header("Location: reset_password.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Forgot Password - Student Management System</title>
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<style>
:root{
  --header:#5f5c8d;        /* purple header/footer like your login */
  --header-dark:#4c496f;
  --card-bg:#ffffff;
  --page-bg:#f5f5f9;
  --blue:#007bff;
  --blue-dark:#0060cc;
  --muted:#6b7280;
  --danger:#b91c1c;
  --success:#166534;
}
*{box-sizing:border-box;margin:0;padding:0;font-family:'Poppins',sans-serif;}
body{
  min-height:100vh;
  display:flex;
  flex-direction:column;
  background:
    radial-gradient(circle at 15% 20%, rgba(0,123,255,0.06) 0, transparent 45%),
    radial-gradient(circle at 80% 80%, rgba(97,93,141,0.12) 0, transparent 50%),
    var(--page-bg);
  background: url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;
}
.header{
  background:linear-gradient(135deg,var(--header),var(--header-dark));
  color:#fff;
  text-align:center;
  padding:26px 16px 24px;
  box-shadow:0 4px 14px rgba(15,23,42,0.25);
}
.header h1{
  font-size:2.1rem;
  letter-spacing:0.04em;
}
.main{
  flex:1;
  display:flex;
  align-items:center;
  justify-content:center;
  padding:30px 12px;
}
.card{
  width:100%;
  max-width:430px;
  background:var(--card-bg);
  border-radius:30px;
  padding:28px 30px 26px;
  box-shadow:0 24px 60px rgba(15,23,42,0.20);
}
.card-title{
  text-align:center;
  font-size:1.4rem;
  font-weight:600;
  margin-bottom:4px;
  color:#083b66;
}
.card-subtitle{
  text-align:center;
  font-size:0.9rem;
  color:var(--muted);
  margin-bottom:20px;
}
label{
  display:block;
  font-size:0.9rem;
  font-weight:500;
  margin-bottom:6px;
}
input[type="email"]{
  width:100%;
  padding:10px 11px;
  border-radius:10px;
  border:1px solid #d1d5db;
  font-size:0.95rem;
  margin-bottom:10px;
}
input[type="email"]:focus{
  outline:none;
  border-color:#93c5fd;
  box-shadow:0 0 0 1px #bfdbfe;
}
button{
  width:100%;
  padding:11px 14px;
  margin-top:6px;
  border:none;
  border-radius:999px;
  background:linear-gradient(135deg,var(--blue),var(--blue-dark));
  color:#fff;
  font-weight:600;
  font-size:0.95rem;
  cursor:pointer;
  box-shadow:0 12px 30px rgba(0,123,255,0.40);
}
button:hover{
  filter:brightness(1.05);
}
.alert{
  padding:9px 10px;
  border-radius:10px;
  margin-bottom:12px;
  font-size:0.86rem;
  transition:opacity .5s ease;  /* fade animation */
}
.alert-error{
  background:#fee2e2;
  color:var(--danger);
  border:1px solid #fecaca;
}
.alert-success{
  background:#dcfce7;
  color:var(--success);
  border:1px solid #bbf7d0;
}
.links{
  margin-top:16px;
  text-align:center;
  font-size:0.86rem;
}
.links a{
  color:var(--blue-dark);
  text-decoration:none;
}
.links a:hover{ text-decoration:underline; }
.footer{
  background:var(--header);
  color:#e5e7eb;
  text-align:center;
  padding:10px 16px;
  font-size:0.82rem;
}
.footer span{color:#c7d2fe;}
</style>
</head>
<body>

<div class="header">
  <h1>Student Management System</h1>
</div>

<div class="main">
  <div class="card">
    <div class="card-title">Forgot Password</div>
    <div class="card-subtitle">Enter your registered email and continue to reset.</div>

    <?php if($error): ?>
      <div class="alert alert-error"><?php echo h($error); ?></div>
    <?php endif; ?>
    <?php if($success): ?>
      <div class="alert alert-success"><?php echo h($success); ?></div>
    <?php endif; ?>

    <form method="POST" action="forgot_password.php">
      <label for="email">Registered Email</label>
      <input type="email" id="email" name="email" placeholder="you@example.com" required>
      <button type="submit">Continue</button>
    </form>

    <div class="links">
      Remembered your password?
      <a href="index.php">Back to Login</a>
    </div>
  </div>
</div>

<div class="footer">
  © <?php echo date('Y'); ?> Student Management System
</div>

<script>
// Auto-hide alerts after 3.5 seconds
setTimeout(function() {
  document.querySelectorAll('.alert').forEach(function(el){
    el.style.opacity = '0';
    setTimeout(function(){ el.remove(); }, 600); // wait for fade-out
  });
}, 3500);
</script>

</body>
</html>
