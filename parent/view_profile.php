<?php
// parent/view_profile.php
// Profile page styled to match parent/dashboard.php theme.
// Requires ../config/db.php to provide mysqli $conn
session_start();
require_once __DIR__ . '/../config/db.php';

// --- sanity checks ---
if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Database connection not initialized. Check ../config/db.php");
}
$conn->set_charset('utf8mb4');

// Access control: allow parent or admin
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'parent' && $_SESSION['role'] !== 'admin')) {
    header('Location: ../index.php');
    exit();
}

// Robust user id detection
$user_id = 0;
if (!empty($_SESSION['user_id'])) $user_id = (int)$_SESSION['user_id'];
elseif (!empty($_SESSION['parent_id'])) $user_id = (int)$_SESSION['parent_id'];
elseif (!empty($_SESSION['id'])) $user_id = (int)$_SESSION['id'];
if ($user_id <= 0) { echo "Please login."; exit(); }

// helpers: table columns
function get_columns($conn, $table) {
    $cols = [];
    $res = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "`");
    if ($res) while ($r = $res->fetch_assoc()) $cols[] = $r['Field'];
    return $cols;
}
$users_cols = get_columns($conn, 'users');
function has_col($cols, $c) { return in_array($c, $cols, true); }

// Build select list dynamically
$want = ['id','name','email','contact','address','profile_pic','role','created_at','password','password_plain'];
$select_cols = array_values(array_intersect($want, $users_cols));
if (empty($select_cols)) $select_cols = ['id','name','email'];
$select_sql = implode(',', array_map(function($c){ return "`$c`"; }, $select_cols));

// fetch user
$stmt = $conn->prepare("SELECT {$select_sql} FROM users WHERE id = ? LIMIT 1");
if (!$stmt) die("DB prepare error: " . $conn->error);
$stmt->bind_param('i', $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$user) { echo "User not found."; exit(); }

// children count
$cnt = $conn->prepare("SELECT COUNT(*) AS c FROM students WHERE parent_id = ?");
$cnt->bind_param('i', $user_id);
$cnt->execute();
$total_children = (int)($cnt->get_result()->fetch_assoc()['c'] ?? 0);
$cnt->close();

// uploads dir (relative path stored in DB: uploads/profile_pics/...)
$upload_rel_dir = 'uploads/profile_pics';
$try_dir = __DIR__ . '/../' . $upload_rel_dir;
if (!is_dir($try_dir)) @mkdir($try_dir, 0755, true);
$upload_dir = realpath($try_dir);
if ($upload_dir === false) die("Cannot prepare uploads directory.");

// CSRF
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf_token'];

// messages
$errors = [];
$success = '';

// ---------- handlers ----------

// remove avatar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'remove_avatar') {
    if (!isset($_POST['csrf']) || $_POST['csrf'] !== $csrf) $errors[] = "Invalid request (CSRF).";
    else {
        if (!empty($user['profile_pic'])) {
            $old = realpath(__DIR__ . '/../' . ltrim($user['profile_pic'], '/'));
            if ($old && strpos($old, $upload_dir) === 0 && is_file($old)) @unlink($old);
        }
        if (has_col($users_cols, 'profile_pic')) {
            $u = $conn->prepare("UPDATE users SET profile_pic = NULL WHERE id = ?");
            $u->bind_param('i', $user_id); $u->execute(); $u->close();
            $user['profile_pic'] = null;
            $success = "Profile picture removed.";
        } else $errors[] = "No profile_pic column in users table.";
    }
}

