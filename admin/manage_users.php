<?php
session_start();
require_once "../config/db.php";

// Access control
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

// Handle delete
if (isset($_GET['delete_id'])) {
    $delete_id = intval($_GET['delete_id']);
    $stmt = $conn->prepare("DELETE FROM users WHERE id=? AND role != 'admin'");
    $stmt->bind_param("i", $delete_id);
    $stmt->execute();
    header("Location: manage_users.php");
    exit();
}

// Fetch all users except admin
$result = $conn->query("SELECT * FROM users WHERE role != 'admin' ORDER BY id DESC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Manage Users - Admin</title>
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
    max-width: 950px;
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
    width: 220px;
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

/* Role color + hover */
.role-cell {
    color: var(--blue);
    font-weight: 600;
    text-transform: capitalize;
    transition: 0.3s;
}
.role-cell:hover {
    color: #fff;
    text-shadow: 0 0 10px var(--blue);
}

/* Action buttons */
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
  <a href="dashboard.php" class="back-btn">← Back</a> Admin Manage Users</header>

<div class="main-wrapper">
    <div class="container">
        <h2>Users</h2>
        <a href="add_user.php" class="add-btn">➕ Add New User</a>
        <table>
            <tr>
                <th>ID</th>
                <th>Name</th>
                <th>Email</th>
                <th>Role</th>
                <th>Actions</th>
            </tr>
            <?php while($user = $result->fetch_assoc()) { ?>
            <tr>
                <td><?php echo $user['id']; ?></td>
                <td><?php echo htmlspecialchars($user['name']); ?></td>
                <td><?php echo htmlspecialchars($user['email']); ?></td>
                <td class="role-cell"><?php echo ucfirst($user['role']); ?></td>
                <td>
                    <a class="action-btn edit-btn" href="edit_user.php?id=<?php echo $user['id']; ?>">Edit</a>
                    <a class="action-btn delete-btn" href="manage_users.php?delete_id=<?php echo $user['id']; ?>" onclick="return confirm('Are you sure you want to delete this user?');">Delete</a>
                </td>
            </tr>
            <?php } ?>
        </table>
    </div>
</div>

<footer>&copy; <?php echo date('Y'); ?> Student Management System</footer>

</body>
</html>
