<?php
session_start();
date_default_timezone_set('Asia/Ho_Chi_Minh');
require_once '../config/db.php';

// 1. Kiểm tra đăng nhập
if (!isset($_SESSION['ma_nd'])) {
    header("Location: ../auth/login.php");
    exit();
}

$current_ma_nd   = (int)$_SESSION['ma_nd'];
$current_ho_ten  = $_SESSION['ho_ten'] ?? 'Người dùng';
$current_vai_tro = $_SESSION['vai_tro'] ?? 'nguoimuon';

// Chỉ Admin và Thủ kho mới được chọn người mượn hộ
$la_quan_ly = in_array($current_vai_tro, ['admin', 'thukho'], true);

$thong_bao = '';
$loai_tb = '';

// Xử lý khi người dùng bấm nút Lưu phiếu mượn
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ma_nd = $la_quan_ly
        ? (int)($_POST['ma_nd'] ?? 0)
        : $current_ma_nd;

    $han_tra     = trim($_POST['han_tra'] ?? '');
    $ghi_chu     = trim($_POST['ghi_chu'] ?? '');
    $ds_ma_dc    = $_POST['ma_dc'] ?? [];
    $ds_so_luong = $_POST['so_luong_muon'] ?? [];

    // Gom các dòng dụng cụ hợp lệ (tránh trùng mã dụng cụ)
    $items = [];
    for ($i = 0; $i < count($ds_ma_dc); $i++) {
        $ma_dc = (int)$ds_ma_dc[$i];
        $sl    = (int)$ds_so_luong[$i];
        if ($ma_dc > 0 && $sl > 0) {
            $items[$ma_dc] = ($items[$ma_dc] ?? 0) + $sl;
        }
    }

    if ($ma_nd <= 0 || empty($han_tra) || empty($items)) {
        $thong_bao = 'Vui lòng điền đầy đủ thông tin người mượn, hạn trả và ít nhất 1 dụng cụ hợp lệ.';
        $loai_tb = 'error';
    } else {
        $han_tra_sql = str_replace('T', ' ', $han_tra);
        if (strlen($han_tra_sql) === 16) {
            $han_tra_sql .= ':00';
        }
        $han_tra_ts = strtotime($han_tra_sql);

        // Chặn chọn hạn trả trong quá khứ hoặc bằng hiện tại
        if ($han_tra_ts === false || $han_tra_ts <= time()) {
            $thong_bao = 'Hạn trả phải lớn hơn thời gian hiện tại (không được chọn ngày/giờ đã qua).';
            $loai_tb = 'error';
        } else {
            $conn->begin_transaction();
            try {
                // 1. Lưu thông tin chung vào bảng phieu_muon
                $stmt_pm = $conn->prepare("INSERT INTO phieu_muon (ma_nd, han_tra, ghi_chu) VALUES (?, ?, ?)");
                $stmt_pm->bind_param("iss", $ma_nd, $han_tra_sql, $ghi_chu);
                $stmt_pm->execute();
                $ma_pm = $conn->insert_id;
                $stmt_pm->close();

                // 2. Kiểm tra tồn kho khả dụng & lưu từng món vào chi_tiet_muon
                $stmt_check = $conn->prepare("SELECT ten_dc, so_luong_kha_dung FROM dung_cu WHERE ma_dc = ?");
                $stmt_ct    = $conn->prepare("INSERT INTO chi_tiet_muon (ma_pm, ma_dc, so_luong_muon) VALUES (?, ?, ?)");

                foreach ($items as $ma_dc => $sl_muon) {
                    $stmt_check->bind_param("i", $ma_dc);
                    $stmt_check->execute();
                    $dc = $stmt_check->get_result()->fetch_assoc();

                    if (!$dc || $sl_muon > (int)$dc['so_luong_kha_dung']) {
                        throw new Exception("Dụng cụ '" . ($dc['ten_dc'] ?? $ma_dc) . "' không đủ số lượng khả dụng.");
                    }

                    $stmt_ct->bind_param("iii", $ma_pm, $ma_dc, $sl_muon);
                    $stmt_ct->execute();
                }

                $stmt_check->close();
                $stmt_ct->close();

                $conn->commit();
                $thong_bao = "Lập phiếu mượn #$ma_pm thành công! Trạng thái: Chờ duyệt.";
                $loai_tb = 'success';
            } catch (Exception $e) {
                $conn->rollback();
                $thong_bao = 'Lỗi: ' . $e->getMessage();
                $loai_tb = 'error';
            }
        }
    }
}

// Chỉ truy vấn danh sách người dùng nếu tài khoản hiện tại là Admin hoặc Thủ kho
$ds_nguoi_dung = null;
if ($la_quan_ly) {
    $ds_nguoi_dung = $conn->query("SELECT ma_nd, ho_ten, ten_dang_nhap FROM nguoi_dung ORDER BY ho_ten");
}