// update profile
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    if (!isset($_POST['csrf']) || $_POST['csrf'] !== $csrf) $errors[] = "Invalid request (CSRF).";
    else {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $contact = trim((string)($_POST['contact'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));
        if ($name === '') $errors[] = "Name is required.";
        if ($email === '') $errors[] = "Email is required.";
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email.";

        // unique email check
        if (empty($errors)) {
            $chk = $conn->prepare("SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1");
            $chk->bind_param('si', $email, $user_id);
            $chk->execute();
            $exists = $chk->get_result()->fetch_assoc();
            $chk->close();
            if ($exists) $errors[] = "Email already used by another account.";
        }

        if (empty($errors)) {
            $updates = []; $types = ''; $params = [];
            if (has_col($users_cols,'name'))  { $updates[] = "name = ?";  $types .= 's'; $params[] = $name; }
            if (has_col($users_cols,'email')) { $updates[] = "email = ?"; $types .= 's'; $params[] = $email; }
            if (has_col($users_cols,'contact')){ $updates[] = "contact = ?"; $types .= 's'; $params[] = $contact; }
            if (has_col($users_cols,'address')){ $updates[] = "address = ?"; $types .= 's'; $params[] = $address; }

            if (!empty($updates)) {
                $sql = "UPDATE users SET " . implode(',', $updates) . " WHERE id = ?";
                $types .= 'i'; $params[] = $user_id;
                $u = $conn->prepare($sql);
                if (!$u) $errors[] = "DB error: " . $conn->error;
                else {
                    $u->bind_param($types, ...$params);
                    if ($u->execute()) {
                        $success = "Profile updated.";
                        if (has_col($users_cols,'name')) $user['name'] = $name;
                        if (has_col($users_cols,'email')) $user['email'] = $email;
                        if (has_col($users_cols,'contact')) $user['contact'] = $contact;
                        if (has_col($users_cols,'address')) $user['address'] = $address;
                    } else $errors[] = "Failed to update.";
                    $u->close();
                }
            } else $errors[] = "No updatable columns found.";
        }
    }
}

// upload avatar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload_avatar') {
    if (!isset($_POST['csrf']) || $_POST['csrf'] !== $csrf) $errors[] = "Invalid request (CSRF).";
    else {
        if (empty($_FILES['profile_pic']) || $_FILES['profile_pic']['error'] === UPLOAD_ERR_NO_FILE) {
            $errors[] = "Pick an image to upload.";
        } else {
            $f = $_FILES['profile_pic'];
            if ($f['error'] !== UPLOAD_ERR_OK) $errors[] = "Upload error code " . intval($f['error']);
            else {
                $maxSize = 2.5 * 1024 * 1024;
                if ($f['size'] > $maxSize) $errors[] = "Image too large (max 2.5MB).";
                $info = @getimagesize($f['tmp_name']);
                if ($info === false) $errors[] = "File is not a valid image.";
                else {
                    $mime = $info['mime'];
                    $map = ['image/jpeg'=>'jpg','image/jpg'=>'jpg','image/png'=>'png'];
                    if (!isset($map[$mime])) $errors[] = "Only JPG/PNG allowed.";
                }

                if (empty($errors)) {
                    $ext = $map[$mime];
                    $safe = 'user_' . $user_id . '_' . time() . '.' . $ext;
                    $dest = $upload_dir . DIRECTORY_SEPARATOR . $safe;
                    if (@move_uploaded_file($f['tmp_name'], $dest)) {
                        @chmod($dest, 0644);
                        $dbpath = $upload_rel_dir . '/' . $safe;
                        // delete previous if inside upload_dir
                        if (!empty($user['profile_pic'])) {
                            $old = realpath(__DIR__ . '/../' . ltrim($user['profile_pic'],'/'));
                            if ($old && strpos($old, $upload_dir) === 0 && is_file($old)) @unlink($old);
                        }
                        if (has_col($users_cols,'profile_pic')) {
                            $u = $conn->prepare("UPDATE users SET profile_pic = ? WHERE id = ?");
                            $u->bind_param('si', $dbpath, $user_id);
                            if ($u->execute()) {
                                $success = "Profile picture updated.";
                                $user['profile_pic'] = $dbpath;
                            } else {
                                $errors[] = "DB failed to save image.";
                                @unlink($dest);
                            }
                            $u->close();
                        } else {
                            @unlink($dest);
                            $errors[] = "No profile_pic column in users table.";
                        }
                    } else $errors[] = "Failed to move uploaded file.";
                }
            }
        }
    }
}

