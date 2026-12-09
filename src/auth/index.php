<?php
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['ma_nd'])) {
    header("Location: login.php");
    exit();
}
if (($_SESSION['vai_tro'] ?? '') !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

$thong_bao = '';
$loai_tb   = 'success';

// Xử lý Cấp tài khoản mới / Đổi vai trò / Reset mật khẩu
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_user') {
        $mssv     = trim($_POST['mssv'] ?? '');
        $ho_ten   = trim($_POST['ho_ten'] ?? '');
        $lop      = trim($_POST['lop'] ?? '');
        $vai_tro  = $_POST['vai_tro'] ?? 'nguoimuon';
        $mat_khau = trim($_POST['mat_khau'] ?? '123456');

        if (!in_array($vai_tro, ['nguoimuon', 'thukho', 'admin'], true)) {
            $vai_tro = 'nguoimuon';
        }
        if ($mat_khau === '') {
            $mat_khau = '123456';
        }

        if ($mssv === '' || $ho_ten === '') {
            $thong_bao = 'Vui lòng nhập đầy đủ MSSV và Họ tên.';
            $loai_tb   = 'error';
        } else {
            $stmt_chk = $conn->prepare("SELECT ma_nd FROM nguoi_dung WHERE ten_dang_nhap = ?");
            $stmt_chk->bind_param("s", $mssv);
            $stmt_chk->execute();
            if ($stmt_chk->get_result()->num_rows > 0) {
                $thong_bao = "MSSV / Tên đăng nhập '$mssv' đã tồn tại trên hệ thống.";
                $loai_tb   = 'error';
            } else {
                $hash = password_hash($mat_khau, PASSWORD_DEFAULT);
                $stmt_ins = $conn->prepare("INSERT INTO nguoi_dung (ho_ten, lop, ten_dang_nhap, mat_khau, vai_tro) VALUES (?, ?, ?, ?, ?)");
                $stmt_ins->bind_param("sssss", $ho_ten, $lop, $mssv, $hash, $vai_tro);
                if ($stmt_ins->execute()) {
                    $thong_bao = "Cấp tài khoản mới thành công! MSSV: $mssv — Mật khẩu mặc định: $mat_khau";
                    $loai_tb   = 'success';
                } else {
                    $thong_bao = 'Không thể tạo tài khoản: ' . $conn->error;
                    $loai_tb   = 'error';
                }
                $stmt_ins->close();
            }
            $stmt_chk->close();
        }
    } elseif ($action === 'reset_pass') {
        $target_id = (int)($_POST['target_id'] ?? 0);
        if ($target_id > 0) {
            $default_hash = password_hash('123456', PASSWORD_DEFAULT);
            $stmt_rs = $conn->prepare("UPDATE nguoi_dung SET mat_khau = ? WHERE ma_nd = ?");
            $stmt_rs->bind_param("si", $default_hash, $target_id);
            $stmt_rs->execute();
            $stmt_rs->close();
            $thong_bao = 'Đã đặt lại mật khẩu về mặc định: 123456';
            $loai_tb   = 'success';
        }
    } elseif ($action === 'change_role') {
        $target_id = (int)($_POST['target_id'] ?? 0);
        $new_role  = $_POST['vai_tro'] ?? 'nguoimuon';
        if ($target_id > 0 && $target_id !== (int)$_SESSION['ma_nd'] && in_array($new_role, ['nguoimuon', 'thukho', 'admin'], true)) {
            $stmt_rl = $conn->prepare("UPDATE nguoi_dung SET vai_tro = ? WHERE ma_nd = ?");
            $stmt_rl->bind_param("si", $new_role, $target_id);
            $stmt_rl->execute();
            $stmt_rl->close();
            $thong_bao = 'Cập nhật vai trò thành công.';
            $loai_tb   = 'success';
        }
    }
}

