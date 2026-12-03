<?php
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['ma_nd'])) {
    header("Location: login.php");
    exit();
}

$ma_nd = (int)$_SESSION['ma_nd'];
$loi = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mk_moi = trim($_POST['mat_khau_moi'] ?? '');
    $mk_xac_nhan = trim($_POST['xac_nhan_mat_khau'] ?? '');

    if (strlen($mk_moi) < 6) {
        $loi = 'Mật khẩu mới phải có ít nhất 6 ký tự.';
    } elseif ($mk_moi !== $mk_xac_nhan) {
        $loi = 'Mật khẩu xác nhận không khớp.';
    } else {
        $hash = password_hash($mk_moi, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE nguoi_dung SET mat_khau = ?, bat_buoc_doi_mk = 0 WHERE ma_nd = ?");
        $stmt->bind_param("si", $hash, $ma_nd);
        if ($stmt->execute()) {
            $stmt->close();
            unset($_SESSION['bat_buoc_doi_mk']);
            header("Location: dashboard.php");
            exit();
        }
        $loi = 'Lỗi cập nhật mật khẩu: ' . $conn->error;
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đổi mật khẩu bắt buộc - Hệ thống Quản lý Kho dụng cụ Thể thao</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="login-page">

    <div class="login-top-brand">
        <div class="brand-icon"><i class="fa-solid fa-bolt"></i></div>
        <div class="brand-text">
            Hệ thống Quản lý<br>
            Kho dụng cụ<br>
            Thể thao
        </div>
    </div>

    <div class="login-wrapper">
        <div class="login-card">
            <h1 class="login-title">Đổi mật khẩu mới</h1>
            <p class="login-sub">
                Tài khoản <strong><?= htmlspecialchars($_SESSION['ten_dang_nhap'], ENT_QUOTES, 'UTF-8') ?></strong> vừa được cấp lại mật khẩu tạm thời. Vui lòng thiết lập mật khẩu mới để tiếp tục.
            </p>

            <form method="POST" action="">
                <div class="form-group">
                    <label for="mat_khau_moi">Mật khẩu mới (tối thiểu 6 ký tự)</label>
                    <input type="password" id="mat_khau_moi" name="mat_khau_moi" placeholder="Nhập mật khẩu mới" required>
                </div>

                <div class="form-group">
                    <label for="xac_nhan_mat_khau">Xác nhận mật khẩu mới</label>
                    <input type="password" id="xac_nhan_mat_khau" name="xac_nhan_mat_khau" placeholder="Nhập lại mật khẩu mới" required>
                </div>

                <button type="submit" class="btn-login">Lưu mật khẩu &amp; Vào hệ thống</button>
                <div style="text-align:center; margin-top:14px;">
                    <a href="logout.php" style="color:#64748b; text-decoration:none; font-size:13px;">Đăng xuất</a>
                </div>
            </form>
        </div>

        <?php if ($loi !== ''): ?>
            <div class="login-alert-box">
                <div class="login-alert-title">KHÔNG THỂ ĐỔI MẬT KHẨU</div>
                <div class="login-alert-msg"><?= htmlspecialchars($loi, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        <?php endif; ?>
    </div>

</body>
</html>