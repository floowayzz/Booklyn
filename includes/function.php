<?php
// includes/functions.php
function redirect($url) {
    header("Location: $url");
    exit();
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function getUserRole() {
    return $_SESSION['role'] ?? null;
}

function requireLogin() {
    if (!isLoggedIn()) {
        redirect('../auth/login.php');
    }
}

function requireRole($allowedRoles) {
    requireLogin();
    
    if (!in_array($_SESSION['role'], (array)$allowedRoles)) {
        $_SESSION['error'] = "Akses ditolak!";
        redirect('../index.php');
    }
}

function sanitize($data) {
    global $conn;
    return mysqli_real_escape_string($conn, htmlspecialchars(strip_tags(trim($data))));
}

function generateOrderCode() {
    return 'A' . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
}

function calculateProfit($price, $cost) {
    return $price - $cost;
}

function calculateMargin($price, $cost) {
    if ($cost == 0) return 0;
    return (($price - $cost) / $cost) * 100;
}

function formatCurrency($amount) {
    return 'Rp. ' . number_format($amount, 0, ',', '.');
}
?>