<?php
// booklyn/seller/help.php
require_once '../includes/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'seller') {
    header("Location: ../auth/login.php");
    exit();
}

$seller_name = $_SESSION['full_name'] ?? $_SESSION['name'] ?? 'Penjual';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bantuan - Booklyn Seller</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        }
        
        body {
            background: #f8fafc;
            display: flex;
        }
        
        /* SIDEBAR */
        .sidebar {
            width: 260px;
            background: #0f172a;
            color: white;
            position: fixed;
            height: 100vh;
            padding: 24px;
        }
        
        .logo {
            font-size: 22px;
            font-weight: 700;
            margin-bottom: 32px;
            letter-spacing: 1px;
            color: white;
        }
        
        .user {
            background: rgba(255,255,255,0.05);
            padding: 16px;
            border-radius: 12px;
            margin-bottom: 32px;
        }
        
        .user-name {
            font-weight: 600;
            margin-bottom: 4px;
        }
        
        .user-role {
            font-size: 12px;
            color: #94a3b8;
        }
        
        .nav-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 16px;
            color: #cbd5e1;
            text-decoration: none;
            border-radius: 10px;
            margin-bottom: 4px;
            transition: 0.2s;
        }
        
        .nav-item:hover {
            background: rgba(255,255,255,0.05);
        }
        
        .nav-item.active {
            background: #4f46e5;
            color: white;
        }
        
        /* MAIN CONTENT */
        .main {
            flex: 1;
            margin-left: 260px;
            padding: 40px;
        }
        
        .header {
            margin-bottom: 32px;
        }
        
        .header h1 {
            font-size: 28px;
            color: #0f172a;
            margin-bottom: 8px;
        }
        
        .header p {
            color: #64748b;
        }
        
        /* CARD */
        .card {
            background: white;
            border-radius: 20px;
            padding: 28px;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);
            max-width: 900px;
        }
        
        .card-title {
            font-size: 20px;
            font-weight: 600;
            color: #0f172a;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 8px;
            padding-bottom: 16px;
            border-bottom: 1px solid #e2e8f0;
        }
        
        /* FAQ */
        .faq-list {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        
        .faq-item {
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            overflow: hidden;
        }
        
        .faq-question {
            background: #f8fafc;
            padding: 18px 20px;
            font-weight: 600;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 12px;
            border-bottom: 1px solid #e2e8f0;
        }
        
        .faq-answer {
            padding: 20px;
            background: white;
            color: #475569;
            line-height: 1.7;
            font-size: 15px;
        }
        
        .icon {
            width: 32px;
            height: 32px;
            background: #4f46e5;
            color: white;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
        }
        
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                position: relative;
                height: auto;
            }
            .main {
                margin-left: 0;
            }
        }
    </style>
</head>
<body>
    <!-- SIDEBAR -->
    <div class="sidebar">
        <div class="logo">📚 BOOKLYN</div>
        <div class="user">
            <div class="user-name"><?= htmlspecialchars($seller_name) ?></div>
            <div class="user-role">Penjual</div>
        </div>
        <nav>
            <a href="index.php" class="nav-item">📊 Dashboard</a>
            <a href="products.php" class="nav-item">📚 Produk</a>
            <a href="orders.php" class="nav-item">📦 Pesanan</a>
            <a href="help.php" class="nav-item active">❓ Bantuan</a>
            <a href="../auth/logout.php" class="nav-item" style="margin-top: 40px;">🚪 Keluar</a>
        </nav>
    </div>
    
    <!-- MAIN CONTENT -->
    <div class="main">
        <div class="header">
            <h1>❓ Pusat Bantuan</h1>
            <p>5 pertanyaan yang paling sering ditanyakan oleh penjual</p>
        </div>
        
        <div class="card">
            <div class="card-title">
                <span>📋</span> Pertanyaan Umum
            </div>
            
            <div class="faq-list">
                <!-- FAQ 1 -->
                <div class="faq-item">
                    <div class="faq-question">
                        <span class="icon">📦</span>
                        Bagaimana cara konfirmasi pesanan dari pembeli?
                    </div>
                    <div class="faq-answer">
                        Masuk ke menu <strong>Pesanan</strong> → pilih tab <strong>"Perlu Konfirmasi"</strong> → klik tombol <strong>"Konfirmasi"</strong> pada pesanan yang ingin diproses. Pastikan bukti pembayaran sudah sesuai dengan total belanja. Status pesanan akan berubah menjadi "Dikonfirmasi".
                    </div>
                </div>
                
                <!-- FAQ 2 -->
                <div class="faq-item">
                    <div class="faq-question">
                        <span class="icon">🚚</span>
                        Cara input nomor resi pengiriman?
                    </div>
                    <div class="faq-answer">
                        Setelah pesanan dikonfirmasi, buka tab <strong>"Dikonfirmasi"</strong> → klik tombol <strong>"Input Resi"</strong> → masukkan nomor resi dari jasa pengiriman (JNE, J&T, SiCepat, dll) → klik <strong>"Kirim"</strong>. Status akan berubah menjadi "Dikirim" dan pembeli bisa melacak paketnya.
                    </div>
                </div>
                
                <!-- FAQ 3 -->
                <div class="faq-item">
                    <div class="faq-question">
                        <span class="icon">📚</span>
                        Bagaimana cara menambah produk baru?
                    </div>
                    <div class="faq-answer">
                        Klik menu <strong>"Produk"</strong> → tombol <strong>"Tambah Produk"</strong> → isi semua informasi:
                        <ul style="margin-top: 8px; margin-left: 20px;">
                            <li>Nama buku</li>
                            <li>Harga</li>
                            <li>Stok</li>
                            <li>Deskripsi</li>
                            <li>Upload foto buku</li>
                        </ul>
                        Klik <strong>"Simpan"</strong> dan produk akan langsung tampil di toko Anda.
                    </div>
                </div>
                
                <!-- FAQ 4 -->
                <div class="faq-item">
                    <div class="faq-question">
                        <span class="icon">💰</span>
                        Kapan dana penjualan masuk ke rekening?
                    </div>
                    <div class="faq-answer">
                        Dana penjualan akan diproses setelah:
                        <ul style="margin-top: 8px; margin-left: 20px;">
                            <li>Pesanan selesai (status <strong>"Selesai"</strong>)</li>
                            <li>Masa komplain 3x24 jam telah berlalu</li>
                        </ul>
                        Transfer dana dilakukan setiap hari <strong>Senin</strong> dan <strong>Kamis</strong>. Saldo akan masuk ke rekening yang sudah Anda daftarkan di profil.
                    </div>
                </div>
                
                <!-- FAQ 5 -->
                <div class="faq-item">
                    <div class="faq-question">
                        <span class="icon">🤝</span>
                        Apa yang harus dilakukan jika ada komplain dari pembeli?
                    </div>
                    <div class="faq-answer">
                        1. Gunakan fitur <strong>Chat</strong> untuk berkomunikasi langsung dengan pembeli<br>
                        2. Jika masalah terkait pengiriman, cek nomor resi dan lacak paket<br>
                        3. Jika terkait produk, diskusikan solusi (retur, refund, atau penggantian)<br>
                        4. Jika tidak menemukan solusi, hubungi tim support Booklyn
                    </div>
                </div>
            </div>
            
            <div style="margin-top: 32px; padding-top: 24px; border-top: 1px solid #e2e8f0; text-align: center; color: #64748b; font-size: 14px;">
                Butuh bantuan lebih lanjut? Hubungi tim support di <strong>support@booklyn.id</strong> atau <strong>+62 812-3456-7890</strong>
            </div>
        </div>
    </div>
</body>
</html>