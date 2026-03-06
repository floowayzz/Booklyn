<?php
// booklyn/seller/reports.php
require_once '../includes/config.php';

// Cek apakah Dompdf terinstall
if (!file_exists('../vendor/autoload.php')) {
    die('Error: Dompdf belum diinstall. Jalankan "composer require dompdf/dompdf" di terminal');
}

require_once '../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// Mulai output buffering untuk mencegah headers already sent
ob_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'seller') {
    header("Location: ../auth/login.php");
    exit();
}

$seller_id = $_SESSION['user_id'];
$seller_name = $_SESSION['name'] ?? 'Penjual';

// Ambil data untuk grafik penjualan 6 bulan terakhir - HANYA status completed
$months = [];
$sales_data = [];
$monthly_labels = [];

for ($i = 5; $i >= 0; $i--) {
    $month = date('Y-m', strtotime("-$i months"));
    $month_name = date('M Y', strtotime("-$i months"));
    $months[] = $month;
    $monthly_labels[] = $month_name;
    
    // Query total penjualan per bulan - HANYA status completed
    $query_month = "SELECT COALESCE(SUM(o.total_price), 0) as total 
                    FROM orders o 
                    WHERE o.seller_id = ? 
                    AND o.status = 'completed' 
                    AND DATE_FORMAT(o.created_at, '%Y-%m') = ?";
    $stmt_month = mysqli_prepare($conn, $query_month);
    mysqli_stmt_bind_param($stmt_month, "is", $seller_id, $month);
    mysqli_stmt_execute($stmt_month);
    $result_month = mysqli_stmt_get_result($stmt_month);
    $row_month = mysqli_fetch_assoc($result_month);
    $sales_data[] = (float)$row_month['total'];
}

// Ambil data statistik - HANYA status completed
$query_total_revenue = "SELECT COALESCE(SUM(total_price), 0) as total 
                        FROM orders 
                        WHERE seller_id = ? AND status = 'completed'";
$stmt_total = mysqli_prepare($conn, $query_total_revenue);
mysqli_stmt_bind_param($stmt_total, "i", $seller_id);
mysqli_stmt_execute($stmt_total);
$result_total = mysqli_stmt_get_result($stmt_total);
$total_revenue = mysqli_fetch_assoc($result_total)['total'];

$query_total_sold = "SELECT COALESCE(SUM(oi.quantity), 0) as total 
                     FROM order_items oi 
                     INNER JOIN orders o ON oi.order_id = o.id 
                     WHERE o.seller_id = ? AND o.status = 'completed'";
$stmt_sold = mysqli_prepare($conn, $query_total_sold);
mysqli_stmt_bind_param($stmt_sold, "i", $seller_id);
mysqli_stmt_execute($stmt_sold);
$result_sold = mysqli_stmt_get_result($stmt_sold);
$total_sold = mysqli_fetch_assoc($result_sold)['total'];

$query_completed_orders = "SELECT COUNT(*) as total 
                           FROM orders 
                           WHERE seller_id = ? AND status = 'completed'";
$stmt_completed = mysqli_prepare($conn, $query_completed_orders);
mysqli_stmt_bind_param($stmt_completed, "i", $seller_id);
mysqli_stmt_execute($stmt_completed);
$result_completed = mysqli_stmt_get_result($stmt_completed);
$completed_orders = mysqli_fetch_assoc($result_completed)['total'];

// Ambil data produk terlaris - HANYA status completed
$query_top_products = "SELECT 
                        p.name,
                        SUM(oi.quantity) as total_terjual,
                        SUM(oi.price * oi.quantity) as total_pendapatan
                       FROM order_items oi
                       INNER JOIN orders o ON oi.order_id = o.id
                       INNER JOIN products p ON oi.product_id = p.id
                       WHERE o.seller_id = ? AND o.status = 'completed'
                       GROUP BY oi.product_id
                       ORDER BY total_terjual DESC
                       LIMIT 5";
$stmt_top = mysqli_prepare($conn, $query_top_products);
mysqli_stmt_bind_param($stmt_top, "i", $seller_id);
mysqli_stmt_execute($stmt_top);
$result_top = mysqli_stmt_get_result($stmt_top);
$top_products = [];
while ($row = mysqli_fetch_assoc($result_top)) {
    $top_products[] = $row;
}

