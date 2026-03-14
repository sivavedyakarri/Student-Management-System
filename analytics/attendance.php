<?php
// analytics/attendance.php
session_start();
require_once "../config/db.php";

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("Location: ../index.php");
    exit();
}

$conn->set_charset("utf8mb4");

$user_id = (int)$_SESSION['user_id'];
$role    = $_SESSION['role'];

/* -------- CLASS ACCESS -------- */
$classIds = [];
if ($role === 'admin') {
    $clsRes = $conn->query("SELECT id FROM classes");
    while ($r = $clsRes->fetch_assoc()) $classIds[] = (int)$r['id'];
} elseif ($role === 'hod') {
    $stmt = $conn->prepare("SELECT id FROM classes WHERE hod_id=?");
    $stmt->bind_param("i",$user_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) $classIds[] = (int)$r['id'];
    $stmt->close();
} elseif ($role === 'teacher') {
    $stmt = $conn->prepare("SELECT id FROM classes WHERE class_teacher_id=?");
    $stmt->bind_param("i",$user_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) $classIds[] = (int)$r['id'];
    $stmt->close();
} else {
    header("Location: ../index.php");
    exit();
}

$filterClassesSql = "";
if ($classIds) {
    $in = implode(",", array_map("intval",$classIds));
    $filterClassesSql = " AND s.class_id IN ($in) ";
}

$backUrl = "../index.php";
if ($role === 'admin')   $backUrl = "../admin/dashboard.php";
if ($role === 'hod')     $backUrl = "../hod/dashboard.php";
if ($role === 'teacher') $backUrl = "../teacher/dashboard.php";

$noClasses = ($role !== 'admin' && empty($classIds));
$today = date('Y-m-d');

/* -------- FILTER VALUES -------- */
$filter_year     = isset($_GET['year'])     ? (int)$_GET['year']     : 0;
$filter_sem      = isset($_GET['sem'])      ? (int)$_GET['sem']      : 0;
$filter_class_id = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;

// scope condition used in all queries (students alias = s)
$scopeStudents = $filterClassesSql;
if ($filter_year > 0)     $scopeStudents .= " AND s.year = ".$filter_year;
if ($filter_sem > 0)      $scopeStudents .= " AND s.semester = ".$filter_sem;
if ($filter_class_id > 0) $scopeStudents .= " AND s.class_id = ".$filter_class_id;

/* -------- FILTER OPTIONS (dropdowns) -------- */
$yearOptions  = [];
$semOptions   = [];
$classOptions = [];

if (!$noClasses) {
    // years
    $sql = "SELECT DISTINCT s.year 
            FROM students s
            WHERE 1 $filterClassesSql AND s.year IS NOT NULL
            ORDER BY s.year";
    $res = $conn->query($sql);
    while ($row = $res->fetch_assoc()) $yearOptions[] = (int)$row['year'];

    // semesters
    $sql = "SELECT DISTINCT s.semester 
            FROM students s
            WHERE 1 $filterClassesSql AND s.semester IS NOT NULL
            ORDER BY s.semester";
    $res = $conn->query($sql);
    while ($row = $res->fetch_assoc()) $semOptions[] = (int)$row['semester'];

    // classes
    $sql = "SELECT DISTINCT c.id, c.class_name
            FROM classes c
            JOIN students s ON s.class_id = c.id
            WHERE 1 $filterClassesSql
            ORDER BY c.class_name";
    $res = $conn->query($sql);
    while ($row = $res->fetch_assoc()) {
        $classOptions[] = ['id'=>(int)$row['id'],'name'=>$row['class_name']];
    }
}

/* -------- OVERALL ATTENDANCE (ALL DATES) -------- */
$avg_attendance_overall = 0;
if (!$noClasses) {
    $sql = "SELECT 
                SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) AS present_cnt,
                COUNT(*) AS total_cnt
            FROM attendance a
            JOIN students s ON a.student_id=s.id
            WHERE 1 $scopeStudents";
    $res = $conn->query($sql);
    if ($res) {
        $row = $res->fetch_assoc();
        $present = (int)($row['present_cnt'] ?? 0);
        $total   = (int)($row['total_cnt'] ?? 0);
        $avg_attendance_overall = $total > 0 ? round(($present/$total)*100,2) : 0;
    }
}

