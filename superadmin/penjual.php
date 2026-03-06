<?php
// booklyn/superadmin/penjual.php

// 1. PERTAMA, require config.php untuk memulai session
require_once '../includes/config.php';

// 2. LANGSUNG CEK SESSION - ini harus di atas semua kode lainnya
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'superadmin') {
    header("Location: ../auth/login.php");
    exit();
}

// 3. HANYA JIKA sudah login sebagai superadmin, baru jalankan kode berikutnya

// Handle actions (Hapus)
if (isset($_GET['action'])) {
    $action = $_GET['action'];
    $id = $_GET['id'] ?? '';
    
    if ($action == 'delete' && $id) {
        // Cek status user sebelum menghapus
        $check_status = mysqli_query($conn, "SELECT status FROM users WHERE id = '$id' AND role != 'superadmin'");
        $user_data = mysqli_fetch_assoc($check_status);
        
        if ($user_data) {
            if ($user_data['status'] == 'online') {
                $_SESSION['error'] = "Tidak dapat menghapus penjual yang sedang online! Silakan tunggu sampai penjual offline.";
            } else {
                mysqli_query($conn, "DELETE FROM users WHERE id = '$id' AND role != 'superadmin'");
                $_SESSION['success'] = "Data penjual berhasil dihapus secara permanen.";
            }
        } else {
            $_SESSION['error'] = "Data penjual tidak ditemukan.";
        }
        header("Location: penjual.php");
        exit();
    }
}

// Handle update data penjual
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_seller'])) {
    $id = mysqli_real_escape_string($conn, $_POST['user_id']);
    $full_name = mysqli_real_escape_string($conn, $_POST['full_name']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $nik = mysqli_real_escape_string($conn, $_POST['nik']);
    $bank_name = mysqli_real_escape_string($conn, $_POST['bank_name']);
    $bank_account = mysqli_real_escape_string($conn, $_POST['bank_account']);
    
    // Validasi NIK (16 digit angka)
    if (!preg_match('/^\d{16}$/', $nik)) {
        $_SESSION['error'] = "NIK harus 16 digit angka!";
    } 
    // Validasi nomor rekening (minimal 10 digit angka)
    elseif (!preg_match('/^\d{10,}$/', $bank_account)) {
        $_SESSION['error'] = "Nomor rekening harus minimal 10 digit angka!";
    } else {
        // Cek apakah email sudah digunakan oleh user lain
        $check_email = mysqli_query($conn, "SELECT id FROM users WHERE email = '$email' AND id != '$id'");
        if (mysqli_num_rows($check_email) > 0) {
            $_SESSION['error'] = "Email sudah terdaftar oleh penjual lain!";
        } else {
            // Update password jika diisi
            if (!empty($_POST['new_password'])) {
                if ($_POST['new_password'] === $_POST['confirm_new_password']) {
                    $password = password_hash($_POST['new_password'], PASSWORD_DEFAULT);
                    $sql = "UPDATE users SET 
                            full_name = '$full_name', 
                            email = '$email', 
                            password = '$password',
                            nik = '$nik', 
                            bank_name = '$bank_name', 
                            bank_account = '$bank_account' 
                            WHERE id = '$id' AND role != 'superadmin'";
                } else {
                    $_SESSION['error'] = "Konfirmasi password baru tidak cocok!";
                }
            } else {
                $sql = "UPDATE users SET 
                        full_name = '$full_name', 
                        email = '$email', 
                        nik = '$nik', 
                        bank_name = '$bank_name', 
                        bank_account = '$bank_account' 
                        WHERE id = '$id' AND role != 'superadmin'";
            }
            
            if (isset($sql) && !isset($_SESSION['error'])) {
                if (mysqli_query($conn, $sql)) {
                    $_SESSION['success'] = "Data penjual berhasil diperbarui!";
                } else {
                    $_SESSION['error'] = "Gagal memperbarui data: " . mysqli_error($conn);
                }
            }
            
            if (!isset($_SESSION['error'])) {
                header("Location: penjual.php");
                exit();
            }
        }
    }
}