// change password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'change_password') {
    if (!isset($_POST['csrf']) || $_POST['csrf'] !== $csrf) $errors[] = "Invalid request (CSRF).";
    else {
        $current = trim((string)($_POST['current_password'] ?? ''));
        $new = trim((string)($_POST['new_password'] ?? ''));
        $confirm = trim((string)($_POST['confirm_password'] ?? ''));

        if ($current === '' || $new === '' || $confirm === '') $errors[] = "All password fields required.";
        if ($new !== $confirm) $errors[] = "New password and confirm must match.";
        if (strlen($new) < 6) $errors[] = "New password at least 6 characters.";

        // verify existing password
        $valid_current = false;
        if (has_col($users_cols, 'password') && !empty($user['password'])) {
            if (password_verify($current, $user['password'])) $valid_current = true;
        } elseif (has_col($users_cols, 'password_plain') && !empty($user['password_plain'])) {
            if (hash_equals((string)$user['password_plain'], $current)) $valid_current = true;
        } else {
            $errors[] = "No password set. Contact admin.";
        }

        if (!$valid_current && empty($errors)) $errors[] = "Current password incorrect.";

        if (empty($errors)) {
            $new_hash = password_hash($new, PASSWORD_DEFAULT);
            if (has_col($users_cols, 'password')) {
                $up = $conn->prepare("UPDATE users SET password = ?, password_plain = NULL WHERE id = ?");
                $up->bind_param('si', $new_hash, $user_id);
            } elseif (has_col($users_cols, 'password_plain')) {
                $up = $conn->prepare("UPDATE users SET password_plain = ? WHERE id = ?");
                $up->bind_param('si', $new, $user_id);
            } else $up = null;

            if ($up) {
                if ($up->execute()) {
                    $success = "Password changed successfully.";
                    if (has_col($users_cols,'password')) $user['password'] = $new_hash;
                } else $errors[] = "Failed to update password.";
                $up->close();
            } else $errors[] = "No column available to store password.";
        }
    }
}

// avatar src
$avatar_src = (!empty($user['profile_pic']) && file_exists(__DIR__ . '/../' . ltrim($user['profile_pic'],'/'))) ? ('../' . $user['profile_pic']) : 'https://via.placeholder.com/260x260.png?text=No+Image';

// escape
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>My Profile</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root{
  --blue:#007BFF;
  --glass-border: rgba(255,255,255,0.28);
}
*{box-sizing:border-box}
body{
  margin:0;
  font-family:'Poppins',sans-serif;
  background: url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;
  min-height:100vh;
  color:#111;
  display:flex;
  flex-direction:column;
}
header{
  background:var(--blue);
  color:#fff;
  padding:20px;
  text-align:center;
  font-size:1.4rem;
  font-weight:600;
  position:relative;
  box-shadow:0 6px 18px rgba(0,0,0,0.2);
}
.back-btn{ position:absolute; left:16px; top:14px; background:rgba(255,255,255,0.12); color:#fff; padding:6px 10px; border-radius:6px; text-decoration:none; border:1px solid rgba(255,255,255,0.2) }

.main-wrap{display:flex;justify-content:center;padding:28px 20px 60px;flex:1}
.container{
  width:92%;max-width:1100px;
  background: rgba(255,255,255,0.12);
  border-radius:14px;padding:18px;
  backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px);
  border:1px solid var(--glass-border);
  box-shadow: 0 12px 30px rgba(6,24,40,0.25);
  display:grid; grid-template-columns:320px 1fr; gap:18px;
}
.card{ background: rgba(255,255,255,0.08); border-radius:12px; padding:16px; border:1px solid rgba(255,255,255,0.06) }

