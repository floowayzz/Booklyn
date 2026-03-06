<?php
// booklyn/seller/products.php
require_once '../includes/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'seller') {
    header("Location: ../auth/login.php");
    exit();
}

$seller_id = $_SESSION['user_id'];

// --- CEK DEPENDENSI KATEGORI (untuk validasi hapus) ---
function checkCategoryDependencies($conn, $category_id, $exclude_product_id = null) {
    $query = "SELECT COUNT(*) as total FROM products WHERE category_id = $category_id";
    if ($exclude_product_id) {
        $query .= " AND id != $exclude_product_id";
    }
    $result = mysqli_query($conn, $query);
    $row = mysqli_fetch_assoc($result);
    return $row['total'] > 0;
}

// --- AMBIL DATA KATEGORI ---
$categories_query = mysqli_query($conn, "SELECT * FROM categories ORDER BY name");

// --- LOGIKA TAMBAH PRODUK (AJAX) ---
if (isset($_POST['action']) && $_POST['action'] == 'tambah_produk') {
    header('Content-Type: application/json');
    
    error_reporting(E_ALL);
    ini_set('display_errors', 0);
    
    error_log("=== PRODUCT ADD REQUEST ===");
    error_log("POST Data: " . print_r($_POST, true));
    error_log("FILES Data: " . print_r($_FILES, true));
    
    // Validasi input
    if (empty($_POST['name']) || empty($_POST['price']) || empty($_POST['stock']) || empty($_POST['category_id'])) {
        echo json_encode(['status' => 'error', 'message' => 'Semua field wajib diisi!']);
        exit();
    }
    
    // Escape input
    $name = mysqli_real_escape_string($conn, trim($_POST['name']));
    $price = floatval($_POST['price']);
    $stock = intval($_POST['stock']);
    $category_id = intval($_POST['category_id']);
    $description = mysqli_real_escape_string($conn, trim($_POST['description'] ?? ''));
    
    // Validasi file upload
    if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        $upload_errors = [
            UPLOAD_ERR_INI_SIZE => 'File terlalu besar (melebihi upload_max_filesize di php.ini)',
            UPLOAD_ERR_FORM_SIZE => 'File terlalu besar (melebihi MAX_FILE_SIZE di form)',
            UPLOAD_ERR_PARTIAL => 'File hanya terupload sebagian',
            UPLOAD_ERR_NO_FILE => 'Tidak ada file yang diupload',
            UPLOAD_ERR_NO_TMP_DIR => 'Folder temporary tidak ditemukan',
            UPLOAD_ERR_CANT_WRITE => 'Gagal menulis file ke disk',
            UPLOAD_ERR_EXTENSION => 'Upload dihentikan oleh ekstensi PHP'
        ];
        
        $error_msg = $upload_errors[$_FILES['image']['error']] ?? 'Error upload tidak diketahui';
        error_log("Upload error: " . $error_msg);
        echo json_encode(['status' => 'error', 'message' => 'Error upload: ' . $error_msg]);
        exit();
    }
    
    // Validasi tipe file
    $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
    $file_type = mime_content_type($_FILES['image']['tmp_name']);
    
    if (!in_array($file_type, $allowed_types)) {
        error_log("Invalid file type: " . $file_type);
        echo json_encode(['status' => 'error', 'message' => 'Hanya file gambar (JPG, PNG, GIF, WebP) yang diperbolehkan']);
        exit();
    }
    
    // Konfigurasi upload folder
    $base_dir = dirname(__FILE__, 2);
    $upload_dir = $base_dir . '/uploads/';
    
    if (!file_exists($upload_dir)) {
        error_log("Upload folder doesn't exist. Creating: " . $upload_dir);
        if (!mkdir($upload_dir, 0755, true)) {
            error_log("Failed to create upload directory");
            echo json_encode(['status' => 'error', 'message' => 'Gagal membuat folder uploads.']);
            exit();
        }
    }
    
    if (!is_writable($upload_dir)) {
        error_log("Upload folder not writable: " . $upload_dir);
        echo json_encode(['status' => 'error', 'message' => 'Folder uploads tidak memiliki izin tulis.']);
        exit();
    }
    
    // Generate nama file
    $file_extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
    $safe_name = preg_replace('/[^a-zA-Z0-9_-]/', '_', basename($_FILES['image']['name'], '.' . $file_extension));
    $image_name = time() . '_' . $safe_name . '.' . strtolower($file_extension);
    $target_path = $upload_dir . $image_name;
    
    error_log("Upload target: " . $target_path);
    
    if (move_uploaded_file($_FILES['image']['tmp_name'], $target_path)) {
        error_log("File successfully uploaded to: " . $target_path);
        chmod($target_path, 0644);
        
        $cost = $price;
        
        $sql = "INSERT INTO products (seller_id, category_id, name, description, stock, price, cost, image_url, created_at, updated_at) 
                VALUES ('$seller_id', '$category_id', '$name', '$description', '$stock', '$price', '$cost', '$image_name', NOW(), NOW())";
        
        error_log("SQL Query: " . $sql);
        
        if (mysqli_query($conn, $sql)) {
            $product_id = mysqli_insert_id($conn);
            error_log("Product inserted successfully. ID: " . $product_id);
            
            echo json_encode([
                'status' => 'success', 
                'message' => 'Produk berhasil ditambahkan!', 
                'product_id' => $product_id
            ]);
        } else {
            $db_error = mysqli_error($conn);
            error_log("Database error: " . $db_error);
            
            if (file_exists($target_path)) {
                unlink($target_path);
            }
            
            echo json_encode(['status' => 'error', 'message' => 'Database Error: ' . $db_error]);
        }
    } else {
        error_log("move_uploaded_file failed. PHP Error: " . print_r(error_get_last(), true));
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan file. Cek permission folder uploads.']);
    }
    exit(); 
}

