<?php
// booklyn/superadmin/index.php

// 1. Pertama, require config.php untuk memulai session
require_once '../includes/config.php';

// 2. Langsung cek session - ini harus di atas semua kode lainnya
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'superadmin') {
    header("Location: ../auth/login.php");
    exit();
}

$seller_id = $_SESSION['user_id'];
$seller_name = $_SESSION['name'] ?? 'Penjual';

// ================ HANDLE UPDATE PROFILE ================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    
    // Set header JSON untuk response
    header('Content-Type: application/json');
    
    $user_id = $_SESSION['user_id'];
    $response = ['success' => false, 'message' => ''];
    
    // Ambil data dari form
    $full_name = mysqli_real_escape_string($conn, $_POST['full_name'] ?? '');
    $email = mysqli_real_escape_string($conn, $_POST['email'] ?? '');
    $phone = mysqli_real_escape_string($conn, $_POST['phone'] ?? '');
    $address = mysqli_real_escape_string($conn, $_POST['address'] ?? '');
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    
    // Validasi input
    if (empty($full_name)) {
        $response['message'] = 'Nama lengkap tidak boleh kosong';
        echo json_encode($response);
        exit();
    }
    
    if (empty($email)) {
        $response['message'] = 'Email tidak boleh kosong';
        echo json_encode($response);
        exit();
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $response['message'] = 'Format email tidak valid';
        echo json_encode($response);
        exit();
    }
    
    // Cek apakah email sudah digunakan oleh user lain
    $check_email = mysqli_query($conn, "SELECT id FROM users WHERE email = '$email' AND id != '$user_id'");
    if (mysqli_num_rows($check_email) > 0) {
        $response['message'] = 'Email sudah digunakan oleh user lain';
        echo json_encode($response);
        exit();
    }
    
    // Mulai transaksi
    mysqli_begin_transaction($conn);
    
    try {
        // Update data user tanpa password dulu
        $update_query = "UPDATE users SET 
                         full_name = '$full_name',
                         email = '$email',
                         phone = " . ($phone ? "'$phone'" : "NULL") . ",
                         address = " . ($address ? "'$address'" : "NULL") . "
                         WHERE id = '$user_id'";
        
        $result = mysqli_query($conn, $update_query);
        
        if (!$result) {
            throw new Exception('Gagal mengupdate profile: ' . mysqli_error($conn));
        }
        
        // Jika ada request ganti password
        if (!empty($new_password)) {
            // Validasi password saat ini
            if (empty($current_password)) {
                throw new Exception('Password saat ini harus diisi untuk mengganti password');
            }
            
            // Ambil password dari database
            $pass_query = mysqli_query($conn, "SELECT password FROM users WHERE id = '$user_id'");
            $user_data = mysqli_fetch_assoc($pass_query);
            
            // Verifikasi password saat ini
            if (!password_verify($current_password, $user_data['password'])) {
                throw new Exception('Password saat ini salah');
            }
            
            // Validasi panjang password baru
            if (strlen($new_password) < 6) {
                throw new Exception('Password baru minimal 6 karakter');
            }
            
            // Hash password baru
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            
            // Update password
            $update_pass = mysqli_query($conn, "UPDATE users SET password = '$hashed_password' WHERE id = '$user_id'");
            
            if (!$update_pass) {
                throw new Exception('Gagal mengupdate password: ' . mysqli_error($conn));
            }
        }
        
        // Commit transaksi
        mysqli_commit($conn);
        
        // Update session dengan nama baru
        $_SESSION['full_name'] = $full_name;
        
        $response['success'] = true;
        $response['message'] = 'Profile berhasil diperbarui';
        $response['full_name'] = $full_name;
        $response['email'] = $email;
        $response['phone'] = $phone;
        $response['address'] = $address;
        
    } catch (Exception $e) {
        mysqli_rollback($conn);
        $response['message'] = $e->getMessage();
    }
    
    echo json_encode($response);
    exit();
}

// ================ AMBIL DATA UNTUK DITAMPILKAN ================
$totalSellers = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM users WHERE role = 'seller'"))['total'];
$totalBuyers = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM users WHERE role = 'buyer'"))['total'];
$totalProducts = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM products"))['total'];
$totalCategories = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM categories"))['total'];

// Get online users
$onlineUsersResult = mysqli_query($conn, "SELECT * FROM users WHERE status = 'online' AND role IN ('seller', 'buyer') LIMIT 5");

// Get latest categories
$latestCategories = mysqli_query($conn, "SELECT * FROM categories ORDER BY created_at DESC LIMIT 5");

