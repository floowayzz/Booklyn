<?php
// chat.php - Halaman Chat untuk PENJUAL (membalas pesan pembeli)
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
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

$user_id = $_SESSION['user_id'];

// Cek role - hanya penjual atau superadmin yang bisa akses
$user_check = mysqli_query($conn, "SELECT role, full_name FROM users WHERE id = $user_id");
$user_data = mysqli_fetch_assoc($user_check);
if (!$user_data || ($user_data['role'] != 'seller' && $user_data['role'] != 'superadmin')) {
    header('Location: dashboard.php');
    exit();
}

$current_page = basename($_SERVER['PHP_SELF']);

// ============================================
// PROSES KIRIM PESAN (Penjual ke Pembeli)
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    $receiver_id = (int)$_POST['receiver_id'];
    $product_id = !empty($_POST['product_id']) ? (int)$_POST['product_id'] : 'NULL';
    $message = mysqli_real_escape_string($conn, trim($_POST['message']));
    
    if (!empty($message) && $receiver_id > 0 && $receiver_id != $user_id) {
        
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
        $insert = mysqli_query($conn, "
            INSERT INTO chat_messages (sender_id, receiver_id, product_id, message, created_at, is_read) 
            VALUES ($user_id, $receiver_id, $product_value, '$message', NOW(), 0)
        ");
        
        if ($insert) {
            header("Location: chat.php?receiver_id=" . $receiver_id . ($product_id != 'NULL' ? "&product_id=$product_id" : ""));
            exit();
        }
    }
}

