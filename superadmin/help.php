<?php
// booklyn/superadmin/help.php
require_once '../includes/config.php';
requireRole('superadmin');
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bantuan - Booklyn Super Admin</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background: #f4f7fc;
            display: flex;
        }
        
        /* ====== SIDEBAR ====== */
        .sidebar {
            width: 250px;
            background: #1a2235;
            color: white;
            height: 100vh;
            position: fixed;
        }
        
        .logo {
            padding: 30px 20px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        
        .logo h2 {
            color: white;
            font-size: 24px;
            font-weight: 700;
        }
        
        .logo p {
            color: #8e9aaf;
            font-size: 12px;
            margin-top: 5px;
        }
        
        .nav-menu {
            padding: 20px 15px;
        }
        
        .nav-item {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            color: #8e9aaf;
            text-decoration: none;
            border-radius: 8px;
            margin-bottom: 5px;
            transition: 0.3s;
        }
        
        .nav-item:hover {
            background: rgba(255,255,255,0.05);
            color: white;
        }
        
        .nav-item.active {
            background: #5e5ce6;
            color: white;
        }
        
        .nav-icon {
            margin-right: 10px;
            font-size: 18px;
        }
        
        .user-info {
            padding: 20px;
            border-top: 1px solid rgba(255,255,255,0.1);
            position: absolute;
            bottom: 0;
            width: 100%;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .avatar {
            width: 40px;
            height: 40px;
            background: #5e5ce6;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
        
        .user-details p {
            font-size: 14px;
            font-weight: 600;
            color: white;
        }
        
        .user-details span {
            font-size: 11px;
            color: #8e9aaf;
        }
        
        /* ====== MAIN CONTENT ====== */
        .main-content {
            flex: 1;
            margin-left: 250px;
        }
        
        .header {
            background: white;
            padding: 20px 30px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .header h1 {
            font-size: 24px;
            color: #2d3436;
        }
        
        .header p {
            color: #636e72;
            font-size: 14px;
            margin-top: 5px;
        }
        
        .search-box {
            display: flex;
            align-items: center;
            background: #f5f6fa;
            padding: 8px 15px;
            border-radius: 8px;
            width: 300px;
        }
        
        .search-box input {
            border: none;
            background: transparent;
            padding: 5px;
            width: 100%;
            outline: none;
        }
        
        .content {
            padding: 30px;
        }
        
        /* ====== WELCOME CARD ====== */
        .welcome-card {
            background: linear-gradient(135deg, #5e5ce6, #7c3aed);
            color: white;
            padding: 30px;
            border-radius: 15px;
            margin-bottom: 30px;
        }
        
        .welcome-card h2 {
            font-size: 28px;
            margin-bottom: 10px;
        }
        
        .welcome-card p {
            opacity: 0.9;
            line-height: 1.6;
        }
        
        /* ====== CARD ====== */
        .card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.03);
        }
        
        .card h3 {
            color: #2d3436;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f1f2f6;
            font-size: 20px;
        }
        
        /* ====== FAQ ====== */
        .faq-item {
            border: 1px solid #eef2f6;
            border-radius: 10px;
            margin-bottom: 15px;
            overflow: hidden;
        }
        
        .faq-question {
            padding: 18px 20px;
            background: white;
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: 600;
            color: #2d3436;
            transition: 0.3s;
        }
        
        .faq-question:hover {
            background: #f8f9fd;
        }
        
        .faq-question span:last-child {
            color: #5e5ce6;
            font-size: 14px;
        }
        
        .faq-answer {
            padding: 0 20px;
            max-height: 0;
            overflow: hidden;
            transition: 0.3s;
            background: #f8f9fd;
            color: #636e72;
            line-height: 1.7;
        }
        
        .faq-item.active .faq-answer {
            padding: 20px;
            max-height: 500px;
            border-top: 1px solid #eef2f6;
        }
        
        .faq-item.active .faq-question span:last-child {
            transform: rotate(180deg);
        }
        
        .badge {
            background: #e1f0fa;
            color: #0984e3;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .highlight {
            background: #ffeaa7;
            padding: 2px 8px;
            border-radius: 5px;
            font-weight: 600;
            color: #d35400;
        }
        
        .footer {
            text-align: center;
            color: #636e72;
            font-size: 13px;
            margin-top: 30px;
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
        
        <div class="nav-menu">
            <a href="index.php" class="nav-item">
                <span class="nav-icon">📊</span>
                Dashboard
            </a>
            <a href="penjual.php" class="nav-item">
                <span class="nav-icon">👤</span>
                Penjual
            </a>
            <a href="pembeli.php" class="nav-item">
                <span class="nav-icon">👥</span>
                Pembeli
            </a>
            <a href="categories.php" class="nav-item">
                <span class="nav-icon">📂</span>
                Kategori
            </a>
            <a href="reports.php" class="nav-item">
                <span class="nav-icon">📈</span>
                Laporan
            </a>
            <a href="help.php" class="nav-item active">
                <span class="nav-icon">❓</span>
                Bantuan
            </a>
        </div>
        
        <div class="user-info">
            <div class="avatar"><?= strtoupper(substr($_SESSION['full_name'] ?? 'SA', 0, 2)) ?></div>
            <div class="user-details">
                <p><?= htmlspecialchars($_SESSION['full_name'] ?? 'Super Admin') ?></p>
                <span>Online</span>
            </div>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <div class="header">
            <div>
                <h1>Pusat Bantuan</h1>
                <p>Pertanyaan yang sering diajukan</p>
            </div>
            <div class="search-box">
                <span style="margin-right: 10px;">🔍</span>
                <input type="text" placeholder="Cari pertanyaan..." id="searchInput">
            </div>
        </div>
        
        <div class="content">
            <!-- Welcome Card -->
            <div class="welcome-card">
                <h2>Halo, <?= htmlspecialchars($_SESSION['full_name'] ?? 'Admin') ?>! 👋</h2>
                <p>Silakan pilih pertanyaan di bawah ini untuk melihat jawabannya.</p>
            </div>
            
            <!-- FAQ Section -->
            <div class="card">
                <h3>❓ Pertanyaan Umum (FAQ)</h3>
                
                <div class="faq-item active" onclick="toggleFaq(this)">
                    <div class="faq-question">
                        <span>🔐 Bagaimana cara menambah penjual baru?</span>
                        <span>▼</span>
                    </div>
                    <div class="faq-answer">
                        1. Klik menu <span class="highlight">"Penjual"</span> di sidebar<br>
                        2. Klik tombol <span class="highlight">"Tambah Penjual"</span><br>
                        3. Isi form (Nama, Email, Password, NIK)<br>
                        4. Klik <span class="highlight">"Simpan"</span><br>
                    </div>
                </div>
                
                <div class="faq-item" onclick="toggleFaq(this)">
                    <div class="faq-question">
                        <span>📊 Bagaimana cara export laporan?</span>
                        <span>▼</span>
                    </div>
                    <div class="faq-answer">
                        1. Buka menu <span class="highlight">"Laporan"</span><br>
                        2. Pilih jenis laporan<br>
                        3. Atur tanggal<br>
                        4. Klik <span class="highlight">"Export"</span><br>
                    </div>
                </div>
                
                <div class="faq-item" onclick="toggleFaq(this)">
                    <div class="faq-question">
                        <span>🔧 Bagaimana cara reset password penjual?</span>
                        <span>▼</span>
                    </div>
                    <div class="faq-answer">
                        1. Buka menu <span class="highlight">"Penjual"</span><br>
                        2. Cari penjual yang bersangkutan<br>
                        3. Klik <span class="highlight">"Reset Password"</span><br>
                        4. Password baru dikirim ke email<br>
                    </div>
                </div>
                
                <div class="faq-item" onclick="toggleFaq(this)">
                    <div class="faq-question">
                        <span>📁 Kenapa kategori tidak bisa dihapus?</span>
                        <span>▼</span>
                    </div>
                    <div class="faq-answer">
                        Kategori tidak bisa dihapus jika masih memiliki produk.<br>
                        Solusi: pindahkan produk ke kategori lain terlebih dahulu.
                    </div>
                </div>
                
                <div class="faq-item" onclick="toggleFaq(this)">
                    <div class="faq-question">
                        <span>📞 Kontak support?</span>
                        <span>▼</span>
                    </div>
                    <div class="faq-answer">
                        <strong>Email:</strong> support@booklyn.com<br>
                        <strong>WhatsApp:</strong> 0812-3456-7890<br>
                    </div>
                </div>
            </div>
            
            <!-- Footer -->
            <div class="footer">
                <p>© <?= date('Y') ?> Booklyn</p>
            </div>
        </div>
    </div>
    
    <script>
        // Toggle FAQ
        function toggleFaq(element) {
            element.classList.toggle('active');
        }
        
        // Search functionality
        document.getElementById('searchInput').addEventListener('keyup', function() {
            let searchText = this.value.toLowerCase();
            let faqItems = document.querySelectorAll('.faq-item');
            
            faqItems.forEach(item => {
                let question = item.querySelector('.faq-question span:first-child').textContent.toLowerCase();
                if (question.includes(searchText)) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        });
    </script>
</body>
</html>