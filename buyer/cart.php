<?php
// cart.php - Halaman Keranjang Belanja dengan Upload Bukti Pembayaran
session_start();

// Redirect ke login jika belum login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Koneksi database
$host = "localhost";
$user = "root";
$pass = "";
$dbname = "booklyn";

$conn = mysqli_connect($host, $user, $pass, $dbname);
if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

mysqli_set_charset($conn, "utf8mb4");

$current_page = basename($_SERVER['PHP_SELF']);

// ============================================
// FUNGSI UPLOAD FILE
// ============================================
function uploadPaymentProof($file, $order_code) {
    // Buat folder uploads/payments/
    $target_dir = "uploads/payments/";
    
    // Buat folder jika belum ada
    if (!file_exists($target_dir)) {
        if (!mkdir($target_dir, 0777, true)) {
            return ['error' => 'Gagal membuat folder upload. Buat manual folder: uploads/payments/'];
        }
    }
    
    $allowed_ext = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'webp'];
    $max_size = 5 * 1024 * 1024; // 5MB
    
    $filename = basename($file["name"]);
    $file_ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $new_filename = $order_code . "_" . time() . "." . $file_ext;
    $target_file = $target_dir . $new_filename;
    
    // Validasi
    if (!in_array($file_ext, $allowed_ext)) {
        return ['error' => 'Format file tidak didukung. Hanya JPG, PNG, GIF, PDF, WebP.'];
    }
    
    if ($file["size"] > $max_size) {
        return ['error' => 'Ukuran file maksimal 5MB.'];
    }
    
    if ($file["error"] !== UPLOAD_ERR_OK) {
        return ['error' => 'Terjadi kesalahan saat upload. Kode: ' . $file["error"]];
    }
    
    // Upload file
    if (move_uploaded_file($file["tmp_name"], $target_file)) {
        return ['success' => true, 'filename' => $new_filename];
    } else {
        return ['error' => 'Gagal mengupload file. Periksa permission folder uploads/payments/'];
    }
}

// ============================================
// PROSES UPDATE QUANTITY
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_quantity'])) {
    $cart_id = (int)$_POST['cart_id'];
    $quantity = (int)$_POST['quantity'];
    
    if ($quantity > 0) {
        $stmt = mysqli_prepare($conn, 
            "SELECT p.stock 
             FROM cart c 
             JOIN products p ON c.product_id = p.id 
             WHERE c.id = ? AND c.buyer_id = ?"
        );
        mysqli_stmt_bind_param($stmt, "ii", $cart_id, $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        if ($row = mysqli_fetch_assoc($result)) {
            if ($row['stock'] >= $quantity) {
                $stmt2 = mysqli_prepare($conn, 
                    "UPDATE cart SET quantity = ? WHERE id = ? AND buyer_id = ?"
                );
                mysqli_stmt_bind_param($stmt2, "iii", $quantity, $cart_id, $user_id);
                mysqli_stmt_execute($stmt2);
                $success_msg = "Jumlah produk diupdate!";
            } else {
                $error_msg = "Stok hanya tersedia " . $row['stock'] . "!";
            }
        }
    }
}

// ============================================
// PROSES HAPUS ITEM
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_item'])) {
    $cart_id = (int)$_POST['cart_id'];
    
    $stmt = mysqli_prepare($conn, 
        "DELETE FROM cart WHERE id = ? AND buyer_id = ?"
    );
    mysqli_stmt_bind_param($stmt, "ii", $cart_id, $user_id);
    mysqli_stmt_execute($stmt);
    
    $success_msg = "Produk dihapus dari keranjang!";
}

