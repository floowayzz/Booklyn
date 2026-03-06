<?php
// get_messages.php
session_start();

if (!isset($_SESSION['user_id'])) {
    exit();
}

// Koneksi database
$host = "localhost";
$user = "root";
$pass = "";
$dbname = "booklyn";

$conn = mysqli_connect($host, $user, $pass, $dbname);
if (!$conn) {
    exit();
}

$user_id = $_SESSION['user_id'];
$seller_id = isset($_GET['seller_id']) ? (int)$_GET['seller_id'] : 0;
$product_id = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;

if ($seller_id == 0 || $product_id == 0) {
    exit();
}

// Ambil riwayat pesan
$messages_query = mysqli_query($conn, "
    SELECT cm.*, 
           CASE WHEN cm.sender_id = $user_id THEN 'Anda' ELSE 'Penjual' END as sender_name
    FROM chat_messages cm
    WHERE ((cm.sender_id = $user_id AND cm.receiver_id = $seller_id)
           OR (cm.sender_id = $seller_id AND cm.receiver_id = $user_id))
    AND cm.product_id = $product_id
    ORDER BY cm.created_at ASC
");

// Update pesan sebagai sudah dibaca
mysqli_query($conn, "
    UPDATE chat_messages SET is_read = 1 
    WHERE receiver_id = $user_id 
    AND sender_id = $seller_id
    AND product_id = $product_id
");
?>

<!-- Tampilkan pesan -->
<div id="chatMessages">
    <?php if ($messages_query && mysqli_num_rows($messages_query) > 0): ?>
        <?php while ($msg = mysqli_fetch_assoc($messages_query)): 
            $is_sent = isset($msg['sender_name']) && $msg['sender_name'] == 'Anda';
        ?>
            <div class="message <?php echo $is_sent ? 'sent' : 'received'; ?>">
                <?php if (!$is_sent): ?>
                    <div class="message-sender"><?php echo $msg['sender_name'] ?? 'Penjual'; ?></div>
                <?php endif; ?>
                <div class="message-bubble">
                    <?php echo htmlspecialchars($msg['message'] ?? ''); ?>
                </div>
                <div class="message-time">
                    <?php echo isset($msg['created_at']) ? date('H:i', strtotime($msg['created_at'])) : ''; ?>
                </div>
            </div>
        <?php endwhile; ?>
    <?php else: ?>
        <div class="no-messages">
            <h3>Mulai percakapan dengan Penjual</h3>
            <p>Kirim pesan pertama Anda di bawah</p>
        </div>
    <?php endif; ?>
</div>