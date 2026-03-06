<?php
// pesanan_saya.php - Halaman Pesanan Saya (Tampilan Tabel)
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

// Tentukan halaman aktif untuk sidebar
$current_page = basename($_SERVER['PHP_SELF']);

// Ambil pesan sukses dari session (dari checkout)
$order_success = '';
if (isset($_SESSION['order_success'])) {
    $order_success = $_SESSION['order_success'];
    unset($_SESSION['order_success']);
}

// ============================================
// CEK & TAMBAH KOLOM COURIER JIKA BELUM ADA
// ============================================
$check_courier_column = mysqli_query($conn, "SHOW COLUMNS FROM orders LIKE 'courier'");
if (mysqli_num_rows($check_courier_column) == 0) {
    mysqli_query($conn, "ALTER TABLE orders ADD COLUMN courier VARCHAR(50) NULL AFTER tracking_number");
}

// ============================================
// FILTER STATUS
// ============================================
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// ============================================
// PROSES BATAL PESANAN
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_order'])) {
    $order_id = (int)$_POST['order_id'];
    
    $check_query = mysqli_query($conn, 
        "SELECT status, order_code FROM orders WHERE id = $order_id AND buyer_id = $user_id"
    );
    $order_data = mysqli_fetch_assoc($check_query);
    
    if ($order_data && $order_data['status'] == 'pending_payment') {
        mysqli_begin_transaction($conn);
        
        try {
            $update = mysqli_query($conn, 
                "UPDATE orders SET status = 'cancelled' WHERE id = $order_id"
            );
            
            $items_query = mysqli_query($conn,
                "SELECT product_id, quantity FROM order_items WHERE order_id = $order_id"
            );
            
            while ($item = mysqli_fetch_assoc($items_query)) {
                mysqli_query($conn,
                    "UPDATE products SET stock = stock + {$item['quantity']} WHERE id = {$item['product_id']}"
                );
            }
            
            mysqli_commit($conn);
            $success_msg = "Pesanan #{$order_data['order_code']} berhasil dibatalkan.";
            
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $error_msg = "Gagal membatalkan pesanan: " . $e->getMessage();
        }
    } else {
        $error_msg = "Pesanan tidak dapat dibatalkan.";
    }
}

// ============================================
// PROSES TERIMA PESANAN (UNTUK STATUS DELIVERED)
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_received'])) {
    $order_id = (int)$_POST['order_id'];
    
    $check_query = mysqli_query($conn, 
        "SELECT status, order_code FROM orders WHERE id = $order_id AND buyer_id = $user_id"
    );
    $order_data = mysqli_fetch_assoc($check_query);
    
    if ($order_data && $order_data['status'] == 'delivered') {
        $update = mysqli_query($conn, 
            "UPDATE orders SET status = 'completed', completed_at = NOW() WHERE id = $order_id"
        );
        
        if ($update) {
            $success_msg = "Pesanan #{$order_data['order_code']} telah diterima. Terima kasih!";
        }
    }
}

// ============================================
// AMBIL DATA ORDERS
// ============================================
$query = "SELECT o.*, 
                 COUNT(oi.id) as total_items,
                 SUM(oi.quantity) as total_quantity,
                 SUM(oi.price * oi.quantity) as total_amount_calc
          FROM orders o
          LEFT JOIN order_items oi ON o.id = oi.order_id
          WHERE o.buyer_id = $user_id";

if ($status_filter != 'all') {
    $status_filter_esc = mysqli_real_escape_string($conn, $status_filter);
    $query .= " AND o.status = '$status_filter_esc'";
}

if (!empty($search)) {
    $search_esc = mysqli_real_escape_string($conn, $search);
    $query .= " AND (o.order_code LIKE '%$search_esc%')";
}

$query .= " GROUP BY o.id ORDER BY o.created_at DESC";

$orders_query = mysqli_query($conn, $query);

