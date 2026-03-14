<?php
// analytics/dashboard.php
session_start();
require_once "../config/db.php";

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("Location: ../index.php");
    exit();
}

$role = $_SESSION['role'];

$backUrl = "../index.php";
if ($role === 'admin')   $backUrl = "../admin/dashboard.php";
if ($role === 'hod')     $backUrl = "../hod/dashboard.php";
if ($role === 'teacher') $backUrl = "../teacher/dashboard.php";
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Analytics - Student Management System</title>
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<style>
:root{
  --header:#5f5c8d;
  --header-dark:#4c496f;
  --card:#ffffff;
  --muted:#6b7280;
  --blue:#007bff;
}
*{box-sizing:border-box;margin:0;padding:0;font-family:'Poppins',sans-serif;}
body{
  min-height:100vh;
  display:flex;
  flex-direction:column;
  background:url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80')
             no-repeat center center fixed;
  background-size:cover;
}
header{
  background:linear-gradient(135deg,var(--header),var(--header-dark));
  color:#fff;
  text-align:center;
  padding:26px 16px 24px;
  font-size:2rem;
  font-weight:600;
  letter-spacing:0.04em;
  box-shadow:0 4px 14px rgba(15,23,42,0.35);
}
.main-wrapper{
  flex:1;
  display:flex;
  align-items:center;
  justify-content:center;
  padding:30px 12px;
}

/* transparent glass container */
.card-shell{
  width:100%;
  max-width:900px;
  background:rgba(255,255,255,0.20);          /* transparency */
  backdrop-filter:blur(18px);                 /* glass blur */
  -webkit-backdrop-filter:blur(18px);
  border-radius:28px;
  padding:26px 24px 28px;
  border:1px solid rgba(255,255,255,0.55);
  box-shadow:0 22px 55px rgba(15,23,42,0.30);
}

.top-row{
  display:flex;
  justify-content:space-between;
  align-items:flex-start;
  gap:10px;
  margin-bottom:18px;
}
.top-title{
  font-size:1.3rem;
  font-weight:600;
  color:#0f172a;
}
.top-sub{
  font-size:0.86rem;
  color:var(--muted);
}
.back-btn{
  padding:8px 14px;
  border-radius:999px;
  border:1px solid #d1d5db;
  background:#fff;
  font-size:0.8rem;
  text-decoration:none;
  color:#111827;
}
.back-btn:hover{background:#f9fafb;}

.grid{
  display:grid;
  grid-template-columns:repeat(auto-fit,minmax(260px,1fr));
  gap:20px;
}

/* inner small cards like dashboard */
.analytics-card{
  background:#fdfdfd;
  border-radius:22px;
  padding:18px 18px 16px;
  box-shadow:0 10px 30px rgba(15,23,42,0.12);
  border:1px solid #f1f5f9;
  display:flex;
  flex-direction:column;
  justify-content:space-between;
}

/* whole card clickable */
.analytics-link{
  text-decoration:none;
  color:inherit;
  display:block;
}

/* inner content */
.analytics-icon{
  font-size:1.6rem;
  margin-bottom:8px;
}
.analytics-title{
  font-size:1rem;
  font-weight:600;
  color:#0f172a;
  margin-bottom:4px;
}
.analytics-text{
  font-size:0.86rem;
  color:var(--muted);
  margin-bottom:10px;
}
.analytics-cta{
  font-size:0.82rem;
  color:var(--blue);
  font-weight:500;
}
.analytics-card:hover{
  transform:translateY(-2px);
  box-shadow:0 16px 40px rgba(15,23,42,0.18);
}

/* footer */
footer{
  background:var(--header);
  color:#e5e7eb;
  text-align:center;
  padding:10px 16px;
  font-size:0.82rem;
}
@media(max-width:600px){
  header{font-size:1.6rem;}
  .top-row{flex-direction:column;align-items:flex-start;}
}
</style>
</head>
<body>

<header>Student Management System</header>

<div class="main-wrapper">
  <div class="card-shell">
    <div class="top-row">
      <div>
        <div class="top-title">Analytics</div>
        <div class="top-sub">Choose which analytics you want to open.</div>
      </div>
      <a href="<?php echo htmlspecialchars($backUrl); ?>" class="back-btn">← Back</a>
    </div>

    <div class="grid">
      <!-- Performance Analytics card -->
      <a href="performance.php" class="analytics-link">
        <div class="analytics-card">
          <div>
            <div class="analytics-icon">📈</div>
            <div class="analytics-title">Performance Analytics</div>
            <div class="analytics-text">
              View marks, top students (King & Queen caps) and subject / class performance.
            </div>
          </div>
          <div class="analytics-cta">Open Performance →</div>
        </div>
      </a>

      <!-- Attendance Analytics card -->
      <a href="attendance.php" class="analytics-link">
        <div class="analytics-card">
          <div>
            <div class="analytics-icon">📊</div>
            <div class="analytics-title">Attendance Analytics</div>
            <div class="analytics-text">
              Check class-wise attendance, gold medal for top class and highlight for least.
            </div>
          </div>
          <div class="analytics-cta">Open Attendance →</div>
        </div>
      </a>
    </div>

  </div>
</div>

<footer>© <?php echo date('Y'); ?> Student Management System</footer>

</body>
</html>
