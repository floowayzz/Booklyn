<?php
// booklyn/superadmin/categories.php
require_once '../includes/config.php';
// requireRole('superadmin'); // Pastikan fungsi ini ada di config.php Anda

// Handle Delete
if (isset($_GET['delete'])) {
    $id = mysqli_real_escape_string($conn, $_GET['delete']);
    
    // Cek apakah kategori masih memiliki produk
    $check_query = mysqli_query($conn, "SELECT COUNT(*) as total FROM products WHERE category_id = '$id'");
    $check_result = mysqli_fetch_assoc($check_query);
    
    if ($check_result['total'] > 0) {
        $_SESSION['error'] = "Tidak dapat menghapus kategori! Masih ada " . $check_result['total'] . " produk dalam kategori ini.";
    } else {
        mysqli_query($conn, "DELETE FROM categories WHERE id = '$id'");
        $_SESSION['success'] = "Kategori berhasil dihapus!";
    }
    
    header("Location: categories.php");
    exit();
}

// Handle Add/Edit
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim(mysqli_real_escape_string($conn, $_POST['category_name']));
    
    // Validasi duplikasi nama
    if (isset($_POST['id']) && !empty($_POST['id'])) {
        $id = $_POST['id'];
        
        // Cek apakah ada kategori lain dengan nama yang sama (kecuali kategori yang sedang diedit)
        $check_duplicate = mysqli_query($conn, "SELECT id FROM categories WHERE name = '$name' AND id != '$id'");
    } else {
        // Cek apakah nama kategori sudah ada
        $check_duplicate = mysqli_query($conn, "SELECT id FROM categories WHERE name = '$name'");
    }
    
    if (mysqli_num_rows($check_duplicate) > 0) {
        $_SESSION['error'] = "Kategori dengan nama '$name' sudah ada! Gunakan nama yang berbeda.";
    } else {
        if (isset($_POST['id']) && !empty($_POST['id'])) {
            $id = $_POST['id'];
            mysqli_query($conn, "UPDATE categories SET name = '$name' WHERE id = '$id'");
            $_SESSION['success'] = "Kategori berhasil diperbarui!";
        } else {
            mysqli_query($conn, "INSERT INTO categories (name) VALUES ('$name')");
            $_SESSION['success'] = "Kategori baru berhasil ditambahkan!";
        }
    }
    
    header("Location: categories.php");
    exit();
}

// Ambil semua kategori untuk ditampilkan di dropdown validasi client-side
$all_categories = mysqli_query($conn, "SELECT id, name FROM categories ORDER BY name ASC");
$categories_list = [];
while($cat = mysqli_fetch_assoc($all_categories)) {
    $categories_list[] = $cat;
}