// Lấy danh sách dụng cụ khả dụng
$ds_dung_cu  = $conn->query("SELECT ma_dc, ten_dc, don_vi_tinh, so_luong_kha_dung FROM dung_cu WHERE so_luong_kha_dung > 0 ORDER BY ten_dc");
$dung_cu_arr = [];
while ($row = $ds_dung_cu->fetch_assoc()) {
    $dung_cu_arr[] = $row;
}

$min_han_tra = date('Y-m-d\TH:i', time() + 60);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Lập phiếu mượn dụng cụ</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { display: block; font-family: Arial, sans-serif; max-width: 800px; margin: 24px auto; padding: 0 16px; }
        .form-group { margin-bottom: 14px; }
        label { display: block; font-weight: bold; margin-bottom: 6px; }
        select, input, textarea { width: 100%; padding: 8px; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 6px; }
        input[readonly] { background-color: #f1f5f9; color: #334155; font-weight: 600; cursor: not-allowed; }
        .item-row { display: flex; gap: 10px; margin-bottom: 8px; }
        .item-row select { flex: 3; }
        .item-row input { flex: 1; }
        .btn { display: inline-block; padding: 8px 14px; border: 1px solid #ccc; border-radius: 6px; text-decoration: none; color: #333; background: #f8f9fa; margin-right: 6px; cursor: pointer; }
        .btn-primary { background: #2563eb; color: #fff; border-color: #2563eb; font-weight: 600; }
        .alert-success { background: #e6ffed; border: 1px solid #34c759; padding: 10px; margin-bottom: 14px; border-radius: 6px; }
        .alert-error { background: #ffeaea; border: 1px solid #ff3b30; padding: 10px; margin-bottom: 14px; border-radius: 6px; }
    </style>
</head>
<body>
<div style="margin-bottom: 16px;">
    <a href="../auth/dashboard.php" class="btn">← Trang chủ</a>
    <a href="index.php" class="btn">Quay lại danh sách</a>
</div>
<h2>Lập phiếu mượn dụng cụ</h2>

<?php if ($thong_bao): ?>
    <div class="<?= $loai_tb === 'success' ? 'alert-success' : 'alert-error' ?>">
        <?= htmlspecialchars($thong_bao, ENT_QUOTES, 'UTF-8') ?>
    </div>
<?php endif; ?>

<form method="POST">
    <div class="form-group">
        <label for="ma_nd">Người mượn:</label>
        <?php if ($la_quan_ly): ?>
            <select name="ma_nd" id="ma_nd" required>
                <option value="">-- Chọn người mượn --</option>
                <?php while ($nd = $ds_nguoi_dung->fetch_assoc()): ?>
                    <option value="<?= (int)$nd['ma_nd'] ?>" <?= (int)$nd['ma_nd'] === $current_ma_nd ? 'selected' : '' ?>>
                        <?= htmlspecialchars($nd['ho_ten'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($nd['ten_dang_nhap'], ENT_QUOTES, 'UTF-8') ?>)
                    </option>
                <?php endwhile; ?>
            </select>
        <?php else: ?>
            <input type="text" id="ma_nd" value="<?= htmlspecialchars($current_ho_ten, ENT_QUOTES, 'UTF-8') ?>" readonly>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label for="han_tra">Hạn trả:</label>
        <input type="datetime-local" name="han_tra" id="han_tra" min="<?= $min_han_tra ?>" required>
    </div>

    <div class="form-group">
        <label for="ghi_chu">Ghi chú:</label>
        <textarea name="ghi_chu" id="ghi_chu" rows="2" placeholder="Ví dụ: Mượn cho tiết thực hành thể chất lớp K47B"></textarea>
    </div>

    <div class="form-group">
        <label>Danh sách dụng cụ mượn:</label>
        <div id="danh-sach-mon">
            <div class="item-row">
                <select name="ma_dc[]" required>
                    <option value="">-- Chọn dụng cụ --</option>
                    <?php foreach ($dung_cu_arr as $dc): ?>
                        <option value="<?= (int)$dc['ma_dc'] ?>">
                            <?= htmlspecialchars($dc['ten_dc'], ENT_QUOTES, 'UTF-8') ?> (Còn: <?= (int)$dc['so_luong_kha_dung'] ?> <?= htmlspecialchars($dc['don_vi_tinh'], ENT_QUOTES, 'UTF-8') ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="number" name="so_luong_muon[]" min="1" value="1" required>
                <button type="button" class="btn" onclick="xoaDong(this)">Xóa</button>
            </div>
        </div>
        <button type="button" class="btn" onclick="themDong()">+ Thêm dụng cụ</button>
    </div>

    <button type="submit" class="btn btn-primary">Lưu phiếu mượn</button>
</form>

<script>
    function themDong() {
        const container = document.getElementById('danh-sach-mon');
        const firstRow = container.querySelector('.item-row');
        const newRow = firstRow.cloneNode(true);
        newRow.querySelector('select').value = '';
        newRow.querySelector('input').value = 1;
        container.appendChild(newRow);
    }

    function xoaDong(btn) {
        const container = document.getElementById('danh-sach-mon');
        if (container.querySelectorAll('.item-row').length > 1) {
            btn.parentElement.remove();
        }
    }
</script>
</body>
</html>