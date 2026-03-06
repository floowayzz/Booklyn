<?php
// booklyn/seller/profile.php
require_once '../includes/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'seller') {
    header("Location: ../auth/login.php");
    exit();
}

$seller_id = $_SESSION['user_id'];

// Query data penjual
$seller_info = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM users WHERE id = $seller_id"));

// Query statistik penjual
$totalProducts = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM products WHERE seller_id = $seller_id"))['total'];
$totalOrders = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM orders WHERE seller_id = $seller_id"))['total'];
$totalRevenue = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(total_price) as revenue FROM orders WHERE seller_id = $seller_id AND status = 'completed'"))['revenue'] ?? 0;

// Mode edit - default false
$edit_mode = isset($_GET['edit']) && $_GET['edit'] == 'true';

// Proses update profil jika ada data POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = mysqli_real_escape_string($conn, $_POST['full_name']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    $errors = [];
    $success_message = '';
    
    // Validasi
    if (empty($full_name)) {
        $errors[] = "Nama lengkap harus diisi";
    }
    
    if (empty($email)) {
        $errors[] = "Email harus diisi";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Format email tidak valid";
    }
    
    // Cek jika email sudah digunakan oleh user lain
    $check_email = mysqli_query($conn, "SELECT id FROM users WHERE email = '$email' AND id != $seller_id");
    if (mysqli_num_rows($check_email) > 0) {
        $errors[] = "Email sudah digunakan oleh pengguna lain";
    }
    
    // Jika ada perubahan password
    $password_changed = false;
    if (!empty($current_password) || !empty($new_password) || !empty($confirm_password)) {
        if (empty($current_password)) {
            $errors[] = "Password saat ini harus diisi untuk mengganti password";
        } elseif (!password_verify($current_password, $seller_info['password'])) {
            $errors[] = "Password saat ini salah";
        }
        
        if (empty($new_password)) {
            $errors[] = "Password baru harus diisi";
        } elseif (strlen($new_password) < 6) {
            $errors[] = "Password baru minimal 6 karakter";
        }
        
        if ($new_password !== $confirm_password) {
            $errors[] = "Konfirmasi password tidak cocok";
        }
        
        $password_changed = true;
    }
    
    // Jika tidak ada error, lakukan update
    if (empty($errors)) {
        if ($password_changed) {
            // Update dengan password baru
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $update_query = "UPDATE users SET full_name = '$full_name', email = '$email', password = '$hashed_password' WHERE id = $seller_id";
        } else {
            // Update tanpa password
            $update_query = "UPDATE users SET full_name = '$full_name', email = '$email' WHERE id = $seller_id";
        }
        
        if (mysqli_query($conn, $update_query)) {
            $success_message = "Profil berhasil diperbarui!";
            
            // Update session
            $_SESSION['full_name'] = $full_name;
            $_SESSION['email'] = $email;
            
            // Refresh data penjual
            $seller_info = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM users WHERE id = $seller_id"));
            
            // Keluar dari mode edit
            $edit_mode = false;
        } else {
            $errors[] = "Gagal memperbarui profil: " . mysqli_error($conn);
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Penjual - Booklyn</title>
    <style>
        :root {
            --sidebar-bg: #1a2235;
            --sidebar-active: #5e5ce6;
            --sidebar-text: #8e9aaf;
            --bg-body: #f4f7fe;
            --card-bg: #ffffff;
            --text-main: #2d3436;
            --text-muted: #636e72;
            --border-color: #edf2f7;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', 'Segoe UI', sans-serif; }
        body { background: var(--bg-body); display: flex; min-height: 100vh; color: var(--text-main); }
        
        /* SIDEBAR */
        .sidebar { width: 260px; background: var(--sidebar-bg); color: white; position: fixed; height: 100vh; display: flex; flex-direction: column; z-index: 1000; }
        
        /* LOGO & USER SECTION */
        .sidebar-header { padding: 30px 20px; border-bottom: 1px solid rgba(255,255,255,0.05); text-align: center; }
        .logo h2 { font-weight: 800; letter-spacing: 2px; text-transform: uppercase; color: #fff; font-size: 22px; margin-bottom: 20px; }
        
        .user-pill {
            background: rgba(255, 255, 255, 0.05);
            padding: 12px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            gap: 12px;
            text-align: left;
        }
        .avatar-circle {
            width: 35px;
            height: 35px;
            background: var(--sidebar-active);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 14px;
            color: white;
        }
        .user-info-text b { display: block; font-size: 13px; color: white; }
        .user-info-text span { font-size: 11px; color: var(--sidebar-text); }

        /* NAV MENU */
        .nav-menu { padding: 20px 15px; flex-grow: 1; }
        .nav-item { 
            display: flex; align-items: center; padding: 12px 18px; 
            color: var(--sidebar-text); text-decoration: none; border-radius: 12px; 
            margin-bottom: 8px; transition: 0.3s; font-weight: 500; font-size: 14px;
        }
        .nav-item:hover { color: white; background: rgba(255,255,255,0.05); }
        .nav-item.active { background: var(--sidebar-active); color: white; box-shadow: 0 4px 15px rgba(94, 92, 230, 0.3); }

        .sidebar-footer { padding: 20px; border-top: 1px solid rgba(255,255,255,0.05); }
        
        /* MAIN CONTENT */
        .main-content { flex: 1; margin-left: 260px; padding: 30px 40px; }
        .top-header { 
            display: flex; 
            justify-content: space-between; 
            align-items: center;
            margin-bottom: 30px; 
        }
        .page-title h1 { 
            font-size: 28px; 
            font-weight: 700; 
            margin-bottom: 10px;
            color: var(--text-main);
        }
        .page-title p { 
            color: var(--text-muted); 
            font-size: 15px;
        }
        
        /* Profile Container */
        .profile-center {
            max-width: 600px;
            margin: 0 auto;
        }
        
        /* Card Styling */
        .profile-card {
            background: white;
            padding: 40px;
            border-radius: 20px;
            border: 1px solid var(--border-color);
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            position: relative;
            overflow: hidden;
        }
        
        .profile-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--sidebar-active), #7c7aff);
        }
        
        .profile-card::after {
            content: '👤';
            position: absolute;
            top: 20px;
            right: 20px;
            font-size: 32px;
            opacity: 0.1;
        }
        
        /* View Mode */
        .profile-header {
            display: flex;
            align-items: center;
            margin-bottom: 40px;
            padding-bottom: 20px;
            border-bottom: 1px solid var(--border-color);
        }
        
        .profile-avatar-large {
            width: 100px;
            height: 100px;
            background: linear-gradient(135deg, var(--sidebar-active), #7c7aff);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 40px;
            color: white;
            margin-right: 25px;
            box-shadow: 0 8px 20px rgba(94, 92, 230, 0.3);
        }
        
        .profile-info {
            flex: 1;
        }
        
        .profile-name-large {
            font-size: 28px;
            font-weight: 700;
            color: var(--text-main);
            margin-bottom: 5px;
            line-height: 1.2;
        }
        
        .profile-email {
            font-size: 16px;
            color: var(--text-muted);
            margin-bottom: 10px;
        }
        
        .profile-id {
            display: inline-block;
            background: #f8f9fa;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            color: var(--text-muted);
            font-weight: 600;
        }
        
        /* Stats Section */
        .profile-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-bottom: 40px;
            background: #f8fafc;
            padding: 20px;
            border-radius: 15px;
        }
        
        .stat-item {
            text-align: center;
        }
        
        .stat-value {
            font-size: 24px;
            font-weight: 700;
            color: var(--sidebar-active);
            display: block;
            margin-bottom: 5px;
        }
        
        .stat-label {
            font-size: 12px;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        /* Details Section */
        .profile-details {
            display: grid;
            gap: 25px;
            margin-bottom: 40px;
        }
        
        .detail-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px dashed var(--border-color);
        }
        
        .detail-item:last-child {
            border-bottom: none;
        }
        
        .detail-label {
            color: var(--text-muted);
            font-size: 14px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .detail-value {
            font-weight: 600;
            color: var(--text-main);
            font-size: 14px;
            text-align: right;
        }
        
        .password-hash {
            font-family: 'Courier New', monospace;
            font-size: 12px;
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            padding: 10px 15px;
            border-radius: 8px;
            color: #495057;
            border: 1px dashed #dee2e6;
            max-width: 250px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .password-hash:hover {
            background: #e9ecef;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        /* Edit Mode */
        .form-header {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .form-header h3 {
            font-size: 24px;
            color: var(--text-main);
            margin-bottom: 10px;
        }
        
        .form-header p {
            color: var(--text-muted);
            font-size: 14px;
        }
        
        .form-group {
            margin-bottom: 25px;
        }
        
        .form-label {
            display: block;
            margin-bottom: 10px;
            color: var(--text-main);
            font-weight: 500;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .form-control {
            width: 100%;
            padding: 14px 18px;
            border: 1px solid var(--border-color);
            border-radius: 10px;
            font-size: 15px;
            color: var(--text-main);
            background: white;
            transition: all 0.3s ease;
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--sidebar-active);
            box-shadow: 0 0 0 3px rgba(94, 92, 230, 0.1);
        }
        
        .form-note {
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 8px;
            font-style: italic;
        }
        
        /* Buttons */
        .action-buttons {
            display: grid;
            gap: 15px;
            margin-top: 30px;
        }
        
        .btn-primary {
            padding: 16px;
            background: var(--sidebar-active);
            color: white;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            font-weight: 600;
            font-size: 16px;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            text-decoration: none;
        }
        
        .btn-primary:hover {
            opacity: 0.9;
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(94, 92, 230, 0.3);
        }
        
        .btn-secondary {
            padding: 16px;
            background: #6c757d;
            color: white;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            font-weight: 600;
            font-size: 16px;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            text-decoration: none;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
            transform: translateY(-2px);
        }
        
        .btn-outline {
            padding: 16px;
            background: transparent;
            color: var(--sidebar-active);
            border: 2px solid var(--sidebar-active);
            border-radius: 12px;
            cursor: pointer;
            font-weight: 600;
            font-size: 16px;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            text-decoration: none;
        }
        
        .btn-outline:hover {
            background: rgba(94, 92, 230, 0.1);
            transform: translateY(-2px);
        }
        
        /* Messages */
        .message-container {
            margin-bottom: 30px;
        }
        
        .alert {
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            animation: slideDown 0.3s ease;
        }
        
        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .alert ul {
            margin: 10px 0 0 20px;
        }
        
        .alert li {
            margin-bottom: 5px;
        }
        
        /* Copy Button */
        .copy-btn {
            background: var(--sidebar-active);
            border: none;
            padding: 6px 12px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 12px;
            color: white;
            margin-left: 10px;
            transition: all 0.3s ease;
        }
        
        .copy-btn:hover {
            opacity: 0.9;
            transform: translateY(-1px);
        }
        
        /* Icons */
        .icon {
            font-size: 16px;
        }
        
        /* Toggle Mode Button */
        .mode-toggle {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--sidebar-active);
            text-decoration: none;
            font-weight: 600;
            padding: 12px 20px;
            border-radius: 10px;
            background: rgba(94, 92, 230, 0.1);
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
        }
        
        .mode-toggle:hover {
            background: rgba(94, 92, 230, 0.2);
            transform: translateY(-2px);
        }
        
        @media (max-width: 768px) {
            .main-content {
                padding: 20px;
                margin-left: 0;
            }
            
            .sidebar {
                display: none;
            }
            
            .profile-card {
                padding: 30px 20px;
            }
            
            .profile-avatar-large {
                width: 80px;
                height: 80px;
                font-size: 32px;
                margin-right: 20px;
            }
            
            .profile-name-large {
                font-size: 24px;
            }
            
            .profile-stats {
                grid-template-columns: 1fr;
                gap: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <div class="sidebar-header">
            <div class="logo"><h2>BOOKLYN</h2></div>
            <div class="user-pill">
                <div class="avatar-circle">
                    <?= strtoupper(substr($_SESSION['full_name'], 0, 1)) ?>
                </div>
                <div class="user-info-text">
                    <b><?= htmlspecialchars(explode(' ', $_SESSION['full_name'])[0]) ?></b>
                    <span>Penjual</span>
                </div>
            </div>
        </div>

        <nav class="nav-menu">
            <a href="index.php" class="nav-item">📊 Dashboard</a>
            <a href="products.php" class="nav-item">📚 Produk Saya</a>
            <a href="orders.php" class="nav-item">📦 Pesanan</a>
            <a href="sellers.php" class="nav-item">👥 Daftar Penjual</a>
            <a href="reports.php" class="nav-item">📈 Laporan</a>
            <a href="chat.php" class="nav-item">💬 Chat</a>
            <a href="profile.php" class="nav-item active">👤 Profil Saya</a>
            <a href="help.php" class="nav-item">❓ Bantuan</a>
        </nav>

        <div class="sidebar-footer">
            <a href="../auth/logout.php" class="nav-item" style="margin-bottom:0;">🚪 Keluar</a>
        </div>
    </div>
    
    <div class="main-content">
        <div class="top-header">
            <div class="page-title">
                <h1>Profil Saya 👤</h1>
                <p><?= $edit_mode ? 'Edit informasi profil Anda' : 'Informasi lengkap akun dan statistik penjualan' ?></p>
            </div>
            
            <?php if (!$edit_mode): ?>
            <button class="mode-toggle" onclick="window.location.href='?edit=true'">
                <span class="icon">✏️</span>
                Edit Profil
            </button>
            <?php else: ?>
            <button class="mode-toggle" onclick="window.location.href='profile.php'">
                <span class="icon">👁️</span>
                Lihat Profil
            </button>
            <?php endif; ?>
        </div>
        
        <div class="message-container">
            <?php if (isset($success_message)): ?>
                <div class="alert alert-success">
                    <?= $success_message ?>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <strong>Terjadi kesalahan:</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?= $error ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="profile-center">
            <div class="profile-card">
                <?php if (!$edit_mode): ?>
                    <!-- MODE VIEW: Tampilkan profil -->
                    <div class="profile-header">
                        <div class="profile-avatar-large">
                            <?= strtoupper(substr($seller_info['full_name'], 0, 1)) ?>
                        </div>
                        <div class="profile-info">
                            <div class="profile-name-large"><?= htmlspecialchars($seller_info['full_name']) ?></div>
                            <div class="profile-email"><?= htmlspecialchars($seller_info['email']) ?></div>
                            <span class="profile-id">ID: #<?= $seller_info['id'] ?></span>
                        </div>
                    </div>
                    
                    <!-- Stats Section -->
                    <div class="profile-stats">
                        <div class="stat-item">
                            <span class="stat-value"><?= $totalProducts ?></span>
                            <span class="stat-label">Total Produk</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-value"><?= $totalOrders ?></span>
                            <span class="stat-label">Total Pesanan</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-value">Rp <?= number_format($totalRevenue, 0, ',', '.') ?></span>
                            <span class="stat-label">Total Pendapatan</span>
                        </div>
                    </div>
                    
                    <!-- Details Section -->
                    <div class="profile-details">
                        <div class="detail-item">
                            <span class="detail-label">
                                <span class="icon">🆔</span>
                                ID Penjual
                            </span>
                            <span class="detail-value">#<?= $seller_info['id'] ?></span>
                        </div>
                        
                        <div class="detail-item">
                            <span class="detail-label">
                                <span class="icon">📧</span>
                                Email
                            </span>
                            <span class="detail-value"><?= htmlspecialchars($seller_info['email']) ?></span>
                        </div>
                        
                        <div class="detail-item">
                            <span class="detail-label">
                                <span class="icon">🔒</span>
                                Password Hash
                            </span>
                            <span class="detail-value">
                                <span class="password-hash" id="passwordHash" title="Klik untuk melihat lengkap">
                                    <?= htmlspecialchars(substr($seller_info['password'], 0, 20)) ?>...
                                </span>
                                <button class="copy-btn" onclick="copyPasswordHash()">Salin</button>
                            </span>
                        </div>
                        
                        <div class="detail-item">
                            <span class="detail-label">
                                <span class="icon">📅</span>
                                Bergabung
                            </span>
                            <span class="detail-value"><?= date('d M Y', strtotime($seller_info['created_at'])) ?></span>
                        </div>
                    </div>
                    
                    <div class="action-buttons">
                        <a href="?edit=true" class="btn-primary">
                            <span class="icon">✏️</span>
                            Edit Profil
                        </a>
                        <a href="index.php" class="btn-secondary">
                            <span class="icon">←</span>
                            Kembali ke Dashboard
                        </a>
                    </div>
                    
                <?php else: ?>
                    <!-- MODE EDIT: Tampilkan form edit -->
                    <div class="form-header">
                        <h3>✏️ Edit Profil</h3>
                        <p>Perbarui informasi profil Anda</p>
                    </div>
                    
                    <form method="POST" action="">
                        <div class="form-group">
                            <label class="form-label">
                                <span class="icon">👤</span>
                                Nama Lengkap
                            </label>
                            <input type="text" class="form-control" name="full_name" 
                                   value="<?= htmlspecialchars($seller_info['full_name']) ?>" 
                                   required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">
                                <span class="icon">📧</span>
                                Email
                            </label>
                            <input type="email" class="form-control" name="email" 
                                   value="<?= htmlspecialchars($seller_info['email']) ?>" 
                                   required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">
                                <span class="icon">🔒</span>
                                Password Saat Ini
                            </label>
                            <input type="password" class="form-control" name="current_password" 
                                   placeholder="Masukkan password saat ini untuk verifikasi">
                            <p class="form-note">Wajib diisi jika ingin mengubah password</p>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">
                                <span class="icon">🔄</span>
                                Password Baru
                            </label>
                            <input type="password" class="form-control" name="new_password" 
                                   placeholder="Minimal 6 karakter">
                            <p class="form-note">Kosongkan jika tidak ingin mengubah password</p>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">
                                <span class="icon">✓</span>
                                Konfirmasi Password Baru
                            </label>
                            <input type="password" class="form-control" name="confirm_password" 
                                   placeholder="Ulangi password baru">
                        </div>
                        
                        <div class="action-buttons">
                            <button type="submit" class="btn-primary">
                                <span class="icon">💾</span>
                                Simpan Perubahan
                            </button>
                            
                            <a href="profile.php" class="btn-secondary">
                                <span class="icon">✕</span>
                                Batalkan
                            </a>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        <?php if (!$edit_mode): ?>
        // Fungsi untuk menyalin password hash (hanya di mode view)
        function copyPasswordHash() {
            const passwordHash = document.getElementById('passwordHash');
            const fullHash = "<?= htmlspecialchars($seller_info['password']) ?>";
            
            // Buat elemen textarea sementara
            const textarea = document.createElement('textarea');
            textarea.value = fullHash;
            document.body.appendChild(textarea);
            
            // Pilih dan salin teks
            textarea.select();
            document.execCommand('copy');
            
            // Hapus elemen sementara
            document.body.removeChild(textarea);
            
            // Tampilkan notifikasi
            const originalText = passwordHash.textContent;
            passwordHash.textContent = '✓ Disalin!';
            passwordHash.style.color = '#28a745';
            passwordHash.style.background = '#d4edda';
            
            // Kembalikan ke tampilan asli setelah 2 detik
            setTimeout(() => {
                passwordHash.textContent = originalText;
                passwordHash.style.color = '#495057';
                passwordHash.style.background = 'linear-gradient(135deg, #f8f9fa, #e9ecef)';
            }, 2000);
        }
        
        // Toggle tampilan full hash saat diklik
        document.getElementById('passwordHash').addEventListener('click', function() {
            const fullHash = "<?= htmlspecialchars($seller_info['password']) ?>";
            if (this.textContent.includes('...')) {
                this.textContent = fullHash;
                this.style.whiteSpace = 'normal';
                this.style.wordBreak = 'break-all';
                this.style.maxWidth = 'none';
            } else {
                this.textContent = fullHash.substring(0, 20) + '...';
                this.style.whiteSpace = 'nowrap';
                this.style.wordBreak = 'normal';
                this.style.maxWidth = '250px';
            }
        });
        <?php endif; ?>
        
        // Animasi saat halaman dimuat
        document.addEventListener('DOMContentLoaded', function() {
            const profileCard = document.querySelector('.profile-card');
            profileCard.style.opacity = '0';
            profileCard.style.transform = 'translateY(20px)';
            
            setTimeout(() => {
                profileCard.style.transition = 'all 0.5s ease-out';
                profileCard.style.opacity = '1';
                profileCard.style.transform = 'translateY(0)';
            }, 100);
            
            // Auto-hide success message setelah 5 detik
            const successMessage = document.querySelector('.alert-success');
            if (successMessage) {
                setTimeout(() => {
                    successMessage.style.transition = 'opacity 0.5s';
                    successMessage.style.opacity = '0';
                    setTimeout(() => {
                        successMessage.style.display = 'none';
                    }, 500);
                }, 5000);
            }
        });
        
        // Validasi form sebelum submit
        const form = document.querySelector('form');
        if (form) {
            form.addEventListener('submit', function(e) {
                const currentPassword = form.querySelector('input[name="current_password"]');
                const newPassword = form.querySelector('input[name="new_password"]');
                const confirmPassword = form.querySelector('input[name="confirm_password"]');
                
                // Jika ada yang diisi di password baru, cek semuanya
                if (newPassword.value.trim() !== '' || confirmPassword.value.trim() !== '') {
                    if (currentPassword.value.trim() === '') {
                        e.preventDefault();
                        alert('Password saat ini harus diisi untuk mengubah password!');
                        currentPassword.focus();
                        return false;
                    }
                    
                    if (newPassword.value.length < 6) {
                        e.preventDefault();
                        alert('Password baru minimal 6 karakter!');
                        newPassword.focus();
                        return false;
                    }
                    
                    if (newPassword.value !== confirmPassword.value) {
                        e.preventDefault();
                        alert('Konfirmasi password tidak cocok!');
                        confirmPassword.focus();
                        return false;
                    }
                }
            });
        }
    </script>
</body>
</html>