// ============================================
// PROSES CHECKOUT
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['checkout'])) {
    // Validasi alamat
    if (!isset($_POST['shipping_address']) || trim($_POST['shipping_address']) === '') {
        $error_msg = "Alamat pengiriman wajib diisi!";
    }
    // Validasi upload
    elseif (!isset($_FILES['payment_proof']) || $_FILES['payment_proof']['error'] == UPLOAD_ERR_NO_FILE) {
        $error_msg = "Silakan upload bukti pembayaran!";
    }
    else {
        // Cek keranjang
        $check = mysqli_query($conn, "SELECT COUNT(*) as total FROM cart WHERE buyer_id = $user_id");
        $cart_data = mysqli_fetch_assoc($check);
        
        if ($cart_data['total'] == 0) {
            $error_msg = "Keranjang belanja kosong!";
        } else {
            // Ambil semua item di keranjang
            $items_query = mysqli_query($conn,
                "SELECT c.product_id, c.quantity, p.price, p.seller_id, p.stock
                 FROM cart c
                 JOIN products p ON c.product_id = p.id
                 WHERE c.buyer_id = $user_id"
            );
            
            $items = [];
            $total_price = 0;
            $seller_id = null;
            $valid = true;
            
            while ($item = mysqli_fetch_assoc($items_query)) {
                // Cek stok
                if ($item['quantity'] > $item['stock']) {
                    $error_msg = "Stok produk tidak mencukupi!";
                    $valid = false;
                    break;
                }
                
                $items[] = $item;
                $total_price += ($item['price'] * $item['quantity']);
                
                // Semua produk harus dari seller yang sama
                if ($seller_id === null) {
                    $seller_id = $item['seller_id'];
                } elseif ($seller_id != $item['seller_id']) {
                    $error_msg = "Produk berasal dari penjual berbeda. Pisahkan checkout!";
                    $valid = false;
                    break;
                }
            }
            
            if ($valid) {
                // Generate order code
                $order_code = "ORD" . date('Ymd') . str_pad($user_id, 4, '0', STR_PAD_LEFT) . rand(100, 999);
                
                // Upload bukti pembayaran
                $upload = uploadPaymentProof($_FILES['payment_proof'], $order_code);
                
                if (isset($upload['error'])) {
                    $error_msg = $upload['error'];
                } else {
                    // Start transaction
                    mysqli_begin_transaction($conn);
                    
                    try {
                        // Insert ke tabel orders
                        $shipping_address = mysqli_real_escape_string($conn, $_POST['shipping_address']);
                        $payment_proof = $upload['filename'];
                        $status = 'pending';
                        
                        $stmt = mysqli_prepare($conn,
                            "INSERT INTO orders (
                                order_code, buyer_id, seller_id, total_price, 
                                payment_proof, status, shipping_address, created_at
                            ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())"
                        );
                        
                        mysqli_stmt_bind_param($stmt, "siidsss", 
                            $order_code, $user_id, $seller_id, $total_price, 
                            $payment_proof, $status, $shipping_address
                        );
                        
                        if (!mysqli_stmt_execute($stmt)) {
                            throw new Exception("Gagal membuat order");
                        }
                        
                        $order_id = mysqli_insert_id($conn);
                        
                        // Insert ke order_items
                        foreach ($items as $item) {
                            $stmt2 = mysqli_prepare($conn,
                                "INSERT INTO order_items (order_id, product_id, quantity, price) 
                                 VALUES (?, ?, ?, ?)"
                            );
                            mysqli_stmt_bind_param($stmt2, "iiid", 
                                $order_id, $item['product_id'], $item['quantity'], $item['price']
                            );
                            
                            if (!mysqli_stmt_execute($stmt2)) {
                                throw new Exception("Gagal menambahkan item order");
                            }
                            
                            // Update stok
                            $stmt3 = mysqli_prepare($conn,
                                "UPDATE products SET stock = stock - ? WHERE id = ?"
                            );
                            mysqli_stmt_bind_param($stmt3, "ii", $item['quantity'], $item['product_id']);
                            
                            if (!mysqli_stmt_execute($stmt3)) {
                                throw new Exception("Gagal update stok");
                            }
                        }
                        
                        // Kosongkan keranjang
                        mysqli_query($conn, "DELETE FROM cart WHERE buyer_id = $user_id");
                        
                        // Commit
                        mysqli_commit($conn);
                        
                        // Set session success
                        $_SESSION['cart_count'] = 0;
                        $_SESSION['order_success'] = "Checkout berhasil! Kode Order: $order_code";
                        
                        // Redirect
                        header("Location: pesanan_saya.php");
                        exit();
                        
                    } catch (Exception $e) {
                        mysqli_rollback($conn);
                        $error_msg = "Checkout gagal: " . $e->getMessage();
                    }
                }
            }
        }
    }
}