// Ambil data rincian transaksi - HANYA status completed
$query_reports = "SELECT 
                    o.created_at as date,
                    p.name as product_name,
                    oi.quantity,
                    oi.price * oi.quantity as total,
                    o.status,
                    o.order_code
                  FROM orders o
                  INNER JOIN order_items oi ON o.id = oi.order_id
                  INNER JOIN products p ON oi.product_id = p.id
                  WHERE o.seller_id = ? AND o.status = 'completed'
                  ORDER BY o.created_at DESC
                  LIMIT 50";

$stmt_reports = mysqli_prepare($conn, $query_reports);
mysqli_stmt_bind_param($stmt_reports, "i", $seller_id);
mysqli_stmt_execute($stmt_reports);
$result_reports = mysqli_stmt_get_result($stmt_reports);

$report_items = [];
while ($row = mysqli_fetch_assoc($result_reports)) {
    $report_items[] = [
        'date' => $row['date'],
        'product' => $row['product_name'],
        'qty' => $row['quantity'],
        'total' => $row['total'],
        'status' => 'Selesai',
        'status_ori' => $row['status'],
        'order_code' => $row['order_code']
    ];
}

/**
 * FUNGSI GENERATE CHART DENGAN PERBAIKAN DEPRECATED ERROR
 * Menggunakan intval() atau round() untuk konversi float ke integer
 */

function generateChartImage($labels, $data) {
    // Cek apakah GD Library tersedia
    if (!extension_loaded('gd')) {
        return generateTextFallbackImage('GD Library tidak tersedia');
    }
    
    // Ukuran gambar
    $width = 800;
    $height = 400;
    
    // Buat gambar
    $image = imagecreatetruecolor($width, $height);
    if (!$image) {
        return generateTextFallbackImage('Gagal membuat gambar');
    }
    
    // Aktifkan anti-aliasing
    imageantialias($image, true);
    
    // Warna-warna - gunakan intval untuk memastikan integer
    $white = imagecolorallocate($image, 255, 255, 255);
    $black = imagecolorallocate($image, 0, 0, 0);
    $gray = imagecolorallocate($image, 200, 200, 200);
    $dark_gray = imagecolorallocate($image, 100, 100, 100);
    $blue = imagecolorallocate($image, 94, 92, 230);
    $light_blue = imagecolorallocate($image, 224, 224, 255);
    $red = imagecolorallocate($image, 220, 53, 69);
    
    // Fill background
    imagefilledrectangle($image, 0, 0, $width, $height, $white);
    
    // Margin - gunakan intval untuk memastikan integer
    $left_margin = 80;
    $right_margin = 50;
    $top_margin = 60;
    $bottom_margin = 80;
    $graph_width = $width - $left_margin - $right_margin;
    $graph_height = $height - $top_margin - $bottom_margin;
    
    // Hitung max value
    $max_value = !empty($data) ? max($data) : 1;
    if ($max_value == 0) $max_value = 1;
    
    // Gambar grid horizontal
    $vertical_lines = 5;
    for ($i = 0; $i <= $vertical_lines; $i++) {
        // Hitung posisi Y - gunakan intval() untuk konversi float ke integer
        $y_position = $top_margin + (int)(($graph_height / $vertical_lines) * $i);
        imageline($image, $left_margin, $y_position, $width - $right_margin, $y_position, $gray);
        
        // Label nilai
        $value = $max_value - ($max_value / $vertical_lines) * $i;
        $label = 'Rp ' . number_format($value, 0, ',', '.');
        
        // Gunakan imagestring - posisi Y harus integer
        imagestring($image, 2, 10, $y_position - 8, $label, $dark_gray);
    }
    
    // Gambar sumbu X dan Y
    imageline($image, $left_margin, $top_margin, $left_margin, $height - $bottom_margin, $black);
    imageline($image, $left_margin, $height - $bottom_margin, $width - $right_margin, $height - $bottom_margin, $black);
    
    // Gambar data
    $count = count($data);
    if ($count > 0) {
        $bar_width = $graph_width / $count;
        $bar_spacing = $bar_width * 0.2;
        $bar_actual_width = $bar_width - $bar_spacing;
        
        for ($i = 0; $i < $count; $i++) {
            // Hitung posisi - gunakan intval() untuk semua koordinat
            $x_start = $left_margin + (int)(($i * $bar_width) + ($bar_spacing / 2));
            $bar_height = ($data[$i] / $max_value) * $graph_height;
            $y_start = $height - $bottom_margin - (int)$bar_height;
            $x_end = $x_start + (int)$bar_actual_width;
            $y_end = $height - $bottom_margin;
            
            // Gambar batang
            imagefilledrectangle($image, $x_start, $y_start, $x_end, $y_end, $light_blue);
            imagerectangle($image, $x_start, $y_start, $x_end, $y_end, $blue);
            
            // Gambar nilai di atas batang
            if ($data[$i] > 0) {
                $value_label = number_format($data[$i], 0, ',', '.');
                imagestring($image, 1, $x_start + 5, $y_start - 15, $value_label, $blue);
            }
            
            // Gambar label bulan
            $label = $labels[$i] ?? '';
            if (strlen($label) > 10) {
                $label = substr($label, 0, 8) . '...';
            }
            imagestring($image, 2, $x_start, $height - $bottom_margin + 10, $label, $black);
            
            // Gambar garis bantu vertikal
            $mid_x = $x_start + (int)($bar_actual_width / 2);
            imageline($image, $mid_x, $height - $bottom_margin, $mid_x, $height - $bottom_margin + 5, $gray);
        }
    } else {
        // Tidak ada data
        $text_x = (int)($width/2 - 100);
        $text_y = (int)($height/2);
        imagestring($image, 3, $text_x, $text_y, "Tidak ada data penjualan", $red);
    }
    
    // Judul grafik
    $title = "Grafik Penjualan 6 Bulan Terakhir";
    $title_x = (int)(($width - strlen($title) * imagefontwidth(3)) / 2);
    imagestring($image, 3, $title_x, 20, $title, $blue);
    
    // Simpan ke temporary file
    $temp_file = tempnam(sys_get_temp_dir(), 'chart_') . '.png';
    imagepng($image, $temp_file);
    imagedestroy($image);
    
    return $temp_file;
}

