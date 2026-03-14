<?php
// parent/dashboard.php
// Ready-to-use parent dashboard tailored to your schema and theme.
// Requirements: ../config/db.php must create a mysqli $conn and set charset utf8mb4.
// Session must contain a parent user id in one of: $_SESSION['user_id'], $_SESSION['parent_id'], $_SESSION['id']
// ---------------------------------------------------------------------

session_start();
require_once __DIR__ . '/../config/db.php';

// --- sanity checks
if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Database connection not initialized. Check ../config/db.php (must set \$conn as mysqli).");
}
$conn->set_charset('utf8mb4'); // ensure proper charset

// Access control: allow parent or admin
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'parent' && $_SESSION['role'] !== 'admin')) {
    header('Location: ../index.php');
    exit();
}

// robust parent id detection
$parent_id = 0;
if (!empty($_SESSION['parent_id'])) $parent_id = (int)$_SESSION['parent_id'];
elseif (!empty($_SESSION['user_id'])) $parent_id = (int)$_SESSION['user_id'];
elseif (!empty($_SESSION['id'])) $parent_id = (int)$_SESSION['id'];

if ($parent_id <= 0) {
    echo "Parent identity not found in session. Please login.";
    exit();
}

// helper: check column exists
function has_column($conn, $table, $col) {
    $table_esc = $conn->real_escape_string($table);
    $col_esc = $conn->real_escape_string($col);
    $res = $conn->query("SHOW COLUMNS FROM `{$table_esc}` LIKE '{$col_esc}'");
    return ($res && $res->num_rows > 0);
}

// --- detect available circulars columns
$available_circ_cols = [];
$rc = $conn->query("SHOW COLUMNS FROM `circulars`");
if ($rc) while ($cc = $rc->fetch_assoc()) $available_circ_cols[] = $cc['Field'];
function circ_has($col, $cols) { return in_array($col, $cols, true); }

// --- secure circular download (if circulars.file_path exists) ---
$uploadsDir = realpath(__DIR__ . '/../uploads');
if (isset($_GET['download_circular']) && circ_has('file_path', $available_circ_cols)) {
    $cid = intval($_GET['download_circular']);
    $sel = [];
    if (circ_has('file_path', $available_circ_cols)) $sel[] = 'file_path';
    if (circ_has('audience', $available_circ_cols)) $sel[] = 'audience';
    if (empty($sel)) $sel[] = 'file_path';
    $stmt = $conn->prepare("SELECT " . implode(',', $sel) . " FROM circulars WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $cid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row || empty($row['file_path'])) { http_response_code(404); exit("File not found"); }
    if (isset($row['audience']) && $row['audience'] !== 'all' && $row['audience'] !== 'parents' && $_SESSION['role'] !== 'admin') {
        http_response_code(403); exit("Forbidden");
    }
    $file = realpath(__DIR__ . '/../' . ltrim($row['file_path'], '/'));
    if (!$file || !file_exists($file)) { http_response_code(404); exit("Missing file"); }
    if ($uploadsDir === false || strpos($file, $uploadsDir) !== 0) { http_response_code(403); exit("Access denied"); }
    header('Content-Description: File Transfer');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($file) . '"');
    header('Content-Length: ' . filesize($file));
    readfile($file); exit();
}

// --- pagination for children
$per_page = 6;
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $per_page;

// total children count (using students.parent_id)
$count_stmt = $conn->prepare("SELECT COUNT(*) AS c FROM students WHERE parent_id = ?");
$count_stmt->bind_param('i', $parent_id);
$count_stmt->execute();
$total_children = (int)($count_stmt->get_result()->fetch_assoc()['c'] ?? 0);
$count_stmt->close();
$total_pages = max(1, (int)ceil($total_children / max(1,$per_page)));

$selected_child = isset($_GET['child_id']) ? intval($_GET['child_id']) : 0;