/* left */
.avatar{ width:220px; height:220px; object-fit:cover; border-radius:12px; display:block; margin:10px auto; border:6px solid rgba(255,255,255,0.06) }
.small{ color:#333; font-size:0.95rem; text-align:center }
.stat-row{ display:flex; gap:10px; margin-top:12px; justify-content:center }
.stat{ background: rgba(255,255,255,0.06); padding:10px;border-radius:8px; text-align:center; min-width:80px }
.stat strong{ display:block; color:var(--blue); font-size:1.05rem }

/* forms */
.label{ font-weight:600; color:var(--blue); margin-bottom:6px; display:block }
input, textarea{ width:100%; padding:10px 12px; border-radius:8px; border:1px solid rgba(0,0,0,0.06); background:#fff; margin-bottom:12px }
.btn{ display:inline-block; padding:10px 14px; border-radius:8px; background:linear-gradient(45deg,var(--blue),#0056b3); color:#fff; text-decoration:none; font-weight:600; border:none; cursor:pointer }
.btn.ghost{ background:transparent; border:1px solid rgba(0,0,0,0.06); color:var(--blue) }
.alert{ padding:12px; border-radius:8px; margin-bottom:12px }
.alert.success{ background:#e6ffef; color:#065f46 }
.alert.error{ background:#ffecec; color:#7a0b0b }

@media(max-width:900px){
  .container{ grid-template-columns:1fr; }
  .avatar{ width:160px;height:160px }
}
</style>
</head>
<body>
<header>
  <a class="back-btn" href="dashboard.php">← Back</a>
  My Profile
</header>

<div class="main-wrap">
  <div class="container">

    <!-- LEFT: avatar & stats -->
    <div class="card">
      <img id="avatarImg" src="<?php echo e($avatar_src); ?>" alt="avatar" class="avatar">
      <div class="small" style="font-weight:700"><?php echo e($user['name'] ?? '—'); ?></div>
      <div class="small" style="margin-bottom:12px"><?php echo e($user['email'] ?? '—'); ?></div>

      <div class="stat-row">
        <div class="stat"><small>Children</small><strong><?php echo (int)$total_children; ?></strong></div>
        <div class="stat"><small>Role</small><strong><?php echo e($user['role'] ?? 'parent'); ?></strong></div>
      </div>

      <form method="post" enctype="multipart/form-data" style="text-align:center;margin-top:14px">
        <input type="hidden" name="csrf" value="<?php echo e($csrf); ?>">
        <input type="hidden" name="action" value="upload_avatar">
        <input id="fileInput" type="file" name="profile_pic" accept="image/png,image/jpeg" style="display:block;margin:10px auto">
        <div style="display:flex;gap:8px;justify-content:center">
          <button class="btn" type="submit">Upload</button>
          <button form="removeForm" type="submit" class="btn ghost">Remove</button>
        </div>
      </form>

      <form id="removeForm" method="post" style="display:none">
        <input type="hidden" name="csrf" value="<?php echo e($csrf); ?>">
        <input type="hidden" name="action" value="remove_avatar">
      </form>
    </div>

    <!-- RIGHT: edit & password -->
    <div class="card">
      <?php if (!empty($errors)): ?>
        <div class="alert error"><?php foreach($errors as $err) echo e($err) . "<br>"; ?></div>
      <?php endif; ?>
      <?php if ($success): ?>
        <div class="alert success"><?php echo e($success); ?></div>
      <?php endif; ?>

      <h3 style="margin-top:0;color:var(--blue)">Edit Profile</h3>
      <form method="post" style="margin-bottom:18px">
        <input type="hidden" name="csrf" value="<?php echo e($csrf); ?>">
        <input type="hidden" name="action" value="update_profile">

        <label class="label">Full name</label>
        <input name="name" type="text" value="<?php echo e($user['name'] ?? ''); ?>">

        <label class="label">Email</label>
        <input name="email" type="email" value="<?php echo e($user['email'] ?? ''); ?>">

        <label class="label">Contact</label>
        <input name="contact" type="text" value="<?php echo e($user['contact'] ?? ''); ?>">

        <label class="label">Address</label>
        <textarea name="address"><?php echo e($user['address'] ?? ''); ?></textarea>

        <div style="display:flex;gap:8px">
          <button class="btn" type="submit">Save changes</button>
          <a class="btn ghost" href="dashboard.php">Cancel</a>
        </div>
      </form>

      <hr style="border:none;border-top:1px solid rgba(0,0,0,0.06);margin:12px 0">

      <h3 style="color:var(--blue)">Change Password</h3>
      <form method="post">
        <input type="hidden" name="csrf" value="<?php echo e($csrf); ?>">
        <input type="hidden" name="action" value="change_password">

        <label class="label">Current password</label>
        <input name="current_password" type="password">

        <label class="label">New password</label>
        <input name="new_password" type="password">

        <label class="label">Confirm new password</label>
        <input name="confirm_password" type="password">

        <div style="margin-top:10px;display:flex;gap:8px">
          <button class="btn" type="submit">Change password</button>
          <button type="reset" class="btn ghost">Clear</button>
        </div>
      </form>
    </div>

  </div>
</div>

<footer style="background:var(--blue);color:#fff;padding:12px;text-align:center;">
  &copy; <?php echo date('Y'); ?> Student Management System
</footer>

<script>
// preview upload
const fileInput = document.getElementById('fileInput');
const avatarImg = document.getElementById('avatarImg');
if (fileInput) {
  fileInput.addEventListener('change', function(){
    const f = this.files && this.files[0];
    if (!f) return;
    if (!f.type.match('image.*')) return;
    const r = new FileReader();
    r.onload = function(e){ avatarImg.src = e.target.result; };
    r.readAsDataURL(f);
  });
}

// wire remove: confirm and submit hidden form
const removeBtn = document.querySelector('.btn.ghost[form="removeForm"], .btn.ghost');
if (removeBtn) {
  removeBtn.addEventListener('click', function(e){
    // The Remove UI uses a visible ghost button; show confirm
    if (!confirm('Remove profile picture?')) { e.preventDefault(); return; }
    // submit hidden form if present
    const removeForm = document.getElementById('removeForm');
    if (removeForm) removeForm.submit();
  });
}
</script>
</body>
</html>
