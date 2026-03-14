<?php
// teacher/subject_books.php
session_start();
require_once "../config/db.php";

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'teacher') {
    header("Location: ../index.php");
    exit();
}
if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Database connection not initialized.");
}
$conn->set_charset('utf8mb4');

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$flash = '';
$flash_type = 'error';

// Helper for friendly DB messages
function db_error_message($ex) {
    $msg = $ex->getMessage();
    if (stripos($msg, 'foreign key constraint') !== false || stripos($msg, 'Cannot add or update a child row') !== false) {
        return "Save failed: related Subject not found. Please enter a valid Subject ID.";
    }
    return "Database error: " . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8');
}

// ADD BOOK (manual subject_id input)
if (isset($_POST['add_book'])) {
    $subject_id = isset($_POST['subject_id']) ? intval($_POST['subject_id']) : 0;
    $title = trim($_POST['title'] ?? '');
    $author = trim($_POST['author'] ?? '');
    $year = (isset($_POST['year']) && $_POST['year'] !== '') ? intval($_POST['year']) : 0;
    $sem  = (isset($_POST['sem']) && $_POST['sem'] !== '') ? intval($_POST['sem']) : 0;
    $image_url = trim($_POST['image_url'] ?? '');
    $info_url  = trim($_POST['info_url'] ?? '');
    $visible_to_parents = isset($_POST['visible_to_parents']) ? 1 : 0;

    // validation
    if ($subject_id <= 0) {
        $flash = "Please enter a valid Subject ID (numeric).";
    } elseif ($title === '') {
        $flash = "Please provide a title.";
    } else {
        // check subject exists
        $ps = $conn->prepare("SELECT id, name FROM subjects WHERE id = ? LIMIT 1");
        if (!$ps) {
            $flash = db_error_message(new Exception($conn->error));
        } else {
            $ps->bind_param('i', $subject_id);
            $ps->execute();
            $sub = $ps->get_result()->fetch_assoc();
            $ps->close();
            if (!$sub) {
                $flash = "Subject ID {$subject_id} not found. Please enter an existing Subject ID.";
            } else {
                // duplicate check (subject_id + title + year + sem)
                $chk = $conn->prepare("SELECT id FROM subject_books WHERE subject_id = ? AND title = ? AND year = ? AND sem = ? LIMIT 1");
                if (!$chk) {
                    $flash = db_error_message(new Exception($conn->error));
                } else {
                    $chk->bind_param('isii', $subject_id, $title, $year, $sem);
                    $chk->execute();
                    $chk->store_result();
                    if ($chk->num_rows > 0) {
                        $flash = "A book with the same Subject ID, Title, Year and Semester already exists. Duplicate not allowed.";
                        $chk->close();
                    } else {
                        $chk->close();
                        try {
                            $ins = $conn->prepare("INSERT INTO subject_books (subject_id, title, author, year, sem, image_url, info_url, visible_to_parents, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                            if (!$ins) throw new Exception($conn->error);
                            // types: i s s i i s s i
                            if (!$ins->bind_param('issiissi', $subject_id, $title, $author, $year, $sem, $image_url, $info_url, $visible_to_parents)) {
                                throw new Exception($ins->error ?: 'bind failed');
                            }
                            if (!$ins->execute()) throw new Exception($ins->error);
                            $ins->close();
                            $flash = "Book added successfully.";
                            $flash_type = 'success';
                        } catch (Exception $ex) {
                            $flash = db_error_message($ex);
                            $flash_type = 'error';
                        }
                    }
                }
            }
        }
    }
}

// DELETE
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    if ($id > 0) {
        try {
            $d = $conn->prepare("DELETE FROM subject_books WHERE id = ?");
            if (!$d) throw new Exception($conn->error);
            $d->bind_param('i', $id);
            $d->execute();
            $d->close();
            header("Location: subject_books.php");
            exit();
        } catch (Exception $ex) {
            $flash = db_error_message($ex);
            $flash_type = 'error';
        }
    } else {
        header("Location: subject_books.php");
        exit();
    }
}

