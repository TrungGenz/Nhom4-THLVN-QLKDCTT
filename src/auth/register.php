<?php
session_start();
require_once '../config/db.php';

if (isset($_SESSION['ma_nd'])) {
    header("Location: dashboard.php");
    exit();
}

$alert_title = '';
$alert_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ho_ten = trim($_POST['ho_ten'] ?? '');
    $ten_dang_nhap = trim($_POST['ten_dang_nhap'] ?? '');
    $mat_khau = trim($_POST['mat_khau'] ?? '');

    if ($ho_ten === '' || $ten_dang_nhap === '' || $mat_khau === '') {
        $alert_title = 'THIẾU THÔNG TIN ĐĂNG KÝ';
        $alert_msg = 'Vui lòng nhập đầy đủ họ tên, tài khoản và mật khẩu.';
    } else {
        $check = $conn->prepare("SELECT ma_nd FROM nguoi_dung WHERE ten_dang_nhap = ? LIMIT 1");
        $check->bind_param("s", $ten_dang_nhap);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $alert_title = 'ĐĂNG KÝ THẤT BẠI';
            $alert_msg = 'Tên đăng nhập đã tồn tại. Vui lòng chọn tên đăng nhập khác!';
        } else {
            $vai_tro = 'nguoimuon';
            $stmt = $conn->prepare("INSERT INTO nguoi_dung (ho_ten, ten_dang_nhap, mat_khau, vai_tro) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssss", $ho_ten, $ten_dang_nhap, $mat_khau, $vai_tro);

            if ($stmt->execute()) {
                $alert_title = 'ĐĂNG KÝ THÀNH CÔNG';
                $alert_msg = 'Tạo tài khoản thành công. Bạn có thể quay lại trang đăng nhập ngay!';
                $_POST = [];
            } else {
                $alert_title = 'ĐĂNG KÝ THẤT BẠI';
                $alert_msg = 'Có lỗi xảy ra trong quá trình tạo tài khoản. Vui lòng thử lại!';
            }
            $stmt->close();
        }
        $check->close();
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng ký tài khoản - Quản lý Kho dụng cụ Thể thao</title>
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
            <h1 class="login-title">Đăng ký tài khoản</h1>
            <p class="login-sub">Tạo tài khoản sinh viên để tra cứu và mượn dụng cụ thể thao.</p>

            <form method="POST" action="">
                <div class="form-group">
                    <label for="ho_ten">Họ và tên</label>
                    <input type="text" id="ho_ten" name="ho_ten"
                           placeholder="Nhập họ và tên"
                           value="<?php echo htmlspecialchars($_POST['ho_ten'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                </div>

                <div class="form-group">
                    <label for="ten_dang_nhap">Tài khoản</label>
                    <input type="text" id="ten_dang_nhap" name="ten_dang_nhap"
                           placeholder="Tên đăng nhập / Mã sinh viên"
                           value="<?php echo htmlspecialchars($_POST['ten_dang_nhap'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                </div>

                <div class="form-group">
                    <label for="mat_khau">Mật khẩu</label>
                    <input type="password" id="mat_khau" name="mat_khau"
                           placeholder="Nhập mật khẩu" required>
                </div>

                <button type="submit" class="btn-login">Đăng ký</button>

                <div style="text-align: center; margin-top: 14px;">
                    <a href="login.php" style="color: #2563eb; text-decoration: none; font-size: 14px;">Quay lại trang đăng nhập</a>
                </div>
            </form>
        </div>

        <?php if ($alert_msg !== ''): ?>
            <div class="login-alert-box" id="loginAlertBox">
                <div class="login-alert-title"><?php echo htmlspecialchars($alert_title, ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="login-alert-msg"><?php echo htmlspecialchars($alert_msg, ENT_QUOTES, 'UTF-8'); ?></div>
                <button type="button" class="btn-close-alert" onclick="document.getElementById('loginAlertBox').style.display='none'">
                    Đóng
                </button>
            </div>
        <?php endif; ?>
    </div>

</body>
</html>