/* -------- TODAY'S ATTENDANCE -------- */
$today_present = 0;
$today_total   = 0;
if (!$noClasses) {
    $sql = "SELECT 
                SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) AS present_cnt,
                COUNT(*) AS total_cnt
            FROM attendance a
            JOIN students s ON a.student_id=s.id
            WHERE a.date=? $scopeStudents";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s",$today);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        $row = $res->fetch_assoc();
        $today_present = (int)($row['present_cnt'] ?? 0);
        $today_total   = (int)($row['total_cnt'] ?? 0);
    }
    $stmt->close();
}
$today_attendance_pct = $today_total>0 ? round(($today_present/$today_total)*100,2) : 0;

/* -------- CLASS-WISE AVG ATTENDANCE (chart + table) -------- */
$classRows   = [];
$classLabels = [];
$classValues = [];

if (!$noClasses) {
    $sql = "SELECT 
                c.class_name,
                SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) AS present_cnt,
                COUNT(*) AS total_cnt
            FROM attendance a
            JOIN students s ON a.student_id=s.id
            JOIN classes c  ON s.class_id=c.id
            WHERE 1 $scopeStudents
            GROUP BY c.id, c.class_name
            ORDER BY c.class_name";
    $res = $conn->query($sql);
    while ($row = $res->fetch_assoc()) {
        $present = (int)$row['present_cnt'];
        $total   = (int)$row['total_cnt'];
        $pct     = $total>0 ? round(($present/$total)*100,2) : 0;

        $classRows[] = [
            'class_name' => $row['class_name'],
            'avg_att'    => $pct,
        ];
        $classLabels[] = $row['class_name'];
        $classValues[] = $pct;
    }
}

// find index of top & least classes
$topIndex = $leastIndex = null;
if (!empty($classRows)) {
    $values = array_column($classRows,'avg_att');
    $maxVal = max($values);
    $minVal = min($values);
    $topIndex   = array_search($maxVal,$values);
    $leastIndex = array_search($minVal,$values);
}

