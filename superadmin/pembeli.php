<?php
// booklyn/superadmin/pembeli.php

// 1. Pertama, require config.php untuk memulai session
require_once '../includes/config.php';

// 2. Langsung cek session - ini harus di atas semua kode lainnya
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'superadmin') {
    header("Location: ../auth/login.php");
    exit();
}

// 3. HANYA JIKA sudah login sebagai superadmin, baru query database
// Ambil semua data pembeli dengan role 'buyer'
$query = "SELECT id, full_name, email, address, nik, phone, status, created_at 
          FROM users 
          WHERE role = 'buyer' 
          ORDER BY created_at DESC";

$result = mysqli_query($conn, $query);
$totalPembeli = mysqli_num_rows($result);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Pembeli - Booklyn</title>
    <link rel="stylesheet" href="../assets/css/style.css">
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
        
        /* Sidebar Styling */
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
        
        /* Main Content Styling */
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
        
        .search-box {
            width: 300px;
            position: relative;
        }
        
        .search-box input {
            width: 100%;
            padding: 10px 15px 10px 40px;
            border: 1px solid #e0e6ed;
            border-radius: 8px;
            font-size: 0.9rem;
            background: #f8fafc;
            transition: all 0.3s ease;
        }
        
        .search-box input:focus {
            outline: none;
            border-color: #3498db;
            background: white;
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.1);
        }
        
        .search-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
        }
        
        .content-area {
            padding: 30px;
        }
        
        /* Stats Summary */
        .stats-summary {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .stats-summary h2 {
            color: #2c3e50;
            font-size: 1.3rem;
        }
        
        .stats-summary span {
            background: #3498db;
            color: white;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
        }
        
        /* Card Grid */
        .buyer-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 25px;
        }
        
        .buyer-card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            padding: 25px;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            position: relative;
            border: 1px solid #e2e8f0;
        }
        
        .buyer-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 20px rgba(0, 0, 0, 0.1);
        }
        
        .card-header {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #f0f4f8;
        }
        
        .card-avatar {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #3498db 0%, #2980b9 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            font-weight: bold;
            color: white;
            margin-right: 15px;
        }
        
        .card-title {
            flex: 1;
        }
        
        .card-title h3 {
            color: #2c3e50;
            font-size: 1.2rem;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .card-title p {
            color: #64748b;
            font-size: 0.85rem;
        }
        
        .card-badge {
            position: absolute;
            top: 20px;
            right: 20px;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        
        .badge-active {
            background: #d1fae5;
            color: #065f46;
        }
        
        .badge-inactive {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .badge-online {
            background: #dbeafe;
            color: #1e40af;
        }
        
        .card-body {
            margin-bottom: 20px;
        }
        
        .info-item {
            display: flex;
            margin-bottom: 12px;
            align-items: flex-start;
        }
        
        .info-icon {
            width: 30px;
            font-size: 1.1rem;
            color: #64748b;
        }
        
        .info-content {
            flex: 1;
        }
        
        .info-label {
            font-size: 0.75rem;
            color: #94a3b8;
            margin-bottom: 2px;
        }
        
        .info-value {
            color: #2c3e50;
            font-size: 0.95rem;
            font-weight: 500;
            word-break: break-word;
        }
        
        /* Edit Address Form */
        .edit-address-form {
            display: none;
            margin-top: 10px;
            padding: 15px;
            background: #f8fafc;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }
        
        .edit-address-form.active {
            display: block;
        }
        
        .edit-address-form textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            font-size: 0.95rem;
            margin-bottom: 10px;
            resize: vertical;
            min-height: 80px;
        }
        
        .edit-address-form textarea:focus {
            outline: none;
            border-color: #3498db;
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.1);
        }
        
        .form-actions {
            display: flex;
            gap: 10px;
        }
        
        .btn-save {
            background: #10b981;
            color: white;
        }
        
        .btn-save:hover {
            background: #059669;
        }
        
        .btn-cancel {
            background: #94a3b8;
            color: white;
        }
        
        .btn-cancel:hover {
            background: #64748b;
        }
        
        .btn-edit-address {
            background: #f39c12;
            color: white;
            border: none;
            padding: 5px 12px;
            border-radius: 6px;
            font-size: 0.8rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .btn-edit-address:hover {
            background: #d68910;
        }
        
        .card-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding-top: 15px;
            border-top: 1px solid #e2e8f0;
        }
        
        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .btn-delete {
            background: #e74c3c;
            color: white;
        }
        
        .btn-delete:hover {
            background: #c0392b;
        }
        
        .btn-delete:disabled {
            background: #e2e8f0;
            color: #94a3b8;
            cursor: not-allowed;
        }
        
        .btn-delete:disabled:hover {
            background: #e2e8f0;
        }
        
        /* Online Status Indicator */
        .online-indicator {
            display: inline-block;
            width: 8px;
            height: 8px;
            background: #10b981;
            border-radius: 50%;
            margin-left: 5px;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% {
                box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
            }
            70% {
                box-shadow: 0 0 0 5px rgba(16, 185, 129, 0);
            }
            100% {
                box-shadow: 0 0 0 0 rgba(16, 185, 129, 0);
            }
        }
        
        /* Notification */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 25px;
            background: #10b981;
            color: white;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            transform: translateX(400px);
            transition: transform 0.3s ease;
            z-index: 9999;
        }
        
        .notification.show {
            transform: translateX(0);
        }
        
        .notification.error {
            background: #ef4444;
        }
        
        .notification.warning {
            background: #f59e0b;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 12px;
            grid-column: 1 / -1;
        }
        
        .empty-state div {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.5;
        }
        
        .empty-state h3 {
            color: #2c3e50;
            margin-bottom: 10px;
        }
        
        .empty-state p {
            color: #64748b;
        }
        
        .welcome-banner {
            background: linear-gradient(135deg, #3498db 0%, #2980b9 100%);
            color: white;
            padding: 25px 30px;
            border-radius: 12px;
            margin-bottom: 30px;
        }
        
        .welcome-banner h1 {
            font-size: 1.8rem;
            margin-bottom: 10px;
            font-weight: 600;
        }
        
        .welcome-banner p {
            font-size: 1rem;
            opacity: 0.9;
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
            
            .search-box {
                width: 200px;
            }
            
            .buyer-grid {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 480px) {
            .top-header {
                flex-direction: column;
                gap: 15px;
            }
            
            .search-box {
                width: 100%;
            }
            
            .content-area {
                padding: 15px;
            }
            
            .stats-summary {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
            
            .card-header {
                flex-direction: column;
                text-align: center;
            }
            
            .card-avatar {
                margin-right: 0;
                margin-bottom: 10px;
            }
            
            .card-footer {
                flex-wrap: wrap;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="logo">
            <h2>Booklyn</h2>
            <p>Super Admin</p>
        </div>
        
        <nav class="nav-menu">
            <a href="index.php" class="nav-item">
                <span>📊</span>
                <span class="nav-text">Dashboard</span>
            </a>
            
            <a href="penjual.php" class="nav-item">
                <span>👑</span>
                <span class="nav-text">Penjual</span>
            </a>
            
            <!-- MENU PEMBELI - ACTIVE -->
            <a href="pembeli.php" class="nav-item active">
                <span>👥</span>
                <span class="nav-text">Pembeli</span>
            </a>
            
            <a href="categories.php" class="nav-item">
                <span>📂</span>
                <span class="nav-text">Categories</span>
            </a>
            
            <a href="reports.php" class="nav-item">
                <span>📈</span>
                <span class="nav-text">Reports</span>
            </a>
            
            <a href="help.php" class="nav-item">
                <span>❓</span>
                <span class="nav-text">Help</span>
            </a>
        </nav>
        
        <div class="nav-footer">
            <div class="user-profile">
                <div class="avatar">
                    <?= strtoupper(substr($_SESSION['full_name'], 0, 2)) ?>
                </div>
                <div class="user-details">
                    <h4><?= $_SESSION['full_name'] ?></h4>
                    <p>Super Admin</p>
                </div>
            </div>
            
            <a href="../auth/logout.php" class="nav-item">
                <span>🚪</span>
                <span class="nav-text">Sign Out</span>
            </a>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Header -->
        <div class="top-header">
            <div class="page-title">
                <h1>Data Pembeli</h1>
            </div>
            
            <div class="search-box">
                <span class="search-icon">🔍</span>
                <input type="text" id="searchInput" placeholder="Cari pembeli...">
            </div>
        </div>
        
        <!-- Content Area -->
        <div class="content-area">
            <!-- Welcome Banner -->
            <div class="welcome-banner">
                <h1>Manajemen Pembeli</h1>
                <p>Kelola data pembeli dengan mudah dan cepat</p>
            </div>
            
            <!-- Stats Summary -->
            <div class="stats-summary">
                <h2>📋 Daftar Pembeli Terdaftar</h2>
                <span>Total: <?= $totalPembeli ?> Pembeli</span>
            </div>
            
            <!-- Notification Area -->
            <div id="notification" class="notification"></div>
            
            <!-- Buyer Cards Grid -->
            <div class="buyer-grid" id="buyerGrid">
                <?php if($result && mysqli_num_rows($result) > 0): ?>
                    <?php while($buyer = mysqli_fetch_assoc($result)): 
                        $isOnline = ($buyer['status'] ?? '') == 'online';
                    ?>
                        <div class="buyer-card" id="buyer-<?= $buyer['id'] ?>">
                            <div class="card-badge <?= $isOnline ? 'badge-online' : (($buyer['status'] ?? '') == 'active' ? 'badge-active' : 'badge-inactive') ?>">
                                <?= $isOnline ? '🟢 Online' : ucfirst($buyer['status'] ?? 'inactive') ?>
                            </div>
                            
                            <div class="card-header">
                                <div class="card-avatar">
                                    <?= strtoupper(substr($buyer['full_name'], 0, 2)) ?>
                                </div>
                                <div class="card-title">
                                    <h3>
                                        <?= htmlspecialchars($buyer['full_name']) ?>
                                        <?php if($isOnline): ?>
                                            <span class="online-indicator"></span>
                                        <?php endif; ?>
                                    </h3>
                                    <p>ID: #<?= $buyer['id'] ?></p>
                                </div>
                            </div>
                            
                            <div class="card-body">
                                <div class="info-item">
                                    <div class="info-icon">📧</div>
                                    <div class="info-content">
                                        <div class="info-label">Email</div>
                                        <div class="info-value"><?= htmlspecialchars($buyer['email']) ?></div>
                                    </div>
                                </div>
                                
                                <div class="info-item">
                                    <div class="info-icon">📱</div>
                                    <div class="info-content">
                                        <div class="info-label">Nomor Telepon</div>
                                        <div class="info-value"><?= !empty($buyer['phone']) ? htmlspecialchars($buyer['phone']) : '-' ?></div>
                                    </div>
                                </div>
                                
                                <div class="info-item">
                                    <div class="info-icon">🆔</div>
                                    <div class="info-content">
                                        <div class="info-label">NIK</div>
                                        <div class="info-value"><?= !empty($buyer['nik']) ? htmlspecialchars($buyer['nik']) : '-' ?></div>
                                    </div>
                                </div>
                                
                                <div class="info-item">
                                    <div class="info-icon">📍</div>
                                    <div class="info-content">
                                        <div class="info-label">Alamat</div>
                                        <div class="info-value" id="address-<?= $buyer['id'] ?>">
                                            <?= !empty($buyer['address']) ? htmlspecialchars($buyer['address']) : '-' ?>
                                        </div>
                                        <button onclick="showEditForm(<?= $buyer['id'] ?>)" class="btn-edit-address" style="margin-top: 5px;">
                                            ✏️ Edit Alamat
                                        </button>
                                    </div>
                                </div>
                                
                                <!-- Edit Address Form (Hidden by default) -->
                                <div id="edit-form-<?= $buyer['id'] ?>" class="edit-address-form">
                                    <textarea id="address-input-<?= $buyer['id'] ?>" placeholder="Masukkan alamat baru..."><?= htmlspecialchars($buyer['address'] ?? '') ?></textarea>
                                    <div class="form-actions">
                                        <button onclick="saveAddress(<?= $buyer['id'] ?>)" class="btn btn-save">💾 Simpan</button>
                                        <button onclick="hideEditForm(<?= $buyer['id'] ?>)" class="btn btn-cancel">✖ Batal</button>
                                    </div>
                                </div>
                                
                                <div class="info-item">
                                    <div class="info-icon">📅</div>
                                    <div class="info-content">
                                        <div class="info-label">Bergabung</div>
                                        <div class="info-value"><?= date('d M Y', strtotime($buyer['created_at'])) ?></div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="card-footer">
                                <button onclick="confirmDelete(<?= $buyer['id'] ?>, <?= $isOnline ? 'true' : 'false' ?>)" 
                                        class="btn btn-delete" 
                                        <?= $isOnline ? 'disabled' : '' ?>>
                                    🗑️ Hapus
                                    <?php if($isOnline): ?>
                                        (Online)
                                    <?php endif; ?>
                                </button>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <div>👥</div>
                        <h3>Belum Ada Pembeli</h3>
                        <p>Belum ada pembeli yang terdaftar di sistem.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
        // Search functionality
        document.getElementById('searchInput').addEventListener('keyup', function() {
            let searchText = this.value.toLowerCase();
            let buyerCards = document.querySelectorAll('.buyer-card');
            
            buyerCards.forEach(function(card) {
                let cardTitle = card.querySelector('.card-title h3').textContent.toLowerCase();
                let cardEmail = card.querySelector('.info-item:first-child .info-value').textContent.toLowerCase();
                let cardNIK = card.querySelector('.info-item:nth-child(3) .info-value').textContent.toLowerCase();
                let cardAddress = card.querySelector('.info-item:nth-child(4) .info-value').textContent.toLowerCase();
                
                if(cardTitle.includes(searchText) || 
                   cardEmail.includes(searchText) || 
                   cardNIK.includes(searchText) || 
                   cardAddress.includes(searchText)) {
                    card.style.display = 'block';
                } else {
                    card.style.display = 'none';
                }
            });
        });
        
        // Show edit address form
        function showEditForm(id) {
            // Hide all other forms first
            document.querySelectorAll('.edit-address-form').forEach(function(form) {
                form.classList.remove('active');
            });
            
            // Show the selected form
            let form = document.getElementById('edit-form-' + id);
            form.classList.add('active');
            
            // Focus on textarea
            document.getElementById('address-input-' + id).focus();
        }
        
        // Hide edit address form
        function hideEditForm(id) {
            let form = document.getElementById('edit-form-' + id);
            form.classList.remove('active');
        }
        
        // Save address via AJAX
        function saveAddress(id) {
            let newAddress = document.getElementById('address-input-' + id).value;
            
            if(newAddress.trim() === '') {
                showNotification('Alamat tidak boleh kosong!', 'error');
                return;
            }
            
            // AJAX request to update address
            let xhr = new XMLHttpRequest();
            xhr.open('POST', 'update_alamat.php', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onload = function() {
                if(xhr.status === 200) {
                    try {
                        let response = JSON.parse(xhr.responseText);
                        if(response.success) {
                            // Update the address display
                            document.getElementById('address-' + id).textContent = newAddress;
                            // Hide the form
                            hideEditForm(id);
                            // Show success notification
                            showNotification('Alamat berhasil diperbarui!', 'success');
                        } else {
                            showNotification('Gagal memperbarui alamat: ' + response.message, 'error');
                        }
                    } catch(e) {
                        showNotification('Terjadi kesalahan pada server', 'error');
                    }
                }
            };
            
            xhr.send('id=' + id + '&address=' + encodeURIComponent(newAddress));
        }
        
        // Confirm delete
        function confirmDelete(id, isOnline) {
            if(isOnline) {
                showNotification('Tidak dapat menghapus pembeli yang sedang online!', 'warning');
                return;
            }
            
            if(confirm('Apakah Anda yakin ingin menghapus data pembeli ini? Tindakan ini tidak dapat dibatalkan.')) {
                // AJAX request to delete
                let xhr = new XMLHttpRequest();
                xhr.open('POST', 'delete_pembeli.php', true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                
                xhr.onload = function() {
                    if(xhr.status === 200) {
                        try {
                            let response = JSON.parse(xhr.responseText);
                            if(response.success) {
                                // Remove the card from display
                                let card = document.getElementById('buyer-' + id);
                                if(card) {
                                    card.remove();
                                }
                                showNotification('Pembeli berhasil dihapus!', 'success');
                                
                                // Update total count
                                setTimeout(function() {
                                    location.reload();
                                }, 1500);
                            } else {
                                showNotification('Gagal menghapus pembeli: ' + response.message, 'error');
                            }
                        } catch(e) {
                            showNotification('Terjadi kesalahan pada server', 'error');
                        }
                    }
                };
                
                xhr.send('id=' + id);
            }
        }
        
        // Show notification
        function showNotification(message, type = 'success') {
            let notification = document.getElementById('notification');
            notification.textContent = message;
            notification.className = 'notification ' + type;
            notification.classList.add('show');
            
            setTimeout(function() {
                notification.classList.remove('show');
            }, 3000);
        }
    </script>
</body>
</html>