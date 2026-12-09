<?php
session_start();
require_once '../config/db.php';

if (isset($_SESSION['ma_nd'])) {
    header("Location: dashboard.php");
    exit();
}

$loi = '';
$ten_dang_nhap = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ten_dang_nhap = trim($_POST['ten_dang_nhap'] ?? $_POST['mssv'] ?? $_POST['username'] ?? '');
    $mat_khau      = (string)($_POST['mat_khau'] ?? $_POST['password'] ?? '');

    if ($ten_dang_nhap === '' || $mat_khau === '') {
        $loi = 'Vui lòng nhập đầy đủ MSSV / tên đăng nhập và mật khẩu.';
    } else {
        $stmt = $conn->prepare("SELECT * FROM nguoi_dung WHERE ten_dang_nhap = ? LIMIT 1");
        $stmt->bind_param("s", $ten_dang_nhap);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) {
            $loi = 'Tài khoản không tồn tại trên hệ thống';
        } else {
            $db_pass = (string)($user['mat_khau'] ?? '');
            $hop_le = password_verify($mat_khau, $db_pass)
                || hash_equals($db_pass, $mat_khau)
                || hash_equals($db_pass, md5($mat_khau));

            if (!$hop_le) {
                $loi = 'Mật khẩu không chính xác.';
            } else {
                $_SESSION['ma_nd']         = (int)$user['ma_nd'];
                $_SESSION['ho_ten']        = $user['ho_ten'];
                $_SESSION['ten_dang_nhap'] = $user['ten_dang_nhap'];
                $_SESSION['vai_tro']       = $user['vai_tro'] ?? 'nguoimuon';

                if (!empty($user['bat_buoc_doi_mk'])) {
                    $_SESSION['bat_buoc_doi_mk'] = 1;
                    header("Location: doi_mat_khau.php");
                    exit();
                }

                header("Location: dashboard.php");
                exit();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng nhập - Hệ thống Quản lý Kho dụng cụ Thể thao</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            background: #f1f5f9;
            font-family: Arial, sans-serif;
            margin: 0;
        }
        .login-card {
            width: 100%;
            max-width: 420px;
            background: #ffffff;
            padding: 32px;
            border-radius: 14px;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.08);
            border: 1px solid #e2e8f0;
        }
        .login-title {
            margin: 0 0 6px;
            font-size: 22px;
            color: #0f172a;
            text-align: center;
        }
        .login-sub {
            margin: 0 0 22px;
            font-size: 13.5px;
            color: #64748b;
            text-align: center;
        }
        .form-group { margin-bottom: 16px; }
        .form-group label {
            display: block;
            font-weight: 600;
            font-size: 13.5px;
            margin-bottom: 6px;
            color: #334155;
        }
        .form-group input {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 14px;
            box-sizing: border-box;
        }
        .form-group input:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }
        .btn-login {
            width: 100%;
            padding: 11px;
            background: #2563eb;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            font-size: 14.5px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-login:hover { background: #1d4ed8; }
        .alert-error {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            padding: 10px 12px;
            border-radius: 8px;
            font-size: 13.5px;
            margin-bottom: 16px;
        }
        .login-footer {
            margin-top: 16px;
            text-align: center;
            font-size: 13px;
            color: #64748b;
        }
        .login-footer a { color: #2563eb; text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
    <div class="login-card">
        <h2 class="login-title">Đăng nhập hệ thống</h2>
        <p class="login-sub">Quản lý Kho dụng cụ Thể thao</p>

        <?php if ($loi !== ''): ?>
            <div class="alert-error"><?= htmlspecialchars($loi, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-group">
                <label for="ten_dang_nhap">MSSV / Tên đăng nhập</label>
                <input type="text" id="ten_dang_nhap" name="ten_dang_nhap"
                       value="<?= htmlspecialchars($ten_dang_nhap, ENT_QUOTES, 'UTF-8') ?>"
                       placeholder="Nhập MSSV hoặc tên đăng nhập" required>
            </div>
            <div class="form-group">
                <label for="mat_khau">Mật khẩu</label>
                <input type="password" id="mat_khau" name="mat_khau" placeholder="Nhập mật khẩu" required>
            </div>
            <button type="submit" class="btn-login">Đăng nhập</button>
        </form>

        <div class="login-footer">
            Chưa có tài khoản? <a href="register.php">Đăng ký ngay</a>
        </div>
    </div>
</body>
</html>