// Ambil data admin untuk ditampilkan di modal
$adminData = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM users WHERE id = '{$_SESSION['user_id']}'"));
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Super Admin - Booklyn</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background: #f5f7fa;
            display: flex;
            min-height: 100vh;
        }
        
        /* Sidebar Styling */
        .sidebar {
            width: 260px;
            background: linear-gradient(180deg, #2c3e50 0%, #1a2530 100%);
            color: white;
            display: flex;
            flex-direction: column;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
            position: fixed;
            height: 100vh;
            z-index: 1000;
        }
        
        .logo {
            padding: 25px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            text-align: center;
        }
        
        .logo h2 {
            color: white;
            font-size: 1.5rem;
            margin-bottom: 5px;
            font-weight: 700;
        }
        
        .logo p {
            color: #b0b7c3;
            font-size: 0.85rem;
        }
        
        .nav-menu {
            flex: 1;
            padding: 20px 0;
        }
        
        .nav-item {
            display: flex;
            align-items: center;
            padding: 15px 25px;
            color: #b0b7c3;
            text-decoration: none;
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
        }
        
        .nav-item:hover {
            background: rgba(255, 255, 255, 0.05);
            color: white;
            border-left-color: #3498db;
        }
        
        .nav-item.active {
            background: rgba(52, 152, 219, 0.1);
            color: white;
            border-left-color: #3498db;
        }
        
        .nav-item i {
            margin-right: 12px;
            font-size: 1.2rem;
            width: 24px;
            text-align: center;
        }
        
        .nav-text {
            font-size: 0.95rem;
            font-weight: 500;
        }
        
        .nav-divider {
            height: 1px;
            background: rgba(255, 255, 255, 0.1);
            margin: 15px 25px;
        }
        
        .nav-footer {
            padding: 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .user-profile {
            display: flex;
            align-items: center;
            padding-bottom: 15px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            margin-bottom: 15px;
        }
        
        .avatar {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1rem;
            margin-right: 12px;
        }
        
        .user-details h4 {
            font-size: 0.95rem;
            margin-bottom: 3px;
            color: white;
        }
        
        .user-details p {
            font-size: 0.8rem;
            color: #b0b7c3;
        }
        
        /* Main Content Styling */
        .main-content {
            flex: 1;
            margin-left: 260px;
            min-height: 100vh;
        }
        
        .top-header {
            background: white;
            padding: 20px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .page-title h1 {
            color: #2c3e50;
            font-size: 1.5rem;
            font-weight: 600;
        }
        
        .search-box {
            width: 300px;
            position: relative;
        }
        
        .search-box input {
            width: 100%;
            padding: 10px 15px 10px 40px;
            border: 1px solid #e0e6ed;
            border-radius: 8px;
            font-size: 0.9rem;
            background: #f8fafc;
            transition: all 0.3s ease;
        }
        
        .search-box input:focus {
            outline: none;
            border-color: #3498db;
            background: white;
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.1);
        }
        
        .search-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
        }
        
        .content-area {
            padding: 30px;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.1);
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-right: 20px;
        }
        
        .stat-info h3 {
            font-size: 1.8rem;
            color: #2c3e50;
            margin-bottom: 5px;
        }
        
        .stat-info p {
            color: #64748b;
            font-size: 0.9rem;
        }
        
        /* Cards */
        .card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            padding: 25px;
            margin-top: 20px;
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .card-header h3 {
            color: #2c3e50;
            font-size: 1.2rem;
            font-weight: 600;
        }
        
        .card-header a {
            color: #3498db;
            text-decoration: none;
            font-size: 0.9rem;
        }
        
        .card-header a:hover {
            text-decoration: underline;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        table thead {
            background: #f8fafc;
        }
        
        table th {
            padding: 15px;
            text-align: left;
            color: #64748b;
            font-weight: 600;
            font-size: 0.9rem;
            border-bottom: 2px solid #e2e8f0;
        }
        
        table td {
            padding: 15px;
            border-bottom: 1px solid #e2e8f0;
            color: #475569;
        }
        
        table tr:hover {
            background: #f8fafc;
        }
        
        .badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .badge-success {
            background: #d1fae5;
            color: #065f46;
        }
        
        .badge-danger {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .badge-info {
            background: #dbeafe;
            color: #1e40af;
        }
        
        .badge-warning {
            background: #fef3c7;
            color: #92400e;
        }
        
        /* Welcome Banner */
        .welcome-banner {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            border-radius: 12px;
            margin-bottom: 30px;
        }
        
        .welcome-banner h1 {
            font-size: 2rem;
            margin-bottom: 10px;
            font-weight: 700;
        }
        
        .welcome-banner p {
            font-size: 1rem;
            opacity: 0.9;
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #64748b;
        }
        
        .empty-state i {
            font-size: 3rem;
            margin-bottom: 15px;
            opacity: 0.5;
        }
        
        /* Categories Grid */
        .categories-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }
        
        .category-item {
            background: #f8fafc;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }
        
        .category-name {
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 5px;
        }
        
        .category-desc {
            font-size: 0.85rem;
            color: #64748b;
            margin-bottom: 10px;
        }
        
        .category-meta {
            font-size: 0.75rem;
            color: #94a3b8;
        }
        
        /* Two Column Layout */
        .two-column {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        @media (max-width: 1024px) {
            .two-column {
                grid-template-columns: 1fr;
            }
        }
        
        /* Responsive Design */
        @media (max-width: 768px) {
            .sidebar {
                width: 70px;
            }
            
            .nav-text, .logo p, .user-details, .logo h2 {
                display: none;
            }
            
            .logo {
                padding: 20px 10px;
            }
            
            .nav-item {
                justify-content: center;
                padding: 15px;
            }
            
            .nav-item i {
                margin-right: 0;
                font-size: 1.4rem;
            }
            
            .main-content {
                margin-left: 70px;
            }
            
            .search-box {
                width: 200px;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 480px) {
            .top-header {
                flex-direction: column;
                gap: 15px;
            }
            
            .search-box {
                width: 100%;
            }
            
            .content-area {
                padding: 15px;
            }
        }

        /* ================ MODAL PROFILE STYLING ================ */
        .modal {
            display: none;
            position: fixed;
            z-index: 9999;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            overflow: auto;
            animation: fadeIn 0.3s ease;
        }
        
        .modal-content {
            background-color: white;
            margin: 2% auto;
            padding: 0;
            border-radius: 16px;
            width: 90%;
            max-width: 900px;
            position: relative;
            animation: slideIn 0.3s ease;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        @keyframes slideIn {
            from {
                transform: translateY(-50px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        
        .modal-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px 30px;
            border-radius: 16px 16px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-header h2 {
            margin: 0;
            font-size: 1.5rem;
            font-weight: 600;
        }
        
        .modal-header h2 i {
            margin-right: 10px;
        }
        
        .close {
            color: white;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s ease;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
        }
        
        .close:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: rotate(90deg);
        }
        
        .modal-body {
            padding: 30px;
        }
        
        /* Profile Info Cards */
        .profile-info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .info-card {
            background: #f8fafc;
            padding: 20px;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            transition: all 0.3s ease;
        }
        
        .info-card:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
            transform: translateY(-2px);
        }
        
        .info-label {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px;
            color: #64748b;
            font-size: 0.9rem;
        }
        
        .info-label i {
            width: 20px;
            color: #667eea;
        }
        
        .info-value {
            font-size: 1.1rem;
            font-weight: 600;
            color: #2c3e50;
            margin-left: 30px;
        }
        
        .info-value small {
            font-weight: normal;
            color: #64748b;
            font-size: 0.85rem;
        }
        
        .badge-role {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-block;
        }
        
        /* Form Styling */
        .form-section {
            margin-top: 20px;
            border-top: 2px solid #f1f5f9;
            padding-top: 25px;
        }
        
        .form-section h3 {
            color: #2c3e50;
            margin-bottom: 20px;
            font-size: 1.1rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .form-section h3 i {
            color: #667eea;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #475569;
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .form-group label i {
            margin-right: 8px;
            color: #667eea;
        }
        
        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 0.95rem;
            transition: all 0.3s ease;
            background: white;
        }
        
        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        .form-group input.error {
            border-color: #ef4444;
            background-color: #fef2f2;
        }
        
        .form-group input.success {
            border-color: #10b981;
            background-color: #f0fdf4;
        }
        
        .form-group input:read-only {
            background-color: #f1f5f9;
            cursor: not-allowed;
        }
        
        .input-hint {
            font-size: 0.8rem;
            color: #64748b;
            margin-top: 5px;
            margin-left: 5px;
        }
        
        /* Button Styling */
        .btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 14px 30px;
            border: none;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        
        .btn i {
            font-size: 1.1rem;
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
        }
        
        .btn:disabled {
            background: linear-gradient(135deg, #94a3b8 0%, #64748b 100%);
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        .btn-secondary {
            background: white;
            color: #64748b;
            border: 2px solid #e2e8f0;
        }
        
        .btn-secondary:hover {
            background: #f8fafc;
            border-color: #667eea;
            color: #667eea;
            box-shadow: none;
        }
        
        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 2px solid #f1f5f9;
        }
        
        /* Alert Messages */
        .alert {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 25px;
            font-size: 0.95rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .alert i {
            font-size: 1.2rem;
        }
        
        .alert-success {
            background: linear-gradient(135deg, #d1fae5, #a7f3d0);
            color: #065f46;
            border: 1px solid #6ee7b7;
        }
        
        .alert-error {
            background: linear-gradient(135deg, #fee2e2, #fecaca);
            color: #991b1b;
            border: 1px solid #fca5a5;
        }
        
        /* Password Strength Meter */
        .password-strength {
            margin-top: 10px;
            height: 5px;
            background: #e2e8f0;
            border-radius: 5px;
            overflow: hidden;
        }
        
        .strength-bar {
            height: 100%;
            width: 0;
            transition: all 0.3s ease;
        }
        
        .strength-bar.weak {
            width: 33.33%;
            background: #ef4444;
        }
        
        .strength-bar.medium {
            width: 66.66%;
            background: #f59e0b;
        }
        
        .strength-bar.strong {
            width: 100%;
            background: #10b981;
        }
        
        .strength-text {
            font-size: 0.8rem;
            margin-top: 5px;
            color: #64748b;
        }
        
        /* Edit Profile Button (Seperti di Gambar) */
        .edit-profile-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: white;
            color: #2c3e50;
            padding: 8px 16px;
            border-radius: 30px;
            font-size: 0.9rem;
            font-weight: 500;
            text-decoration: none;
            transition: all 0.3s ease;
            border: 1px solid #e2e8f0;
            margin-left: 15px;
        }
        
        .edit-profile-btn i {
            color: #667eea;
        }
        
        .edit-profile-btn:hover {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }
        
        .edit-profile-btn:hover i {
            color: white;
        }
        
        /* Profile Header di Welcome Banner */
        .profile-header {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .profile-avatar-large {
            width: 70px;
            height: 70px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            font-weight: bold;
            border: 3px solid white;
        }
        
        .profile-title h1 {
            margin-bottom: 5px;
        }
        
        .profile-title p {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        /* Error message styling */
        .error-message {
            color: #ef4444;
            font-size: 0.8rem;
            margin-top: 5px;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        /* Animation */
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
        }
        
        .shake {
            animation: shake 0.3s ease;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="logo">
            <h2>Booklyn</h2>
            <p>Super Admin</p>
        </div>
        
        <nav class="nav-menu">
            <a href="index.php" class="nav-item active">
                <i class="fas fa-tachometer-alt"></i>
                <span class="nav-text">Dashboard</span>
            </a>
            
            <a href="penjual.php" class="nav-item">
                <i class="fas fa-store"></i>
                <span class="nav-text">Penjual</span>
            </a>
            
            <a href="pembeli.php" class="nav-item">
                <i class="fas fa-users"></i>
                <span class="nav-text">Pembeli</span>
            </a>
            
            <a href="categories.php" class="nav-item">
                <i class="fas fa-folder"></i>
                <span class="nav-text">Categories</span>
            </a>
            
            <a href="reports.php" class="nav-item">
                <i class="fas fa-chart-line"></i>
                <span class="nav-text">Reports</span>
            </a>
            
            <a href="help.php" class="nav-item">
                <i class="fas fa-question-circle"></i>
                <span class="nav-text">Help</span>
            </a>
        </nav>
        
        <div class="nav-footer">
            <div class="user-profile">
                <div class="avatar">
                    <?= strtoupper(substr($_SESSION['full_name'] ?? 'AD', 0, 2)) ?>
                </div>
                <div class="user-details">
                    <h4><?= htmlspecialchars($_SESSION['full_name'] ?? 'Admin') ?></h4>
                    <p>Super Admin</p>
                </div>
            </div>
            
            <a href="../auth/logout.php" class="nav-item">
                <i class="fas fa-sign-out-alt"></i>
                <span class="nav-text">Sign Out</span>
            </a>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Header -->
        <div class="top-header">
            <div class="page-title">
                <h1>Dashboard</h1>
            </div>
            
            <div class="search-box">
                <i class="fas fa-search search-icon"></i>
                <input type="text" placeholder="Search here...">
            </div>
        </div>
        
        <!-- Content Area -->
        <div class="content-area">
            <!-- Welcome Banner dengan Edit Profile Button (Sesuai Gambar) -->
            <div class="welcome-banner">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div class="profile-header">
                        <div class="profile-avatar-large">
                            <?= strtoupper(substr($_SESSION['full_name'] ?? 'AD', 0, 2)) ?>
                        </div>
                        <div class="profile-title">
                            <h1>Selamat datang, <?= htmlspecialchars($_SESSION['full_name'] ?? 'Super Admin') ?>!</h1>
                            <p>
                                <i class="fas fa-shield-alt"></i> Super Admin Booklyn
                                <!-- Tombol Edit Profile dengan Icon Pensil (Seperti di Gambar) -->
                                <a href="#" class="edit-profile-btn" id="openProfileModalBtn">
                                    <i class="fas fa-pencil-alt"></i> Edit Profile
                                </a>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Stats Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #4CAF50 0%, #2E7D32 100%);">
                        <i class="fas fa-store"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $totalSellers ?></h3>
                        <p>Total Penjual</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #2196F3 0%, #0D47A1 100%);">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $totalBuyers ?></h3>
                        <p>Total Pembeli</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #FF9800 0%, #EF6C00 100%);">
                        <i class="fas fa-book"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $totalProducts ?></h3>
                        <p>Total Produk</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #9C27B0 0%, #6A1B9A 100%);">
                        <i class="fas fa-folder"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $totalCategories ?></h3>
                        <p>Total Kategori</p>
                    </div>
                </div>
            </div>
            
            <!-- Two Column Layout -->
            <div class="two-column">
                <!-- Online Users -->
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-users" style="margin-right: 10px; color: #667eea;"></i> Pengguna Online</h3>
                        <a href="users.php">Lihat Semua <i class="fas fa-arrow-right"></i></a>
                    </div>
                    <div class="card-body">
                        <?php if($onlineUsersResult && mysqli_num_rows($onlineUsersResult) > 0): ?>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Nama</th>
                                        <th>Role</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($user = mysqli_fetch_assoc($onlineUsersResult)): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($user['full_name'] ?? '') ?></td>
                                        <td>
                                            <span class="badge <?= $user['role'] == 'seller' ? 'badge-info' : 'badge-warning' ?>">
                                                <?= ucfirst($user['role'] ?? '') ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge <?= ($user['status'] ?? '') == 'online' ? 'badge-success' : 'badge-danger' ?>">
                                                <i class="fas fa-circle" style="font-size: 8px; margin-right: 5px;"></i>
                                                <?= ucfirst($user['status'] ?? '') ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-users-slash"></i>
                                <p>Tidak ada pengguna online saat ini</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Latest Categories -->
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-folder-open" style="margin-right: 10px; color: #667eea;"></i> Kategori Terbaru</h3>
                        <a href="categories.php">Lihat Semua <i class="fas fa-arrow-right"></i></a>
                    </div>
                    <div class="card-body">
                        <?php if($latestCategories && mysqli_num_rows($latestCategories) > 0): ?>
                            <div class="categories-grid">
                                <?php while($category = mysqli_fetch_assoc($latestCategories)): ?>
                                <div class="category-item">
                                    <div class="category-name">
                                        <i class="fas fa-folder" style="color: #667eea; margin-right: 5px;"></i>
                                        <?= htmlspecialchars($category['name']) ?>
                                    </div>
                                    <div class="category-desc">
                                        <?= !empty($category['description']) ? htmlspecialchars($category['description']) : 'Tidak ada deskripsi' ?>
                                    </div>
                                    <div class="category-meta">
                                        <i class="far fa-calendar-alt"></i> <?= date('d M Y', strtotime($category['created_at'])) ?>
                                    </div>
                                </div>
                                <?php endwhile; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-folder-open"></i>
                                <p>Belum ada kategori</p>
                                <a href="categories.php?action=add" style="display: inline-block; margin-top: 15px; padding: 10px 20px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; text-decoration: none; border-radius: 8px;">
                                    <i class="fas fa-plus"></i> Tambah Kategori
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Edit Profile -->
    <div id="profileModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>
                    <i class="fas fa-user-edit"></i>
                    Edit Profile Saya
                </h2>
                <span class="close">&times;</span>
            </div>
            
            <div class="modal-body">
                <div id="alertMessage" class="alert" style="display: none;"></div>
                
                <!-- Profile Info Cards -->
                <div class="profile-info-grid">
                    <div class="info-card">
                        <div class="info-label">
                            <i class="fas fa-user"></i>
                            <span>Username</span>
                        </div>
                        <div class="info-value" id="displayName">
                            <?= htmlspecialchars($adminData['full_name'] ?? '') ?>
                        </div>
                    </div>
                    
                    <div class="info-card">
                        <div class="info-label">
                            <i class="fas fa-envelope"></i>
                            <span>Email</span>
                        </div>
                        <div class="info-value" id="displayEmail">
                            <?= htmlspecialchars($adminData['email'] ?? '') ?>
                        </div>
                    </div>
                    
                    <div class="info-card">
                        <div class="info-label">
                            <i class="fas fa-phone"></i>
                            <span>Nomor Telepon</span>
                        </div>
                        <div class="info-value" id="displayPhone">
                            <?= !empty($adminData['phone']) ? htmlspecialchars($adminData['phone']) : '<small>Belum diisi</small>' ?>
                        </div>
                    </div>
                    
                    <div class="info-card">
                        <div class="info-label">
                            <i class="fas fa-map-marker-alt"></i>
                            <span>Alamat</span>
                        </div>
                        <div class="info-value" id="displayAddress">
                            <?= !empty($adminData['address']) ? htmlspecialchars($adminData['address']) : '<small>Belum diisi</small>' ?>
                        </div>
                    </div>
                    
                    <div class="info-card">
                        <div class="info-label">
                            <i class="fas fa-tag"></i>
                            <span>Role</span>
                        </div>
                        <div class="info-value">
                            <span class="badge-role">
                                <i class="fas fa-shield-alt"></i> Super Admin
                            </span>
                        </div>
                    </div>
                    
                    <div class="info-card">
                        <div class="info-label">
                            <i class="fas fa-calendar-alt"></i>
                            <span>Terdaftar</span>
                        </div>
                        <div class="info-value">
                            <i class="far fa-calendar-check"></i>
                            <?= isset($adminData['created_at']) ? date('d M Y', strtotime($adminData['created_at'])) : '-' ?>
                        </div>
                    </div>
                </div>
                
                <!-- Form Edit Profile -->
                <div class="form-section">
                    <h3>
                        <i class="fas fa-edit"></i>
                        Form Edit Profile
                    </h3>
                    
                    <form id="profileForm" method="POST">
                        <input type="hidden" name="action" value="update_profile">
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="full_name">
                                    <i class="fas fa-user"></i>
                                    Nama Lengkap
                                </label>
                                <input type="text" id="full_name" name="full_name" 
                                       value="<?= htmlspecialchars($adminData['full_name'] ?? '') ?>" 
                                       placeholder="Masukkan nama lengkap" required>
                                <div class="input-hint">
                                    <i class="fas fa-info-circle"></i> Maksimal 100 karakter
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="email">
                                    <i class="fas fa-envelope"></i>
                                    Email
                                </label>
                                <input type="email" id="email" name="email" 
                                       value="<?= htmlspecialchars($adminData['email'] ?? '') ?>" 
                                       placeholder="contoh@email.com" required>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="phone">
                                    <i class="fas fa-phone"></i>
                                    Nomor Telepon
                                </label>
                                <input type="text" id="phone" name="phone" 
                                       value="<?= htmlspecialchars($adminData['phone'] ?? '') ?>" 
                                       placeholder="081234567890">
                                <div class="input-hint">
                                    <i class="fas fa-info-circle"></i> Format: 08xxxxxxxxxx
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="address">
                                    <i class="fas fa-map-marker-alt"></i>
                                    Alamat
                                </label>
                                <input type="text" id="address" name="address" 
                                       value="<?= htmlspecialchars($adminData['address'] ?? '') ?>" 
                                       placeholder="Masukkan alamat lengkap">
                            </div>
                        </div>
                        
                        <div class="form-section" style="margin-top: 30px;">
                            <h3>
                                <i class="fas fa-lock"></i>
                                Ubah Password
                            </h3>
                            <p style="color: #64748b; margin-bottom: 20px; font-size: 0.9rem;">
                                <i class="fas fa-info-circle"></i> 
                                Kosongkan jika tidak ingin mengganti password
                            </p>
                            
                            <div class="form-group">
                                <label for="current_password">
                                    <i class="fas fa-key"></i>
                                    Password Saat Ini
                                </label>
                                <input type="password" id="current_password" name="current_password" 
                                       placeholder="Masukkan password saat ini">
                                <div class="input-hint">
                                    <i class="fas fa-exclamation-triangle" style="color: #ef4444;"></i> 
                                    Diperlukan untuk mengganti password
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="new_password">
                                        <i class="fas fa-lock"></i>
                                        Password Baru
                                    </label>
                                    <input type="password" id="new_password" name="new_password" 
                                           placeholder="Minimal 6 karakter">
                                    <div class="password-strength">
                                        <div class="strength-bar" id="strengthBar"></div>
                                    </div>
                                    <div class="strength-text" id="strengthText"></div>
                                </div>
                                
                                <div class="form-group">
                                    <label for="confirm_password">
                                        <i class="fas fa-check-circle"></i>
                                        Konfirmasi Password Baru
                                    </label>
                                    <input type="password" id="confirm_password" name="confirm_password" 
                                           placeholder="Ketik ulang password baru">
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-actions">
                            <button type="button" class="btn btn-secondary" id="cancelBtn">
                                <i class="fas fa-times"></i>
                                Batal
                            </button>
                            <button type="submit" class="btn" id="submitBtn">
                                <i class="fas fa-save"></i>
                                Simpan Perubahan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
    // ================ MODAL PROFILE FUNCTIONALITY ================
    
    // Get modal elements
    var modal = document.getElementById('profileModal');
    var btn = document.getElementById('openProfileModalBtn');
    var span = document.getElementsByClassName('close')[0];
    var cancelBtn = document.getElementById('cancelBtn');
    
    // Open modal when clicking on Edit Profile button (icon pensil)
    if (btn) {
        btn.onclick = function(e) {
            e.preventDefault();
            console.log('Opening modal...');
            if (modal) {
                modal.style.display = 'block';
                // Reset form and alert when opening modal
                resetForm();
            }
        }
    }
    
    // Close modal by clicking on X button
    if (span) {
        span.onclick = function() {
            if (modal) {
                modal.style.display = 'none';
            }
        }
    }
    
    // Close modal by clicking on Cancel button
    if (cancelBtn) {
        cancelBtn.onclick = function() {
            if (modal) {
                modal.style.display = 'none';
            }
        }
    }
    
    // Close modal by clicking outside
    window.onclick = function(event) {
        if (event.target == modal) {
            modal.style.display = 'none';
        }
    }
    
    // Close modal with Escape key
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape' && modal && modal.style.display === 'block') {
            modal.style.display = 'none';
        }
    });
    
    // ================ PASSWORD STRENGTH METER ================
    
    var newPassword = document.getElementById('new_password');
    var strengthBar = document.getElementById('strengthBar');
    var strengthText = document.getElementById('strengthText');
    
    if (newPassword) {
        newPassword.addEventListener('input', function() {
            var password = this.value;
            var strength = 0;
            
            if (password.length >= 6) strength += 1;
            if (password.length >= 8) strength += 1;
            if (/[a-z]/.test(password)) strength += 1;
            if (/[A-Z]/.test(password)) strength += 1;
            if (/[0-9]/.test(password)) strength += 1;
            if (/[^a-zA-Z0-9]/.test(password)) strength += 1;
            
            strengthBar.className = 'strength-bar';
            
            if (password.length === 0) {
                strengthBar.style.width = '0';
                strengthText.innerHTML = '';
            } else if (strength <= 2) {
                strengthBar.classList.add('weak');
                strengthText.innerHTML = 'Kekuatan: Lemah';
                strengthText.style.color = '#ef4444';
            } else if (strength <= 4) {
                strengthBar.classList.add('medium');
                strengthText.innerHTML = 'Kekuatan: Sedang';
                strengthText.style.color = '#f59e0b';
            } else {
                strengthBar.classList.add('strong');
                strengthText.innerHTML = 'Kekuatan: Kuat';
                strengthText.style.color = '#10b981';
            }
        });
    }
    
    // ================ PASSWORD MATCH VALIDATION ================
    
    var confirmPassword = document.getElementById('confirm_password');
    
    function checkPasswordMatch() {
        if (!newPassword || !confirmPassword) return;
        
        var errorDiv = document.getElementById('password-match-error');
        
        if (confirmPassword.value && newPassword.value !== confirmPassword.value) {
            if (!errorDiv) {
                errorDiv = document.createElement('div');
                errorDiv.id = 'password-match-error';
                errorDiv.className = 'error-message';
                errorDiv.innerHTML = '<i class="fas fa-exclamation-circle"></i> Password tidak cocok';
                confirmPassword.parentNode.appendChild(errorDiv);
            }
            confirmPassword.classList.add('error');
            confirmPassword.classList.remove('success');
        } else if (confirmPassword.value) {
            if (errorDiv) errorDiv.remove();
            confirmPassword.classList.remove('error');
            confirmPassword.classList.add('success');
        } else {
            if (errorDiv) errorDiv.remove();
            confirmPassword.classList.remove('error', 'success');
        }
    }
    
    if (newPassword && confirmPassword) {
        newPassword.addEventListener('keyup', checkPasswordMatch);
        confirmPassword.addEventListener('keyup', checkPasswordMatch);
        newPassword.addEventListener('blur', checkPasswordMatch);
        confirmPassword.addEventListener('blur', checkPasswordMatch);
    }
    
    // ================ EMAIL VALIDATION ================
    
    var emailInput = document.getElementById('email');
    
    if (emailInput) {
        emailInput.addEventListener('blur', function() {
            var email = this.value.trim();
            var emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            var errorDiv = document.getElementById('email-error');
            
            if (email && !emailPattern.test(email)) {
                if (!errorDiv) {
                    errorDiv = document.createElement('div');
                    errorDiv.id = 'email-error';
                    errorDiv.className = 'error-message';
                    errorDiv.innerHTML = '<i class="fas fa-exclamation-circle"></i> Format email tidak valid';
                    this.parentNode.appendChild(errorDiv);
                }
                this.classList.add('error');
                this.classList.remove('success');
            } else {
                if (errorDiv) errorDiv.remove();
                this.classList.remove('error');
                if (email) {
                    this.classList.add('success');
                } else {
                    this.classList.remove('success');
                }
            }
        });
        
        emailInput.addEventListener('focus', function() {
            this.classList.remove('success', 'error');
        });
    }
    
    // ================ CHARACTER COUNTER ================
    
    var fullNameInput = document.getElementById('full_name');
    
    if (fullNameInput) {
        fullNameInput.addEventListener('input', function() {
            var maxLength = 100;
            var currentLength = this.value.length;
            var counterDiv = document.getElementById('name-counter');
            
            if (!counterDiv) {
                counterDiv = document.createElement('div');
                counterDiv.id = 'name-counter';
                counterDiv.className = 'input-hint';
                this.parentNode.appendChild(counterDiv);
            }
            
            counterDiv.innerHTML = '<i class="fas fa-text-height"></i> ' + currentLength + '/' + maxLength + ' karakter';
            
            if (currentLength > maxLength) {
                this.value = this.value.substring(0, maxLength);
            }
            
            if (currentLength > 0) {
                this.classList.add('success');
            } else {
                this.classList.remove('success');
            }
        });
    }
    
    // ================ FORM SUBMISSION ================
    
    var profileForm = document.getElementById('profileForm');
    
    function showAlert(message, type) {
        var alertDiv = document.getElementById('alertMessage');
        if (!alertDiv) return;
        
        alertDiv.className = 'alert alert-' + type;
        alertDiv.innerHTML = '<i class="fas fa-' + (type === 'success' ? 'check-circle' : 'exclamation-circle') + '"></i> ' + message;
        alertDiv.style.display = 'flex';
        
        // Auto hide after 5 seconds for success messages
        if (type === 'success') {
            setTimeout(function() {
                alertDiv.style.display = 'none';
            }, 5000);
        }
        
        // Scroll to top of modal
        var modalContent = document.querySelector('.modal-content');
        if (modalContent) {
            modalContent.scrollTop = 0;
        }
    }
    
    function resetForm() {
        // Reset alert
        var alertDiv = document.getElementById('alertMessage');
        if (alertDiv) {
            alertDiv.style.display = 'none';
            alertDiv.innerHTML = '';
        }
        
        // Remove all error/success classes
        var inputs = document.querySelectorAll('#profileForm input');
        inputs.forEach(function(input) {
            input.classList.remove('error', 'success');
        });
        
        // Remove error messages
        var errorMessages = document.querySelectorAll('.error-message');
        errorMessages.forEach(function(msg) {
            msg.remove();
        });
        
        // Reset password strength
        if (strengthBar) {
            strengthBar.className = 'strength-bar';
            strengthBar.style.width = '0';
        }
        if (strengthText) {
            strengthText.innerHTML = '';
        }
    }
    
    if (profileForm) {
        profileForm.onsubmit = function(e) {
            e.preventDefault();
            
            console.log('Form submitted!');
            
            var formData = new FormData(this);
            var submitBtn = document.getElementById('submitBtn');
            var originalBtnText = submitBtn ? submitBtn.innerHTML : 'Simpan Perubahan';
            
            // Validate required fields
            var fullName = document.getElementById('full_name');
            var email = document.getElementById('email');
            var currentPassword = document.getElementById('current_password');
            var newPassword = document.getElementById('new_password');
            var confirmPassword = document.getElementById('confirm_password');
            
            // Reset alert
            var alertDiv = document.getElementById('alertMessage');
            if (alertDiv) {
                alertDiv.style.display = 'none';
            }
            
            // Validate nama lengkap
            if (!fullName || !fullName.value.trim()) {
                showAlert('Nama lengkap tidak boleh kosong!', 'error');
                fullName.classList.add('error');
                fullName.focus();
                return false;
            }
            
            // Validate email
            if (!email || !email.value.trim()) {
                showAlert('Email tidak boleh kosong!', 'error');
                email.classList.add('error');
                email.focus();
                return false;
            }
            
            // Validate email format
            var emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailPattern.test(email.value.trim())) {
                showAlert('Format email tidak valid!', 'error');
                email.classList.add('error');
                email.focus();
                return false;
            }
            
            // Validate phone number (if provided)
            var phone = document.getElementById('phone');
            if (phone && phone.value.trim()) {
                var phonePattern = /^[0-9+\-\s()]+$/;
                if (!phonePattern.test(phone.value.trim())) {
                    showAlert('Format nomor telepon tidak valid!', 'error');
                    phone.classList.add('error');
                    phone.focus();
                    return false;
                }
            }
            
            // Validate password jika ingin diganti
            if (newPassword && newPassword.value.trim()) {
                if (!currentPassword || !currentPassword.value.trim()) {
                    showAlert('Harap masukkan password saat ini untuk mengganti password!', 'error');
                    currentPassword.classList.add('error');
                    currentPassword.focus();
                    return false;
                }
                
                if (newPassword.value.length < 6) {
                    showAlert('Password baru minimal 6 karakter!', 'error');
                    newPassword.classList.add('error');
                    newPassword.focus();
                    return false;
                }
                
                if (newPassword.value !== confirmPassword.value) {
                    showAlert('Password baru dan konfirmasi password tidak cocok!', 'error');
                    confirmPassword.classList.add('error');
                    confirmPassword.focus();
                    return false;
                }
            }
            
            // Show loading state
            if (submitBtn) {
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan...';
                submitBtn.disabled = true;
            }
            
            console.log('Sending AJAX request...');
            
            // Send AJAX request to the same page
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(function(response) {
                console.log('Response status:', response.status);
                
                return response.text().then(function(text) {
                    console.log('Raw response:', text.substring(0, 200));
                    
                    if (!text || text.trim() === '') {
                        throw new Error('Server mengembalikan response kosong');
                    }
                    
                    try {
                        return JSON.parse(text);
                    } catch (e) {
                        console.error('JSON Parse Error:', e);
                        if (text.includes('<!DOCTYPE') || text.includes('<html')) {
                            throw new Error('Server mengembalikan halaman HTML. Kemungkinan error PHP.');
                        } else {
                            throw new Error('Response bukan format JSON');
                        }
                    }
                });
            })
            .then(function(data) {
                console.log('Parsed data:', data);
                
                if (data.success) {
                    showAlert(data.message || 'Profile berhasil diperbarui!', 'success');
                    
                    // Update UI with new data
                    if (data.full_name) {
                        // Update sidebar user name
                        var userNameElements = document.querySelectorAll('.user-details h4');
                        if (userNameElements.length > 0) {
                            userNameElements[0].textContent = data.full_name;
                        }
                        
                        // Update avatar initials
                        var avatarElements = document.querySelectorAll('.avatar, .profile-avatar-large');
                        avatarElements.forEach(function(avatar) {
                            var initials = data.full_name
                                .split(' ')
                                .map(function(word) { 
                                    return word.charAt(0); 
                                })
                                .join('')
                                .substring(0, 2)
                                .toUpperCase();
                            avatar.textContent = initials;
                        });
                        
                        // Update welcome banner
                        var welcomeElements = document.querySelectorAll('.welcome-banner h1');
                        if (welcomeElements.length > 0) {
                            welcomeElements[0].innerHTML = 'Selamat datang, ' + data.full_name + '!';
                        }
                        
                        // Update info cards
                        var nameInfo = document.getElementById('displayName');
                        if (nameInfo) nameInfo.innerHTML = data.full_name;
                    }
                    
                    if (data.email) {
                        var emailInfo = document.getElementById('displayEmail');
                        if (emailInfo) emailInfo.innerHTML = data.email;
                    }
                    
                    if (data.phone) {
                        var phoneInfo = document.getElementById('displayPhone');
                        if (phoneInfo) phoneInfo.innerHTML = data.phone;
                    } else if (data.phone === '') {
                        var phoneInfo = document.getElementById('displayPhone');
                        if (phoneInfo) phoneInfo.innerHTML = '<small>Belum diisi</small>';
                    }
                    
                    if (data.address) {
                        var addressInfo = document.getElementById('displayAddress');
                        if (addressInfo) addressInfo.innerHTML = data.address;
                    } else if (data.address === '') {
                        var addressInfo = document.getElementById('displayAddress');
                        if (addressInfo) addressInfo.innerHTML = '<small>Belum diisi</small>';
                    }
                    
                    // Clear password fields
                    if (currentPassword) currentPassword.value = '';
                    if (newPassword) newPassword.value = '';
                    if (confirmPassword) confirmPassword.value = '';
                    
                    // Reset form validation classes
                    resetForm();
                    
                    // Close modal after 2 seconds
                    setTimeout(function() {
                        if (modal) modal.style.display = 'none';
                    }, 2000);
                } else {
                    showAlert(data.message || 'Terjadi kesalahan saat menyimpan data!', 'error');
                }
            })
            .catch(function(error) {
                console.error('Fetch Error:', error);
                
                var errorMessage = 'Terjadi kesalahan: ';
                
                if (error.message.includes('HTML')) {
                    errorMessage += 'Server error. Silakan cek error log PHP.';
                } else if (error.message.includes('kosong')) {
                    errorMessage += 'Server tidak memberikan response.';
                } else {
                    errorMessage += error.message;
                }
                
                showAlert(errorMessage, 'error');
            })
            .finally(function() {
                // Restore button state
                if (submitBtn) {
                    submitBtn.innerHTML = originalBtnText;
                    submitBtn.disabled = false;
                }
            });
            
            return false;
        }
    }
    
    // ================ ADDITIONAL STYLES ================
    
    var style = document.createElement('style');
    style.textContent = `
        .fa-spin {
            animation: fa-spin 2s infinite linear;
        }
        
        @keyframes fa-spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .btn .fa-spinner {
            margin-right: 5px;
        }
        
        .success-message {
            position: fixed;
            top: 20px;
            right: 20px;
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            padding: 15px 25px;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(16, 185, 129, 0.3);
            z-index: 10000;
            animation: slideInRight 0.3s ease;
        }
        
        @keyframes slideInRight {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
    `;
    document.head.appendChild(style);
    
    // Debug: Log when page loads
    console.log('✅ Profile modal script loaded!');
    console.log('Modal element:', modal);
    console.log('Button element:', btn);
    console.log('Form element:', profileForm);
    </script>
</body>
</html>