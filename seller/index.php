<?php
// booklyn/seller/index.php
require_once '../includes/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'seller') {
    header("Location: ../auth/login.php");
    exit();
}

$seller_id = $_SESSION['user_id'];

// Query data untuk statistik
$totalProducts = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM products WHERE seller_id = $seller_id"))['total'];
$totalOrders = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM orders WHERE seller_id = $seller_id"))['total'];
$totalPending = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM orders WHERE seller_id = $seller_id AND status = 'pending'"))['total'];
$revenue = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(total_price) as revenue FROM orders WHERE seller_id = $seller_id AND status = 'completed'"))['revenue'] ?? 0;

$latestProducts = mysqli_query($conn, "SELECT * FROM products WHERE seller_id = $seller_id ORDER BY created_at DESC LIMIT 5");

// Query data penjual (informasi pribadi)
$seller_info = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM users WHERE id = $seller_id"));

// Query untuk mendapatkan daftar penjual lainnya
$other_sellers = mysqli_query($conn, 
    "SELECT u.id, u.full_name, u.email, u.password, u.created_at,
            (SELECT COUNT(*) FROM products WHERE seller_id = u.id) as product_count,
            (SELECT COUNT(*) FROM orders WHERE seller_id = u.id) as order_count,
            (SELECT SUM(total_price) FROM orders WHERE seller_id = u.id AND status = 'completed') as total_revenue
     FROM users u 
     WHERE u.role = 'seller' 
     ORDER BY u.created_at DESC 
     LIMIT 5"
);