// --- LOGIKA EDIT PRODUK (AJAX) ---
if (isset($_POST['action']) && $_POST['action'] == 'edit_produk') {
    header('Content-Type: application/json');
    
    error_log("=== PRODUCT EDIT REQUEST ===");
    error_log("POST Data: " . print_r($_POST, true));
    error_log("FILES Data: " . print_r($_FILES, true));
    
    // Validasi input
    if (empty($_POST['id']) || empty($_POST['name']) || empty($_POST['price']) || empty($_POST['stock']) || empty($_POST['category_id'])) {
        echo json_encode(['status' => 'error', 'message' => 'Semua field wajib diisi!']);
        exit();
    }
    
    $product_id = intval($_POST['id']);
    $name = mysqli_real_escape_string($conn, trim($_POST['name']));
    $price = floatval($_POST['price']);
    $stock = intval($_POST['stock']);
    $category_id = intval($_POST['category_id']);
    $description = mysqli_real_escape_string($conn, trim($_POST['description'] ?? ''));
    
    // Cek kepemilikan produk
    $check_query = "SELECT id, image_url FROM products WHERE id = $product_id AND seller_id = $seller_id";
    $check_result = mysqli_query($conn, $check_query);
    
    if (mysqli_num_rows($check_result) == 0) {
        echo json_encode(['status' => 'error', 'message' => 'Produk tidak ditemukan atau Anda tidak memiliki akses']);
        exit();
    }
    
    $product_data = mysqli_fetch_assoc($check_result);
    $current_image = $product_data['image_url'];
    $new_image = $current_image; // Default tetap gambar lama
    
    // Proses upload gambar baru jika ada
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        // Validasi tipe file
        $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
        $file_type = mime_content_type($_FILES['image']['tmp_name']);
        
        if (!in_array($file_type, $allowed_types)) {
            echo json_encode(['status' => 'error', 'message' => 'Hanya file gambar (JPG, PNG, GIF, WebP) yang diperbolehkan']);
            exit();
        }
        
        // Upload folder
        $base_dir = dirname(__FILE__, 2);
        $upload_dir = $base_dir . '/uploads/';
        
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        // Generate nama file
        $file_extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
        $safe_name = preg_replace('/[^a-zA-Z0-9_-]/', '_', basename($_FILES['image']['name'], '.' . $file_extension));
        $image_name = time() . '_' . $safe_name . '.' . strtolower($file_extension);
        $target_path = $upload_dir . $image_name;
        
        if (move_uploaded_file($_FILES['image']['tmp_name'], $target_path)) {
            chmod($target_path, 0644);
            $new_image = $image_name;
            
            // Hapus gambar lama jika ada
            if ($current_image && file_exists($upload_dir . $current_image)) {
                unlink($upload_dir . $current_image);
            }
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Gagal mengupload gambar baru']);
            exit();
        }
    }
    
    // Update database
    $cost = $price;
    $sql = "UPDATE products SET 
            name = '$name',
            description = '$description',
            price = '$price',
            cost = '$cost',
            stock = '$stock',
            category_id = '$category_id',
            image_url = '$new_image',
            updated_at = NOW()
            WHERE id = $product_id AND seller_id = $seller_id";
    
    error_log("Update SQL: " . $sql);
    
    if (mysqli_query($conn, $sql)) {
        echo json_encode(['status' => 'success', 'message' => 'Produk berhasil diperbarui!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database Error: ' . mysqli_error($conn)]);
    }
    exit();
}

