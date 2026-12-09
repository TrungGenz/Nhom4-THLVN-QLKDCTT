<?php
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['ma_nd'])) {
    header("Location: ../auth/login.php");
    exit();
}
if (!in_array($_SESSION['vai_tro'] ?? '', ['admin', 'thukho'], true)) {
    header("Location: index.php");
    exit();
}

$loi = '';
$ten_dc = '';
$nhom_mon = 'Bóng đá';
$don_vi_tinh = 'Cái';
$so_luong = '';
$tinh_trang = 'Tốt';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ten_dc       = trim($_POST['ten_dc'] ?? '');
    $nhom_mon     = trim($_POST['nhom_mon'] ?? 'Thể dục chung');
    $don_vi_tinh  = trim($_POST['don_vi_tinh'] ?? 'Cái');
    $so_luong_raw = trim((string)($_POST['so_luong'] ?? ''));
    $tinh_trang   = trim($_POST['tinh_trang'] ?? 'Tốt');

    if ($ten_dc === '') {
        $loi = 'Vui lòng nhập tên dụng cụ.';
    } elseif ($so_luong_raw === '' || filter_var($so_luong_raw, FILTER_VALIDATE_INT) === false || (int)$so_luong_raw <= 0) {
        $loi = 'Số lượng phải là số nguyên dương lớn hơn 0';
    } else {
        $sl = (int)$so_luong_raw;
        $cols = array_column($conn->query("SHOW COLUMNS FROM dung_cu")->fetch_all(MYSQLI_ASSOC), 'Field');

        $insertCols   = ['ten_dc', 'don_vi_tinh', 'so_luong_kha_dung'];
        $placeholders = ['?', '?', '?'];
        $types        = 'ssi';
        $values       = [$ten_dc, $don_vi_tinh, $sl];

        if (in_array('nhom_mon', $cols, true)) {
            $insertCols[]   = 'nhom_mon';
            $placeholders[] = '?';
            $types         .= 's';
            $values[]       = ($nhom_mon !== '' ? $nhom_mon : 'Thể dục chung');
        }
        if (in_array('so_luong_tong', $cols, true)) {
            $insertCols[]   = 'so_luong_tong';
            $placeholders[] = '?';
            $types         .= 'i';
            $values[]       = $sl;
        }
        if (in_array('tinh_trang', $cols, true)) {
            $insertCols[]   = 'tinh_trang';
            $placeholders[] = '?';
            $types         .= 's';
            $values[]       = $tinh_trang;
        }

        $sql = "INSERT INTO dung_cu (" . implode(', ', $insertCols) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$values);
        if ($stmt->execute()) {
            $stmt->close();
            header("Location: index.php");
            exit();
        } else {
            $loi = 'Lỗi thêm dụng cụ: ' . $conn->error;
            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Thêm dụng cụ mới</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { display: block; font-family: Arial, sans-serif; max-width: 650px; margin: 28px auto; padding: 0 16px; background: #f8fafc; color: #0f172a; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px; }
        .form-group { margin-bottom: 14px; }
        label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 13.5px; }
        input, select { width: 100%; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 8px; box-sizing: border-box; font-size: 14px; }
        .btn { display: inline-block; padding: 9px 16px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #1e293b; text-decoration: none; font-weight: 600; font-size: 13.5px; cursor: pointer; }
        .btn-primary { background: #2563eb; border-color: #2563eb; color: #fff; }
        .alert-error { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; padding: 11px 14px; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px; }
    </style>
</head>
<body>
    <div style="margin-bottom: 14px;">
        <a href="index.php" class="btn">← Quay lại danh sách kho</a>
    </div>
    <div class="card">
        <h2 style="margin:0 0 18px;">Thêm dụng cụ mới</h2>

        <?php if ($loi !== ''): ?>
            <div class="alert-error"><?= htmlspecialchars($loi, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <div class="form-group">
                <label for="ten_dc">Tên dụng cụ *</label>
                <input type="text" id="ten_dc" name="ten_dc" value="<?= htmlspecialchars($ten_dc, ENT_QUOTES, 'UTF-8') ?>" placeholder="Ví dụ: Quả bóng chuyền" required>
            </div>
            <div class="form-group">
                <label for="nhom_mon">Nhóm môn thể thao</label>
                <input type="text" id="nhom_mon" name="nhom_mon" list="ds_nhom_mon" value="<?= htmlspecialchars($nhom_mon, ENT_QUOTES, 'UTF-8') ?>" placeholder="Chọn hoặc nhập tên môn thể thao">
                <datalist id="ds_nhom_mon">
                    <option value="Bóng đá">
                    <option value="Bóng chuyền">
                    <option value="Cầu lông">
                    <option value="Bóng rổ">
                    <option value="Bóng bàn">
                    <option value="Điền kinh">
                    <option value="Thể dục chung">
                </datalist>
            </div>
            <div class="form-group">
                <label for="don_vi_tinh">Đơn vị tính</label>
                <input type="text" id="don_vi_tinh" name="don_vi_tinh" value="<?= htmlspecialchars($don_vi_tinh, ENT_QUOTES, 'UTF-8') ?>" placeholder="Cái, Quả, Bộ...">
            </div>
            <div class="form-group">
                <label for="so_luong">Số lượng *</label>
                <input type="number" id="so_luong" name="so_luong" value="<?= htmlspecialchars((string)$so_luong, ENT_QUOTES, 'UTF-8') ?>" placeholder="Nhập số lượng lớn hơn 0" required>
            </div>
            <div class="form-group">
                <label for="tinh_trang">Tình trạng</label>
                <select id="tinh_trang" name="tinh_trang">
                    <option value="Tốt" <?= $tinh_trang === 'Tốt' ? 'selected' : '' ?>>Tốt</option>
                    <option value="Bảo trì" <?= $tinh_trang === 'Bảo trì' ? 'selected' : '' ?>>Bảo trì</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Lưu thiết bị</button>
        </form>
    </div>
</body>
</html>