// --- fetch paginated children (student rows where parent_id = $parent_id)
$stmt = $conn->prepare("SELECT s.id, u.name AS student_name, s.roll_no, s.class_id FROM students s LEFT JOIN users u ON s.user_id = u.id WHERE s.parent_id = ? ORDER BY u.name ASC LIMIT ? OFFSET ?");
$limit = (int)$per_page; $off = (int)$offset;
$stmt->bind_param('iii', $parent_id, $limit, $off);
$stmt->execute();
$children = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// if selected child not on page, fetch and prepend safely
if ($selected_child) {
    $s2 = $conn->prepare("SELECT s.id, u.name AS student_name, s.roll_no, s.class_id FROM students s LEFT JOIN users u ON s.user_id = u.id WHERE s.id = ? AND s.parent_id = ? LIMIT 1");
    $s2->bind_param('ii', $selected_child, $parent_id);
    $s2->execute();
    $one = $s2->get_result()->fetch_assoc();
    $s2->close();
    if ($one) {
        $exists = false;
        foreach ($children as $ch) { if ((int)$ch['id'] === (int)$one['id']) { $exists = true; break; } }
        if (! $exists) array_unshift($children, $one);
    }
}

// --- class map for displayed children
$class_map = [];
$class_ids = array_unique(array_filter(array_column($children, 'class_id')));
if (!empty($class_ids)) {
    $in = implode(',', array_map('intval', $class_ids));
    $r = $conn->query("SELECT id, class_name FROM classes WHERE id IN ($in)");
    if ($r) while ($row = $r->fetch_assoc()) $class_map[$row['id']] = $row['class_name'];
}

// --- marks column detection
$marksCol = null;
$mcRes = $conn->query("SHOW COLUMNS FROM `marks`");
if ($mcRes) {
    while ($c = $mcRes->fetch_assoc()) {
        $name = $c['Field'];
        if (in_array($name, ['marks_obtained','marks','mark','score','obtained_marks','obtained'], true)) {
            if ($name === 'marks_obtained') { $marksCol = 'marks_obtained'; break; }
            if ($marksCol === null) $marksCol = $name;
        }
    }
}
if ($marksCol === null) $marksCol = 'marks_obtained'; // fallback

// --- helper: get marks for a student (safe column usage)
function get_marks($conn, $student_id, $term = null, $marksCol = 'marks_obtained') {
    $safeCol = preg_match('/^[A-Za-z0-9_]+$/', $marksCol) ? $marksCol : null;
    $colExpr = $safeCol ? "m.`$safeCol` AS obtained" : "NULL AS obtained";

    $sql = "SELECT m.id AS mark_row_id, m.subject_id, " .
           (has_column($conn, 'marks', 'exam_name') ? "m.exam_name," : "NULL AS exam_name,") .
           (has_column($conn, 'marks', 'exam_date') ? "m.exam_date," : "NULL AS exam_date,") .
           " $colExpr, COALESCE(s.name,'') AS subject_name
            FROM marks m
            LEFT JOIN subjects s ON m.subject_id = s.id
            WHERE m.student_id = ?";

    $types = 'i';
    $params = [$student_id];
    if ($term !== null && $term !== '') {
        $sql .= " AND m.exam_name = ?";
        $types .= 's';
        $params[] = $term;
    }

    // prefer created_at ordering if exists, else exam_date or id
    $has_created = has_column($conn,'marks','created_at');
    if ($has_created) $sql .= " ORDER BY m.created_at DESC, m.id DESC";
    elseif (has_column($conn,'marks','exam_date')) $sql .= " ORDER BY m.exam_date DESC, m.id DESC";
    else $sql .= " ORDER BY m.id DESC";

    $stmt = $conn->prepare($sql);
    if (!$stmt) return [];
    // dynamic bind
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = []; $seen = [];
    while ($r = $res->fetch_assoc()) {
        $mid = isset($r['mark_row_id']) ? (int)$r['mark_row_id'] : null;
        if ($mid !== null) {
            if (isset($seen[$mid])) continue;
            $seen[$mid] = true;
        }
        $rows[] = [
            'id' => $mid,
            'subject_name' => $r['subject_name'] ?? '—',
            'exam_name' => $r['exam_name'] ?? '—',
            'mark' => $r['obtained'] ?? null,
            'exam_date' => $r['exam_date'] ?? null
        ];
    }
    $stmt->close();
    return $rows;
}

