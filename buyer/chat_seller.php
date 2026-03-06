<?php
// chat_seller.php - Halaman Chat untuk PEMBELI (chat dengan penjual)
session_start();

// Cek login - HARUS LOGIN
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Koneksi database
$host = "localhost";
$user = "root";
$pass = "";
$dbname = "booklyn";

$conn = mysqli_connect($host, $user, $pass, $dbname);
if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

$current_page = 'chat_seller.php';
$user_id = $_SESSION['user_id'];

// Ambil data user yang login
$user_query = mysqli_query($conn, "SELECT full_name, role FROM users WHERE id = $user_id");
$user_data = mysqli_fetch_assoc($user_query);
$user_name = $user_data['full_name'] ?? 'User';

// ============================================
// CEK PARAMETER DARI PRODUK
// ============================================
$selected_receiver_id = isset($_GET['receiver_id']) ? (int)$_GET['receiver_id'] : 0;
$selected_product_id = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;

// Jika ada receiver_id dari produk, langsung set sebagai receiver
if ($selected_receiver_id > 0 && $selected_receiver_id != $user_id) {
    // Validasi receiver adalah penjual
    $check_seller = mysqli_query($conn, "SELECT id, full_name, role FROM users WHERE id = $selected_receiver_id");
    $seller_data = mysqli_fetch_assoc($check_seller);
    
    if (!$seller_data || $seller_data['role'] != 'seller') {
        // Jika bukan penjual, reset ke 0
        $selected_receiver_id = 0;
        $selected_product_id = 0;
    }
}

