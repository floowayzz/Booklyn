<?php
// auth/login.php

// Hanya include config.php saja (tidak perlu functions.php lagi)
require_once '../includes/config.php';

if (isLoggedIn()) {
    $role = getUserRole();

}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = sanitize($_POST['email']);
    $password = $_POST['password'];
    
    // Cek user
    $sql = "SELECT * FROM users WHERE email = '$email'";
    $result = mysqli_query($conn, $sql);
    
    if (mysqli_num_rows($result) == 1) {
        $user = mysqli_fetch_assoc($result);
        
        // VERIFIKASI PASSWORD
        // Untuk testing, gunakan password plain atau password_hash
        // Di bagian setelah login berhasil, perbaiki redirect:
if (password_verify($password, $user['password'])) {
    // Update status online
    mysqli_query($conn, "UPDATE users SET status = 'online', last_login = NOW() WHERE id = {$user['id']}");
    
    // Set session
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['address'] = $user['address'];
    
    // Redirect berdasarkan role
    if ($user['role'] == 'superadmin') {
        redirect("../superadmin/index.php");
    } elseif ($user['role'] == 'seller') {
        redirect("../seller/index.php");
    } elseif ($user['role'] == 'buyer') {
        redirect("../buyer/dashboard.php");
    } else {
        redirect("../dashboard/");
    }
} else {
            $error = "Password salah!";
        }
    } else {
        $error = "Email tidak ditemukan!";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - BookStore</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        /* Style minimal untuk login */
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: Arial, sans-serif;
        }
        
        .login-container {
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 0 20px rgba(0,0,0,0.2);
            width: 350px;
        }
        
        .login-header {
            text-align: center;
            margin-bottom: 1.5rem;
        }
        
        .login-header h1 {
            color: #333;
            margin-bottom: 0.5rem;
        }
        
        .form-group {
            margin-bottom: 1rem;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: bold;
            color: #555;
        }
        
        .form-group input {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 1rem;
        }
        
        .btn-primary {
            width: 100%;
            padding: 0.75rem;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 5px;
            font-size: 1rem;
            cursor: pointer;
            margin-top: 1rem;
        }
        
        .btn-primary:hover {
            background: #5a67d8;
        }
        
        .alert {
            padding: 0.75rem;
            margin-bottom: 1rem;
            border-radius: 5px;
        }
        
        .error {
            background: #fee;
            color: #c00;
            border: 1px solid #fcc;
        }
        
        .login-links {
            text-align: center;
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid #eee;
        }
        
        .login-links a {
            color: #667eea;
            text-decoration: none;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-header">
            <h1>BookStore</h1>
            <p>Selamat datang kembali!</p>
        </div>
        
        <form method="POST" action="">
            <?php if(isset($error)): ?>
                <div class="alert error"><?= $error ?></div>
            <?php endif; ?>
            
            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" required placeholder="contoh: admin@bookstore.com">
            </div>
            
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required placeholder="Masukkan password">
            </div>
            
            <button type="submit" class="btn btn-primary">Login</button>
            
            <div class="login-links">
                <a href="forgot_password.php">Lupa Password?</a>
                <p>Belum punya akun? <a href="register.php">Daftar disini</a></p>
            </div>
        </form>
    </div>
</body>
</html>