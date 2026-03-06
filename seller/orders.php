<?php
// booklyn/seller/orders.php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'seller') {
    header("Location: ../auth/login.php");
    exit();
}

$seller_id = $_SESSION['user_id'];
$seller_name = $_SESSION['full_name'] ?? $_SESSION['name'] ?? 'Penjual';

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

// ============================================
// CEK & TAMBAH KOLOM JIKA BELUM ADA
// ============================================
$check_courier_column = mysqli_query($conn, "SHOW COLUMNS FROM orders LIKE 'courier'");
if (mysqli_num_rows($check_courier_column) == 0) {
    mysqli_query($conn, "ALTER TABLE orders ADD COLUMN courier VARCHAR(50) NULL AFTER tracking_number");
}

// ============================================
// KONFIRMASI PESANAN (Pending -> Approved)
// ============================================
if (isset($_POST['confirm_order'])) {
    $order_id = (int)$_POST['order_id'];

    $stmt = mysqli_prepare(
        $conn,
        "UPDATE orders SET status = 'approved', approved_at = NOW() 
         WHERE id = ? AND seller_id = ? AND status = 'pending'"
    );
    mysqli_stmt_bind_param($stmt, "ii", $order_id, $seller_id);

    if (mysqli_stmt_execute($stmt)) {
        $success_msg = "Pesanan berhasil dikonfirmasi!";
    } else {
        $error_msg = "Gagal mengkonfirmasi pesanan: " . mysqli_error($conn);
    }
}

// ============================================
// PROSES PESANAN (Approved -> Processed)
// ============================================
if (isset($_POST['process_order'])) {
    $order_id = (int)$_POST['order_id'];

    $stmt = mysqli_prepare(
        $conn,
        "UPDATE orders SET status = 'processed', processed_at = NOW() 
         WHERE id = ? AND seller_id = ? AND status = 'approved'"
    );
    mysqli_stmt_bind_param($stmt, "ii", $order_id, $seller_id);

    if (mysqli_stmt_execute($stmt)) {
        $success_msg = "Pesanan sedang diproses!";
    } else {
        $error_msg = "Gagal memproses pesanan: " . mysqli_error($conn);
    }
}

// ============================================
// INPUT NOMOR RESI & KURIR (Processed -> Shipped)
// ============================================
if (isset($_POST['input_resi'])) {
    $order_id = (int)$_POST['order_id'];
    $tracking_number = mysqli_real_escape_string($conn, $_POST['tracking_number']);
    $courier = mysqli_real_escape_string($conn, $_POST['courier']);

    if (!empty($tracking_number) && !empty($courier)) {
        $stmt = mysqli_prepare(
            $conn,
            "UPDATE orders SET status = 'shipped', tracking_number = ?, courier = ?, shipped_at = NOW() 
             WHERE id = ? AND seller_id = ? AND status = 'processed'"
        );
        mysqli_stmt_bind_param($stmt, "ssii", $tracking_number, $courier, $order_id, $seller_id);

        if (mysqli_stmt_execute($stmt)) {
            $success_msg = "Nomor resi dan kurir berhasil disimpan! Pesanan dikirim.";
        } else {
            $error_msg = "Gagal menyimpan: " . mysqli_error($conn);
        }
    } else {
        $error_msg = "Nomor resi dan kurir harus diisi!";
    }
}

// ============================================
// TANDAI SAMPAI TUJUAN (Shipped -> Delivered)
// ============================================
if (isset($_POST['mark_delivered'])) {
    $order_id = (int)$_POST['order_id'];

    $stmt = mysqli_prepare(
        $conn,
        "UPDATE orders SET status = 'delivered', delivered_at = NOW() 
         WHERE id = ? AND seller_id = ? AND status = 'shipped'"
    );
    mysqli_stmt_bind_param($stmt, "ii", $order_id, $seller_id);

    if (mysqli_stmt_execute($stmt)) {
        $success_msg = "Pesanan ditandai sudah sampai tujuan!";
    } else {
        $error_msg = "Gagal memperbarui status: " . mysqli_error($conn);
    }
}

// ============================================
// TANDAI SELESAI (Delivered -> Completed)
// ============================================
if (isset($_POST['mark_completed'])) {
    $order_id = (int)$_POST['order_id'];

    $stmt = mysqli_prepare(
        $conn,
        "UPDATE orders SET status = 'completed', completed_at = NOW() 
         WHERE id = ? AND seller_id = ? AND status = 'delivered'"
    );
    mysqli_stmt_bind_param($stmt, "ii", $order_id, $seller_id);

    if (mysqli_stmt_execute($stmt)) {
        $success_msg = "Pesanan ditandai selesai!";
    } else {
        $error_msg = "Gagal memperbarui status: " . mysqli_error($conn);
    }
}

// ============================================
// BATALKAN PESANAN (Pending/Approved/Processed -> Cancelled)
// ============================================
if (isset($_POST['cancel_order'])) {
    $order_id = (int)$_POST['order_id'];

    // Cek status order
    $check_query = mysqli_query(
        $conn,
        "SELECT status FROM orders WHERE id = $order_id AND seller_id = $seller_id"
    );
    $order_data = mysqli_fetch_assoc($check_query);

    if ($order_data && in_array($order_data['status'], ['pending', 'approved', 'processed'])) {
        mysqli_begin_transaction($conn);

        try {
            // Update status pesanan
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE orders SET status = 'cancelled' WHERE id = ? AND seller_id = ?"
            );
            mysqli_stmt_bind_param($stmt, "ii", $order_id, $seller_id);
            mysqli_stmt_execute($stmt);

            // Kembalikan stok produk
            $items = mysqli_query(
                $conn,
                "SELECT product_id, quantity FROM order_items WHERE order_id = $order_id"
            );

            while ($item = mysqli_fetch_assoc($items)) {
                mysqli_query(
                    $conn,
                    "UPDATE products SET stock = stock + {$item['quantity']} WHERE id = {$item['product_id']}"
                );
            }

            mysqli_commit($conn);
            $success_msg = "Pesanan berhasil dibatalkan! Stok dikembalikan.";
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $error_msg = "Gagal membatalkan pesanan: " . $e->getMessage();
        }
    } else {
        $error_msg = "Pesanan tidak dapat dibatalkan!";
    }
}

