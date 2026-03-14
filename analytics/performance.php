<?php
// analytics/performance.php
session_start();
require_once "../config/db.php";

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("Location: ../index.php");
    exit();
}

$conn->set_charset("utf8mb4");

$user_id = (int)$_SESSION['user_id'];
$role    = $_SESSION['role'];

/* -------------------- CLASS ACCESS -------------------- */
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

/* -------------------- FILTER VALUES -------------------- */
$filter_year     = isset($_GET['year'])     ? (int)$_GET['year']     : 0;
$filter_sem      = isset($_GET['sem'])      ? (int)$_GET['sem']      : 0;
$filter_class_id = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;

// scope for queries where students is alias "s"
$scopeStudents = $filterClassesSql;
if ($filter_year > 0)     $scopeStudents .= " AND s.year = ".$filter_year;
if ($filter_sem > 0)      $scopeStudents .= " AND s.semester = ".$filter_sem;
if ($filter_class_id > 0) $scopeStudents .= " AND s.class_id = ".$filter_class_id;

/* -------------------- FILTER OPTIONS -------------------- */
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
        $classOptions[] = [
            'id'   => (int)$row['id'],
            'name' => $row['class_name']
        ];
    }
}

/* -------------------- OVERVIEW NUMBERS -------------------- */
$total_students = 0;
$total_classes  = 0;
$avg_marks_overall = 0;

if (!$noClasses) {
    // total students in scope
    $sql = "SELECT COUNT(*) AS c FROM students s WHERE 1 $scopeStudents";
    $res = $conn->query($sql);
    if ($res) {
        $row = $res->fetch_assoc();
        $total_students = (int)$row['c'];
    }

    // total classes (access, not filtered)
    if ($role === 'admin') {
        $res = $conn->query("SELECT COUNT(*) AS c FROM classes");
        $row = $res ? $res->fetch_assoc() : ['c'=>0];
        $total_classes = (int)$row['c'];
    } else {
        $total_classes = count($classIds);
    }

    // overall avg marks in scope
    $sql = "SELECT AVG((m.marks_obtained/NULLIF(m.total_marks,0))*100) AS avg_pct
            FROM marks m
            JOIN students s ON m.student_id = s.id
            WHERE m.total_marks>0 $scopeStudents";
    $res = $conn->query($sql);
    if ($res) {
        $row = $res->fetch_assoc();
        $avg_marks_overall = round((float)($row['avg_pct'] ?? 0),2);
    }
}

/* -------------------- CLASS-WISE AVG MARKS -------------------- */
$classLabels = [];
$classValues = [];
if (!$noClasses) {
    $sql = "SELECT c.class_name,
                   ROUND(AVG((m.marks_obtained/NULLIF(m.total_marks,0))*100),2) AS avg_pct
            FROM classes c
            JOIN students s ON s.class_id=c.id
            JOIN marks m    ON m.student_id=s.id
            WHERE m.total_marks>0 $scopeStudents
            GROUP BY c.id
            ORDER BY c.class_name";
    $res = $conn->query($sql);
    while ($row = $res->fetch_assoc()) {
        $classLabels[] = $row['class_name'];
        $classValues[] = (float)$row['avg_pct'];
    }
}

/* -------------------- SUBJECT-WISE AVG MARKS -------------------- */
$subjLabels = [];
$subjValues = [];
if (!$noClasses) {
    $sql = "SELECT sub.name,
                   ROUND(AVG((m.marks_obtained/NULLIF(m.total_marks,0))*100),2) AS avg_pct
            FROM marks m
            JOIN students s ON m.student_id=s.id
            JOIN subjects sub ON m.subject_id=sub.id
            WHERE m.total_marks>0 $scopeStudents
            GROUP BY m.subject_id
            ORDER BY sub.name";
    $res = $conn->query($sql);
    while ($row = $res->fetch_assoc()) {
        $subjLabels[] = $row['name'];
        $subjValues[] = (float)$row['avg_pct'];
    }
}

/* -------------------- TOP 5 STUDENTS -------------------- */
$topStudents = [];
if (!$noClasses) {
    $sql = "SELECT u.name AS student_name,
                   c.class_name,
                   ROUND(AVG((m.marks_obtained/NULLIF(m.total_marks,0))*100),2) AS avg_pct
            FROM marks m
            JOIN students s ON m.student_id=s.id
            JOIN users u    ON s.user_id=u.id
            LEFT JOIN classes c ON s.class_id=c.id
            WHERE m.total_marks>0 $scopeStudents
            GROUP BY s.id
            HAVING avg_pct IS NOT NULL
            ORDER BY avg_pct DESC
            LIMIT 5";
    $res = $conn->query($sql);
    while ($row = $res->fetch_assoc()) $topStudents[] = $row;
}
$totalTop = count($topStudents);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Performance Analytics - SMS</title>
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
:root{
  --header:#5f5c8d;
  --header-dark:#4c496f;
  --accent:#2563eb;
  --accent-soft:#eff6ff;
  --card:#ffffff;
  --muted:#6b7280;
  --least-bg:#fee2e2;
  --least-text:#b91c1c;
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
  color:var(--accent);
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
  font-size:0.76rem;
  color:#b91c1c;
  padding:10px 4px;
  text-align:center;
}