/* -------- LOWEST ATTENDANCE STUDENTS -------- */
$lowStudents = [];
if (!$noClasses) {
    $sql = "SELECT 
                u.name AS student_name,
                c.class_name,
                SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) AS present_cnt,
                COUNT(*) AS total_cnt,
                (SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) / COUNT(*)) AS pct
            FROM attendance a
            JOIN students s ON a.student_id=s.id
            JOIN users   u  ON s.user_id=u.id
            LEFT JOIN classes c ON s.class_id=c.id
            WHERE 1 $scopeStudents
            GROUP BY s.id, u.name, c.class_name
            HAVING COUNT(*) > 0
            ORDER BY pct ASC
            LIMIT 5";
    $res = $conn->query($sql);
    while ($row = $res->fetch_assoc()) {
        $row['att_pct'] = round(((float)$row['pct']) * 100, 2);
        $lowStudents[]  = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Attendance Analytics - SMS</title>
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
:root{
  --header:#5f5c8d;
  --header-dark:#4c496f;
  --accent:#22c55e;
  --accent-soft:#ecfdf5;
  --card:#ffffff;
  --muted:#6b7280;
  --gold:#facc15;
  --least-bg:#fef9c3;
}
*{box-sizing:border-box;margin:0;padding:0;font-family:'Poppins',sans-serif;}
body{
  min-height:100vh;
  background:url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') center/cover fixed;
  display:flex;
  flex-direction:column;
}
header{
  background:linear-gradient(135deg,var(--header),var(--header-dark));
  color:#fff;
  text-align:center;
  padding:18px 10px;
  font-size:1.5rem;
  font-weight:600;
  letter-spacing:0.04em;
  box-shadow:0 4px 14px rgba(15,23,42,0.35);
}
footer{
  margin-top:auto;
  background:var(--header);
  color:#e5e7eb;
  text-align:center;
  padding:10px;
  font-size:0.82rem;
}
.main-wrap{
  flex:1;
  padding:22px 12px 24px;
}
.card-shell{
  max-width:1050px;
  margin:0 auto;
  background:rgba(255,255,255,0.96);
  border-radius:20px;
  box-shadow:0 20px 55px rgba(15,23,42,0.25);
  border:1px solid #e5e7eb;
  padding:20px 22px 22px;
}
.top-row{
  display:flex;
  justify-content:space-between;
  align-items:flex-start;
  gap:10px;
  margin-bottom:12px;
}
.top-row h2{font-size:1.25rem;}
.top-row p{font-size:0.78rem;color:var(--muted);}
.role-chip{
  display:inline-flex;
  padding:3px 9px;
  border-radius:999px;
  background:var(--accent-soft);
  color:#15803d;
  font-size:0.72rem;
  margin-top:4px;
}
.back-btn{
  padding:7px 13px;
  border-radius:999px;
  border:1px solid #d1d5db;
  background:#fff;
  font-size:0.8rem;
  text-decoration:none;
  color:#111827;
}
.back-btn:hover{background:#f9fafb;}

/* Filter bar */
.filter-bar{
  display:flex;
  flex-wrap:wrap;
  gap:10px;
  align-items:flex-end;
  margin-bottom:16px;
}
.filter-group label{
  display:block;
  font-size:0.74rem;
  color:var(--muted);
  margin-bottom:3px;
}
.filter-select{
  min-width:120px;
  padding:6px 9px;
  border-radius:999px;
  border:1px solid #d1d5db;
  font-size:0.8rem;
  background:#fff;
}
.filter-btn{
  padding:7px 12px;
  border-radius:999px;
  border:none;
  font-size:0.8rem;
  cursor:pointer;
}
.filter-btn.apply{
  background:var(--accent);
  color:#fff;
}
.filter-btn.reset{
  background:#e5e7eb;
  color:#374151;
}

/* summary cards */
.summary-row{
  display:grid;
  grid-template-columns:repeat(auto-fit,minmax(180px,1fr));
  gap:10px;
  margin-bottom:18px;
}
.summary-card{
  background:var(--card);
  border-radius:14px;
  padding:10px 12px;
  border:1px solid #e5e7eb;
}
.summary-title{font-size:0.78rem;color:var(--muted);}
.summary-value{font-size:1.4rem;font-weight:600;margin-top:4px;}
.summary-sub{font-size:0.74rem;color:var(--muted);margin-top:2px;}
.chip-small{
  font-size:0.72rem;
  padding:2px 8px;
  border-radius:999px;
  background:#f3f4f6;
  float:right;
}

.grid-2{
  display:grid;
  grid-template-columns:1.4fr 1.1fr;
  gap:12px;
  margin-bottom:14px;
}
.card-section{
  background:var(--card);
  border-radius:14px;
  padding:10px 12px 12px;
  border:1px solid #e5e7eb;
}
.section-title{font-size:0.86rem;font-weight:600;}
.section-sub{font-size:0.74rem;color:var(--muted);margin-bottom:4px;}

table{
  width:100%;
  border-collapse:collapse;
  font-size:0.78rem;
  margin-top:6px;
}
th,td{
  padding:5px 4px;
  text-align:left;
  border-bottom:1px solid #e5e7eb;
}
th{color:var(--muted);font-weight:500;}
tr:last-child td{border-bottom:none;}
.no-data{
  padding:10px 4px;
  text-align:center;
  font-size:0.76rem;
  color:#b91c1c;
}

/* class table special rows */
.class-top{
  font-weight:600;
}
.class-top .medal{
  color:var(--gold);
}
.class-least{
  background:var(--least-bg);
}
@media (max-width:900px){
  .grid-2{grid-template-columns:1fr;}
}
</style>
</head>
<body>
<header>Student Management System</header>

<div class="main-wrap">
  <div class="card-shell">
    <div class="top-row">
      <div>
        <h2>Attendance Analytics</h2>
        <p>Cute, simple view of attendance health.</p>
        <div class="role-chip">Role: <?php echo htmlspecialchars(strtoupper($role)); ?></div>
      </div>
      <div><a class="back-btn" href="<?php echo htmlspecialchars($backUrl); ?>">← Back</a></div>
    </div>

    <?php if($noClasses): ?>
      <div class="summary-card">
        <div class="no-data">No classes assigned to you. Please contact admin.</div>
      </div>
    <?php else: ?>

    <!-- FILTER BAR -->
    <form method="get" class="filter-bar">
      <div class="filter-group">
        <label for="year">Year</label>
        <select id="year" name="year" class="filter-select">
          <option value="0">All Years</option>
          <?php foreach($yearOptions as $y): ?>
            <option value="<?php echo $y; ?>" <?php if($filter_year==$y) echo 'selected'; ?>>
              Year <?php echo $y; ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="filter-group">
        <label for="sem">Semester</label>
        <select id="sem" name="sem" class="filter-select">
          <option value="0">All Semesters</option>
          <?php foreach($semOptions as $s): ?>
            <option value="<?php echo $s; ?>" <?php if($filter_sem==$s) echo 'selected'; ?>>
              Sem <?php echo $s; ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="filter-group">
        <label for="class_id">Class</label>
        <select id="class_id" name="class_id" class="filter-select">
          <option value="0">All Classes</option>
          <?php foreach($classOptions as $c): ?>
            <option value="<?php echo $c['id']; ?>" <?php if($filter_class_id==$c['id']) echo 'selected'; ?>>
              <?php echo htmlspecialchars($c['name']); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <button type="submit" class="filter-btn apply">Apply</button>
      <a href="attendance.php" class="filter-btn reset" style="text-decoration:none;text-align:center;">Reset</a>
    </form>

    <!-- SUMMARY CARDS -->
    <div class="summary-row">
      <div class="summary-card">
        <span class="summary-title">Overall Attendance (filtered)</span>
        <div class="summary-value"><?php echo $avg_attendance_overall; ?>%</div>
        <div class="summary-sub">Based on all attendance records.</div>
      </div>
      <div class="summary-card">
        <span class="summary-title">Today's Attendance</span>
        <span class="chip-small"><?php echo htmlspecialchars($today); ?></span>
        <div class="summary-value"><?php echo $today_attendance_pct; ?>%</div>
        <div class="summary-sub"><?php echo $today_present." / ".$today_total; ?> present</div>
      </div>
    </div>

    <div class="grid-2">
      <div class="card-section">
        <div class="section-title">Class-wise Average Attendance</div>
        <div class="section-sub">Gold medal 🥇 for top class, yellow highlight for least.</div>
        <canvas id="classChart" height="180"></canvas>
        <?php if(empty($classLabels)): ?>
          <div class="no-data">No attendance data for these filters.</div>
        <?php endif; ?>
      </div>

      <div class="card-section">
        <div class="section-title">Lowest Attendance Students</div>
        <div class="section-sub">Students requiring attention.</div>
        <?php if(empty($lowStudents)): ?>
          <div class="no-data">No low-attendance students for these filters.</div>
        <?php else: ?>
        <table>
          <thead>
            <tr><th>#</th><th>Student</th><th>Class</th><th>Attendance %</th></tr>
          </thead>
          <tbody>
          <?php $i=1; foreach($lowStudents as $s): ?>
            <tr>
              <td><?php echo $i++; ?></td>
              <td><?php echo htmlspecialchars($s['student_name']); ?></td>
              <td><?php echo htmlspecialchars($s['class_name'] ?? ''); ?></td>
              <td><?php echo htmlspecialchars($s['att_pct']); ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </div>
    </div>

    <!-- CLASS-WISE TABLE -->
    <div class="card-section">
      <div class="section-title">Class-wise Attendance Table</div>
      <div class="section-sub">Top class → 🥇 Gold medal, least class → yellow row.</div>
      <?php if(empty($classRows)): ?>
        <div class="no-data">No class-wise attendance records for these filters.</div>
      <?php else: ?>
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Class</th>
            <th>Average Attendance %</th>
            <th>Badge</th>
          </tr>
        </thead>
        <tbody>
        <?php $i=1; foreach($classRows as $index=>$row): 
            $rowClass = '';
            $badge = '';
            if ($topIndex !== null && $index === $topIndex) {
                $rowClass = 'class-top';
                $badge = '🥇 Top Class';
            } elseif ($leastIndex !== null && $index === $leastIndex) {
                $rowClass = 'class-least';
                $badge = 'Low Attendance';
            }
        ?>
          <tr class="<?php echo $rowClass; ?>">
            <td><?php echo $i++; ?></td>
            <td><?php echo htmlspecialchars($row['class_name']); ?></td>
            <td><?php echo htmlspecialchars($row['avg_att']); ?></td>
            <td><?php echo $badge ? htmlspecialchars($badge) : '-'; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>

    <?php endif; ?>
  </div>
</div>

<footer>© <?php echo date('Y'); ?> Student Management System</footer>

<?php if(!$noClasses): ?>
<script>
const classLabels = <?php echo json_encode($classLabels); ?>;
const classValues = <?php echo json_encode($classValues); ?>;

if(classLabels.length){
  new Chart(document.getElementById('classChart').getContext('2d'),{
    type:'bar',
    data:{labels:classLabels,datasets:[{label:'Attendance %',data:classValues,borderWidth:1}]},
    options:{
      plugins:{legend:{display:false}},
      responsive:true,
      scales:{y:{beginAtZero:true,max:100}}
    }
  });
}
</script>
<?php endif; ?>
</body>
</html>