$users = $conn->query("SELECT * FROM nguoi_dung ORDER BY ma_nd DESC")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Quản lý tài khoản - Hệ thống Quản lý Kho dụng cụ Thể thao</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { display: block; background: #f8fafc; color: #0f172a; font-family: Arial, sans-serif; max-width: 1100px; margin: 24px auto; padding: 0 16px; }
        .top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; flex-wrap: wrap; gap: 10px; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 9px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #1e293b; text-decoration: none; font-size: 13.5px; font-weight: 600; cursor: pointer; }
        .btn-primary { background: #2563eb; border-color: #2563eb; color: #fff; }
        .btn-primary:hover { background: #1d4ed8; }
        .btn-sm { padding: 5px 10px; font-size: 12.5px; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; margin-bottom: 20px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; }
        .form-group label { display: block; font-weight: 600; font-size: 13px; margin-bottom: 5px; color: #334155; }
        .form-group input, .form-group select { width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 13.5px; box-sizing: border-box; }
        .alert-success { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; }
        .alert-error { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; background: #fff; }
        th, td { border: 1px solid #e2e8f0; padding: 10px 12px; text-align: left; font-size: 13.5px; }
        th { background: #f1f5f9; color: #475569; }
    </style>
</head>
<body>
    <div class="top-bar">
        <div>
            <h2 style="margin:0;">Quản lý tài khoản hệ thống</h2>
            <p style="margin:4px 0 0; color:#64748b; font-size:13.5px;">Cấp tài khoản sinh viên, phân quyền thủ kho và đặt lại mật khẩu.</p>
        </div>
        <div style="display:flex; gap:8px;">
            <a href="dashboard.php" class="btn">← Quay lại Trang chủ</a>
            <button type="button" class="btn btn-primary" onclick="toggleCreateForm()">
                <i class="fa-solid fa-user-plus"></i> Cấp tài khoản mới
            </button>
        </div>
    </div>

    <?php if ($thong_bao !== ''): ?>
        <div class="<?= $loai_tb === 'success' ? 'alert-success' : 'alert-error' ?>">
            <?= htmlspecialchars($thong_bao, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <!-- Form Cấp tài khoản mới -->
    <div class="card" id="createUserCard">
        <h3 style="margin:0 0 14px; font-size:16px;">Cấp tài khoản mới</h3>
        <form method="POST">
            <input type="hidden" name="action" value="create_user">
            <div class="form-grid">
                <div class="form-group">
                    <label for="mssv">MSSV / Tên đăng nhập *</label>
                    <input type="text" id="mssv" name="mssv" placeholder="Ví dụ: 987654" required>
                </div>
                <div class="form-group">
                    <label for="ho_ten">Họ tên *</label>
                    <input type="text" id="ho_ten" name="ho_ten" placeholder="Ví dụ: Nguyễn Văn A" required>
                </div>
                <div class="form-group">
                    <label for="lop">Lớp</label>
                    <input type="text" id="lop" name="lop" placeholder="Ví dụ: CNTT">
                </div>
                <div class="form-group">
                    <label for="mat_khau">Mật khẩu khởi tạo</label>
                    <input type="text" id="mat_khau" name="mat_khau" value="123456" required>
                </div>
                <div class="form-group">
                    <label for="vai_tro">Vai trò</label>
                    <select id="vai_tro" name="vai_tro">
                        <option value="nguoimuon" selected>Sinh viên</option>
                        <option value="thukho">Thủ kho</option>
                        <option value="admin">Quản trị viên</option>
                    </select>
                </div>
            </div>
            <div style="margin-top: 14px;">
                <button type="submit" class="btn btn-primary">Lưu</button>
            </div>
        </form>
    </div>

    <div class="card" style="padding:0; overflow:hidden;">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>MSSV / Tên đăng nhập</th>
                    <th>Họ tên</th>
                    <th>Lớp</th>
                    <th>Vai trò</th>
                    <th>Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><strong>#<?= (int)$u['ma_nd'] ?></strong></td>
                        <td><?= htmlspecialchars($u['ten_dang_nhap'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><strong><?= htmlspecialchars($u['ho_ten'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                        <td><?= htmlspecialchars($u['lop'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                        <td>
                            <form method="POST" style="display:inline-flex; gap:6px; align-items:center;">
                                <input type="hidden" name="action" value="change_role">
                                <input type="hidden" name="target_id" value="<?= (int)$u['ma_nd'] ?>">
                                <select name="vai_tro" style="padding:4px 8px; border-radius:6px; border:1px solid #cbd5e1;" onchange="this.form.submit()" <?= (int)$u['ma_nd'] === (int)$_SESSION['ma_nd'] ? 'disabled' : '' ?>>
                                    <option value="nguoimuon" <?= ($u['vai_tro'] ?? '') === 'nguoimuon' ? 'selected' : '' ?>>Sinh viên</option>
                                    <option value="thukho" <?= ($u['vai_tro'] ?? '') === 'thukho' ? 'selected' : '' ?>>Thủ kho</option>
                                    <option value="admin" <?= ($u['vai_tro'] ?? '') === 'admin' ? 'selected' : '' ?>>Quản trị viên</option>
                                </select>
                            </form>
                        </td>
                        <td>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Đặt lại mật khẩu tài khoản này về 123456?');">
                                <input type="hidden" name="action" value="reset_pass">
                                <input type="hidden" name="target_id" value="<?= (int)$u['ma_nd'] ?>">
                                <button type="submit" class="btn btn-sm">Reset mật khẩu (123456)</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <script>
        function toggleCreateForm() {
            const card = document.getElementById('createUserCard');
            card.style.display = (card.style.display === 'none') ? 'block' : 'block';
            document.getElementById('mssv').focus();
        }
    </script>
</body>
</html>