// ---------------- Attendance summary (present / late / absent separately) ----------------
function get_attendance_summary($conn, $student_id) {
    $sql = "SELECT
                SUM(CASE WHEN LOWER(TRIM(status)) = 'present' THEN 1 ELSE 0 END) AS present_count,
                SUM(CASE WHEN LOWER(TRIM(status)) = 'late' THEN 1 ELSE 0 END) AS late_count,
                SUM(CASE WHEN LOWER(TRIM(status)) = 'absent' THEN 1 ELSE 0 END) AS absent_count
            FROM attendance
            WHERE student_id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return ['present'=>0,'absent'=>0,'late'=>0,'total'=>0,'present_pct'=>0,'absent_pct'=>0,'late_pct'=>0];
    }
    $stmt->bind_param('i', $student_id);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $present = isset($r['present_count']) ? (int)$r['present_count'] : 0;
    $late    = isset($r['late_count'])    ? (int)$r['late_count']    : 0;
    $absent  = isset($r['absent_count'])  ? (int)$r['absent_count']  : 0;

    $total = $present + $late + $absent;

    $present_pct = $total > 0 ? round(($present / $total) * 100, 1) : 0;
    $absent_pct  = $total > 0 ? round(($absent  / $total) * 100, 1) : 0;
    $late_pct    = $total > 0 ? round(($late    / $total) * 100, 1) : 0;

    return [
        'present'     => $present,
        'absent'      => $absent,
        'late'        => $late,
        'total'       => $total,
        'present_pct' => $present_pct,
        'absent_pct'  => $absent_pct,
        'late_pct'    => $late_pct
    ];
}
// -------------------------------------------------------------------------------------------

// --- Circulars fetch (safe)
$want = ['id','title','body','publish_date','created_at','target_roles','file_path','audience'];
$selectCols = [];
foreach ($want as $w) if (circ_has($w, $available_circ_cols)) $selectCols[] = $w;
if (empty($selectCols)) $selectCols = ['id','title'];
$sel_sql = implode(',', $selectCols);
$whereAudience = in_array('target_roles',$available_circ_cols,true) ? "(target_roles LIKE '%parent%' OR target_roles LIKE '%all%')" : "1";
$orderBy = in_array('publish_date',$available_circ_cols,true) ? 'publish_date DESC' : (in_array('created_at',$available_circ_cols,true)?'created_at DESC':'id DESC');
$cir_sql = "SELECT {$sel_sql} FROM circulars WHERE {$whereAudience} ORDER BY {$orderBy} LIMIT 10";
$cirRes = $conn->query($cir_sql);
$circulars = $cirRes ? $cirRes->fetch_all(MYSQLI_ASSOC) : [];

// --- pick display child
$displayChild = $children[0] ?? null;
if ($selected_child && !empty($children)) {
    foreach ($children as $c) { if ((int)$c['id'] === (int)$selected_child) { $displayChild = $c; break; } }
}

// --- build exam list across all parent's children (so it shows even if current child has none)
$examList = [];
if (has_column($conn,'marks','exam_name')) {
    $tm = $conn->prepare("SELECT DISTINCT m.exam_name FROM marks m INNER JOIN students s ON m.student_id = s.id WHERE s.parent_id = ? AND m.exam_name IS NOT NULL ORDER BY m.exam_name");
    $tm->bind_param('i', $parent_id);
    $tm->execute();
    $rr = $tm->get_result()->fetch_all(MYSQLI_ASSOC);
    $tm->close();
    foreach ($rr as $vv) if (!empty($vv['exam_name'])) $examList[] = $vv['exam_name'];
}