// ============================================
// AMBIL DATA KERANJANG
// ============================================
$query = mysqli_query($conn,
    "SELECT c.id as cart_id, c.quantity,
            p.id as product_id, p.name, p.price, p.stock, p.image_url, p.seller_id,
            u.full_name as seller_name,
            (c.quantity * p.price) as subtotal
     FROM cart c 
     JOIN products p ON c.product_id = p.id 
     JOIN users u ON p.seller_id = u.id
     WHERE c.buyer_id = $user_id 
     ORDER BY c.created_at DESC"
);

// Hitung total
$total_query = mysqli_query($conn,
    "SELECT 
        SUM(c.quantity * p.price) as grand_total,
        COUNT(c.id) as total_items,
        COUNT(DISTINCT p.seller_id) as total_sellers
     FROM cart c 
     JOIN products p ON c.product_id = p.id 
     WHERE c.buyer_id = $user_id"
);
$total_data = mysqli_fetch_assoc($total_query);
$grand_total = $total_data['grand_total'] ?? 0;
$total_items = $total_data['total_items'] ?? 0;
$total_sellers = $total_data['total_sellers'] ?? 0;

$_SESSION['cart_count'] = $total_items;

// Ambil alamat user
$user_query = mysqli_query($conn, "SELECT address FROM users WHERE id = $user_id");
$user_data = mysqli_fetch_assoc($user_query);
$default_address = $user_data['address'] ?? '';

