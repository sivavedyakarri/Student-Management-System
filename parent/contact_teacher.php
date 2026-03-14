<?php
// parent/contact_teacher.php
// Parent -> send message to class teacher and/or HOD
// Saves notifications for recipients + student (if user record exists) + optionally parent copy.
// Requires ../config/db.php to provide $conn (mysqli).

session_start();
require_once __DIR__ . '/../config/db.php';
if (!isset($conn) || !($conn instanceof mysqli)) die("DB not initialized");
$conn->set_charset('utf8mb4');

// Access control
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'parent' && $_SESSION['role'] !== 'admin')) {
    header('Location: ../index.php');
    exit();
}

// Parent id determination
$parent_id = 0;
if (!empty($_SESSION['parent_id'])) $parent_id = (int)$_SESSION['parent_id'];
elseif (!empty($_SESSION['user_id'])) $parent_id = (int)$_SESSION['user_id'];
elseif (!empty($_SESSION['id'])) $parent_id = (int)$_SESSION['id'];
if ($parent_id <= 0) { echo "Please login."; exit(); }

// CSRF token
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf_token'];

function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* Avatar helper (returns absolute/local url or SVG data URI) */
function avatar_src_for_user(array $u = [], $size = 120) {
    $pp = $u['profile_pic'] ?? '';
    if (!empty($pp) && preg_match('#^https?://#i', $pp)) return $pp;
    if (!empty($pp)) {
        $try = realpath(__DIR__ . '/../' . ltrim($pp, '/'));
        if ($try && file_exists($try)) return '../' . ltrim($pp, '/');
    }
    $name = trim((string)($u['name'] ?? $u['email'] ?? 'User'));
    if ($name === '') $name = 'User';
    if (preg_match_all('/\p{L}/u', $name, $m)) {
        $letters = implode('', $m[0]);
    } else $letters = $name;
    $initials = mb_strtoupper(mb_substr($letters, 0, 2, 'UTF-8'), 'UTF-8') ?: 'U';
    $colors = ['#4F46E5','#0EA5A4','#F97316','#EF4444','#10B981','#6366F1','#F59E0B','#06B6D4','#8B5CF6','#EC4899'];
    $hash = hexdec(substr(md5($name), 0, 6));
    $bg = $colors[$hash % count($colors)];
    $fg = '#fff';
    $sizePx = max(40, intval($size));
    $fontSize = max(26, intval($sizePx * 0.36));
    $initialsEsc = htmlspecialchars($initials, ENT_QUOTES, 'UTF-8');
    $svg = "<svg xmlns='http://www.w3.org/2000/svg' width='{$sizePx}' height='{$sizePx}' viewBox='0 0 {$sizePx} {$sizePx}'>"
         . "<rect width='100%' height='100%' fill='{$bg}' rx='" . ($sizePx/6) . "' ry='" . ($sizePx/6) . "'/>"
         . "<text x='50%' y='50%' dy='0.36em' text-anchor='middle' font-family='Poppins,Segoe UI,Arial' "
         . "font-size='{$fontSize}' fill='{$fg}' font-weight='600'>{$initialsEsc}</text></svg>";
    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

/* ------------------ Fetch children ------------------ */
/* Use LEFT JOIN users to get student name if present */
$children = [];
$children_stmt = $conn->prepare("
    SELECT s.id, s.user_id AS student_user_id, s.roll_no, COALESCE(u.name,'') AS student_name, s.class_id
    FROM students s
    LEFT JOIN users u ON s.user_id = u.id
    WHERE s.parent_id = ?
    ORDER BY COALESCE(u.name,'') ASC, s.id DESC
");
if ($children_stmt) {
    $children_stmt->bind_param('i', $parent_id);
    $children_stmt->execute();
    $children = $children_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $children_stmt->close();
}

$selected_child_id = isset($_REQUEST['child_id']) ? intval($_REQUEST['child_id']) : ($children[0]['id'] ?? 0);

/* ------------------ Load class/teacher/hod for selected child ------------------ */
$teacher = null; $hod = null; $class_row = null; $student_user_id = null;
if ($selected_child_id) {
    $cstmt = $conn->prepare("
        SELECT s.id AS student_id, s.user_id AS student_user_id, s.class_id, c.class_name, c.class_teacher_id, c.hod_id
        FROM students s
        LEFT JOIN classes c ON s.class_id = c.id
        WHERE s.id = ? AND s.parent_id = ? LIMIT 1
    ");
    if ($cstmt) {
        $cstmt->bind_param('ii', $selected_child_id, $parent_id);
        $cstmt->execute();
        $class_row = $cstmt->get_result()->fetch_assoc();
        $cstmt->close();

        if ($class_row) {
            $student_user_id = !empty($class_row['student_user_id']) ? (int)$class_row['student_user_id'] : null;
            if (!empty($class_row['class_teacher_id'])) {
                $tstmt = $conn->prepare("SELECT id, name, email, profile_pic FROM users WHERE id = ? LIMIT 1");
                if ($tstmt) {
                    $tstmt->bind_param('i', $class_row['class_teacher_id']);
                    $tstmt->execute();
                    $teacher = $tstmt->get_result()->fetch_assoc();
                    $tstmt->close();
                }
            }
            if (!empty($class_row['hod_id'])) {
                $hstmt = $conn->prepare("SELECT id, name, email, profile_pic FROM users WHERE id = ? LIMIT 1");
                if ($hstmt) {
                    $hstmt->bind_param('i', $class_row['hod_id']);
                    $hstmt->execute();
                    $hod = $hstmt->get_result()->fetch_assoc();
                    $hstmt->close();
                }
            }
        }
    }
}

/* ------------------ send_notifications helper ------------------ */
function send_notifications($conn, array $recips, $student_user_id, $cc_parent, $subject, $message, $parent_id, $student_id) {
    $ret = ['ok'=>false,'errors'=>[],'sent_count'=>0];

    if (empty($recips) && empty($student_user_id) && !$cc_parent) {
        $ret['errors'][] = 'No recipients chosen.';
        return $ret;
    }

    // get parent name
    $pname = 'Parent';
    $pstmt = $conn->prepare("SELECT name FROM users WHERE id = ? LIMIT 1");
    if ($pstmt) {
        $pstmt->bind_param('i', $parent_id);
        $pstmt->execute();
        $pr = $pstmt->get_result()->fetch_assoc();
        $pstmt->close();
        if (!empty($pr['name'])) $pname = $pr['name'];
    }

    // get student name (best-effort)
    $sname = 'Student';
    $sstmt = $conn->prepare("SELECT COALESCE(u.name,'Student') AS student_name FROM students s LEFT JOIN users u ON s.user_id = u.id WHERE s.id = ? LIMIT 1");
    if ($sstmt) {
        $sstmt->bind_param('i', $student_id);
        $sstmt->execute();
        $sr = $sstmt->get_result()->fetch_assoc();
        $sstmt->close();
        if (!empty($sr['student_name'])) $sname = $sr['student_name'];
    }

    $title = "Message from {$pname}: " . (strlen($subject) > 120 ? substr($subject,0,117).'...' : $subject);
    // embed parent id & student id in body so teacher/hod reply can parse them
    $full_message = "Parent: {$pname}\nStudent: {$sname}\n\nParent user id: {$parent_id}\nStudent ID: {$student_id}\n\n" . $message . "\n\n-- (sent via parent portal)";

    // assemble recipients (dedupe)
    $allRecipients = [];
    foreach ($recips as $r) $allRecipients[] = (int)$r;
    if (!empty($student_user_id)) $allRecipients[] = (int)$student_user_id;
    if ($cc_parent) $allRecipients[] = (int)$parent_id;
    $allRecipients = array_values(array_unique($allRecipients));

    $conn->begin_transaction();
    try {
        $ins = $conn->prepare("INSERT INTO notifications (user_id, title, message, read_status, created_at) VALUES (?, ?, ?, 0, NOW())");
        if (!$ins) throw new Exception('Prepare failed for notifications insert');
        foreach ($allRecipients as $rid) {
            $ins->bind_param('iss', $rid, $title, $full_message);
            if (!$ins->execute()) throw new Exception("Insert failed for user {$rid}");
            $ret['sent_count']++;
            // best-effort email (silent)
            $ue = $conn->prepare("SELECT email FROM users WHERE id = ? LIMIT 1");
            if ($ue) {
                $ue->bind_param('i',$rid);
                $ue->execute();
                $ur = $ue->get_result()->fetch_assoc();
                $ue->close();
                if (!empty($ur['email']) && filter_var($ur['email'], FILTER_VALIDATE_EMAIL)) {
                    @mail($ur['email'], "[Parent Message] ".$subject, $full_message . "\n\nLogin to reply.", "From: no-reply@" . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
                }
            }
        }
        $conn->commit();
        $ret['ok'] = true;
    } catch (Exception $ex) {
        $conn->rollback();
        $ret['errors'][] = $ex->getMessage();
    }
    return $ret;
}

/* ------------------ Handle POST submissions ------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf']) || $_POST['csrf'] !== $csrf) {
        $_SESSION['flash_error'] = "Invalid CSRF token.";
        header("Location: " . strtok($_SERVER['REQUEST_URI'], '?')); exit();
    }

    $action = $_POST['action'] ?? '';
    $child = isset($_POST['child_id']) ? intval($_POST['child_id']) : 0;
    $cc_parent = !empty($_POST['cc_parent']);

    if (!in_array($action, ['send_teacher','send_hod'])) {
        $_SESSION['flash_error'] = "Invalid action.";
        header("Location: " . strtok($_SERVER['REQUEST_URI'], '?')); exit();
    }

    if ($child <= 0) {
        $_SESSION['flash_error'] = "Choose a child.";
        header("Location: " . strtok($_SERVER['REQUEST_URI'], '?') . "?child_id={$child}"); exit();
    }

    if ($action === 'send_teacher') {
        $subject = trim((string)($_POST['subject_teacher'] ?? ''));
        $message_body = trim((string)($_POST['message_teacher'] ?? ''));
        if ($subject === '' || $message_body === '') {
            $_SESSION['flash_error'] = "Subject and message required.";
            header("Location: " . strtok($_SERVER['REQUEST_URI'], '?') . "?child_id={$child}"); exit();
        }

        $q = $conn->prepare("SELECT s.user_id AS student_user_id, c.class_teacher_id FROM students s LEFT JOIN classes c ON s.class_id = c.id WHERE s.id = ? AND s.parent_id = ? LIMIT 1");
        if (!$q) { $_SESSION['flash_error'] = "DB error."; header("Location: " . strtok($_SERVER['REQUEST_URI'], '?')); exit(); }
        $q->bind_param('ii', $child, $parent_id);
        $q->execute();
        $row = $q->get_result()->fetch_assoc();
        $q->close();
        if (!$row) { $_SESSION['flash_error'] = "Child not found."; header("Location: " . strtok($_SERVER['REQUEST_URI'], '?') . "?child_id={$child}"); exit(); }
        if (empty($row['class_teacher_id'])) { $_SESSION['flash_error'] = "Class teacher not assigned."; header("Location: " . strtok($_SERVER['REQUEST_URI'], '?') . "?child_id={$child}"); exit(); }

        $recipient = (int)$row['class_teacher_id'];
        $student_uid = !empty($row['student_user_id']) ? (int)$row['student_user_id'] : null;

        $res = send_notifications($conn, [$recipient], $student_uid, $cc_parent, $subject, $message_body, $parent_id, $child);
        if ($res['ok']) $_SESSION['flash_success'] = "Sent to class teacher. Created {$res['sent_count']} notifications.";
        else $_SESSION['flash_error'] = "Failed: " . implode(' | ', $res['errors']);
        header("Location: " . strtok($_SERVER['REQUEST_URI'], '?') . "?child_id={$child}"); exit();
    }

    if ($action === 'send_hod') {
        $subject = trim((string)($_POST['subject_hod'] ?? ''));
        $message_body = trim((string)($_POST['message_hod'] ?? ''));
        if ($subject === '' || $message_body === '') {
            $_SESSION['flash_error'] = "Subject and message required.";
            header("Location: " . strtok($_SERVER['REQUEST_URI'], '?') . "?child_id={$child}"); exit();
        }

        $q = $conn->prepare("SELECT s.user_id AS student_user_id, c.hod_id FROM students s LEFT JOIN classes c ON s.class_id = c.id WHERE s.id = ? AND s.parent_id = ? LIMIT 1");
        if (!$q) { $_SESSION['flash_error'] = "DB error."; header("Location: " . strtok($_SERVER['REQUEST_URI'], '?')); exit(); }
        $q->bind_param('ii', $child, $parent_id);
        $q->execute();
        $row = $q->get_result()->fetch_assoc();
        $q->close();
        if (!$row) { $_SESSION['flash_error'] = "Child not found."; header("Location: " . strtok($_SERVER['REQUEST_URI'], '?') . "?child_id={$child}"); exit(); }
        if (empty($row['hod_id'])) { $_SESSION['flash_error'] = "HOD not assigned."; header("Location: " . strtok($_SERVER['REQUEST_URI'], '?') . "?child_id={$child}"); exit(); }

        $recipient = (int)$row['hod_id'];
        $student_uid = !empty($row['student_user_id']) ? (int)$row['student_user_id'] : null;

        $res = send_notifications($conn, [$recipient], $student_uid, $cc_parent, $subject, $message_body, $parent_id, $child);
        if ($res['ok']) $_SESSION['flash_success'] = "Sent to HOD. Created {$res['sent_count']} notifications.";
        else $_SESSION['flash_error'] = "Failed: " . implode(' | ', $res['errors']);
        header("Location: " . strtok($_SERVER['REQUEST_URI'], '?') . "?child_id={$child}"); exit();
    }
}

/* ------------------ Pull flash messages ------------------ */
$success = $_SESSION['flash_success'] ?? '';
if (isset($_SESSION['flash_success'])) unset($_SESSION['flash_success']);
$errors = [];
if (!empty($_SESSION['flash_error'])) { $errors[] = $_SESSION['flash_error']; unset($_SESSION['flash_error']); }

?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Contact Teacher / HOD</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root{ --blue:#007BFF; --blue-dark:#0056b3; }
*{box-sizing:border-box}
body{margin:0;font-family:'Poppins',sans-serif;background:url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;background-size:cover;color:#111}
header{background:var(--blue);color:#fff;padding:18px;text-align:center;position:relative}
.back-btn{position:absolute;left:16px;top:12px;background:rgba(255,255,255,0.12);color:#fff;padding:6px 10px;border-radius:6px;text-decoration:none;border:1px solid rgba(255,255,255,0.2)}
.main-wrap{display:flex;justify-content:center;padding:28px 16px;min-height:70vh}
.container{width:95%;max-width:1100px;background:rgba(255,255,255,0.12);border-radius:12px;padding:18px;backdrop-filter:blur(8px);box-shadow:0 10px 30px rgba(10,30,60,0.08)}
.grid{display:grid;grid-template-columns:1fr 360px;gap:18px}
@media(max-width:980px){.grid{grid-template-columns:1fr}}
.card{background:rgba(255,255,255,0.95);padding:16px;border-radius:10px}
.label{font-weight:600;color:var(--blue);display:block;margin-bottom:6px}
select,input,textarea{padding:8px;border-radius:8px;border:1px solid #e6eef5;width:100%}
.btn{display:inline-block;padding:8px 12px;border-radius:8px;background:linear-gradient(45deg,var(--blue),var(--blue-dark));color:#fff;border:none;cursor:pointer}
.btn.ghost{background:transparent;border:1px solid #e6eef5;color:var(--blue)}
.recipient{display:flex;gap:12px;align-items:center;padding:10px;border-radius:8px;background:#fff;border:1px solid #eef6ff}
.recipient img{width:64px;height:64px;border-radius:8px;object-fit:cover}
.alert{padding:10px;border-radius:8px;margin-bottom:12px}
.alert.success{background:#ecfdf5;color:#065f46}
.alert.error{background:#fff1f2;color:#651a1a}
.small{color:#666}
</style>
</head>
<body>
<header><a class="back-btn" href="../parent/dashboard.php">← Back</a>Contact Teacher / HOD</header>
<div class="main-wrap"><div class="container"><div class="grid">
  <div class="card">
    <h3 style="color:var(--blue);margin-top:0">Send to Class Teacher</h3>

    <?php if (!empty($errors)): ?><div class="alert error"><?php foreach($errors as $er) echo e($er)."<br>"; ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert success"><?php echo e($success); ?></div><?php endif; ?>

    <div style="margin-bottom:12px">
      <label class="label">Select child</label>
      <form id="childSelectForm" method="get" action="">
        <select name="child_id" onchange="document.getElementById('childSelectForm').submit()">
          <option value="">-- Select child --</option>
          <?php foreach ($children as $ch): $cid=(int)$ch['id']; ?>
            <option value="<?php echo $cid;?>" <?php echo ($selected_child_id==$cid?'selected':'');?>><?php echo e($ch['student_name']?:'—') . ' — ' . e($ch['roll_no']?:'—'); ?></option>
          <?php endforeach;?>
        </select>
      </form>
      <div class="small" style="margin-top:8px">Class: <?php echo e($class_row['class_name'] ?? '—'); ?></div>
    </div>

    <form method="post">
      <input type="hidden" name="csrf" value="<?php echo e($csrf); ?>">
      <input type="hidden" name="action" value="send_teacher">
      <input type="hidden" name="child_id" value="<?php echo e($selected_child_id); ?>">

      <label class="label">Subject</label>
      <input name="subject_teacher" maxlength="150" placeholder="Subject for teacher">

      <label class="label" style="margin-top:10px">Message</label>
      <textarea name="message_teacher" rows="6" placeholder="Write message to class teacher..."></textarea>

      <div style="margin-top:10px;display:flex;gap:10px;align-items:center">
        <label style="display:inline-flex;align-items:center;gap:8px"><input type="checkbox" name="cc_parent" value="1"> Send copy to me (parent)</label>
        <div style="margin-left:auto">
          <button class="btn" type="submit">Send to Class Teacher</button>
          <button type="reset" class="btn ghost">Clear</button>
        </div>
      </div>
    </form>

    <hr style="margin:18px 0;border:none;border-top:1px solid rgba(0,0,0,0.04)">

    <h3 style="color:var(--blue);margin-top:0">Send to HOD</h3>
    <form method="post">
      <input type="hidden" name="csrf" value="<?php echo e($csrf); ?>">
      <input type="hidden" name="action" value="send_hod">
      <input type="hidden" name="child_id" value="<?php echo e($selected_child_id); ?>">

      <label class="label">Subject</label>
      <input name="subject_hod" maxlength="150" placeholder="Subject for HOD">

      <label class="label" style="margin-top:10px">Message</label>
      <textarea name="message_hod" rows="6" placeholder="Write message to HOD..."></textarea>

      <div style="margin-top:10px;display:flex;gap:10px;align-items:center">
        <label style="display:inline-flex;align-items:center;gap:8px"><input type="checkbox" name="cc_parent" value="1"> Send copy to me (parent)</label>
        <div style="margin-left:auto">
          <button class="btn" type="submit">Send to HOD</button>
          <button type="reset" class="btn ghost">Clear</button>
        </div>
      </div>
    </form>

    <div class="small" style="margin-top:12px">Each form sends a separate message. Tick "Send copy to me" to store a notification for your account too.</div>
  </div>

  <div class="card">
    <h4 style="color:var(--blue);margin-top:0">Recipient Details</h4>

    <div style="margin-bottom:14px">
      <div style="font-weight:700">Class Teacher</div>
      <?php if ($teacher): ?>
        <div class="recipient" style="margin-top:8px">
          <img src="<?php echo avatar_src_for_user($teacher,120); ?>" alt="">
          <div>
            <div style="font-weight:700"><?php echo e($teacher['name']); ?></div>
            <div class="small"><?php echo e($teacher['email'] ?? '—'); ?></div>
            <div style="margin-top:6px"><a class="btn ghost" href="mailto:<?php echo e($teacher['email']); ?>">Email</a></div>
          </div>
        </div>
      <?php else: ?>
        <div class="small" style="margin-top:8px">No class teacher assigned for this child's class.</div>
      <?php endif; ?>
    </div>

    <div>
      <div style="font-weight:700">HOD</div>
      <?php if ($hod): ?>
        <div class="recipient" style="margin-top:8px">
          <img src="<?php echo avatar_src_for_user($hod,120); ?>" alt="">
          <div>
            <div style="font-weight:700"><?php echo e($hod['name']); ?></div>
            <div class="small"><?php echo e($hod['email'] ?? '—'); ?></div>
            <div style="margin-top:6px"><a class="btn ghost" href="mailto:<?php echo e($hod['email']); ?>">Email</a></div>
          </div>
        </div>
      <?php else: ?>
        <div class="small" style="margin-top:8px">No HOD assigned for this class.</div>
      <?php endif; ?>
    </div>
  </div>

</div></div></div>
<footer style="background:var(--blue);color:#fff;padding:12px;text-align:center">&copy; <?php echo date('Y'); ?> Student Management System</footer>
<script>
document.addEventListener("DOMContentLoaded", function() {
    const alerts = document.querySelectorAll(".alert");
    if (alerts.length > 0) setTimeout(()=> {
        alerts.forEach(a => { a.style.transition="opacity 0.5s, transform 0.5s"; a.style.opacity='0'; a.style.transform='translateY(-8px)'; setTimeout(()=>a.remove(),600); });
    }, 5000);
});
</script>
</body>
</html>