// ============================================
// FUNGSI GET TRACKING LINK
// ============================================
function getTrackingLink($courier, $tracking_number)
{
    $tracking_links = [
        'jne' => 'https://cekresi.com/?noresi=' . $tracking_number,
        'jnt' => 'https://jnt.co.id/tracking?awb=' . $tracking_number,
        'sicepat' => 'https://sicepat.com/tracking?code=' . $tracking_number,
        'pos' => 'https://tracking.posindonesia.co.id/Default.aspx?trk=' . $tracking_number,
        'tiki' => 'https://tiki.id/id/tracking?awb=' . $tracking_number,
        'wahana' => 'https://wahanapos.com/tracking?awb=' . $tracking_number,
        'ninja' => 'https://ninjaexpress.co.id/tracking?awb=' . $tracking_number,
        'lion' => 'https://lionparcel.com/tracking?awb=' . $tracking_number,
        'anteraja' => 'https://anteraja.id/tracking?awb=' . $tracking_number,
        'idexpress' => 'https://idexpress.com/tracking?awb=' . $tracking_number,
        'sap' => 'https://sap-express.com/tracking?awb=' . $tracking_number
    ];

    return $tracking_links[strtolower($courier)] ?? '#';
}

function getCourierName($courier_code)
{
    $courier_names = [
        'jne' => 'JNE',
        'jnt' => 'J&T',
        'sicepat' => 'SiCepat',
        'pos' => 'POS Indonesia',
        'tiki' => 'TIKI',
        'wahana' => 'Wahana',
        'ninja' => 'Ninja Xpress',
        'lion' => 'Lion Parcel',
        'anteraja' => 'Anteraja',
        'idexpress' => 'ID Express',
        'sap' => 'SAP Express'
    ];

    return $courier_names[strtolower($courier_code)] ?? $courier_code;
}

// ============================================
// CEK JIKA ADA PERMINTAAN AJAX UNTUK DETAIL PESANAN
// ============================================
if (isset($_GET['ajax']) && $_GET['ajax'] == 'get_order_detail' && isset($_GET['id'])) {
    header('Content-Type: application/json');

    $order_id = (int)$_GET['id'];

    // Ambil data order - PASTIKAN payment_proof DIAMBIL
    $query = mysqli_query(
        $conn,
        "SELECT 
            o.id, o.order_code, o.total_price, o.status, 
            o.shipping_address, o.tracking_number, o.courier, o.payment_proof,
            DATE_FORMAT(o.created_at, '%d %b %Y %H:%i') as created_at,
            DATE_FORMAT(o.approved_at, '%d %b %Y %H:%i') as approved_at,
            DATE_FORMAT(o.processed_at, '%d %b %Y %H:%i') as processed_at,
            DATE_FORMAT(o.shipped_at, '%d %b %Y %H:%i') as shipped_at,
            DATE_FORMAT(o.delivered_at, '%d %b %Y %H:%i') as delivered_at,
            DATE_FORMAT(o.completed_at, '%d %b %Y %H:%i') as completed_at,
            u.full_name as customer_name, 
            u.phone as customer_phone
         FROM orders o
         JOIN users u ON o.buyer_id = u.id
         WHERE o.id = $order_id AND o.seller_id = $seller_id"
    );

    if (mysqli_num_rows($query) == 0) {
        echo json_encode(['success' => false, 'message' => 'Order not found']);
        exit();
    }

    $order = mysqli_fetch_assoc($query);

    // Ambil items
    $items_query = mysqli_query(
        $conn,
        "SELECT 
            p.id, p.name, p.price,
            oi.quantity, oi.price as item_price
         FROM order_items oi
         JOIN products p ON oi.product_id = p.id
         WHERE oi.order_id = $order_id"
    );

    $items = [];
    while ($item = mysqli_fetch_assoc($items_query)) {
        $item['subtotal'] = $item['quantity'] * $item['item_price'];
        $items[] = $item;
    }

    // Tambahkan courier name dan tracking link
    $order['courier_name'] = $order['courier'] ? getCourierName($order['courier']) : null;
    $order['tracking_link'] = ($order['courier'] && $order['tracking_number']) ?
        getTrackingLink($order['courier'], $order['tracking_number']) : null;

    echo json_encode([
        'success' => true,
        'order' => $order,
        'items' => $items
    ]);
    exit();
}

// ============================================
// AMBIL DATA PESANAN - SEMUA STATUS
// ============================================
$query = mysqli_query(
    $conn,
    "SELECT 
        o.id, o.order_code, o.total_price, o.status, 
        o.shipping_address, o.tracking_number, o.courier, o.payment_proof,
        DATE_FORMAT(o.created_at, '%d %b %Y %H:%i') as order_date,
        DATE_FORMAT(o.approved_at, '%d %b %Y %H:%i') as approved_date,
        DATE_FORMAT(o.processed_at, '%d %b %Y %H:%i') as processed_date,
        DATE_FORMAT(o.shipped_at, '%d %b %Y %H:%i') as shipped_date,
        DATE_FORMAT(o.delivered_at, '%d %b %Y %H:%i') as delivered_date,
        DATE_FORMAT(o.completed_at, '%d %b %Y %H:%i') as completed_date,
        u.full_name as customer_name, 
        u.phone as customer_phone,
        (SELECT COUNT(oi.id) FROM order_items oi WHERE oi.order_id = o.id) as total_items,
        (SELECT SUM(oi.quantity) FROM order_items oi WHERE oi.order_id = o.id) as total_quantity
     FROM orders o
     JOIN users u ON o.buyer_id = u.id
     WHERE o.seller_id = $seller_id
     ORDER BY 
        CASE o.status
            WHEN 'pending' THEN 1
            WHEN 'approved' THEN 2
            WHEN 'processed' THEN 3
            WHEN 'shipped' THEN 4
            WHEN 'delivered' THEN 5
            WHEN 'completed' THEN 6
            WHEN 'cancelled' THEN 7
            WHEN 'refund' THEN 8
        END,
        o.created_at DESC"
);

// Total pendapatan dari pesanan completed
$revenue_query = mysqli_query(
    $conn,
    "SELECT SUM(total_price) as total FROM orders 
     WHERE seller_id = $seller_id AND status = 'completed'"
);
$revenue = mysqli_fetch_assoc($revenue_query);