// Fungsi untuk mendapatkan URL gambar dengan debug
function getProductImage($image_url, $book_name) {
    echo "<!-- DEBUG: image_url dari database = " . $image_url . " -->\n";
    
    if (!empty($image_url)) {
        // Coba path langsung ke folder uploads
        $path = 'uploads/' . $image_url;
        echo "<!-- DEBUG: Mencoba path = " . $path . " -->\n";
        
        // Cek apakah file benar-benar ada
        if (file_exists($path)) {
            echo "<!-- DEBUG: File DITEMUKAN di " . $path . " -->\n";
            return $path;
        } else {
            echo "<!-- DEBUG: File TIDAK DITEMUKAN di " . $path . " -->\n";
            echo "<!-- DEBUG: Current working directory = " . getcwd() . " -->\n";
            
            // Coba path absolut
            $abs_path = $_SERVER['DOCUMENT_ROOT'] . '/booklyn/uploads/' . $image_url;
            echo "<!-- DEBUG: Mencoba absolute path = " . $abs_path . " -->\n";
            
            if (file_exists($abs_path)) {
                echo "<!-- DEBUG: File DITEMUKAN di absolute path -->\n";
                return '/booklyn/uploads/' . $image_url;
            }
        }
    }
    
    echo "<!-- DEBUG: Menggunakan fallback emoji untuk " . $book_name . " -->\n";
    return ''; // Return empty string untuk trigger emoji
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Keranjang Belanja - Booklyn</title>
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
        
        /* SIDEBAR */
        .sidebar {
            width: 250px;
            background: #2c3e50;
            color: white;
            padding: 20px 0;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
        }
        
        .sidebar-header {
            padding: 0 20px 20px;
            border-bottom: 1px solid #34495e;
            margin-bottom: 20px;
        }
        
        .sidebar-header h2 {
            font-size: 20px;
            margin-bottom: 5px;
        }
        
        .sidebar-header p {
            font-size: 12px;
            color: #bdc3c7;
        }
        
        .sidebar-menu {
            list-style: none;
            padding: 0;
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
        }
        
        .sidebar-menu a:hover {
            background: #34495e;
        }
        
        .sidebar-menu a.active {
            background: #4a6bff;
            border-left: 4px solid #ffcc00;
        }
        
        .sidebar-icon {
            margin-right: 10px;
            width: 20px;
        }
        
        /* MAIN CONTENT */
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
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        /* MESSAGE */
        .message {
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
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
        
        /* CART */
        .cart-container {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }
        
        .cart-items {
            flex: 2;
            min-width: 300px;
        }
        
        .cart-summary {
            flex: 1;
            min-width: 300px;
        }
        
        .cart-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .cart-item {
            display: flex;
            gap: 15px;
            padding: 15px 0;
            border-bottom: 1px solid #eee;
        }
        
        .cart-item:last-child {
            border-bottom: none;
        }
        
        .item-image {
            width: 80px;
            height: 100px;
            border-radius: 5px;
            overflow: hidden;
            flex-shrink: 0;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #dee2e6;
            font-size: 40px;
            color: #6c757d;
        }
        
        .item-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        
        .item-image.no-image {
            background: #e9ecef;
        }
        
        .debug-info {
            font-size: 10px;
            color: #999;
            margin-top: 5px;
            padding: 2px 5px;
            background: #f5f5f5;
            border-radius: 3px;
            display: none; /* Sembunyikan secara default, bisa ditampilkan dengan inspect element */
        }
        
        .item-details {
            flex: 1;
        }
        
        .item-title {
            font-size: 16px;
            font-weight: bold;
            color: #2c3e50;
            margin-bottom: 5px;
        }
        
        .item-seller {
            font-size: 12px;
            color: #666;
            margin-bottom: 5px;
        }
        
        .item-price {
            color: #4a6bff;
            font-weight: bold;
            font-size: 16px;
            margin-bottom: 5px;
        }
        
        .item-stock {
            font-size: 12px;
            color: #28a745;
            margin-bottom: 10px;
        }
        
        .quantity-control {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .quantity-input {
            width: 70px;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 5px;
            text-align: center;
        }
        
        .update-btn {
            background: #4a6bff;
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 12px;
        }
        
        .update-btn:hover {
            background: #3a5bef;
        }
        
        .remove-btn {
            background: #ff4757;
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 12px;
        }
        
        .remove-btn:hover {
            background: #ff3747;
        }
        
        /* SUMMARY */
        .summary-title {
            font-size: 18px;
            font-weight: bold;
            color: #2c3e50;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #4a6bff;
        }
        
        .summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            padding: 5px 0;
        }
        
        .total-row {
            border-top: 2px solid #eee;
            margin-top: 10px;
            padding-top: 15px;
            font-size: 18px;
            font-weight: bold;
            color: #4a6bff;
        }
        
        /* FORM */
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #2c3e50;
        }
        
        .form-control {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-family: inherit;
        }
        
        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }
        
        /* PAYMENT */
        .payment-upload {
            background: #f8f9fa;
            border: 2px dashed #ddd;
            border-radius: 10px;
            padding: 20px;
            margin: 20px 0;
        }
        
        .file-input {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            background: white;
        }
        
        .file-hint {
            font-size: 12px;
            color: #666;
            margin-top: 10px;
        }
        
        .preview-container {
            margin-top: 15px;
            display: none;
        }
        
        .preview-image {
            max-width: 200px;
            max-height: 200px;
            border-radius: 5px;
            border: 1px solid #ddd;
        }
        
        .checkout-btn {
            background: #00b894;
            color: white;
            border: none;
            width: 100%;
            padding: 15px;
            border-radius: 5px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 20px;
        }
        
        .checkout-btn:hover {
            background: #00a085;
        }
        
        .checkout-btn:disabled {
            background: #b2bec3;
            cursor: not-allowed;
        }
        
        .warning-message {
            background: #fff3cd;
            color: #856404;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            border-left: 4px solid #ffc107;
        }
        
        .empty-cart {
            text-align: center;
            padding: 50px;
            background: white;
            border-radius: 10px;
        }
        
        .empty-cart h2 {
            color: #2c3e50;
            margin-bottom: 20px;
        }
        
        .shop-btn {
            display: inline-block;
            background: #4a6bff;
            color: white;
            text-decoration: none;
            padding: 12px 25px;
            border-radius: 5px;
            margin-top: 20px;
        }
        
        .shop-btn:hover {
            background: #3a5bef;
        }
        
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                position: relative;
                height: auto;
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .cart-container {
                flex-direction: column;
            }
            
            .cart-item {
                flex-direction: column;
            }
            
            .item-image {
                width: 100%;
                height: 200px;
                font-size: 60px;
            }
        }
    </style>
