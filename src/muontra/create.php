<?php
session_start();
date_default_timezone_set('Asia/Ho_Chi_Minh');
require_once '../config/db.php';

if (!isset($_SESSION['ma_nd'])) {
    header("Location: ../auth/login.php");
    exit();
}

$current_ma_nd   = (int)$_SESSION['ma_nd'];
$current_ho_ten  = $_SESSION['ho_ten'] ?? 'Người dùng';
$current_vai_tro = $_SESSION['vai_tro'] ?? 'nguoimuon';
$la_quan_ly      = in_array($current_vai_tro, ['admin', 'thukho'], true);

$thong_bao = '';
$loai_tb   = '';

// Kiểm tra tài khoản hiện tại có đang bị tạm ngưng quyền mượn không (TC_TN_01)
$today = date('Y-m-d');
$khoa_hien_tai = null;
$tbl_bb = $conn->query("SHOW TABLES LIKE 'bien_ban_vi_pham'");
if ($tbl_bb && $tbl_bb->num_rows > 0) {
    $stmt_lock_user = $conn->prepare("
        SELECT tu_ngay, den_ngay
        FROM bien_ban_vi_pham
        WHERE ma_nd = ? AND tam_ngung_muon = 1 AND tu_ngay <= ? AND den_ngay >= ?
        ORDER BY ma_bb DESC LIMIT 1
    ");
    $stmt_lock_user->bind_param("iss", $current_ma_nd, $today, $today);
    $stmt_lock_user->execute();
    $khoa_hien_tai = $stmt_lock_user->get_result()->fetch_assoc();
    $stmt_lock_user->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ma_nd = $la_quan_ly ? (int)($_POST['ma_nd'] ?? 0) : $current_ma_nd;

    $ngay_nhan_raw = trim($_POST['ngay_nhan'] ?? $_POST['ngay_muon'] ?? '');
    $ngay_tra_raw  = trim($_POST['han_tra'] ?? $_POST['ngay_tra'] ?? '');
    $ghi_chu       = trim($_POST['ghi_chu'] ?? '');
    $ds_ma_dc      = $_POST['ma_dc'] ?? [];
    $ds_so_luong   = $_POST['so_luong_muon'] ?? [];

    // Kiểm tra tạm ngưng quyền mượn cho người được chọn
    $bi_khoa = null;
    if ($tbl_bb && $tbl_bb->num_rows > 0 && $ma_nd > 0) {
        $ngay_kiem_tra = ($ngay_nhan_raw !== '') ? date('Y-m-d', strtotime(str_replace('T', ' ', $ngay_nhan_raw))) : $today;
        $stmt_chk_suspend = $conn->prepare("
            SELECT tu_ngay, den_ngay
            FROM bien_ban_vi_pham
            WHERE ma_nd = ? AND tam_ngung_muon = 1
              AND ((tu_ngay <= ? AND den_ngay >= ?) OR (tu_ngay <= ? AND den_ngay >= ?))
            ORDER BY ma_bb DESC LIMIT 1
        ");
        $stmt_chk_suspend->bind_param("issss", $ma_nd, $today, $today, $ngay_kiem_tra, $ngay_kiem_tra);
        $stmt_chk_suspend->execute();
        $bi_khoa = $stmt_chk_suspend->get_result()->fetch_assoc();
        $stmt_chk_suspend->close();
    }

    $items = [];
    for ($i = 0; $i < count($ds_ma_dc); $i++) {
        $ma_dc = (int)$ds_ma_dc[$i];
        $sl    = (int)$ds_so_luong[$i];
        if ($ma_dc > 0 && $sl > 0) {
            $items[$ma_dc] = ($items[$ma_dc] ?? 0) + $sl;
        }
    }

    if ($bi_khoa) {
        $thong_bao = "Tài khoản đang bị tạm ngưng quyền mượn từ {$bi_khoa['tu_ngay']} đến {$bi_khoa['den_ngay']}.";
        $loai_tb   = 'error';
    } elseif ($ma_nd <= 0 || $ngay_nhan_raw === '' || $ngay_tra_raw === '' || empty($items)) {
        $thong_bao = 'Vui lòng điền đầy đủ người mượn, ngày nhận, ngày trả và ít nhất 1 dụng cụ hợp lệ.';
        $loai_tb   = 'error';
    } else {
        $ngay_nhan_sql = str_replace('T', ' ', $ngay_nhan_raw);
        if (strlen($ngay_nhan_sql) === 16) $ngay_nhan_sql .= ':00';

        $ngay_tra_sql = str_replace('T', ' ', $ngay_tra_raw);
        if (strlen($ngay_tra_sql) === 16) $ngay_tra_sql .= ':00';

        $ts_nhan = strtotime($ngay_nhan_sql);
        $ts_tra  = strtotime($ngay_tra_sql);

        // Pass TC_03_03 & TC_RB_01: Ngày trả không được nhỏ hơn ngày nhận / ngày mượn
        if ($ts_nhan === false || $ts_tra === false || $ts_tra < $ts_nhan) {
            $thong_bao = 'Ngày trả không được nhỏ hơn ngày nhận (Ngày trả không thể nhỏ hơn ngày mượn).';
            $loai_tb   = 'error';
        } else {
            $dc_cols = array_column($conn->query("SHOW COLUMNS FROM dung_cu")->fetch_all(MYSQLI_ASSOC), 'Field');
            $has_giu = in_array('so_luong_giu', $dc_cols, true);

            $conn->begin_transaction();
            try {
                $stmt_pm = $conn->prepare("INSERT INTO phieu_muon (ma_nd, ngay_muon, han_tra, ghi_chu) VALUES (?, ?, ?, ?)");
                $stmt_pm->bind_param("isss", $ma_nd, $ngay_nhan_sql, $ngay_tra_sql, $ghi_chu);
                $stmt_pm->execute();
                $ma_pm = $conn->insert_id;
                $stmt_pm->close();

                $stmt_check = $conn->prepare("SELECT ten_dc, so_luong_kha_dung FROM dung_cu WHERE ma_dc = ? FOR UPDATE");
                $stmt_ct    = $conn->prepare("INSERT INTO chi_tiet_muon (ma_pm, ma_dc, so_luong_muon) VALUES (?, ?, ?)");
                $stmt_hold  = $has_giu
                    ? $conn->prepare("UPDATE dung_cu SET so_luong_kha_dung = so_luong_kha_dung - ?, so_luong_giu = so_luong_giu + ? WHERE ma_dc = ?")
                    : $conn->prepare("UPDATE dung_cu SET so_luong_kha_dung = so_luong_kha_dung - ? WHERE ma_dc = ?");

                foreach ($items as $ma_dc => $sl_muon) {
                    $stmt_check->bind_param("i", $ma_dc);
                    $stmt_check->execute();
                    $dc = $stmt_check->get_result()->fetch_assoc();

                    if (!$dc || $sl_muon > (int)$dc['so_luong_kha_dung']) {
                        throw new Exception("Dụng cụ '" . ($dc['ten_dc'] ?? $ma_dc) . "' không đủ số lượng khả dụng.");
                    }

                    $stmt_ct->bind_param("iii", $ma_pm, $ma_dc, $sl_muon);
                    $stmt_ct->execute();

                    if ($has_giu) {
                        $stmt_hold->bind_param("iii", $sl_muon, $sl_muon, $ma_dc);
                    } else {
                        $stmt_hold->bind_param("ii", $sl_muon, $ma_dc);
                    }
                    $stmt_hold->execute();
                }

                $stmt_check->close();
                $stmt_ct->close();
                $stmt_hold->close();

                $conn->commit();
                $thong_bao = "Tạo phiếu mượn #$ma_pm thành công! Trạng thái: Chờ duyệt.";
                $loai_tb   = 'success';
            } catch (Exception $e) {
                $conn->rollback();
                $thong_bao = 'Lỗi: ' . $e->getMessage();
                $loai_tb   = 'error';
            }
        }
    }
}

$ds_nguoi_dung = $la_quan_ly
    ? $conn->query("SELECT ma_nd, ho_ten, ten_dang_nhap FROM nguoi_dung ORDER BY ho_ten")
    : null;

$ds_dung_cu  = $conn->query("SELECT ma_dc, ten_dc, don_vi_tinh, so_luong_kha_dung FROM dung_cu WHERE so_luong_kha_dung > 0 ORDER BY ten_dc");
$dung_cu_arr = $ds_dung_cu->fetch_all(MYSQLI_ASSOC);

$default_nhan = date('Y-m-d\TH:i');
$default_tra  = date('Y-m-d\TH:i', time() + 7200);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Lập phiếu mượn dụng cụ</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { display: block; font-family: Arial, sans-serif; max-width: 800px; margin: 24px auto; padding: 0 16px; background: #f8fafc; color: #0f172a; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px; }
        .form-group { margin-bottom: 14px; }
        .date-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 13.5px; }
        select, input, textarea { width: 100%; padding: 9px 11px; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; }
        input[readonly] { background-color: #f1f5f9; color: #334155; font-weight: 600; cursor: not-allowed; }
        .item-row { display: flex; gap: 10px; margin-bottom: 8px; }
        .item-row select { flex: 3; }
        .item-row input { flex: 1; }
        .btn { display: inline-block; padding: 8px 14px; border: 1px solid #cbd5e1; border-radius: 8px; text-decoration: none; color: #1e293b; background: #fff; margin-right: 6px; cursor: pointer; font-weight: 600; font-size: 13.5px; }
        .btn-primary { background: #2563eb; color: #fff; border-color: #2563eb; }
        .alert-success { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; padding: 12px; margin-bottom: 14px; border-radius: 8px; }
        .alert-error { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; padding: 12px; margin-bottom: 14px; border-radius: 8px; }
    </style>
</head>
<body>
<div style="margin-bottom: 16px;">
    <a href="../auth/dashboard.php" class="btn">← Trang chủ</a>
    <a href="index.php" class="btn">Quay lại danh sách</a>
</div>

<div class="card">
    <h2 style="margin:0 0 18px;">Lập phiếu mượn dụng cụ</h2>

    <?php if ($khoa_hien_tai && !$la_quan_ly): ?>
        <div class="alert-error">
            Tài khoản của bạn đang bị tạm ngưng quyền mượn từ ngày <strong><?= htmlspecialchars($khoa_hien_tai['tu_ngay']) ?></strong> đến ngày <strong><?= htmlspecialchars($khoa_hien_tai['den_ngay']) ?></strong>.
        </div>
    <?php endif; ?>

    <?php if ($thong_bao !== ''): ?>
        <div class="<?= $loai_tb === 'success' ? 'alert-success' : 'alert-error' ?>">
            <?= htmlspecialchars($thong_bao, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form method="POST" novalidate>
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

        <div class="date-grid">
            <div class="form-group">
                <label for="ngay_nhan">Ngày nhận:</label>
                <input type="datetime-local" name="ngay_nhan" id="ngay_nhan" value="<?= $default_nhan ?>" required>
            </div>
            <div class="form-group">
                <label for="han_tra">Ngày trả (Hạn trả):</label>
                <input type="datetime-local" name="han_tra" id="han_tra" value="<?= $default_tra ?>" required>
            </div>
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

        <button type="submit" class="btn btn-primary" <?= ($khoa_hien_tai && !$la_quan_ly) ? 'disabled' : '' ?>>Gửi yêu cầu / Tạo phiếu</button>
    </form>
</div>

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