// ============================================
// FUNGSI GET TRACKING LINK - DIPERBAIKI DENGAN LINK RESMI KURIR
// ============================================
function getTrackingLink($courier, $tracking_number) {
    // Link tracking resmi masing-masing kurir
    $tracking_links = [
        'jne' => 'https://www.jne.co.id/id/tracking/barang?awb=' . $tracking_number,
        'jnt' => 'https://www.jet.co.id/track?awb=' . $tracking_number,
        'j&t' => 'https://www.jet.co.id/track?awb=' . $tracking_number,
        'jnt express' => 'https://www.jet.co.id/track?awb=' . $tracking_number,
        'sicepat' => 'https://www.sicepat.com/domestic-tracking?waybill=' . $tracking_number,
        'si cepat' => 'https://www.sicepat.com/domestic-tracking?waybill=' . $tracking_number,
        'pos' => 'https://www.posindonesia.co.id/id/tracking?code=' . $tracking_number,
        'pos indonesia' => 'https://www.posindonesia.co.id/id/tracking?code=' . $tracking_number,
        'tiki' => 'https://www.tiki.id/id/tracking?awb=' . $tracking_number,
        'wahana' => 'https://www.wahana.com/tracking?awb=' . $tracking_number,
        'ninja' => 'https://www.ninjaexpress.co.id/track?awb=' . $tracking_number,
        'ninja xpress' => 'https://www.ninjaexpress.co.id/track?awb=' . $tracking_number,
        'lion' => 'https://lionparcel.com/track?awb=' . $tracking_number,
        'lion parcel' => 'https://lionparcel.com/track?awb=' . $tracking_number,
        'anteraja' => 'https://anteraja.id/track?awb=' . $tracking_number,
        'idexpress' => 'https://www.idexpress.com/tracking?awb=' . $tracking_number,
        'id express' => 'https://www.idexpress.com/tracking?awb=' . $tracking_number,
        'sap' => 'https://sap-express.com/tracking?awb=' . $tracking_number,
        'sap express' => 'https://sap-express.com/tracking?awb=' . $tracking_number
    ];
    
    // Normalisasi nama kurir (lowercase dan hapus spasi berlebih)
    $courier_key = strtolower(trim($courier));
    
    // Cek apakah ada di daftar tracking link
    foreach ($tracking_links as $key => $link) {
        if (strpos($courier_key, $key) !== false || $key == $courier_key) {
            return $link;
        }
    }
    
    // Jika tidak ditemukan, gunakan pencarian Google sebagai fallback
    return 'https://www.google.com/search?q=' . urlencode($courier . ' tracking ' . $tracking_number);
}

function getCourierName($courier_code) {
    $courier_names = [
        'jne' => 'JNE',
        'jnt' => 'J&T Express',
        'j&t' => 'J&T Express',
        'jnt express' => 'J&T Express',
        'sicepat' => 'SiCepat',
        'si cepat' => 'SiCepat',
        'pos' => 'POS Indonesia',
        'pos indonesia' => 'POS Indonesia',
        'tiki' => 'TIKI',
        'wahana' => 'Wahana',
        'ninja' => 'Ninja Xpress',
        'ninja xpress' => 'Ninja Xpress',
        'lion' => 'Lion Parcel',
        'lion parcel' => 'Lion Parcel',
        'anteraja' => 'Anteraja',
        'idexpress' => 'ID Express',
        'id express' => 'ID Express',
        'sap' => 'SAP Express',
        'sap express' => 'SAP Express'
    ];
    
    $courier_key = strtolower(trim($courier_code));
    
    foreach ($courier_names as $key => $name) {
        if (strpos($courier_key, $key) !== false || $key == $courier_key) {
            return $name;
        }
    }
    
    return ucfirst($courier_code);
}