// --- if a term parameter is present
$termParam = isset($_GET['term']) ? trim($_GET['term']) : null;
if ($displayChild) {
    $marks = get_marks($conn, (int)$displayChild['id'], $termParam, $marksCol);
    $att = get_attendance_summary($conn, (int)$displayChild['id']);
} else {
    $marks = [];
    $att = ['present'=>0,'absent'=>0,'late'=>0,'total'=>0,'present_pct'=>0,'absent_pct'=>0,'late_pct'=>0];
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Parent Dashboard</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root{
  --blue:#007BFF;
  --blue-dark:#0056b3;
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
  padding:22px;
  text-align:center;
  font-size:1.6rem;
  font-weight:600;
  position:relative;
  box-shadow:0 6px 18px rgba(0,0,0,0.2);
}
.back-btn{position:absolute;left:15px;top:18px;background:rgba(255,255,255,0.15);color:#fff;padding:6px 10px;border-radius:6px;text-decoration:none;font-weight:500;font-size:0.9rem;border:1px solid rgba(255,255,255,0.3)}
.back-btn:hover{background:#fff;color:#007BFF}
.main-wrap{display:flex;justify-content:center;padding:34px 20px 60px;flex:1}
.container{width:92%;max-width:1120px;background: rgba(255,255,255,0.12);border-radius:18px;padding:22px;backdrop-filter: blur(12px);border:1px solid var(--glass-border);box-shadow: 0 12px 40px rgba(6,24,40,0.25);display:grid;grid-template-columns:1fr 340px;gap:20px}
.card{ background: rgba(255,255,255,0.10); border-radius:12px; padding:16px; border:1px solid rgba(255,255,255,0.06) }
.small-card{ background: rgba(255,255,255,0.08); border-radius:12px; padding:14px; border:1px solid rgba(255,255,255,0.05) }
.controls{ display:flex; gap:10px; align-items:center; flex-wrap:wrap; margin-bottom:12px; justify-content:space-between; }
.controls-left{ display:flex; gap:10px; align-items:center; flex-wrap:wrap; }
.controls-right{ display:flex; gap:8px; align-items:center; }
select, input[type="text"]{ padding:8px 10px; border-radius:8px; border:1px solid rgba(0,0,0,0.06); background:rgba(255,255,255,0.12); color:#111 }
.btn{ display:inline-block; padding:8px 12px; border-radius:8px; background:linear-gradient(45deg,var(--blue),var(--blue-dark)); color:#fff; text-decoration:none; font-weight:600 }
.table { width:100%; border-collapse:collapse; margin-top:8px; background: rgba(255,255,255,0.12); backdrop-filter: blur(10px); border-radius:10px; overflow:hidden; }
.table thead th { padding:12px; background: rgba(255,255,255,0.18); color: var(--blue); font-weight:700; }
.table th, .table td { padding:12px; border-bottom:1px solid rgba(255,255,255,0.08); vertical-align:middle; background: rgba(255,255,255,0.08); color:#111; }
.table td:nth-child(1){ text-align:left } .table td:nth-child(2){ text-align:center } .table td:nth-child(3){ text-align:center }
.table tbody tr:hover td { background: rgba(255,255,255,0.14); }
.stat-row{ display:flex; gap:12px; margin-top:12px }
.stat{ background: rgba(255,255,255,0.06); padding:12px; border-radius:8px; flex:1; text-align:center; display:flex; flex-direction:column; justify-content:center; align-items:center }
.stat small{ display:block; color:#444 } .stat strong{ display:block; font-size:1.3rem; color:var(--blue) }
.pagination{ text-align:center; margin-top:14px }
@media(max-width:980px){ .container{ grid-template-columns:1fr; padding:16px } .small-card{ margin-bottom:12px } .controls{ flex-direction:column; align-items:stretch } .controls-left, .controls-right{ justify-content:space-between } .controls-right{ margin-top:8px } }
</style>
</head>
<body>
<header>
  <a href="../logout.php" class="back-btn">← Back</a>
  Parent Dashboard
</header>

<div class="main-wrap">
  <div class="container">

    <!-- LEFT -->
    <div class="card">
      <h2 style="margin:0 0 12px;color:var(--blue)">My Children & Reports</h2>

      <div class="controls">
        <div class="controls-left">
          <label style="color:var(--blue);font-weight:600">Child:</label>
          <select id="childSelect" aria-label="Select child">
            <option value="">-- Select child --</option>
            <?php
            // full selector for all children of this parent
            $allStmt = $conn->prepare("SELECT s.id, COALESCE(u.name,'') AS student_name FROM students s LEFT JOIN users u ON s.user_id = u.id WHERE s.parent_id = ? ORDER BY COALESCE(u.name,'')");
            $allStmt->bind_param('i', $parent_id);
            $allStmt->execute();
            $allChildren = $allStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $allStmt->close();
            foreach ($allChildren as $c) {
                $val = intval($c['id']);
                $sel = ($displayChild && (int)$displayChild['id'] === $val) ? 'selected' : '';
                echo '<option value="' . $val . '" ' . $sel . '>' . htmlspecialchars($c['student_name'] ?? '—') . '</option>';
            }
            ?>
          </select>

          <?php if (!empty($examList)): ?>
            <label style="color:var(--blue);font-weight:600">Term:</label>
            <select id="termSelect">
              <option value="">All</option>
              <?php foreach ($examList as $ex) {
                $sel = ($termParam !== null && $termParam === $ex) ? 'selected' : '';
                echo '<option value="'.htmlspecialchars($ex).'" '.$sel.'>' . htmlspecialchars($ex) . '</option>';
              } ?>
            </select>
          <?php endif; ?>
        </div>

        <div class="controls-right">
          <a class="btn" id="exportCsvBtn">Export CSV</a>
          <a class="btn" id="printBtn">Print</a>
        </div>
      </div>

      <?php if (!$displayChild): ?>
        <p style="color:#222">No children linked to your account. Contact admin if this is unexpected.</p>
      <?php else: ?>
        <div style="margin-bottom:10px">
          <strong style="font-size:1.05rem;"><?php echo htmlspecialchars($displayChild['student_name'] ?? '—'); ?></strong>
          <div style="color:rgba(0,0,0,0.6);font-size:0.95rem;">
            Roll: <?php echo htmlspecialchars($displayChild['roll_no'] ?? '—'); ?> • Class: <?php echo htmlspecialchars($class_map[$displayChild['class_id']] ?? '—'); ?>
          </div>
        </div>

        <!-- Attendance: show present / late / absent -->
        <div class="stat-row" role="region" aria-label="Attendance summary">
          <div class="stat"><small>Total Days</small><strong><?php echo (int)$att['total']; ?></strong></div>

          <div class="stat">
            <small>Present</small>
            <strong><?php echo (int)$att['present']; ?></strong>
            <small><?php echo isset($att['present_pct']) ? (float)$att['present_pct'] . '%' : '0%'; ?></small>
          </div>

          <div class="stat">
            <small>Late</small>
            <strong><?php echo (int)$att['late']; ?></strong>
            <small><?php echo isset($att['late_pct']) ? (float)$att['late_pct'] . '%' : '0%'; ?></small>
          </div>

          <div class="stat">
            <small>Absent</small>
            <strong><?php echo (int)$att['absent']; ?></strong>
            <small><?php echo isset($att['absent_pct']) ? (float)$att['absent_pct'] . '%' : '0%'; ?></small>
          </div>
        </div>

        <!-- Marks -->
        <div style="margin-top:12px">
          <strong style="color:var(--blue);display:block;margin-bottom:8px">Marks</strong>
          <?php if (empty($marks)): ?>
            <p>No marks available.</p>
          <?php else: ?>
            <table class="table" id="marksTable" aria-label="Marks table">
              <thead><tr><th>Subject</th><th style="width:160px;text-align:center">Exam</th><th style="width:120px;text-align:center">Mark</th></tr></thead>
              <tbody>
                <?php foreach ($marks as $m): ?>
                  <tr>
                    <td><?php echo htmlspecialchars($m['subject_name'] ?? '—'); ?></td>
                    <td style="text-align:center"><?php echo htmlspecialchars($m['exam_name'] ?? '—'); ?></td>
                    <td style="text-align:center"><?php echo ($m['mark'] === null || $m['mark'] === '') ? '—' : htmlspecialchars((string)$m['mark']); ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <div class="pagination">
        <?php if ($page > 1) echo '<a href="?page=' . ($page - 1) . '" class="btn" style="background:transparent;color:var(--blue);border:1px solid rgba(0,0,0,0.06);margin-right:6px">&laquo; Prev</a>'; ?>
        <?php for ($p = max(1, $page - 2); $p <= min($total_pages, $page + 2); $p++): ?>
            <?php if ($p == $page) echo '<strong style="padding:8px 12px;background:var(--blue);color:#fff;border-radius:6px;margin:0 4px;">' . $p . '</strong>'; else echo '<a href="?page=' . $p . '" style="padding:8px 12px;margin:0 4px;background:rgba(255,255,255,0.04);border-radius:6px;text-decoration:none;color:var(--blue)">' . $p . '</a>'; ?>
        <?php endfor; ?>
        <?php if ($page < $total_pages) echo '<a href="?page=' . ($page + 1) . '" class="btn" style="background:transparent;color:var(--blue);border:1px solid rgba(0,0,0,0.06);margin-left:6px">Next &raquo;</a>'; ?>
      </div>

    </div>

    <!-- RIGHT -->
    <aside>
      <div class="small-card">
        <h3 style="margin:0 0 8px 0;color:var(--blue)">Quick Actions</h3>
        <p style="margin:8px 0"><a class="btn" href="view_profile.php">My Profile</a></p>
        <p style="margin:8px 0"><a class="btn" href="contact_teacher.php">Contact Teacher</a></p>
        <p style="margin:8px 0"><a class="btn" href="download_reports.php">Download Reports</a></p>
      </div>

      <div class="small-card" style="margin-top:12px;">
        <h3 style="margin:0 0 8px 0;color:var(--blue)">Circulars</h3>
        <?php if (empty($circulars)): ?>
          <p>No circulars posted.</p>
        <?php else: ?>
          <?php foreach ($circulars as $c): ?>
            <div style="margin-bottom:12px;">
              <strong><?php echo htmlspecialchars($c['title']); ?></strong><br>
              <small style="color:#444">Published: <?php echo htmlspecialchars($c['publish_date'] ?? $c['created_at']); ?></small>
              <div style="margin-top:8px;color:#111;"><?php echo nl2br(htmlspecialchars($c['body'] ?? '')); ?></div>
              <?php if (isset($c['file_path']) && !empty($c['file_path']) && circ_has('file_path', $available_circ_cols)): ?>
                <div style="margin-top:8px;"><a class="btn" href="?download_circular=<?php echo (int)$c['id']; ?>">Download Attachment</a></div>
              <?php endif; ?>
            </div>
            <hr style="border:none;border-top:1px solid rgba(0,0,0,0.04)" />
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </aside>

  </div>
</div>

<footer style="background:var(--blue);color:#fff;padding:12px;text-align:center;">
  &copy; <?php echo date('Y'); ?> Student Management System
</footer>

<script>
// child + term controls
(function(){
  var childSelect = document.getElementById('childSelect');
  var termSelect  = document.getElementById('termSelect');
  function reloadWithParams(){
    var qs = [];
    if (childSelect && childSelect.value) qs.push('child_id=' + encodeURIComponent(childSelect.value));
    if (termSelect && termSelect.value) qs.push('term=' + encodeURIComponent(termSelect.value));
    location.href = location.pathname + (qs.length ? ('?' + qs.join('&')) : '');
  }
  if (childSelect) childSelect.addEventListener('change', reloadWithParams);
  if (termSelect) termSelect.addEventListener('change', reloadWithParams);

  // Export CSV
  var exportBtn = document.getElementById('exportCsvBtn');
  if (exportBtn) {
    exportBtn.addEventListener('click', function(e){
      e.preventDefault();
      var table = document.getElementById('marksTable');
      if (!table) { alert('No marks to export'); return; }
      var rows = [];
      for (var r=0;r<table.rows.length;r++){
        var cols = Array.from(table.rows[r].cells).map(function(c){ return '"' + c.innerText.replace(/"/g,'""') + '"'; });
        rows.push(cols.join(','));
      }
      var csv = rows.join('\n');
      var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
      var link = document.createElement('a');
      link.href = URL.createObjectURL(blob);
      link.download = 'marks_<?php echo date("Ymd_His"); ?>.csv';
      document.body.appendChild(link); link.click(); document.body.removeChild(link);
    });
  }

  // Print
  var printBtn = document.getElementById('printBtn');
  if (printBtn) printBtn.addEventListener('click', function(e){ e.preventDefault(); window.print(); });

})();
</script>
</body>
</html>