// ============================================
// HITUNG PESAN BELUM DIBACA
// ============================================
$unread_query = mysqli_query($conn, "
    SELECT COUNT(*) as total FROM chat_messages 
    WHERE receiver_id = $user_id AND is_read = 0
");
$unread_data = mysqli_fetch_assoc($unread_query);
$unread_total = $unread_data['total'] ?? 0;

// ============================================
// KIRIM PESAN BARU (Pembeli ke Penjual)
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    $receiver_id = (int)$_POST['receiver_id'];
    $product_id = !empty($_POST['product_id']) ? (int)$_POST['product_id'] : 'NULL';
    $message = mysqli_real_escape_string($conn, trim($_POST['message']));
    
    if (!empty($message) && $receiver_id > 0 && $receiver_id != $user_id) {
        
        // Cek apakah receiver adalah penjual
        $check_receiver = mysqli_query($conn, "SELECT id FROM users WHERE id = $receiver_id AND role = 'seller'");
        
        if (mysqli_num_rows($check_receiver) > 0) {
            
            // Cek apakah sudah ada thread chat
            $check_thread = mysqli_query($conn, "
                SELECT id FROM chat_threads 
                WHERE (user1_id = $user_id AND user2_id = $receiver_id) 
                   OR (user1_id = $receiver_id AND user2_id = $user_id)
            ");
            
            if (mysqli_num_rows($check_thread) == 0) {
                // Buat thread baru
                $product_value = ($product_id != 'NULL') ? $product_id : 'NULL';
                mysqli_query($conn, "
                    INSERT INTO chat_threads (user1_id, user2_id, product_id, last_message_at) 
                    VALUES ($user_id, $receiver_id, $product_value, NOW())
                ");
            } else {
                // Update last_message_at di thread yang ada
                $thread_data = mysqli_fetch_assoc($check_thread);
                mysqli_query($conn, "
                    UPDATE chat_threads SET last_message_at = NOW() 
                    WHERE id = {$thread_data['id']}
                ");
            }
            
            // Simpan pesan
            $product_value = ($product_id != 'NULL') ? $product_id : 'NULL';
            mysqli_query($conn, "
                INSERT INTO chat_messages (sender_id, receiver_id, product_id, message, created_at, is_read) 
                VALUES ($user_id, $receiver_id, $product_value, '$message', NOW(), 0)
            ");
            
            // Redirect ke halaman yang sama untuk refresh
            header("Location: chat_seller.php?receiver_id=$receiver_id" . ($product_id != 'NULL' ? "&product_id=$product_id" : ""));
            exit;
        }
    }
}

// ============================================
// TANDAI PESAN SUDAH DIBACA
// ============================================
if ($selected_receiver_id > 0) {
    mysqli_query($conn, "
        UPDATE chat_messages SET is_read = 1 
        WHERE sender_id = $selected_receiver_id AND receiver_id = $user_id AND is_read = 0
    ");
}

// ============================================
// AMBIL DAFTAR THREAD CHAT
// ============================================
$threads_query = mysqli_query($conn, "
    SELECT 
        ct.id as thread_id,
        ct.user1_id,
        ct.user2_id,
        ct.product_id,
        ct.last_message_at,
        p.name as product_name,
        -- Identifikasi penjual
        CASE 
            WHEN u1.role = 'seller' THEN u1.id
            ELSE u2.id
        END as seller_id,
        CASE 
            WHEN u1.role = 'seller' THEN u1.full_name
            ELSE u2.full_name
        END as seller_name,
        u1.status as user1_status,
        u2.status as user2_status,
        -- Pesan terakhir
        (SELECT message FROM chat_messages cm2 
         WHERE (cm2.sender_id = ct.user1_id AND cm2.receiver_id = ct.user2_id) 
            OR (cm2.sender_id = ct.user2_id AND cm2.receiver_id = ct.user1_id) 
         ORDER BY cm2.created_at DESC LIMIT 1) as last_message,
        -- Hitung pesan belum dibaca
        (SELECT COUNT(*) FROM chat_messages cm3 
         WHERE cm3.sender_id = seller_id 
           AND cm3.receiver_id = $user_id 
           AND cm3.is_read = 0) as unread_count
    FROM chat_threads ct
    JOIN users u1 ON ct.user1_id = u1.id
    JOIN users u2 ON ct.user2_id = u2.id
    LEFT JOIN products p ON ct.product_id = p.id
    WHERE (ct.user1_id = $user_id OR ct.user2_id = $user_id)
    ORDER BY ct.last_message_at DESC
");

// ============================================
// AMBIL PESAN DENGAN PENJUAL TERTENTU
// ============================================
$selected_seller = null;
$messages = [];

if ($selected_receiver_id > 0 && $selected_receiver_id != $user_id) {
    // Ambil data penjual
    $seller_query = mysqli_query($conn, "
        SELECT id, full_name, role, status 
        FROM users 
        WHERE id = $selected_receiver_id
    ");
    $selected_seller = mysqli_fetch_assoc($seller_query);
    
    if ($selected_seller) {
        // Ambil pesan dengan penjual ini
        $messages_query = mysqli_query($conn, "
            SELECT 
                cm.*, 
                u.full_name as sender_name,
                p.name as product_name,
                p.price as product_price
            FROM chat_messages cm
            JOIN users u ON cm.sender_id = u.id
            LEFT JOIN products p ON cm.product_id = p.id
            WHERE (cm.sender_id = $user_id AND cm.receiver_id = $selected_receiver_id)
               OR (cm.sender_id = $selected_receiver_id AND cm.receiver_id = $user_id)
            ORDER BY cm.created_at ASC
        ");
        
        while ($msg = mysqli_fetch_assoc($messages_query)) {
            $messages[] = $msg;
        }
    }
}

// Fungsi format waktu
function formatMessageTime($timestamp) {
    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $message_date = date('Y-m-d', strtotime($timestamp));
    
    if ($message_date == $today) {
        return date('H:i', strtotime($timestamp));
    } elseif ($message_date == $yesterday) {
        return 'Kemarin ' . date('H:i', strtotime($timestamp));
    } else {
        return date('d/m/Y H:i', strtotime($timestamp));
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chat Penjual - Booklyn</title>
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
        
        /* Sidebar */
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
            text-align: center;
        }
        
        .sidebar-header h2 {
            font-size: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        
        .user-info {
            background: #34495e;
            padding: 15px 20px;
            margin: 10px 0 20px;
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
        }
        
        .sidebar-menu a {
            color: #ecf0f1;
            text-decoration: none;
            display: flex;
            align-items: center;
            padding: 12px 20px;
            transition: 0.3s;
            border-left: 4px solid transparent;
            position: relative;
        }
        
        .sidebar-menu a:hover {
            background: #34495e;
        }
        
        .sidebar-menu a.active {
            background: #4a6bff;
            border-left-color: #ffcc00;
        }
        
        .sidebar-icon {
            margin-right: 10px;
            width: 20px;
        }
        
        .unread-badge {
            background: #ff4757;
            color: white;
            border-radius: 50%;
            padding: 2px 6px;
            font-size: 10px;
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
        }
        
        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: 250px;
            padding: 20px;
            height: 100vh;
            display: flex;
            flex-direction: column;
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
        
        /* Chat Container */
        .chat-container {
            flex: 1;
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
            display: flex;
            height: calc(100vh - 140px);
        }
        
        /* Chat Sidebar */
        .chat-sidebar {
            width: 300px;
            background: #f8f9fa;
            border-right: 1px solid #ddd;
            overflow-y: auto;
        }
        
        .chat-sidebar-header {
            padding: 15px;
            background: #4a6bff;
            color: white;
            font-weight: bold;
        }
        
        .chat-list {
            list-style: none;
        }
        
        .chat-item {
            padding: 15px;
            border-bottom: 1px solid #eee;
            cursor: pointer;
            transition: 0.3s;
            position: relative;
        }
        
        .chat-item:hover {
            background: #e9ecef;
        }
        
        .chat-item.active {
            background: #e3f2fd;
            border-left: 4px solid #4a6bff;
        }
        
        .chat-item-info {
            display: flex;
            gap: 10px;
        }
        
        .chat-item-avatar {
            width: 45px;
            height: 45px;
            background: #ff9800;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 18px;
            flex-shrink: 0;
        }
        
        .chat-item-details {
            flex: 1;
        }
        
        .chat-item-name {
            font-weight: bold;
            margin-bottom: 3px;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .seller-badge {
            font-size: 10px;
            background: #ffc107;
            color: #000;
            padding: 2px 5px;
            border-radius: 3px;
        }
        
        .chat-item-product {
            font-size: 11px;
            color: #666;
            background: #e9ecef;
            padding: 2px 6px;
            border-radius: 10px;
            display: inline-block;
            margin-top: 3px;
        }
        
        .chat-item-time {
            font-size: 10px;
            color: #999;
            position: absolute;
            top: 15px;
            right: 15px;
        }
        
        .chat-item-last-message {
            font-size: 11px;
            color: #666;
            margin-top: 3px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 180px;
        }
        
        .chat-item-unread {
            background: #ff4757;
            color: white;
            border-radius: 50%;
            min-width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 10px;
            font-weight: bold;
            position: absolute;
            bottom: 15px;
            right: 15px;
        }
        
        /* Chat Main */
        .chat-main {
            flex: 1;
            display: flex;
            flex-direction: column;
            background: white;
        }
        
        .chat-header {
            padding: 15px 20px;
            background: #f8f9fa;
            border-bottom: 1px solid #ddd;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .chat-header-avatar {
            width: 45px;
            height: 45px;
            background: #ff9800;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 18px;
        }
        
        .chat-header-info {
            flex: 1;
        }
        
        .chat-header-name {
            font-weight: bold;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .chat-header-status {
            font-size: 12px;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            display: inline-block;
        }
        
        /* Product Preview */
        .chat-product-preview {
            background: #e3f2fd;
            padding: 10px 15px;
            margin: 0 20px 10px 20px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 13px;
            border: 1px solid #bbdefb;
        }
        
        .chat-product-image {
            width: 40px;
            height: 40px;
            background: #ddd;
            border-radius: 5px;
            object-fit: cover;
        }
        
        .chat-product-details {
            flex: 1;
        }
        
        .chat-product-name {
            font-weight: bold;
            color: #1976d2;
        }
        
        .chat-product-price {
            color: #4a6bff;
            font-weight: bold;
        }
        
        /* Messages */
        .chat-messages {
            flex: 1;
            padding: 20px;
            overflow-y: auto;
            background: #fafafa;
            display: flex;
            flex-direction: column;
        }
        
        .message {
            max-width: 70%;
            margin-bottom: 15px;
            display: flex;
            flex-direction: column;
        }
        
        .message.sent {
            align-self: flex-end;
        }
        
        .message.received {
            align-self: flex-start;
        }
        
        .message-content {
            padding: 12px 15px;
            border-radius: 18px;
            position: relative;
            word-wrap: break-word;
        }
        
        .message.sent .message-content {
            background: #4a6bff;
            color: white;
            border-bottom-right-radius: 5px;
        }
        
        .message.received .message-content {
            background: #e9ecef;
            color: #333;
            border-bottom-left-radius: 5px;
        }
        
        .message-product {
            font-size: 11px;
            margin-top: 5px;
            padding-top: 5px;
            border-top: 1px solid rgba(0,0,0,0.1);
        }
        
        .message-time {
            font-size: 10px;
            margin-top: 5px;
            opacity: 0.7;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .message.sent .message-time {
            justify-content: flex-end;
        }
        
        .message-status {
            font-size: 10px;
        }
        
        /* Chat Input */
        .chat-input-container {
            padding: 20px;
            background: #f8f9fa;
            border-top: 1px solid #ddd;
        }
        
        .chat-input-form {
            display: flex;
            gap: 10px;
        }
        
        .chat-input {
            flex: 1;
            padding: 12px 15px;
            border: 2px solid #ddd;
            border-radius: 25px;
            font-size: 14px;
            outline: none;
            transition: 0.3s;
        }
        
        .chat-input:focus {
            border-color: #4a6bff;
        }
        
        .chat-send-btn {
            background: #4a6bff;
            color: white;
            border: none;
            width: 45px;
            height: 45px;
            border-radius: 50%;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            transition: 0.3s;
        }
        
        .chat-send-btn:hover {
            background: #3a5bef;
            transform: scale(1.05);
        }
        
        /* Empty State */
        .empty-chat {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: #999;
            padding: 40px;
            text-align: center;
        }
        
        .empty-chat h3 {
            margin: 20px 0 10px;
            color: #666;
        }
        
        .empty-chat p {
            font-size: 14px;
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
            .chat-container {
                flex-direction: column;
            }
            .chat-sidebar {
                width: 100%;
                max-height: 300px;
            }
        }
    </style>
</head>
<body>
   <!-- Sidebar -->
<div class="sidebar">
    <div class="sidebar-header">
        <h2><span class="sidebar-icon">📚</span> BOOKLYN</h2>
        <p>Pembeli</p>
    </div>
    
    <div class="user-info">
        <div class="user-avatar">
            <?php echo strtoupper(substr($user_name, 0, 1)); ?>
        </div>
        <div class="user-details">
            <div class="user-name"><?php echo htmlspecialchars($user_name); ?></div>
            <div class="user-role">Pembeli</div>
        </div>
    </div>
    
    <ul class="sidebar-menu">
        <li><a href="dashboard.php"><span class="sidebar-icon">🏠</span> Beranda</a></li>
        <li><a href="produk.php"><span class="sidebar-icon">📚</span> Semua Buku</a></li>
        <li><a href="chat_seller.php" class="active"><span class="sidebar-icon">💬</span> Chat Penjual
            <?php if($unread_total > 0): ?>
                <span class="unread-badge"><?= $unread_total ?></span>
            <?php endif; ?>
        </a></li>
        <li><a href="pesanan_saya.php"><span class="sidebar-icon">🛍️</span> Pesanan Saya</a></li>
        <li><a href="cart.php"><span class="sidebar-icon">🛒</span> Keranjang</a></li>
        
        <!-- ===== MENU LAPORAN PEMBELIAN (BARU DITAMBAHKAN) ===== -->
        <li><a href="laporan_pembelian.php"><span class="sidebar-icon">📊</span> Laporan Pembelian
        </a>
    </li>
        
        <li><a href="logout.php"><span class="sidebar-icon">🚪</span> Keluar</a></li>
    </ul>
</div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="header">
            <h1><span>💬</span> Chat dengan Penjual</h1>
        </div>
        
        <div class="chat-container">
            <!-- Daftar Chat -->
            <div class="chat-sidebar">
                <div class="chat-sidebar-header">
                    <span>Daftar Penjual</span>
                </div>
                
                <ul class="chat-list">
                    <?php 
                    if($threads_query && mysqli_num_rows($threads_query) > 0):
                        while($thread = mysqli_fetch_assoc($threads_query)): 
                            $is_active = ($selected_receiver_id == $thread['seller_id']);
                    ?>
                    <!-- PERBAIKAN DI SINI: Hanya pakai receiver_id -->
                    <li class="chat-item <?php echo $is_active ? 'active' : ''; ?>" 
                        onclick="window.location.href='chat_seller.php?receiver_id=<?php echo $thread['seller_id']; ?>'">
                        <div class="chat-item-info">
                            <div class="chat-item-avatar">
                                <?php echo strtoupper(substr($thread['seller_name'], 0, 1)); ?>
                            </div>
                            <div class="chat-item-details">
                                <div class="chat-item-name">
                                    <?php echo htmlspecialchars($thread['seller_name']); ?>
                                    <span class="seller-badge">Penjual</span>
                                </div>
                                <?php if($thread['product_name']): ?>
                                <div class="chat-item-product">
                                    🏷️ <?php echo htmlspecialchars(substr($thread['product_name'], 0, 20)); ?>
                                </div>
                                <?php endif; ?>
                                <div class="chat-item-last-message">
                                    <?php echo htmlspecialchars(substr($thread['last_message'] ?? 'Mulai percakapan', 0, 30)); ?>
                                </div>
                            </div>
                            <span class="chat-item-time"><?php echo formatMessageTime($thread['last_message_at']); ?></span>
                        </div>
                        <?php if($thread['unread_count'] > 0 && !$is_active): ?>
                        <span class="chat-item-unread"><?php echo $thread['unread_count']; ?></span>
                        <?php endif; ?>
                    </li>
                    <?php 
                        endwhile; 
                    else: 
                    ?>
                    <li style="padding: 30px; text-align: center; color: #999;">
                        <p>Belum ada percakapan</p>
                        <small>Klik tombol Chat Penjual di halaman produk</small>
                    </li>
                    <?php endif; ?>
                </ul>
            </div>
            
            <!-- Area Chat -->
            <div class="chat-main">
                <?php if($selected_receiver_id > 0 && $selected_seller): ?>
                <!-- Header -->
                <div class="chat-header">
                    <div class="chat-header-avatar">
                        <?php echo strtoupper(substr($selected_seller['full_name'], 0, 1)); ?>
                    </div>
                    <div class="chat-header-info">
                        <div class="chat-header-name">
                            <?php echo htmlspecialchars($selected_seller['full_name']); ?>
                            <span class="seller-badge">Penjual</span>
                        </div>
                        <div class="chat-header-status">
                            <span class="status-dot" style="background: <?php echo ($selected_seller['status'] ?? 'offline') == 'online' ? '#28a745' : '#6c757d'; ?>;"></span>
                            <?php echo ucfirst($selected_seller['status'] ?? 'offline'); ?>
                        </div>
                    </div>
                </div>
                
                <!-- Product Preview -->
                <?php if($selected_product_id > 0): 
                    $product = mysqli_fetch_assoc(mysqli_query($conn, "SELECT name, price FROM products WHERE id = $selected_product_id"));
                    if($product):
                ?>
                <div class="chat-product-preview">
                    <div class="chat-product-details">
                        <div class="chat-product-name"><?php echo htmlspecialchars($product['name']); ?></div>
                        <div class="chat-product-price">Rp <?php echo number_format($product['price'], 0, ',', '.'); ?></div>
                    </div>
                </div>
                <?php endif; endif; ?>
                
                <!-- Messages -->
                <div class="chat-messages" id="chat-messages">
                    <?php if(!empty($messages)): ?>
                        <?php foreach($messages as $msg): 
                            $is_sent = ($msg['sender_id'] == $user_id);
                        ?>
                        <div class="message <?php echo $is_sent ? 'sent' : 'received'; ?>">
                            <div class="message-content">
                                <div><?php echo nl2br(htmlspecialchars($msg['message'])); ?></div>
                                <?php if($msg['product_name']): ?>
                                <div class="message-product">
                                    🏷️ <?php echo htmlspecialchars($msg['product_name']); ?>
                                </div>
                                <?php endif; ?>
                            </div>
                            <div class="message-time">
                                <?php echo formatMessageTime($msg['created_at']); ?>
                                <?php if($is_sent): ?>
                                    <span class="message-status"><?php echo $msg['is_read'] ? '✓✓ Dibaca' : '✓ Terkirim'; ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                    <div class="empty-chat">
                        <span style="font-size: 48px;">💬</span>
                        <h3>Belum ada pesan</h3>
                        <p>Kirim pesan pertama Anda ke <?php echo htmlspecialchars($selected_seller['full_name']); ?></p>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Input -->
                <div class="chat-input-container">
                    <form method="POST" class="chat-input-form" id="chatForm">
                        <input type="hidden" name="send_message" value="1">
                        <input type="hidden" name="receiver_id" value="<?php echo $selected_receiver_id; ?>">
                        <input type="hidden" name="product_id" value="<?php echo $selected_product_id; ?>">
                        
                        <input type="text" 
                               name="message" 
                               class="chat-input" 
                               placeholder="Ketik pesan..." 
                               required
                               autocomplete="off"
                               id="messageInput">
                        
                        <button type="submit" class="chat-send-btn" id="sendBtn">➤</button>
                    </form>
                </div>
                
                <?php else: ?>
                <div class="empty-chat">
                    <span style="font-size: 64px;">💬</span>
                    <h3>Pilih Penjual</h3>
                    <p>Klik tombol Chat Penjual di halaman produk untuk mulai chatting</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
    function scrollToBottom() {
        const div = document.getElementById('chat-messages');
        if(div) div.scrollTop = div.scrollHeight;
    }
    
    window.onload = function() {
        scrollToBottom();
        const messageInput = document.getElementById('messageInput');
        if(messageInput) messageInput.focus();
    };
    
    // Auto refresh pesan setiap 5 detik tanpa reload halaman
    <?php if($selected_receiver_id > 0): ?>
    setInterval(function() {
        const currentUrl = window.location.href.split('?')[0] + '?receiver_id=<?php echo $selected_receiver_id; ?>' + (<?php echo $selected_product_id; ?> ? '&product_id=<?php echo $selected_product_id; ?>' : '');
        
        fetch(currentUrl)
            .then(response => response.text())
            .then(html => {
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                const newMessages = doc.getElementById('chat-messages');
                const oldMessages = document.getElementById('chat-messages');
                
                if(newMessages && oldMessages) {
                    oldMessages.innerHTML = newMessages.innerHTML;
                    scrollToBottom();
                }
            });
    }, 5000);
    <?php endif; ?>
    
    // Kirim pesan dengan Enter
    document.getElementById('chatForm')?.addEventListener('keypress', function(e) {
        if(e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            document.getElementById('sendBtn').click();
        }
    });
    </script>
</body>
</html>