// Hitung jumlah pesanan per status
$count_pending = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM orders WHERE seller_id = $seller_id AND status = 'pending'"))['total'] ?? 0;
$count_approved = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM orders WHERE seller_id = $seller_id AND status = 'approved'"))['total'] ?? 0;
$count_processed = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM orders WHERE seller_id = $seller_id AND status = 'processed'"))['total'] ?? 0;
$count_shipped = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM orders WHERE seller_id = $seller_id AND status = 'shipped'"))['total'] ?? 0;
$count_delivered = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM orders WHERE seller_id = $seller_id AND status = 'delivered'"))['total'] ?? 0;
$count_completed = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM orders WHERE seller_id = $seller_id AND status = 'completed'"))['total'] ?? 0;
$count_cancelled = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM orders WHERE seller_id = $seller_id AND status = 'cancelled'"))['total'] ?? 0;

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pesanan - Booklyn Seller</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', sans-serif;
        }

        body {
            background: #f4f7fe;
            display: flex;
            min-height: 100vh;
        }

        /* SIDEBAR */
        .sidebar {
            width: 280px;
            background: #161d31;
            color: white;
            position: fixed;
            height: 100vh;
            padding: 30px 20px;
            display: flex;
            flex-direction: column;
            z-index: 1000;
            overflow-y: auto;
        }

        .brand-logo {
            font-size: 26px;
            font-weight: 800;
            text-align: center;
            margin-bottom: 35px;
            letter-spacing: 1.5px;
        }

        .user-profile {
            background: rgba(255, 255, 255, 0.05);
            padding: 15px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 35px;
        }

        .avatar-circle {
            width: 42px;
            height: 42px;
            background: #5e5ce6;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 18px;
        }

        .user-name {
            font-weight: 600;
            font-size: 15px;
        }

        .user-role {
            font-size: 12px;
            color: #8e9aaf;
        }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 18px;
            color: #b4bdc6;
            text-decoration: none;
            border-radius: 12px;
            margin-bottom: 6px;
            font-size: 14px;
            transition: 0.3s;
        }

        .nav-item:hover {
            background: rgba(255, 255, 255, 0.1);
        }

        .nav-item.active {
            background: #5e5ce6;
            color: white;
            box-shadow: 0 4px 15px rgba(94, 92, 230, 0.4);
        }

        .logout {
            margin-top: 40px;
            color: #ff7675 !important;
        }

        /* MAIN CONTENT */
        .main-content {
            flex: 1;
            margin-left: 280px;
            padding: 40px;
        }

        .page-header {
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }

        .page-header h1 {
            font-size: 28px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 8px;
        }

        .page-subtitle {
            color: #8e9aaf;
            font-size: 15px;
        }

        .revenue-card {
            background: white;
            padding: 15px 25px;
            border-radius: 16px;
            border: 1px solid #edf2f7;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .revenue-amount {
            font-weight: 700;
            color: #5e5ce6;
            font-size: 24px;
        }

        /* STATS CARDS */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 15px;
            border-radius: 16px;
            border: 1px solid #edf2f7;
            text-align: center;
        }

        .stat-number {
            font-size: 24px;
            font-weight: 700;
            color: #5e5ce6;
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 12px;
            color: #8e9aaf;
        }

        /* ALERT */
        .alert {
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 14px;
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }

            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .alert-success {
            background: #e6f7e6;
            border-left: 5px solid #22c55e;
            color: #166534;
        }

        .alert-error {
            background: #fee2e2;
            border-left: 5px solid #ef4444;
            color: #991b1b;
        }

        /* TABLE STYLES */
        .orders-table-container {
            background: white;
            border-radius: 20px;
            border: 1px solid #edf2f7;
            overflow: hidden;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            overflow-x: auto;
        }

        .orders-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
            min-width: 1400px;
        }

        .orders-table th {
            background: #f8fafc;
            color: #1e293b;
            font-weight: 600;
            padding: 16px 20px;
            text-align: left;
            border-bottom: 2px solid #edf2f7;
            white-space: nowrap;
        }

        .orders-table td {
            padding: 20px;
            border-bottom: 1px solid #edf2f7;
            vertical-align: middle;
            color: #334155;
        }

        .orders-table tr:last-child td {
            border-bottom: none;
        }

        .orders-table tr:hover td {
            background-color: #fafbfc;
        }

        /* ORDER CODE */
        .order-code {
            font-weight: 700;
            color: #1e293b;
            font-size: 14px;
            margin-bottom: 4px;
        }

        .order-date {
            font-size: 12px;
            color: #8e9aaf;
            white-space: nowrap;
        }

        /* CUSTOMER INFO */
        .customer-name {
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 4px;
        }

        .customer-phone {
            font-size: 12px;
            color: #8e9aaf;
        }

        /* ITEMS INFO */
        .items-info {
            max-width: 250px;
        }

        .items-count {
            font-weight: 600;
            color: #5e5ce6;
            margin-bottom: 4px;
        }

        .items-detail {
            font-size: 12px;
            color: #64748b;
            line-height: 1.4;
        }

        /* SHIPPING ADDRESS */
        .address-preview {
            max-width: 200px;
            font-size: 12px;
            color: #64748b;
            line-height: 1.4;
        }

        /* TRACKING INFO */
        .tracking-info {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .tracking-number {
            background: #f1f5f9;
            padding: 6px 10px;
            border-radius: 8px;
            font-family: monospace;
            font-size: 12px;
            display: inline-block;
            color: #1e293b;
            word-break: break-all;
        }

        .courier-badge {
            background: #5e5ce6;
            color: white;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            width: fit-content;
        }

        .tracking-link {
            color: #5e5ce6;
            text-decoration: none;
            font-size: 11px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            transition: 0.3s;
        }

        .tracking-link:hover {
            color: #161d31;
            text-decoration: underline;
        }

        /* BADGES - STATUS DI TABEL */
        .badge {
            padding: 6px 12px;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }

        .badge-pending {
            background: #fff7ed;
            color: #c2410c;
            border: 1px solid #fed7aa;
        }

        .badge-approved {
            background: #e0f2fe;
            color: #0369a1;
            border: 1px solid #bae6fd;
        }

        .badge-processed {
            background: #dbeafe;
            color: #1e40af;
            border: 1px solid #bfdbfe;
        }

        .badge-shipped {
            background: #dbeafe;
            color: #1e40af;
            border: 1px solid #bfdbfe;
        }

        .badge-delivered {
            background: #e6f7e6;
            color: #166534;
            border: 1px solid #bbf7d0;
        }

        .badge-completed {
            background: #22c55e;
            color: white;
            border: 1px solid #bbf7d0;
        }

        .badge-cancelled {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .badge-refund {
            background: #f3e8ff;
            color: #6b21a8;
            border: 1px solid #e9d5ff;
        }

        /* BUTTONS */
        .btn-group {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn {
            padding: 8px 16px;
            border-radius: 10px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            border: none;
            transition: 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
            text-decoration: none;
        }

        .btn-confirm {
            background: #22c55e;
            color: white;
        }

        .btn-confirm:hover {
            background: #16a34a;
        }

        .btn-process {
            background: #3b82f6;
            color: white;
        }

        .btn-process:hover {
            background: #2563eb;
        }

        .btn-shipped {
            background: #8b5cf6;
            color: white;
        }

        .btn-shipped:hover {
            background: #7c3aed;
        }

        .btn-delivered {
            background: #f59e0b;
            color: white;
        }

        .btn-delivered:hover {
            background: #d97706;
        }

        .btn-danger {
            background: #ef4444;
            color: white;
        }

        .btn-danger:hover {
            background: #dc2626;
        }

        .btn-sm {
            padding: 6px 12px;
            font-size: 11px;
        }

        .btn-outline {
            background: transparent;
            border: 1px solid #5e5ce6;
            color: #5e5ce6;
        }

        .btn-outline:hover {
            background: #5e5ce6;
            color: white;
        }

        .btn-detail {
            background: #64748b;
            color: white;
        }

        .btn-detail:hover {
            background: #475569;
        }

        /* PAYMENT PROOF LINK */
        .payment-proof-link {
            color: #5e5ce6;
            text-decoration: none;
            font-size: 11px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            margin-top: 5px;
        }

        .payment-proof-link:hover {
            text-decoration: underline;
        }

        /* TOTAL PRICE */
        .total-price {
            font-weight: 700;
            color: #5e5ce6;
            font-size: 16px;
            white-space: nowrap;
        }

        /* EMPTY STATE */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 20px;
        }

        .empty-state h3 {
            font-size: 20px;
            color: #1e293b;
            margin: 20px 0 10px;
        }

        /* MODAL DETAIL PESANAN */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-overlay.active {
            display: flex;
        }

        .modal-container {
            background: white;
            border-radius: 24px;
            width: 100%;
            max-width: 900px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            animation: modalSlideIn 0.3s ease;
        }

        @keyframes modalSlideIn {
            from {
                transform: translateY(30px);
                opacity: 0;
            }

            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .modal-header {
            padding: 24px 30px;
            border-bottom: 1px solid #edf2f7;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #f8fafc;
            border-radius: 24px 24px 0 0;
        }

        .modal-header h2 {
            font-size: 22px;
            font-weight: 700;
            color: #1e293b;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 28px;
            cursor: pointer;
            color: #8e9aaf;
            transition: 0.3s;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
        }

        .modal-close:hover {
            background: #fee2e2;
            color: #ef4444;
        }

        .modal-body {
            padding: 30px;
        }

        /* DETAIL SECTIONS */
        .detail-section {
            background: #f8fafc;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 25px;
        }

        .detail-section-title {
            font-size: 16px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
            padding-bottom: 10px;
            border-bottom: 1px solid #edf2f7;
        }

        .detail-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        .detail-item {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .detail-label {
            font-size: 12px;
            color: #8e9aaf;
            font-weight: 500;
        }

        .detail-value {
            font-size: 15px;
            font-weight: 600;
            color: #1e293b;
        }

        .detail-value-address {
            font-size: 14px;
            font-weight: 400;
            line-height: 1.5;
            color: #334155;
            background: white;
            padding: 12px;
            border-radius: 12px;
            border: 1px solid #edf2f7;
        }

        /* BUKTI PEMBAYARAN */
        .payment-proof-container {
            text-align: center;
            padding: 15px;
        }

        .payment-proof-image {
            max-width: 100%;
            max-height: 300px;
            border-radius: 16px;
            border: 3px solid #edf2f7;
            box-shadow: 0 8px 20px rgba(0,0,0,0.1);
            cursor: pointer;
            transition: transform 0.3s ease;
        }

        .payment-proof-image:hover {
            transform: scale(1.02);
            box-shadow: 0 12px 30px rgba(94, 92, 230, 0.15);
        }

        .payment-proof-actions {
            display: flex;
            gap: 12px;
            justify-content: center;
            margin-top: 20px;
        }

        .btn-download {
            background: #5e5ce6;
            color: white;
            text-decoration: none;
            padding: 12px 24px;
            border-radius: 12px;
            font-weight: 600;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: 0.3s;
        }

        .btn-download:hover {
            background: #4a48c4;
            transform: translateY(-2px);
        }

        .btn-view {
            background: transparent;
            color: #5e5ce6;
            border: 2px solid #5e5ce6;
            text-decoration: none;
            padding: 12px 24px;
            border-radius: 12px;
            font-weight: 600;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: 0.3s;
        }

        .btn-view:hover {
            background: #5e5ce6;
            color: white;
            transform: translateY(-2px);
        }

        /* TIMELINE */
        .timeline {
            margin-top: 20px;
        }

        .timeline-item {
            display: flex;
            gap: 15px;
            padding: 15px 0;
            border-bottom: 1px solid #edf2f7;
        }

        .timeline-item:last-child {
            border-bottom: none;
        }

        .timeline-icon {
            width: 40px;
            height: 40px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
        }

        .timeline-content {
            flex: 1;
        }

        .timeline-status {
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 5px;
        }

        .timeline-date {
            font-size: 12px;
            color: #8e9aaf;
        }

        /* TABLE ITEMS */
        .items-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        .items-table th {
            text-align: left;
            padding: 12px 10px;
            background: white;
            color: #64748b;
            font-weight: 600;
            font-size: 12px;
            border-bottom: 2px solid #edf2f7;
        }

        .items-table td {
            padding: 15px 10px;
            border-bottom: 1px solid #edf2f7;
        }

        .items-table tr:last-child td {
            border-bottom: none;
        }

        .product-name {
            font-weight: 600;
            color: #1e293b;
        }

        .product-price {
            color: #5e5ce6;
            font-weight: 600;
        }

        .product-subtotal {
            font-weight: 700;
            color: #1e293b;
        }

        .total-row {
            background: #f8fafc;
            font-weight: 700;
        }

        .total-row td {
            padding: 15px 10px;
            border-top: 2px solid #edf2f7;
        }

        /* LIGHTBOX */
        .lightbox-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.9);
            z-index: 3000;
            align-items: center;
            justify-content: center;
            padding: 40px;
        }

        .lightbox-modal.active {
            display: flex;
        }

        .lightbox-content {
            max-width: 90%;
            max-height: 90%;
        }

        .lightbox-content img {
            max-width: 100%;
            max-height: 90vh;
            border-radius: 8px;
        }

        .lightbox-close {
            position: absolute;
            top: 20px;
            right: 30px;
            color: white;
            font-size: 40px;
            cursor: pointer;
            background: none;
            border: none;
        }

        .lightbox-close:hover {
            color: #ef4444;
        }

        /* RESPONSIVE */
        @media (max-width: 1024px) {
            .sidebar {
                width: 100%;
                position: relative;
                height: auto;
            }

            .main-content {
                margin-left: 0;
                padding: 20px;
            }

            .stats-container {
                grid-template-columns: repeat(2, 1fr);
            }

            .detail-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

    <!-- SIDEBAR -->
    <div class="sidebar">
        <div class="brand-logo">📚 BOOKLYN</div>
        <div class="user-profile">
            <div class="avatar-circle"><?= strtoupper(substr($seller_name, 0, 1)) ?></div>
            <div>
                <div class="user-name"><?= htmlspecialchars($seller_name) ?></div>
                <div class="user-role">Penjual</div>
            </div>
        </div>
        <nav style="flex: 1;">
            <a href="index.php" class="nav-item">📊 Dashboard</a>
            <a href="products.php" class="nav-item">📚 Produk Saya</a>
            <a href="orders.php" class="nav-item active">📦 Pesanan</a>
            <a href="reports.php" class="nav-item">📈 Laporan</a>
            <a href="../auth/logout.php" class="nav-item logout">🚪 Keluar</a>
        </nav>
    </div>

    <!-- MAIN CONTENT -->
    <div class="main-content">
        <div class="page-header">
            <div>
                <h1>📦 Kelola Pesanan</h1>
                <div class="page-subtitle">Kelola semua pesanan masuk dari pembeli</div>
            </div>
            <div class="revenue-card">
                <span style="color: #8e9aaf;">💰 Total Pendapatan</span>
                <span class="revenue-amount">Rp <?= number_format($revenue['total'] ?? 0, 0, ',', '.') ?></span>
            </div>
        </div>

        <!-- STATS CARDS -->
        <div class="stats-container">
            <div class="stat-card">
                <div class="stat-number"><?= $count_pending ?></div>
                <div class="stat-label">⏳ Menunggu</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $count_approved ?></div>
                <div class="stat-label">✅ Dikonfirmasi</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $count_processed ?></div>
                <div class="stat-label">📦 Diproses</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $count_shipped ?></div>
                <div class="stat-label">🚚 Dikirim</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $count_delivered ?></div>
                <div class="stat-label">📬 Sampai</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $count_completed ?></div>
                <div class="stat-label">✨ Selesai</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $count_cancelled ?></div>
                <div class="stat-label">❌ Dibatalkan</div>
            </div>
        </div>

        <!-- ALERT -->
        <?php if (isset($success_msg)): ?>
            <div class="alert alert-success">✅ <?= $success_msg ?></div>
        <?php endif; ?>
        <?php if (isset($error_msg)): ?>
            <div class="alert alert-error">❌ <?= $error_msg ?></div>
        <?php endif; ?>

        <!-- TABEL PESANAN -->
        <?php if (mysqli_num_rows($query) > 0): ?>
            <div class="orders-table-container">
                <table class="orders-table">
                    <thead>
                        <tr>
                            <th>Kode Pesanan</th>
                            <th>Tanggal</th>
                            <th>Pembeli</th>
                            <th>Item</th>
                            <th>Alamat</th>
                            <th>Kurir & Resi</th>
                            <th>Status</th>
                            <th>Total</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($order = mysqli_fetch_assoc($query)): ?>
                            <tr>
                                <!-- KODE PESANAN -->
                                <td>
                                    <div class="order-code">#<?= htmlspecialchars($order['order_code']) ?></div>
                                </td>

                                <!-- TANGGAL -->
                                <td>
                                    <div class="order-date">📅 <?= $order['order_date'] ?></div>
                                    <?php if ($order['approved_date']): ?>
                                        <div class="order-date" style="margin-top: 4px;">✅ <?= $order['approved_date'] ?></div>
                                    <?php endif; ?>
                                    <?php if ($order['processed_date']): ?>
                                        <div class="order-date" style="margin-top: 4px;">📦 <?= $order['processed_date'] ?></div>
                                    <?php endif; ?>
                                    <?php if ($order['shipped_date']): ?>
                                        <div class="order-date" style="margin-top: 4px;">🚚 <?= $order['shipped_date'] ?></div>
                                    <?php endif; ?>
                                    <?php if ($order['delivered_date']): ?>
                                        <div class="order-date" style="margin-top: 4px;">📬 <?= $order['delivered_date'] ?></div>
                                    <?php endif; ?>
                                    <?php if ($order['completed_date']): ?>
                                        <div class="order-date" style="margin-top: 4px;">✨ <?= $order['completed_date'] ?></div>
                                    <?php endif; ?>
                                </td>

                                <!-- PEMBELI -->
                                <td>
                                    <div class="customer-name"><?= htmlspecialchars($order['customer_name'] ?? 'Pembeli') ?></div>
                                    <div class="customer-phone">📞 <?= htmlspecialchars($order['customer_phone'] ?? '-') ?></div>
                                </td>

                                <!-- ITEM PESANAN -->
                                <td>
                                    <div class="items-info">
                                        <div class="items-count">
                                            <?= $order['total_quantity'] ?? 0 ?> item
                                        </div>
                                        <?php
                                        $items_query = mysqli_query(
                                            $conn,
                                            "SELECT p.name, oi.quantity 
                                             FROM order_items oi 
                                             JOIN products p ON oi.product_id = p.id 
                                             WHERE oi.order_id = {$order['id']}"
                                        );
                                        $items_list = [];
                                        while ($item = mysqli_fetch_assoc($items_query)) {
                                            $items_list[] = "{$item['name']} ({$item['quantity']}x)";
                                        }
                                        ?>
                                        <div class="items-detail">
                                            <?= htmlspecialchars(implode(', ', array_slice($items_list, 0, 2))) ?>
                                            <?php if (count($items_list) > 2): ?>
                                                <span style="color: #5e5ce6;">+<?= count($items_list) - 2 ?> lainnya</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($order['payment_proof']): ?>
                                            <a href="../uploads/payments/<?= htmlspecialchars($order['payment_proof']) ?>" target="_blank" class="payment-proof-link">
                                                📷 Bukti Bayar
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <!-- ALAMAT PENGIRIMAN -->
                                <td>
                                    <div class="address-preview" title="<?= htmlspecialchars($order['shipping_address']) ?>">
                                        <?= htmlspecialchars(substr($order['shipping_address'], 0, 30)) ?>...
                                    </div>
                                </td>

                                <!-- KURIR & RESI -->
                                <td>
                                    <?php if ($order['tracking_number'] && $order['courier']): ?>
                                        <div class="tracking-info">
                                            <span class="courier-badge">
                                                🚚 <?= getCourierName($order['courier']) ?>
                                            </span>
                                            <span class="tracking-number">
                                                📮 <?= htmlspecialchars($order['tracking_number']) ?>
                                            </span>
                                            <a href="<?= getTrackingLink($order['courier'], $order['tracking_number']) ?>"
                                                target="_blank"
                                                class="tracking-link">
                                                🔍 Lacak Pengiriman
                                                <span style="font-size: 14px;">↗</span>
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <span style="color: #8e9aaf; font-size: 12px;">-</span>
                                    <?php endif; ?>
                                </td>

                                <!-- STATUS -->
                                <td>
                                    <span class="badge badge-<?= $order['status'] ?>">
                                        <?php
                                        $status_labels = [
                                            'pending' => '⏳ Menunggu Konfirmasi',
                                            'approved' => '✅ Dikonfirmasi',
                                            'processed' => '📦 Diproses',
                                            'shipped' => '🚚 Dikirim',
                                            'delivered' => '📬 Sampai Tujuan',
                                            'completed' => '✨ Selesai',
                                            'cancelled' => '❌ Dibatalkan',
                                            'refund' => '💰 Refund'
                                        ];
                                        echo $status_labels[$order['status']] ?? $order['status'];
                                        ?>
                                    </span>
                                </td>

                                <!-- TOTAL -->
                                <td>
                                    <span class="total-price">
                                        Rp <?= number_format($order['total_price'], 0, ',', '.') ?>
                                    </span>
                                </td>

                                <!-- AKSI BERDASARKAN STATUS -->
                                <td>
                                    <div class="btn-group">
                                        <?php if ($order['status'] == 'pending'): ?>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                                <button type="submit" name="confirm_order" class="btn btn-confirm btn-sm" onclick="return confirm('Konfirmasi pesanan ini?')">
                                                    ✅ Konfirmasi
                                                </button>
                                            </form>
                                            <button class="btn btn-danger btn-sm" onclick="cancelOrder(<?= $order['id'] ?>)">
                                                ❌ Tolak
                                            </button>

                                        <?php elseif ($order['status'] == 'approved'): ?>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                                <button type="submit" name="process_order" class="btn btn-process btn-sm" onclick="return confirm('Proses pesanan ini?')">
                                                    📦 Proses
                                                </button>
                                            </form>
                                            <button class="btn btn-danger btn-sm" onclick="cancelOrder(<?= $order['id'] ?>)">
                                                ❌ Batalkan
                                            </button>

                                        <?php elseif ($order['status'] == 'processed'): ?>
                                            <button class="btn btn-shipped btn-sm" onclick="inputResi(<?= $order['id'] ?>)">
                                                🚚 Kirim
                                            </button>
                                            <button class="btn btn-danger btn-sm" onclick="cancelOrder(<?= $order['id'] ?>)">
                                                ❌ Batalkan
                                            </button>

                                        <?php elseif ($order['status'] == 'shipped'): ?>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                                <button type="submit" name="mark_delivered" class="btn btn-delivered btn-sm" onclick="return confirm('Tandai pesanan sudah sampai tujuan?')">
                                                    📬 Sampai
                                                </button>
                                            </form>

                                        <?php elseif ($order['status'] == 'delivered'): ?>
                                            <span class="btn btn-sm" style="background: #e6f7e6; color: #166534; border: none; cursor: default;">
                                                📬 Sudah Sampai
                                            </span>

                                        <?php elseif ($order['status'] == 'cancelled'): ?>
                                            <span class="btn btn-sm" style="background: #fee2e2; color: #991b1b; border: none; cursor: default;">
                                                ❌ Dibatalkan
                                            </span>

                                        <?php elseif ($order['status'] == 'refund'): ?>
                                            <span class="btn btn-sm" style="background: #f3e8ff; color: #6b21a8; border: none; cursor: default;">
                                                💰 Refund
                                            </span>
                                        <?php endif; ?>

                                        <button class="btn btn-outline btn-sm" onclick="showOrderDetail(<?= $order['id'] ?>)">
                                            📋 Detail
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

            <!-- TOTAL PESANAN -->
            <div style="margin-top: 20px; text-align: right; color: #8e9aaf; font-size: 13px;">
                Total <?= mysqli_num_rows($query) ?> pesanan
            </div>
        <?php else: ?>
            <!-- EMPTY STATE -->
            <div class="empty-state">
                <div style="font-size: 64px; margin-bottom: 20px;">📦</div>
                <h3>Belum ada pesanan</h3>
                <p style="color: #8e9aaf;">
                    Belum ada pesanan dari pembeli.
                </p>
            </div>
        <?php endif; ?>
    </div>

    <!-- MODAL DETAIL PESANAN -->
    <div id="orderDetailModal" class="modal-overlay">
        <div class="modal-container">
            <div class="modal-header">
                <h2>
                    <span>📋 Detail Pesanan</span>
                    <span id="modalOrderCode" style="font-size: 16px; color: #5e5ce6; background: #edf2f7; padding: 4px 12px; border-radius: 20px;"></span>
                </h2>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body" id="modalBody">
                <!-- Konten akan diisi oleh JavaScript -->
                <div style="text-align: center; padding: 40px;">
                    <div style="font-size: 40px; margin-bottom: 20px;">⏳</div>
                    <div style="color: #8e9aaf;">Memuat data...</div>
                </div>
            </div>
        </div>
    </div>

    <!-- LIGHTBOX MODAL -->
    <div id="lightboxModal" class="lightbox-modal">
        <button class="lightbox-close" onclick="closeLightbox()">&times;</button>
        <div class="lightbox-content">
            <img id="lightboxImage" src="" alt="Bukti Pembayaran Fullscreen">
        </div>
    </div>

    <script>
        function inputResi(orderId) {
            Swal.fire({
                title: 'Input Pengiriman',
                html: `
                    <div style="text-align: left; margin-bottom: 15px;">
                        <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #1e293b;">
                            Pilih Kurir:
                        </label>
                        <select id="courier" class="swal2-select" style="width: 100%; padding: 12px; border-radius: 10px; border: 1px solid #edf2f7; margin-bottom: 15px;">
                            <option value="">-- Pilih Kurir --</option>
                            <option value="jne">JNE</option>
                            <option value="jnt">J&T Express</option>
                            <option value="sicepat">SiCepat</option>
                            <option value="pos">POS Indonesia</option>
                            <option value="tiki">TIKI</option>
                            <option value="wahana">Wahana</option>
                            <option value="ninja">Ninja Xpress</option>
                            <option value="lion">Lion Parcel</option>
                            <option value="anteraja">Anteraja</option>
                            <option value="idexpress">ID Express</option>
                            <option value="sap">SAP Express</option>
                        </select>
                    </div>
                    <div style="text-align: left;">
                        <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #1e293b;">
                            Nomor Resi:
                        </label>
                        <input id="tracking_number" class="swal2-input" style="width: 100%;" placeholder="Contoh: JNE123456789">
                    </div>
                `,
                focusConfirm: false,
                showCancelButton: true,
                confirmButtonText: '📮 Kirim',
                confirmButtonColor: '#8b5cf6',
                cancelButtonText: 'Batal',
                preConfirm: () => {
                    const courier = document.getElementById('courier').value;
                    const tracking_number = document.getElementById('tracking_number').value;

                    if (!courier) {
                        Swal.showValidationMessage('Pilih kurir terlebih dahulu!');
                        return false;
                    }
                    if (!tracking_number) {
                        Swal.showValidationMessage('Nomor resi tidak boleh kosong!');
                        return false;
                    }
                    return {
                        courier: courier,
                        tracking_number: tracking_number
                    };
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.innerHTML = `
                        <input type="hidden" name="order_id" value="${orderId}">
                        <input type="hidden" name="tracking_number" value="${result.value.tracking_number}">
                        <input type="hidden" name="courier" value="${result.value.courier}">
                        <input type="hidden" name="input_resi" value="1">
                    `;
                    document.body.appendChild(form);
                    form.submit();
                }
            });
        }

        function cancelOrder(orderId) {
            Swal.fire({
                title: 'Batalkan Pesanan?',
                text: 'Pesanan akan dibatalkan dan stok akan dikembalikan',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ef4444',
                confirmButtonText: 'Ya, Batalkan!',
                cancelButtonText: 'Tidak'
            }).then((result) => {
                if (result.isConfirmed) {
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.innerHTML = `
                        <input type="hidden" name="order_id" value="${orderId}">
                        <input type="hidden" name="cancel_order" value="1">
                    `;
                    document.body.appendChild(form);
                    form.submit();
                }
            });
        }

        function closeModal() {
            document.getElementById('orderDetailModal').classList.remove('active');
        }

        function openLightbox(imageSrc) {
            document.getElementById('lightboxImage').src = imageSrc;
            document.getElementById('lightboxModal').classList.add('active');
        }

        function closeLightbox() {
            document.getElementById('lightboxModal').classList.remove('active');
        }

        function showOrderDetail(orderId) {
            const modal = document.getElementById('orderDetailModal');
            const modalBody = document.getElementById('modalBody');
            const modalOrderCode = document.getElementById('modalOrderCode');

            modal.classList.add('active');

            // Tampilkan loading
            modalBody.innerHTML = `
                <div style="text-align: center; padding: 40px;">
                    <div style="font-size: 40px; margin-bottom: 20px;">⏳</div>
                    <div style="color: #8e9aaf;">Memuat detail pesanan...</div>
                </div>
            `;

            // Fetch data detail pesanan menggunakan AJAX ke file yang sama
            fetch(`orders.php?ajax=get_order_detail&id=${orderId}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error(`HTTP error! status: ${response.status}`);
                    }
                    return response.json();
                })
                .then(data => {
                    console.log('Data received:', data);

                    if (data.success) {
                        modalOrderCode.textContent = `#${data.order.order_code}`;

                        // Status label
                        const statusLabels = {
                            'pending': '⏳ Menunggu Konfirmasi',
                            'approved': '✅ Dikonfirmasi',
                            'processed': '📦 Diproses',
                            'shipped': '🚚 Dikirim',
                            'delivered': '📬 Sampai Tujuan',
                            'completed': '✨ Selesai',
                            'cancelled': '❌ Dibatalkan',
                            'refund': '💰 Refund'
                        };

                        // Buat HTML detail
                        let html = `
                            <!-- Status Badge -->
                            <div style="margin-bottom: 25px; text-align: center;">
                                <span class="badge badge-${data.order.status}" style="font-size: 14px; padding: 8px 20px;">
                                    ${statusLabels[data.order.status] || data.order.status}
                                </span>
                            </div>
                            
                            <!-- Informasi Pelanggan -->
                            <div class="detail-section">
                                <div class="detail-section-title">
                                    <span>👤</span> Informasi Pelanggan
                                </div>
                                <div class="detail-grid">
                                    <div class="detail-item">
                                        <span class="detail-label">Nama</span>
                                        <span class="detail-value">${data.order.customer_name}</span>
                                    </div>
                                    <div class="detail-item">
                                        <span class="detail-label">No. Telepon</span>
                                        <span class="detail-value">${data.order.customer_phone || '-'}</span>
                                    </div>
                                    <div class="detail-item" style="grid-column: span 2;">
                                        <span class="detail-label">Alamat Pengiriman</span>
                                        <span class="detail-value-address">${data.order.shipping_address}</span>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Informasi Pengiriman -->
                            <div class="detail-section">
                                <div class="detail-section-title">
                                    <span>🚚</span> Informasi Pengiriman
                                </div>
                                <div class="detail-grid">
                                    <div class="detail-item">
                                        <span class="detail-label">Kurir</span>
                                        <span class="detail-value">${data.order.courier_name || '-'}</span>
                                    </div>
                                    <div class="detail-item">
                                        <span class="detail-label">Nomor Resi</span>
                                        <span class="detail-value">${data.order.tracking_number || '-'}</span>
                                    </div>
                                    ${data.order.tracking_number ? `
                                    <div class="detail-item" style="grid-column: span 2;">
                                        <a href="${data.order.tracking_link}" target="_blank" class="btn btn-outline btn-sm" style="display: inline-flex;">
                                            🔍 Lacak Pengiriman
                                        </a>
                                    </div>
                                    ` : ''}
                                </div>
                            </div>
                            
                            <!-- Daftar Produk -->
                            <div class="detail-section">
                                <div class="detail-section-title">
                                    <span>📚</span> Produk yang Dipesan
                                </div>
                                <table class="items-table">
                                    <thead>
                                        <tr>
                                            <th>Produk</th>
                                            <th>Harga</th>
                                            <th>Qty</th>
                                            <th>Subtotal</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                        `;

                        // Loop items
                        data.items.forEach(item => {
                            html += `
                                <tr>
                                    <td>
                                        <div class="product-name">${item.name}</div>
                                    </td>
                                    <td class="product-price">Rp ${formatRupiah(item.price)}</td>
                                    <td>${item.quantity}x</td>
                                    <td class="product-subtotal">Rp ${formatRupiah(item.subtotal)}</td>
                                </tr>
                            `;
                        });

                        // Total
                        html += `
                                    </tbody>
                                    <tfoot>
                                        <tr class="total-row">
                                            <td colspan="3" style="text-align: right; font-weight: 700;">Total</td>
                                            <td style="font-weight: 700; color: #5e5ce6;">Rp ${formatRupiah(data.order.total_price)}</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        `;

                        // BAGIAN BUKTI PEMBAYARAN - DIPERBAIKI
                        if (data.order.payment_proof && data.order.payment_proof !== '') {
                            const proofPath = `../uploads/payments/${data.order.payment_proof}`;
                            
                            html += `
                                <!-- Bukti Pembayaran -->
                                <div class="detail-section">
                                    <div class="detail-section-title">
                                        <span>💳</span> Bukti Pembayaran
                                    </div>
                                    <div class="payment-proof-container">
                                        <div style="margin-bottom: 15px;">
                                            <img src="${proofPath}" 
                                                 alt="Bukti Pembayaran" 
                                                 class="payment-proof-image"
                                                 onclick="openLightbox('${proofPath}')"
                                                 title="Klik untuk memperbesar">
                                        </div>
                                        <div class="payment-proof-actions">
                                            <a href="${proofPath}" download class="btn-download">
                                                ⬇️ Download
                                            </a>
                                            <a href="${proofPath}" target="_blank" class="btn-view">
                                                🔍 Lihat Fullscreen
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            `;
                        } else {
                            // Jika tidak ada bukti pembayaran
                            html += `
                                <!-- Bukti Pembayaran -->
                                <div class="detail-section">
                                    <div class="detail-section-title">
                                        <span>💳</span> Bukti Pembayaran
                                    </div>
                                    <div style="text-align: center; padding: 30px; background: #f8fafc; border-radius: 12px;">
                                        <div style="font-size: 32px; margin-bottom: 10px;">📭</div>
                                        <div style="color: #8e9aaf;">Belum ada bukti pembayaran</div>
                                    </div>
                                </div>
                            `;
                        }

                        // Timeline Status
                        html += `
                            <div class="detail-section">
                                <div class="detail-section-title">
                                    <span>⏱️</span> Timeline Pesanan
                                </div>
                                <div class="timeline">
                        `;

                        // Timeline items
                        const timelineItems = [
                            { status: 'Dibuat', date: data.order.created_at, icon: '📝' },
                            { status: 'Dikonfirmasi', date: data.order.approved_at, icon: '✅' },
                            { status: 'Diproses', date: data.order.processed_at, icon: '📦' },
                            { status: 'Dikirim', date: data.order.shipped_at, icon: '🚚' },
                            { status: 'Sampai Tujuan', date: data.order.delivered_at, icon: '📬' },
                            { status: 'Selesai', date: data.order.completed_at, icon: '✨' }
                        ];

                        timelineItems.forEach(item => {
                            if (item.date) {
                                html += `
                                    <div class="timeline-item">
                                        <div class="timeline-icon">${item.icon}</div>
                                        <div class="timeline-content">
                                            <div class="timeline-status">${item.status}</div>
                                            <div class="timeline-date">${item.date}</div>
                                        </div>
                                    </div>
                                `;
                            }
                        });

                        // Jika dibatalkan
                        if (data.order.status === 'cancelled') {
                            html += `
                                <div class="timeline-item">
                                    <div class="timeline-icon">❌</div>
                                    <div class="timeline-content">
                                        <div class="timeline-status">Dibatalkan</div>
                                        <div class="timeline-date">-</div>
                                    </div>
                                </div>
                            `;
                        }

                        html += `
                                </div>
                            </div>
                        `;

                        modalBody.innerHTML = html;
                    } else {
                        modalBody.innerHTML = `
                            <div style="text-align: center; padding: 40px;">
                                <div style="font-size: 40px; margin-bottom: 20px;">❌</div>
                                <div style="color: #ef4444;">${data.message || 'Gagal memuat detail pesanan'}</div>
                            </div>
                        `;
                    }
                })
                .catch(error => {
                    console.error('Error detail:', error);
                    
                    modalBody.innerHTML = `
                        <div style="text-align: center; padding: 40px;">
                            <div style="font-size: 40px; margin-bottom: 20px;">❌</div>
                            <div style="color: #ef4444; margin-bottom: 10px;">Terjadi kesalahan</div>
                            <div style="color: #666; font-size: 12px; background: #f1f5f9; padding: 10px; border-radius: 8px; text-align: left;">
                                <strong>Error:</strong> ${error.message}<br>
                                <strong>URL:</strong> orders.php?ajax=get_order_detail&id=${orderId}<br>
                                <button onclick="showOrderDetail(${orderId})" class="btn btn-sm" style="margin-top: 10px; background: #5e5ce6; color: white; border: none;">
                                    🔄 Coba Lagi
                                </button>
                            </div>
                        </div>
                    `;
                });
        }

        function formatRupiah(angka) {
            return new Intl.NumberFormat('id-ID').format(angka);
        }

        // Tutup modal jika klik di luar modal
        window.onclick = function(event) {
            const modal = document.getElementById('orderDetailModal');
            const lightbox = document.getElementById('lightboxModal');
            
            if (event.target == modal) {
                closeModal();
            }
            
            if (event.target == lightbox) {
                closeLightbox();
            }
        }

        // Tutup lightbox dengan tombol ESC
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeLightbox();
            }
        });
    </script>
</body>

</html>