<?php
// riwayat_belanja.php - Halaman Riwayat Belanja (Pesanan Selesai & Dibatalkan)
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

// ============================================
// CEK & TAMBAH KOLOM YANG DIPERLUKAN JIKA BELUM ADA
// ============================================
$check_processed_at = mysqli_query($conn, "SHOW COLUMNS FROM orders LIKE 'processed_at'");
if (mysqli_num_rows($check_processed_at) == 0) {
    mysqli_query($conn, "ALTER TABLE orders ADD COLUMN processed_at DATETIME NULL AFTER approved_at");
}

$check_delivered_at = mysqli_query($conn, "SHOW COLUMNS FROM orders LIKE 'delivered_at'");
if (mysqli_num_rows($check_delivered_at) == 0) {
    mysqli_query($conn, "ALTER TABLE orders ADD COLUMN delivered_at DATETIME NULL AFTER shipped_at");
}

$check_completed_at = mysqli_query($conn, "SHOW COLUMNS FROM orders LIKE 'completed_at'");
if (mysqli_num_rows($check_completed_at) == 0) {
    mysqli_query($conn, "ALTER TABLE orders ADD COLUMN completed_at DATETIME NULL AFTER delivered_at");
}

// ============================================
// FILTER STATUS
// ============================================
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$search = isset($_GET['search']) ? $_GET['search'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';

// ============================================
// AMBIL DATA ORDERS (HANYA COMPLETED, CANCELLED, REFUND)
// ============================================
$query = "SELECT o.*, 
                 COUNT(oi.id) as total_items,
                 SUM(oi.quantity) as total_quantity,
                 SUM(oi.price * oi.quantity) as total_amount_calc,
                 u.full_name as seller_name
          FROM orders o
          LEFT JOIN order_items oi ON o.id = oi.order_id
          LEFT JOIN users u ON o.seller_id = u.id
          WHERE o.buyer_id = $user_id 
          AND o.status IN ('completed', 'cancelled', 'refund')";

if ($status_filter != 'all' && in_array($status_filter, ['completed', 'cancelled', 'refund'])) {
    $status_filter_esc = mysqli_real_escape_string($conn, $status_filter);
    $query .= " AND o.status = '$status_filter_esc'";
}

if (!empty($search)) {
    $search_esc = mysqli_real_escape_string($conn, $search);
    $query .= " AND (o.order_code LIKE '%$search_esc%')";
}

if (!empty($date_from)) {
    $date_from_esc = mysqli_real_escape_string($conn, $date_from);
    $query .= " AND DATE(o.created_at) >= '$date_from_esc'";
}

if (!empty($date_to)) {
    $date_to_esc = mysqli_real_escape_string($conn, $date_to);
    $query .= " AND DATE(o.created_at) <= '$date_to_esc'";
}

$query .= " GROUP BY o.id ORDER BY o.created_at DESC";

$orders_query = mysqli_query($conn, $query);

if (!$orders_query) {
    die("Error query: " . mysqli_error($conn));
}

// ============================================
// FUNGSI GET TRACKING LINK
// ============================================
function getTrackingLink($courier, $tracking_number) {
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

function getCourierName($courier_code) {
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
// FUNGSI FORMAT STATUS RIWAYAT
// ============================================
function getHistoryStatusBadge($status) {
    switch ($status) {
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
// FUNGSI HITUNG JUMLAH STATUS RIWAYAT
// ============================================
function getHistoryCountByStatus($conn, $user_id, $status = null) {
    if ($status) {
        $status_esc = mysqli_real_escape_string($conn, $status);
        $query = "SELECT COUNT(*) as total FROM orders WHERE buyer_id = $user_id AND status = '$status_esc'";
    } else {
        $query = "SELECT COUNT(*) as total FROM orders WHERE buyer_id = $user_id AND status IN ('completed', 'cancelled', 'refund')";
    }
    $result = mysqli_query($conn, $query);
    $data = mysqli_fetch_assoc($result);
    return $data['total'];
}

$total_history = getHistoryCountByStatus($conn, $user_id);
$total_completed = getHistoryCountByStatus($conn, $user_id, 'completed');
$total_cancelled = getHistoryCountByStatus($conn, $user_id, 'cancelled');
$total_refund = getHistoryCountByStatus($conn, $user_id, 'refund');

// PERBAIKAN: Gunakan total_price bukan total_amount
$total_spent_query = mysqli_query($conn, 
    "SELECT SUM(total_price) as total FROM orders 
     WHERE buyer_id = $user_id AND status = 'completed'"
);

if (!$total_spent_query) {
    die("Error query total spent: " . mysqli_error($conn));
}

$total_spent = mysqli_fetch_assoc($total_spent_query);

// ============================================
// AMBIL RINGKASAN ITEM PER ORDER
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
    <title>Riwayat Belanja - Booklyn</title>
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
            flex-wrap: wrap;
            gap: 20px;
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

        .stats-card {
            background: white;
            padding: 15px 25px;
            border-radius: 16px;
            border: 1px solid #edf2f7;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .stats-amount {
            font-weight: 700;
            color: #5e5ce6;
            font-size: 24px;
        }

        /* ================= STATS CONTAINER ================= */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 16px;
            border: 1px solid #edf2f7;
            text-align: center;
            transition: 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
        }

        .stat-icon {
            font-size: 32px;
            margin-bottom: 10px;
        }

        .stat-number {
            font-size: 28px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 13px;
            color: #8e9aaf;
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
            display: grid;
            grid-template-columns: 1fr 1fr 1fr auto auto;
            gap: 10px;
            align-items: center;
        }

        .search-input, .date-input {
            padding: 12px 16px;
            border: 1px solid #edf2f7;
            border-radius: 12px;
            font-size: 14px;
            transition: 0.2s;
        }

        .search-input:focus, .date-input:focus {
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
        .history-table-container {
            background: white;
            border-radius: 20px;
            border: 1px solid #edf2f7;
            overflow: hidden;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            overflow-x: auto;
        }

        .history-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
            min-width: 1200px;
        }

        .history-table th {
            background: #f8fafc;
            color: #1e293b;
            font-weight: 600;
            padding: 16px 20px;
            text-align: left;
            border-bottom: 2px solid #edf2f7;
            white-space: nowrap;
        }

        .history-table td {
            padding: 20px;
            border-bottom: 1px solid #edf2f7;
            vertical-align: middle;
            color: #334155;
        }

        .history-table tr:last-child td {
            border-bottom: none;
        }

        .history-table tr:hover td {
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

        .seller-name {
            font-size: 12px;
            color: #5e5ce6;
            margin-top: 4px;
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

        /* Tracking Info */
        .tracking-info {
            display: flex;
            flex-direction: column;
            gap: 6px;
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
        }

        .tracking-link {
            color: #5e5ce6;
            text-decoration: none;
            font-size: 11px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .tracking-link:hover {
            text-decoration: underline;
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

        .btn-outline {
            background: transparent;
            border: 1px solid #5e5ce6;
            color: #5e5ce6;
        }

        .btn-outline:hover {
            background: #5e5ce6;
            color: white;
        }

        .btn-success {
            background: #22c55e;
            color: white;
        }

        .btn-success:hover {
            background: #16a34a;
        }

        .btn-disabled {
            background: #e2e8f0;
            color: #94a3b8;
            cursor: not-allowed;
            opacity: 0.7;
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
                padding: 20px;
            }
            
            .search-form {
                grid-template-columns: 1fr;
            }
            
            .stats-container {
                grid-template-columns: repeat(2, 1fr);
            }
        }
    </style>
</head>
<body>
    <!-- SIDEBAR -->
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
                    <span>📋</span> Riwayat Belanja
                </h1>
                <div class="page-subtitle">Daftar pesanan yang sudah selesai atau dibatalkan</div>
            </div>
            <div class="stats-card">
                <span style="color: #8e9aaf;">💰 Total Belanja</span>
                <span class="stats-amount">Rp <?php echo number_format($total_spent['total'] ?? 0, 0, ',', '.'); ?></span>
            </div>
        </div>
        
        <!-- Stats Cards -->
        <div class="stats-container">
            <div class="stat-card">
                <div class="stat-icon">📋</div>
                <div class="stat-number"><?php echo $total_history; ?></div>
                <div class="stat-label">Total Riwayat</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">✨</div>
                <div class="stat-number"><?php echo $total_completed; ?></div>
                <div class="stat-label">Selesai</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">❌</div>
                <div class="stat-number"><?php echo $total_cancelled; ?></div>
                <div class="stat-label">Dibatalkan</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">💰</div>
                <div class="stat-number"><?php echo $total_refund; ?></div>
                <div class="stat-label">Refund</div>
            </div>
        </div>
        
        <!-- Filter Section -->
        <div class="filter-section">
            <div class="filter-header">
                <div class="filter-title">
                    <span>🔍</span> Filter Riwayat
                </div>
                <span class="total-badge">
                    Total: <?php echo $total_history; ?> Riwayat
                </span>
            </div>
            
            <div class="status-filter">
                <a href="?status=all<?php echo !empty($search) ? '&search='.$search : ''; ?><?php echo !empty($date_from) ? '&date_from='.$date_from : ''; ?><?php echo !empty($date_to) ? '&date_to='.$date_to : ''; ?>" 
                   class="filter-btn <?php echo ($status_filter == 'all') ? 'active' : ''; ?>">
                    📋 Semua Riwayat
                    <span class="count"><?php echo $total_history; ?></span>
                </a>
                <a href="?status=completed<?php echo !empty($search) ? '&search='.$search : ''; ?><?php echo !empty($date_from) ? '&date_from='.$date_from : ''; ?><?php echo !empty($date_to) ? '&date_to='.$date_to : ''; ?>" 
                   class="filter-btn <?php echo ($status_filter == 'completed') ? 'active' : ''; ?>">
                    ✨ Selesai
                    <span class="count"><?php echo $total_completed; ?></span>
                </a>
                <a href="?status=cancelled<?php echo !empty($search) ? '&search='.$search : ''; ?><?php echo !empty($date_from) ? '&date_from='.$date_from : ''; ?><?php echo !empty($date_to) ? '&date_to='.$date_to : ''; ?>" 
                   class="filter-btn <?php echo ($status_filter == 'cancelled') ? 'active' : ''; ?>">
                    ❌ Dibatalkan
                    <span class="count"><?php echo $total_cancelled; ?></span>
                </a>
                <a href="?status=refund<?php echo !empty($search) ? '&search='.$search : ''; ?><?php echo !empty($date_from) ? '&date_from='.$date_from : ''; ?><?php echo !empty($date_to) ? '&date_to='.$date_to : ''; ?>" 
                   class="filter-btn <?php echo ($status_filter == 'refund') ? 'active' : ''; ?>">
                    💰 Refund
                    <span class="count"><?php echo $total_refund; ?></span>
                </a>
            </div>
            
            <form method="GET" class="search-form">
                <input type="hidden" name="status" value="<?php echo htmlspecialchars($status_filter); ?>">
                <input type="text" name="search" class="search-input" 
                       placeholder="Cari kode pesanan..." 
                       value="<?php echo htmlspecialchars($search); ?>">
                <input type="date" name="date_from" class="date-input" 
                       value="<?php echo htmlspecialchars($date_from); ?>" 
                       placeholder="Dari tanggal">
                <input type="date" name="date_to" class="date-input" 
                       value="<?php echo htmlspecialchars($date_to); ?>" 
                       placeholder="Sampai tanggal">
                <button type="submit" class="search-btn">
                    <span>🔍</span> Filter
                </button>
                <?php if (!empty($search) || !empty($date_from) || !empty($date_to)): ?>
                    <a href="?status=<?php echo $status_filter; ?>" class="reset-btn">
                        <span>↺</span> Reset
                    </a>
                <?php endif; ?>
            </form>
        </div>
        
        <!-- TABEL RIWAYAT -->
        <?php if (mysqli_num_rows($orders_query) > 0): ?>
            <div class="history-table-container">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Kode & Tanggal</th>
                            <th>Penjual</th>
                            <th>Item Pesanan</th>
                            <th>Bukti Bayar</th>
                            <th>Kurir & Resi</th>
                            <th>Status</th>
                            <th>Total</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($order = mysqli_fetch_assoc($orders_query)): 
                            $items_summary = getOrderItemsSummary($conn, $order['id']);
                            // PERBAIKAN: Gunakan total_price dari tabel orders
                            $total_amount = $order['total_price'] ?? $order['total_amount_calc'] ?? 0;
                        ?>
                            <tr>
                                <!-- KODE & TANGGAL -->
                                <td>
                                    <div class="order-code">#<?php echo htmlspecialchars($order['order_code']); ?></div>
                                    <div class="order-date">
                                        <span>📅</span> <?php echo date('d/m/Y H:i', strtotime($order['created_at'])); ?>
                                    </div>
                                    <?php if ($order['completed_at'] && $order['status'] == 'completed'): ?>
                                        <div class="order-date" style="margin-top: 4px; color: #22c55e;">
                                            <span>✨</span> Selesai: <?php echo date('d/m/Y', strtotime($order['completed_at'])); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                
                                <!-- PENJUAL -->
                                <td>
                                    <div class="seller-name">
                                        👤 <?php echo htmlspecialchars($order['seller_name'] ?? 'Penjual'); ?>
                                    </div>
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
                                
                                <!-- KURIR & RESI -->
                                <td>
                                    <?php if (!empty($order['tracking_number']) && !empty($order['courier'])): ?>
                                        <div class="tracking-info">
                                            <span class="courier-badge">
                                                🚚 <?php echo getCourierName($order['courier']); ?>
                                            </span>
                                            <span class="tracking-number">
                                                📮 <?php echo htmlspecialchars($order['tracking_number']); ?>
                                            </span>
                                            <a href="<?php echo getTrackingLink($order['courier'], $order['tracking_number']); ?>" 
                                               target="_blank" class="tracking-link">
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
                                    <?php echo getHistoryStatusBadge($order['status']); ?>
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
                                        <a href="detail_pesanan.php?id=<?php echo $order['id']; ?>" class="btn btn-outline btn-sm">
                                            <span>📋</span> Detail
                                        </a>
                                        <?php if ($order['status'] == 'completed'): ?>
                                            <a href="beli_lagi.php?order_id=<?php echo $order['id']; ?>" class="btn btn-success btn-sm">
                                                <span>🛒</span> Beli Lagi
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- TOTAL RIWAYAT -->
            <div style="margin-top: 20px; text-align: right; color: #8e9aaf; font-size: 13px;">
                Menampilkan <?php echo mysqli_num_rows($orders_query); ?> riwayat
                <?php if ($status_filter != 'all'): ?>
                    dengan status 
                    <?php 
                        $status_labels = [
                            'completed' => 'Selesai',
                            'cancelled' => 'Dibatalkan',
                            'refund' => 'Refund'
                        ];
                        echo $status_labels[$status_filter] ?? $status_filter;
                    ?>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <!-- EMPTY STATE -->
            <div class="empty-state">
                <div style="font-size: 64px; margin-bottom: 20px;">
                    <?php if ($status_filter == 'all'): ?>📋
                    <?php elseif ($status_filter == 'completed'): ?>✨
                    <?php elseif ($status_filter == 'cancelled'): ?>❌
                    <?php elseif ($status_filter == 'refund'): ?>💰
                    <?php else: ?>📋
                    <?php endif; ?>
                </div>
                <h3>
                    <?php if ($total_history == 0): ?>
                        Belum Ada Riwayat Belanja
                    <?php elseif ($status_filter == 'completed'): ?>
                        Belum Ada Pesanan Selesai
                    <?php elseif ($status_filter == 'cancelled'): ?>
                        Belum Ada Pesanan Dibatalkan
                    <?php elseif ($status_filter == 'refund'): ?>
                        Belum Ada Pesanan Refund
                    <?php else: ?>
                        Tidak Ada Riwayat dengan Filter Ini
                    <?php endif; ?>
                </h3>
                <p style="color: #8e9aaf; margin-bottom: 20px;">
                    <?php if ($total_history == 0): ?>
                        Anda belum memiliki riwayat belanja. Ayo belanja sekarang!
                    <?php else: ?>
                        Coba gunakan filter lain untuk melihat riwayat.
                    <?php endif; ?>
                </p>
                
                <?php if ($total_history == 0): ?>
                    <a href="produk.php" class="shop-btn">
                        <span>📚</span> Belanja Sekarang
                    </a>
                <?php else: ?>
                    <a href="?status=all" class="shop-btn" style="background: #5e5ce6;">
                        <span>📋</span> Lihat Semua Riwayat
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>