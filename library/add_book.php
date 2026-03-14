<?php
// library/add_book.php
// HOD / Admin: Add / Edit / Delete books (uses subject_books table).
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($conn) || !($conn instanceof mysqli)) die("DB not initialized");

// Access control: only hod or admin
$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['user_id']) || !in_array($role, ['hod','admin'])) {
    header("Location: ../index.php");
    exit();
}

$conn->set_charset('utf8mb4');

// CSRF token
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf_token'];

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// flash helpers
if (!isset($_SESSION['flash'])) $_SESSION['flash'] = [];
$flash_ok = $_SESSION['flash']['ok'] ?? '';
$flash_err = $_SESSION['flash']['err'] ?? '';
unset($_SESSION['flash']);

// Validate subject id exists
function subject_exists($conn, $subject_id) {
    $stmt = $conn->prepare("SELECT id, name FROM subjects WHERE id = ? LIMIT 1");
    if (!$stmt) return false;
    $stmt->bind_param('i', $subject_id);
    if (!$stmt->execute()) { $stmt->close(); return false; }
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $res ?: false;
}

// Prevent duplicate book (same subject_id + title)
function duplicate_book($conn, $subject_id, $title, $except_id = 0) {
    if ($except_id > 0) {
        $stmt = $conn->prepare("SELECT id FROM subject_books WHERE subject_id = ? AND title = ? AND id != ? LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param('isi', $subject_id, $title, $except_id);
    } else {
        $stmt = $conn->prepare("SELECT id FROM subject_books WHERE subject_id = ? AND title = ? LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param('is', $subject_id, $title);
    }
    if (!$stmt->execute()) { $stmt->close(); return false; }
    $r = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return !empty($r);
}

// Normalize integer fields for binding (never pass null to bind_param 'i')
function intval_or_zero($v) {
    $i = intval($v);
    return ($i > 0) ? $i : 0;
}

// Handle Add
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    if (!isset($_POST['csrf']) || $_POST['csrf'] !== $csrf) {
        $_SESSION['flash']['err'] = "Invalid CSRF token.";
        header("Location: add_book.php");
        exit();
    }

    $subject_id = intval($_POST['subject_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $author = trim($_POST['author'] ?? '');
    $year = intval_or_zero($_POST['year'] ?? 0);
    $sem = intval_or_zero($_POST['sem'] ?? 0);
    $image_url = trim($_POST['image_url'] ?? '');
    $info_url = trim($_POST['info_url'] ?? '');
    $visible_to_parents = !empty($_POST['visible_to_parents']) ? 1 : 0;

    if ($subject_id <= 0) {
        $_SESSION['flash']['err'] = "Enter a valid Subject ID.";
        header("Location: add_book.php");
        exit();
    }
    $sub = subject_exists($conn, $subject_id);
    if (!$sub) {
        $_SESSION['flash']['err'] = "Subject ID not found. Please check Subject ID.";
        header("Location: add_book.php");
        exit();
    }
    if ($title === '') {
        $_SESSION['flash']['err'] = "Title is required.";
        header("Location: add_book.php");
        exit();
    }
    if (duplicate_book($conn, $subject_id, $title)) {
        $_SESSION['flash']['err'] = "A book with same Subject ID and Title already exists.";
        header("Location: add_book.php");
        exit();
    }

    $stmt = $conn->prepare("INSERT INTO subject_books (subject_id, title, author, year, sem, image_url, info_url, visible_to_parents, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    if (!$stmt) {
        $_SESSION['flash']['err'] = "DB error: " . h($conn->error);
        header("Location: add_book.php");
        exit();
    }
    $stmt->bind_param('issiissi', $subject_id, $title, $author, $year, $sem, $image_url, $info_url, $visible_to_parents);
    if ($stmt->execute()) {
        $_SESSION['flash']['ok'] = "Book added successfully.";
    } else {
        $_SESSION['flash']['err'] = "Failed to add book: " . h($stmt->error);
    }
    $stmt->close();
    header("Location: add_book.php");
    exit();
}

// Handle Edit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    if (!isset($_POST['csrf']) || $_POST['csrf'] !== $csrf) {
        $_SESSION['flash']['err'] = "Invalid CSRF token.";
        header("Location: add_book.php");
        exit();
    }

    $id = intval($_POST['book_id'] ?? 0);
    $subject_id = intval($_POST['subject_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $author = trim($_POST['author'] ?? '');
    $year = intval_or_zero($_POST['year'] ?? 0);
    $sem = intval_or_zero($_POST['sem'] ?? 0);
    $image_url = trim($_POST['image_url'] ?? '');
    $info_url = trim($_POST['info_url'] ?? '');
    $visible_to_parents = !empty($_POST['visible_to_parents']) ? 1 : 0;

    if ($id <= 0) {
        $_SESSION['flash']['err'] = "Invalid book id.";
        header("Location: add_book.php");
        exit();
    }
    if ($subject_id <= 0) {
        $_SESSION['flash']['err'] = "Enter a valid Subject ID.";
        header("Location: add_book.php");
        exit();
    }
    $sub = subject_exists($conn, $subject_id);
    if (!$sub) {
        $_SESSION['flash']['err'] = "Subject ID not found. Please check Subject ID.";
        header("Location: add_book.php");
        exit();
    }
    if ($title === '') {
        $_SESSION['flash']['err'] = "Title is required.";
        header("Location: add_book.php");
        exit();
    }
    if (duplicate_book($conn, $subject_id, $title, $id)) {
        $_SESSION['flash']['err'] = "Another book with same Subject ID and Title exists.";
        header("Location: add_book.php");
        exit();
    }

    $stmt = $conn->prepare("UPDATE subject_books SET subject_id=?, title=?, author=?, year=?, sem=?, image_url=?, info_url=?, visible_to_parents=? WHERE id=?");
    if (!$stmt) {
        $_SESSION['flash']['err'] = "DB error: " . h($conn->error);
        header("Location: add_book.php");
        exit();
    }
    $stmt->bind_param('issiissii', $subject_id, $title, $author, $year, $sem, $image_url, $info_url, $visible_to_parents, $id);
    if ($stmt->execute()) {
        $_SESSION['flash']['ok'] = "Book updated successfully.";
    } else {
        $_SESSION['flash']['err'] = "Failed to update: " . h($stmt->error);
    }
    $stmt->close();
    header("Location: add_book.php");
    exit();
}

// Handle Delete (GET)
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    if ($id > 0) {
        $stmt = $conn->prepare("DELETE FROM subject_books WHERE id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $id);
            if ($stmt->execute()) {
                $_SESSION['flash']['ok'] = "Book deleted.";
            } else {
                $_SESSION['flash']['err'] = "Failed to delete: " . h($stmt->error);
            }
            $stmt->close();
        } else {
            $_SESSION['flash']['err'] = "DB error: " . h($conn->error);
        }
    } else {
        $_SESSION['flash']['err'] = "Invalid id to delete.";
    }
    header("Location: add_book.php");
    exit();
}

// Fetch books list with subject name (left join so we still show if subject missing)
$books = [];
$q = $conn->prepare("SELECT sb.*, COALESCE(s.name, '') AS subject_name FROM subject_books sb LEFT JOIN subjects s ON sb.subject_id = s.id ORDER BY sb.created_at DESC");
if ($q) {
    $q->execute();
    $res = $q->get_result();
    while ($r = $res->fetch_assoc()) $books[] = $r;
    $q->close();
}

// For edit section: if requested book id present in query, fetch it
$edit_book = null;
if (isset($_GET['edit'])) {
    $eid = intval($_GET['edit']);
    if ($eid > 0) {
        $st = $conn->prepare("SELECT * FROM subject_books WHERE id = ? LIMIT 1");
        if ($st) {
            $st->bind_param('i', $eid);
            $st->execute();
            $edit_book = $st->get_result()->fetch_assoc();
            $st->close();
        }
    }
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Add Book — Library</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root{
  --blue:#007BFF;
  --green:#22c55e;
  --red:#dc3545;
  --white:#fff;
  --card-bg:rgba(255,255,255,0.12);
  --glass-border:rgba(255,255,255,0.18);
  --slate:#0f172a;
  --muted:#6b7280;
}
*{box-sizing:border-box}
body{
  margin:0;
  font-family:'Poppins',sans-serif;
  background:url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;
  background-size:cover;
  color:#111;
  min-height:100vh;
  display:flex;
  flex-direction:column;
}
header {
  background:rgba(0,123,255,0.85);
  color:var(--white);
  text-align:center;
  padding:18px;
  font-size:1.5rem;
  font-weight:600;
  box-shadow:0 4px 20px rgba(0,0,0,0.4);
  border-bottom:1px solid var(--glass-border);
  position:relative;
}
.back-btn {
    position:absolute;
    left:15px;
    top:18px;
    background:rgba(255,255,255,0.15);
    color:#fff;
    padding:6px 10px;
    border-radius:6px;
    text-decoration:none;         /* <-- remove underline */
    font-weight:500;
    font-size:0.9rem;
    border:1px solid rgba(255,255,255,0.3);
    transition:0.3s;
    display:inline-flex;         /* ensures it behaves like a button */
    align-items:center;
    gap:6px;
}
.back-btn:hover { background:#fff; color:#007BFF; }

/* BUTTON-LIKE LINKS */
.btn{
  padding:9px 14px;
  border-radius:999px;
  background:var(--blue);
  color:#fff;
  border:none;
  cursor:pointer;
  font-weight:600;
  font-size:.85rem;
  display:inline-flex;         /* anchor acts like a button */
  align-items:center;
  gap:4px;
  text-decoration:none !important; /* <-- remove underline for buttons */
}
.quick-actions .btn{ border-radius:8px; padding:8px 12px; }

/* ensure ghost / danger also have no underline */
.btn.ghost, .btn.btn-danger {
  text-decoration:none !important;
}

/* remove underline for quick action anchors explicitly */
.quick-actions a {
  text-decoration: none !important;
  display:inline-flex;
  align-items:center;
  gap:6px;
  color:inherit;
}

/* rest of your styles unchanged */
.btn.ghost{ background:#fff; border:1px solid #e5e7eb; color:#111827; }
.btn.btn-danger{ background:var(--red); }
.container{
  width:92%;
  max-width:1180px;
  margin:26px auto;
  background:var(--card-bg);
  backdrop-filter:blur(12px);
  padding:22px 22px 28px;
  border-radius:18px;
  border:1px solid var(--glass-border);
  box-shadow:0 24px 70px rgba(15,23,42,0.55);
  flex:1;
}
.h2{ font-size:1.4rem; color:#020617; margin:0 0 12px 0; }
.card{ background:rgba(255,255,255,0.96); padding:16px 16px 18px; border-radius:14px; box-shadow:0 10px 30px rgba(15,23,42,0.08); }
.form-row{ display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:10px; }
@media(max-width:780px){ .form-row{grid-template-columns:1fr} }
.input, textarea, select{ width:100%; padding:8px 9px; border-radius:8px; border:1px solid #e5e7eb; font-size:.86rem; }
.table-wrap{ margin-top:14px; border-radius:16px; overflow:hidden; border:1px solid #e0ecff; background:rgba(255,255,255,0.96); box-shadow:0 16px 40px rgba(15,23,42,0.09); }
.table-scroll{ max-height:480px; overflow:auto; }
.table{ width:100%; min-width:900px; border-collapse:collapse; }
.table thead th, .table tbody td{ padding:9px 10px; font-size:.8rem; }
.table thead th{ position:sticky; top:0; z-index:2; background:linear-gradient(90deg,#0f172a,#1d4ed8); color:#e5e7eb; text-align:left; text-transform:uppercase; letter-spacing:.08em; font-size:.72rem; }
.table tbody tr:nth-child(even){ background:#f9fafb; }
.table tbody tr:nth-child(odd){ background:#ffffff; }
.table tbody tr:hover{ background:#eef2ff; }
.col-id{ font-weight:600; color:#4b5563; white-space:nowrap; }
.col-cover{ width:70px; }
.book-cover{ width:40px; height:52px; border-radius:6px; object-fit:cover; border:1px solid #e5e7eb; display:block; }
.cover-placeholder{ width:40px; height:52px; border-radius:6px; border:1px dashed #cbd5f5; font-size:.65rem; color:#9ca3af; display:flex; align-items:center; justify-content:center; }
.col-title{ min-width:200px; }
.book-title{ font-weight:600; font-size:.9rem; color:#020617; }
.book-author{ font-size:.78rem; color:var(--muted); }
.info-link{ font-size:.75rem; text-decoration:none; color:#1d4ed8; }
.info-link:hover{text-decoration:underline}
.col-subject .subject-pill{ display:inline-flex; padding:2px 8px; border-radius:999px; border:1px solid #d1d5db; font-size:.68rem; color:#374151; margin-bottom:2px; }
.subject-name{ font-size:.78rem; color:#111827; }
.col-meta .badge{ display:inline-flex; padding:2px 7px; border-radius:999px; background:#e0f2fe; font-size:.68rem; margin-right:4px; margin-bottom:3px; }
.col-meta .badge-soft{ background:#f3e8ff; }
.pill{ display:inline-flex; align-items:center; padding:2px 9px; border-radius:999px; font-size:.7rem; font-weight:500; }
.pill-green{ background:#dcfce7; color:#166534; }
.pill-gray{ background:#e5e7eb; color:#374151; }
.col-created{ font-size:.76rem; color:#4b5563; }
.created-date{ display:block; }
.created-time{ display:block; font-size:.7rem; color:#9ca3af; }
.actions{ white-space:nowrap; }
.actions .btn{ padding:6px 10px; font-size:.75rem; }
.flash{ padding:10px 12px; border-radius:999px; margin-bottom:12px; font-size:.8rem; display:inline-flex; align-items:center; gap:8px; }
.flash.ok{ background:#ecfdf5; color:#166534; }
.flash.err{ background:#fef2f2; color:#b91c1c; }
small.info{ color:#6b7280; display:block; margin-top:4px; font-size:.75rem; }
.footer{ background:rgba(0,123,255,0.85); color:var(--white); padding:18px; text-align:center; font-size:1rem; }
.fade-out{ transition:opacity 0.5s, transform 0.5s; }
.small{ font-size:.8rem; color:#6b7280; }
.quick-actions{ display:flex; gap:8px; align-items:center; margin-bottom:12px; flex-wrap:wrap; }
.quick-actions .btn{ border-radius:8px; padding:8px 12px; }
</style>
</head>
<body>
<header>
  <a class="back-btn" href="../<?php echo $role==='admin' ? 'admin' : 'hod'; ?>/dashboard.php">← Back</a>
  Library — Manage Books
</header>

<div class="container">
  <?php if ($flash_ok): ?>
    <div class="flash ok fade-out" id="flashMsg">✔ <?php echo h($flash_ok); ?></div>
  <?php endif; ?>
  <?php if ($flash_err): ?>
    <div class="flash err fade-out" id="flashMsg">⚠ <?php echo h($flash_err); ?></div>
  <?php endif; ?>

  <!-- Quick actions: visible only to HOD / Admin -->
  <div class="quick-actions">
    <a class="btn" href="issue_book.php">📚 Issue Book</a>
    <a class="btn" href="return_book.php">↩️ Return Book</a>
    <a class="btn" href="history.php">📄 View History</a>
  </div>

  <div class="card">
    <h3 class="h2">Add New Book</h3>
    <form method="post" action="add_book.php">
      <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
      <input type="hidden" name="action" value="add">
      <div class="form-row">
        <div>
          <label>Subject ID (enter numeric ID)</label>
          <input class="input" type="number" name="subject_id" placeholder="e.g. 3" required>
          <small class="info">Note: Enter subject ID (not select). Use subjects table to find ID.</small>
        </div>
        <div>
          <label>Title</label>
          <input class="input" type="text" name="title" required>
        </div>
      </div>

      <div class="form-row">
        <div>
          <label>Author</label>
          <input class="input" type="text" name="author">
        </div>
        <div>
          <label>Year</label>
          <input class="input" type="number" name="year" min="0" max="<?php echo date('Y'); ?>">
        </div>
      </div>

      <div class="form-row">
        <div>
          <label>Semester</label>
          <input class="input" type="number" name="sem">
        </div>
        <div>
          <label>Image URL</label>
          <input class="input" type="text" name="image_url" placeholder="Optional full URL to image">
        </div>
      </div>

      <div class="form-row">
        <div style="grid-column:1/3">
          <label>Info URL</label>
          <input class="input" type="text" name="info_url" placeholder="Optional: external page">
        </div>
      </div>

      <div style="display:flex;align-items:center;gap:12px;margin-top:10px">
        <label><input type="checkbox" name="visible_to_parents" value="1"> Visible to Parents</label>
        <div style="margin-left:auto">
          <button class="btn" type="submit">＋ Add Book</button>
        </div>
      </div>
    </form>
  </div>

  <div style="height:18px"></div>

  <div class="card">
    <h3 class="h2">Existing Books</h3>
    <?php if (empty($books)): ?>
      <div class="small">No books found.</div>
    <?php else: ?>
      <div class="table-wrap">
        <div class="table-scroll">
          <table class="table">
            <thead>
              <tr>
                <th>#</th>
                <th>Cover</th>
                <th>Title &amp; Author</th>
                <th>Subject</th>
                <th>Year / Sem</th>
                <th>Parents</th>
                <th>Created</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($books as $b): ?>
                <tr>
                  <td class="col-id">#<?php echo (int)$b['id']; ?></td>
                  <td class="col-cover">
                    <?php if (!empty($b['image_url'])): ?>
                      <img class="book-cover" src="<?php echo h($b['image_url']); ?>" alt="Cover">
                    <?php else: ?>
                      <div class="cover-placeholder">No<br>Img</div>
                    <?php endif; ?>
                  </td>
                  <td class="col-title">
                    <div class="book-title"><?php echo h($b['title']); ?></div>
                    <?php if (trim($b['author']) !== ''): ?>
                      <div class="book-author">by <?php echo h($b['author']); ?></div>
                    <?php endif; ?>
                    <?php if (trim($b['info_url']) !== ''): ?>
                      <a class="info-link" href="<?php echo h($b['info_url']); ?>" target="_blank" rel="noopener">More info ↗</a>
                    <?php endif; ?>
                  </td>
                  <td class="col-subject">
                    <div class="subject-pill">ID <?php echo (int)$b['subject_id']; ?></div>
                    <?php if ($b['subject_name']!==''): ?>
                      <div class="subject-name"><?php echo h($b['subject_name']); ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="col-meta">
                    <?php if (!empty($b['year'])): ?>
                      <span class="badge">Year <?php echo h($b['year']); ?></span>
                    <?php endif; ?>
                    <?php if (!empty($b['sem'])): ?>
                      <span class="badge badge-soft">Sem <?php echo h($b['sem']); ?></span>
                    <?php endif; ?>
                  </td>
                  <td class="col-visible">
                    <?php if ((int)$b['visible_to_parents']): ?>
                      <span class="pill pill-green">Visible</span>
                    <?php else: ?>
                      <span class="pill pill-gray">Hidden</span>
                    <?php endif; ?>
                  </td>
                  <td class="col-created">
                    <?php if (!empty($b['created_at'])): ?>
                      <span class="created-date"><?php echo date('d M Y', strtotime($b['created_at'])); ?></span>
                      <span class="created-time"><?php echo date('h:i A', strtotime($b['created_at'])); ?></span>
                    <?php endif; ?>
                  </td>
                  <td class="actions">
                    <a class="btn ghost" href="add_book.php?edit=<?php echo (int)$b['id']; ?>">Edit</a>
                    <a class="btn btn-danger" href="add_book.php?delete=<?php echo (int)$b['id']; ?>" onclick="return confirm('Delete this book?');">Delete</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($edit_book): ?>
    <div style="height:18px"></div>
    <div class="card">
      <h3 class="h2">Edit Book ID <?php echo (int)$edit_book['id']; ?></h3>
      <form method="post" action="add_book.php">
        <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="book_id" value="<?php echo (int)$edit_book['id']; ?>">
        <div class="form-row">
          <div>
            <label>Subject ID</label>
            <input class="input" type="number" name="subject_id" value="<?php echo (int)$edit_book['subject_id']; ?>" required>
            <small class="info">Enter numeric subject id (if subject ID doesn't exist, save will fail).</small>
          </div>
          <div>
            <label>Title</label>
            <input class="input" type="text" name="title" value="<?php echo h($edit_book['title']); ?>" required>
          </div>
        </div>

        <div class="form-row">
          <div>
            <label>Author</label>
            <input class="input" type="text" name="author" value="<?php echo h($edit_book['author']); ?>">
          </div>
          <div>
            <label>Year</label>
            <input class="input" type="number" name="year" value="<?php echo h($edit_book['year']); ?>">
          </div>
        </div>

        <div class="form-row">
          <div>
            <label>Semester</label>
            <input class="input" type="number" name="sem" value="<?php echo h($edit_book['sem']); ?>">
          </div>
          <div>
            <label>Image URL</label>
            <input class="input" type="text" name="image_url" value="<?php echo h($edit_book['image_url']); ?>">
          </div>
        </div>

        <div class="form-row">
          <div style="grid-column:1/3">
            <label>Info URL</label>
            <input class="input" type="text" name="info_url" value="<?php echo h($edit_book['info_url']); ?>">
          </div>
        </div>

        <div style="display:flex;align-items:center;gap:12px;margin-top:10px">
          <label>
            <input type="checkbox" name="visible_to_parents" value="1" <?php echo ($edit_book['visible_to_parents'] ? 'checked' : ''); ?>>
            Visible to Parents
          </label>
          <div style="margin-left:auto">
            <button class="btn" type="submit">Save Changes</button>
            <a class="btn ghost" href="add_book.php">Cancel</a>
          </div>
        </div>
      </form>
    </div>
  <?php endif; ?>

</div>

<footer class="footer">© <?php echo date('Y'); ?> Student Management System</footer>

<script>
// flash auto-dismiss
const f = document.getElementById('flashMsg');
if (f) {
  setTimeout(()=> {
    f.style.opacity = '0';
    f.style.transform = 'translateY(-8px)';
    setTimeout(()=> f.remove(), 600);
  }, 5000);
}
</script>
</body>
</html>
