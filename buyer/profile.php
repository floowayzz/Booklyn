<?php
// profile.php - Halaman Profil Pengguna (Pembeli)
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

// Ambil data user dari database
$query = "SELECT * FROM users WHERE id = $user_id";
$result = mysqli_query($conn, $query);
$user = mysqli_fetch_assoc($result);

$user_full_name = $user['full_name'] ?? 'User';
$user_email = $user['email'] ?? '';
$user_phone = $user['phone'] ?? '';
$user_address = $user['address'] ?? '';
$user_avatar = $user['avatar'] ?? ''; // Note: Kolom avatar tidak ada di struktur, perlu ditambahkan
$user_created = $user['created_at'] ?? date('Y-m-d H:i:s');

// Hitung total pesanan (untuk statistik)
$total_orders = 0;
$orders_query = mysqli_query($conn, "SELECT COUNT(*) as total FROM orders WHERE buyer_id = $user_id");
if ($orders_query) {
    $orders_data = mysqli_fetch_assoc($orders_query);
    $total_orders = $orders_data['total'] ?? 0;
}

$completed_orders = 0;
$completed_query = mysqli_query($conn, "SELECT COUNT(*) as total FROM orders WHERE buyer_id = $user_id AND status = 'completed'");
if ($completed_query) {
    $completed_data = mysqli_fetch_assoc($completed_query);
    $completed_orders = $completed_data['total'] ?? 0;
}

