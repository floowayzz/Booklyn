<?php
// booklyn/buyer/laporan_pembelian.php

require_once '../includes/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'buyer') {
    header("Location: ../auth/login.php");
    exit();
}

$buyer_id = $_SESSION['user_id'];
$buyer_name = $_SESSION['name'] ?? 'Pembeli';

// ================ FILTER DAN PAGINATION ================
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// ================ BUILD QUERY WITH FILTERS ================
// Hanya menampilkan pesanan dengan status COMPLETED
$where_conditions = ["o.buyer_id = '$buyer_id'", "o.status = 'completed'"];

if (!empty($date_from)) {
    $where_conditions[] = "DATE(o.created_at) >= '$date_from'";
}

if (!empty($date_to)) {
    $where_conditions[] = "DATE(o.created_at) <= '$date_to'";
}

if (!empty($search)) {
    $search = mysqli_real_escape_string($conn, $search);
    $where_conditions[] = "(o.order_code LIKE '%$search%' OR p.name LIKE '%$search%')";
}

$where_clause = implode(" AND ", $where_conditions);

// ================ AMBIL DATA DENGAN PAGINATION ================
$query = "SELECT 
            o.id,
            o.order_code,
            o.created_at as tanggal,
            o.total_price as total,
            o.status,
            o.payment_method,
            o.payment_proof,
            o.shipping_address,
            o.approved_at,
            o.shipped_at,
            o.tracking_number,
            o.courier,
            u.full_name as seller_name,
            COUNT(oi.id) as total_items,
            GROUP_CONCAT(p.name SEPARATOR '||') as product_names,
            GROUP_CONCAT(oi.quantity SEPARATOR '||') as quantities,
            GROUP_CONCAT(oi.price SEPARATOR '||') as prices
          FROM orders o
          INNER JOIN users u ON o.seller_id = u.id
          INNER JOIN order_items oi ON o.id = oi.order_id
          INNER JOIN products p ON oi.product_id = p.id
          WHERE $where_clause
          GROUP BY o.id
          ORDER BY o.created_at DESC
          LIMIT $limit OFFSET $offset";

$result = mysqli_query($conn, $query);
if (!$result) {
    die("Error query: " . mysqli_error($conn));
}

// ================ HITUNG TOTAL DATA ================
$count_query = "SELECT COUNT(DISTINCT o.id) as total 
                FROM orders o
                INNER JOIN order_items oi ON o.id = oi.order_id
                INNER JOIN products p ON oi.product_id = p.id
                WHERE $where_clause";
$count_result = mysqli_query($conn, $count_query);
$total_records = mysqli_fetch_assoc($count_result)['total'];
$total_pages = ceil($total_records / $limit);

// ================ AMBIL DATA STATISTIK ================

// Total pengeluaran (hanya pesanan completed)
$query_total_spent = "SELECT COALESCE(SUM(total_price), 0) as total 
                      FROM orders 
                      WHERE buyer_id = '$buyer_id' AND status = 'completed'";
$total_spent = mysqli_fetch_assoc(mysqli_query($conn, $query_total_spent))['total'];

// Total pesanan (hanya completed)
$query_total_orders = "SELECT COUNT(*) as total FROM orders WHERE buyer_id = '$buyer_id' AND status = 'completed'";
$total_orders = mysqli_fetch_assoc(mysqli_query($conn, $query_total_orders))['total'];

// Total produk dibeli (hanya dari pesanan completed)
$query_total_items = "SELECT COALESCE(SUM(oi.quantity), 0) as total 
                      FROM order_items oi 
                      INNER JOIN orders o ON oi.order_id = o.id 
                      WHERE o.buyer_id = '$buyer_id' AND o.status = 'completed'";
$total_items = mysqli_fetch_assoc(mysqli_query($conn, $query_total_items))['total'];

