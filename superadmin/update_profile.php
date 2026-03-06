<?php
// booklyn/superadmin/update_profile.php

// Matikan semua error reporting untuk output
error_reporting(0);
ini_set('display_errors', 0);

// Mulai buffer output
ob_start();

try {
    // Cek session sudah dimulai atau belum
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    require_once '../includes/config.php';
    
    // Set header JSON
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'message' => ''];
    
    // Check if user is logged in as superadmin
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'superadmin') {
        throw new Exception('Unauthorized access');
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    $user_id = (int)$_SESSION['user_id'];
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    
    // Validasi input
    if (empty($full_name)) {
        throw new Exception('Nama lengkap tidak boleh kosong');
    }
    
    if (empty($email)) {
        throw new Exception('Email tidak boleh kosong');
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Format email tidak valid');
    }
    
    // Check if user exists
    $check_query = "SELECT * FROM users WHERE id = ?";
    $stmt = mysqli_prepare($conn, $check_query);
    mysqli_stmt_bind_param($stmt, 'i', $user_id);
    mysqli_stmt_execute($stmt);
    $check_result = mysqli_stmt_get_result($stmt);
    
    if (mysqli_num_rows($check_result) == 0) {
        throw new Exception('User tidak ditemukan');
    }
    
    $user_data = mysqli_fetch_assoc($check_result);
    mysqli_stmt_close($stmt);
    
    // Check if email already exists for another user
    $email_check = "SELECT id FROM users WHERE email = ? AND id != ?";
    $stmt = mysqli_prepare($conn, $email_check);
    mysqli_stmt_bind_param($stmt, 'si', $email, $user_id);
    mysqli_stmt_execute($stmt);
    $email_result = mysqli_stmt_get_result($stmt);
    
    if (mysqli_num_rows($email_result) > 0) {
        throw new Exception('Email sudah digunakan oleh pengguna lain');
    }
    mysqli_stmt_close($stmt);
    
    // Start building update query
    $update_fields = [];
    $params = [];
    $types = '';
    
    $update_fields[] = "full_name = ?";
    $params[] = $full_name;
    $types .= 's';
    
    $update_fields[] = "email = ?";
    $params[] = $email;
    $types .= 's';
    
    $update_fields[] = "phone = ?";
    $params[] = $phone ?: null;
    $types .= 's';
    
    $update_fields[] = "address = ?";
    $params[] = $address ?: null;
    $types .= 's';
    
    // Check if password needs to be updated
    if (!empty($_POST['current_password']) && !empty($_POST['new_password'])) {
        // Verify current password
        if (password_verify($_POST['current_password'], $user_data['password'])) {
            if (strlen($_POST['new_password']) < 6) {
                throw new Exception('Password baru minimal 6 karakter');
            }
            $new_password = password_hash($_POST['new_password'], PASSWORD_DEFAULT);
            $update_fields[] = "password = ?";
            $params[] = $new_password;
            $types .= 's';
        } else {
            throw new Exception('Password saat ini salah');
        }
    }
    
    // Add user_id to params
    $params[] = $user_id;
    $types .= 'i';
    
    // Update user data
    $update_query = "UPDATE users SET " . implode(', ', $update_fields) . " WHERE id = ?";
    $stmt = mysqli_prepare($conn, $update_query);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    
    if (mysqli_stmt_execute($stmt)) {
        // Update session data
        $_SESSION['full_name'] = $full_name;
        $_SESSION['email'] = $email;
        $_SESSION['phone'] = $phone;
        
        $response = [
            'success' => true,
            'message' => 'Profile berhasil diperbarui!',
            'full_name' => $full_name,
            'email' => $email,
            'phone' => $phone
        ];
    } else {
        throw new Exception('Gagal mengupdate profile: ' . mysqli_error($conn));
    }
    
    mysqli_stmt_close($stmt);
    
} catch (Exception $e) {
    $response = ['success' => false, 'message' => $e->getMessage()];
}

// Bersihkan output buffer dan kirim JSON
ob_end_clean();
echo json_encode($response);
exit();
?>