</head>
<body>
    <!-- SIDEBAR -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2><span class="sidebar-icon">📚</span> BOOKLYN</h2>
            <p>Pembeli</p>
        </div>
        
        <ul class="sidebar-menu">
            <li><a href="dashboard.php" class="<?php echo ($current_page == 'dashboard.php') ? 'active' : ''; ?>"><span class="sidebar-icon">🏠</span> Beranda</a></li>
            <li><a href="produk.php" class="<?php echo ($current_page == 'produk.php') ? 'active' : ''; ?>"><span class="sidebar-icon">📚</span> Semua Buku</a></li>
            <li><a href="cart.php" class="active"><span class="sidebar-icon">🛒</span> Keranjang <?php echo $total_items > 0 ? '<span style="background:#ff4757;color:white;padding:2px 8px;border-radius:10px;margin-left:5px;">'.$total_items.'</span>' : ''; ?></a></li>
            <li><a href="pesanan_saya.php"><span class="sidebar-icon">🛍️</span> Pesanan Saya</a></li>
            <li><a href="riwayat_belanja.php"><span class="sidebar-icon">📋</span> Riwayat Belanja</a></li>
            <li style="margin-top:20px;border-top:1px solid #34495e;padding-top:20px;"><a href="logout.php"><span class="sidebar-icon">🚪</span> Keluar</a></li>
        </ul>
    </div>

    <!-- MAIN CONTENT -->
    <div class="main-content">
        <div class="header">
            <h1><span>🛒</span> Keranjang Belanja</h1>
            <div><?php echo date('d M Y'); ?></div>
        </div>
        
        <?php if (isset($success_msg)): ?>
            <div class="message success"><span>✅</span> <?php echo $success_msg; ?></div>
        <?php endif; ?>
        
        <?php if (isset($error_msg)): ?>
            <div class="message error"><span>⚠️</span> <?php echo $error_msg; ?></div>
        <?php endif; ?>
        
        <!-- Tombol untuk melihat debug info (hanya untuk admin/developer) -->
        <div style="margin-bottom:10px; text-align:right;">
            <button onclick="toggleDebug()" style="padding:5px 10px; background:#6c757d; color:white; border:none; border-radius:3px; cursor:pointer;">Toggle Debug Info</button>
        </div>
        
        <?php if ($total_items > 0): ?>
            
            <?php if ($total_sellers > 1): ?>
                <div class="warning-message">
                    <strong>⚠️ Produk dari <?php echo $total_sellers; ?> penjual berbeda</strong><br>
                    Anda hanya bisa checkout produk dari SATU penjual dalam satu transaksi.
                </div>
            <?php endif; ?>
            
            <div class="cart-container">
                <!-- Daftar Item -->
                <div class="cart-items">
                    <div class="cart-card">
                        <h2 style="margin-bottom:20px;">Item di Keranjang (<?php echo $total_items; ?>)</h2>
                        
                        <?php 
                        $no = 1;
                        while ($item = mysqli_fetch_assoc($query)): 
                            $image_path = getProductImage($item['image_url'], $item['name']);
                        ?>
                        <div class="cart-item">
                            <div class="item-image <?php echo empty($image_path) ? 'no-image' : ''; ?>">
                                <?php if (!empty($image_path)): ?>
                                    <img src="<?php echo htmlspecialchars($image_path); ?>" 
                                         alt="<?php echo htmlspecialchars($item['name']); ?>"
                                         onerror="this.style.display='none'; this.parentElement.classList.add('no-image'); this.parentElement.innerHTML='📚'; console.log('Gagal load: <?php echo htmlspecialchars($image_path); ?>');">
                                <?php else: ?>
                                    📚
                                <?php endif; ?>
                            </div>
                            
                            <div class="item-details">
                                <h3 class="item-title"><?php echo htmlspecialchars($item['name']); ?></h3>
                                <div class="item-seller">Penjual: <?php echo htmlspecialchars($item['seller_name']); ?></div>
                                <div class="item-price">Rp <?php echo number_format($item['price'], 0, ',', '.'); ?></div>
                                <div class="item-stock">Stok: <?php echo $item['stock']; ?></div>
                                <div style="margin-bottom:10px;color:#4a6bff;font-weight:bold;">
                                    Subtotal: Rp <?php echo number_format($item['subtotal'], 0, ',', '.'); ?>
                                </div>
                                
                                <!-- Debug info (tersembunyi) -->
                                <div class="debug-info">
                                    <strong>Debug:</strong><br>
                                    Image URL DB: <?php echo htmlspecialchars($item['image_url'] ?: '(kosong)'); ?><br>
                                    Path dicoba: uploads/<?php echo htmlspecialchars($item['image_url']); ?><br>
                                    File exists: <?php echo file_exists('uploads/'.$item['image_url']) ? 'Ya' : 'Tidak'; ?><br>
                                    Full path: <?php echo realpath('uploads/'.$item['image_url']) ?: 'Tidak ditemukan'; ?>
                                </div>
                                
                                <form method="POST" class="quantity-control">
                                    <input type="hidden" name="cart_id" value="<?php echo $item['cart_id']; ?>">
                                    <input type="number" name="quantity" value="<?php echo $item['quantity']; ?>" min="1" max="<?php echo $item['stock']; ?>" class="quantity-input">
                                    <button type="submit" name="update_quantity" class="update-btn">Update</button>
                                </form>
                            </div>
                            
                            <form method="POST">
                                <input type="hidden" name="cart_id" value="<?php echo $item['cart_id']; ?>">
                                <button type="submit" name="remove_item" class="remove-btn" onclick="return confirm('Hapus produk ini?')">Hapus</button>
                            </form>
                        </div>
                        <?php endwhile; ?>
                    </div>
                </div>
                
                <!-- Ringkasan & Checkout -->
                <div class="cart-summary">
                    <div class="cart-card">
                        <h2 class="summary-title">Ringkasan Belanja</h2>
                        
                        <div class="summary-row">
                            <span>Total Item:</span>
                            <span style="font-weight:bold;"><?php echo $total_items; ?> item</span>
                        </div>
                        
                        <div class="summary-row">
                            <span>Subtotal:</span>
                            <span style="font-weight:bold;color:#4a6bff;">Rp <?php echo number_format($grand_total, 0, ',', '.'); ?></span>
                        </div>
                        
                        <div class="summary-row">
                            <span>Ongkir:</span>
                            <span>Rp 0</span>
                        </div>
                        
                        <div class="summary-row total-row">
                            <span>Total Belanja:</span>
                            <span>Rp <?php echo number_format($grand_total, 0, ',', '.'); ?></span>
                        </div>
                        
                        <!-- FORM CHECKOUT -->
                        <form method="POST" enctype="multipart/form-data">
                            <!-- Alamat Pengiriman - WAJIB -->
                            <div class="form-group">
                                <label class="form-label"><span style="color:red;">*</span> Alamat Pengiriman</label>
                                <textarea name="shipping_address" class="form-control" placeholder="Masukkan alamat lengkap" required><?php echo htmlspecialchars($default_address); ?></textarea>
                            </div>
                            
                            <!-- Upload Bukti Pembayaran - WAJIB -->
                            <div class="payment-upload">
                                <div style="font-weight:bold;margin-bottom:15px;">📤 Upload Bukti Pembayaran <span style="color:red;">*</span></div>
                                
                                <input type="file" name="payment_proof" id="payment_proof" class="file-input" accept=".jpg,.jpeg,.png,.gif,.pdf,.webp" required>
                                
                                <div class="file-hint">
                                    Format: JPG, PNG, GIF, PDF, WebP (Max 5MB)
                                </div>
                                
                                <div id="preview-container" class="preview-container">
                                    <img id="preview-image" class="preview-image" src="" alt="Preview">
                                </div>
                            </div>
                            
                            <!-- Info Rekening -->
                            <div style="background:#e3f2fd;padding:15px;border-radius:5px;margin-bottom:20px;">
                                <div style="font-weight:bold;margin-bottom:10px;">💳 Transfer ke:</div>
                                <div>Bank BCA</div>
                                <div style="font-weight:bold;">1234-5678-9012</div>
                                <div>a.n. Booklyn Store</div>
                                <div style="margin-top:10px;font-size:14px;color:#4a6bff;font-weight:bold;">
                                    Nominal: Rp <?php echo number_format($grand_total, 0, ',', '.'); ?>
                                </div>
                            </div>
                            
                            <?php if ($total_sellers > 1): ?>
                                <button type="button" class="checkout-btn" style="background:#b2bec3;" disabled>Pisahkan Checkout Per Penjual</button>
                            <?php else: ?>
                                <button type="submit" name="checkout" class="checkout-btn" onclick="return validateForm()">💳 Checkout Sekarang</button>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            </div>
            
        <?php else: ?>
            <!-- Keranjang Kosong -->
            <div class="empty-cart">
                <div style="font-size:60px;margin-bottom:20px;">🛒</div>
                <h2>Keranjang Belanja Kosong</h2>
                <p style="color:#666;margin-bottom:20px;">Belum ada buku di keranjang Anda.</p>
                <a href="produk.php" class="shop-btn">📚 Belanja Buku Sekarang</a>
            </div>
        <?php endif; ?>
    </div>

    <script>
    // Toggle debug info
    function toggleDebug() {
        const debugInfos = document.querySelectorAll('.debug-info');
        debugInfos.forEach(info => {
            if (info.style.display === 'none' || info.style.display === '') {
                info.style.display = 'block';
            } else {
                info.style.display = 'none';
            }
        });
    }
    
    // Preview gambar
    document.getElementById('payment_proof')?.addEventListener('change', function(e) {
        const file = e.target.files[0];
        const previewContainer = document.getElementById('preview-container');
        const previewImage = document.getElementById('preview-image');
        
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                previewImage.src = e.target.result;
                previewContainer.style.display = 'block';
            }
            reader.readAsDataURL(file);
        }
    });
    
    // Validasi form
    function validateForm() {
        const address = document.querySelector('textarea[name="shipping_address"]');
        const file = document.getElementById('payment_proof');
        
        if (!address.value.trim()) {
            alert('Alamat pengiriman wajib diisi!');
            address.focus();
            return false;
        }
        
        if (!file.value) {
            alert('Bukti pembayaran wajib diupload!');
            file.focus();
            return false;
        }
        
        return confirm('Yakin ingin checkout? Pastikan data sudah benar.');
    }
    
    // Validasi quantity
    document.querySelectorAll('.quantity-input').forEach(input => {
        input.addEventListener('change', function() {
            const max = parseInt(this.max);
            let value = parseInt(this.value);
            
            if (isNaN(value) || value < 1) {
                this.value = 1;
            } else if (value > max) {
                this.value = max;
                alert('Stok hanya tersedia ' + max);
            }
        });
    });
    </script>
</body>
</html>