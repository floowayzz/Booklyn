<?php
// auth/logout.php
session_start();

// Update status user menjadi offline
if (isset($_SESSION['user_id'])) {
    require_once '../includes/config.php';
    $user_id = $_SESSION['user_id'];
    mysqli_query($conn, "UPDATE users SET status = 'offline' WHERE id = '$user_id'");
}

// Hapus semua session
session_destroy();

// Redirect ke halaman login
header('Location: login.php');
exit();
?>