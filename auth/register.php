<?php
// auth/register.php
require_once '../includes/config.php';

// Redirect jika sudah login
if (isLoggedIn()) {
    $role = getUserRole();
    redirect("../$role/index.php");
}

$success = "";
$error   = "";
$show_form = true; // Tampilkan form registrasi

/* ========================
   PROSES VERIFIKASI EMAIL
======================= */
if (isset($_GET['token'])) {
    $token = mysqli_real_escape_string($conn, $_GET['token']);

    $cek = mysqli_query($conn, "
        SELECT id, email, full_name FROM users 
        WHERE verification_token = '$token' 
        AND email_verified_at IS NULL
    ");

    if (mysqli_num_rows($cek) === 1) {
        mysqli_query($conn, "
            UPDATE users 
            SET email_verified_at = NOW(),
                verification_token = NULL,
                status = 'offline'
            WHERE verification_token = '$token'
        ");

        $user = mysqli_fetch_assoc($cek);
        $success = "Halo <strong>{$user['full_name']}</strong>!<br>
                   Email <strong>{$user['email']}</strong> berhasil diverifikasi.<br>
                   Akun Anda sudah aktif. Silakan login untuk melanjutkan.";
        $show_form = false;
    } else {
        $error = "Link verifikasi tidak valid atau sudah digunakan.";
        $show_form = false;
    }
}

/* ========================
   PROSES REGISTER
======================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = sanitize($_POST['full_name']);
    $email     = sanitize($_POST['email']);
    $password  = $_POST['password'];
    $confirm   = $_POST['confirm_password'];
    $role      = sanitize($_POST['role'] ?? 'buyer');
    $phone     = sanitize($_POST['phone'] ?? '');
    $address   = sanitize($_POST['address'] ?? '');
    
    // Data NIK untuk SEMUA ROLE (buyer dan seller)
    $nik = sanitize($_POST['nik'] ?? '');
    
    // Data khusus untuk seller
    $bank_name = sanitize($_POST['bank_name'] ?? '');
    $bank_account = sanitize($_POST['bank_account'] ?? '');

    // Validasi dasar
    if (empty($full_name) || empty($email) || empty($password)) {
        $error = "Nama, email, dan password wajib diisi!";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Format email tidak valid!";
    } elseif (strlen($password) < 6) {
        $error = "Password minimal 6 karakter!";
    } elseif ($password !== $confirm) {
        $error = "Konfirmasi password tidak cocok!";
    } elseif (!in_array($role, ['seller', 'buyer'])) {
        $error = "Pilihan role tidak valid!";
    } else {
        // Validasi NIK untuk SEMUA ROLE
        if (empty($nik)) {
            $error = "NIK wajib diisi!";
        } elseif (!preg_match('/^\d{16}$/', $nik)) {
            $error = "NIK harus 16 digit angka!";
        } else {
            // Cek apakah NIK sudah terdaftar (untuk mencegah duplikasi)
            $cek_nik = mysqli_query($conn, "SELECT id FROM users WHERE nik='$nik'");
            if (mysqli_num_rows($cek_nik) > 0) {
                $error = "NIK sudah terdaftar! Gunakan NIK lain.";
            }
        }

        // Validasi khusus untuk seller
        if ($role === 'seller' && empty($error)) {
            if (empty($bank_name)) {
                $error = "Nama bank wajib diisi untuk penjual!";
            } elseif (empty($bank_account)) {
                $error = "Nomor rekening wajib diisi untuk penjual!";
            }
        }

        if (empty($error)) {
            // Cek email sudah terdaftar
            $cek_email = mysqli_query($conn, "SELECT id FROM users WHERE email='$email'");
            if (mysqli_num_rows($cek_email) > 0) {
                $error = "Email sudah terdaftar!";
            } else {
                // Hash password dan buat token verifikasi
                $hashed_password   = password_hash($password, PASSWORD_DEFAULT);
                $verification_token = bin2hex(random_bytes(32));

                // Persiapkan query berdasarkan role
                if ($role === 'seller') {
                    $query = "
                        INSERT INTO users 
                        (full_name, email, password, role, phone, address, 
                         nik, nik_verified, bank_name, bank_account, status, verification_token, created_at, updated_at)
                        VALUES
                        ('$full_name', '$email', '$hashed_password', '$role', '$phone', '$address',
                         '$nik', 0, '$bank_name', '$bank_account', 'offline', '$verification_token', NOW(), NOW())
                    ";
                } else {
                    // Buyer juga menyimpan NIK
                    $query = "
                        INSERT INTO users 
                        (full_name, email, password, role, phone, address, 
                         nik, nik_verified, status, verification_token, created_at, updated_at)
                        VALUES
                        ('$full_name', '$email', '$hashed_password', '$role', '$phone', '$address',
                         '$nik', 0, 'offline', '$verification_token', NOW(), NOW())
                    ";
                }

                $insert = mysqli_query($conn, $query);

                if ($insert) {
                    // Kirim email verifikasi
                    $link = "http://" . $_SERVER['HTTP_HOST'] . "/booklyn/auth/register.php?token=$verification_token";
                    $role_text = ($role == 'seller') ? 'Penjual' : 'Pembeli';
                    
                    $headers = "MIME-Version: 1.0" . "\r\n";
                    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
                    $headers .= "From: Booklyn <noreply@booklyn.com>" . "\r\n";
                    $headers .= "Reply-To: noreply@booklyn.com" . "\r\n";
                    
                    $subject = "Verifikasi Email - Booklyn";
                    
                    $body = "
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <meta charset='UTF-8'>
                        <style>
                            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                            .header { background: linear-gradient(135deg, #667eea, #764ba2); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
                            .content { background: #f9f9f9; padding: 30px; }
                            .button { display: inline-block; padding: 14px 28px; background: linear-gradient(135deg, #667eea, #764ba2); color: white; text-decoration: none; border-radius: 8px; font-weight: bold; }
                            .footer { background: #333; color: white; padding: 20px; text-align: center; border-radius: 0 0 10px 10px; font-size: 12px; }
                        </style>
                    </head>
                    <body>
                        <div class='container'>
                            <div class='header'>
                                <h1>Booklyn</h1>
                                <p>Platform Jual Beli Buku Terbaik</p>
                            </div>
                            
                            <div class='content'>
                                <h2>Halo, $full_name! 👋</h2>
                                <p>Terima kasih telah mendaftar di <strong>Booklyn</strong> sebagai <strong>$role_text</strong>.</p>
                                
                                <div style='background: white; padding: 20px; border-radius: 8px; border-left: 4px solid #667eea; margin: 20px 0;'>
                                    <p style='margin: 0; color: #555;'>
                                        <strong>Detail Pendaftaran:</strong><br>
                                        Nama: $full_name<br>
                                        Email: $email<br>
                                        NIK: $nik<br>
                                        Role: $role_text<br>
                                        " . ($role == 'seller' ? "Bank: $bank_name<br>No. Rekening: $bank_account<br>" : "") . "
                                        Tanggal: " . date('d M Y') . "
                                    </p>
                                </div>
                                
                                <p>Untuk mengaktifkan akun Anda, silakan verifikasi email dengan mengklik tombol di bawah ini:</p>
                                
                                <div style='text-align: center; margin: 30px 0;'>
                                    <a href='$link' class='button'>Verifikasi Email Saya</a>
                                </div>
                                
                                <p style='color: #999; font-size: 14px;'>
                                    Jika tombol di atas tidak berfungsi, salin dan tempel link berikut di browser:<br>
                                    <code style='background: #f0f0f0; padding: 5px 10px; border-radius: 4px; font-size: 12px;'>$link</code>
                                </p>
                            </div>
                            
                            <div class='footer'>
                                <p>© " . date('Y') . " Booklyn. Semua hak dilindungi.</p>
                                <p>Email ini dikirim secara otomatis, harap tidak membalas.</p>
                            </div>
                        </div>
                    </body>
                    </html>
                    ";
                    
                    if (mail($email, $subject, $body, $headers)) {
                        $success = "Registrasi berhasil! Silakan cek email (<strong>$email</strong>) untuk verifikasi.<br>
                                   <small class='note'>Periksa folder spam jika email tidak ditemukan.</small>";
                        $show_form = false;
                        $_POST = [];
                    } else {
                        $success = "Registrasi berhasil! Link verifikasi: <br>
                                   <div style='background: #f0f0f0; padding: 15px; border-radius: 8px; margin: 15px 0;'>
                                       <code style='word-break: break-all;'>$link</code>
                                   </div>
                                   Silakan simpan link ini untuk verifikasi.";
                        $show_form = false;
                        $_POST = [];
                    }

                } else {
                    $error = "Terjadi kesalahan database: " . mysqli_error($conn);
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($_GET['token']) ? 'Verifikasi Email - Booklyn' : 'Daftar Akun - Booklyn' ?></title>
    <style>
        :root {
            --primary: #667eea;
            --primary-dark: #5a67d8;
            --secondary: #764ba2;
            --success: #48bb78;
            --danger: #f56565;
            --light: #f9f9f9;
            --dark: #2d3748;
            --gray: #718096;
            --gray-light: #e2e8f0;
            --shadow: 0 10px 30px rgba(0,0,0,0.1);
            --radius: 12px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        body {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .container {
            width: 100%;
            max-width: 480px;
        }

        /* Header */
        .header {
            text-align: center;
            margin-bottom: 40px;
        }

        .logo {
            font-size: 36px;
            font-weight: 800;
            color: white;
            letter-spacing: 2px;
            margin-bottom: 10px;
        }

        .tagline {
            color: rgba(255,255,255,0.9);
            font-size: 16px;
        }

        /* Register Card */
        .register-card {
            background: white;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            animation: slideUp 0.5s ease-out;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .card-header {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 30px;
            text-align: center;
        }

        .card-header h2 {
            font-size: 24px;
            margin-bottom: 10px;
        }

        .card-header p {
            opacity: 0.9;
            font-size: 14px;
        }

        .card-body {
            padding: 40px;
        }

        /* Messages */
        .message {
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 25px;
            font-size: 14px;
            animation: fadeIn 0.3s ease;
            text-align: center;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .info {
            background: #cce5ff;
            color: #004085;
            border: 1px solid #b8daff;
        }

        /* Verification Success Box */
        .verification-box {
            text-align: center;
            padding: 30px 20px;
        }

        .verification-icon {
            font-size: 80px;
            margin-bottom: 20px;
            color: var(--success);
        }

        .verification-title {
            font-size: 28px;
            color: var(--dark);
            margin-bottom: 15px;
        }

        .verification-message {
            background: var(--light);
            padding: 20px;
            border-radius: 8px;
            margin: 20px 0;
            text-align: left;
            border-left: 4px solid var(--success);
        }

        /* Buttons */
        .btn-primary {
            display: inline-block;
            padding: 16px 40px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            margin-top: 10px;
        }

        .btn-primary:hover {
            opacity: 0.95;
            transform: translateY(-1px);
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.3);
        }

        .btn-secondary {
            display: inline-block;
            padding: 12px 30px;
            background: var(--gray-light);
            color: var(--dark);
            border: none;
            border-radius: 8px;
            font-weight: 500;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            margin-left: 10px;
        }

        /* Form */
        .form-group {
            margin-bottom: 25px;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            color: var(--dark);
            font-weight: 500;
            font-size: 14px;
        }

        .form-label span {
            color: var(--danger);
        }

        .form-control {
            width: 100%;
            padding: 14px 16px;
            border: 1px solid var(--gray-light);
            border-radius: 8px;
            font-size: 15px;
            color: var(--dark);
            background: white;
            transition: all 0.3s ease;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        /* NIK Info */
        .nik-info {
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.05), rgba(118, 75, 162, 0.05));
            padding: 15px;
            border-radius: 8px;
            margin: 10px 0;
            border-left: 3px solid var(--primary);
        }

        .nik-info small {
            color: var(--gray);
            font-size: 12px;
            display: block;
            margin-top: 5px;
        }

        /* Role Selection */
        .role-selection {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin: 15px 0;
        }

        .role-option {
            position: relative;
        }

        .role-option input[type="radio"] {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }

        .role-label {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 25px 15px;
            border: 2px solid var(--gray-light);
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
            background: white;
        }

        .role-label:hover {
            border-color: var(--primary);
            transform: translateY(-2px);
        }

        .role-option input[type="radio"]:checked + .role-label {
            border-color: var(--primary);
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), rgba(118, 75, 162, 0.1));
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.2);
        }

        .role-icon {
            font-size: 32px;
            margin-bottom: 10px;
        }

        .role-title {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .role-desc {
            font-size: 12px;
            color: var(--gray);
            line-height: 1.4;
        }

        /* Links */
        .links {
            text-align: center;
            margin-top: 30px;
            padding-top: 25px;
            border-top: 1px solid var(--gray-light);
        }

        .links a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
            transition: color 0.3s ease;
        }

        .links a:hover {
            color: var(--primary-dark);
            text-decoration: underline;
        }

        .login-link {
            font-size: 15px;
        }

        /* Password Strength */
        .password-strength {
            margin-top: 10px;
            height: 4px;
            background: var(--gray-light);
            border-radius: 2px;
            overflow: hidden;
        }

        .strength-bar {
            height: 100%;
            width: 0%;
            background: var(--danger);
            transition: width 0.3s ease, background 0.3s ease;
        }

        .strength-weak { width: 33%; background: var(--danger); }
        .strength-medium { width: 66%; background: #f6ad55; }
        .strength-strong { width: 100%; background: var(--success); }

        /* Toggle Password */
        .password-toggle {
            position: relative;
        }

        .toggle-btn {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--gray);
            cursor: pointer;
            font-size: 14px;
        }

        /* Seller Fields */
        .seller-fields {
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.05), rgba(118, 75, 162, 0.05));
            padding: 20px;
            border-radius: 10px;
            border: 1px solid var(--gray-light);
            margin: 20px 0;
            animation: fadeIn 0.5s ease;
        }

        .seller-fields h4 {
            color: var(--primary);
            margin-bottom: 15px;
            font-size: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .seller-fields h4::before {
            content: "🏪";
            font-size: 20px;
        }

        /* Note text */
        .note {
            display: block;
            color: var(--gray);
            font-size: 12px;
            margin-top: 5px;
            font-style: italic;
        }

        /* Responsive */
        @media (max-width: 576px) {
            .card-body {
                padding: 30px 25px;
            }
            
            .role-selection {
                grid-template-columns: 1fr;
            }
            
            .role-label {
                padding: 20px 15px;
            }
            
            .verification-icon {
                font-size: 60px;
            }
            
            .verification-title {
                font-size: 24px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="logo">BOOKLYN</div>
            <div class="tagline">Platform Jual Beli Buku Terbaik</div>
        </div>

        <div class="register-card">
            <div class="card-header">
                <?php if (isset($_GET['token'])): ?>
                    <h2>Verifikasi Email</h2>
                    <p>Konfirmasi pendaftaran akun Anda</p>
                <?php else: ?>
                    <h2>Daftar Akun Baru</h2>
                    <p>Bergabunglah dengan komunitas Booklyn</p>
                <?php endif; ?>
            </div>

            <div class="card-body">
                <!-- Messages -->
                <?php if ($success): ?>
                    <div class="message success">
                        <?= $success ?>
                    </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="message error">
                        <?= $error ?>
                    </div>
                <?php endif; ?>

                <?php if (isset($_GET['token']) || !$show_form): ?>
                    <!-- Tampilkan halaman verifikasi atau sukses registrasi -->
                    <div class="verification-box">
                        <?php if ($success): ?>
                            <div class="verification-icon">✅</div>
                            <h3 class="verification-title">Verifikasi Berhasil!</h3>
                            <div class="verification-message">
                                <?= $success ?>
                            </div>
                            <a href="login.php" class="btn-primary">
                                Login Sekarang
                            </a>
                        <?php elseif ($error): ?>
                            <div class="verification-icon" style="color: var(--danger);">❌</div>
                            <h3 class="verification-title">Verifikasi Gagal</h3>
                            <div class="verification-message">
                                <?= $error ?>
                            </div>
                            <a href="register.php" class="btn-secondary">Daftar Ulang</a>
                            <a href="login.php" class="btn-primary">Ke Halaman Login</a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <!-- Registration Form -->
                    <form method="POST" action="" id="registerForm">
                        <div class="form-group">
                            <label class="form-label">Nama Lengkap <span>*</span></label>
                            <input type="text" class="form-control" name="full_name" 
                                   value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>" 
                                   placeholder="Masukkan nama lengkap" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Email <span>*</span></label>
                            <input type="email" class="form-control" name="email" 
                                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" 
                                   placeholder="contoh@email.com" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">NIK (Nomor Induk Kependudukan) <span>*</span></label>
                            <input type="text" class="form-control" name="nik" 
                                   id="nik" maxlength="16" pattern="\d{16}" 
                                   title="NIK harus 16 digit angka"
                                   placeholder="Masukkan 16 digit NIK"
                                   value="<?= htmlspecialchars($_POST['nik'] ?? '') ?>" 
                                   required>
                            <div class="nik-info">
                                <small>NIK digunakan sebagai identitas resmi Anda. Pastikan memasukkan NIK yang valid sesuai KTP.</small>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Pilih Peran <span>*</span></label>
                            <div class="role-selection">
                                <div class="role-option">
                                    <input type="radio" id="role-buyer" name="role" value="buyer" 
                                           <?= ($_POST['role'] ?? 'buyer') == 'buyer' ? 'checked' : '' ?> required>
                                    <label for="role-buyer" class="role-label">
                                        <div class="role-icon">🛒</div>
                                        <div class="role-title">Pembeli</div>
                                        <div class="role-desc">Ingin membeli buku-buku berkualitas</div>
                                    </label>
                                </div>

                                <div class="role-option">
                                    <input type="radio" id="role-seller" name="role" value="seller"
                                           <?= ($_POST['role'] ?? '') == 'seller' ? 'checked' : '' ?>>
                                    <label for="role-seller" class="role-label">
                                        <div class="role-icon">🏪</div>
                                        <div class="role-title">Penjual</div>
                                        <div class="role-desc">Ingin menjual buku dan mengelola toko</div>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Fields khusus untuk Seller -->
                        <div id="sellerFields" class="seller-fields" style="display: none;">
                            <h4>Informasi Bank (Untuk Penjual)</h4>
                            <div class="form-group">
                                <label class="form-label">Nama Bank <span>*</span></label>
                                <select class="form-control" name="bank_name">
                                    <option value="">Pilih Bank</option>
                                    <option value="BCA" <?= ($_POST['bank_name'] ?? '') == 'BCA' ? 'selected' : '' ?>>BCA</option>
                                    <option value="Mandiri" <?= ($_POST['bank_name'] ?? '') == 'Mandiri' ? 'selected' : '' ?>>Mandiri</option>
                                    <option value="BNI" <?= ($_POST['bank_name'] ?? '') == 'BNI' ? 'selected' : '' ?>>BNI</option>
                                    <option value="BRI" <?= ($_POST['bank_name'] ?? '') == 'BRI' ? 'selected' : '' ?>>BRI</option>
                                    <option value="Bank Syariah" <?= ($_POST['bank_name'] ?? '') == 'Bank Syariah' ? 'selected' : '' ?>>Bank Syariah</option>
                                    <option value="Bank Lainnya" <?= ($_POST['bank_name'] ?? '') == 'Bank Lainnya' ? 'selected' : '' ?>>Bank Lainnya</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Nomor Rekening <span>*</span></label>
                                <input type="text" class="form-control" name="bank_account" 
                                       placeholder="Contoh: 1234567890"
                                       value="<?= htmlspecialchars($_POST['bank_account'] ?? '') ?>">
                                <small style="color: var(--gray); font-size: 12px; display: block; margin-top: 5px;">
                                    Untuk menerima pembayaran dari pembeli
                                </small>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Nomor Telepon</label>
                            <input type="tel" class="form-control" name="phone" 
                                   value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" 
                                   placeholder="0812-3456-7890">
                        </div>

                        <div class="form-group">
                            <label class="form-label">Alamat</label>
                            <textarea class="form-control" name="address" rows="3" 
                                      placeholder="Masukkan alamat lengkap"><?= htmlspecialchars($_POST['address'] ?? '') ?></textarea>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Password <span>*</span></label>
                            <div class="password-toggle">
                                <input type="password" class="form-control" name="password" 
                                       id="password" placeholder="Minimal 6 karakter" required>
                                <button type="button" class="toggle-btn" onclick="togglePassword('password')">
                                    👁️
                                </button>
                            </div>
                            <div class="password-strength">
                                <div class="strength-bar" id="passwordStrength"></div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Konfirmasi Password <span>*</span></label>
                            <div class="password-toggle">
                                <input type="password" class="form-control" name="confirm_password" 
                                       id="confirmPassword" placeholder="Ulangi password" required>
                                <button type="button" class="toggle-btn" onclick="togglePassword('confirmPassword')">
                                    👁️
                                </button>
                            </div>
                            <div id="passwordMatch"></div>
                        </div>

                        <div class="form-group" style="font-size: 12px; color: var(--gray);">
                            <label>
                                <input type="checkbox" required>
                                Saya menyetujui <a href="#" style="color: var(--primary);">Syarat & Ketentuan</a> dan <a href="#" style="color: var(--primary);">Kebijakan Privasi</a>
                            </label>
                        </div>

                        <button type="submit" class="btn-primary" style="width: 100%;">
                            📝 Daftar Sekarang
                        </button>
                    </form>
                <?php endif; ?>

                <div class="links">
                    <div class="login-link">
                        Sudah punya akun? <a href="login.php">Login di sini</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Toggle password visibility
        function togglePassword(fieldId) {
            const field = document.getElementById(fieldId);
            const btn = field.nextElementSibling;
            
            if (field.type === 'password') {
                field.type = 'text';
                btn.textContent = '🙈';
            } else {
                field.type = 'password';
                btn.textContent = '👁️';
            }
        }

        // Password strength checker
        document.getElementById('password').addEventListener('input', function() {
            const password = this.value;
            const strengthBar = document.getElementById('passwordStrength');
            let strength = 0;
            
            if (password.length >= 6) strength++;
            if (password.length >= 8) strength++;
            if (/[A-Z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^A-Za-z0-9]/.test(password)) strength++;
            
            // Update strength bar
            if (password.length === 0) {
                strengthBar.style.width = '0';
                strengthBar.className = 'strength-bar';
            } else if (strength <= 2) {
                strengthBar.style.width = '33%';
                strengthBar.className = 'strength-bar strength-weak';
            } else if (strength <= 4) {
                strengthBar.style.width = '66%';
                strengthBar.className = 'strength-bar strength-medium';
            } else {
                strengthBar.style.width = '100%';
                strengthBar.className = 'strength-bar strength-strong';
            }
        });

        // Password confirmation check
        function checkPasswordMatch() {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            const matchDiv = document.getElementById('passwordMatch');
            
            if (confirmPassword.length === 0) {
                matchDiv.innerHTML = '';
                return;
            }
            
            if (password === confirmPassword) {
                matchDiv.innerHTML = '<span style="color: var(--success); font-size: 12px;">✓ Password cocok</span>';
            } else {
                matchDiv.innerHTML = '<span style="color: var(--danger); font-size: 12px;">✗ Password tidak cocok</span>';
            }
        }

        document.getElementById('password').addEventListener('input', checkPasswordMatch);
        document.getElementById('confirmPassword').addEventListener('input', checkPasswordMatch);

        // Format NIK input (hanya angka, maksimal 16 digit)
        document.getElementById('nik').addEventListener('input', function(e) {
            this.value = this.value.replace(/\D/g, '').slice(0, 16);
        });

        // Tampilkan field khusus untuk seller
        function toggleSellerFields() {
            const sellerFields = document.getElementById('sellerFields');
            const sellerRadio = document.getElementById('role-seller');
            
            if (sellerRadio && sellerRadio.checked) {
                sellerFields.style.display = 'block';
                
                // Buat field required
                sellerFields.querySelectorAll('input, select').forEach(field => {
                    field.required = true;
                });
            } else {
                sellerFields.style.display = 'none';
                
                // Hapus required
                sellerFields.querySelectorAll('input, select').forEach(field => {
                    field.required = false;
                });
            }
        }

        // Add event listeners to role radios
        document.querySelectorAll('input[name="role"]').forEach(radio => {
            radio.addEventListener('change', toggleSellerFields);
        });

        // Trigger initial check
        if (document.getElementById('registerForm')) {
            toggleSellerFields();
        }

        // Form validation
        if (document.getElementById('registerForm')) {
            document.getElementById('registerForm').addEventListener('submit', function(e) {
                const password = document.getElementById('password').value;
                const confirmPassword = document.getElementById('confirmPassword').value;
                const nik = document.getElementById('nik').value;
                
                if (password.length < 6) {
                    e.preventDefault();
                    alert('Password minimal 6 karakter!');
                    return false;
                }
                
                if (password !== confirmPassword) {
                    e.preventDefault();
                    alert('Konfirmasi password tidak cocok!');
                    return false;
                }
                
                // Validasi NIK (harus 16 digit angka)
                if (!/^\d{16}$/.test(nik)) {
                    e.preventDefault();
                    alert('NIK harus 16 digit angka!');
                    return false;
                }
                
                // Validasi seller
                const role = document.querySelector('input[name="role"]:checked').value;
                if (role === 'seller') {
                    const bankName = document.querySelector('select[name="bank_name"]').value;
                    const bankAccount = document.querySelector('input[name="bank_account"]').value;
                    
                    if (!bankName) {
                        e.preventDefault();
                        alert('Silakan pilih nama bank!');
                        return false;
                    }
                    
                    if (!bankAccount.trim()) {
                        e.preventDefault();
                        alert('Nomor rekening wajib diisi untuk penjual!');
                        return false;
                    }
                }
                
                const roleSelected = document.querySelector('input[name="role"]:checked');
                if (!roleSelected) {
                    e.preventDefault();
                    alert('Silakan pilih peran (Pembeli atau Penjual)!');
                    return false;
                }
            });
        }

        // Auto-focus first field
        document.addEventListener('DOMContentLoaded', function() {
            const firstInput = document.querySelector('input[name="full_name"]');
            if (firstInput) firstInput.focus();
        });

        // Format phone input
        document.querySelector('input[name="phone"]')?.addEventListener('input', function(e) {
            this.value = this.value.replace(/\D/g, '');
        });

        // Format bank account input
        document.querySelector('input[name="bank_account"]')?.addEventListener('input', function(e) {
            this.value = this.value.replace(/\D/g, '');
        });
    </script>
</body>
</html>