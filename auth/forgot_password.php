<?php
session_start();

// Koneksi database
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "booklyn";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}

// ==================== CEK DAN IMPORT PHPMailer ====================
$phpmailer_loaded = false;

// Cek beberapa lokasi yang mungkin
$possible_paths = [
    __DIR__ . '/phpmailer/src/',           // Di folder auth/phpmailer/
    __DIR__ . '/../phpmailer/src/',        // Di folder booklyn/phpmailer/
    __DIR__ . '/../../phpmailer/src/',     // Di parent folder
    'C:/laragon/www/booklyn/phpmailer/src/' // Absolute path
];

foreach ($possible_paths as $path) {
    $exception_file = $path . 'Exception.php';
    $phpmailer_file = $path . 'PHPMailer.php';
    
    if (file_exists($exception_file) && file_exists($phpmailer_file)) {
        require_once $exception_file;
        require_once $phpmailer_file;
        require_once $path . 'SMTP.php';
        $phpmailer_loaded = true;
        break;
    }
}

if (!$phpmailer_loaded) {
    // Jika tidak ditemukan, tampilkan pesan error yang jelas
    die("
        <!DOCTYPE html>
        <html>
        <head>
            <title>Error - PHPMailer Tidak Ditemukan</title>
            <style>
                body { font-family: Arial, sans-serif; padding: 40px; text-align: center; }
                .error-box { 
                    background: #fff0f0; 
                    border: 2px solid #ff4444; 
                    border-radius: 10px; 
                    padding: 30px; 
                    max-width: 600px; 
                    margin: 0 auto;
                }
                .path-list { text-align: left; margin: 20px 0; }
                code { background: #f5f5f5; padding: 2px 5px; border-radius: 3px; }
            </style>
        </head>
        <body>
            <div class='error-box'>
                <h2 style='color:#ff4444;'>PHPMailer Tidak Ditemukan!</h2>
                <p>Folder PHPMailer tidak ditemukan di lokasi yang diharapkan.</p>
                
                <div class='path-list'>
                    <p><strong>Folder yang dicari:</strong></p>
                    <ul>
                        <li><code>" . __DIR__ . "/phpmailer/</code></li>
                        <li><code>" . dirname(__DIR__) . "/phpmailer/</code></li>
                        <li><code>C:/laragon/www/booklyn/phpmailer/</code></li>
                    </ul>
                </div>
                
                <p><strong>Solusi:</strong></p>
                <ol style='text-align: left; display: inline-block;'>
                    <li>Download PHPMailer dari: 
                        <a href='https://github.com/PHPMailer/PHPMailer/archive/refs/heads/master.zip' target='_blank'>
                            https://github.com/PHPMailer/PHPMailer
                        </a>
                    </li>
                    <li>Extract file ZIP</li>
                    <li>Rename folder dari <code>PHPMailer-master</code> menjadi <code>phpmailer</code></li>
                    <li>Pindahkan folder <code>phpmailer</code> ke salah satu lokasi di atas</li>
                </ol>
                
                <p style='margin-top: 20px;'>
                    <button onclick='window.location.reload()' style='padding: 10px 20px; background: #4CAF50; color: white; border: none; border-radius: 5px; cursor: pointer;'>
                        Refresh Setelah Menginstal
                    </button>
                </p>
            </div>
        </body>
        </html>
    ");
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Initialize session step if not set
if (!isset($_SESSION['reset_step'])) {
    $_SESSION['reset_step'] = 1;
}

// Handle resend OTP request
if (isset($_GET['resend']) && $_GET['resend'] == 'true' && isset($_SESSION['reset_email'])) {
    $email = $_SESSION['reset_email'];
    
    // Generate new OTP
    $otp = rand(100000, 999999);
    
    // Update session
    $_SESSION['otp'] = $otp;
    $_SESSION['otp_time'] = time();
    
    // Kirim email
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'smknhumas1@gmail.com';
        $mail->Password = 'cksn dcgo xacf srcw';
        $mail->SMTPSecure = 'tls';
        $mail->Port = 587;
        
        $mail->setFrom('smknhumas1@gmail.com', 'Booklyn');
        $mail->addAddress($email);
        
        $mail->isHTML(true);
        $mail->Subject = 'Kode OTP Reset Password (Resend)';
        $mail->Body = "Halo,<br>Ini adalah kode verifikasi baru untuk reset password kamu: <b>$otp</b><br>Kode ini berlaku 5 menit.";
        
        $mail->send();
        echo "<script>alert('Kode OTP baru sudah dikirim ke email');</script>";
    } catch (Exception $e) {
        echo "<script>alert('Email gagal dikirim. Error: {$mail->ErrorInfo}');</script>";
    }
}

// Step 1: Kirim kode OTP ke email user
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['verify_email'])) {
    $email = trim($_POST['email']);

    // Validasi format email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo "<script>alert('Format email tidak valid');</script>";
    } else {
        // Cek email di database
        $stmt = $conn->prepare("SELECT id FROM users WHERE email=?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            // Generate kode OTP
            $otp = rand(100000, 999999);

            // Simpan OTP dan email di session
            $_SESSION['reset_email'] = $email;
            $_SESSION['otp'] = $otp;
            $_SESSION['otp_time'] = time(); // simpan waktu OTP dibuat
            $_SESSION['reset_step'] = 2; // Move to OTP verification step

            // Kirim email
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host = 'smtp.gmail.com';
                $mail->SMTPAuth = true;
                $mail->Username = 'smknhumas1@gmail.com';
                $mail->Password = 'cksn dcgo xacf srcw';
                $mail->SMTPSecure = 'tls';
                $mail->Port = 587;

                $mail->setFrom('smknhumas1@gmail.com', 'Booklyn');
                $mail->addAddress($email);

                $mail->isHTML(true);
                $mail->Subject = 'Kode OTP Reset Password';
                $mail->Body = "Halo,<br>Ini adalah kode verifikasi reset password kamu: <b>$otp</b><br>Kode ini berlaku 5 menit.";

                if ($mail->send()) {
                    echo "<script>alert('Kode OTP sudah dikirim ke email');</script>";
                } else {
                    echo "<script>alert('Email gagal dikirim. Silakan coba lagi.');</script>";
                    $_SESSION['reset_step'] = 1; // Kembali ke step 1 jika gagal
                }
            } catch (Exception $e) {
                echo "<script>alert('Error: {$mail->ErrorInfo}');</script>";
                $_SESSION['reset_step'] = 1; // Kembali ke step 1 jika error
            }
        } else {
            echo "<script>alert('Email tidak terdaftar di sistem');</script>";
        }
        $stmt->close();
    }
}