// ============================================
// FUNGSI FORMAT STATUS
// ============================================
function getStatusBadge($status) {
    switch ($status) {
        case 'pending_payment':
            return '<span style="background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; padding: 6px 12px; border-radius: 30px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;"><span>⏳</span> Menunggu Konfirmasi Penjual</span>';
        case 'processing':
            return '<span style="background: #dbeafe; color: #1e40af; border: 1px solid #bfdbfe; padding: 6px 12px; border-radius: 30px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;"><span>📦</span> Sedang Diproses</span>';
        case 'shipped':
            return '<span style="background: #dbeafe; color: #1e40af; border: 1px solid #bfdbfe; padding: 6px 12px; border-radius: 30px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;"><span>🚚</span> Dikirim</span>';
        case 'delivered':
            return '<span style="background: #e6f7e6; color: #166534; border: 1px solid #bbf7d0; padding: 6px 12px; border-radius: 30px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;"><span>📦</span> Sampai Tujuan</span>';
        case 'completed':
            return '<span style="background: #22c55e; color: white; border: 1px solid #bbf7d0; padding: 6px 12px; border-radius: 30px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;"><span>✨</span> Selesai</span>';
        case 'cancelled':
            return '<span style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: 6px 12px; border-radius: 30px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;"><span>❌</span> Dibatalkan</span>';
        case 'refund':
            return '<span style="background: #f3e8ff; color: #6b21a8; border: 1px solid #e9d5ff; padding: 6px 12px; border-radius: 30px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;"><span>💰</span> Refund</span>';
        default:
            return '<span style="background: #e2e3e5; color: #383d41; padding: 6px 12px; border-radius: 30px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;"><span>📄</span> ' . ucfirst(str_replace('_', ' ', $status)) . '</span>';
    }
}

// ============================================
// FUNGSI HITUNG JUMLAH STATUS
// ============================================
function getOrderCountByStatus($conn, $user_id, $status = null) {
    if ($status) {
        $status_esc = mysqli_real_escape_string($conn, $status);
        $query = "SELECT COUNT(*) as total FROM orders WHERE buyer_id = $user_id AND status = '$status_esc'";
    } else {
        $query = "SELECT COUNT(*) as total FROM orders WHERE buyer_id = $user_id";
    }
    $result = mysqli_query($conn, $query);
    $data = mysqli_fetch_assoc($result);
    return $data['total'];
}

$total_orders = getOrderCountByStatus($conn, $user_id);
$total_pending = getOrderCountByStatus($conn, $user_id, 'pending_payment');
$total_processing = getOrderCountByStatus($conn, $user_id, 'processing');
$total_shipped = getOrderCountByStatus($conn, $user_id, 'shipped');
$total_delivered = getOrderCountByStatus($conn, $user_id, 'delivered');
$total_completed = getOrderCountByStatus($conn, $user_id, 'completed');
$total_cancelled = getOrderCountByStatus($conn, $user_id, 'cancelled');