// Rata-rata pembelian per bulan (6 bulan terakhir) - hanya completed
$query_avg_monthly = "SELECT 
                        AVG(monthly_total) as average
                      FROM (
                        SELECT 
                          DATE_FORMAT(created_at, '%Y-%m') as month,
                          SUM(total_price) as monthly_total
                        FROM orders
                        WHERE buyer_id = '$buyer_id' AND status = 'completed'
                        AND created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
                        GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                      ) as monthly";
$avg_monthly = mysqli_fetch_assoc(mysqli_query($conn, $query_avg_monthly))['average'];

// ================ FUNGSI STATUS BADGE ================
function getStatusBadge($status) {
    return '<span class="badge badge-success"><i class="fas fa-check-double"></i> Selesai</span>';
}

// Fungsi untuk status pembayaran
function getPaymentStatus($order) {
    if ($order['payment_proof']) {
        return '<span class="badge badge-success"><i class="fas fa-check"></i> Lunas</span>';
    }
    return '<span class="badge badge-success"><i class="fas fa-check"></i> Lunas</span>';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Pembelian Selesai - Booklyn</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background: #f5f7fa;
            display: flex;
            min-height: 100vh;
        }

        /* ================ SIDEBAR STYLING ================ */
        .sidebar {
            width: 260px;
            background: linear-gradient(180deg, #2c3e50 0%, #1a2530 100%);
            color: white;
            display: flex;
            flex-direction: column;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
            position: fixed;
            height: 100vh;
            z-index: 1000;
        }

        .logo {
            padding: 25px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            text-align: center;
        }

        .logo h2 {
            color: white;
            font-size: 1.5rem;
            margin-bottom: 5px;
            font-weight: 700;
        }

        .logo p {
            color: #b0b7c3;
            font-size: 0.85rem;
        }

        .nav-menu {
            flex: 1;
            padding: 20px 0;
        }

        .nav-item {
            display: flex;
            align-items: center;
            padding: 15px 25px;
            color: #b0b7c3;
            text-decoration: none;
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
        }

        .nav-item:hover {
            background: rgba(255, 255, 255, 0.05);
            color: white;
            border-left-color: #3498db;
        }

        .nav-item.active {
            background: rgba(52, 152, 219, 0.1);
            color: white;
            border-left-color: #3498db;
        }

        .nav-item i {
            margin-right: 12px;
            font-size: 1.2rem;
            width: 24px;
            text-align: center;
        }

        .nav-text {
            font-size: 0.95rem;
            font-weight: 500;
        }

        .nav-footer {
            padding: 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }

        .user-profile {
            display: flex;
            align-items: center;
            padding-bottom: 15px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            margin-bottom: 15px;
        }

        .avatar {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1rem;
            margin-right: 12px;
        }

        .user-details h4 {
            font-size: 0.95rem;
            margin-bottom: 3px;
            color: white;
        }

        .user-details p {
            font-size: 0.8rem;
            color: #b0b7c3;
        }

        /* ================ MAIN CONTENT ================ */
        .main-content {
            flex: 1;
            margin-left: 260px;
            min-height: 100vh;
        }

        .top-header {
            background: white;
            padding: 20px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .page-title h1 {
            color: #2c3e50;
            font-size: 1.5rem;
            font-weight: 600;
        }

        .page-title p {
            color: #64748b;
            font-size: 0.9rem;
            margin-top: 5px;
        }

        .content-area {
            padding: 30px;
        }

        /* ================ STATS CARDS ================ */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.1);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-right: 20px;
        }

        .stat-info h3 {
            font-size: 1.8rem;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .stat-info p {
            color: #64748b;
            font-size: 0.9rem;
        }

        /* ================ FILTER SECTION ================ */
        .filter-section {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            margin-bottom: 30px;
        }

        .filter-title {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
            color: #2c3e50;
        }

        .filter-title i {
            color: #667eea;
            font-size: 1.2rem;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-group label {
            font-size: 0.85rem;
            color: #64748b;
            margin-bottom: 5px;
            font-weight: 500;
        }

        .filter-group input,
        .filter-group select {
            padding: 10px 12px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            font-size: 0.9rem;
            transition: all 0.3s ease;
        }

        .filter-group input:focus,
        .filter-group select:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .filter-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
        }

        .btn-secondary {
            background: white;
            color: #64748b;
            border: 1px solid #e2e8f0;
        }

        .btn-secondary:hover {
            background: #f8fafc;
            border-color: #667eea;
            color: #667eea;
        }

        .btn-success {
            background: #10b981;
            color: white;
        }

        .btn-success:hover {
            background: #059669;
        }

        /* ================ TABLE STYLING ================ */
        .table-container {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            margin-bottom: 30px;
        }

        .table-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .table-header h3 {
            color: #2c3e50;
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .table-header h3 i {
            color: #667eea;
        }

        .search-box {
            position: relative;
            width: 300px;
        }

        .search-box input {
            width: 100%;
            padding: 10px 15px 10px 40px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            font-size: 0.9rem;
        }

        .search-box i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        table thead {
            background: #f8fafc;
        }

        table th {
            padding: 15px;
            text-align: left;
            color: #64748b;
            font-weight: 600;
            font-size: 0.9rem;
            border-bottom: 2px solid #e2e8f0;
        }

        table td {
            padding: 15px;
            border-bottom: 1px solid #e2e8f0;
            color: #475569;
            font-size: 0.9rem;
        }

        table tr:hover {
            background: #f8fafc;
        }

        /* ================ BADGES ================ */
        .badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .badge-success {
            background: #d1fae5;
            color: #065f46;
        }

        .badge-danger {
            background: #fee2e2;
            color: #991b1b;
        }

        .badge-warning {
            background: #fef3c7;
            color: #92400e;
        }

        .badge-info {
            background: #dbeafe;
            color: #1e40af;
        }

        .badge-primary {
            background: #e0f2fe;
            color: #0369a1;
        }

        .badge-secondary {
            background: #e2e8f0;
            color: #475569;
        }

        /* ================ PRODUCT LIST ================ */
        .product-list {
            max-width: 300px;
        }

        .product-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 3px 0;
            border-bottom: 1px dashed #e2e8f0;
        }

        .product-item:last-child {
            border-bottom: none;
        }

        .product-name {
            font-weight: 500;
            color: #2c3e50;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 180px;
        }

        .product-qty {
            color: #64748b;
            font-size: 0.8rem;
            background: #f1f5f9;
            padding: 2px 8px;
            border-radius: 12px;
        }

        /* ================ PAGINATION ================ */
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
            margin-top: 30px;
        }

        .page-link {
            padding: 8px 16px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            color: #64748b;
            text-decoration: none;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .page-link:hover {
            background: #f8fafc;
            border-color: #667eea;
            color: #667eea;
        }

        .page-link.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
        }

        .page-info {
            color: #64748b;
            font-size: 0.9rem;
        }

        /* ================ EMPTY STATE ================ */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #64748b;
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.5;
        }

        .empty-state h3 {
            color: #2c3e50;
            margin-bottom: 10px;
        }

        .empty-state p {
            margin-bottom: 20px;
        }

        /* ================ MODAL DETAIL ================ */
        .modal {
            display: none;
            position: fixed;
            z-index: 9999;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            overflow: auto;
        }

        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 0;
            border-radius: 16px;
            width: 90%;
            max-width: 600px;
            position: relative;
            animation: slideIn 0.3s ease;
        }

        @keyframes slideIn {
            from {
                transform: translateY(-50px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .modal-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px 25px;
            border-radius: 16px 16px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-header h3 {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0;
        }

        .close {
            color: white;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            transition: all 0.3s ease;
        }

        .close:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: rotate(90deg);
        }

        .modal-body {
            padding: 25px;
        }

        .detail-group {
            margin-bottom: 20px;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 15px;
        }

        .detail-group:last-child {
            border-bottom: none;
        }

        .detail-label {
            font-size: 0.85rem;
            color: #64748b;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .detail-value {
            font-size: 1rem;
            font-weight: 600;
            color: #2c3e50;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
        }

        /* ================ INFO PENGIRIMAN ================ */
        .shipping-info {
            background: #f8fafc;
            padding: 15px;
            border-radius: 8px;
            margin-top: 10px;
        }

        .shipping-info-item {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 8px;
            color: #475569;
        }

        .shipping-info-item i {
            width: 20px;
            color: #667eea;
        }

        /* ================ PRINT STYLES ================ */
        @media print {
            .sidebar, .top-header, .filter-section, .btn, .pagination, .table-header .btn {
                display: none !important;
            }
            
            .main-content {
                margin-left: 0;
                padding: 20px;
            }
            
            table {
                border: 1px solid #000;
            }
            
            th {
                background: #f0f0f0 !important;
                color: #000 !important;
            }
        }

        /* ================ RESPONSIVE ================ */
        @media (max-width: 1024px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .sidebar {
                width: 70px;
            }
            
            .nav-text, .logo p, .user-details, .logo h2 {
                display: none;
            }
            
            .logo {
                padding: 20px 10px;
            }
            
            .nav-item {
                justify-content: center;
                padding: 15px;
            }
            
            .nav-item i {
                margin-right: 0;
                font-size: 1.4rem;
            }
            
            .main-content {
                margin-left: 70px;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .filter-grid {
                grid-template-columns: 1fr;
            }
            
            .table-responsive {
                overflow-x: auto;
            }
            
            table {
                min-width: 800px;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="logo">
            <h2>Booklyn</h2>
            <p>Pembeli</p>
        </div>
        
        <nav class="nav-menu">
            <a href="index.php" class="nav-item">
                <i class="fas fa-home"></i>
                <span class="nav-text">Beranda</span>
            </a>
            
            <a href="produk.php" class="nav-item">
                <i class="fas fa-book"></i>
                <span class="nav-text">Produk</span>
            </a>
            
            <a href="keranjang.php" class="nav-item">
                <i class="fas fa-shopping-cart"></i>
                <span class="nav-text">Keranjang</span>
            </a>
            
            <a href="pesanan.php" class="nav-item">
                <i class="fas fa-clipboard-list"></i>
                <span class="nav-text">Pesanan Saya</span>
            </a>
            
            <a href="laporan_pembelian.php" class="nav-item active">
                <i class="fas fa-chart-bar"></i>
                <span class="nav-text">Laporan Pembelian</span>
            </a>
            
            <a href="chat.php" class="nav-item">
                <i class="fas fa-comments"></i>
                <span class="nav-text">Chat</span>
            </a>
            
            <a href="help.php" class="nav-item">
                <i class="fas fa-question-circle"></i>
                <span class="nav-text">Pusat Bantuan</span>
            </a>
        </nav>
        
        <div class="nav-footer">
            <div class="user-profile">
                <div class="avatar">
                    <?= strtoupper(substr($buyer_name, 0, 2)) ?>
                </div>
                <div class="user-details">
                    <h4><?= htmlspecialchars($buyer_name) ?></h4>
                    <p>Pembeli</p>
                </div>
            </div>
            
            <a href="../auth/logout.php" class="nav-item">
                <i class="fas fa-sign-out-alt"></i>
                <span class="nav-text">Keluar</span>
            </a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Header -->
        <div class="top-header">
            <div class="page-title">
                <h1>Laporan Pembelian Selesai</h1>
                <p>Riwayat pembelian yang sudah selesai/diterima</p>
            </div>
            
            <button class="btn btn-success" onclick="window.print()">
                <i class="fas fa-print"></i> Cetak Laporan
            </button>
        </div>

        <!-- Content Area -->
        <div class="content-area">
            <!-- Stats Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
                        <i class="fas fa-shopping-bag"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= number_format($total_orders, 0, ',', '.') ?></h3>
                        <p>Total Transaksi</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #4CAF50 0%, #2E7D32 100%);">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= number_format($total_items, 0, ',', '.') ?></h3>
                        <p>Produk Dibeli</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #FF9800 0%, #EF6C00 100%);">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div class="stat-info">
                        <h3>Rp <?= number_format($total_spent, 0, ',', '.') ?></h3>
                        <p>Total Pengeluaran</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #9C27B0 0%, #6A1B9A 100%);">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <div class="stat-info">
                        <h3>Rp <?= number_format($avg_monthly ?? 0, 0, ',', '.') ?></h3>
                        <p>Rata-rata/Bulan</p>
                    </div>
                </div>
            </div>

            <!-- Filter Section -->
            <div class="filter-section">
                <div class="filter-title">
                    <i class="fas fa-filter"></i>
                    <h3>Filter Laporan</h3>
                </div>
                
                <form method="GET" action="">
                    <div class="filter-grid">
                        <div class="filter-group">
                            <label for="date_from">Tanggal Awal</label>
                            <input type="date" name="date_from" id="date_from" value="<?= $date_from ?>">
                        </div>
                        
                        <div class="filter-group">
                            <label for="date_to">Tanggal Akhir</label>
                            <input type="date" name="date_to" id="date_to" value="<?= $date_to ?>">
                        </div>
                        
                        <div class="filter-group">
                            <label for="search">Cari Pesanan/Produk</label>
                            <input type="text" name="search" id="search" placeholder="Kode order / nama produk..." value="<?= htmlspecialchars($search) ?>">
                        </div>
                    </div>
                    
                    <div class="filter-actions">
                        <a href="laporan_pembelian.php" class="btn btn-secondary">
                            <i class="fas fa-undo"></i> Reset
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> Terapkan Filter
                        </button>
                    </div>
                </form>
            </div>

            <!-- Table Section -->
            <div class="table-container">
                <div class="table-header">
                    <h3>
                        <i class="fas fa-list"></i>
                        Riwayat Pembelian Selesai
                        <span style="font-size: 0.9rem; color: #64748b; margin-left: 10px;">
                            (<?= $total_records ?> data ditemukan)
                        </span>
                    </h3>
                    
                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" id="liveSearch" placeholder="Cari cepat...">
                    </div>
                </div>
                
                <div class="table-responsive">
                    <table id="ordersTable">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Kode Order</th>
                                <th>Penjual</th>
                                <th>Produk</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>No. Resi</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($result) > 0): ?>
                                <?php while($row = mysqli_fetch_assoc($result)): 
                                    $product_names = explode('||', $row['product_names']);
                                    $quantities = explode('||', $row['quantities']);
                                    $prices = explode('||', $row['prices']);
                                ?>
                                <tr>
                                    <td><?= date('d/m/Y', strtotime($row['tanggal'])) ?></td>
                                    <td>
                                        <strong><?= $row['order_code'] ?></strong>
                                    </td>
                                    <td>
                                        <div><?= htmlspecialchars($row['seller_name']) ?></div>
                                    </td>
                                    <td>
                                        <div class="product-list">
                                            <?php foreach($product_names as $index => $product): ?>
                                                <?php if($index < 2): ?>
                                                <div class="product-item">
                                                    <span class="product-name" title="<?= htmlspecialchars($product) ?>">
                                                        <?= htmlspecialchars(substr($product, 0, 20)) . (strlen($product) > 20 ? '...' : '') ?>
                                                    </span>
                                                    <span class="product-qty">x<?= $quantities[$index] ?></span>
                                                </div>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                            <?php if(count($product_names) > 2): ?>
                                                <div style="color: #667eea; font-size: 0.8rem; margin-top: 5px;">
                                                    +<?= count($product_names) - 2 ?> produk lainnya
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <strong>Rp <?= number_format($row['total'], 0, ',', '.') ?></strong>
                                    </td>
                                    <td><?= getStatusBadge($row['status']) ?></td>
                                    <td>
                                        <?php if ($row['tracking_number']): ?>
                                            <span class="badge badge-info">
                                                <i class="fas fa-truck"></i> <?= htmlspecialchars($row['tracking_number']) ?>
                                            </span>
                                            <?php if ($row['courier']): ?>
                                                <div><small><?= strtoupper($row['courier']) ?></small></div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="badge badge-secondary">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <button class="btn btn-secondary" style="padding: 5px 10px;" onclick="showDetail(<?= htmlspecialchars(json_encode($row)) ?>, <?= htmlspecialchars(json_encode($product_names)) ?>, <?= htmlspecialchars(json_encode($quantities)) ?>, <?= htmlspecialchars(json_encode($prices)) ?>)">
                                            <i class="fas fa-eye"></i> Detail
                                        </button>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8">
                                        <div class="empty-state">
                                            <i class="fas fa-check-circle" style="color: #10b981;"></i>
                                            <h3>Belum Ada Pembelian Selesai</h3>
                                            <p>Anda belum memiliki riwayat pembelian yang selesai.</p>
                                            <a href="produk.php" class="btn btn-primary">
                                                <i class="fas fa-shopping-cart"></i> Mulai Belanja
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if($total_pages > 1): ?>
                <div class="pagination">
                    <?php if($page > 1): ?>
                        <a href="?page=<?= $page-1 ?>&date_from=<?= $date_from ?>&date_to=<?= $date_to ?>&search=<?= $search ?>" class="page-link">
                            <i class="fas fa-chevron-left"></i> Sebelumnya
                        </a>
                    <?php endif; ?>
                    
                    <span class="page-info">
                        Halaman <?= $page ?> dari <?= $total_pages ?>
                    </span>
                    
                    <?php if($page < $total_pages): ?>
                        <a href="?page=<?= $page+1 ?>&date_from=<?= $date_from ?>&date_to=<?= $date_to ?>&search=<?= $search ?>" class="page-link">
                            Selanjutnya <i class="fas fa-chevron-right"></i>
                        </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Modal Detail -->
    <div id="detailModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>
                    <i class="fas fa-receipt"></i>
                    Detail Pesanan Selesai
                </h3>
                <span class="close">&times;</span>
            </div>
            <div class="modal-body" id="modalBody">
                <!-- Detail akan diisi oleh JavaScript -->
            </div>
        </div>
    </div>

    <script>
        // ================ MODAL DETAIL ================
        var modal = document.getElementById('detailModal');
        var span = document.getElementsByClassName('close')[0];
        
        span.onclick = function() {
            modal.style.display = 'none';
        }
        
        window.onclick = function(event) {
            if (event.target == modal) {
                modal.style.display = 'none';
            }
        }
        
        function showDetail(order, products, quantities, prices) {
            var modalBody = document.getElementById('modalBody');
            
            var productsHtml = '';
            for(var i = 0; i < products.length; i++) {
                var subtotal = quantities[i] * prices[i];
                productsHtml += `
                    <div class="detail-row">
                        <div>
                            <div style="font-weight: 500;">${products[i]}</div>
                            <div style="font-size: 0.8rem; color: #64748b;">Rp ${numberFormat(prices[i])} x ${quantities[i]}</div>
                        </div>
                        <div style="font-weight: 600;">Rp ${numberFormat(subtotal)}</div>
                    </div>
                `;
            }
            
            var shippingInfo = '';
            if (order.tracking_number) {
                shippingInfo = `
                    <div class="shipping-info">
                        <div class="shipping-info-item">
                            <i class="fas fa-truck"></i>
                            <span>Kurir: ${order.courier ? order.courier.toUpperCase() : '-'}</span>
                        </div>
                        <div class="shipping-info-item">
                            <i class="fas fa-barcode"></i>
                            <span>No. Resi: ${order.tracking_number}</span>
                        </div>
                    </div>
                `;
            }
            
            modalBody.innerHTML = `
                <div class="detail-group">
                    <div class="detail-label">
                        <i class="fas fa-hashtag"></i> Kode Order
                    </div>
                    <div class="detail-value">${order.order_code}</div>
                </div>
                
                <div class="detail-group">
                    <div class="detail-label">
                        <i class="fas fa-calendar"></i> Tanggal Pembelian
                    </div>
                    <div class="detail-value">${formatDate(order.tanggal)}</div>
                </div>
                
                <div class="detail-group">
                    <div class="detail-label">
                        <i class="fas fa-store"></i> Penjual
                    </div>
                    <div class="detail-value">${order.seller_name}</div>
                </div>
                
                <div class="detail-group">
                    <div class="detail-label">
                        <i class="fas fa-box"></i> Produk
                    </div>
                    ${productsHtml}
                </div>
                
                <div class="detail-group">
                    <div class="detail-label">
                        <i class="fas fa-map-marker-alt"></i> Alamat Pengiriman
                    </div>
                    <div class="detail-value">${order.shipping_address || '-'}</div>
                </div>
                
                ${shippingInfo}
                
                <div class="detail-group">
                    <div class="detail-label">
                        <i class="fas fa-credit-card"></i> Pembayaran
                    </div>
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span>Metode: ${order.payment_method || '-'}</span>
                        <span class="badge badge-success"><i class="fas fa-check"></i> Lunas</span>
                    </div>
                </div>
                
                <div class="detail-group">
                    <div style="display: flex; justify-content: space-between; align-items: center; font-size: 1.1rem;">
                        <span class="detail-label">Total Pembayaran</span>
                        <span style="font-weight: 700; color: #667eea;">Rp ${numberFormat(order.total)}</span>
                    </div>
                </div>
                
                <div class="detail-group">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span class="detail-label">Status</span>
                        <span class="badge badge-success"><i class="fas fa-check-double"></i> Selesai</span>
                    </div>
                </div>
            `;
            
            modal.style.display = 'block';
        }
        
        function numberFormat(number) {
            return new Intl.NumberFormat('id-ID').format(number);
        }
        
        function formatDate(dateString) {
            var date = new Date(dateString);
            return date.toLocaleDateString('id-ID', {
                day: '2-digit',
                month: 'long',
                year: 'numeric'
            });
        }
        
        // ================ LIVE SEARCH ================
        document.getElementById('liveSearch').addEventListener('keyup', function() {
            var input = this.value.toLowerCase();
            var rows = document.querySelectorAll('#ordersTable tbody tr');
            
            rows.forEach(function(row) {
                var text = row.textContent.toLowerCase();
                if(text.indexOf(input) > -1) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });
        
        // ================ VALIDASI TANGGAL ================
        var dateFrom = document.getElementById('date_from');
        var dateTo = document.getElementById('date_to');
        
        if(dateFrom && dateTo) {
            dateFrom.addEventListener('change', function() {
                dateTo.min = this.value;
            });
            
            dateTo.addEventListener('change', function() {
                dateFrom.max = this.value;
            });
        }
        
        // ================ EXPORT TO CSV ================
        function exportToCSV() {
            var rows = document.querySelectorAll('#ordersTable tr');
            var csv = [];
            
            for(var i = 0; i < rows.length; i++) {
                var row = [], cols = rows[i].querySelectorAll('td, th');
                
                for(var j = 0; j < cols.length - 1; j++) {
                    var data = cols[j].innerText.replace(/,/g, ';').replace(/\n/g, ' ');
                    row.push('"' + data + '"');
                }
                
                csv.push(row.join(','));
            }
            
            var csvContent = csv.join('\n');
            var blob = new Blob([csvContent], { type: 'text/csv' });
            var url = window.URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = 'laporan_pembelian_selesai_<?= date('Ymd') ?>.csv';
            a.click();
        }
    </script>
</body>
</html>