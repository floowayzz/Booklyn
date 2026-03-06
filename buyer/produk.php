<?php
// produk.php
session_start();

// Tentukan halaman aktif untuk sidebar
$current_page = basename($_SERVER['PHP_SELF']);

// Koneksi database
$host = "localhost";
$user = "root";
$pass = "";
$dbname = "booklyn";

$conn = mysqli_connect($host, $user, $pass, $dbname);
if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

// AMBIL USER ID JIKA LOGIN
$user_id = $_SESSION['user_id'] ?? 0;

// ============================================
// HITUNG PESAN BELUM DIBACA (UNTUK BADGE)
// ============================================
$unread_total = 0;
if ($user_id > 0) {
    $unread_query = mysqli_query($conn, "
        SELECT COUNT(*) as total FROM chat_messages 
        WHERE receiver_id = $user_id AND is_read = 0
    ");
    if ($unread_query) {
        $unread_data = mysqli_fetch_assoc($unread_query);
        $unread_total = $unread_data['total'] ?? 0;
    }
}

// ============================================
// CEK DAN BUAT TABEL CART JIKA BELUM ADA
// ============================================
$check_cart = mysqli_query($conn, "SHOW TABLES LIKE 'cart'");
if (mysqli_num_rows($check_cart) == 0) {
    // Buat tabel cart
    $create_cart = "CREATE TABLE cart (
        id INT PRIMARY KEY AUTO_INCREMENT,
        buyer_id INT NOT NULL,
        product_id INT NOT NULL,
        quantity INT NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    
    if (!mysqli_query($conn, $create_cart)) {
        die("Gagal membuat tabel cart: " . mysqli_error($conn));
    }
}

// ============================================
// CEK TABEL PRODUCTS JIKA BELUM ADA DAN UPDATE
// ============================================
$check_products = mysqli_query($conn, "SHOW TABLES LIKE 'products'");
if (mysqli_num_rows($check_products) == 0) {
    // Buat tabel products
    $create_products = "CREATE TABLE products (
        id INT PRIMARY KEY AUTO_INCREMENT,
        seller_id INT DEFAULT 2,
        category_id INT DEFAULT 1,
        name VARCHAR(255) NOT NULL,
        description TEXT,
        stock INT DEFAULT 0,
        price DECIMAL(10,2) NOT NULL,
        cost DECIMAL(10,2),
        image_url VARCHAR(500),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    
    if (!mysqli_query($conn, $create_products)) {
        die("Gagal membuat tabel products: " . mysqli_error($conn));
    }
} else {
    // Cek apakah kolom seller_name sudah ada
    $check_seller_name = mysqli_query($conn, "SHOW COLUMNS FROM products LIKE 'seller_name'");
    if (mysqli_num_rows($check_seller_name) == 0) {
        // Tambahkan kolom seller_name jika belum ada
        mysqli_query($conn, "ALTER TABLE products ADD COLUMN seller_name VARCHAR(100) DEFAULT 'Penjual Booklyn'");
    }
}

// ============================================
// CEK TABEL CHAT JIKA BELUM ADA
// ============================================
$check_chat = mysqli_query($conn, "SHOW TABLES LIKE 'chat_messages'");
if (mysqli_num_rows($check_chat) == 0) {
    // Buat tabel chat_messages
    $create_chat = "CREATE TABLE chat_messages (
        id INT PRIMARY KEY AUTO_INCREMENT,
        sender_id INT NOT NULL,
        receiver_id INT NOT NULL,
        product_id INT DEFAULT NULL,
        message TEXT NOT NULL,
        is_read TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    
    if (!mysqli_query($conn, $create_chat)) {
        die("Gagal membuat tabel chat_messages: " . mysqli_error($conn));
    }
}

// ============================================
// PROSES TAMBAH KE KERANJANG
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_to_cart'])) {
    if (!isset($_SESSION['user_id'])) {
        $error_msg = "Login dulu yaa!";
    } else {
        $user_id = $_SESSION['user_id'];
        $product_id = (int)$_POST['product_id'];
        $quantity = (int)$_POST['quantity'];
        
        if ($product_id > 0 && $quantity > 0) {
            // CEK PRODUK di tabel products
            $stmt = mysqli_prepare($conn, "SELECT id, name, price, stock, image_url FROM products WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "i", $product_id);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            
            if (mysqli_num_rows($result) > 0) {
                $produk = mysqli_fetch_assoc($result);
                mysqli_stmt_close($stmt);
                
                if ($produk['stock'] >= $quantity) {
                    // CEK KERANJANG di tabel cart
                    $stmt2 = mysqli_prepare($conn, 
                        "SELECT id, quantity FROM cart WHERE buyer_id = ? AND product_id = ?"
                    );
                    mysqli_stmt_bind_param($stmt2, "ii", $user_id, $product_id);
                    mysqli_stmt_execute($stmt2);
                    $result2 = mysqli_stmt_get_result($stmt2);
                    
                    if (mysqli_num_rows($result2) > 0) {
                        // UPDATE
                        $item = mysqli_fetch_assoc($result2);
                        $jumlah_baru = $item['quantity'] + $quantity;
                        
                        $stmt3 = mysqli_prepare($conn, 
                            "UPDATE cart SET quantity = ? WHERE id = ?"
                        );
                        mysqli_stmt_bind_param($stmt3, "ii", $jumlah_baru, $item['id']);
                        mysqli_stmt_execute($stmt3);
                        mysqli_stmt_close($stmt3);
                        
                        $success_msg = "Jumlah produk diupdate!";
                    } else {
                        // INSERT BARU
                        $stmt3 = mysqli_prepare($conn,
                            "INSERT INTO cart (buyer_id, product_id, quantity) VALUES (?, ?, ?)"
                        );
                        mysqli_stmt_bind_param($stmt3, "iii", $user_id, $product_id, $quantity);
                        mysqli_stmt_execute($stmt3);
                        mysqli_stmt_close($stmt3);
                        
                        $success_msg = "Produk ditambahkan ke keranjang!";
                    }
                    mysqli_stmt_close($stmt2);
                    
                    // UPDATE CART COUNT DI SESSION
                    $hitung = mysqli_query($conn,
                        "SELECT SUM(quantity) as total FROM cart WHERE buyer_id = $user_id"
                    );
                    $total = mysqli_fetch_assoc($hitung);
                    $_SESSION['cart_count'] = $total['total'] ?? 0;
                    
                } else {
                    $error_msg = "Stok cuma ada " . $produk['stock'] . "!";
                }
            } else {
                $error_msg = "Produk tidak ditemukan!";
            }
        } else {
            $error_msg = "Data tidak valid!";
        }
    }
}

// ============================================
// FUNGSI UNTUK CEK DAN TAMPILKAN GAMBAR
// ============================================
function getProductImage($image_url, $product_name) {
    // Jika ada URL gambar di database
    if (!empty($image_url)) {
        // Cek apakah ini full URL
        if (strpos($image_url, 'http') === 0) {
            return $image_url;
        }
        
        // Cek apakah ada di folder uploads
        $possible_paths = [
            'uploads/' . $image_url,
            'uploads/' . basename($image_url),
            '../uploads/' . $image_url,
            '../uploads/' . basename($image_url)
        ];
        
        foreach ($possible_paths as $path) {
            // Cek file lokal
            if (file_exists($path)) {
                return $path;
            }
        }
    }
    
    // Fallback: Buat placeholder berdasarkan nama produk
    $color = dechex(crc32($product_name) % 0xFFFFFF);
    $text = substr($product_name, 0, 2);
    return "https://placehold.co/300x200/" . $color . "/fff?text=" . urlencode($text);
}

// ============================================
// AMBIL DATA PRODUK dari tabel products
// ============================================
// Cek apakah ada data di tabel products
$count_query = mysqli_query($conn, "SELECT COUNT(*) as total FROM products");
$count_result = mysqli_fetch_assoc($count_query);
$total_products = $count_result['total'];

// Jika tabel kosong, tambahkan data dummy
if ($total_products == 0) {
    // Insert data dummy
    mysqli_query($conn, "
        INSERT INTO products (seller_id, seller_name, category_id, name, description, stock, price, cost, image_url) VALUES
        (2, 'Toko Buku ABC', 1, 'Laskar Pelangi', 'Novel karya Andrea Hirata', 15, 75000, 50000, 'buku1.jpg'),
        (3, 'Toko Edukasi', 2, 'Matematika Dasar', 'Buku pelajaran matematika', 8, 60000, 40000, 'buku2.jpg'),
        (4, 'Toko Sastra', 3, 'Kumpulan Cerpen', 'Kumpulan cerpen pendek', 12, 45000, 30000, 'buku3.jpg'),
        (5, 'Toko Sains', 4, 'Fisika Modern', 'Buku sains fisika', 5, 90000, 60000, 'buku4.jpg'),
        (6, 'Toko Teknologi', 5, 'Belajar PHP', 'Buku pemrograman PHP', 20, 85000, 55000, 'buku5.jpg')
    ");
}

// Query produk untuk ditampilkan
$query = mysqli_query($conn, 
    "SELECT *, COALESCE(seller_name, 'Penjual Booklyn') as seller_name_display 
     FROM products WHERE stock > 0 ORDER BY id DESC"
);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Semua Buku - Booklyn</title>
    
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: Arial, sans-serif;
            background: #f5f5f5;
            display: flex;
            min-height: 100vh;
        }
        
        /* ================= SIDEBAR ================= */
        .sidebar {
            width: 250px;
            background: #2c3e50;
            color: white;
            padding: 20px 0;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            box-shadow: 2px 0 5px rgba(0,0,0,0.1);
        }
        
        .sidebar-header {
            padding: 0 20px 20px;
            border-bottom: 1px solid #34495e;
            text-align: center;
            margin-bottom: 20px;
        }
        
        .sidebar-header h2 {
            font-size: 20px;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        
        .sidebar-header p {
            font-size: 12px;
            color: #bdc3c7;
            margin-top: 5px;
        }
        
        /* USER INFO DI SIDEBAR */
        .user-info {
            background: #34495e;
            padding: 15px 20px;
            margin: 10px 0 20px 0;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            background: #4a6bff;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 18px;
        }
        
        .user-details {
            flex: 1;
        }
        
        .user-name {
            font-weight: bold;
            font-size: 14px;
        }
        
        .user-role {
            font-size: 11px;
            color: #bdc3c7;
        }
        
        .sidebar-menu {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        
        .sidebar-menu li {
            margin: 2px 0;
        }
        
        .sidebar-menu a {
            color: #ecf0f1;
            text-decoration: none;
            display: flex;
            align-items: center;
            padding: 12px 20px;
            transition: all 0.3s;
            border-left: 4px solid transparent;
            position: relative;
        }
        
        .sidebar-menu a:hover {
            background: #34495e;
            padding-left: 25px;
        }
        
        .sidebar-menu a.active {
            background: #4a6bff !important;
            border-left: 4px solid #ffcc00 !important;
            font-weight: bold;
            color: white;
        }
        
        .sidebar-icon {
            margin-right: 10px;
            width: 20px;
            text-align: center;
            font-size: 16px;
        }
        
        /* BADGE UNREAD MESSAGES */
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
        
        /* ================= MAIN CONTENT ================= */
        .main-content {
            flex: 1;
            margin-left: 250px;
            padding: 20px;
        }
        
        .header {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .header h1 {
            font-size: 24px;
            color: #2c3e50;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .cart-info {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .cart-btn {
            background: #4a6bff;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: bold;
            transition: all 0.3s;
        }
        
        .cart-btn:hover {
            background: #3a5bef;
        }
        
        .cart-badge {
            background: #ff4757;
            color: white;
            border-radius: 50%;
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
        }
        
        /* ================= PRODUCT STYLES ================= */
        .message {
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            text-align: center;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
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
        
        .products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 25px;
        }
        
        .product-card {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 15px rgba(0,0,0,0.1);
            transition: all 0.3s;
        }
        
        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.15);
        }
        
        .product-image-container {
            width: 100%;
            height: 200px;
            overflow: hidden;
            background: #f0f0f0;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .product-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s;
        }
        
        .product-card:hover .product-image {
            transform: scale(1.05);
        }
        
        .product-info {
            padding: 20px;
        }
        
        .product-title {
            font-size: 18px;
            margin-bottom: 10px;
            color: #2c3e50;
            font-weight: bold;
            line-height: 1.4;
            height: 50px;
            overflow: hidden;
        }
        
        .product-category {
            display: inline-flex;
            align-items: center;
            background: #e9ecef;
            color: #6c757d;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 12px;
            margin-bottom: 10px;
            gap: 5px;
        }
        
        .product-price {
            color: #4a6bff;
            font-size: 22px;
            font-weight: bold;
            margin: 10px 0;
        }
        
        .product-stock {
            color: #666;
            font-size: 14px;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .product-seller {
            color: #666;
            font-size: 13px;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 5px;
            background: #f8f9fa;
            padding: 5px 10px;
            border-radius: 5px;
        }
        
        .add-to-cart-form {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        
        .quantity-input {
            width: 70px;
            padding: 8px;
            border: 2px solid #ddd;
            border-radius: 5px;
            text-align: center;
            font-size: 16px;
        }
        
        .quantity-input:focus {
            border-color: #4a6bff;
            outline: none;
        }
        
        .add-to-cart-btn {
            flex: 1;
            background: #4a6bff;
            color: white;
            border: none;
            padding: 10px 15px;
            border-radius: 5px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-size: 14px;
            font-weight: bold;
            transition: all 0.3s;
        }
        
        .add-to-cart-btn:hover {
            background: #3a5bef;
        }
        
        .add-to-cart-btn:disabled {
            background: #ccc;
            cursor: not-allowed;
        }
        
        /* ================= CHAT BUTTON ================= */
        .chat-seller-btn {
            display: block;
            text-align: center;
            background: #25D366;
            color: white;
            padding: 10px 15px;
            border-radius: 5px;
            text-decoration: none;
            font-weight: bold;
            transition: all 0.3s;
            border: none;
            cursor: pointer;
            font-size: 14px;
            margin-top: 10px;
            width: 100%;
        }
        
        .chat-seller-btn:hover {
            background: #1da851;
            text-decoration: none;
        }
        
        .no-products {
            text-align: center;
            padding: 50px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .no-products h2 {
            color: #666;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        
        .setup-info {
            background: #e7f3ff;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            font-size: 14px;
            color: #0066cc;
            border-left: 4px solid #4a6bff;
        }
        
        .setup-info h3 {
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        /* ================= RESPONSIVE ================= */
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                position: relative;
                height: auto;
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .products-grid {
                grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            }
        }
    </style>
</head>
<body>
    <!-- SIDEBAR -->
<div class="sidebar">
    <div class="sidebar-header">
        <h2><span class="sidebar-icon">📚</span> BOOKLYN</h2>
        <p><?php echo isset($_SESSION['user_id']) ? 'Pembeli' : 'Tamu'; ?></p>
    </div>
    
    <?php if (isset($_SESSION['user_id'])): ?>
    <!-- TAMPILKAN INFO USER JIKA LOGIN -->
    <div class="user-info">
        <div class="user-avatar">
            <?php echo strtoupper(substr($_SESSION['name'] ?? 'U', 0, 1)); ?>
        </div>
        <div class="user-details">
            <div class="user-name"><?php echo htmlspecialchars($_SESSION['name'] ?? 'User'); ?></div>
            <div class="user-role">Pembeli</div>
        </div>
    </div>
    <?php endif; ?>
    
    <ul class="sidebar-menu">
        <li>
            <a href="dashboard.php" class="<?php echo ($current_page == 'dashboard.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon">🏠</span> Beranda
            </a>
        </li>
        <li>
            <a href="produk.php" class="<?php echo ($current_page == 'produk.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon">📚</span> Semua Buku
            </a>
        </li>
        
        <!-- ===== MENU CHAT PENJUAL ===== -->
        <li>
            <a href="chat_seller.php" class="<?php echo ($current_page == 'chat_seller.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon">💬</span> Chat Penjual
                <?php if($unread_total > 0): ?>
                    <span class="unread-badge"><?= $unread_total ?></span>
                <?php endif; ?>
            </a>
        </li>
        
        <li>
            <a href="pesanan_saya.php" class="<?php echo ($current_page == 'pesanan_saya.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon">🛍️</span> Pesanan Saya
            </a>
        </li>
        <li>
            <a href="cart.php" class="<?php echo ($current_page == 'cart.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon">🛒</span> Keranjang
            </a>
        </li>
        
        <!-- ===== MENU LAPORAN PEMBELIAN (BARU DITAMBAHKAN) ===== -->
        <li>
            <a href="laporan_pembelian.php" class="<?php echo ($current_page == 'laporan_pembelian.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon">📊</span> Laporan Pembelian
                
            </a>
        </li>
        
        <li>
            <a href="riwayat_belanja.php" class="<?php echo ($current_page == 'riwayat_belanja.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon">📋</span> Riwayat Belanja
            </a>
        </li>
        
        <?php if (!isset($_SESSION['user_id'])): ?>
        <!-- TAMPILKAN MENU LOGIN JIKA BELUM LOGIN -->
        <li style="margin-top: 20px; padding-top: 15px; border-top: 1px solid #34495e;">
            <a href="login.php">
                <span class="sidebar-icon">🔑</span> Login
            </a>
        </li>
        <?php else: ?>
        <!-- TAMPILKAN MENU LOGOUT JIKA SUDAH LOGIN -->
        <li style="margin-top: 20px; padding-top: 15px; border-top: 1px solid #34495e;">
            <a href="logout.php">
                <span class="sidebar-icon">🚪</span> Keluar
            </a>
        </li>
        <?php endif; ?>
    </ul>
</div>
    <!-- MAIN CONTENT -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h1><span>📚</span> Semua Buku</h1>
            
            <div class="cart-info">
                <a href="cart.php" class="cart-btn">
                    <span>🛒</span> Keranjang
                    <span class="cart-badge" id="cart-count">
                        <?php echo isset($_SESSION['cart_count']) ? $_SESSION['cart_count'] : 0; ?>
                    </span>
                </a>
            </div>
        </div>
        
        <!-- Informasi Setup -->
        <div class="setup-info">
            <h3><span>⚙️</span> Sistem Setup Otomatis</h3>
            <p>Tabel <strong>cart</strong>, <strong>products</strong>, dan <strong>chat_messages</strong> telah dibuat/diperiksa otomatis.</p>
            <small>Jika ada error lain, pastikan database "booklyn" sudah dibuat di phpMyAdmin.</small>
        </div>
        
        <!-- Pesan Sukses/Error -->
        <?php if (isset($success_msg)): ?>
            <div class="message success">
                <span>✅</span> <?php echo htmlspecialchars($success_msg); ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error_msg)): ?>
            <div class="message error">
                <span>⚠️</span> <?php echo htmlspecialchars($error_msg); ?>
            </div>
        <?php endif; ?>
        
        <!-- Daftar Produk -->
        <div class="products-grid">
            <?php if ($query && mysqli_num_rows($query) > 0): ?>
                <?php while ($produk = mysqli_fetch_assoc($query)): 
                    // Dapatkan path gambar yang benar
                    $gambar_path = getProductImage($produk['image_url'] ?? '', $produk['name'] ?? 'Produk');
                    $seller_name = !empty($produk['seller_name_display']) ? $produk['seller_name_display'] : 'Penjual Booklyn';
                ?>
                <div class="product-card">
                    <!-- Gambar Produk -->
                    <div class="product-image-container">
                        <img src="<?php echo htmlspecialchars($gambar_path); ?>" 
                             alt="<?php echo htmlspecialchars($produk['name'] ?? 'Produk'); ?>"
                             class="product-image"
                             onerror="this.onerror=null; this.src='https://placehold.co/300x200/4a6bff/fff?text=<?php echo urlencode(substr($produk['name'] ?? 'Pr', 0, 2)); ?>'">
                    </div>
                    
                    <!-- Info Produk -->
                    <div class="product-info">
                        <h3 class="product-title">
                            <?php echo htmlspecialchars($produk['name'] ?? 'Nama Produk'); ?>
                        </h3>
                        
                        <?php if (!empty($produk['category_id'])): ?>
                        <span class="product-category">
                            <span>🏷️</span> Kategori: <?php echo $produk['category_id']; ?>
                        </span>
                        <?php endif; ?>
                        
                        <div class="product-price">
                            Rp <?php echo number_format($produk['price'] ?? 0, 0, ',', '.'); ?>
                        </div>
                        
                        <div class="product-stock">
                            <span>📦</span> Stok: <?php echo $produk['stock'] ?? 0; ?>
                        </div>
                        
                        <?php if (!empty($seller_name)): ?>
                        <div class="product-seller">
                            <span>👤</span> Penjual: <?php echo htmlspecialchars($seller_name); ?>
                        </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($produk['description'])): ?>
                        <p style="color: #666; font-size: 14px; margin-bottom: 15px; line-height: 1.5;">
                            <?php echo htmlspecialchars(substr($produk['description'], 0, 80)); ?>...
                        </p>
                        <?php endif; ?>
                        
                        <!-- Form Tambah ke Keranjang -->
                        <form method="POST" class="add-to-cart-form">
                            <input type="hidden" name="add_to_cart" value="1">
                            <input type="hidden" name="product_id" value="<?php echo $produk['id']; ?>">
                            
                            <input type="number" 
                                   name="quantity" 
                                   value="1" 
                                   min="1" 
                                   max="<?php echo $produk['stock'] ?? 1; ?>"
                                   class="quantity-input"
                                   <?php echo ($produk['stock'] ?? 0) < 1 ? 'disabled' : ''; ?>>
                            
                            <button type="submit" class="add-to-cart-btn"
                                <?php echo ($produk['stock'] ?? 0) < 1 ? 'disabled' : ''; ?>>
                                <span>➕</span>
                                <span><?php echo ($produk['stock'] ?? 0) < 1 ? 'Stok Habis' : 'Tambah ke Keranjang'; ?></span>
                            </button>
                        </form>
                        
                        <!-- Tombol Chat Penjual - SUDAH BENAR, TIDAK PERLU DIUBAH -->
<a href="chat_seller.php?receiver_id=<?php echo $produk['seller_id']; ?>&product_id=<?php echo $produk['id']; ?>" 
   class="chat-seller-btn">
    <span>💬</span> Chat Penjual
</a>
                    </div>
                    
                </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="no-products">
                    <h2><span>📚</span> Tidak ada produk tersedia</h2>
                    <p>Silakan tambahkan produk melalui admin.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
    // Simple script untuk update cart count tanpa refresh
    document.addEventListener('DOMContentLoaded', function() {
        const forms = document.querySelectorAll('.add-to-cart-form');
        
        forms.forEach(form => {
            form.addEventListener('submit', function(e) {
                const btn = this.querySelector('.add-to-cart-btn');
                const originalText = btn.innerHTML;
                
                if (!btn.disabled) {
                    btn.innerHTML = '<span>⏳</span> Memproses...';
                    btn.disabled = true;
                    
                    // Set timeout untuk reset button
                    setTimeout(() => {
                        btn.innerHTML = originalText;
                        btn.disabled = false;
                    }, 2000);
                }
            });
        });
    });
    </script>
</body>
</html>