// ============================================
// AMBIL RINGKASAN ITEM PER ORDER (UNTUK TABEL)
// ============================================
function getOrderItemsSummary($conn, $order_id) {
    $query = mysqli_query($conn,
        "SELECT COUNT(*) as total_items, 
                GROUP_CONCAT(CONCAT(p.name, ' (', oi.quantity, 'x)') SEPARATOR ', ') as items_list
         FROM order_items oi
         JOIN products p ON oi.product_id = p.id
         WHERE oi.order_id = $order_id"
    );
    return mysqli_fetch_assoc($query);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan Saya - Booklyn</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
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

        /* ================= SIDEBAR ================= */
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
        }

        .sidebar-menu {
            list-style: none;
            flex: 1;
        }

        .sidebar-menu li {
            margin-bottom: 6px;
        }

        .sidebar-menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 18px;
            color: #b4bdc6;
            text-decoration: none;
            border-radius: 12px;
            font-size: 14px;
            transition: 0.3s;
        }

        .sidebar-menu a:hover {
            background: rgba(255, 255, 255, 0.1);
        }

        .sidebar-menu a.active {
            background: #5e5ce6;
            color: white;
            box-shadow: 0 4px 15px rgba(94, 92, 230, 0.4);
        }

        .logout {
            margin-top: 40px;
            color: #ff7675 !important;
        }

        .sidebar-icon {
            width: 20px;
            text-align: center;
        }

        /* ================= MAIN CONTENT ================= */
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
        }

        .page-header h1 {
            font-size: 28px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .page-subtitle {
            color: #8e9aaf;
            font-size: 15px;
        }

        .date-badge {
            background: white;
            padding: 12px 20px;
            border-radius: 12px;
            border: 1px solid #edf2f7;
            color: #475569;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* ================= ALERT ================= */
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

        /* ================= FILTER SECTION ================= */
        .filter-section {
            background: white;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 25px;
            border: 1px solid #edf2f7;
        }

        .filter-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .filter-title {
            font-size: 16px;
            font-weight: 600;
            color: #1e293b;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .total-badge {
            background: #5e5ce6;
            color: white;
            padding: 6px 14px;
            border-radius: 30px;
            font-size: 13px;
            font-weight: 600;
        }

        .status-filter {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 20px;
        }

        .filter-btn {
            padding: 8px 16px;
            border-radius: 30px;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            color: #475569;
            background: #f8fafc;
            border: 1px solid #edf2f7;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .filter-btn:hover {
            background: #e2e8f0;
            border-color: #cbd5e1;
        }

        .filter-btn.active {
            background: #5e5ce6;
            color: white;
            border-color: #5e5ce6;
        }

        .filter-btn .count {
            background: #e2e8f0;
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 11px;
            color: #334155;
        }

        .filter-btn.active .count {
            background: rgba(255,255,255,0.2);
            color: white;
        }

        .search-form {
            display: flex;
            gap: 10px;
        }

        .search-input {
            flex: 1;
            padding: 12px 16px;
            border: 1px solid #edf2f7;
            border-radius: 12px;
            font-size: 14px;
            transition: 0.2s;
        }

        .search-input:focus {
            outline: none;
            border-color: #5e5ce6;
            box-shadow: 0 0 0 3px rgba(94, 92, 230, 0.1);
        }

        .search-btn {
            background: #5e5ce6;
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: 0.2s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .search-btn:hover {
            background: #4a48c4;
        }

        .reset-btn {
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #edf2f7;
            padding: 12px 24px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .reset-btn:hover {
            background: #e2e8f0;
        }

        /* ================= TABLE STYLES ================= */
        .orders-table-container {
            background: white;
            border-radius: 20px;
            border: 1px solid #edf2f7;
            overflow: hidden;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .orders-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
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

        /* Order Info */
        .order-code {
            font-weight: 700;
            color: #1e293b;
            font-size: 14px;
            margin-bottom: 4px;
        }

        .order-date {
            font-size: 12px;
            color: #8e9aaf;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        /* Items Info */
        .items-info {
            max-width: 250px;
        }

        .items-count {
            font-weight: 600;
            color: #5e5ce6;
            margin-bottom: 4px;
        }

        .items-list {
            font-size: 12px;
            color: #64748b;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* Payment Proof */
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

        /* Tracking Info - DIPERBAIKI UNTUK TAMPILAN LEBIH BAIK */
        .tracking-info {
            display: flex;
            flex-direction: column;
            gap: 8px;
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

        .tracking-number {
            background: #f1f5f9;
            padding: 6px 10px;
            border-radius: 8px;
            font-family: monospace;
            font-size: 12px;
            display: inline-block;
            word-break: break-all;
        }

        .tracking-link {
            color: #5e5ce6;
            text-decoration: none;
            font-size: 11px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: #eef2ff;
            padding: 6px 12px;
            border-radius: 20px;
            width: fit-content;
            transition: 0.2s;
        }

        .tracking-link:hover {
            background: #5e5ce6;
            color: white;
            text-decoration: none;
        }

        .tracking-link:hover span {
            color: white;
        }

        .tracking-status {
            font-size: 11px;
            display: flex;
            align-items: center;
            gap: 4px;
            margin-top: 2px;
        }

        /* Total Price */
        .total-price {
            font-weight: 700;
            color: #5e5ce6;
            font-size: 16px;
            white-space: nowrap;
        }

        /* Action Buttons */
        .btn-group {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn {
            padding: 8px 14px;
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

        .btn-sm {
            padding: 6px 12px;
            font-size: 11px;
        }

        .btn-danger {
            background: #ef4444;
            color: white;
        }

        .btn-danger:hover {
            background: #dc2626;
        }

        .btn-success {
            background: #22c55e;
            color: white;
        }

        .btn-success:hover {
            background: #16a34a;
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

        /* Empty State */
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

        .shop-btn {
            display: inline-block;
            background: #5e5ce6;
            color: white;
            text-decoration: none;
            padding: 12px 30px;
            border-radius: 12px;
            margin-top: 20px;
            font-weight: 600;
            transition: 0.3s;
        }

        .shop-btn:hover {
            background: #4a48c4;
            transform: translateY(-2px);
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .sidebar {
                width: 100%;
                position: relative;
                height: auto;
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .orders-table-container {
                overflow-x: auto;
            }
            
            .orders-table {
                min-width: 1200px;
            }
            
            .status-filter {
                flex-direction: column;
            }
            
            .search-form {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <!-- SIDEBAR - DENGAN MENU LAPORAN PEMBELIAN BARU -->
    <div class="sidebar">
        <div class="brand-logo">📚 BOOKLYN</div>
        <div class="user-profile">
            <div class="avatar-circle">
                <?php echo strtoupper(substr($_SESSION['full_name'] ?? $_SESSION['name'] ?? 'P', 0, 1)); ?>
            </div>
            <div>
                <div class="user-name"><?php echo htmlspecialchars($_SESSION['full_name'] ?? $_SESSION['name'] ?? 'Pembeli'); ?></div>
                <div style="font-size: 12px; color: #8e9aaf;">Pembeli</div>
            </div>
        </div>
        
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
            
            <!-- SECTION LAPORAN - MENU BARU UNTUK BARANG YANG SUDAH DIBELI -->
            <li style="margin-top: 15px; margin-bottom: 5px; padding-left: 18px; font-size: 11px; color: #8e9aaf; letter-spacing: 1px;">
                LAPORAN
            </li>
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
            
            <li style="margin-top: 40px;">
                <a href="logout.php" class="logout">
                    <span class="sidebar-icon">🚪</span> Keluar
                </a>
            </li>
        </ul>
    </div>

    <!-- MAIN CONTENT -->
    <div class="main-content">
        <!-- Header -->
        <div class="page-header">
            <div>
                <h1>
                    <span>🛍️</span> Pesanan Saya
                </h1>
                <div class="page-subtitle">Kelola dan lacak semua pesanan Anda</div>
            </div>
            <div class="date-badge">
                <span>📅</span> <?php echo date('d M Y'); ?>
            </div>
        </div>
        
        <!-- Alert Messages -->
        <?php if (!empty($order_success)): ?>
            <div class="alert alert-success">
                <span>✅</span> <?php echo $order_success; ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($success_msg)): ?>
            <div class="alert alert-success">
                <span>✅</span> <?php echo $success_msg; ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error_msg)): ?>
            <div class="alert alert-error">
                <span>⚠️</span> <?php echo $error_msg; ?>
            </div>
        <?php endif; ?>
        
        <!-- Filter Section -->
        <div class="filter-section">
            <div class="filter-header">
                <div class="filter-title">
                    <span>🔍</span> Filter Pesanan
                </div>
                <span class="total-badge">
                    Total: <?php echo $total_orders; ?> Pesanan
                </span>
            </div>
            
            <div class="status-filter">
                <a href="?status=all" class="filter-btn <?php echo ($status_filter == 'all') ? 'active' : ''; ?>">
                    📋 Semua
                    <span class="count"><?php echo $total_orders; ?></span>
                </a>
                <a href="?status=pending_payment" class="filter-btn <?php echo ($status_filter == 'pending_payment') ? 'active' : ''; ?>">
                    ⏳ Menunggu Konfirmasi
                    <span class="count"><?php echo $total_pending; ?></span>
                </a>
                <a href="?status=processing" class="filter-btn <?php echo ($status_filter == 'processing') ? 'active' : ''; ?>">
                    📦 Sedang Diproses
                    <span class="count"><?php echo $total_processing; ?></span>
                </a>
                <a href="?status=shipped" class="filter-btn <?php echo ($status_filter == 'shipped') ? 'active' : ''; ?>">
                    🚚 Dikirim
                    <span class="count"><?php echo $total_shipped; ?></span>
                </a>
                <a href="?status=delivered" class="filter-btn <?php echo ($status_filter == 'delivered') ? 'active' : ''; ?>">
                    📦 Sampai Tujuan
                    <span class="count"><?php echo $total_delivered; ?></span>
                </a>
                <a href="?status=completed" class="filter-btn <?php echo ($status_filter == 'completed') ? 'active' : ''; ?>">
                    ✨ Selesai
                    <span class="count"><?php echo $total_completed; ?></span>
                </a>
                <a href="?status=cancelled" class="filter-btn <?php echo ($status_filter == 'cancelled') ? 'active' : ''; ?>">
                    ❌ Dibatalkan
                    <span class="count"><?php echo $total_cancelled; ?></span>
                </a>
            </div>
            
            <form method="GET" class="search-form">
                <input type="hidden" name="status" value="<?php echo htmlspecialchars($status_filter); ?>">
                <input type="text" name="search" class="search-input" 
                       placeholder="Cari berdasarkan kode pesanan..." 
                       value="<?php echo htmlspecialchars($search); ?>">
                <button type="submit" class="search-btn">
                    <span>🔍</span> Cari
                </button>
                <?php if (!empty($search)): ?>
                    <a href="?status=<?php echo $status_filter; ?>" class="reset-btn">
                        <span>↺</span> Reset
                    </a>
                <?php endif; ?>
            </form>
        </div>
        
        <!-- TABEL PESANAN -->
        <?php if (mysqli_num_rows($orders_query) > 0): ?>
            <div class="orders-table-container">
                <table class="orders-table">
                    <thead>
                        <tr>
                            <th>Kode & Tanggal</th>
                            <th>Item Pesanan</th>
                            <th>Bukti Bayar</th>
                            <th>Informasi Pengiriman</th>
                            <th>Status</th>
                            <th>Total</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($order = mysqli_fetch_assoc($orders_query)): 
                            $items_summary = getOrderItemsSummary($conn, $order['id']);
                            $total_amount = $order['total_amount'] ?? $order['total_amount_calc'] ?? 0;
                            $tracking_link = (!empty($order['tracking_number']) && !empty($order['courier'])) 
                                ? getTrackingLink($order['courier'], $order['tracking_number']) 
                                : '#';
                        ?>
                            <tr>
                                <!-- KODE & TANGGAL -->
                                <td>
                                    <div class="order-code">#<?php echo htmlspecialchars($order['order_code']); ?></div>
                                    <div class="order-date">
                                        <span>📅</span> <?php echo date('d/m/Y H:i', strtotime($order['created_at'])); ?>
                                    </div>
                                    <?php if ($order['shipped_at']): ?>
                                        <div class="order-date" style="margin-top: 4px;">
                                            <span>🚚</span> Dikirim: <?php echo date('d/m/Y', strtotime($order['shipped_at'])); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                
                                <!-- ITEM PESANAN -->
                                <td>
                                    <div class="items-info">
                                        <div class="items-count">
                                            <?php echo $order['total_quantity'] ?? 0; ?> item
                                        </div>
                                        <div class="items-list" title="<?php echo htmlspecialchars($items_summary['items_list'] ?? ''); ?>">
                                            <?php 
                                            $items_list = explode(', ', $items_summary['items_list'] ?? '');
                                            echo htmlspecialchars(implode(', ', array_slice($items_list, 0, 2)));
                                            if (count($items_list) > 2) {
                                                echo ' <span style="color: #5e5ce6;">+'.(count($items_list)-2).' lainnya</span>';
                                            }
                                            ?>
                                        </div>
                                    </div>
                                </td>
                                
                                <!-- BUKTI BAYAR -->
                                <td>
                                    <?php if (!empty($order['payment_proof'])): ?>
                                        <a href="uploads/payments/<?php echo htmlspecialchars($order['payment_proof']); ?>" 
                                           target="_blank" class="payment-proof-link">
                                            <span>📷</span> Lihat Bukti
                                        </a>
                                    <?php else: ?>
                                        <span style="color: #8e9aaf; font-size: 12px;">-</span>
                                    <?php endif; ?>
                                </td>
                                
                                <!-- INFORMASI PENGIRIMAN -->
                                <td>
                                    <?php if (!empty($order['tracking_number']) && !empty($order['courier'])): ?>
                                        <div class="tracking-info">
                                            <span class="courier-badge">
                                                🚚 <?php echo getCourierName($order['courier']); ?>
                                            </span>
                                            
                                            <span class="tracking-number">
                                                📮 No. Resi: <?php echo htmlspecialchars($order['tracking_number']); ?>
                                            </span>
                                            
                                            <!-- LINK TRACKING KE WEBSITE RESMI KURIR -->
                                            <a href="<?php echo $tracking_link; ?>" 
                                               target="_blank" 
                                               class="tracking-link"
                                               title="Lacak di website resmi <?php echo getCourierName($order['courier']); ?>">
                                                <span>🔍</span> Lacak Pengiriman
                                                <span style="font-size: 14px;">↗</span>
                                            </a>
                                            
                                            <!-- Status Tracking berdasarkan status order -->
                                            <?php if ($order['status'] == 'shipped'): ?>
                                                <span class="tracking-status" style="color: #1e40af;">
                                                    <span>🚚</span> Dalam perjalanan
                                                </span>
                                            <?php elseif ($order['status'] == 'delivered'): ?>
                                                <span class="tracking-status" style="color: #166534;">
                                                    <span>✅</span> Paket telah sampai tujuan
                                                </span>
                                            <?php elseif ($order['status'] == 'completed'): ?>
                                                <span class="tracking-status" style="color: #166534;">
                                                    <span>✨</span> Pesanan selesai
                                                </span>
                                            <?php elseif ($order['status'] == 'processing'): ?>
                                                <span class="tracking-status" style="color: #1e40af;">
                                                    <span>⏳</span> Menunggu pengiriman
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span style="color: #8e9aaf; font-size: 12px;">-</span>
                                    <?php endif; ?>
                                </td>
                                
                                <!-- STATUS -->
                                <td>
                                    <?php echo getStatusBadge($order['status']); ?>
                                    
                                    <?php if ($order['status'] == 'pending_payment'): ?>
                                        <div style="margin-top: 5px; font-size: 11px; color: #c2410c; background: #fff7ed; padding: 4px 8px; border-radius: 20px; text-align: center;">
                                            Menunggu penjual konfirmasi pembayaran
                                        </div>
                                    <?php elseif ($order['status'] == 'processing'): ?>
                                        <div style="margin-top: 5px; font-size: 11px; color: #1e40af; background: #dbeafe; padding: 4px 8px; border-radius: 20px; text-align: center;">
                                            Pesanan sedang diproses penjual
                                        </div>
                                    <?php endif; ?>
                                </td>
                                
                                <!-- TOTAL -->
                                <td>
                                    <span class="total-price">
                                        Rp <?php echo number_format($total_amount, 0, ',', '.'); ?>
                                    </span>
                                </td>
                                
                                <!-- AKSI -->
                                <td>
                                    <div class="btn-group">
                                        <?php if ($order['status'] == 'pending_payment'): ?>
                                            <form method="POST" style="display: inline;" 
                                                  onsubmit="return confirm('Yakin ingin membatalkan pesanan ini? Stok akan dikembalikan.')">
                                                <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                                <button type="submit" name="cancel_order" class="btn btn-danger btn-sm">
                                                    <span>❌</span> Batalkan
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        
                                        <?php if ($order['status'] == 'delivered'): ?>
                                            <form method="POST" style="display: inline;" 
                                                  onsubmit="return confirm('Pastikan Anda sudah menerima pesanan. Konfirmasi?')">
                                                <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                                <button type="submit" name="confirm_received" class="btn btn-success btn-sm">
                                                    <span>✅</span> Terima
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        
                                        <a href="detail_pesanan.php?id=<?php echo $order['id']; ?>" class="btn btn-outline btn-sm">
                                            <span>📋</span> Detail
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- TOTAL PESANAN -->
            <div style="margin-top: 20px; text-align: right; color: #8e9aaf; font-size: 13px;">
                Menampilkan <?php echo mysqli_num_rows($orders_query); ?> pesanan
                <?php if ($status_filter != 'all'): ?>
                    dengan status 
                    <?php 
                        $status_labels = [
                            'pending_payment' => 'Menunggu Konfirmasi',
                            'processing' => 'Sedang Diproses',
                            'shipped' => 'Dikirim',
                            'delivered' => 'Sampai Tujuan',
                            'completed' => 'Selesai',
                            'cancelled' => 'Dibatalkan'
                        ];
                        echo $status_labels[$status_filter] ?? $status_filter;
                    ?>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <!-- EMPTY STATE -->
            <div class="empty-state">
                <div style="font-size: 64px; margin-bottom: 20px;">
                    <?php if ($status_filter == 'all'): ?>📦
                    <?php elseif ($status_filter == 'pending_payment'): ?>⏳
                    <?php elseif ($status_filter == 'processing'): ?>📦
                    <?php elseif ($status_filter == 'shipped'): ?>🚚
                    <?php elseif ($status_filter == 'delivered'): ?>📦
                    <?php elseif ($status_filter == 'completed'): ?>✨
                    <?php elseif ($status_filter == 'cancelled'): ?>❌
                    <?php else: ?>📋
                    <?php endif; ?>
                </div>
                <h3>
                    <?php if ($status_filter == 'all'): ?>
                        Belum Ada Pesanan
                    <?php elseif ($status_filter == 'pending_payment'): ?>
                        Tidak Ada Pesanan Menunggu Konfirmasi
                    <?php elseif ($status_filter == 'processing'): ?>
                        Tidak Ada Pesanan Sedang Diproses
                    <?php else: ?>
                        Tidak Ada Pesanan dengan Status Ini
                    <?php endif; ?>
                </h3>
                <p style="color: #8e9aaf; margin-bottom: 20px;">
                    <?php if ($status_filter == 'all'): ?>
                        Anda belum melakukan pemesanan apapun.
                    <?php elseif ($status_filter == 'pending_payment'): ?>
                        Anda tidak memiliki pesanan yang menunggu konfirmasi.
                    <?php elseif ($status_filter == 'processing'): ?>
                        Anda tidak memiliki pesanan yang sedang diproses.
                    <?php else: ?>
                        Tidak ada pesanan dengan status yang dipilih.
                    <?php endif; ?>
                </p>
                
                <?php if ($status_filter == 'all'): ?>
                    <a href="produk.php" class="shop-btn">
                        <span>📚</span> Belanja Sekarang
                    </a>
                <?php else: ?>
                    <a href="?status=all" class="shop-btn" style="background: #5e5ce6;">
                        <span>📋</span> Lihat Semua Pesanan
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>