// EDIT
if (isset($_POST['edit_book'])) {
    $id = intval($_POST['book_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $author = trim($_POST['author'] ?? '');
    $year = (isset($_POST['year']) && $_POST['year'] !== '') ? intval($_POST['year']) : 0;
    $sem  = (isset($_POST['sem']) && $_POST['sem'] !== '') ? intval($_POST['sem']) : 0;
    $image_url = trim($_POST['image_url'] ?? '');
    $info_url  = trim($_POST['info_url'] ?? '');
    $visible_to_parents = isset($_POST['visible_to_parents']) ? 1 : 0;

    if ($id <= 0) {
        $flash = "Invalid book id.";
    } elseif ($title === '') {
        $flash = "Please provide a title.";
    } else {
        try {
            // find subject_id for this book to check duplicate within same subject
            $ps = $conn->prepare("SELECT subject_id FROM subject_books WHERE id = ? LIMIT 1");
            if (!$ps) throw new Exception($conn->error);
            $ps->bind_param('i', $id);
            $ps->execute();
            $prow = $ps->get_result()->fetch_assoc();
            $ps->close();
            if (!$prow) throw new Exception("Book not found.");
            $subject_id_for_book = (int)$prow['subject_id'];

            // duplicate check excluding current id
            $chk = $conn->prepare("SELECT id FROM subject_books WHERE subject_id = ? AND title = ? AND year = ? AND sem = ? AND id != ? LIMIT 1");
            if (!$chk) throw new Exception($conn->error);
            $chk->bind_param('isiii', $subject_id_for_book, $title, $year, $sem, $id);
            $chk->execute();
            $chk->store_result();
            if ($chk->num_rows > 0) {
                $flash = "Another book with same Subject ID, Title, Year and Semester exists. Duplicate not allowed.";
                $chk->close();
            } else {
                $chk->close();
                $up = $conn->prepare("UPDATE subject_books SET title=?, author=?, year=?, sem=?, image_url=?, info_url=?, visible_to_parents=? WHERE id=?");
                if (!$up) throw new Exception($conn->error);
                if (!$up->bind_param('ssiissii', $title, $author, $year, $sem, $image_url, $info_url, $visible_to_parents, $id)) {
                    throw new Exception($up->error ?: 'bind failed');
                }
                if (!$up->execute()) throw new Exception($up->error);
                $up->close();
                $flash = "Book updated.";
                $flash_type = 'success';
                header("Location: subject_books.php");
                exit();
            }
        } catch (Exception $ex) {
            $flash = db_error_message($ex);
            $flash_type = 'error';
        }
    }
}

// fetch books list
$books = [];
$books_stmt = $conn->prepare("SELECT id, subject_id, title, author, year, sem, image_url, info_url, visible_to_parents, created_at FROM subject_books ORDER BY sem ASC, year DESC");
if ($books_stmt) {
    $books_stmt->execute();
    $res = $books_stmt->get_result();
    while ($r = $res->fetch_assoc()) $books[] = $r;
    $books_stmt->close();
} else {
    $res = $conn->query("SELECT id, subject_id, title, author, year, sem, image_url, info_url, visible_to_parents, created_at FROM subject_books ORDER BY sem ASC, year DESC");
    if ($res) while ($r = $res->fetch_assoc()) $books[] = $r;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Subject Books | Teacher Panel</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root { --blue:#007BFF; --green:#28a745; --white:#fff; --card-bg:rgba(255,255,255,0.15); --glass-border:rgba(255,255,255,0.3);}
body{margin:0;font-family:'Poppins',sans-serif;background:url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;background-size:cover;color:#fff;min-height:100vh;display:flex;flex-direction:column;}
header{background:rgba(0,123,255,0.85);color:var(--white);text-align:center;padding:25px;font-size:2rem;font-weight:600;letter-spacing:1px;box-shadow:0 4px 20px rgba(0,0,0,0.4);border-bottom:1px solid var(--glass-border);}
.main-wrapper{flex:1;display:flex;justify-content:center;padding:40px 0;}
.container{background:var(--card-bg);backdrop-filter:blur(12px);border-radius:20px;padding:40px 50px;width:95%;max-width:1200px;box-shadow:0 10px 30px rgba(0,0,0,0.3);border:1px solid var(--glass-border);}
h2{text-align:center;margin-bottom:25px;color:var(--blue);font-weight:700;text-shadow:0 0 10px rgba(0,123,255,0.6);}
.book-grid{display:grid;grid-template-columns:repeat(auto-fit, minmax(250px,1fr));gap:20px;}
.book-card{background:rgba(255,255,255,0.1);border-radius:15px;overflow:hidden;transition:0.3s;border:1px solid var(--glass-border);}
.book-card:hover{transform:translateY(-5px);}
.book-card img{width:100%;height:180px;object-fit:cover;cursor:pointer;}
.book-info{padding:15px;}
.book-info h3{margin:0 0 5px;color:var(--white);}
.book-info p{margin:4px 0;font-size:14px;color:#fff;}
.action-buttons{display:flex;justify-content:space-between;padding:10px 15px 15px 15px;}
.action-buttons button,.action-buttons a{border:none;border-radius:6px;padding:6px 12px;font-weight:600;cursor:pointer;text-decoration:none;font-size:13px;}
.action-buttons .edit-btn{background:var(--green);color:#fff;}
.action-buttons .delete-btn{background:#dc3545;color:#fff;}
.action-buttons button:hover,.action-buttons a:hover{opacity:0.85;}
button.add-btn{background:var(--blue);color:#fff;border:none;padding:10px 18px;border-radius:8px;font-weight:600;cursor:pointer;margin-bottom:20px;}
button.add-btn:hover{background:#0056b3;}
footer{background:rgba(0,123,255,0.85);color:#fff;text-align:center;padding:18px;font-size:1rem;border-top:1px solid var(--glass-border);margin-top:auto;}
.back-btn{position:absolute;left:15px;top:18px;background:rgba(255,255,255,0.15);color:#fff;padding:6px 10px;border-radius:6px;text-decoration:none;font-weight:500;font-size:0.9rem;border:1px solid rgba(255,255,255,0.3);transition:0.3s;}
.back-btn:hover{background:#fff;color:#007BFF;}
.modal{display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.7);justify-content:center;align-items:center;}
.modal-content{background:var(--card-bg);backdrop-filter:blur(12px);padding:30px;border-radius:20px;width:420px;position:relative;}
.modal-content h3{color:var(--blue);text-align:center;margin-bottom:20px;}
.close-modal{position:absolute;top:10px;right:10px;font-size:1.5rem;color:#fff;cursor:pointer;}
form input, form select{width:100%;padding:8px;margin:6px 0;border-radius:6px;border:none;}
label{color:#fff;}
.flash { padding:10px;border-radius:8px;margin-bottom:12px;color:#fff;font-weight:600; opacity:1; transition: opacity 0.5s, transform 0.5s; }
.flash.error{ background: rgba(220,53,69,0.9); }
.flash.success{ background: rgba(40,167,69,0.9); transform-origin: top; }
.small{color:#ddd;font-size:0.9rem}
</style>
</head>
<body>

<header><a href="dashboard.php" class="back-btn">← Back</a>Subject Books</header>

<div class="main-wrapper">
  <div class="container">
    <h2>All Subject Books</h2>

    <?php if (!empty($flash)): ?>
      <div id="flashBox" class="flash <?= $flash_type === 'success' ? 'success' : 'error' ?>"><?= h($flash) ?></div>
    <?php else: ?>
      <div id="flashBox" style="display:none;"></div>
    <?php endif; ?>

    <div style="text-align:center;margin-bottom:12px">
      <button class="add-btn" onclick="openAddModal()">+ Add Book</button>
    </div>

    <div class="book-grid">
        <?php if (empty($books)): ?>
            <div style="color:#fff;padding:20px">No books found.</div>
        <?php else: foreach($books as $row): ?>
        <div class="book-card">
            <a href="<?= h($row['info_url']) ?>" target="_blank">
              <img src="<?= h($row['image_url']) ?: 'https://via.placeholder.com/400x250?text=No+Image' ?>" alt="<?= h($row['title']) ?>">
            </a>
            <div class="book-info">
                <h3><?= h($row['title']) ?></h3>
                <p><strong>Author:</strong> <?= h($row['author']) ?></p>
                <p><strong>Year:</strong> <?= h($row['year']) ?> | <strong>Sem:</strong> <?= h($row['sem']) ?></p>
                <p><strong>Subject ID:</strong> <?= (int)$row['subject_id'] ?></p>
                <p><?= $row['visible_to_parents'] ? '👪 Visible to Parents' : '🔒 Teachers Only' ?></p>
                <p class="small">Created: <?= h($row['created_at']) ?></p>
            </div>
            <div class="action-buttons">
                <button class="edit-btn" onclick='openEditModal(<?= json_encode($row, JSON_HEX_APOS|JSON_HEX_QUOT) ?>)'>✏️ Edit</button>
                <a href="?delete=<?= (int)$row['id'] ?>" class="delete-btn" onclick="return confirm('Delete this book?')">🗑️ Delete</a>
            </div>
        </div>
        <?php endforeach; endif; ?>
    </div>
  </div>
</div>

<!-- Add Modal (manual Subject ID input) -->
<div id="addModal" class="modal">
  <div class="modal-content">
    <span class="close-modal" onclick="closeAddModal()">&times;</span>
    <h3>Add New Book</h3>
    <form method="POST">
      <label>Subject ID (enter numeric ID)</label>
      <input type="number" name="subject_id" placeholder="Subject ID" required>

      <input type="text" name="title" placeholder="Title" required>
      <input type="text" name="author" placeholder="Author" required>
      <input type="number" name="year" placeholder="Year">
      <input type="number" name="sem" placeholder="Semester">
      <input type="text" name="image_url" placeholder="Image URL">
      <input type="text" name="info_url" placeholder="Info URL">
      <label style="color:#fff;"><input type="checkbox" name="visible_to_parents"> Visible to Parents</label>
      <button type="submit" name="add_book" class="add-btn" style="width:100%; margin-top:10px;">Add Book</button>
    </form>
    <div class="small">Tip: enter a Subject ID that already exists in the Subjects table. If you don't know the ID, check Subjects section in admin panel.</div>
  </div>
</div>

<!-- Edit Modal -->
<div id="editModal" class="modal">
  <div class="modal-content">
    <span class="close-modal" onclick="closeEditModal()">&times;</span>
    <h3>Edit Book</h3>
    <form method="POST">
      <input type="hidden" name="book_id" id="edit_id">
      <input type="text" name="title" id="edit_title" placeholder="Title" required>
      <input type="text" name="author" id="edit_author" placeholder="Author" required>
      <input type="number" name="year" id="edit_year" placeholder="Year">
      <input type="number" name="sem" id="edit_sem" placeholder="Semester">
      <input type="text" name="image_url" id="edit_image" placeholder="Image URL">
      <input type="text" name="info_url" id="edit_info" placeholder="Info URL">
      <label style="color:#fff;"><input type="checkbox" name="visible_to_parents" id="edit_visible"> Visible to Parents</label>
      <button type="submit" name="edit_book" class="add-btn" style="width:100%; margin-top:10px;">Update Book</button>
    </form>
  </div>
</div>

<footer>&copy; <?= date('Y'); ?> Student Management System</footer>

<script>
function openAddModal(){ document.getElementById('addModal').style.display='flex'; }
function closeAddModal(){ document.getElementById('addModal').style.display='none'; }

function openEditModal(book){
  document.getElementById('editModal').style.display='flex';
  document.getElementById('edit_id').value = book.id;
  document.getElementById('edit_title').value = book.title;
  document.getElementById('edit_author').value = book.author;
  document.getElementById('edit_year').value = book.year;
  document.getElementById('edit_sem').value = book.sem;
  document.getElementById('edit_image').value = book.image_url;
  document.getElementById('edit_info').value = book.info_url;
  document.getElementById('edit_visible').checked = parseInt(book.visible_to_parents) === 1;
}
function closeEditModal(){ document.getElementById('editModal').style.display='none'; }

window.onclick = function(e){
  const add = document.getElementById('addModal'), edit = document.getElementById('editModal');
  if (e.target === add) closeAddModal();
  if (e.target === edit) closeEditModal();
};

// Auto hide flash after 5s
window.addEventListener('DOMContentLoaded', function(){
  const f = document.getElementById('flashBox');
  if(f && f.innerText.trim() !== '') {
    setTimeout(()=> {
      f.style.opacity = '0';
      f.style.transform = 'translateY(-8px)';
      setTimeout(()=> { if(f.parentNode) f.parentNode.removeChild(f); }, 600);
    }, 5000);
  }
});
</script>

</body>
</html>
