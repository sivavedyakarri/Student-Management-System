<?php
function check_login() {
    session_start();
    if (!isset($_SESSION['user_id'])) {
        header("Location: index.php");
        exit();
    }
}

function get_user_role() {
    return $_SESSION['role'] ?? '';
}
?>