/* King / Queen / Least styles */
.badge-col{
  width:90px;
}
.king-badge{
  font-size:0.78rem;
  color:#b45309;
}
.queen-badge{
  font-size:0.78rem;
  color:#c026d3;
}
.least-row{
  background:var(--least-bg);
  color:var(--least-text);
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
        <h2>Performance Analytics</h2>
        <p>Cute, clear view of marks across your classes.</p>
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
      <a href="performance.php" class="filter-btn reset" style="text-decoration:none;text-align:center;">Reset</a>
    </form>

    <!-- SUMMARY CARDS -->
    <div class="summary-row">
      <div class="summary-card">
        <span class="summary-title">Total Students (filtered)</span>
        <span class="chip-small"><?php echo $total_classes; ?> classes access</span>
        <div class="summary-value"><?php echo $total_students; ?></div>
        <div class="summary-sub">Matching selected filters</div>
      </div>
      <div class="summary-card">
        <span class="summary-title">Overall Average Marks</span>
        <div class="summary-value"><?php echo $avg_marks_overall; ?>%</div>
        <div class="summary-sub">All subjects & exams in filter</div>
      </div>
    </div>

    <div class="grid-2">
      <div class="card-section">
        <div class="section-title">Class-wise Average Marks</div>
        <div class="section-sub">Average percentage for each class in the filter.</div>
        <canvas id="classChart" height="180"></canvas>
        <?php if(empty($classLabels)): ?>
          <div class="no-data">No marks data to show for these filters.</div>
        <?php endif; ?>
      </div>

      <div class="card-section">
        <div class="section-title">Top Students (King & Queen)</div>
        <div class="section-sub">
          1st → 👑 King, 2nd → 👑 Queen, last row → red highlight (least in this list).
        </div>
        <?php if(empty($topStudents)): ?>
          <div class="no-data">No student marks found for these filters.</div>
        <?php else: ?>
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>Student</th>
              <th>Class</th>
              <th>Avg %</th>
              <th class="badge-col">Badge</th>
            </tr>
          </thead>
          <tbody>
          <?php $i=1; foreach($topStudents as $s): 
                $rowClass = '';
                $badge    = '';
                if ($i === 1) {
                    $badge = '👑 King';
                    $rowClass = '';
                } elseif ($i === 2) {
                    $badge = '👑 Queen';
                    $rowClass = '';
                } elseif ($i === $totalTop) {
                    // least among this set
                    $badge = '⬇ Least';
                    $rowClass = 'least-row';
                }
          ?>
            <tr class="<?php echo $rowClass; ?>">
              <td><?php echo $i; ?></td>
              <td><?php echo htmlspecialchars($s['student_name']); ?></td>
              <td><?php echo htmlspecialchars($s['class_name'] ?? ''); ?></td>
              <td><?php echo htmlspecialchars($s['avg_pct']); ?></td>
              <td>
                <?php if($badge): ?>
                  <?php echo htmlspecialchars($badge); ?>
                <?php else: ?>
                  -
                <?php endif; ?>
              </td>
            </tr>
          <?php $i++; endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </div>
    </div>

    <div class="card-section">
      <div class="section-title">Subject-wise Average Marks</div>
      <div class="section-sub">Subjects in your filtered selection.</div>
      <canvas id="subjectChart" height="170"></canvas>
      <?php if(empty($subjLabels)): ?>
        <div class="no-data">No subject-wise data for these filters.</div>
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
const subjLabels  = <?php echo json_encode($subjLabels); ?>;
const subjValues  = <?php echo json_encode($subjValues); ?>;

if(classLabels.length){
  new Chart(document.getElementById('classChart').getContext('2d'),{
    type:'bar',
    data:{labels:classLabels,datasets:[{label:'Avg %',data:classValues,borderWidth:1}]},
    options:{
      plugins:{legend:{display:false}},
      responsive:true,
      scales:{y:{beginAtZero:true,max:100}}
    }
  });
}
if(subjLabels.length){
  new Chart(document.getElementById('subjectChart').getContext('2d'),{
    type:'bar',
    data:{labels:subjLabels,datasets:[{label:'Avg %',data:subjValues,borderWidth:1}]},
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
