<?php 
session_start();
require_once "../config/db.php";

// Only allow students
if(!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student'){
    header("Location: ../index.php");
    exit();
}

// Fetch all books with subject name
$books = $conn->query("
    SELECT sb.*, s.name AS subject_name 
    FROM subject_books sb 
    JOIN subjects s ON sb.subject_id = s.id 
    ORDER BY sb.sem ASC, sb.year DESC
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Subject Books | Student Panel</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root { --blue:#007BFF; --white:#fff; --card-bg:rgba(255,255,255,0.15); --glass-border:rgba(255,255,255,0.3);}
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
footer{background:rgba(0,123,255,0.85);color:#fff;text-align:center;padding:18px;font-size:1rem;border-top:1px solid var(--glass-border);margin-top:auto;}
.back-btn{position:absolute;left:15px;top:18px;background:rgba(255,255,255,0.15);color:#fff;padding:6px 10px;border-radius:6px;text-decoration:none;font-weight:500;font-size:0.9rem;border:1px solid rgba(255,255,255,0.3);transition:0.3s;}
.back-btn:hover{background:#fff;color:#007BFF;}
</style>
</head>
<body>

<header><a href="dashboard.php" class="back-btn">← Back</a>Subject Books</header>

<div class="main-wrapper">
  <div class="container">
    <h2>All Subject Books</h2>
    <div class="book-grid">
        <?php while($row = $books->fetch_assoc()): ?>
        <div class="book-card">
            <a href="<?= htmlspecialchars($row['info_url']) ?>" target="_blank">
              <img src="<?= htmlspecialchars($row['image_url']) ?>" alt="<?= htmlspecialchars($row['title']) ?>">
            </a>
            <div class="book-info">
                <h3><?= htmlspecialchars($row['title']) ?></h3>
                <p><strong>Author:</strong> <?= htmlspecialchars($row['author']) ?></p>
                <p><strong>Year:</strong> <?= $row['year'] ?> | <strong>Sem:</strong> <?= $row['sem'] ?></p>
                <p><strong>Subject:</strong> <?= htmlspecialchars($row['subject_name']) ?></p>
                <p><?= $row['visible_to_parents'] ? '👪 Visible to Parents' : '' ?></p>
            </div>
        </div>
        <?php endwhile; ?>
    </div>
  </div>
</div>

<footer>&copy; <?= date('Y'); ?> Student Management System</footer>

</body>
</html>
