<?php
session_start();
require_once "../config/db.php";

// ---- ACCESS CONTROL ----
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

// ---- DELETE SUBJECT ----
if (isset($_GET['delete_id'])) {
    $delete_id = intval($_GET['delete_id']);

    $conn->query("DELETE FROM marks WHERE subject_id = $delete_id");
    $conn->query("DELETE FROM subject_books WHERE subject_id = $delete_id");
    $conn->query("DELETE FROM performance_analytics WHERE subject_id = $delete_id");

    $stmt = $conn->prepare("DELETE FROM subjects WHERE id = ?");
    $stmt->bind_param("i", $delete_id);

    if ($stmt->execute()) {
        echo "<script>alert('✅ Subject deleted successfully!'); window.location='manage_subjects.php';</script>";
    } else {
        echo "<script>alert('❌ Error: " . addslashes($stmt->error) . "');</script>";
    }
    exit();
}

// ---- FILTER BY TEACHER (optional) ----
$filter_teacher_id = isset($_GET['teacher_id']) && intval($_GET['teacher_id']) > 0 
                    ? intval($_GET['teacher_id']) : null;

$where_clause = $filter_teacher_id ? " WHERE sub.subject_teacher_id = ?" : "";

// ---- FETCH SUBJECTS WITH CLASS + TEACHER ----
$query = "
SELECT sub.id, sub.name AS subject_name, sub.code, sub.year, sub.semester,
       u.name AS teacher_name, c.class_name
FROM subjects sub
LEFT JOIN users u ON sub.subject_teacher_id = u.id
LEFT JOIN classes c ON sub.class_id = c.id
$where_clause
ORDER BY sub.id DESC
";

if ($filter_teacher_id) {
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $filter_teacher_id);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($query);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Manage Subjects - Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<style>
:root {
  --blue: #007BFF;
  --blue-dark: #0056b3;
  --white: #ffffff;
  --card-bg: rgba(255,255,255,0.15);
  --glass-border: rgba(255,255,255,0.3);
}

body {
    margin: 0;
    padding: 0;
    font-family: 'Poppins', sans-serif;
    background: url('https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1920&q=80') no-repeat center center fixed;
    background-size: cover;
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    color: #fff;
}

header {
    background: rgba(0, 123, 255, 0.85);
    color: var(--white);
    text-align: center;
    padding: 25px;
    font-size: 2rem;
    font-weight: 600;
    letter-spacing: 1px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.4);
    backdrop-filter: blur(8px);
    border-bottom: 1px solid var(--glass-border);
}

.main-wrapper {
    flex: 1;
    display: flex;
    justify-content: center;
    align-items: flex-start;
    padding: 40px 0;
}

.container {
    background: var(--card-bg);
    backdrop-filter: blur(12px);
    border-radius: 20px;
    padding: 40px 50px;
    width: 90%;
    max-width: 1000px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.3);
    border: 1px solid var(--glass-border);
    animation: fadeIn 1s ease-in-out;
}

@keyframes fadeIn {
  from {opacity: 0; transform: translateY(15px);}
  to {opacity: 1; transform: translateY(0);}
}

h2 {
    text-align: center;
    margin-bottom: 25px;
    color: var(--blue);
    font-weight: 700;
    text-shadow: 0 0 10px rgba(0,123,255,0.6);
}

table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 20px;
    background: rgba(255,255,255,0.08);
    border-radius: 10px;
    overflow: hidden;
    color: #fff;
    box-shadow: 0 0 15px rgba(0,0,0,0.3);
}

table th, table td {
    border: 1px solid rgba(255,255,255,0.2);
    padding: 14px;
    text-align: center;
    transition: 0.3s;
}

table th {
    background: rgba(0, 123, 255, 0.7);
    font-weight: 600;
    letter-spacing: 0.5px;
}

table tr:hover td {
    background: rgba(255,255,255,0.15);
}

.add-btn {
    display: block;
    width: 240px;
    margin: 0 auto 25px auto;
    padding: 14px;
    text-align: center;
    background: linear-gradient(45deg, var(--blue), var(--blue-dark));
    color: var(--white);
    text-decoration: none;
    border-radius: 10px;
    font-weight: 600;
    letter-spacing: 0.5px;
    transition: all 0.3s ease;
    box-shadow: 0 0 15px rgba(0,123,255,0.5);
}

.add-btn:hover {
    background: linear-gradient(45deg, var(--blue-dark), var(--blue));
    transform: scale(1.05);
    box-shadow: 0 0 25px rgba(0,123,255,0.8);
}

.action-cell {
    display: flex;
    justify-content: center;
    gap: 10px;
}

.action-btn {
    padding: 7px 12px;
    border-radius: 6px;
    text-decoration: none;
    color: var(--white);
    font-weight: 500;
    transition: 0.3s;
    display: inline-block;
}

.edit-btn { background: #28a745; }
.edit-btn:hover { background: #1e7e34; transform: scale(1.1); }

.delete-btn { background: #dc3545; }
.delete-btn:hover { background: #b02a37; transform: scale(1.1); }

footer {
    background: rgba(0, 123, 255, 0.85);
    color: var(--white);
    text-align: center;
    padding: 18px;
    font-size: 1rem;
    box-shadow: 0 -4px 15px rgba(0,0,0,0.3);
    border-top: 1px solid var(--glass-border);
}

.back-btn {
  position:absolute;
  left:15px;
  top:18px;
  background:rgba(255,255,255,0.15);
  color:#fff;
  padding:6px 10px;
  border-radius:6px;
  text-decoration:none;
  font-weight:500;
  font-size:0.9rem;
  border:1px solid rgba(255,255,255,0.3);
  transition:0.3s;
}
.back-btn:hover {
  background:#fff;
  color:#007BFF;
}
    </style>
</head>
<body>

<header>
  <a href="dashboard.php" class="back-btn">← Back</a> Admin Manage Subjects
</header>

<div class="main-wrapper">
<div class="container">
    <h2>Subjects</h2>
    <a href="add_subject.php" class="add-btn">➕ Add New Subject</a>

    <table>
        <tr>
            <th>ID</th>
            <th>Subject Name</th>
            <th>Code</th>
            <th>Year</th>
            <th>Semester</th>
            <th>Teacher Name</th>
            <th>Class Name</th>
            <th>Actions</th>
        </tr>

        <?php
        if ($result && $result->num_rows > 0) {
            while ($subject = $result->fetch_assoc()) { ?>
                <tr>
                    <td><?= $subject['id'] ?></td>
                    <td><?= htmlspecialchars($subject['subject_name']) ?></td>
                    <td><?= htmlspecialchars($subject['code']) ?></td>
                    <td><?= $subject['year'] ?></td>
                    <td><?= $subject['semester'] ?></td>
                    <td><?= htmlspecialchars($subject['teacher_name'] ?: '—') ?></td>
                    <td><?= htmlspecialchars($subject['class_name'] ?: '—') ?></td>
                    <td>
                        <div class="action-cell">
                            <a class="action-btn edit-btn" href="edit_subject.php?id=<?= $subject['id'] ?>">Edit</a>
                            <a class="action-btn delete-btn"
                               href="manage_subjects.php?delete_id=<?= $subject['id'] ?>"
                               onclick="return confirm('Delete this subject?');">Delete</a>
                        </div>
                    </td>
                </tr>
        <?php } } else {
            echo '<tr><td colspan="8">No subjects found.</td></tr>';
        } ?>
    </table>

</div>
</div>
<footer>&copy; <?php echo date('Y'); ?> Student Management System</footer>
</body>
</html>

               