// Fungsi fallback jika GD tidak tersedia
function generateTextFallbackImage($message) {
    $width = 800;
    $height = 400;
    $image = imagecreatetruecolor($width, $height);
    
    if (!$image) {
        return null;
    }
    
    $white = imagecolorallocate($image, 255, 255, 255);
    $black = imagecolorallocate($image, 0, 0, 0);
    $red = imagecolorallocate($image, 255, 0, 0);
    
    imagefilledrectangle($image, 0, 0, $width, $height, $white);
    
    $text_x = (int)($width/2 - 200);
    $text_y = (int)($height/2 - 20);
    imagestring($image, 5, $text_x, $text_y, $message, $red);
    
    $text2_x = (int)($width/2 - 150);
    $text2_y = (int)($height/2 + 20);
    imagestring($image, 3, $text2_x, $text2_y, "Data tetap tersedia di tabel", $black);
    
    $temp_file = tempnam(sys_get_temp_dir(), 'chart_') . '.png';
    imagepng($image, $temp_file);
    imagedestroy($image);
    
    return $temp_file;
}

// Fungsi untuk generate PDF
if (isset($_GET['export']) && $_GET['export'] == 'pdf') {
    // Bersihkan semua output buffer sebelum generate PDF
    while (ob_get_level()) {
        ob_end_clean();
    }
    
    // Set timezone
    date_default_timezone_set('Asia/Jakarta');
    
    // Generate chart image
    $chart_file = generateChartImage($monthly_labels, $sales_data);
    $chart_base64 = '';
    
    if ($chart_file && file_exists($chart_file)) {
        $chart_data = file_get_contents($chart_file);
        $chart_base64 = base64_encode($chart_data);
        // Hapus file temporary setelah dibaca
        unlink($chart_file);
    }
    
    // Buat konten HTML untuk PDF
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
        <title>Laporan Penjualan - Booklyn</title>
        <style>
            body { font-family: "DejaVu Sans", "Arial", sans-serif; font-size: 11px; margin: 20px; }
            .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #5e5ce6; padding-bottom: 20px; }
            .header h1 { color: #5e5ce6; margin: 0; font-size: 28px; }
            .header h2 { margin: 5px 0; font-size: 18px; }
            .header p { color: #666; margin: 5px 0 0; }
            .info-toko { margin-bottom: 25px; padding: 15px; background: #f5f5f5; border-radius: 5px; }
            .periode { text-align: right; margin-bottom: 20px; font-size: 10px; color: #666; }
            table { width: 100%; border-collapse: collapse; margin-bottom: 25px; font-size: 10px; }
            th { background: #5e5ce6; color: white; padding: 8px; text-align: left; }
            td { padding: 6px 8px; border-bottom: 1px solid #ddd; }
            .stat-card { width: 30%; float: left; margin: 0 1.5% 20px; padding: 15px; background: #f8f9fa; border-radius: 5px; text-align: center; box-sizing: border-box; }
            .stat-card h3 { margin: 0 0 8px; color: #666; font-size: 11px; }
            .stat-card .value { font-size: 16px; font-weight: bold; color: #5e5ce6; }
            .footer { position: fixed; bottom: 0; width: 100%; text-align: center; color: #999; font-size: 9px; padding: 10px 0; border-top: 1px solid #eee; }
            .badge { display: inline-block; padding: 3px 6px; border-radius: 3px; font-size: 9px; font-weight: bold; }
            .badge-success { background: #d4edda; color: #155724; }
            .summary { margin: 25px 0; clear: both; }
            .text-right { text-align: right; }
            .chart-container { text-align: center; margin: 25px 0; padding: 15px; background: #fff; border: 1px solid #eee; }
            .chart-image { max-width: 100%; height: auto; }
            .clearfix:after { content: ""; display: table; clear: both; }
        </style>
    </head>
    <body>
        <div class="header">
            <h1>BOOKLYN</h1>
            <h2>Laporan Penjualan (Selesai)</h2>
            <p>' . htmlspecialchars($seller_name) . '</p>
        </div>
        
        <div class="periode">
            Dicetak pada: ' . date('d M Y H:i:s') . '
        </div>
        
        <div class="clearfix">
            <div class="stat-card">
                <h3>Total Pendapatan</h3>
                <div class="value">Rp ' . number_format($total_revenue, 0, ',', '.') . '</div>
            </div>
            <div class="stat-card">
                <h3>Produk Terjual</h3>
                <div class="value">' . $total_sold . ' Item</div>
            </div>
            <div class="stat-card">
                <h3>Pesanan Selesai</h3>
                <div class="value">' . $completed_orders . '</div>
            </div>
        </div>';
    
    // Chart section
    $html .= '<div class="summary">
            <h3 style="margin-bottom: 15px;">Grafik Penjualan 6 Bulan Terakhir</h3>';
    
    if ($chart_base64) {
        $html .= '<div class="chart-container">
                <img src="data:image/png;base64,' . $chart_base64 . '" class="chart-image" style="width:100%;">
            </div>';
    } else {
        $html .= '<div class="chart-container">
                <p style="color: #999;">Grafik tidak dapat digenerate. Berikut data penjualan:</p>
                <table style="width: 50%; margin: 0 auto;">
                    <tr><th>Bulan</th><th>Pendapatan</th></tr>';
        foreach ($monthly_labels as $index => $label) {
            $html .= '<tr><td>' . $label . '</td><td>Rp ' . number_format($sales_data[$index], 0, ',', '.') . '</td></tr>';
        }
        $html .= '</table></div>';
    }
    
    $html .= '</div>';
    
    // Top Products
    if (!empty($top_products)) {
        $html .= '<div class="summary">
            <h3 style="margin-bottom: 15px;">Produk Terlaris</h3>
            <table>
                <thead>
                    <tr>
                        <th>Nama Produk</th>
                        <th>Jumlah Terjual</th>
                        <th class="text-right">Total Pendapatan</th>
                    </tr>
                </thead>
                <tbody>';
        
        foreach ($top_products as $product) {
            $html .= '<tr>
                        <td>' . htmlspecialchars($product['name']) . '</td>
                        <td>' . $product['total_terjual'] . ' item</td>
                        <td class="text-right">Rp ' . number_format($product['total_pendapatan'], 0, ',', '.') . '</td>
                    </tr>';
        }
        
        $html .= '  </tbody>
            </table>
        </div>';
    }
    
    // Detail Transaksi
    $html .= '<div class="summary">
            <h3 style="margin-bottom: 15px;">Detail Transaksi (Selesai)</h3>
            <table>
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Kode Order</th>
                        <th>Produk</th>
                        <th>Qty</th>
                        <th class="text-right">Total</th>
                    </tr>
                </thead>
                <tbody>';
    
    if (empty($report_items)) {
        $html .= '<tr><td colspan="5" style="text-align: center; padding: 30px;">Belum ada data transaksi selesai</td></tr>';
    } else {
        $display_items = array_slice($report_items, 0, 20); // Batasi 20 transaksi untuk PDF
        foreach ($display_items as $item) {
            $html .= '<tr>
                        <td>' . date('d/m/Y', strtotime($item['date'])) . '</td>
                        <td>' . htmlspecialchars($item['order_code']) . '</td>
                        <td>' . htmlspecialchars($item['product']) . '</td>
                        <td>' . $item['qty'] . '</td>
                        <td class="text-right">Rp ' . number_format($item['total'], 0, ',', '.') . '</td>
                    </tr>';
        }
    }
    
    $html .= '      </tbody>
            </table>
        </div>
        
        <div class="footer">
            <p>© ' . date('Y') . ' Booklyn - Laporan ini digenerate secara otomatis (Hanya data status Selesai)</p>
        </div>
    </body>
    </html>';
    
    // Konfigurasi Dompdf
    try {
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('chroot', realpath('../'));
        
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        
        // Output PDF ke browser untuk didownload
        $dompdf->stream("laporan_penjualan_" . date('Ymd_His') . ".pdf", array(
            "Attachment" => true,
            "compress" => 1
        ));
        exit();
        
    } catch (Exception $e) {
        // Jika error, tampilkan dengan format HTML
        echo "<h3>Error generating PDF:</h3>";
        echo "<p>" . $e->getMessage() . "</p>";
        echo "<p><a href='reports.php'>Kembali ke halaman laporan</a></p>";
        exit();
    }
}

// Jika bukan export PDF, tampilkan halaman HTML
// Hapus output buffer yang sudah ada
ob_end_clean();

// Mulai output buffer baru untuk halaman HTML
ob_start();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Penjualan - Booklyn (Selesai)</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root { 
            --sidebar-bg: #161d31; 
            --sidebar-active: #5e5ce6; 
            --sidebar-hover: rgba(255, 255, 255, 0.05);
            --bg-body: #f4f7fe; 
            --text-muted: #8e9aaf;
            --border-color: #edf2f7;
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        body { background: var(--bg-body); display: flex; min-height: 100vh; }

        /* SIDEBAR STYLING */
        .sidebar { 
            width: 280px; background: var(--sidebar-bg); color: white; 
            position: fixed; height: 100vh; padding: 30px 20px;
            display: flex; flex-direction: column; z-index: 1000;
        }
        .brand-logo { font-size: 26px; font-weight: 800; text-align: center; margin-bottom: 35px; letter-spacing: 1.5px; }
        .user-profile { background: rgba(255, 255, 255, 0.05); padding: 15px; border-radius: 16px; display: flex; align-items: center; gap: 15px; margin-bottom: 35px; }
        .avatar-circle { width: 42px; height: 42px; background: #5e5ce6; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: bold; }
        .nav-item { display: flex; align-items: center; gap: 12px; padding: 12px 18px; color: #b4bdc6; text-decoration: none; border-radius: 12px; margin-bottom: 6px; font-size: 14px; transition: 0.3s; }
        .nav-item:hover { background: var(--sidebar-hover); color: white; }
        .nav-item.active { background: var(--sidebar-active); color: white; box-shadow: 0 4px 15px rgba(94, 92, 230, 0.4); }

        /* CONTENT STYLING */
        .main-content { flex: 1; margin-left: 280px; padding: 40px; }
        .header-section { margin-bottom: 30px; display: flex; justify-content: space-between; align-items: center; }
        
        /* CARDS STATS */
        .stats-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: white; padding: 25px; border-radius: 16px; border: 1px solid var(--border-color); }
        .stat-card h3 { font-size: 14px; color: var(--text-muted); margin-bottom: 10px; }
        .stat-card .value { font-size: 24px; font-weight: 700; color: #1e293b; }

        /* CHART & TABLE SECTION */
        .report-container { background: white; padding: 30px; border-radius: 16px; border: 1px solid var(--border-color); margin-bottom: 30px; }
        .chart-wrapper { height: 350px; margin-top: 20px; }

        /* TABLE STYLING */
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        table th { text-align: left; padding: 15px; background: #f8fafc; color: #64748b; font-size: 13px; font-weight: 600; text-transform: uppercase; }
        table td { padding: 15px; border-bottom: 1px solid var(--border-color); font-size: 14px; color: #1e293b; }
        .badge { padding: 5px 12px; border-radius: 20px; font-size: 11px; font-weight: 600; }
        .badge-success { background: #dcfce7; color: #166534; }

        .btn-pdf { 
            background: #dc3545; 
            color: white; 
            border: none; 
            padding: 10px 20px; 
            border-radius: 10px; 
            cursor: pointer; 
            font-weight: 600; 
            font-size: 14px; 
            text-decoration: none; 
            display: inline-block;
            transition: 0.3s;
        }
        .btn-pdf:hover { background: #c82333; }

        .date-info { font-size: 14px; color: var(--text-muted); margin-top: 10px; }
        
        .top-products { 
            display: grid; 
            grid-template-columns: repeat(5, 1fr); 
            gap: 15px; 
            margin-top: 20px; 
        }
        .product-card { 
            background: #f8fafc; 
            padding: 15px; 
            border-radius: 12px; 
            text-align: center; 
        }
        .product-name { font-weight: 600; margin-bottom: 5px; }
        .product-sold { color: var(--text-muted); font-size: 13px; }
        
        .error-message {
            background: #f8d7da;
            color: #721c24;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #f5c6cb;
        }
        
        .info-message {
            background: #d1ecf1;
            color: #0c5460;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #bee5eb;
        }
    </style>
</head>
<body>

    <div class="sidebar">
        <div class="brand-logo">BOOKLYN</div>
        <div class="user-profile">
            <div class="avatar-circle"><?= strtoupper(substr($seller_name, 0, 1)) ?></div>
            <div class="user-info">
                <span style="display:block; font-weight:600; font-size:15px;"><?= htmlspecialchars($seller_name) ?></span>
                <span style="font-size:12px; color:var(--text-muted);">Penjual</span>
            </div>
        </div>
        <nav class="nav-menu">
            <a href="index.php" class="nav-item">
                <span class="icon">📊</span><span>Dashboard</span>
            </a>
            <a href="products.php" class="nav-item">
                <span class="icon">📚</span><span>Produk Saya</span>
            </a>
            <a href="orders.php" class="nav-item">
                <span class="icon">📦</span><span>Pesanan</span>
            </a>
            <a href="reports.php" class="nav-item active">
                <span class="icon">📈</span><span>Laporan</span>
            </a>
            <a href="chat.php" class="nav-item">
                <span>💬</span>
                <span>Chat</span>
            </a>
            <a href="help.php" class="nav-item">
                <span>❓</span>
                <span>Bantuan</span>
            </a>
            <a href="../auth/logout.php" class="nav-item" style="margin-top: 40px; color: #ff7675;">
                <span>🚪</span>
                <span>Keluar</span>
            </a>
        </nav>
    </div>

    <div class="main-content">
        <div class="header-section">
            <div>
                <h1>Laporan Penjualan</h1>
                <p style="color: var(--text-muted);">Menampilkan data dengan status <strong>SELESAI</strong> (completed)</p>
            </div>
            <a href="?export=pdf" class="btn-pdf" onclick="return confirm('Download laporan PDF?')">
                📄 Download PDF
            </a>
        </div>

        <?php if (!extension_loaded('gd')): ?>
        <div class="error-message">
            <strong>⚠️ Peringatan:</strong> Ekstensi GD PHP tidak terinstall. Grafik pada PDF akan ditampilkan dalam bentuk tabel.
            Untuk grafik yang lebih baik, install ekstensi GD di php.ini.
        </div>
        <?php endif; ?>

        <?php if (empty($report_items)): ?>
        <div class="info-message">
            <strong>ℹ️ Informasi:</strong> Belum ada transaksi dengan status SELESAI. Data laporan akan muncul setelah ada pesanan yang selesai.
        </div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card">
                <h3>Total Pendapatan</h3>
                <div class="value">Rp <?= number_format($total_revenue, 0, ',', '.') ?></div>
                <small style="color: var(--text-muted);">Dari pesanan selesai</small>
            </div>
            <div class="stat-card">
                <h3>Produk Terjual</h3>
                <div class="value"><?= $total_sold ?> Item</div>
                <small style="color: var(--text-muted);">Total unit terjual (selesai)</small>
            </div>
            <div class="stat-card">
                <h3>Pesanan Selesai</h3>
                <div class="value"><?= $completed_orders ?></div>
                <small style="color: var(--text-muted);">Transaksi berhasil</small>
            </div>
        </div>

        <?php if (!empty($top_products)): ?>
        <div class="report-container">
            <h2 style="font-size: 18px;">Produk Terlaris (Selesai)</h2>
            <div class="top-products">
                <?php foreach ($top_products as $product): ?>
                <div class="product-card">
                    <div class="product-name"><?= htmlspecialchars($product['name']) ?></div>
                    <div class="product-sold"><?= $product['total_terjual'] ?> terjual</div>
                    <div style="font-size: 12px; color: #5e5ce6; margin-top: 5px;">
                        Rp <?= number_format($product['total_pendapatan'], 0, ',', '.') ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="report-container">
            <h2 style="font-size: 18px;">Grafik Penjualan 6 Bulan Terakhir (Selesai)</h2>
            <div class="date-info">
                *Data dari <?= $monthly_labels[0] ?> - <?= $monthly_labels[5] ?> (hanya status selesai)
            </div>
            <div class="chart-wrapper">
                <canvas id="salesChart"></canvas>
            </div>
        </div>

        <div class="report-container">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h2 style="font-size: 18px;">Rincian Transaksi (Selesai)</h2>
                <span class="badge badge-success">Selesai</span>
            </div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Kode Order</th>
                            <th>Nama Produk</th>
                            <th>Qty</th>
                            <th>Total Harga</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($report_items)): ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 40px; color: var(--text-muted);">
                                Belum ada data transaksi dengan status SELESAI
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach($report_items as $item): ?>
                            <tr>
                                <td><?= date('d/m/Y H:i', strtotime($item['date'])) ?></td>
                                <td><small><?= $item['order_code'] ?></small></td>
                                <td><b><?= htmlspecialchars($item['product']) ?></b></td>
                                <td><?= $item['qty'] ?></td>
                                <td>Rp <?= number_format($item['total'], 0, ',', '.') ?></td>
                                <td>
                                    <span class="badge badge-success">
                                        <?= $item['status'] ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        // Setup Chart.js dengan data real
        const ctx = document.getElementById('salesChart').getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?= json_encode($monthly_labels) ?>,
                datasets: [{
                    label: 'Pendapatan (Rp) - Selesai',
                    data: <?= json_encode($sales_data) ?>,
                    borderColor: '#5e5ce6',
                    backgroundColor: 'rgba(94, 92, 230, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4,
                    pointRadius: 5,
                    pointBackgroundColor: '#5e5ce6'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return 'Rp ' + context.parsed.y.toLocaleString('id-ID');
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { borderDash: [5, 5] },
                        ticks: {
                            callback: function(value) {
                                return 'Rp ' + value.toLocaleString('id-ID');
                            }
                        }
                    },
                    x: { grid: { display: false } }
                }
            }
        });
    </script>
</body>
</html>
<?php 
// Flush output buffer
ob_end_flush();
?>