// Step 2: Verifikasi kode OTP
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['verify_code'])) {
    $otp_input = trim($_POST['otp']);
    
    if (empty($otp_input)) {
        echo "<script>alert('Masukkan kode OTP');</script>";
    } elseif (isset($_SESSION['otp']) && isset($_SESSION['otp_time'])) {
        $current_time = time();
        $time_diff = $current_time - $_SESSION['otp_time'];
        
        if ($time_diff <= 300) { // 5 menit = 300 detik
            if ($_SESSION['otp'] == $otp_input) {
                $_SESSION['reset_step'] = 3; // lanjut ke reset password
                echo "<script>alert('Kode OTP benar. Silakan buat password baru.');</script>";
            } else {
                echo "<script>alert('Kode OTP salah');</script>";
            }
        } else {
            echo "<script>alert('Kode OTP sudah kadaluarsa. Silakan minta kode baru.');</script>";
            $_SESSION['reset_step'] = 1; // Kembali ke awal
            unset($_SESSION['otp'], $_SESSION['otp_time']);
        }
    } else {
        echo "<script>alert('Sesi OTP tidak valid. Silakan mulai ulang.');</script>";
        $_SESSION['reset_step'] = 1;
    }
}

// Step 3: Reset Password
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['reset_password'])) {
    $new_password = trim($_POST['new_password']);
    $confirm_password = trim($_POST['confirm_password']);
    $email = $_SESSION['reset_email'] ?? '';

    if (!empty($email)) {
        // Validasi password
        if (strlen($new_password) < 6) {
            echo "<script>alert('Password minimal 6 karakter');</script>";
        } elseif ($new_password !== $confirm_password) {
            echo "<script>alert('Password baru dan konfirmasi tidak cocok');</script>";
        } else {
            $hash = password_hash($new_password, PASSWORD_BCRYPT);
            $stmt = $conn->prepare("UPDATE users SET password=? WHERE email=?");
            $stmt->bind_param("ss", $hash, $email);

            if ($stmt->execute()) {
                // Hapus semua session terkait reset password
                unset($_SESSION['reset_email'], $_SESSION['otp'], $_SESSION['otp_time'], $_SESSION['reset_step']);
                
                echo "<script>
                        alert('Password berhasil diubah!');
                        window.location.href = 'login.php';
                      </script>";
                exit;
            } else {
                echo "<script>alert('Gagal mengubah password. Silakan coba lagi.');</script>";
            }
            $stmt->close();
        }
    } else {
        echo "<script>alert('Sesi tidak valid. Silakan mulai ulang.');</script>";
        $_SESSION['reset_step'] = 1;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password</title>
    <link rel="website icon" type="image/png" href="asset/logo.png">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #8800ffff;
            --primary-light: #7301ffb7;
            --background-gradient-start: #E1BEE7;
            --background-gradient-end: #EDE7F6;
            --text-color: #333333;
            --light-text-color: #616161;
            --border-color: #E0E0E0;
            --shadow-color: rgba(0, 0, 0, 0.15);
            --error-color: #ff4444;
            --success-color: #4CAF50;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        body {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            background: linear-gradient(135deg, var(--background-gradient-start) 0%, var(--background-gradient-end) 100%);
            padding: 20px;
            color: var(--text-color);
        }

        .form-container {
            background-color: #ffffff;
            padding: 50px 40px;
            border-radius: 15px;
            box-shadow: 0 10px 30px var(--shadow-color);
            width: 100%;
            max-width: 450px;
            text-align: center;
            transition: all 0.3s ease-in-out;
        }

        .form-container h2 {
            font-size: 2em;
            color: var(--primary-color);
            font-weight: 700;
            margin-bottom: 10px;
        }

        .subtitle {
            color: var(--light-text-color);
            margin-bottom: 30px;
            font-size: 0.95em;
        }

        .input-field {
            width: 100%;
            padding: 14px 18px;
            margin-bottom: 20px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-size: 1em;
            background-color: #ffffff;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }

        .input-field:focus {
            border-color: var(--primary-light);
            box-shadow: 0 0 0 3px rgba(156, 39, 176, 0.2);
            outline: none;
        }

        .input-field::placeholder {
            color: var(--light-text-color);
        }

        .btn,
        .btn-back {
            width: 100%;
            padding: 15px;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            font-size: 1.1em;
            cursor: pointer;
            font-weight: 600;
            letter-spacing: 0.5px;
            transition: background-color 0.3s ease, transform 0.2s ease;
            margin-bottom: 10px;
        }

        .btn {
            background-color: var(--primary-color);
        }

        .btn:hover {
            background-color: var(--primary-light);
            transform: translateY(-2px);
        }

        .btn-back {
            background-color: #6c757d;
            margin-top: 10px;
        }

        .btn-back:hover {
            background-color: #5a6268;
            transform: translateY(-2px);
        }

        .info-text {
            font-size: 0.85em;
            color: var(--light-text-color);
            margin-top: 10px;
            font-style: italic;
        }

        .step-indicator {
            display: flex;
            justify-content: center;
            margin-bottom: 20px;
        }

        .step {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background-color: var(--border-color);
            color: var(--light-text-color);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 10px;
            font-weight: bold;
        }

        .step.active {
            background-color: var(--primary-color);
            color: white;
        }

        /* Responsive Design */
        @media (max-width: 480px) {
            .form-container {
                padding: 35px 25px;
            }

            .form-container h2 {
                font-size: 1.8em;
                margin-bottom: 25px;
            }

            .input-field {
                padding: 12px 15px;
                font-size: 0.95em;
            }

            .btn,
            .btn-back {
                padding: 12px;
                font-size: 1em;
            }
        }
    </style>
</head>
<body>
    <div class="form-container">
        <div class="step-indicator">
            <div class="step <?= ($_SESSION['reset_step'] == 1) ? 'active' : '' ?>">1</div>
            <div class="step <?= ($_SESSION['reset_step'] == 2) ? 'active' : '' ?>">2</div>
            <div class="step <?= ($_SESSION['reset_step'] == 3) ? 'active' : '' ?>">3</div>
        </div>
        
        <?php if ($_SESSION['reset_step'] == 1) { ?>
            <!-- Step 1: Form untuk verifikasi email -->
            <h2>Forgot Password?</h2>
            <p class="subtitle">Enter your email to receive an OTP.</p>
            <form method="POST">
                <input type="email" name="email" placeholder="Enter your email" class="input-field" required>
                <button type="submit" name="verify_email" class="btn">Send OTP</button>
            </form>
            <button type="button" class="btn-back" onclick="window.location.href='login.php'">Back to Login</button>
            
        <?php } elseif ($_SESSION['reset_step'] == 2) { ?>
            <!-- Step 2: Form untuk verifikasi OTP -->
            <h2>Verify OTP</h2>
            <p class="subtitle">A 6-digit code has been sent to <?= htmlspecialchars($_SESSION['reset_email'] ?? 'your email') ?></p>
            <form method="POST">
                <input type="text" name="otp" placeholder="Enter 6-digit OTP" class="input-field" required maxlength="6" pattern="\d{6}">
                <button type="submit" name="verify_code" class="btn">Verify Code</button>
            </form>
            <button type="button" class="btn-back" onclick="window.location.href='forgot_password.php?resend=true'">Resend OTP</button>
            <p class="info-text">OTP berlaku 5 menit</p>
            
        <?php } elseif ($_SESSION['reset_step'] == 3) { ?>
            <!-- Step 3: Form untuk reset password -->
            <h2>Reset Your Password</h2>
            <p class="subtitle">Enter your new password below.</p>
            <form method="POST">
                <input type="password" name="new_password" placeholder="New Password (min. 6 characters)" class="input-field" required minlength="6">
                <input type="password" name="confirm_password" placeholder="Confirm New Password" class="input-field" required minlength="6">
                <button type="submit" name="reset_password" class="btn">Change Password</button>
            </form>
        <?php } ?>
    </div>
</body>
</html>