$categories = mysqli_query($conn, "SELECT c.*, (SELECT COUNT(*) FROM products WHERE category_id = c.id) as total_products FROM categories c ORDER BY name ASC");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Categories - Booklyn</title>
    <style>
        :root {
            /* Warna Sidebar (Navy dari Gambar) */
            --sidebar-bg: #1a2235;
            --sidebar-active: #5e5ce6;
            --sidebar-text: #8e9aaf;
            
            /* Warna Konten (Putih sesuai permintaan) */
            --bg-body: #f4f7fe;
            --card-bg: #ffffff;
            --text-main: #2d3436;
            --text-muted: #636e72;
            --accent-green: #2ecc71;
            --border-color: #edf2f7;
            --error-red: #ff4757;
            --error-bg: #fff5f5;
            --warning-yellow: #f39c12;
            --warning-bg: #fff9e6;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', 'Segoe UI', sans-serif; }
        body { background: var(--bg-body); display: flex; min-height: 100vh; color: var(--text-main); }
        
        /* SIDEBAR (Sesuai Gambar) */
        .sidebar { width: 260px; background: var(--sidebar-bg); color: white; position: fixed; height: 100vh; display: flex; flex-direction: column; }
        .logo { padding: 40px 20px; text-align: center; border-bottom: 1px solid rgba(255,255,255,0.05); }
        .logo h2 { font-weight: 800; letter-spacing: 2px; text-transform: uppercase; color: #fff; font-size: 24px; }
        .logo span { font-size: 12px; color: var(--sidebar-text); display: block; margin-top: 5px; }

        .nav-menu { padding: 20px 15px; flex-grow: 1; }
        .nav-item { 
            display: flex; align-items: center; padding: 12px 20px; 
            color: var(--sidebar-text); text-decoration: none; border-radius: 12px; 
            margin-bottom: 10px; transition: 0.3s; font-weight: 500;
        }
        .nav-item:hover { color: white; background: rgba(255,255,255,0.05); }
        .nav-item.active { background: var(--sidebar-active); color: white; box-shadow: 0 4px 15px rgba(94, 92, 230, 0.3); }
        .nav-item i { margin-right: 12px; font-size: 18px; }

        .sidebar-footer { padding: 20px; border-top: 1px solid rgba(255,255,255,0.05); }
        .user-profile { display: flex; align-items: center; gap: 12px; margin-bottom: 20px; }
        .avatar { width: 40px; height: 40px; background: var(--sidebar-active); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: bold; }
        
        /* MAIN CONTENT (Warna Putih/Terang) */
        .main-content { flex: 1; margin-left: 260px; }
        .top-header { background: #ffffff; padding: 20px 40px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 10px rgba(0,0,0,0.02); }
        .top-header h1 { font-size: 22px; font-weight: 700; }

        .btn-add { background: var(--sidebar-active); color: white; border: none; padding: 10px 20px; border-radius: 10px; cursor: pointer; font-weight: 600; transition: 0.3s; }
        .btn-add:hover { opacity: 0.9; transform: translateY(-1px); }
        .btn-add:disabled { opacity: 0.5; cursor: not-allowed; transform: none; }

        .content-area { padding: 30px 40px; }

        /* Pesan Notifikasi */
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 12px;
            border-radius: 10px;
            margin-bottom: 20px;
            border: 1px solid #c3e6cb;
            font-size: 14px;
        }
        
        .error-message {
            background: var(--error-bg);
            color: var(--error-red);
            padding: 12px;
            border-radius: 10px;
            margin-bottom: 20px;
            border: 1px solid #fbd5d5;
            font-size: 14px;
        }

        .warning-message {
            background: var(--warning-bg);
            color: var(--warning-yellow);
            padding: 12px;
            border-radius: 10px;
            margin-bottom: 20px;
            border: 1px solid #ffeeba;
            font-size: 14px;
        }

        /* Kategori Cards */
        .category-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 20px; }
        .cat-card { 
            background: var(--card-bg); border-radius: 16px; padding: 20px; 
            border: 1px solid var(--border-color); transition: 0.3s;
            box-shadow: 0 4px 6px rgba(0,0,0,0.02);
        }
        .cat-card:hover { border-color: var(--sidebar-active); transform: translateY(-3px); box-shadow: 0 10px 20px rgba(0,0,0,0.05); }

        .cat-icon { 
            width: 45px; height: 45px; background: #f0f3ff; 
            border-radius: 10px; display: flex; align-items: center; justify-content: center;
            font-size: 20px; margin-bottom: 15px; color: var(--sidebar-active);
        }

        .cat-name { font-size: 1.1rem; font-weight: 700; color: var(--text-main); }
        .cat-count { color: var(--text-muted); font-size: 0.85rem; display: block; margin-top: 4px; }

        .cat-actions { display: flex; gap: 10px; margin-top: 20px; padding-top: 15px; border-top: 1px solid var(--border-color); }
        .btn-action { flex: 1; padding: 8px; border-radius: 8px; font-size: 0.85rem; text-align: center; font-weight: 600; cursor: pointer; border: none; text-decoration: none; }
        .btn-edit { background: #f0f3ff; color: var(--sidebar-active); }
        .btn-delete { background: #fff5f5; color: var(--error-red); }
        .btn-delete.disabled { 
            opacity: 0.5; 
            cursor: not-allowed; 
            background: #f8f9fa;
            color: #adb5bd;
        }

        /* Modal */
        .modal { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.4); z-index: 1000; align-items: center; justify-content: center; backdrop-filter: blur(4px); }
        .modal-content { background: #fff; padding: 30px; border-radius: 20px; width: 400px; box-shadow: 0 20px 40px rgba(0,0,0,0.1); }
        .form-control { width: 100%; padding: 12px; margin: 10px 0 5px; border: 1px solid #ddd; border-radius: 10px; font-size: 14px; transition: 0.3s; }
        .form-control:focus { border-color: var(--sidebar-active); outline: none; box-shadow: 0 0 0 3px rgba(94, 92, 230, 0.1); }
        .form-control.error { border-color: var(--error-red); }
        .validation-message { font-size: 12px; margin-bottom: 10px; min-height: 20px; }
        .validation-message.error { color: var(--error-red); }
        .validation-message.success { color: var(--accent-green); }
    </style>
</head>
<body>
    <div class="sidebar">
        <div class="logo">
            <h2>Booklyn</h2>
            <span>Super Admin</span>
        </div>
        <nav class="nav-menu">
            <a href="index.php" class="nav-item">📊 Dashboard</a>
            <a href="penjual.php" class="nav-item">👑 Penjual</a>
            <a href="categories.php" class="nav-item active">📂 Categories</a>
            <a href="reports.php" class="nav-item">📈 Reports</a>
            <a href="help.php" class="nav-item">❓ Help</a>
        </nav>
        <div class="sidebar-footer">
            <div class="user-profile">
                <div class="avatar">SU</div>
                <div>
                    <p style="font-size: 14px; font-weight: 600;">Super Admin</p>
                    <p style="font-size: 11px; color: var(--sidebar-text);">Super Admin</p>
                </div>
            </div>
            <a href="../logout.php" class="nav-item" style="margin-bottom:0;">🚪 Sign Out</a>
        </div>
    </div>
    
    <div class="main-content">
        <div class="top-header">
            <h1>Kategori Produk</h1>
            <button onclick="openModal()" class="btn-add">+ Tambah Kategori</button>
        </div>
        
        <div class="content-area">
            <?php if(isset($_SESSION['success'])): ?>
                <div class="success-message">
                    ✅ <?= $_SESSION['success']; unset($_SESSION['success']); ?>
                </div>
            <?php endif; ?>
            
            <?php if(isset($_SESSION['error'])): ?>
                <div class="error-message">
                    ⚠️ <?= $_SESSION['error']; unset($_SESSION['error']); ?>
                </div>
            <?php endif; ?>

            <div class="category-grid">
                <?php while($cat = mysqli_fetch_assoc($categories)): ?>
                <div class="cat-card">
                    <div class="cat-icon">📂</div>
                    <h3 class="cat-name"><?= htmlspecialchars($cat['name']) ?></h3>
                    <span class="cat-count"><?= $cat['total_products'] ?> Produk Terkait</span>
                    
                    <div class="cat-actions">
                        <button onclick="editCategory(<?= $cat['id'] ?>, '<?= htmlspecialchars($cat['name'], ENT_QUOTES) ?>')" class="btn-action btn-edit">Edit</button>
                        
                        <?php if($cat['total_products'] > 0): ?>
                            <button class="btn-action btn-delete disabled" title="Tidak dapat menghapus kategori yang memiliki produk">Hapus</button>
                        <?php else: ?>
                            <a href="?delete=<?= $cat['id'] ?>" class="btn-action btn-delete" onclick="return confirm('Hapus kategori ini?')">Hapus</a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endwhile; ?>
                
                <?php if(mysqli_num_rows($categories) == 0): ?>
                    <div style="grid-column: 1/-1; text-align: center; padding: 40px; color: var(--text-muted);">
                        <p style="font-size: 16px;">Belum ada kategori. Klik tombol "Tambah Kategori" untuk menambahkan.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div id="catModal" class="modal">
        <div class="modal-content">
            <h2 id="modalTitle" style="margin-bottom: 5px;">Tambah Kategori</h2>
            <p style="color: var(--text-muted); font-size: 12px; margin-bottom: 20px;">Masukkan nama kategori baru untuk produk Anda.</p>
            <form method="POST" id="categoryForm">
                <input type="hidden" name="id" id="catId">
                <label style="font-size: 13px; font-weight: 600;">Nama Kategori</label>
                <input type="text" name="category_name" id="catName" class="form-control" placeholder="Contoh: Novel, Teknologi..." required autocomplete="off">
                <div id="validationMessage" class="validation-message"></div>
                
                <div style="display: flex; gap: 10px; margin-top: 20px;">
                    <button type="submit" id="submitBtn" class="btn-add" style="flex: 2;">Simpan Kategori</button>
                    <button type="button" onclick="closeModal()" class="btn-action" style="flex: 1; background: #eee; color: #555;">Batal</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const modal = document.getElementById('catModal');
        const catNameInput = document.getElementById('catName');
        const validationMessage = document.getElementById('validationMessage');
        const submitBtn = document.getElementById('submitBtn');
        const catIdInput = document.getElementById('catId');
        
        // Data kategori dari PHP untuk validasi client-side
        const existingCategories = <?= json_encode($categories_list) ?>;
        
        function checkDuplicate() {
            const currentName = catNameInput.value.trim().toLowerCase();
            const currentId = catIdInput.value;
            
            if (currentName === '') {
                validationMessage.innerHTML = '';
                validationMessage.className = 'validation-message';
                catNameInput.classList.remove('error', 'success');
                submitBtn.disabled = false;
                return;
            }
            
            // Cek apakah ada kategori dengan nama yang sama
            const isDuplicate = existingCategories.some(cat => 
                cat.name.toLowerCase() === currentName && 
                (currentId === '' || cat.id != currentId) // Abaikan jika ini kategori yang sedang diedit
            );
            
            if (isDuplicate) {
                validationMessage.innerHTML = '❌ Nama kategori sudah ada! Gunakan nama yang berbeda.';
                validationMessage.className = 'validation-message error';
                catNameInput.classList.add('error');
                catNameInput.classList.remove('success');
                submitBtn.disabled = true;
            } else {
                validationMessage.innerHTML = '✓ Nama kategori tersedia';
                validationMessage.className = 'validation-message success';
                catNameInput.classList.add('success');
                catNameInput.classList.remove('error');
                submitBtn.disabled = false;
            }
        }
        
        function openModal() {
            document.getElementById('modalTitle').innerText = 'Tambah Kategori';
            document.getElementById('catId').value = '';
            document.getElementById('catName').value = '';
            validationMessage.innerHTML = '';
            validationMessage.className = 'validation-message';
            catNameInput.classList.remove('error', 'success');
            submitBtn.disabled = false;
            modal.style.display = 'flex';
            setTimeout(() => {
                document.getElementById('catName').focus();
            }, 100);
        }

        function editCategory(id, name) {
            document.getElementById('modalTitle').innerText = 'Edit Kategori';
            document.getElementById('catId').value = id;
            document.getElementById('catName').value = decodeHTMLEntities(name);
            validationMessage.innerHTML = '';
            validationMessage.className = 'validation-message';
            catNameInput.classList.remove('error', 'success');
            submitBtn.disabled = false;
            modal.style.display = 'flex';
            setTimeout(() => {
                document.getElementById('catName').focus();
                // Validasi setelah input diisi
                checkDuplicate();
            }, 100);
        }

        function closeModal() { 
            modal.style.display = 'none'; 
        }

        function decodeHTMLEntities(text) {
            const textArea = document.createElement('textarea');
            textArea.innerHTML = text;
            return textArea.value;
        }

        window.onclick = function(event) {
            if (event.target == modal) closeModal();
        }

        // Tutup modal dengan tombol ESC
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape' && modal.style.display === 'flex') {
                closeModal();
            }
        });
        
        // Validasi saat mengetik
        catNameInput.addEventListener('input', checkDuplicate);
        
        // Validasi tambahan saat form disubmit
        document.getElementById('categoryForm').addEventListener('submit', function(e) {
            const currentName = catNameInput.value.trim().toLowerCase();
            const currentId = catIdInput.value;
            
            const isDuplicate = existingCategories.some(cat => 
                cat.name.toLowerCase() === currentName && 
                (currentId === '' || cat.id != currentId)
            );
            
            if (isDuplicate) {
                e.preventDefault();
                validationMessage.innerHTML = '❌ Tidak dapat menyimpan! Nama kategori sudah ada.';
                validationMessage.className = 'validation-message error';
                catNameInput.classList.add('error');
                submitBtn.disabled = true;
            }
        });
    </script>
</body>
</html>