// Proses update profil
$success_msg = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $full_name = mysqli_real_escape_string($conn, $_POST['full_name']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $phone = mysqli_real_escape_string($conn, $_POST['phone']);
    $address = mysqli_real_escape_string($conn, $_POST['address']);
    
    // Validasi email
    $check_email = mysqli_query($conn, "SELECT id FROM users WHERE email = '$email' AND id != $user_id");
    if (mysqli_num_rows($check_email) > 0) {
        $error_msg = "Email sudah digunakan oleh pengguna lain.";
    } else {
        // Upload avatar jika ada (perlu membuat folder uploads/avatars/)
        if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] == 0) {
            $allowed_types = ['image/jpeg', 'image/png', 'image/jpg'];
            $file_type = $_FILES['avatar']['type'];
            $file_size = $_FILES['avatar']['size'];
            
            // Cek ukuran file (max 2MB)
            if ($file_size > 2 * 1024 * 1024) {
                $error_msg = "Ukuran file terlalu besar. Maksimal 2MB.";
            } elseif (in_array($file_type, $allowed_types)) {
                $upload_dir = 'uploads/avatars/';
                
                // Buat direktori jika belum ada
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_ext = pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION);
                $new_filename = 'avatar_' . $user_id . '_' . time() . '.' . $file_ext;
                $upload_path = $upload_dir . $new_filename;
                
                if (move_uploaded_file($_FILES['avatar']['tmp_name'], $upload_path)) {
                    // Hapus avatar lama jika ada
                    if (!empty($user_avatar) && file_exists($user_avatar)) {
                        unlink($user_avatar);
                    }
                    $avatar_path = $upload_path;
                    
                    // Update dengan avatar (perlu menambahkan kolom avatar ke tabel users)
                    $update_query = "UPDATE users SET 
                                    full_name = '$full_name',
                                    email = '$email',
                                    phone = '$phone',
                                    address = '$address',
                                    avatar = '$avatar_path'
                                    WHERE id = $user_id";
                }
            } else {
                $error_msg = "Format file tidak didukung. Gunakan JPG atau PNG.";
            }
        } else {
            // Update tanpa avatar
            $update_query = "UPDATE users SET 
                            full_name = '$full_name',
                            email = '$email',
                            phone = '$phone',
                            address = '$address'
                            WHERE id = $user_id";
        }
        
        if (empty($error_msg) && isset($update_query)) {
            if (mysqli_query($conn, $update_query)) {
                $success_msg = "Profil berhasil diperbarui!";
                
                // Refresh data user
                $result = mysqli_query($conn, "SELECT * FROM users WHERE id = $user_id");
                $user = mysqli_fetch_assoc($result);
                $user_full_name = $user['full_name'] ?? 'User';
                $user_email = $user['email'] ?? '';
                $user_phone = $user['phone'] ?? '';
                $user_address = $user['address'] ?? '';
                if (isset($avatar_path)) {
                    $user_avatar = $avatar_path;
                }
            } else {
                $error_msg = "Gagal memperbarui profil: " . mysqli_error($conn);
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Saya - Booklyn</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #f8fafc;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .container {
            max-width: 800px;
            width: 100%;
        }

        /* Alert */
        .alert {
            padding: 16px 20px;
            border-radius: 16px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 14px;
            font-weight: 500;
            animation: slideDown 0.3s ease;
            background: white;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }

        @keyframes slideDown {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .alert-success {
            border-left: 5px solid #22c55e;
            color: #166534;
        }

        .alert-error {
            border-left: 5px solid #ef4444;
            color: #991b1b;
        }

        /* Card */
        .card {
            background: white;
            border-radius: 32px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.08);
            overflow: hidden;
        }

        /* Header Card */
        .card-header {
            padding: 24px 32px;
            border-bottom: 1px solid #edf2f7;
            display: flex;
            align-items: center;
            gap: 20px;
            background: white;
        }

        .back-btn {
            width: 44px;
            height: 44px;
            border-radius: 14px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            color: #475569;
            font-size: 20px;
        }

        .back-btn:hover {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }

        .card-header h2 {
            font-size: 24px;
            font-weight: 700;
            color: #1e293b;
            margin: 0;
        }

        /* Profile Avatar Section */
        .avatar-section {
            padding: 40px 32px 30px;
            text-align: center;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .avatar-wrapper {
            position: relative;
            width: 140px;
            height: 140px;
            margin: 0 auto 20px;
        }

        .profile-avatar {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 56px;
            font-weight: bold;
            color: #667eea;
            border: 4px solid rgba(255,255,255,0.5);
            overflow: hidden;
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
        }

        .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .camera-icon {
            position: absolute;
            bottom: 5px;
            right: 5px;
            width: 40px;
            height: 40px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #667eea;
            cursor: pointer;
            box-shadow: 0 4px 10px rgba(0,0,0,0.15);
            transition: all 0.3s ease;
            border: 3px solid white;
            font-size: 18px;
        }

        .camera-icon:hover {
            background: #f0f0f0;
            transform: scale(1.1);
        }

        #avatarInput {
            display: none;
        }

        .avatar-section h3 {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .avatar-section p {
            opacity: 0.95;
            font-size: 15px;
            margin-bottom: 15px;
        }

        .avatar-section p i {
            margin-right: 8px;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            padding: 25px 32px;
            background: white;
            border-bottom: 1px solid #edf2f7;
        }

        .stat-item {
            text-align: center;
            padding: 15px;
            background: #f8fafc;
            border-radius: 20px;
            transition: all 0.3s ease;
        }

        .stat-item:hover {
            background: #f1f5f9;
            transform: translateY(-3px);
        }

        .stat-icon {
            font-size: 24px;
            color: #667eea;
            margin-bottom: 10px;
        }

        .stat-value {
            font-size: 28px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 13px;
            color: #64748b;
            font-weight: 500;
        }

        /* Form Section */
        .form-section {
            padding: 32px;
            background: white;
        }

        .form-group {
            margin-bottom: 24px;
        }

        .form-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #475569;
            margin-bottom: 8px;
        }

        .form-label i {
            margin-right: 8px;
            color: #667eea;
            width: 18px;
        }

        .input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }

        .input-icon {
            position: absolute;
            left: 16px;
            color: #94a3b8;
            font-size: 16px;
        }

        .form-control {
            width: 100%;
            padding: 16px 16px 16px 48px;
            border: 2px solid #e2e8f0;
            border-radius: 16px;
            font-size: 15px;
            transition: all 0.3s ease;
            background: #f8fafc;
        }

        .form-control:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
        }

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
            padding-top: 16px;
        }

        /* Member Badge */
        .member-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 20px;
            background: rgba(255,255,255,0.2);
            border-radius: 50px;
            font-size: 13px;
            font-weight: 500;
            backdrop-filter: blur(5px);
            border: 1px solid rgba(255,255,255,0.3);
        }

        /* Button Save */
        .btn-save {
            width: 100%;
            padding: 18px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 20px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
        }

        .btn-save:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }

        .btn-save i {
            font-size: 18px;
        }

        /* Loading State */
        .btn-save.loading {
            opacity: 0.7;
            pointer-events: none;
        }

        .btn-save.loading i {
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        /* Responsive */
        @media (max-width: 640px) {
            body {
                padding: 10px;
            }

            .card-header {
                padding: 20px;
            }

            .avatar-section {
                padding: 30px 20px 20px;
            }

            .avatar-wrapper {
                width: 110px;
                height: 110px;
            }

            .profile-avatar {
                font-size: 44px;
            }

            .avatar-section h3 {
                font-size: 22px;
            }

            .stats-grid {
                grid-template-columns: 1fr;
                gap: 15px;
                padding: 20px;
            }

            .form-section {
                padding: 24px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Alert Messages -->
        <?php if (!empty($success_msg)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <span><?= $success_msg ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($error_msg)): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <span><?= $error_msg ?></span>
            </div>
        <?php endif; ?>

        <!-- Profile Card -->
        <div class="card">
            <!-- Header dengan Back Button ke Dashboard -->
            <div class="card-header">
                <a href="dashboard.php" class="back-btn">
                    <i class="fas fa-arrow-left"></i>
                </a>
                <h2>Profil Saya</h2>
            </div>

            <form method="POST" enctype="multipart/form-data" id="profileForm">
                <!-- Avatar Section -->
                <div class="avatar-section">
                    <div class="avatar-wrapper">
                        <div class="profile-avatar" id="avatarPreview">
                            <?php if (!empty($user_avatar) && file_exists($user_avatar)): ?>
                                <img src="<?= $user_avatar ?>" alt="Avatar">
                            <?php else: ?>
                                <?= strtoupper(substr($user_full_name, 0, 1)) ?>
                            <?php endif; ?>
                        </div>
                        <label for="avatarInput" class="camera-icon">
                            <i class="fas fa-camera"></i>
                        </label>
                        <input type="file" id="avatarInput" name="avatar" accept="image/*" onchange="previewAvatar(this)">
                    </div>
                    <h3><?= htmlspecialchars($user_full_name) ?></h3>
                    <p><i class="fas fa-envelope"></i> <?= htmlspecialchars($user_email) ?></p>
                    <div class="member-badge">
                        <i class="fas fa-calendar-alt"></i>
                        Member sejak <?= date('d F Y', strtotime($user_created)) ?>
                    </div>
                </div>

                <!-- Stats Grid -->
                <div class="stats-grid">
                    <div class="stat-item">
                        <div class="stat-icon"><i class="fas fa-shopping-bag"></i></div>
                        <div class="stat-value"><?= $total_orders ?></div>
                        <div class="stat-label">Total Pesanan</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
                        <div class="stat-value"><?= $completed_orders ?></div>
                        <div class="stat-label">Selesai</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-icon"><i class="fas fa-star"></i></div>
                        <div class="stat-value">
                            <?php 
                                if ($total_orders > 0) {
                                    $rating = round(($completed_orders / $total_orders) * 5, 1);
                                    echo $rating;
                                } else {
                                    echo '0';
                                }
                            ?>
                        </div>
                        <div class="stat-label">Rating</div>
                    </div>
                </div>

                <!-- Form Section -->
                <div class="form-section">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-user"></i> Nama Lengkap
                        </label>
                        <div class="input-wrapper">
                            <i class="fas fa-user input-icon"></i>
                            <input type="text" name="full_name" class="form-control" 
                                   value="<?= htmlspecialchars($user_full_name) ?>" 
                                   required placeholder="Masukkan nama lengkap">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-envelope"></i> Email
                        </label>
                        <div class="input-wrapper">
                            <i class="fas fa-envelope input-icon"></i>
                            <input type="email" name="email" class="form-control" 
                                   value="<?= htmlspecialchars($user_email) ?>" 
                                   required placeholder="Masukkan email">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-phone"></i> No. Telepon
                        </label>
                        <div class="input-wrapper">
                            <i class="fas fa-phone input-icon"></i>
                            <input type="text" name="phone" class="form-control" 
                                   value="<?= htmlspecialchars($user_phone) ?>" 
                                   placeholder="Masukkan nomor telepon"
                                   oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-map-marker-alt"></i> Alamat
                        </label>
                        <div class="input-wrapper">
                            <i class="fas fa-map-marker-alt input-icon" style="top: 16px;"></i>
                            <textarea name="address" class="form-control" 
                                      placeholder="Masukkan alamat lengkap"><?= htmlspecialchars($user_address) ?></textarea>
                        </div>
                    </div>

                    <button type="submit" name="update_profile" class="btn-save" id="saveBtn">
                        <i class="fas fa-save"></i>
                        <span>Simpan Perubahan</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function previewAvatar(input) {
            if (input.files && input.files[0]) {
                const file = input.files[0];
                
                // Validasi ukuran file (max 2MB)
                if (file.size > 2 * 1024 * 1024) {
                    alert('Ukuran file terlalu besar. Maksimal 2MB.');
                    input.value = '';
                    return;
                }
                
                // Validasi tipe file
                if (!file.type.match('image.*')) {
                    alert('File harus berupa gambar.');
                    input.value = '';
                    return;
                }
                
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    const avatarPreview = document.getElementById('avatarPreview');
                    
                    // Cek apakah sudah ada img atau masih text
                    if (avatarPreview.querySelector('img')) {
                        avatarPreview.querySelector('img').src = e.target.result;
                    } else {
                        avatarPreview.innerHTML = `<img src="${e.target.result}" style="width:100%; height:100%; object-fit:cover;">`;
                    }
                }
                
                reader.readAsDataURL(file);
            }
        }

        // Auto hide alert setelah 3 detik
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 3000);

        // Loading state on form submit
        document.getElementById('profileForm').addEventListener('submit', function(e) {
            const saveBtn = document.getElementById('saveBtn');
            saveBtn.classList.add('loading');
            saveBtn.innerHTML = '<i class="fas fa-spinner"></i><span>Menyimpan...</span>';
        });
    </script>
</body>
</html>