// Handle form submission tambah penjual
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_admin'])) {
    $full_name = mysqli_real_escape_string($conn, $_POST['full_name']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $nik = mysqli_real_escape_string($conn, $_POST['nik']);
    $bank_name = mysqli_real_escape_string($conn, $_POST['bank_name']);
    $bank_account = mysqli_real_escape_string($conn, $_POST['bank_account']);
    $pass = $_POST['password'];
    $confirm_pass = $_POST['confirm_password'];
    
    // Validasi NIK (16 digit angka)
    if (!preg_match('/^\d{16}$/', $nik)) {
        $_SESSION['error'] = "NIK harus 16 digit angka!";
    } 
    // Validasi nomor rekening (minimal 10 digit angka)
    elseif (!preg_match('/^\d{10,}$/', $bank_account)) {
        $_SESSION['error'] = "Nomor rekening harus minimal 10 digit angka!";
    }
    elseif ($pass !== $confirm_pass) {
        $_SESSION['error'] = "Konfirmasi password tidak cocok!";
    } else {
        $check = mysqli_query($conn, "SELECT id FROM users WHERE email = '$email'");
        if (mysqli_num_rows($check) > 0) {
            $_SESSION['error'] = "Email sudah terdaftar!";
        } else {
            $password = password_hash($pass, PASSWORD_DEFAULT);
            $role = 'seller';
            $status = 'offline';
            
            $sql = "INSERT INTO users (full_name, email, password, role, status, nik, bank_name, bank_account, created_at) 
                    VALUES ('$full_name', '$email', '$password', '$role', '$status', '$nik', '$bank_name', '$bank_account', NOW())";
            
            if (mysqli_query($conn, $sql)) {
                $_SESSION['success'] = "Penjual baru berhasil ditambahkan!";
                header("Location: penjual.php");
                exit();
            } else {
                $_SESSION['error'] = "Sistem gagal menambahkan penjual: " . mysqli_error($conn);
            }
        }
    }
}

