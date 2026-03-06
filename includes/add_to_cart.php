<?php
// ============================================
// FILE: add_to_cart.php - VERSI SUPER SIMPLE
// FUNGSI: Nambahin produk ke keranjang belanja
// ============================================

// 1. HIDUPKIN SESSION
session_start();

// 2. KONEKSI DATABASE (sederhana)
$host = "localhost";
$user = "root";
$pass = "";
$dbname = "booklyn_db";

$koneksi = mysqli_connect($host, $user, $pass, $dbname);
if (!$koneksi) {
    echo "ERROR: Database gak konek!";
    exit;
}

// 3. CEK USER LOGIN
if (!isset($_SESSION['user_id'])) {
    echo "ERROR: Login dulu yaa!";
    exit;
}

// 4. AMBIL DATA DARI FORM
$user_id = $_SESSION['user_id'];
$produk_id = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
$jumlah = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 1;

// 5. VALIDASI SEDERHANA
if ($produk_id < 1 || $jumlah < 1) {
    echo "ERROR: Data produk salah!";
    exit;
}

// 6. CEK PRODUK ADA DI DATABASE
$cek_produk = mysqli_query($koneksi, 
    "SELECT * FROM products WHERE id = $produk_id"
);

if (mysqli_num_rows($cek_produk) == 0) {
    echo "ERROR: Produk tidak ditemukan!";
    exit;
}

$produk = mysqli_fetch_assoc($cek_produk);

// 7. CEK STOK CUKUP APA ENGGA
if ($produk['stock'] < $jumlah) {
    echo "ERROR: Stok cuma ada " . $produk['stock'] . "!";
    exit;
}

// 8. CEK PRODUK SUDAH ADA DI KERANJANG
$cek_keranjang = mysqli_query($koneksi,
    "SELECT * FROM cart_items 
     WHERE buyer_id = $user_id AND product_id = $produk_id"
);

// 9. PROSES TAMBAH/UPDATE KERANJANG
if (mysqli_num_rows($cek_keranjang) > 0) {
    // UPDATE jumlah
    $item = mysqli_fetch_assoc($cek_keranjang);
    $jumlah_baru = $item['quantity'] + $jumlah;
    
    mysqli_query($koneksi,
        "UPDATE cart_items 
         SET quantity = $jumlah_baru 
         WHERE id = " . $item['id']
    );
    $pesan = "Jumlah produk diupdate!";
} else {
    // TAMBAH BARU
    mysqli_query($koneksi,
        "INSERT INTO cart_items (buyer_id, product_id, quantity) 
         VALUES ($user_id, $produk_id, $jumlah)"
    );
    $pesan = "Produk ditambahkan ke keranjang!";
}

// 10. HITUNG TOTAL KERANJANG
$hitung = mysqli_query($koneksi,
    "SELECT SUM(quantity) as total 
     FROM cart_items 
     WHERE buyer_id = $user_id"
);
$total = mysqli_fetch_assoc($hitung);

// 11. SIMPAN KE SESSION
$_SESSION['cart_count'] = $total['total'] ?? 0;

// 12. KASIH PESAN SUKSES
$_SESSION['success_msg'] = $pesan;

// 13. BALIK KE HALAMAN SEBELUMNYA
header("Location: " . $_SERVER['HTTP_REFERER']);
exit;
?>