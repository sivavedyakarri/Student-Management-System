<?php
session_start();
require_once "config/db.php";

$conn->set_charset("utf8mb4");

function h($s){ return htmlspecialchars($s, ENT_QUOTES, "UTF-8"); }

$error   = "";
$success = $_SESSION['success'] ?? "";
unset($_SESSION['success']);

if (!isset($_SESSION['reset_user_id'])) {
    $_SESSION['err'] = "Reset session expired. Please try again.";
    header("Location: forgot_password.php");
    exit;
}

$user_id = (int)$_SESSION['reset_user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $p = trim($_POST['new_password'] ?? '');
    $c = trim($_POST['confirm_password'] ?? '');

    if ($p === '' || $c === '') {
        $error = "Please fill all fields.";
    } elseif ($p !== $c) {
        $error = "Passwords do not match.";
    } elseif (strlen($p) < 6) {
        $error = "Password must be at least 6 characters.";
    } else {
        $u = $conn->prepare("UPDATE users SET password_plain=? WHERE id=?");
        $u->bind_param("si", $p, $user_id);
        if ($u->execute()) {
            $u->close();
            unset($_SESSION['reset_user_id']);
            $_SESSION['success'] = "Password reset successful. You can now login.";
            header("Location: index.php");
            exit;
        } else {
            $error = "Failed to reset password. Please try again.";
            $u->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Reset Password - Student Management System</title>
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<style>
:root{
  --header:#5f5c8d;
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
    radial-gradient(circle at 20% 15%, rgba(0,123,255,0.08) 0, transparent 45%),
    radial-gradient(circle at 80% 85%, rgba(97,93,141,0.16) 0, transparent 50%),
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
input[type="password"]{
  width:100%;
  padding:10px 11px;
  border-radius:10px;
  border:1px solid #d1d5db;
  font-size:0.95rem;
  margin-bottom:10px;
}
input[type="password"]:focus{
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
  transition:opacity .5s ease;   /* 👈 smooth fade-out */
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
    <div class="card-title">Reset Password</div>
    <div class="card-subtitle">Choose a new password for your account.</div>

    <?php if($error): ?>
      <div class="alert alert-error"><?php echo h($error); ?></div>
    <?php endif; ?>
    <?php if($success): ?>
      <div class="alert alert-success"><?php echo h($success); ?></div>
    <?php endif; ?>

    <form method="POST" action="reset_password.php">
      <label for="new_password">New Password</label>
      <input type="password" id="new_password" name="new_password" required>

      <label for="confirm_password" style="margin-top:6px;">Confirm New Password</label>
      <input type="password" id="confirm_password" name="confirm_password" required>

      <button type="submit">Update Password</button>
    </form>

    <div class="links">
      <a href="index.php">Back to Login</a>
    </div>
  </div>
</div>

<div class="footer">
  © <?php echo date('Y'); ?> Student Management System
</div>

<script>
// Auto-hide alerts after 3–5 seconds
setTimeout(function() {
  document.querySelectorAll('.alert').forEach(function(el){
    el.style.opacity = '0';
    // after transition ends, remove element
    setTimeout(function(){ el.remove(); }, 600);
  });
}, 3500); // 3.5 seconds (you can change to 3000–5000)
</script>

</body>
</html>
