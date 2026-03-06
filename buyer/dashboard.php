<?php
// booklyn/buyer/index.php
require_once '../includes/config.php';

// Cek login & role
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$buyer_id = $_SESSION['user_id'];
$buyer_name = $_SESSION['name'] ?? 'Tamu';
$is_logged_in = isset($_SESSION['user_id']);

// AMBIL DATA STATISTIK PEMBELI
$stats_query = mysqli_query($conn, "
    SELECT 
        COUNT(DISTINCT o.id) as total_orders,
        SUM(oi.quantity) as total_books,
        SUM(oi.quantity * oi.price) as total_spent
    FROM orders o
    JOIN order_items oi ON o.id = oi.order_id
    WHERE o.buyer_id = $buyer_id AND o.status = 'completed'
");

$stats = mysqli_fetch_assoc($stats_query);
$total_orders = $stats['total_orders'] ?? 0;
$total_books = $stats['total_books'] ?? 0;
$total_spent = $stats['total_spent'] ?? 0;

// ========== PERBAIKAN: AMBIL PESANAN TERBARU ==========
$recent_orders_query = mysqli_query($conn, "
    SELECT o.*, COUNT(oi.id) as item_count
    FROM orders o
    LEFT JOIN order_items oi ON o.id = oi.order_id
    WHERE o.buyer_id = $buyer_id
    GROUP BY o.id
    ORDER BY o.created_at DESC
    LIMIT 3
");

// CEK APAKAH QUERY BERHASIL
if (!$recent_orders_query) {
    // Jika error, tampilkan pesan error (untuk debugging)
    $error_message = mysqli_error($conn);
    // Hapus ini setelah selesai debugging
    // echo "Error: " . $error_message;
}

// AMBIL DATA PRODUK TERBARU
$query_products = "SELECT p.*, c.name as category_name
                   FROM products p 
                   LEFT JOIN categories c ON p.category_id = c.id 
                   WHERE p.stock > 0
                   ORDER BY p.created_at DESC LIMIT 8";
                   
$result_products = mysqli_query($conn, $query_products);

// HITUNG JUMLAH ITEM DI KERANJANG
$cart_query = mysqli_query($conn, "
    SELECT SUM(quantity) as cart_count 
    FROM cart_items 
    WHERE buyer_id = $buyer_id
");

$cart_data = mysqli_fetch_assoc($cart_query);
$cart_count = $cart_data['cart_count'] ?? 0;

// HITUNG PESAN BELUM DIBACA
$unread_query = mysqli_query($conn, "
    SELECT COUNT(*) as total FROM chat_messages 
    WHERE receiver_id = $buyer_id AND is_read = 0
");
$unread_data = mysqli_fetch_assoc($unread_query);
$unread_total = $unread_data['total'] ?? 0;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Beranda - Booklyn</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { 
            --sidebar-bg: #161d31; 
            --sidebar-active: #5e5ce6; 
            --sidebar-hover: rgba(255, 255, 255, 0.05);
            --bg-body: #f4f7fe; 
            --text-muted: #8e9aaf;
            --border-color: #edf2f7;
            --success: #10b981;
            --warning: #f59e0b;
            --info: #3b82f6;
            --danger: #ef4444;
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        body { background: var(--bg-body); display: flex; min-height: 100vh; color: #333; }
        
        /* SIDEBAR STYLING */
        .sidebar { 
            width: 280px; background: var(--sidebar-bg); color: white; 
            position: fixed; height: 100vh; padding: 30px 20px;
            display: flex; flex-direction: column; z-index: 1000;
        }
        
        .brand-logo { 
            font-size: 26px; font-weight: 800; text-align: center; 
            letter-spacing: 1.5px; margin-bottom: 35px; 
            color: white; text-decoration: none; display: block;
        }

        .user-profile {
            background: rgba(255, 255, 255, 0.05); padding: 15px; border-radius: 16px;
            display: flex; align-items: center; gap: 15px; margin-bottom: 25px;
        }

        .avatar {
            width: 42px; height: 42px; background: #5e5ce6; border-radius: 50%;
            display: flex; align-items: center; justify-content: center; 
            font-weight: bold; font-size: 18px;
        }

        .user-info span:first-child {
            display: block; font-weight: 600; font-size: 14px;
        }
        .user-info span:last-child {
            font-size: 11px; color: var(--text-muted);
        }

        .nav-item { 
            display: flex; align-items: center; gap: 12px; padding: 12px 18px; 
            color: #b4bdc6; text-decoration: none; border-radius: 12px; 
            margin-bottom: 6px; transition: 0.3s; font-size: 14px;
            position: relative;
        }
        
        .nav-item:hover { background: var(--sidebar-hover); color: white; }
        .nav-item.active { background: var(--sidebar-active); color: white; box-shadow: 0 4px 15px rgba(94, 92, 230, 0.4); }

        .unread-badge {
            background: #ff4757;
            color: white;
            border-radius: 50%;
            padding: 2px 6px;
            font-size: 10px;
            margin-left: 8px;
            min-width: 20px;
            height: 20px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
        }

        .main-content { flex: 1; margin-left: 280px; padding: 40px; }
        
        .header-top {
            display: flex; justify-content: space-between; align-items: center; margin-bottom: 40px;
        }

        .search-bar {
            background: white; width: 60%; display: flex; padding: 5px 15px;
            border-radius: 12px; border: 1px solid var(--border-color);
        }

        .search-bar input {
            border: none; padding: 10px; width: 100%; outline: none; font-size: 14px;
        }

        .top-icons { display: flex; gap: 15px; align-items: center; }

        .icon-btn {
            background: white; border: 1px solid var(--border-color);
            width: 45px; height: 45px; border-radius: 12px; cursor: pointer;
            display: flex; align-items: center; justify-content: center;
            position: relative; text-decoration: none; font-size: 18px;
            transition: 0.3s; color: #333;
        }

        .icon-btn:hover { background: #f8fafc; transform: translateY(-2px); }

        .badge-count {
            position: absolute; top: -5px; right: -5px;
            background: #ff5c5c; color: white; font-size: 10px;
            font-weight: 700; width: 20px; height: 20px;
            border-radius: 50%; display: flex; align-items: center; justify-content: center;
            border: 2px solid white;
        }

        .stats-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px; margin-bottom: 40px;
        }

        .stat-card {
            background: white; border-radius: 16px; padding: 25px;
            border: 1px solid var(--border-color); transition: 0.3s;
        }
        .stat-card:hover { transform: translateY(-5px); box-shadow: 0 10px 30px rgba(0,0,0,0.08); }

        .stat-icon {
            width: 50px; height: 50px; border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            font-size: 24px; margin-bottom: 15px;
        }
        .stat-orders { background: rgba(59, 130, 246, 0.1); color: var(--info); }
        .stat-books { background: rgba(16, 185, 129, 0.1); color: var(--success); }
        .stat-spent { background: rgba(245, 158, 11, 0.1); color: var(--warning); }

        .stat-value {
            font-size: 28px; font-weight: 800; color: #1e293b;
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 13px; color: #64748b; font-weight: 500;
        }

        .section-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 25px;
        }

        .section-title { 
            font-size: 20px; font-weight: 700; color: #1e293b;
        }

        .view-all {
            color: var(--sidebar-active); font-size: 14px; 
            text-decoration: none; font-weight: 500;
        }

        .orders-list {
            background: white; border-radius: 16px; border: 1px solid var(--border-color);
            margin-bottom: 40px; overflow: hidden;
        }

        .order-item {
            display: flex; justify-content: space-between; align-items: center;
            padding: 20px; border-bottom: 1px solid var(--border-color);
            transition: 0.3s; cursor: pointer;
        }
        .order-item:last-child { border-bottom: none; }
        .order-item:hover { background: #f8fafc; }

        .order-info h4 { font-size: 15px; font-weight: 600; margin-bottom: 5px; }
        .order-info p { font-size: 13px; color: #64748b; }

        .order-status {
            padding: 6px 12px; border-radius: 20px; font-size: 12px;
            font-weight: 600; text-transform: uppercase;
        }
        .status-pending { background: #fef3c7; color: #92400e; }
        .status-processing { background: #dbeafe; color: #1e40af; }
        .status-completed { background: #d1fae5; color: #065f46; }
        .status-cancelled { background: #fee2e2; color: #991b1b; }

        .grid-products {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 25px;
        }

        .card-product {
            background: white; border-radius: 20px; border: 1px solid var(--border-color);
            overflow: hidden; transition: 0.3s; cursor: pointer; position: relative;
        }
        .card-product:hover { transform: translateY(-10px); box-shadow: 0 20px 40px rgba(0,0,0,0.05); }
        
        .card-img { width: 100%; height: 260px; object-fit: cover; }
        .card-body { padding: 15px; }
        .card-category { 
            font-size: 11px; color: var(--sidebar-active); 
            font-weight: 700; text-transform: uppercase; margin-bottom: 5px; 
        }
        .card-name { 
            font-weight: 600; font-size: 15px; color: #1e293b; 
            margin-bottom: 8px; height: 40px; overflow: hidden; 
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;
        }
        .card-price { font-weight: 800; font-size: 18px; color: #1e293b; margin-bottom: 5px; }
        .card-seller { font-size: 12px; color: #64748b; }

        .btn-add-cart {
            position: absolute; bottom: 15px; right: 15px;
            background: var(--sidebar-active); color: white; border: none;
            width: 35px; height: 35px; border-radius: 10px; cursor: pointer;
            display: flex; align-items: center; justify-content: center; font-size: 18px;
            transition: 0.3s;
        }
        .btn-add-cart:hover { background: #4a47d4; transform: scale(1.1); }

        @media (max-width: 1024px) {
            .sidebar { width: 80px; padding: 20px 10px; }
            .brand-logo { font-size: 0; }
            .brand-logo:after { content: "B"; font-size: 28px; font-weight: 800; }
            .user-profile { flex-direction: column; padding: 10px; }
            .user-info { display: none; }
            .nav-item span:last-child { display: none; }
            .main-content { margin-left: 80px; padding: 20px; }
            .stats-grid { grid-template-columns: 1fr; }
        }

        @media (max-width: 768px) {
            .header-top { flex-direction: column; gap: 15px; }
            .search-bar { width: 100%; }
            .grid-products { grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); }
        }
    </style>
</head>
<body>

   <!-- SIDEBAR -->
<div class="sidebar">
    <a href="index.php" class="brand-logo">BOOKLYN</a>

    <div class="user-profile">
        <div class="avatar"><?= strtoupper(substr($buyer_name, 0, 1)) ?></div>
        <div class="user-info">
            <span><?= htmlspecialchars($buyer_name) ?></span>
            <span>Pembeli</span>
        </div>
    </div>

    <nav class="nav-menu">
        <a href="dashboard.php" class="nav-item <?php echo ($current_page == 'dashboard.php') ? 'active' : ''; ?>">
            <span>🏠</span><span>Beranda</span>
        </a>
        <a href="produk.php" class="nav-item <?php echo ($current_page == 'produk.php') ? 'active' : ''; ?>">
            <span>📚</span><span>Semua Buku</span>
        </a>
        
        <!-- CHAT PENJUAL -->
        <a href="chat_seller.php" class="nav-item <?php echo ($current_page == 'chat_seller.php') ? 'active' : ''; ?>">
            <span>💬</span><span>Chat Penjual</span>
            <?php if($unread_total > 0): ?>
                <span class="unread-badge"><?= $unread_total ?></span>
            <?php endif; ?>
        </a>

        <a href="pesanan.php" class="nav-item <?php echo ($current_page == 'pesanan.php') ? 'active' : ''; ?>">
            <span>📜</span><span>Pesanan Saya</span>
        </a>
        <a href="cart.php" class="nav-item <?php echo ($current_page == 'cart.php') ? 'active' : ''; ?>">
            <span>🛒</span><span>Keranjang</span>
            <?php if($cart_count > 0): ?>
                <span class="unread-badge" style="background: var(--sidebar-active);"><?= $cart_count ?></span>
            <?php endif; ?>
        </a>
        
        <!-- LAPORAN PEMBELIAN -->
        <a href="laporan_pembelian.php" class="nav-item <?php echo ($current_page == 'laporan_pembelian.php') ? 'active' : ''; ?>">
            <span>📊</span><span>Laporan Pembelian</span>
        </a>

        <a href="riwayat_belanja.php" class="nav-item <?php echo ($current_page == 'riwayat_belanja.php') ? 'active' : ''; ?>">
            <span>📊</span><span>Riwayat Belanja</span>
        </a>

         <!-- TAMBAHKAN MENU BANTUAN DI SINI - AKTIF -->
        <a href="help.php" class="nav-item active">
            <span>❓</span><span>Pusat Bantuan</span>
        </a>
    </nav>

    <!-- MENU SETTINGS & LOGOUT -->
    <div style="margin-top: auto; padding-top: 20px; border-top: 1px solid rgba(255,255,255,0.05);">

        
        <!-- LOGOUT -->
        <a href="../auth/logout.php" class="nav-item">
            <span>🚪</span><span>Keluar</span>
        </a>
    </div>
</div>
    </div>

    <!-- MAIN CONTENT -->
    <div class="main-content">
        <!-- HEADER -->
        <div class="header-top">
            <div class="search-bar">
                <span style="margin-top:10px; margin-left:5px;">🔍</span>
                <input type="text" placeholder="Cari judul buku atau penulis..." id="searchInput">
            </div>
            
            <div class="top-icons">
                <a href="cart.php" class="icon-btn">
                    🛒
                    <?php if($cart_count > 0): ?>
                        <span class="badge-count"><?= $cart_count ?></span>
                    <?php endif; ?>
                </a>
                
                <button class="icon-btn" onclick="showNotifications()">🔔</button>
                <a href="profile.php" class="icon-btn">👤</a>
            </div>
        </div>

        <!-- WELCOME BANNER -->
        <div style="background: linear-gradient(135deg, #5e5ce6 0%, #4846c4 100%);
                    border-radius: 24px; padding: 40px; color: white; margin-bottom: 40px;
                    position: relative; overflow: hidden;">
            <h1 style="font-size: 32px; margin-bottom: 10px; z-index: 2; position: relative;">
                Halo, <?= htmlspecialchars($buyer_name) ?>! 👋
            </h1>
            <p style="opacity: 0.9; z-index: 2; position: relative; margin-bottom: 20px;">
                Selamat datang kembali! Mari temukan buku favoritmu hari ini.
            </p>
            
            <?php if($unread_total > 0): ?>
            <div style="background: rgba(255,255,255,0.2); padding: 10px 20px; border-radius: 50px; display: inline-block; z-index: 2; position: relative;">
                <span>💬</span> Anda memiliki <?= $unread_total ?> pesan baru dari penjual!
                <a href="chat_seller.php" style="color: white; font-weight: bold; margin-left: 10px; text-decoration: underline;">Lihat Pesan →</a>
            </div>
            <?php endif; ?>
            
            <div style="position: absolute; right: -20px; bottom: -20px; font-size: 150px; opacity: 0.2;">📚</div>
        </div>

        <!-- STATISTICS SECTION -->
        <div class="section-header">
            <h2 class="section-title">Ringkasan Aktivitas Anda</h2>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon stat-orders">📦</div>
                <div class="stat-value"><?= $total_orders ?></div>
                <div class="stat-label">Total Pesanan</div>
            </div>

            <div class="stat-card">
                <div class="stat-icon stat-books">📚</div>
                <div class="stat-value"><?= $total_books ?></div>
                <div class="stat-label">Buku Dibeli</div>
            </div>

            <div class="stat-card">
                <div class="stat-icon stat-spent">💰</div>
                <div class="stat-value">Rp <?= number_format($total_spent, 0, ',', '.') ?></div>
                <div class="stat-label">Total Pengeluaran</div>
            </div>
        </div>

        <!-- RECENT ORDERS - BAGIAN YANG DIPERBAIKI -->
        <div class="section-header">
            <h2 class="section-title">Pesanan Terbaru</h2>
            <a href="pesanan.php" class="view-all">Lihat Semua →</a>
        </div>

        <div class="orders-list">
            <?php if($recent_orders_query && mysqli_num_rows($recent_orders_query) > 0): ?>
                <?php while($order = mysqli_fetch_assoc($recent_orders_query)): 
                    $status_class = 'status-' . $order['status'];
                    
                    // ========== PERBAIKAN: FORMAT NOMOR PESANAN ==========
                    // Format 1: Menggunakan ID dengan padding (contoh: #000001)
                    $order_number = str_pad($order['id'], 6, '0', STR_PAD_LEFT);
                    
                    // Format 2: Dengan prefix INV (contoh: #INV-00001)
                    // $order_number = 'INV-' . str_pad($order['id'], 5, '0', STR_PAD_LEFT);
                    
                    // Format 3: Menggunakan tanggal + ID (contoh: #20260218-001)
                    // $order_number = date('Ymd', strtotime($order['created_at'])) . '-' . str_pad($order['id'], 3, '0', STR_PAD_LEFT);
                ?>
                <div class="order-item" onclick="location.href='order_detail.php?id=<?= $order['id'] ?>'">
                    <div class="order-info">
                        <!-- YANG DIPERBAIKI: dari order_number menjadi id dengan format -->
                        <h4>Pesanan #<?= $order_number ?></h4>
                        <p><?= date('d M Y', strtotime($order['created_at'])) ?> • <?= $order['item_count'] ?> item</p>
                    </div>
                    <div class="order-status <?= $status_class ?>">
                        <?= ucfirst($order['status']) ?>
                    </div>
                </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div style="padding: 40px; text-align: center; color: #64748b;">
                    <div style="font-size: 48px; margin-bottom: 15px;">📦</div>
                    <h4 style="margin-bottom: 10px;">Belum ada pesanan</h4>
                    <p>Mulai berbelanja buku favoritmu sekarang!</p>
                    <a href="produk.php" style="display: inline-block; background: #5e5ce6; color: white; padding: 10px 25px; border-radius: 30px; text-decoration: none; margin-top: 15px;">Lihat Buku</a>
                </div>
            <?php endif; ?>
        </div>

        <!-- NEW BOOKS SECTION -->
        <div class="section-header">
            <h2 class="section-title">Buku Terbaru</h2>
            <a href="produk.php" class="view-all">Lihat Semua →</a>
        </div>

        <div class="grid-products">
            <?php if ($result_products && mysqli_num_rows($result_products) > 0): ?>
                <?php while($product = mysqli_fetch_assoc($result_products)): 
                    $img = $product['image_url'] ? '/booklyn/uploads/'.$product['image_url'] : 'https://placehold.co/400x600?text=Book+Cover';
                ?>
                <div class="card-product" onclick="location.href='product_detail.php?id=<?= $product['id'] ?>'">
                    <img src="<?= $img ?>" class="card-img" alt="<?= htmlspecialchars($product['name']) ?>"
                         onerror="this.src='https://placehold.co/400x600?text=Book+Cover'">
                    <div class="card-body">
                        <div class="card-category"><?= htmlspecialchars($product['category_name']) ?></div>
                        <div class="card-name"><?= htmlspecialchars($product['name']) ?></div>
                        <div class="card-price">Rp <?= number_format($product['price'], 0, ',', '.') ?></div>
                        
                        <?php
                        // Ambil seller_id dari produk
                        $seller_query = mysqli_query($conn, "SELECT seller_id FROM products WHERE id = " . $product['id']);
                        $seller_data = mysqli_fetch_assoc($seller_query);
                        if ($seller_data):
                        ?>
                        <button class="btn-add-cart" onclick="event.stopPropagation(); window.location.href='chat_seller.php?seller_id=<?= $seller_data['seller_id'] ?>&product_id=<?= $product['id'] ?>'" 
                                style="background: #10b981; right: 60px;" title="Chat Penjual">💬</button>
                        <?php endif; ?>
                        
                        <button class="btn-add-cart" onclick="event.stopPropagation(); addToCart(<?= $product['id'] ?>)" title="Tambah ke Keranjang">+</button>
                    </div>
                </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div style="padding: 40px; text-align: center; color: #64748b; grid-column: 1 / -1;">
                    <div style="font-size: 48px; margin-bottom: 15px;">📚</div>
                    <h4 style="margin-bottom: 10px;">Belum ada buku tersedia</h4>
                    <p>Penjual belum menambahkan buku untuk dijual</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function addToCart(productId) {
            fetch('../includes/add_to_cart.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `product_id=${productId}&quantity=1`
            })
            .then(response => response.json())
            .then(data => {
                if(data.success) {
                    alert('Buku telah ditambahkan ke keranjang!');
                    // Update badge count
                    if(data.cart_count > 0) {
                        let badge = document.querySelector('.badge-count');
                        if(badge) {
                            badge.textContent = data.cart_count;
                        } else {
                            location.reload();
                        }
                    }
                } else {
                    alert('Gagal menambahkan ke keranjang: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Terjadi kesalahan sistem.');
            });
        }

        function showNotifications() {
            alert('Fitur notifikasi akan segera tersedia!');
        }

        document.getElementById('searchInput').addEventListener('keyup', function(e) {
            if(e.key === 'Enter') {
                const query = this.value.trim();
                if(query) {
                    window.location.href = 'produk.php?search=' + encodeURIComponent(query);
                }
            }
        });
    </script>
</body>
</html>