// ============================================
// TANDAI PESAN SUDAH DIBACA
// ============================================
if (isset($_GET['receiver_id'])) {
    $sender_id = (int)$_GET['receiver_id'];
    mysqli_query($conn, "
        UPDATE chat_messages SET is_read = 1 
        WHERE sender_id = $sender_id AND receiver_id = $user_id AND is_read = 0
    ");
}

// ============================================
// HITUNG TOTAL PESAN BELUM DIBACA
// ============================================
$unread_query = mysqli_query($conn, "
    SELECT COUNT(*) as total FROM chat_messages 
    WHERE receiver_id = $user_id AND is_read = 0
");
$unread_data = mysqli_fetch_assoc($unread_query);
$unread_total = $unread_data['total'] ?? 0;

// ============================================
// AMBIL DAFTAR PERCAKAPAN (Hanya dengan Pembeli)
// ============================================
$conversations = mysqli_query($conn, "
    SELECT 
        ct.id as thread_id,
        ct.last_message_at,
        CASE 
            WHEN ct.user1_id = $user_id THEN ct.user2_id 
            ELSE ct.user1_id 
        END as buyer_id,
        u.full_name as buyer_name,
        u.role as buyer_role,
        u.status as buyer_status,
        ct.product_id as thread_product_id,
        p.name as thread_product_name,
        (SELECT message FROM chat_messages cm2 
         WHERE (cm2.sender_id = $user_id AND cm2.receiver_id = buyer_id) 
            OR (cm2.sender_id = buyer_id AND cm2.receiver_id = $user_id) 
         ORDER BY cm2.created_at DESC LIMIT 1) as last_message,
        (SELECT COUNT(*) FROM chat_messages cm3 
         WHERE cm3.sender_id = buyer_id AND cm3.receiver_id = $user_id AND cm3.is_read = 0) as unread_count
    FROM chat_threads ct
    JOIN users u ON u.id = CASE 
                                WHEN ct.user1_id = $user_id THEN ct.user2_id 
                                ELSE ct.user1_id 
                            END
    LEFT JOIN products p ON ct.product_id = p.id
    WHERE (ct.user1_id = $user_id OR ct.user2_id = $user_id)
        AND u.role = 'buyer'  -- HANYA PEMBELI
    ORDER BY ct.last_message_at DESC
");

// ============================================
// AMBIL PESAN DENGAN PEMBELI TERTENTU
// ============================================
$selected_receiver_id = isset($_GET['receiver_id']) ? (int)$_GET['receiver_id'] : 0;
$selected_product_id = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;
$selected_buyer = null;
$messages = [];

if ($selected_receiver_id > 0 && $selected_receiver_id != $user_id) {
    // Ambil data pembeli
    $buyer_query = mysqli_query($conn, "
        SELECT id, full_name, role, status 
        FROM users 
        WHERE id = $selected_receiver_id AND role = 'buyer'
    ");
    $selected_buyer = mysqli_fetch_assoc($buyer_query);
    
    if ($selected_buyer) {
        // Ambil pesan
        $messages_query = mysqli_query($conn, "
            SELECT 
                cm.*, 
                u.full_name as sender_name,
                u.role as sender_role,
                p.name as product_name,
                p.price as product_price,
                p.image_url as product_image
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
        
        // Tandai sudah dibaca
        mysqli_query($conn, "
            UPDATE chat_messages SET is_read = 1 
            WHERE sender_id = $selected_receiver_id AND receiver_id = $user_id AND is_read = 0
        ");
    }
} else {
    // Jika tidak ada receiver_id yang dipilih, ambil chat pertama
    if ($conversations && mysqli_num_rows($conversations) > 0) {
        mysqli_data_seek($conversations, 0);
        $first_chat = mysqli_fetch_assoc($conversations);
        $selected_receiver_id = $first_chat['buyer_id'];
        $selected_product_id = $first_chat['thread_product_id'] ?? 0;
        header("Location: chat.php?receiver_id=$selected_receiver_id" . ($selected_product_id ? "&product_id=$selected_product_id" : ""));
        exit();
    }
    // Reset pointer
    if ($conversations) mysqli_data_seek($conversations, 0);
}

// ============================================
// AMBIL PRODUK PENJUAL UNTUK DIPILIH SAAT MEMBALAS
// ============================================
$products_query = mysqli_query($conn, "
    SELECT id, name, price, image_url 
    FROM products 
    WHERE seller_id = $user_id AND stock > 0 
    ORDER BY name ASC
");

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
    <title>Chat dengan Pembeli - Booklyn (Penjual)</title>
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
            margin: 10px 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #28a745;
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
            padding: 10px 0;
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
        }
        
        .sidebar-menu a.active {
            background: #28a745;
            border-left-color: #ffcc00;
        }
        
        .sidebar-icon {
            margin-right: 10px;
            width: 20px;
            text-align: center;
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
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }
        
        .header {
            background: white;
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .header h1 {
            font-size: 22px;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .header-stats {
            background: #e8f5e9;
            color: #28a745;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: bold;
        }
        
        /* Chat Container */
        .chat-container {
            display: flex;
            gap: 20px;
            flex: 1;
            min-height: 0;
            background: transparent;
        }
        
        /* Daftar Chat */
        .chat-list {
            width: 320px;
            background: white;
            border-radius: 10px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .chat-list-header {
            padding: 15px;
            border-bottom: 1px solid #eee;
            background: #f8f9fa;
        }
        
        .chat-list-header h3 {
            font-size: 16px;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .chat-items {
            flex: 1;
            overflow-y: auto;
        }
        
        .chat-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 15px;
            border-bottom: 1px solid #f0f0f0;
            text-decoration: none;
            color: inherit;
            transition: all 0.3s;
            position: relative;
            cursor: pointer;
        }
        
        .chat-item:hover {
            background: #f8f9fa;
        }
        
        .chat-item.active {
            background: #e3f2fd;
            border-left: 4px solid #28a745;
        }
        
        .chat-avatar {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: #28a745;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            font-weight: bold;
            flex-shrink: 0;
        }
        
        .chat-info {
            flex: 1;
            min-width: 0;
        }
        
        .chat-name {
            font-weight: bold;
            color: #2c3e50;
            margin-bottom: 3px;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .chat-name span {
            font-size: 10px;
            background: #17a2b8;
            color: white;
            padding: 2px 5px;
            border-radius: 3px;
        }
        
        .chat-last-message {
            font-size: 12px;
            color: #666;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-bottom: 2px;
        }
        
        .chat-time {
            font-size: 10px;
            color: #999;
        }
        
        .chat-product-tag {
            font-size: 10px;
            background: #e9ecef;
            padding: 2px 6px;
            border-radius: 10px;
            display: inline-block;
            margin-top: 3px;
            color: #666;
        }
        
        .unread-count {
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
            top: 15px;
            right: 15px;
            padding: 0 5px;
        }
        
        /* Chat Box */
        .chat-box {
            flex: 1;
            background: white;
            border-radius: 10px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .chat-box-header {
            padding: 15px 20px;
            border-bottom: 1px solid #eee;
            background: #f8f9fa;
        }
        
        .chat-box-header h3 {
            color: #2c3e50;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .chat-box-header .buyer-status {
            font-size: 12px;
            display: flex;
            align-items: center;
            gap: 5px;
            margin-top: 3px;
        }
        
        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            display: inline-block;
        }
        
        .chat-messages {
            flex: 1;
            padding: 20px;
            overflow-y: auto;
            background: #fafafa;
            display: flex;
            flex-direction: column;
        }
        
        .message {
            margin-bottom: 15px;
            max-width: 70%;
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
            border-radius: 15px;
            position: relative;
            word-wrap: break-word;
        }
        
        .sent .message-content {
            background: #28a745;
            color: white;
            border-bottom-right-radius: 5px;
        }
        
        .received .message-content {
            background: white;
            border: 1px solid #e9ecef;
            border-bottom-left-radius: 5px;
        }
        
        .message-product {
            font-size: 11px;
            margin-top: 5px;
            padding-top: 5px;
            border-top: 1px solid rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .message-time {
            font-size: 10px;
            margin-top: 5px;
            opacity: 0.7;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .sent .message-time {
            justify-content: flex-end;
        }
        
        .message-status {
            font-size: 10px;
            color: #999;
        }
        
        /* Chat Input */
        .chat-input {
            padding: 20px;
            border-top: 1px solid #eee;
            background: white;
        }
        
        .chat-form {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        
        .product-select {
            padding: 10px;
            border: 2px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
            outline: none;
        }
        
        .product-select:focus {
            border-color: #28a745;
        }
        
        .message-input-wrapper {
            display: flex;
            gap: 10px;
            align-items: flex-end;
        }
        
        .message-input {
            flex: 1;
            padding: 12px;
            border: 2px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
            resize: none;
            min-height: 80px;
            font-family: inherit;
            outline: none;
        }
        
        .message-input:focus {
            border-color: #28a745;
        }
        
        .send-btn {
            background: #28a745;
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 5px;
            font-weight: bold;
            cursor: pointer;
            height: 45px;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s;
        }
        
        .send-btn:hover {
            background: #218838;
            transform: scale(1.02);
        }
        
        .send-btn:disabled {
            background: #ccc;
            cursor: not-allowed;
        }
        
        /* Empty State */
        .empty-state {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            color: #666;
            padding: 40px;
        }
        
        .empty-icon {
            font-size: 60px;
            margin-bottom: 20px;
            background: #e7f3ff;
            width: 120px;
            height: 120px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .empty-state h3 {
            margin-bottom: 10px;
            color: #2c3e50;
        }
        
        /* Loading */
        .loading {
            text-align: center;
            padding: 20px;
            color: #999;
        }
        
        /* Responsive */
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
            
            .chat-list {
                width: 100%;
                max-height: 300px;
            }
        }
    </style>
</head>
<body>
    <!-- SIDEBAR -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2><span class="sidebar-icon">📚</span> BOOKLYN</h2>
            <p>Penjual</p>
        </div>
        
        <div class="user-info">
            <div class="user-avatar">
                <?php echo strtoupper(substr($user_data['full_name'] ?? 'U', 0, 1)); ?>
            </div>
            <div class="user-details">
                <div class="user-name"><?php echo htmlspecialchars($user_data['full_name'] ?? 'Penjual'); ?></div>
                <div class="user-role">Penjual</div>
            </div>
        </div>
        
        <ul class="sidebar-menu">
            <li><a href="index.php"><span class="sidebar-icon">🏠</span> Dashboard</a></li>
            <li><a href="products.php"><span class="sidebar-icon">📦</span> Produk Saya</a></li>
            <li><a href="orders.php"><span class="sidebar-icon">📥</span> Pesanan</a></li>
            <li><a href="chat.php" class="active">
                <span class="sidebar-icon">💬</span> Chat Pembeli
                <?php if ($unread_total > 0): ?>
                    <span class="unread-badge"><?php echo $unread_total; ?></span>
                <?php endif; ?>
            </a></li>
            <li><a href="laporan_penjual.php"><span class="sidebar-icon">📊</span> Laporan</a></li>

            <li style="margin-top: 20px; border-top: 1px solid #34495e;">
                <a href="logout.php"><span class="sidebar-icon">🚪</span> Keluar</a>
            </li>
        </ul>
    </div>
    
    <!-- MAIN CONTENT -->
    <div class="main-content">
        <div class="header">
            <h1>
                <span>💬</span> Chat dengan Pembeli
                <?php if ($unread_total > 0): ?>
                    <span class="header-stats"><?php echo $unread_total; ?> pesan baru</span>
                <?php endif; ?>
            </h1>
            <div class="header-info">
                <span>Total Percakapan: <?php echo $conversations ? mysqli_num_rows($conversations) : 0; ?></span>
            </div>
        </div>
        
        <div class="chat-container">
            <!-- Daftar Chat -->
            <div class="chat-list">
                <div class="chat-list-header">
                    <h3>
                        <span>👥</span> Daftar Pembeli
                    </h3>
                </div>
                <div class="chat-items">
                    <?php if ($conversations && mysqli_num_rows($conversations) > 0): ?>
                        <?php while ($chat = mysqli_fetch_assoc($conversations)): 
                            $is_active = ($selected_receiver_id == $chat['buyer_id']);
                        ?>
                        <a href="?receiver_id=<?php echo $chat['buyer_id']; ?><?php echo $chat['thread_product_id'] ? '&product_id='.$chat['thread_product_id'] : ''; ?>" 
                           class="chat-item <?php echo $is_active ? 'active' : ''; ?>">
                            <div class="chat-avatar">
                                <?php echo strtoupper(substr($chat['buyer_name'], 0, 1)); ?>
                            </div>
                            <div class="chat-info">
                                <div class="chat-name">
                                    <?php echo htmlspecialchars($chat['buyer_name']); ?>
                                    <span>Pembeli</span>
                                </div>
                                <div class="chat-last-message">
                                    <?php 
                                    if ($chat['last_message']) {
                                        echo htmlspecialchars(substr($chat['last_message'], 0, 40));
                                        if (strlen($chat['last_message']) > 40) echo '...';
                                    } else {
                                        echo 'Mulai percakapan';
                                    }
                                    ?>
                                </div>
                                <?php if ($chat['thread_product_name']): ?>
                                <div class="chat-product-tag">
                                    🏷️ <?php echo htmlspecialchars(substr($chat['thread_product_name'], 0, 20)) . (strlen($chat['thread_product_name']) > 20 ? '...' : ''); ?>
                                </div>
                                <?php endif; ?>
                                <div class="chat-time">
                                    <?php echo formatMessageTime($chat['last_message_at']); ?>
                                </div>
                            </div>
                            <?php if ($chat['unread_count'] > 0 && !$is_active): ?>
                                <div class="unread-count"><?php echo $chat['unread_count']; ?></div>
                            <?php endif; ?>
                        </a>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div style="padding: 40px 20px; text-align: center; color: #999;">
                            <p style="margin-bottom: 10px;">Belum ada chat dari pembeli</p>
                            <small>Chat akan muncul saat pembeli menghubungi Anda</small>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Chat Box -->
            <?php if ($selected_buyer): ?>
                <div class="chat-box">
                    <div class="chat-box-header">
                        <h3>
                            <span>👤</span> <?php echo htmlspecialchars($selected_buyer['full_name']); ?>
                        </h3>
                        <div class="buyer-status">
                            <span class="status-dot" style="background: <?php echo ($selected_buyer['status'] ?? 'offline') == 'online' ? '#28a745' : '#6c757d'; ?>;"></span>
                            <?php echo ucfirst($selected_buyer['status'] ?? 'offline'); ?>
                        </div>
                    </div>
                    
                    <div class="chat-messages" id="chatMessages">
                        <?php if (!empty($messages)): ?>
                            <?php foreach ($messages as $msg): 
                                $is_sent = ($msg['sender_id'] == $user_id);
                            ?>
                                <div class="message <?php echo $is_sent ? 'sent' : 'received'; ?>">
                                    <div class="message-content">
                                        <div><?php echo nl2br(htmlspecialchars($msg['message'])); ?></div>
                                        
                                        <?php if ($msg['product_name']): ?>
                                            <div class="message-product">
                                                <span>🏷️</span>
                                                <?php echo htmlspecialchars($msg['product_name']); ?>
                                                <?php if ($msg['product_price']): ?>
                                                    - Rp <?php echo number_format($msg['product_price'], 0, ',', '.'); ?>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <div class="message-time">
                                            <?php echo formatMessageTime($msg['created_at']); ?>
                                            <?php if ($is_sent): ?>
                                                <span class="message-status">
                                                    <?php echo $msg['is_read'] ? '✓✓ Dibaca' : '✓ Terkirim'; ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <div class="empty-icon">💬</div>
                                <h3>Belum ada pesan</h3>
                                <p>Mulai percakapan dengan <?php echo htmlspecialchars($selected_buyer['full_name']); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="chat-input">
                        <form method="POST" class="chat-form" id="chatForm">
                            <input type="hidden" name="receiver_id" value="<?php echo $selected_receiver_id; ?>">
                            
                            <select name="product_id" class="product-select">
                                <option value="">-- Balas tanpa produk --</option>
                                <?php 
                                mysqli_data_seek($products_query, 0);
                                while ($product = mysqli_fetch_assoc($products_query)): 
                                ?>
                                    <option value="<?php echo $product['id']; ?>" <?php echo ($selected_product_id == $product['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($product['name']); ?> - Rp <?php echo number_format($product['price'], 0, ',', '.'); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                            
                            <div class="message-input-wrapper">
                                <textarea name="message" 
                                          class="message-input" 
                                          placeholder="Ketik balasan Anda untuk pembeli..."
                                          required
                                          id="messageInput"></textarea>
                                <button type="submit" name="send_message" class="send-btn" id="sendBtn">
                                    <span>📤</span> Kirim
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <script>
                function scrollToBottom() {
                    const container = document.getElementById('chatMessages');
                    if (container) {
                        container.scrollTop = container.scrollHeight;
                    }
                }
                
                document.addEventListener('DOMContentLoaded', function() {
                    scrollToBottom();
                    
                    const messageInput = document.getElementById('messageInput');
                    if (messageInput) {
                        messageInput.focus();
                        
                        messageInput.addEventListener('keydown', function(e) {
                            if (e.key === 'Enter' && !e.shiftKey) {
                                e.preventDefault();
                                document.getElementById('sendBtn').click();
                            }
                        });
                    }
                });
                
                // Auto refresh pesan setiap 5 detik
                <?php if ($selected_buyer): ?>
                setInterval(function() {
                    const currentUrl = window.location.href.split('?')[0] + '?receiver_id=<?php echo $selected_receiver_id; ?>' + (<?php echo $selected_product_id; ?> ? '&product_id=<?php echo $selected_product_id; ?>' : '');
                    
                    fetch(currentUrl)
                        .then(response => response.text())
                        .then(html => {
                            const parser = new DOMParser();
                            const doc = parser.parseFromString(html, 'text/html');
                            const newMessages = doc.getElementById('chatMessages');
                            const oldMessages = document.getElementById('chatMessages');
                            
                            if (newMessages && oldMessages) {
                                oldMessages.innerHTML = newMessages.innerHTML;
                                scrollToBottom();
                            }
                        });
                }, 5000);
                <?php endif; ?>
                </script>
                
            <?php else: ?>
                <div class="chat-box empty-state">
                    <div class="empty-icon">💬</div>
                    <h3>Pilih Percakapan</h3>
                    <p>Klik salah satu chat di sebelah kiri untuk melihat dan membalas pesan dari pembeli</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>