// --- LOGIKA DELETE PRODUK (AJAX) DENGAN VALIDASI ---
if (isset($_POST['action']) && $_POST['action'] == 'delete_product') {
    header('Content-Type: application/json');
    
    if (!isset($_POST['id']) || empty($_POST['id'])) {
        echo json_encode(['status' => 'error', 'message' => 'ID produk tidak valid']);
        exit();
    }
    
    $product_id = intval($_POST['id']);
    
    // Ambil info produk dan cek kepemilikan
    $query = "SELECT p.*, c.name as category_name 
              FROM products p 
              LEFT JOIN categories c ON p.category_id = c.id 
              WHERE p.id = $product_id AND p.seller_id = $seller_id";
    $result = mysqli_query($conn, $query);
    
    if (mysqli_num_rows($result) > 0) {
        $row = mysqli_fetch_assoc($result);
        
        // Validasi: Cek apakah kategori masih digunakan oleh produk LAIN
        $category_id = $row['category_id'];
        $check_category = mysqli_query($conn, "SELECT COUNT(*) as total FROM products WHERE category_id = $category_id AND id != $product_id");
        $cat_count = mysqli_fetch_assoc($check_category);
        
        // Jika kategori masih digunakan oleh produk lain, TIDAK BISA DIHAPUS
        if ($cat_count['total'] > 0) {
            echo json_encode([
                'status' => 'error', 
                'message' => 'Produk tidak dapat dihapus karena kategori "' . $row['category_name'] . '" masih digunakan oleh produk lain. Hapus produk lain yang menggunakan kategori ini terlebih dahulu.'
            ]);
            exit();
        }
        
        // Hapus dari database
        $delete_query = "DELETE FROM products WHERE id = $product_id AND seller_id = $seller_id";
        
        if (mysqli_query($conn, $delete_query)) {
            // Hapus file gambar jika ada
            if ($row['image_url']) {
                $base_dir = dirname(__FILE__, 2);
                $image_path = $base_dir . '/uploads/' . $row['image_url'];
                if (file_exists($image_path)) {
                    unlink($image_path);
                }
            }
            
            echo json_encode(['status' => 'success', 'message' => 'Produk berhasil dihapus']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus: ' . mysqli_error($conn)]);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Produk tidak ditemukan atau tidak memiliki akses']);
    }
    exit();
}

