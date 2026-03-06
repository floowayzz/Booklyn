<?php
// booklyn/buyer/help.php
require_once '../includes/config.php';

// Cek login & role
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$buyer_id = $_SESSION['user_id'];
$buyer_name = $_SESSION['name'] ?? 'Tamu';

// HITUNG JUMLAH ITEM DI KERANJANG
$cart_query = mysqli_query($conn, "
    SELECT SUM(quantity) as cart_count 
    FROM cart_items 
    WHERE buyer_id = $buyer_id
");

$cart_data = mysqli_fetch_assoc($cart_query);
$cart_count = $cart_data['cart_count'] ?? 0;

// HITUNG PESAN BELUM DIBACA
$unread_query = mysqli_query($conn, "
    SELECT COUNT(*) as total FROM chat_messages 
    WHERE receiver_id = $buyer_id AND is_read = 0
");
$unread_data = mysqli_fetch_assoc($unread_query);
$unread_total = $unread_data['total'] ?? 0;

// Ambil halaman aktif untuk sidebar
$current_page = basename($_SERVER['PHP_SELF']);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pusat Bantuan - Booklyn</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        
        body { 
            background: #f4f7fe; 
            display: flex; 
            min-height: 100vh; 
            color: #333; 
        }
        
        /* SIDEBAR */
        .sidebar { 
            width: 250px; 
            background: #161d31; 
            color: white; 
            position: fixed; 
            height: 100vh; 
            padding: 30px 20px;
        }
        
        .brand-logo { 
            font-size: 24px; 
            font-weight: 800; 
            text-align: center; 
            margin-bottom: 30px; 
            color: white; 
            text-decoration: none; 
            display: block;
        }

        .user-profile {
            background: rgba(255,255,255,0.05); 
            padding: 15px; 
            border-radius: 10px;
            display: flex; 
            align-items: center; 
            gap: 10px; 
            margin-bottom: 25px;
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

        .user-info span:first-child {
            display: block; 
            font-weight: 600; 
            font-size: 14px;
        }
        .user-info span:last-child {
            font-size: 12px; 
            color: #8e9aaf;
        }

        .nav-item { 
            display: flex; 
            align-items: center; 
            gap: 10px; 
            padding: 12px 15px; 
            color: #b4bdc6; 
            text-decoration: none; 
            border-radius: 8px; 
            margin-bottom: 5px; 
            font-size: 14px;
        }
        
        .nav-item:hover { background: rgba(255,255,255,0.05); color: white; }
        .nav-item.active { background: #5e5ce6; color: white; }

        .unread-badge {
            background: #ff4757;
            color: white;
            border-radius: 50%;
            padding: 2px 6px;
            font-size: 10px;
            margin-left: auto;
        }

        .main-content { 
            flex: 1; 
            margin-left: 250px; 
            padding: 30px; 
        }
        
        /* HEADER */
        .header-top {
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            margin-bottom: 30px;
            background: white;
            padding: 15px 20px;
            border-radius: 10px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }

        .search-bar {
            display: flex; 
            align-items: center;
            background: #f4f7fe;
            padding: 5px 15px;
            border-radius: 8px;
            width: 50%;
        }

        .search-bar input {
            border: none; 
            padding: 8px; 
            width: 100%; 
            outline: none; 
            background: transparent;
        }

        .top-icons { display: flex; gap: 10px; }

        .icon-btn {
            background: #f4f7fe; 
            width: 40px; 
            height: 40px; 
            border-radius: 8px; 
            display: flex; 
            align-items: center; 
            justify-content: center;
            text-decoration: none; 
            color: #333;
            position: relative;
        }

        .badge-count {
            position: absolute; 
            top: -5px; 
            right: -5px;
            background: #ff5c5c; 
            color: white; 
            font-size: 10px;
            width: 18px; 
            height: 18px;
            border-radius: 50%; 
            display: flex; 
            align-items: center; 
            justify-content: center;
        }

        /* HELP CONTENT */
        .help-container {
            max-width: 800px;
            margin: 0 auto;
        }

        .help-header {
            background: #5e5ce6;
            border-radius: 10px;
            padding: 40px 30px;
            color: white;
            margin-bottom: 30px;
            text-align: center;
        }

        .help-header h1 {
            font-size: 32px;
            margin-bottom: 10px;
        }

        .help-header p {
            font-size: 16px;
            opacity: 0.9;
            margin-bottom: 20px;
        }

        .help-search {
            display: flex;
            gap: 10px;
            max-width: 500px;
            margin: 0 auto;
        }

        .help-search input {
            flex: 1;
            padding: 12px 15px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
        }

        .help-search button {
            padding: 12px 25px;
            background: #333;
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
        }

        .help-search button:hover {
            background: #222;
        }

        /* FAQ SECTION */
        .faq-section {
            background: white;
            border-radius: 10px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }

        .faq-header {
            margin-bottom: 25px;
        }

        .faq-header h2 {
            font-size: 24px;
            color: #333;
            margin-bottom: 5px;
        }

        .faq-header p {
            color: #666;
            font-size: 14px;
        }

        .faq-item {
            border-bottom: 1px solid #eee;
            margin-bottom: 15px;
        }

        .faq-question {
            display: flex;
            justify-content: space-between;
            align-items: center;
            cursor: pointer;
            padding: 15px 0;
            font-weight: 600;
            color: #333;
        }

        .faq-question:hover {
            color: #5e5ce6;
        }

        .toggle-icon {
            font-size: 18px;
            color: #5e5ce6;
        }

        .faq-answer {
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s;
            color: #666;
            line-height: 1.6;
            font-size: 14px;
            padding-left: 10px;
        }

        .faq-answer.show {
            max-height: 200px;
            padding-bottom: 15px;
        }

        /* TIPS SECTION */
        .tips-section {
            background: #5e5ce6;
            border-radius: 10px;
            padding: 30px;
            margin-bottom: 30px;
            color: white;
        }

        .tips-section h2 {
            text-align: center;
            margin-bottom: 20px;
            font-size: 22px;
        }

        .tips-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        .tip-item {
            text-align: center;
        }

        .tip-number {
            width: 30px;
            height: 30px;
            background: rgba(255,255,255,0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 10px;
            font-weight: bold;
        }

        .tip-item p {
            font-size: 13px;
            opacity: 0.9;
        }

        /* CONTACT SECTION */
        .contact-section {
            background: white;
            border-radius: 10px;
            padding: 30px;
            text-align: center;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }

        .contact-section h2 {
            font-size: 22px;
            color: #333;
            margin-bottom: 10px;
        }

        .contact-section p {
            color: #666;
            margin-bottom: 25px;
        }

        .contact-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }

        .contact-method {
            padding: 15px;
        }

        .contact-icon {
            width: 45px;
            height: 45px;
            background: #5e5ce6;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 10px;
            font-size: 20px;
            color: white;
        }

        .contact-method h3 {
            font-size: 16px;
            margin-bottom: 5px;
            color: #333;
        }

        .contact-method p {
            font-size: 13px;
            margin-bottom: 8px;
            color: #666;
        }

        .contact-link {
            color: #5e5ce6;
            text-decoration: none;
            font-size: 13px;
            font-weight: 500;
        }

        @media (max-width: 768px) {
            .sidebar { width: 70px; }
            .sidebar .brand-logo { font-size: 0; }
            .sidebar .brand-logo:after { content: "B"; font-size: 24px; }
            .user-info { display: none; }
            .nav-item span:last-child { display: none; }
            .main-content { margin-left: 70px; }
            .contact-grid { grid-template-columns: 1fr; }
            .tips-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<!-- SIDEBAR -->
<div class="sidebar">
    <a href="index.php" class="brand-logo">BOOKLYN</a>

    <div class="user-profile">
        <div class="avatar"><?= strtoupper(substr($buyer_name, 0, 1)) ?></div>
        <div class="user-info">
            <span><?= htmlspecialchars($buyer_name) ?></span>
            <span>Pembeli</span>
        </div>
    </div>

    <nav>
        <a href="index.php" class="nav-item <?php echo ($current_page == 'index.php') ? 'active' : ''; ?>">
            <span>🏠</span><span>Beranda</span>
        </a>
        <a href="produk.php" class="nav-item <?php echo ($current_page == 'produk.php') ? 'active' : ''; ?>">
            <span>📚</span><span>Semua Buku</span>
        </a>
        <a href="chat_seller.php" class="nav-item <?php echo ($current_page == 'chat_seller.php') ? 'active' : ''; ?>">
            <span>💬</span><span>Chat Penjual</span>
            <?php if($unread_total > 0): ?>
                <span class="unread-badge"><?= $unread_total ?></span>
            <?php endif; ?>
        </a>
        <a href="pesanan.php" class="nav-item <?php echo ($current_page == 'pesanan.php') ? 'active' : ''; ?>">
            <span>📜</span><span>Pesanan Saya</span>
        </a>
        <a href="cart.php" class="nav-item <?php echo ($current_page == 'cart.php') ? 'active' : ''; ?>">
            <span>🛒</span><span>Keranjang</span>
            <?php if($cart_count > 0): ?>
                <span class="unread-badge"><?= $cart_count ?></span>
            <?php endif; ?>
        </a>
        <a href="laporan_pembelian.php" class="nav-item <?php echo ($current_page == 'laporan_pembelian.php') ? 'active' : ''; ?>">
            <span>📊</span><span>Laporan</span>
        </a>
        <a href="riwayat_belanja.php" class="nav-item <?php echo ($current_page == 'riwayat_belanja.php') ? 'active' : ''; ?>">
            <span>📜</span><span>Riwayat</span>
        </a>
        <a href="help.php" class="nav-item active">
            <span>❓</span><span>Bantuan</span>
        </a>
    </nav>

    <div style="margin-top: auto; padding-top: 20px;">
        <a href="../auth/logout.php" class="nav-item">
            <span>🚪</span><span>Keluar</span>
        </a>
    </div>
</div>

<!-- MAIN CONTENT -->
<div class="main-content">
    <!-- HEADER -->
    <div class="header-top">
        <div class="search-bar">
            <span style="margin-right: 5px;">🔍</span>
            <input type="text" placeholder="Cari buku..." id="searchInput">
        </div>
        
        <div class="top-icons">
            <a href="cart.php" class="icon-btn">
                🛒
                <?php if($cart_count > 0): ?>
                    <span class="badge-count"><?= $cart_count ?></span>
                <?php endif; ?>
            </a>
            <a href="profile.php" class="icon-btn">👤</a>
        </div>
    </div>

    <!-- HELP CONTENT -->
    <div class="help-container">
        <!-- Header -->
        <div class="help-header">
            <h1>Ada yang bisa dibantu? 🤔</h1>
            <p>Jawaban cepat untuk pertanyaan kamu</p>
            
            <div class="help-search">
                <input type="text" placeholder="Cari pertanyaan..." id="helpSearch">
                <button onclick="searchHelp()">Cari</button>
            </div>
        </div>

        <!-- 5 PERTANYAAN SIMPEL -->
        <div class="faq-section">
            <div class="faq-header">
                <h2>5 Pertanyaan Populer</h2>
                <p>Yang paling sering ditanyakan pembeli</p>
            </div>

            <!-- PERTANYAAN 1 -->
            <div class="faq-item">
                <div class="faq-question" onclick="toggleFaq(this)">
                    1. Bagaimana cara daftar/login?
                    <span class="toggle-icon">+</span>
                </div>
                <div class="faq-answer">
                    Klik "Daftar" untuk buat akun baru. Isi nama, email dan password. 
                    Untuk login, klik "Masuk" dan masukkan email & password.
                </div>
            </div>

            <!-- PERTANYAAN 2 -->
            <div class="faq-item">
                <div class="faq-question" onclick="toggleFaq(this)">
                    2. Bagaimana cara beli buku?
                    <span class="toggle-icon">+</span>
                </div>
                <div class="faq-answer">
                    1. Cari buku yang diinginkan<br>
                    2. Klik "Tambah ke Keranjang"<br>
                    3. Buka Keranjang dan klik "Checkout"<br>
                    4. Isi alamat dan pilih metode bayar
                </div>
            </div>

            <!-- PERTANYAAN 3 -->
            <div class="faq-item">
                <div class="faq-question" onclick="toggleFaq(this)">
                    3. Cara bayar pakai apa saja?
                    <span class="toggle-icon">+</span>
                </div>
                <div class="faq-answer">
                    Bisa via Transfer Bank (BCA, Mandiri, BRI, BNI), 
                    E-Wallet (GoPay, OVO, DANA), atau COD (bayar di tempat).
                </div>
            </div>

            <!-- PERTANYAAN 4 -->
            <div class="faq-item">
                <div class="faq-question" onclick="toggleFaq(this)">
                    4. Cara cek status pesanan?
                    <span class="toggle-icon">+</span>
                </div>
                <div class="faq-answer">
                    Masuk ke menu "Pesanan Saya". Disana bisa lihat status: 
                    pending, diproses, dikirim, atau selesai.
                </div>
            </div>

            <!-- PERTANYAAN 5 -->
            <div class="faq-item">
                <div class="faq-question" onclick="toggleFaq(this)">
                    5. Buku rusak/tidak sesuai, gimana?
                    <span class="toggle-icon">+</span>
                </div>
                <div class="faq-answer">
                    1. Foto buku sebagai bukti<br>
                    2. Chat penjual untuk komplain<br>
                    3. Hubungi CS Booklyn jika perlu bantuan
                </div>
            </div>
        </div>

        <!-- TIPS SIMPEL -->
        <div class="tips-section">
            <h2>💡 Tips Belanja</h2>
            <div class="tips-grid">
                <div class="tip-item">
                    <div class="tip-number">1</div>
                    <p>Cek rating penjual</p>
                </div>
                <div class="tip-item">
                    <div class="tip-number">2</div>
                    <p>Baca deskripsi buku</p>
                </div>
                <div class="tip-item">
                    <div class="tip-number">3</div>
                    <p>Simpan bukti bayar</p>
                </div>
                <div class="tip-item">
                    <div class="tip-number">4</div>
                    <p>Chat sebelum beli</p>
                </div>
            </div>
        </div>

        <!-- KONTAK -->
        <div class="contact-section">
            <h2>Masih butuh bantuan?</h2>
            <p>Hubungi kami</p>
            
            <div class="contact-grid">
                <div class="contact-method">
                    <div class="contact-icon">📧</div>
                    <h3>Email</h3>
                    <p>support@booklyn.com</p>
                    <a href="mailto:support@booklyn.com" class="contact-link">Kirim</a>
                </div>

                <div class="contact-method">
                    <div class="contact-icon">📞</div>
                    <h3>Telepon</h3>
                    <p>(021) 1234-5678</p>
                    <a href="tel:02112345678" class="contact-link">Hubungi</a>
                </div>

                <div class="contact-method">
                    <div class="contact-icon">💬</div>
                    <h3>WhatsApp</h3>
                    <p>0812-3456-7890</p>
                    <a href="#" class="contact-link">Chat</a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function toggleFaq(element) {
        element.classList.toggle('active');
        let answer = element.nextElementSibling;
        let icon = element.querySelector('.toggle-icon');
        
        if (answer.classList.contains('show')) {
            answer.classList.remove('show');
            icon.textContent = '+';
        } else {
            answer.classList.add('show');
            icon.textContent = '×';
        }
    }

    function searchHelp() {
        let query = document.getElementById('helpSearch').value.toLowerCase();
        if (query.length < 2) {
            alert('Masukkan minimal 2 kata');
            return;
        }

        let items = document.querySelectorAll('.faq-item');
        let found = false;

        items.forEach(item => {
            let text = item.textContent.toLowerCase();
            if (text.includes(query)) {
                item.style.display = 'block';
                found = true;
            } else {
                item.style.display = 'none';
            }
        });

        if (!found) {
            alert('Tidak ditemukan');
            items.forEach(item => item.style.display = 'block');
        }
    }

    document.getElementById('searchInput').addEventListener('keyup', function(e) {
        if(e.key === 'Enter') {
            let query = this.value.trim();
            if(query) {
                window.location.href = 'produk.php?search=' + encodeURIComponent(query);
            }
        }
    });
</script>

</body>
</html>