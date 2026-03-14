<?php
// notifications/view_notifications.php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($conn) || !($conn instanceof mysqli)) die("DB not initialized");
if (!isset($_SESSION['user_id'])) { header("Location: ../index.php"); exit(); }

$uid  = (int)$_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';

/******************************************************
    FETCH NOTIFICATIONS FOR CURRENT USER
******************************************************/
$stmt = $conn->prepare("
    SELECT id, title, message, read_status, created_at
    FROM notifications
    WHERE user_id = ?
    ORDER BY read_status ASC, created_at DESC
");
$stmt->bind_param("i", $uid);
$stmt->execute();
$notifs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$unread = 0;
foreach ($notifs as $n) if ($n['read_status'] == 0) $unread++;

function e($s){ return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

/******************************************************
    SMART PARENT INFO PARSER (NO ERRORS)
******************************************************/
function parse_parent_info($msg){
    $out = ['parent_id'=>0, 'student_id'=>0];

    if (preg_match('/from\s+parent\s+user\s+id\s+(\d+)/i', $msg, $m))
        $out['parent_id'] = (int)$m[1];

    if (preg_match('/student\s+ID\s+(\d+)/i', $msg, $m2))
        $out['student_id'] = (int)$m2[1];

    return $out;
}

/******************************************************
    BACK BUTTON BASED ON ROLE
******************************************************/
switch ($role) {
    case 'teacher': $back_url = "../teacher/dashboard.php"; break;
    case 'hod':     $back_url = "../hod/dashboard.php"; break;
    case 'student': $back_url = "../student/dashboard.php"; break;
    case 'parent':  $back_url = "../parent/dashboard.php"; break;
    default:        $back_url = "../index.php";
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Notifications</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">

<style>
:root{ --blue:#007BFF; }
*{ box-sizing:border-box }

html,body{ height:100%; margin:0; font-family:'Poppins',sans-serif; }
body{
  background:url("https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=2000&q=80")
  no-repeat center center fixed;
  background-size:cover;
  display:flex; flex-direction:column; min-height:100vh;
}

header{
  background:var(--blue); color:#fff; padding:18px; text-align:center;
  font-size:1.6rem; position:relative; font-weight:600;
  box-shadow:0 4px 15px rgba(0,0,0,0.3);
}
.back-btn{position:absolute;left:15px;top:18px;background:rgba(255,255,255,0.15);color:#fff;padding:6px 10px;border-radius:6px;text-decoration:none;font-weight:500;font-size:0.9rem;border:1px solid rgba(255,255,255,0.3);transition:0.3s;}
.back-btn:hover{background:#fff;color:#007BFF;}

.container{
  width:92%; max-width:1000px; margin:26px auto;
  background:rgba(255,255,255,0.12); backdrop-filter:blur(12px);
  padding:22px; border-radius:16px;
  box-shadow:0 12px 35px rgba(0,0,0,0.25);
  flex:1;
}

.notif{
  background:rgba(255,255,255,0.95);
  padding:16px; border-radius:12px;
  margin-bottom:14px; display:flex; justify-content:space-between;
  border-left:6px solid var(--blue);
}
.notif.unread{
  border-left-color:#ef4444;
  background:rgba(255,235,235,0.95);
}

.meta{ margin-top:8px; font-size:0.9rem; color:#444; }

.btn{
  padding:8px 12px; border-radius:6px;
  background:var(--blue); color:#fff;
  border:none; cursor:pointer; font-weight:600;
}
.btn.ghost{
  background:transparent; border:1px solid #d0e4ff;
  color:var(--blue);
}

.reply-form{
  margin-top:10px; padding:12px;
  background:#fafafa; border-radius:10px; border:1px solid #eee;
}

.footer{
  background:var(--blue); padding:12px;
  color:#fff; text-align:center;
}
</style>
</head>
<body>

<header>
  <a class="back-btn" href="<?php echo e($back_url); ?>">← Back</a>
  Notifications
</header>

<div class="container">
<h2 style="margin-top:0;color:#fff">
  All Notifications
  <?php if($unread>0): ?>
    <span style="background:#ef4444;padding:6px 12px;border-radius:20px;font-weight:700;margin-left:10px;">
        <?php echo $unread; ?> New
    </span>
  <?php endif; ?>
</h2>

<?php if(empty($notifs)): ?>
   <p style="color:#fff">No notifications yet.</p>
<?php endif; ?>

<?php foreach($notifs as $n):
      $parsed = parse_parent_info($n['message']);
      $parent_id = $parsed['parent_id'];
      $student_id = $parsed['student_id'];

      // ONLY teacher + hod can reply
      $can_reply = ($role === 'teacher' || $role === 'hod') && $parent_id > 0;
?>
<div id="notif-<?php echo $n['id']; ?>"
     class="notif <?php echo ($n['read_status']==0?'unread':''); ?>">

  <div style="flex:1">
    <h3 style="margin:0;color:#000;"><?php echo e($n['title']); ?></h3>

    <div style="margin-top:8px;white-space:pre-line;color:#222">
      <?php echo e($n['message']); ?>
    </div>

    <div class="meta">📅 <?php echo e($n['created_at']); ?></div>

    <!-- REPLY FORM -->
    <?php if($can_reply): ?>
    <div id="reply-box-<?php echo $n['id']; ?>" class="reply-form" style="display:none;">
        <form onsubmit="return sendReply(event, <?php echo $n['id']; ?>, <?php echo $parent_id; ?>, <?php echo $student_id; ?>)">
          <input type="text" id="reply-subject-<?php echo $n['id']; ?>" placeholder="Reply subject" required
            style="width:100%;padding:8px;border-radius:6px;border:1px solid #ccc;margin-bottom:8px">

          <textarea id="reply-msg-<?php echo $n['id']; ?>" placeholder="Write your reply..." rows="4" required
            style="width:100%;padding:8px;border-radius:6px;border:1px solid #ccc"></textarea>

          <div style="margin-top:8px;text-align:right">
            <button type="submit" class="btn">Send Reply</button>
            <button type="button" class="btn ghost" onclick="toggleReply(<?php echo $n['id']; ?>)">Cancel</button>
          </div>

          <div id="reply-status-<?php echo $n['id']; ?>" style="display:none;margin-top:6px;font-weight:600"></div>
        </form>
    </div>
    <?php endif; ?>
  </div>

  <div style="width:180px;text-align:right">

    <?php if($n['read_status']==0): ?>
      <button class="btn" onclick="markRead(<?php echo $n['id']; ?>, true)">Mark Read</button>
    <?php else: ?>
      <div style="color:green;font-weight:700">Read</div>
    <?php endif; ?>

    <?php if($can_reply): ?>
      <div style="margin-top:10px">
        <button class="btn ghost" onclick="toggleReply(<?php echo $n['id']; ?>)">Reply</button>
      </div>
    <?php endif; ?>

  </div>
</div>
<?php endforeach; ?>
</div>

<footer class="footer">© <?php echo date("Y"); ?> Student Management System</footer>

<script>
// TOGGLE REPLY FORM
function toggleReply(id){
    let box = document.getElementById("reply-box-"+id);
    if(box) box.style.display = (box.style.display === "block" ? "none" : "block");
}

// MARK AS READ
function markRead(id, reload){
    let xhr = new XMLHttpRequest();
    xhr.open("POST","mark_notification_read.php",true);
    xhr.setRequestHeader("Content-Type","application/x-www-form-urlencoded");
    xhr.onload = function(){
        if(xhr.status === 200){
            if(reload) setTimeout(()=>location.reload(),300);
        }
    };
    xhr.send("id="+id);
}

// SEND REPLY
function sendReply(ev, notifId, parentId, studentId){
    ev.preventDefault();

    let subj = document.getElementById("reply-subject-"+notifId).value.trim();
    let msg  = document.getElementById("reply-msg-"+notifId).value.trim();
    let stat = document.getElementById("reply-status-"+notifId);

    if(!subj || !msg){
        alert("Subject and message are required");
        return false;
    }

    let xhr = new XMLHttpRequest();
    xhr.open("POST","reply_notification.php",true);
    xhr.setRequestHeader("Content-Type","application/x-www-form-urlencoded");

    xhr.onload = function(){
        if(xhr.status === 200){
            try {
                let res = JSON.parse(xhr.responseText);
                if(res.ok){
                    stat.style.display="block";
                    stat.style.color="green";
                    stat.innerText="Reply sent!";
                    setTimeout(()=>location.reload(),800);
                } else {
                    stat.style.display="block";
                    stat.style.color="red";
                    stat.innerText=res.error;
                }
            } catch(e){
                stat.style.display="block";
                stat.style.color="red";
                stat.innerText="Invalid server response";
            }
        }
    };

    xhr.send(
        "subject="+encodeURIComponent(subj)+
        "&message="+encodeURIComponent(msg)+
        "&parent_id="+parentId+
        "&student_id="+studentId+
        "&orig_notif="+notifId
    );

    return false;
}
</script>
</body>
</html>