// --- AMBIL DATA PRODUK UNTUK EDIT (AJAX) ---
if (isset($_GET['action']) && $_GET['action'] == 'get_product') {
    header('Content-Type: application/json');
    
    if (!isset($_GET['id']) || empty($_GET['id'])) {
        echo json_encode(['status' => 'error', 'message' => 'ID produk tidak valid']);
        exit();
    }
    
    $product_id = intval($_GET['id']);
    
    $query = "SELECT p.*, c.name as category_name 
              FROM products p 
              LEFT JOIN categories c ON p.category_id = c.id 
              WHERE p.id = $product_id AND p.seller_id = $seller_id";
    $result = mysqli_query($conn, $query);
    
    if (mysqli_num_rows($result) > 0) {
        $product = mysqli_fetch_assoc($result);
        echo json_encode(['status' => 'success', 'data' => $product]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Produk tidak ditemukan']);
    }
    exit();
}

// Reset pointer query categories
mysqli_data_seek($categories_query, 0);

// Ambil data produk untuk card view
$query = "SELECT p.*, c.name as category_name 
          FROM products p 
          LEFT JOIN categories c ON p.category_id = c.id 
          WHERE p.seller_id = $seller_id 
          ORDER BY p.created_at DESC";
$result = mysqli_query($conn, $query);

// Hitung total produk
$total_products = mysqli_num_rows($result);

// Buat salinan query categories untuk dropdown modal
$categories_for_modal = mysqli_query($conn, "SELECT * FROM categories ORDER BY name");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Produk Saya - Booklyn</title>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        :root { 
            --sidebar-bg: #1a2235; 
            --sidebar-active: #5e5ce6; 
            --bg-body: #f4f7fe; 
            --border-color: #edf2f7;
            --success: #10b981;
            --danger: #ef4444;
            --warning: #f59e0b;
        }
        
        * { 
            margin: 0; 
            padding: 0; 
            box-sizing: border-box; 
            font-family: 'Inter', sans-serif; 
        }
        
        body { 
            background: var(--bg-body); 
            display: flex; 
            min-height: 100vh;
            color: #333;
        }
        
        /* ========== SIDEBAR STYLE ========== */
        .sidebar { 
            width: 260px; 
            background: var(--sidebar-bg); 
            color: white; 
            position: fixed; 
            height: 100vh; 
            padding: 25px 20px;
            box-shadow: 2px 0 15px rgba(0,0,0,0.1);
            display: flex;
            flex-direction: column;
            z-index: 1000;
        }
        
        /* LOGO SECTION */
        .logo-section {
            text-align: center;
            padding-bottom: 25px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            margin-bottom: 20px;
        }
        
        .logo {
            font-size: 28px;
            font-weight: 700;
            letter-spacing: 1px;
            color: white;
            text-decoration: none;
            display: block;
        }
        
        /* USER INFO */
        .user-info {
            text-align: center;
            padding: 20px 0;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            margin-bottom: 20px;
        }
        
        .user-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 12px;
            font-size: 24px;
            font-weight: 600;
        }
        
        .user-name {
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 4px;
        }
        
        .user-role {
            font-size: 12px;
            color: #8e9aaf;
            background: rgba(255,255,255,0.1);
            padding: 3px 10px;
            border-radius: 12px;
            display: inline-block;
        }
        
        /* NAVIGATION MENU */
        .nav-menu {
            flex: 1;
            padding: 10px 0;
            overflow-y: auto;
        }
        
        .nav-item { 
            display: flex;
            align-items: center;
            padding: 14px 16px; 
            color: #8e9aaf; 
            text-decoration: none; 
            border-radius: 8px; 
            margin-bottom: 5px;
            transition: all 0.3s ease;
        }
        
        .nav-item:hover {
            background: rgba(255,255,255,0.05);
            color: white;
        }
        
        .nav-item.active { 
            background: var(--sidebar-active); 
            color: white;
            font-weight: 500;
        }
        
        .nav-icon {
            font-size: 18px;
            margin-right: 12px;
            width: 24px;
            text-align: center;
        }
        
        .nav-text {
            font-size: 14px;
            font-weight: 500;
        }
        
        /* LOGOUT SECTION */
        .logout-section {
            padding-top: 20px;
            border-top: 1px solid rgba(255,255,255,0.1);
        }
        
        .logout-btn {
            display: flex;
            align-items: center;
            padding: 14px 16px;
            color: #ff7675;
            text-decoration: none;
            border-radius: 8px;
            transition: all 0.3s ease;
        }
        
        .logout-btn:hover {
            background: rgba(255, 118, 117, 0.1);
        }
        
        .main-content { 
            flex: 1; 
            margin-left: 260px; 
            padding: 30px 40px;
            max-width: calc(100% - 260px);
        }
        
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }
        
        .page-header h1 {
            font-size: 28px;
            color: #1a2235;
        }
        
        .btn-primary {
            background: var(--sidebar-active); 
            color: white; 
            border: none; 
            padding: 12px 24px; 
            border-radius: 8px; 
            cursor: pointer; 
            font-weight: 600;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: background 0.3s;
        }
        
        .btn-primary:hover {
            background: #4a47d4;
            transform: translateY(-1px);
        }
        
        .modal-overlay { 
            position: fixed; 
            top: 0; 
            left: 0; 
            width: 100%; 
            height: 100%; 
            background: rgba(0,0,0,0.5); 
            display: none; 
            justify-content: center; 
            align-items: center; 
            z-index: 2000;
            backdrop-filter: blur(3px);
        }
        
        .modal-card { 
            background: white; 
            width: 450px; 
            max-width: 90%;
            border-radius: 15px; 
            padding: 30px; 
            box-shadow: 0 20px 60px rgba(0,0,0,0.2);
            animation: modalSlide 0.3s ease;
        }
        
        @keyframes modalSlide {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border-color);
        }
        
        .modal-header h3 {
            font-size: 20px;
            color: #1a2235;
        }
        
        .close-modal {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #94a3b8;
            transition: color 0.3s;
        }
        
        .close-modal:hover {
            color: var(--danger);
        }
        
        form label { 
            font-size: 13px; 
            font-weight: 600; 
            display: block; 
            margin-top: 15px; 
            margin-bottom: 5px;
            color: #475569;
        }
        
        form input, form select, form textarea { 
            width: 100%; 
            padding: 12px; 
            border: 1px solid var(--border-color); 
            border-radius: 8px; 
            font-size: 14px;
            transition: border 0.3s;
        }
        
        form input:focus, form select:focus, form textarea:focus {
            outline: none;
            border-color: var(--sidebar-active);
            box-shadow: 0 0 0 3px rgba(94, 92, 230, 0.1);
        }
        
        .form-row {
            display: flex;
            gap: 15px;
            margin-bottom: 15px;
        }
        
        .form-group {
            flex: 1;
        }
        
        .btn-submit { 
            width: 100%; 
            background: var(--sidebar-active); 
            color: white; 
            border: none; 
            padding: 14px; 
            border-radius: 8px; 
            cursor: pointer; 
            margin-top: 25px; 
            font-weight: 600;
            font-size: 15px;
            transition: background 0.3s;
        }
        
        .btn-submit:hover {
            background: #4a47d4;
        }
        
        .btn-submit:disabled {
            background: #94a3b8;
            cursor: not-allowed;
        }
        
        /* STYLE CARD PRODUCT */
        .products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 25px;
            margin-top: 20px;
        }
        
        .product-card {
            background: white;
            border-radius: 12px;
            border: 1px solid var(--border-color);
            overflow: hidden;
            transition: all 0.3s ease;
        }
        
        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.08);
            border-color: var(--sidebar-active);
        }
        
        .product-image {
            width: 100%;
            height: 180px;
            object-fit: cover;
            background: #f8fafc;
            display: block;
        }
        
        .product-content {
            padding: 20px;
        }
        
        .product-title {
            font-size: 18px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 8px;
            line-height: 1.3;
        }
        
        .product-description {
            font-size: 14px;
            color: #64748b;
            line-height: 1.5;
            margin-bottom: 15px;
        }
        
        .product-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .product-category {
            font-size: 13px;
            color: #5e5ce6;
            background: #eef2ff;
            padding: 4px 10px;
            border-radius: 20px;
            font-weight: 500;
        }
        
        .product-price {
            font-size: 20px;
            font-weight: 700;
            color: #5e5ce6;
        }
        
        .product-price small {
            font-size: 12px;
            color: #94a3b8;
            font-weight: 400;
        }
        
        .product-details {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-top: 15px;
            border-top: 1px solid #f1f5f9;
        }
        
        .stock-info {
            font-size: 14px;
            font-weight: 600;
            color: #334155;
        }
        
        .stock-value {
            padding: 4px 10px;
            border-radius: 20px;
            font-weight: 600;
        }
        
        .stock-high {
            background: #d1fae5;
            color: #065f46;
        }
        
        .stock-medium {
            background: #fef3c7;
            color: #92400e;
        }
        
        .stock-low {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .product-actions {
            display: flex;
            gap: 10px;
        }
        
        .btn-action {
            flex: 1;
            padding: 10px;
            border-radius: 8px;
            border: none;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s;
        }
        
        .btn-edit {
            background: #eef2ff;
            color: #4f46e5;
            border: 1px solid #c7d2fe;
        }
        
        .btn-edit:hover {
            background: #4f46e5;
            color: white;
        }
        
        .btn-delete {
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #fecaca;
        }
        
        .btn-delete:hover {
            background: #dc2626;
            color: white;
        }
        
        .btn-delete:disabled {
            background: #f1f5f9;
            color: #94a3b8;
            border-color: #e2e8f0;
            cursor: not-allowed;
        }
        
        .no-products {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 12px;
            border: 1px solid var(--border-color);
            margin-top: 20px;
        }
        
        .no-products-icon {
            font-size: 60px;
            margin-bottom: 20px;
            color: #cbd5e1;
        }
        
        .no-products h3 {
            color: #475569;
            margin-bottom: 10px;
            font-size: 20px;
        }
        
        .no-products p {
            color: #94a3b8;
            margin-bottom: 10px;
            font-size: 15px;
        }
        
        /* Preview image */
        .current-image-preview {
            margin-top: 10px;
            padding: 10px;
            background: #f8fafc;
            border-radius: 8px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .current-image-preview img {
            width: 60px;
            height: 80px;
            object-fit: cover;
            border-radius: 5px;
            border: 1px solid var(--border-color);
        }
        
        /* Responsive */
        @media (max-width: 1024px) {
            .sidebar {
                width: 80px;
                padding: 25px 10px;
            }
            
            .logo {
                font-size: 0;
            }
            
            .logo:after {
                content: "B";
                font-size: 28px;
                font-weight: 700;
            }
            
            .user-name, .user-role, .nav-text, .logout-btn .nav-text {
                display: none;
            }
            
            .user-avatar {
                width: 40px;
                height: 40px;
                font-size: 18px;
            }
            
            .nav-icon {
                margin-right: 0;
                font-size: 20px;
            }
            
            .nav-item, .logout-btn {
                justify-content: center;
                padding: 16px 0;
            }
            
            .main-content {
                margin-left: 80px;
                padding: 20px;
                max-width: calc(100% - 80px);
            }
            
            .products-grid {
                grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            }
        }
        
        @media (max-width: 768px) {
            .products-grid {
                grid-template-columns: 1fr;
            }
            
            .page-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .page-header h1 {
                font-size: 24px;
            }
        }
    </style>
</head>
<body>

    <!-- Modal Tambah Produk -->
    <div class="modal-overlay" id="addModal">
        <div class="modal-card">
            <div class="modal-header">
                <h3 id="modalTitle">➕ Tambah Buku Baru</h3>
                <button class="close-modal" onclick="closeModal('addModal')">×</button>
            </div>
            
            <form id="formTambah" enctype="multipart/form-data">
                <input type="hidden" name="action" id="formAction" value="tambah_produk">
                <input type="hidden" name="id" id="productId" value="">
                
                <div class="form-group">
                    <label for="name">Judul Buku *</label>
                    <input type="text" id="name" name="name" placeholder="Contoh: Laskar Pelangi" required maxlength="200">
                </div>
                
                <div class="form-group">
                    <label for="description">Deskripsi</label>
                    <textarea id="description" name="description" rows="3" placeholder="Deskripsi singkat tentang buku..."></textarea>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="price">Harga (Rp) *</label>
                        <input type="number" id="price" name="price" min="1000" step="500" placeholder="50000" required>
                    </div>
                    <div class="form-group">
                        <label for="stock">Stok *</label>
                        <input type="number" id="stock" name="stock" min="1" placeholder="10" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="category_id">Kategori *</label>
                    <select id="category_id" name="category_id" required>
                        <option value="">Pilih Kategori</option>
                        <?php 
                        // Reset pointer
                        mysqli_data_seek($categories_for_modal, 0);
                        while($cat = mysqli_fetch_assoc($categories_for_modal)) : ?>
                            <option value="<?= htmlspecialchars($cat['id']) ?>">
                                <?= htmlspecialchars($cat['name']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="image">Foto Sampul <?php echo '<span id="imageLabel">*</span>'; ?></label>
                    <input type="file" id="image" name="image" accept="image/*" onchange="previewImage(this)">
                    <div id="imagePreview" style="margin-top: 10px; display: none;">
                        <img id="previewImg" src="#" alt="Preview" style="max-width: 100px; max-height: 150px; border-radius: 5px;">
                    </div>
                    <div id="currentImagePreview" class="current-image-preview" style="display: none;">
                        <img id="currentImg" src="" alt="Current">
                        <span style="font-size: 13px; color: #475569;">Gambar saat ini</span>
                    </div>
                    <small style="color: #64748b; font-size: 12px;">Format: JPG, PNG, GIF, WebP. Max: 2MB</small>
                </div>

                <button type="submit" class="btn-submit" id="btnSimpan">
                    <span id="btnText">Simpan Produk</span>
                    <span id="btnLoading" style="display: none;">⏳ Memproses...</span>
                </button>
            </form>
        </div>
    </div>

    <!-- Sidebar -->
    <div class="sidebar">
        <div class="logo-section">
            <a href="#" class="logo">BOOKLYN</a>
        </div>
        
        <div class="user-info">
            <div class="user-avatar"><?= strtoupper(substr($_SESSION['full_name'] ?? 'U', 0, 1)) ?></div>
            <div class="user-name"><?= htmlspecialchars(explode(' ', $_SESSION['full_name'] ?? 'User')[0]) ?></div>
            <div class="user-role">Penjual</div>
        </div>
        
        <div class="nav-menu">
            <a href="index.php" class="nav-item">
                <span class="nav-icon">📊</span>
                <span class="nav-text">Dashboard</span>
            </a>
            
            <a href="products.php" class="nav-item active">
                <span class="nav-icon">📚</span>
                <span class="nav-text">Produk Saya</span>
            </a>
            
            <a href="orders.php" class="nav-item">
                <span class="nav-icon">📦</span>
                <span class="nav-text">Pesanan</span>
            </a>
            
            <a href="chat.php" class="nav-item">
                <span class="nav-icon">💬</span>
                <span class="nav-text">Chat</span>
            </a>
            
            <a href="reports.php" class="nav-item">
                <span class="nav-icon">📈</span>
                <span class="nav-text">Laporan</span>
            </a>
            
            <a href="help.php" class="nav-item">
                <span class="nav-icon">❓</span>
                <span class="nav-text">Bantuan</span>
            </a>
        </div>
        
        <div class="logout-section">
            <a href="../auth/logout.php" class="logout-btn">
                <span class="nav-icon">🚪</span>
                <span class="nav-text">Keluar</span>
            </a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="page-header">
            <h1>📚 Produk Saya</h1>
            <button onclick="openAddModal()" class="btn-primary">
                <span>+</span>
                <span>Tambah Buku</span>
            </button>
        </div>

        <div style="margin-bottom: 20px; padding: 10px 15px; background: white; border-radius: 10px; border: 1px solid var(--border-color); display: inline-block;">
            <span style="color: #64748b; font-size: 14px;">Total: </span>
            <span style="font-weight: 600; color: #5e5ce6;"><?= $total_products ?> Produk</span>
        </div>
        
        <?php if ($total_products > 0): ?>
        <div class="products-grid">
            <?php while($row = mysqli_fetch_assoc($result)): 
                $stock_class = '';
                if ($row['stock'] > 20) {
                    $stock_class = 'stock-high';
                } elseif ($row['stock'] > 5) {
                    $stock_class = 'stock-medium';
                } else {
                    $stock_class = 'stock-low';
                }
                
                if ($row['image_url']) {
                    $image_src = '/booklyn/uploads/' . htmlspecialchars($row['image_url']);
                } else {
                    $image_src = 'https://placehold.co/400x250/e2e8f0/94a3b8?text=No+Image&font=inter';
                }
            ?>
            <div class="product-card">
                <img src="<?= $image_src ?>" 
                     class="product-image" 
                     alt="<?= htmlspecialchars($row['name']) ?>"
                     onerror="this.onerror=null; this.src='https://placehold.co/400x250/e2e8f0/94a3b8?text=Image+Error&font=inter';">
                
                <div class="product-content">
                    <h3 class="product-title"><?= htmlspecialchars($row['name']) ?></h3>
                    
                    <p class="product-description">
                        <?= !empty($row['description']) ? 
                            htmlspecialchars($row['description']) : 
                            '<i style="color:#94a3b8;">Tidak ada deskripsi</i>' ?>
                    </p>
                    
                    <div class="product-meta">
                        <span class="product-category"><?= htmlspecialchars($row['category_name']) ?></span>
                        <div class="product-price">
                            Rp <?= number_format($row['price'], 0, ',', '.') ?>
                            <small>/pcs</small>
                        </div>
                    </div>
                    
                    <div class="product-details">
                        <div class="stock-info">
                            Stok: <span class="stock-value <?= $stock_class ?>"><?= $row['stock'] ?> Pcs</span>
                        </div>
                    </div>
                    
                    <div class="product-actions">
                        <button class="btn-action btn-edit" onclick="editProduct(<?= $row['id'] ?>)">
                            Edit
                        </button>
                        <button class="btn-action btn-delete" onclick="deleteProduct(<?= $row['id'] ?>)">
                            Hapus
                        </button>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
        </div>
        <?php else: ?>
        <div class="no-products">
            <div class="no-products-icon">📚</div>
            <h3>Belum ada produk</h3>
            <p>Mulai jualan dengan menambahkan buku pertama Anda!</p>
        </div>
        <?php endif; ?>
    </div>

    <script>
        // Fungsi untuk membuka modal tambah
        function openAddModal() {
            document.getElementById('modalTitle').innerHTML = '➕ Tambah Buku Baru';
            document.getElementById('formAction').value = 'tambah_produk';
            document.getElementById('productId').value = '';
            document.getElementById('formTambah').reset();
            document.getElementById('imagePreview').style.display = 'none';
            document.getElementById('currentImagePreview').style.display = 'none';
            document.getElementById('imageLabel').innerHTML = '*';
            document.getElementById('image').required = true;
            document.getElementById('addModal').style.display = 'flex';
        }
        
        // Fungsi untuk menutup modal
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
            resetButtonState();
        }
        
        // Fungsi untuk reset state button
        function resetButtonState() {
            const btnText = document.getElementById('btnText');
            const btnLoading = document.getElementById('btnLoading');
            const btnSimpan = document.getElementById('btnSimpan');
            
            btnText.style.display = 'inline';
            btnLoading.style.display = 'none';
            btnSimpan.disabled = false;
        }
        
        // Preview image sebelum upload
        function previewImage(input) {
            const preview = document.getElementById('imagePreview');
            const img = document.getElementById('previewImg');
            
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    img.src = e.target.result;
                    preview.style.display = 'block';
                    
                    // Sembunyikan preview gambar lama jika ada
                    document.getElementById('currentImagePreview').style.display = 'none';
                }
                
                reader.readAsDataURL(input.files[0]);
            } else {
                preview.style.display = 'none';
            }
        }
        
        // Fungsi untuk mengambil data produk dan mengisi modal edit
        function editProduct(id) {
            // Tampilkan loading
            Swal.fire({
                title: 'Memuat data...',
                text: 'Mohon tunggu',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });
            
            // Ambil data produk via AJAX
            fetch(`products.php?action=get_product&id=${id}`)
            .then(res => res.json())
            .then(data => {
                Swal.close();
                
                if (data.status === 'success') {
                    const product = data.data;
                    
                    // Set modal untuk edit
                    document.getElementById('modalTitle').innerHTML = '✏️ Edit Buku';
                    document.getElementById('formAction').value = 'edit_produk';
                    document.getElementById('productId').value = product.id;
                    
                    // Isi form
                    document.getElementById('name').value = product.name;
                    document.getElementById('description').value = product.description || '';
                    document.getElementById('price').value = product.price;
                    document.getElementById('stock').value = product.stock;
                    document.getElementById('category_id').value = product.category_id;
                    
                    // Tampilkan preview gambar saat ini
                    if (product.image_url) {
                        const currentImg = document.getElementById('currentImg');
                        currentImg.src = '/booklyn/uploads/' + product.image_url;
                        document.getElementById('currentImagePreview').style.display = 'flex';
                        
                        // Sembunyikan preview baru
                        document.getElementById('imagePreview').style.display = 'none';
                        
                        // Ubah label gambar
                        document.getElementById('imageLabel').innerHTML = ' (Kosongkan jika tidak diganti)';
                        document.getElementById('image').required = false;
                    } else {
                        document.getElementById('currentImagePreview').style.display = 'none';
                        document.getElementById('imageLabel').innerHTML = '';
                    }
                    
                    // Tampilkan modal
                    document.getElementById('addModal').style.display = 'flex';
                } else {
                    Swal.fire('Error', data.message || 'Gagal mengambil data produk', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                Swal.close();
                Swal.fire('Error', 'Terjadi kesalahan sistem', 'error');
            });
        }
        
        // Fungsi untuk menghapus produk dengan validasi
        function deleteProduct(id) {
            Swal.fire({
                title: 'Hapus Produk?',
                text: "Produk yang dihapus tidak dapat dikembalikan!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ef4444',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Ya, Hapus!',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) {
                    // Tampilkan loading
                    Swal.fire({
                        title: 'Menghapus...',
                        text: 'Mohon tunggu',
                        allowOutsideClick: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });
                    
                    // Kirim request hapus
                    fetch('products.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `action=delete_product&id=${id}`
                    })
                    .then(res => res.json())
                    .then(data => {
                        Swal.close();
                        
                        if(data.status === 'success') {
                            Swal.fire({
                                title: '✅ Dihapus!',
                                text: 'Produk telah dihapus.',
                                icon: 'success',
                                timer: 1500,
                                timerProgressBar: true
                            }).then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire({
                                title: '❌ Gagal!',
                                text: data.message,
                                icon: 'error'
                            });
                        }
                    })
                    .catch(err => {
                        console.error(err);
                        Swal.close();
                        Swal.fire({
                            title: '⚠️ Error!',
                            text: 'Terjadi kesalahan sistem.',
                            icon: 'error'
                        });
                    });
                }
            });
        }
        
        // Handle form submission
        document.getElementById('formTambah').onsubmit = function(e) {
            e.preventDefault();
            
            const btnText = document.getElementById('btnText');
            const btnLoading = document.getElementById('btnLoading');
            const btnSimpan = document.getElementById('btnSimpan');
            const modal = document.getElementById('addModal');
            const form = document.getElementById('formTambah');
            const action = document.getElementById('formAction').value;
            
            // Tampilkan loading
            btnText.style.display = 'none';
            btnLoading.style.display = 'inline';
            btnSimpan.disabled = true;
            
            // Validasi file size (max 2MB) jika ada file
            const fileInput = document.getElementById('image');
            if (fileInput.files[0] && fileInput.files[0].size > 2 * 1024 * 1024) {
                Swal.fire('Gagal', 'Ukuran file maksimal 2MB', 'error');
                resetButtonState();
                return;
            }
            
            // Kirim data via fetch
            fetch('products.php', {
                method: 'POST',
                body: new FormData(this)
            })
            .then(res => res.json())
            .then(data => {
                if(data.status === 'success') {
                    // Tutup modal
                    modal.style.display = 'none';
                    form.reset();
                    
                    // Reset button loading
                    resetButtonState();
                    
                    // Tampilkan alert sukses
                    Swal.fire({
                        title: '✅ Berhasil!',
                        text: data.message || 'Produk berhasil ' + (action === 'tambah_produk' ? 'ditambahkan' : 'diperbarui'),
                        icon: 'success',
                        confirmButtonText: 'OK',
                        timer: 2000,
                        timerProgressBar: true
                    }).then(() => {
                        // Reload halaman
                        location.reload();
                    });
                    
                } else {
                    Swal.fire({
                        title: '❌ Gagal!',
                        text: data.message || 'Terjadi kesalahan.',
                        icon: 'error',
                        confirmButtonText: 'OK'
                    });
                    resetButtonState();
                }
            })
            .catch(err => {
                console.error(err);
                Swal.fire({
                    title: '⚠️ Error!',
                    text: 'Terjadi kesalahan sistem: ' + err.message,
                    icon: 'error',
                    confirmButtonText: 'OK'
                });
                resetButtonState();
            });
        };
        
        // Close modal dengan ESC key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const modals = document.querySelectorAll('.modal-overlay');
                modals.forEach(modal => {
                    if (modal.style.display === 'flex') {
                        modal.style.display = 'none';
                    }
                });
            }
        });
        
        // Close modal klik di luar
        document.getElementById('addModal').addEventListener('click', function(e) {
            if (e.target === this) {
                this.style.display = 'none';
            }
        });
    </script>
</body>
</html>