// Get all users (penjual/seller)
$users = mysqli_query($conn, "SELECT * FROM users WHERE role IN ('seller', 'admin') ORDER BY created_at DESC");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Penjual - Booklyn</title>
    <style>
        :root {
            /* Warna Sidebar (Navy) */
            --sidebar-bg: #1a2235;
            --sidebar-active: #5e5ce6;
            --sidebar-text: #8e9aaf;
            
            /* Warna Konten (Putih) */
            --bg-body: #f4f7fe;
            --card-bg: #ffffff;
            --text-main: #2d3436;
            --text-muted: #636e72;
            --accent-green: #2ecc71;
            --border-color: #edf2f7;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', 'Segoe UI', sans-serif; }
        body { background: var(--bg-body); display: flex; min-height: 100vh; color: var(--text-main); }
        
        /* SIDEBAR */
        .sidebar { width: 260px; background: var(--sidebar-bg); color: white; position: fixed; height: 100vh; display: flex; flex-direction: column; z-index: 1000; }
        .logo { padding: 40px 20px; text-align: center; border-bottom: 1px solid rgba(255,255,255,0.05); }
        .logo h2 { font-weight: 800; letter-spacing: 2px; text-transform: uppercase; color: #fff; font-size: 24px; }
        .logo span { font-size: 12px; color: var(--sidebar-text); display: block; margin-top: 5px; }

        .nav-menu { padding: 20px 15px; flex-grow: 1; }
        .nav-item { 
            display: flex; align-items: center; padding: 12px 20px; 
            color: var(--sidebar-text); text-decoration: none; border-radius: 12px; 
            margin-bottom: 10px; transition: 0.3s; font-weight: 500;
        }
        .nav-item:hover { color: white; background: rgba(255,255,255,0.05); }
        .nav-item.active { background: var(--sidebar-active); color: white; box-shadow: 0 4px 15px rgba(94, 92, 230, 0.3); }

        .sidebar-footer { padding: 20px; border-top: 1px solid rgba(255,255,255,0.05); }
        .user-profile { display: flex; align-items: center; gap: 12px; margin-bottom: 20px; }
        .avatar-small { width: 35px; height: 35px; background: var(--sidebar-active); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 12px; }
        
        /* MAIN CONTENT */
        .main-content { flex: 1; margin-left: 260px; }
        .top-header { background: #ffffff; padding: 20px 40px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 10px rgba(0,0,0,0.02); position: sticky; top: 0; z-index: 999; }

        .search-container { position: relative; }
        .search-container input { padding: 10px 15px 10px 40px; border: 1px solid var(--border-color); border-radius: 10px; width: 250px; background: #f8fafc; outline: none; transition: 0.3s; }
        .search-container input:focus { width: 300px; border-color: var(--sidebar-active); background: #fff; }

        .btn-add { background: var(--sidebar-active); color: white; border: none; padding: 10px 20px; border-radius: 10px; cursor: pointer; font-weight: 600; transition: 0.3s; }
        .btn-add:hover { opacity: 0.9; transform: translateY(-1px); }

        .content-area { padding: 30px 40px; }

        /* User Cards */
        .user-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 25px; }
        .card { 
            background: var(--card-bg); border-radius: 20px; padding: 25px; 
            border: 1px solid var(--border-color); transition: 0.3s;
            position: relative; display: flex; flex-direction: column; align-items: center;
        }
        .card:hover { transform: translateY(-5px); box-shadow: 0 15px 30px rgba(0,0,0,0.05); border-color: var(--sidebar-active); }

        .status-badge { position: absolute; top: 15px; right: 15px; padding: 4px 10px; border-radius: 20px; font-size: 10px; font-weight: 700; text-transform: uppercase; }
        .status-online { background: #e6fffa; color: #319795; }
        .status-offline { background: #f7fafc; color: #718096; }

        .avatar-circle { 
            width: 70px; height: 70px; border-radius: 20px; 
            background: linear-gradient(135deg, #6366f1, #a855f7);
            display: flex; align-items: center; justify-content: center;
            color: white; font-size: 24px; font-weight: 800; margin-bottom: 15px;
        }

        .card-name { font-size: 1.1rem; font-weight: 700; margin-bottom: 5px; }
        .card-email { font-size: 0.85rem; color: var(--text-muted); margin-bottom: 10px; }

        /* Info NIK dan Rekening */
        .card-info { 
            width: 100%; 
            margin: 10px 0 15px; 
            padding: 12px 15px;
            background: #f8fafc;
            border-radius: 10px;
            border: 1px solid #edf2f7;
        }
        .info-row { display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 11px; }
        .info-label { color: var(--text-muted); min-width: 60px; }
        .info-value { font-weight: 600; color: var(--text-main); text-align: right; }

        .card-stats { display: flex; width: 100%; border-top: 1px solid var(--border-color); padding-top: 15px; margin-bottom: 15px; }
        .stat-item { flex: 1; text-align: center; }
        .stat-label { font-size: 10px; color: var(--text-muted); text-transform: uppercase; display: block; }
        .stat-value { font-size: 13px; font-weight: 600; }

        .card-actions { display: flex; gap: 10px; width: 100%; }
        .btn-action { flex: 1; padding: 10px; border-radius: 8px; font-size: 0.8rem; font-weight: 600; text-align: center; text-decoration: none; transition: 0.2s; cursor: pointer; border: none; }
        .btn-edit { background: #f0f3ff; color: var(--sidebar-active); }
        .btn-delete { background: #fff5f5; color: #ff4757; }
        .btn-delete:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            background: #fed7d7;
            color: #e53e3e;
            pointer-events: none;
        }
        .btn-delete.online {
            background: #fed7d7;
            color: #e53e3e;
            opacity: 0.7;
            cursor: not-allowed;
        }

        /* Modal */
        .modal { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.4); z-index: 2000; align-items: center; justify-content: center; backdrop-filter: blur(4px); }
        .modal-content { background: #fff; padding: 30px; border-radius: 20px; width: 450px; max-height: 90vh; overflow-y: auto; }
        .modal-lg { max-width: 600px; width: 90%; }
        .form-control { width: 100%; padding: 12px; margin: 8px 0 15px; border: 1px solid #ddd; border-radius: 10px; }
        .form-group { margin-bottom: 15px; }
        .error-message { 
            background: #fff5f5; 
            color: #e53e3e; 
            padding: 10px 15px; 
            border-radius: 8px; 
            margin-bottom: 15px; 
            border: 1px solid #fed7d7; 
            font-size: 13px;
        }
        .warning-message {
            background: #fff3cd;
            color: #856404;
            padding: 10px 15px;
            border-radius: 8px;
            margin-bottom: 15px;
            border: 1px solid #ffeeba;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* Password section */
        .password-section {
            background: #f8fafc;
            padding: 15px;
            border-radius: 10px;
            margin: 15px 0;
            border: 1px dashed #cbd5e0;
        }
        .password-toggle {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 10px;
        }
        .password-toggle input[type="checkbox"] {
            width: auto;
            margin-right: 5px;
        }

        /* Success message */
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 12px;
            border-radius: 10px;
            margin-bottom: 20px;
            border: 1px solid #c3e6cb;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <div class="logo">
            <h2>Booklyn</h2>
            <span>Super Admin</span>
        </div>
        <nav class="nav-menu">
            <a href="index.php" class="nav-item">📊 Dashboard</a>
            <a href="penjual.php" class="nav-item active">👑 Penjual</a>
            <a href="categories.php" class="nav-item">📂 Categories</a>
            <a href="reports.php" class="nav-item">📈 Reports</a>
            <a href="help.php" class="nav-item">❓ Help</a>
        </nav>
        <div class="sidebar-footer">
            <div class="user-profile">
                <div class="avatar-small">SU</div>
                <div>
                    <p style="font-size: 13px; font-weight: 600;">Super Admin</p>
                    <p style="font-size: 10px; color: var(--sidebar-text);">Administrator</p>
                </div>
            </div>
            <a href="../logout.php" class="nav-item" style="margin-bottom:0; font-size: 13px;">🚪 Sign Out</a>
        </div>
    </div>
    
    <div class="main-content">
        <div class="top-header">
            <div>
                <h1>Manajemen Penjual</h1>
                <p style="color: var(--text-muted); font-size: 12px;">Kelola akun admin dan penjual terdaftar</p>
            </div>
            
            <div style="display: flex; gap: 15px;">
                <div class="search-container">
                    <span style="position: absolute; left: 15px; top: 10px;">🔍</span>
                    <input type="text" id="searchInput" placeholder="Cari nama/email...">
                </div>
                <button onclick="openModal()" class="btn-add">+ Tambah Penjual</button>
            </div>
        </div>
        
        <div class="content-area">
            <?php if(isset($_SESSION['error'])): ?>
                <div class="error-message">
                    ⚠️ <?= $_SESSION['error']; unset($_SESSION['error']); ?>
                </div>
            <?php endif; ?>
            
            <?php if(isset($_SESSION['success'])): ?>
                <div class="success-message">
                    ✅ <?= $_SESSION['success']; unset($_SESSION['success']); ?>
                </div>
            <?php endif; ?>

            <div class="user-grid">
                <?php while($user = mysqli_fetch_assoc($users)): ?>
                <div class="card" data-search="<?= strtolower($user['full_name'] . ' ' . $user['email']) ?>">
                    <span class="status-badge <?= $user['status'] == 'online' ? 'status-online' : 'status-offline' ?>">
                        <?= $user['status'] ?>
                    </span>
                    
                    <div class="avatar-circle">
                        <?= strtoupper(substr($user['full_name'], 0, 1)) ?>
                    </div>
                    
                    <h3 class="card-name"><?= htmlspecialchars($user['full_name']) ?></h3>
                    <p class="card-email"><?= htmlspecialchars($user['email']) ?></p>
                    
                    <!-- Informasi NIK dan Rekening -->
                    <div class="card-info">
                        <div class="info-row">
                            <span class="info-label">NIK:</span>
                            <span class="info-value"><?= htmlspecialchars($user['nik'] ?? '-') ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Bank:</span>
                            <span class="info-value"><?= htmlspecialchars($user['bank_name'] ?? '-') ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Rekening:</span>
                            <span class="info-value"><?= htmlspecialchars($user['bank_account'] ?? '-') ?></span>
                        </div>
                    </div>
                    
                    <div class="card-stats">
                        <div class="stat-item">
                            <span class="stat-label">Role</span>
                            <span class="stat-value"><?= ucfirst($user['role']) ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Account ID</span>
                            <span class="stat-value">#<?= $user['id'] ?></span>
                        </div>
                    </div>

                    <div class="card-actions">
                        <?php if($user['status'] == 'online'): ?>
                            <button onclick="showDeleteWarning(<?= $user['id'] ?>)" class="btn-action btn-delete online" disabled title="Tidak dapat menghapus penjual yang sedang online">
                                🔒 Hapus (Online)
                            </button>
                        <?php else: ?>
                            <a href="?action=delete&id=<?= $user['id'] ?>" class="btn-action btn-delete" onclick="return confirm('Hapus penjual ini?')">Hapus</a>
                        <?php endif; ?>
                        <button onclick='openEditModal(<?= json_encode($user) ?>)' class="btn-action btn-edit">Edit Akun</button>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Penjual -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <h2 style="margin-bottom: 5px;">Tambah Penjual Baru</h2>
            <p style="color: var(--text-muted); font-size: 12px; margin-bottom: 20px;">Daftarkan akun penjual baru ke sistem.</p>
            
            <form method="POST" id="addSellerForm">
                <div class="form-group">
                    <label style="font-size: 12px; font-weight: 600;">Nama Lengkap *</label>
                    <input type="text" name="full_name" class="form-control" placeholder="Nama lengkap penjual" required>
                </div>
                
                <div class="form-group">
                    <label style="font-size: 12px; font-weight: 600;">Email Bisnis *</label>
                    <input type="email" name="email" class="form-control" placeholder="email@bisnis.com" required>
                </div>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 15px;">
                    <div class="form-group">
                        <label style="font-size: 12px; font-weight: 600;">NIK *</label>
                        <input type="text" name="nik" class="form-control" placeholder="16 digit angka" required maxlength="16" pattern="\d{16}" title="NIK harus 16 digit angka">
                        <small style="color: #718096; font-size: 10px;">16 digit angka</small>
                    </div>
                    <div class="form-group">
                        <label style="font-size: 12px; font-weight: 600;">Bank *</label>
                        <select name="bank_name" class="form-control" required>
                            <option value="">Pilih Bank</option>
                            <option value="BCA">BCA</option>
                            <option value="Mandiri">Mandiri</option>
                            <option value="BNI">BNI</option>
                            <option value="BRI">BRI</option>
                            <option value="BSI">BSI</option>
                            <option value="CIMB">CIMB</option>
                            <option value="Danamon">Danamon</option>
                            <option value="Bank Lainnya">Bank Lainnya</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label style="font-size: 12px; font-weight: 600;">Nomor Rekening *</label>
                    <input type="text" name="bank_account" class="form-control" placeholder="Contoh: 1234567890" required pattern="\d{10,}" title="Minimal 10 digit angka">
                    <small style="color: #718096; font-size: 10px;">Minimal 10 digit angka</small>
                </div>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 15px;">
                    <div class="form-group">
                        <label style="font-size: 12px; font-weight: 600;">Password *</label>
                        <input type="password" name="password" class="form-control" required minlength="6">
                    </div>
                    <div class="form-group">
                        <label style="font-size: 12px; font-weight: 600;">Konfirmasi *</label>
                        <input type="password" name="confirm_password" class="form-control" required minlength="6">
                    </div>
                </div>
                
                <div style="display: flex; gap: 10px; margin-top: 10px;">
                    <button type="submit" name="add_admin" class="btn-add" style="flex: 2;">Simpan Data</button>
                    <button type="button" onclick="closeModal()" class="btn-action" style="flex: 1; background: #eee; color: #555;">Batal</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Penjual -->
    <div id="editModal" class="modal">
        <div class="modal-content modal-lg">
            <h2 style="margin-bottom: 5px;">Edit Data Penjual</h2>
            <p style="color: var(--text-muted); font-size: 12px; margin-bottom: 20px;">Perbarui informasi akun penjual.</p>
            
            <form method="POST" id="editSellerForm">
                <input type="hidden" name="user_id" id="edit_user_id">
                
                <div class="form-group">
                    <label style="font-size: 12px; font-weight: 600;">Nama Lengkap *</label>
                    <input type="text" name="full_name" id="edit_full_name" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label style="font-size: 12px; font-weight: 600;">Email Bisnis *</label>
                    <input type="email" name="email" id="edit_email" class="form-control" required>
                </div>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 15px;">
                    <div class="form-group">
                        <label style="font-size: 12px; font-weight: 600;">NIK *</label>
                        <input type="text" name="nik" id="edit_nik" class="form-control" required maxlength="16" pattern="\d{16}" title="NIK harus 16 digit angka">
                        <small style="color: #718096; font-size: 10px;">16 digit angka</small>
                    </div>
                    <div class="form-group">
                        <label style="font-size: 12px; font-weight: 600;">Bank *</label>
                        <select name="bank_name" id="edit_bank_name" class="form-control" required>
                            <option value="">Pilih Bank</option>
                            <option value="BCA">BCA</option>
                            <option value="Mandiri">Mandiri</option>
                            <option value="BNI">BNI</option>
                            <option value="BRI">BRI</option>
                            <option value="BSI">BSI</option>
                            <option value="CIMB">CIMB</option>
                            <option value="Danamon">Danamon</option>
                            <option value="Bank Lainnya">Bank Lainnya</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label style="font-size: 12px; font-weight: 600;">Nomor Rekening *</label>
                    <input type="text" name="bank_account" id="edit_bank_account" class="form-control" required pattern="\d{10,}" title="Minimal 10 digit angka">
                    <small style="color: #718096; font-size: 10px;">Minimal 10 digit angka</small>
                </div>
                
                <!-- Bagian Password (Opsional) -->
                <div class="password-section">
                    <div class="password-toggle">
                        <input type="checkbox" id="change_password" onchange="togglePasswordFields()">
                        <label for="change_password" style="font-size: 13px; font-weight: 600;">Ubah Password (Opsional)</label>
                    </div>
                    
                    <div id="password_fields" style="display: none;">
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 15px;">
                            <div class="form-group">
                                <label style="font-size: 12px; font-weight: 600;">Password Baru</label>
                                <input type="password" name="new_password" id="new_password" class="form-control" minlength="6">
                            </div>
                            <div class="form-group">
                                <label style="font-size: 12px; font-weight: 600;">Konfirmasi Password Baru</label>
                                <input type="password" name="confirm_new_password" id="confirm_new_password" class="form-control" minlength="6">
                            </div>
                        </div>
                    </div>
                </div>
                
                <div style="display: flex; gap: 10px; margin-top: 10px;">
                    <button type="submit" name="update_seller" class="btn-add" style="flex: 2;">Update Data</button>
                    <button type="button" onclick="closeEditModal()" class="btn-action" style="flex: 1; background: #eee; color: #555;">Batal</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Peringatan Delete Online -->
    <div id="deleteWarningModal" class="modal">
        <div class="modal-content" style="width: 380px; text-align: center;">
            <div style="font-size: 48px; margin-bottom: 15px;">🔒</div>
            <h3 style="margin-bottom: 10px;">Tidak Dapat Menghapus</h3>
            <p style="color: var(--text-muted); font-size: 13px; margin-bottom: 20px;">
                Penjual sedang dalam status online. Silakan tunggu sampai penjual offline untuk melakukan penghapusan.
            </p>
            <button onclick="closeDeleteWarning()" class="btn-add" style="width: 100%;">Mengerti</button>
        </div>
    </div>

    <script>
        // Fungsi untuk modal Tambah
        function openModal() { 
            document.getElementById('addModal').style.display = 'flex'; 
            document.getElementById('addSellerForm').reset();
        }
        
        function closeModal() { 
            document.getElementById('addModal').style.display = 'none'; 
        }

        // Fungsi untuk modal Edit
        function openEditModal(user) {
            document.getElementById('edit_user_id').value = user.id;
            document.getElementById('edit_full_name').value = user.full_name;
            document.getElementById('edit_email').value = user.email;
            document.getElementById('edit_nik').value = user.nik || '';
            document.getElementById('edit_bank_name').value = user.bank_name || '';
            document.getElementById('edit_bank_account').value = user.bank_account || '';
            
            // Reset password fields
            document.getElementById('change_password').checked = false;
            document.getElementById('password_fields').style.display = 'none';
            document.getElementById('new_password').value = '';
            document.getElementById('confirm_new_password').value = '';
            
            document.getElementById('editModal').style.display = 'flex';
        }

        function closeEditModal() {
            document.getElementById('editModal').style.display = 'none';
        }

        // Fungsi untuk toggle password fields
        function togglePasswordFields() {
            const checkbox = document.getElementById('change_password');
            const passwordFields = document.getElementById('password_fields');
            const newPassword = document.getElementById('new_password');
            const confirmPassword = document.getElementById('confirm_new_password');
            
            if (checkbox.checked) {
                passwordFields.style.display = 'block';
                newPassword.required = true;
                confirmPassword.required = true;
            } else {
                passwordFields.style.display = 'none';
                newPassword.required = false;
                confirmPassword.required = false;
                newPassword.value = '';
                confirmPassword.value = '';
            }
        }

        // Fungsi untuk warning delete online
        function showDeleteWarning(userId) {
            document.getElementById('deleteWarningModal').style.display = 'flex';
        }

        function closeDeleteWarning() {
            document.getElementById('deleteWarningModal').style.display = 'none';
        }

        // Live Search
        document.getElementById('searchInput').addEventListener('input', function(e) {
            const term = e.target.value.toLowerCase();
            const cards = document.querySelectorAll('.card');
            cards.forEach(card => {
                const searchData = card.getAttribute('data-search');
                card.style.display = searchData.includes(term) ? 'flex' : 'none';
            });
        });

        // Close modals when clicking outside
        window.onclick = function(event) {
            const addModal = document.getElementById('addModal');
            const editModal = document.getElementById('editModal');
            const deleteWarningModal = document.getElementById('deleteWarningModal');
            
            if (event.target == addModal) closeModal();
            if (event.target == editModal) closeEditModal();
            if (event.target == deleteWarningModal) closeDeleteWarning();
        }

        // Form validation untuk input angka (hanya angka)
        document.querySelectorAll('input[name="nik"], input[name="bank_account"], #edit_nik, #edit_bank_account').forEach(input => {
            if (input) {
                input.addEventListener('input', function(e) {
                    this.value = this.value.replace(/\D/g, '');
                });
            }
        });

        // Validasi untuk form edit
        document.getElementById('editSellerForm')?.addEventListener('submit', function(e) {
            const nik = document.getElementById('edit_nik').value;
            const bankAccount = document.getElementById('edit_bank_account').value;
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_new_password').value;
            
            if (nik.length !== 16) {
                e.preventDefault();
                alert('NIK harus 16 digit angka!');
                return;
            }
            
            if (bankAccount.length < 10) {
                e.preventDefault();
                alert('Nomor rekening minimal 10 digit angka!');
                return;
            }
            
            if (document.getElementById('change_password').checked) {
                if (newPassword.length < 6) {
                    e.preventDefault();
                    alert('Password minimal 6 karakter!');
                    return;
                }
                
                if (newPassword !== confirmPassword) {
                    e.preventDefault();
                    alert('Konfirmasi password baru tidak cocok!');
                    return;
                }
            }
        });

        // Validasi untuk form tambah
        document.getElementById('addSellerForm')?.addEventListener('submit', function(e) {
            const nik = document.querySelector('input[name="nik"]').value;
            const bankAccount = document.querySelector('input[name="bank_account"]').value;
            const password = document.querySelector('input[name="password"]').value;
            const confirmPassword = document.querySelector('input[name="confirm_password"]').value;
            
            if (nik.length !== 16) {
                e.preventDefault();
                alert('NIK harus 16 digit angka!');
                return;
            }
            
            if (bankAccount.length < 10) {
                e.preventDefault();
                alert('Nomor rekening minimal 10 digit angka!');
                return;
            }
            
            if (password.length < 6) {
                e.preventDefault();
                alert('Password minimal 6 karakter!');
                return;
            }
            
            if (password !== confirmPassword) {
                e.preventDefault();
                alert('Konfirmasi password tidak cocok!');
                return;
            }
        });
    </script>
</body>
</html>