// Hitung total penjual
$total_sellers = mysqli_fetch_assoc(mysqli_query($conn, 
    "SELECT COUNT(*) as total FROM users WHERE role = 'seller'"
))['total'];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Penjual - Booklyn</title>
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
        
        /* STATS */
        .stats-grid { 
            display: grid; 
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); 
            gap: 20px; 
            margin-bottom: 30px; 
        }
        .stat-card { 
            background: white; 
            padding: 20px; 
            border-radius: 15px; 
            border: 1px solid var(--border-color);
            transition: 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.08);
        }
        .stat-card h3 { font-size: 24px; margin-bottom: 5px; color: var(--sidebar-active); }
        .stat-card p { font-size: 12px; color: var(--text-muted); text-transform: uppercase; letter-spacing: 1px; }

        /* TABLE */
        .card { 
            background: white; 
            padding: 25px; 
            border-radius: 20px; 
            border: 1px solid var(--border-color); 
            margin-bottom: 30px;
        }
        .card h3 { 
            font-size: 18px; 
            margin-bottom: 20px; 
            color: var(--text-main); 
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .view-all-link {
            color: var(--sidebar-active);
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .view-all-link:hover {
            text-decoration: underline;
        }
        
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th { 
            text-align: left; 
            padding: 15px; 
            border-bottom: 2px solid var(--border-color); 
            color: var(--text-muted); 
            font-size: 13px; 
            font-weight: 600;
        }
        td { 
            padding: 15px; 
            border-bottom: 1px solid var(--border-color); 
            font-size: 14px; 
        }
        tr:hover {
            background: #f8fafc;
        }
        
        /* Seller Avatar in Table */
        .seller-avatar-small {
            width: 30px;
            height: 30px;
            background: linear-gradient(135deg, var(--sidebar-active), #7c7aff);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 12px;
            color: white;
            margin-right: 10px;
        }
        .seller-info-cell {
            display: flex;
            align-items: center;
        }
        .seller-name-small {
            font-weight: 600;
            color: var(--text-main);
        }
        .seller-email-small {
            font-size: 11px;
            color: var(--text-muted);
        }
        
        /* Stats Badge */
        .stats-badge {
            padding: 4px 8px;
            background: #e9ecef;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 600;
            color: var(--text-muted);
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        /* Password Hash Display */
        .password-hash {
            font-family: 'Courier New', monospace;
            font-size: 11px;
            background: #f8f9fa;
            padding: 6px 10px;
            border-radius: 6px;
            color: #495057;
            border: 1px solid #dee2e6;
            display: inline-block;
            max-width: 120px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            cursor: help;
            transition: all 0.3s ease;
        }
        
        .password-hash:hover {
            max-width: 250px;
            white-space: normal;
            word-break: break-all;
            background: #e9ecef;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            z-index: 10;
            position: relative;
        }
        
        .password-info {
            font-size: 10px;
            color: #6c757d;
            margin-top: 3px;
            font-style: italic;
        }
        
        .revenue-badge {
            background: #d4edda;
            color: #155724;
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-muted);
        }
        .empty-state-icon {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.5;
        }
        
        /* Password Strength Indicator */
        .password-strength {
            display: inline-block;
            width: 60px;
            height: 4px;
            background: #e9ecef;
            border-radius: 2px;
            overflow: hidden;
            margin-left: 5px;
            vertical-align: middle;
        }
        
        .password-strength-bar {
            height: 100%;
            transition: width 0.3s ease;
        }
        
        .strength-weak { background: #dc3545; width: 33%; }
        .strength-medium { background: #ffc107; width: 66%; }
        .strength-strong { background: #28a745; width: 100%; }
        
        /* Profile Menu Item */
        .profile-menu-item {
            background: rgba(255, 255, 255, 0.1);
            border-left: 3px solid var(--sidebar-active);
        }
        
        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-top: 20px;
        }
        
        .action-btn {
            padding: 15px;
            color: white;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            transition: 0.3s;
            text-decoration: none;
            text-align: center;
        }
        
        .action-btn:hover {
            opacity: 0.9;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        
        .action-btn-primary {
            background: linear-gradient(135deg, #5e5ce6, #7c7aff);
        }
        
        .action-btn-success {
            background: linear-gradient(135deg, #2ecc71, #27ae60);
        }
        
        .action-btn-purple {
            background: linear-gradient(135deg, #9b59b6, #8e44ad);
        }
        
        .action-btn-info {
            background: linear-gradient(135deg, #3498db, #2980b9);
        }
        
        @media (max-width: 1024px) {
            .dashboard-layout {
                grid-template-columns: 1fr;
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
            <a href="index.php" class="nav-item active">📊 Dashboard</a>
            <a href="products.php" class="nav-item">📚 Produk Saya</a>
            <a href="orders.php" class="nav-item">📦 Pesanan</a>
            <a href="sellers.php" class="nav-item">👥 Daftar Penjual</a>
             <a href="chat.php" class="nav-item">💬 Chat</a>
            <a href="reports.php" class="nav-item">📈 Laporan</a>
            <a href="profile.php" class="nav-item profile-menu-item">👤 Edit Profil</a>
            <a href="help.php" class="nav-item">❓ Bantuan</a>
        </nav>

        <div class="sidebar-footer">
            <a href="../auth/logout.php" class="nav-item" style="margin-bottom:0;">🚪 Keluar</a>
        </div>
    </div>
    
    <div class="main-content">
        <div class="top-header">
            <div class="page-title">
                <h1>Selamat Datang, <?= htmlspecialchars($seller_info['full_name']) ?>! 😊</h1>
                <p>Kelola toko dan penjualan Anda dengan mudah melalui dashboard ini.</p>
            </div>
        </div>
        
        <div class="stats-grid">
            <div class="stat-card">
                <p>Total Produk</p>
                <h3><?= $totalProducts ?></h3>
            </div>
            <div class="stat-card">
                <p>Total Pesanan</p>
                <h3><?= $totalOrders ?></h3>
            </div>
            <div class="stat-card">
                <p>Menunggu</p>
                <h3><?= $totalPending ?></h3>
            </div>
            <div class="stat-card">
                <p>Pendapatan</p>
                <h3>Rp <?= number_format($revenue, 0, ',', '.') ?></h3>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="card">
            <h3>🚀 Aksi Cepat</h3>
            <div class="quick-actions">
                <a href="products.php?add=1" class="action-btn action-btn-primary">
                    📦 Tambah Produk Baru
                </a>
                
                <a href="orders.php" class="action-btn action-btn-success">
                    📊 Lihat Semua Pesanan
                </a>
                
                <a href="sellers.php" class="action-btn action-btn-purple">
                    👥 Lihat Semua Penjual
                </a>
                
                <a href="profile.php" class="action-btn action-btn-info">
                    👤 Edit Profil
                </a>
            </div>
        </div>

        <!-- Tabel Daftar Penjual dengan Password Hash -->
        <div class="card">
            <div class="card-header">
                <h3>👥 Daftar Penjual (Total: <?= $total_sellers ?>)</h3>
                <a href="sellers.php" class="view-all-link">
                    Lihat Semua →
                </a>
            </div>
            
            <?php if(mysqli_num_rows($other_sellers) > 0): ?>
            <div style="overflow-x: auto;">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Nama Penjual</th>
                            <th>Email</th>
                            <th>Password Hash</th>
                            <th>Statistik</th>
                            <th>Tanggal Bergabung</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $counter = 1;
                        while($seller = mysqli_fetch_assoc($other_sellers)): 
                            // Deteksi algoritma hash berdasarkan panjang dan pola
                            $password = $seller['password'];
                            $hash_length = strlen($password);
                            $hash_type = 'Unknown';
                            
                            if ($hash_length == 32 && preg_match('/^[a-f0-9]{32}$/', $password)) {
                                $hash_type = 'MD5';
                            } elseif ($hash_length == 40 && preg_match('/^[a-f0-9]{40}$/', $password)) {
                                $hash_type = 'SHA1';
                            } elseif ($hash_length == 60 && preg_match('/^\$2[ayb]\$.{56}$/', $password)) {
                                $hash_type = 'Blowfish';
                            } elseif (preg_match('/^\$2[ayb]\$/', $password)) {
                                $hash_type = 'BCrypt';
                            } elseif (preg_match('/^\$[0-9a-z]+\$/', $password)) {
                                $hash_type = 'Unix Crypt';
                            } elseif (str_starts_with($password, '$argon2')) {
                                $hash_type = 'Argon2';
                            }
                            
                            // Tentukan strength password berdasarkan panjang hash
                            $strength_class = 'strength-weak';
                            if ($hash_length >= 40 && $hash_length < 60) {
                                $strength_class = 'strength-medium';
                            } elseif ($hash_length >= 60) {
                                $strength_class = 'strength-strong';
                            }
                        ?>
                        <tr>
                            <td><?= $counter++ ?></td>
                            <td>
                                <div class="seller-info-cell">
                                    <div class="seller-avatar-small">
                                        <?= strtoupper(substr($seller['full_name'], 0, 1)) ?>
                                    </div>
                                    <div>
                                        <div class="seller-name-small"><?= htmlspecialchars($seller['full_name']) ?></div>
                                        <div class="seller-email-small">ID: #<?= $seller['id'] ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div style="font-weight: 500; font-size: 13px;"><?= htmlspecialchars($seller['email']) ?></div>
                            </td>
                            <td>
                                <div>
                                    <span class="password-hash" title="Klik untuk melihat hash lengkap">
                                        <?= htmlspecialchars(substr($password, 0, 25)) ?>...
                                    </span>
                                    <div class="password-info">
                                        <?= $hash_type ?> (<?= $hash_length ?> chars)
                                        <span class="password-strength">
                                            <span class="password-strength-bar <?= $strength_class ?>"></span>
                                        </span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div style="display: flex; flex-direction: column; gap: 5px;">
                                    <span class="stats-badge">
                                        📚 <?= $seller['product_count'] ?> Produk
                                    </span>
                                    <span class="stats-badge">
                                        📦 <?= $seller['order_count'] ?> Pesanan
                                    </span>
                                    <span class="stats-badge revenue-badge">
                                        💰 Rp <?= number_format($seller['total_revenue'] ?? 0, 0, ',', '.') ?>
                                    </span>
                                </div>
                            </td>
                            <td>
                                <?= date('d M Y', strtotime($seller['created_at'])) ?>
                                <div style="font-size: 11px; color: var(--text-muted);">
                                    <?= date('H:i', strtotime($seller['created_at'])) ?>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon">👥</div>
                <h3>Tidak ada penjual lain</h3>
                <p>Anda adalah satu-satunya penjual di platform saat ini.</p>
            </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-header">
                <h3>📚 Produk Terbaru</h3>
                <a href="products.php" class="view-all-link">
                    Lihat Semua →
                </a>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Nama Produk</th>
                        <th>Stok</th>
                        <th>Harga</th>
                        <th>Tanggal Ditambahkan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(mysqli_num_rows($latestProducts) > 0): ?>
                        <?php while($p = mysqli_fetch_assoc($latestProducts)): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($p['name']) ?></strong></td>
                            <td>
                                <span style="
                                    background: <?= $p['stock'] > 10 ? '#d4edda' : ($p['stock'] > 0 ? '#fff3cd' : '#f8d7da') ?>;
                                    color: <?= $p['stock'] > 10 ? '#155724' : ($p['stock'] > 0 ? '#856404' : '#721c24') ?>;
                                    padding: 5px 10px;
                                    border-radius: 20px;
                                    font-size: 12px;
                                    font-weight: 600;
                                ">
                                    <?= $p['stock'] ?> pcs
                                </span>
                            </td>
                            <td><strong>Rp <?= number_format($p['price'], 0, ',', '.') ?></strong></td>
                            <td><?= date('d M Y', strtotime($p['created_at'])) ?></td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" style="text-align:center; padding: 30px;">
                                <p style="color: var(--text-muted);">Belum ada produk. 
                                    <a href="products.php" style="color: var(--sidebar-active); text-decoration: none; font-weight: 600;">
                                        Tambah produk pertama Anda!
                                    </a>
                                </p>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        // Animasi sederhana untuk stat cards
        document.addEventListener('DOMContentLoaded', function() {
            const statCards = document.querySelectorAll('.stat-card');
            statCards.forEach((card, index) => {
                card.style.animationDelay = `${index * 0.1}s`;
                card.style.animation = 'fadeInUp 0.5s ease-out forwards';
                card.style.opacity = '0';
            });
            
            // Fungsi untuk menampilkan password hash lengkap
            const passwordHashes = document.querySelectorAll('.password-hash');
            passwordHashes.forEach(hash => {
                hash.addEventListener('click', function() {
                    if (this.style.maxWidth === '120px' || !this.style.maxWidth) {
                        this.style.maxWidth = 'none';
                        this.style.whiteSpace = 'normal';
                        this.style.wordBreak = 'break-all';
                        // Ambil full text dari attribute atau teks asli
                        const fullText = this.getAttribute('data-full') || this.textContent;
                        this.textContent = fullText;
                    } else {
                        this.style.maxWidth = '120px';
                        this.style.whiteSpace = 'nowrap';
                        this.style.wordBreak = 'normal';
                        const fullText = this.textContent;
                        this.textContent = fullText.substring(0, 25) + '...';
                    }
                });
            });
        });

        // Tambahkan style untuk animasi
        const style = document.createElement('style');
        style.textContent = `
            @keyframes fadeInUp {
                from {
                    opacity: 0;
                    transform: translateY(20px);
                }
                to {
                    opacity: 1;
                    transform: translateY(0);
                }
            }
            
            .stat-card {
                animation: fadeInUp 0.5s ease-out forwards;
            }
            
            /* Hover effect for table rows */
            tbody tr {
                transition: all 0.3s ease;
            }
            
            tbody tr:hover {
                transform: translateY(-2px);
                box-shadow: 0 4px 12px rgba(0,0,0,0.1);
                position: relative;
                z-index: 5;
            }
            
            /* Tooltip for password hash */
            .password-hash {
                position: relative;
            }
            
            .password-hash::after {
                content: "Klik untuk melihat lengkap";
                position: absolute;
                bottom: 100%;
                left: 50%;
                transform: translateX(-50%);
                background: #333;
                color: white;
                padding: 5px 10px;
                border-radius: 4px;
                font-size: 12px;
                white-space: nowrap;
                opacity: 0;
                visibility: hidden;
                transition: opacity 0.3s;
                z-index: 100;
                pointer-events: none;
            }
            
            .password-hash:hover::after {
                opacity: 1;
                visibility: visible;
            }
            
            /* Profile menu item highlight */
            .profile-menu-item {
                background: rgba(94, 92, 230, 0.1) !important;
                border-left: 3px solid var(--sidebar-active) !important;
                color: white !important;
            }
            
            .profile-menu-item:hover {
                background: rgba(94, 92, 230, 0.2) !important;
            }
        `;
        document.head.appendChild(style);
        
        // Set data-full attribute untuk password hash
        document.addEventListener('DOMContentLoaded', function() {
            const passwordCells = document.querySelectorAll('td:nth-child(4)');
            passwordCells.forEach(cell => {
                const hashSpan = cell.querySelector('.password-hash');
                if (hashSpan) {
                    // Simpan full text sebagai data attribute
                    const currentText = hashSpan.textContent;
                    // Dalam implementasi nyata, ini akan diambil dari database
                    // Untuk sekarang kita simpan teks yang ada
                    hashSpan.setAttribute('data-full', currentText);
                }
            });
        });
    </script>
</body>
</html> 