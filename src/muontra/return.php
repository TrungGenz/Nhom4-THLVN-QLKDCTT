<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['ma_nd'])) {
    header("Location: ../auth/login.php");
    exit();
}
if (($_SESSION['vai_tro'] ?? '') !== 'admin') {
    header("Location: index.php?msg=" . urlencode("Chỉ Quản trị viên (Admin) mới có quyền thực hiện thao tác này!") . "&type=danger");
    exit();
}
require_once '../config/db.php';

$ma_pm = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$loi = '';
$phieu = null;
$chi_tiet = [];

if ($ma_pm <= 0) {
    $loi = 'Mã phiếu mượn không hợp lệ.';
} else {
    $stmt = $conn->prepare("
        SELECT pm.ma_pm, pm.ngay_muon, pm.han_tra, pm.ngay_tra_thuc_te, pm.trang_thai, pm.ghi_chu, nd.ho_ten, nd.ten_dang_nhap
        FROM phieu_muon pm
        JOIN nguoi_dung nd ON pm.ma_nd = nd.ma_nd
        WHERE pm.ma_pm = ?
    ");
    $stmt->bind_param("i", $ma_pm);
    $stmt->execute();
    $phieu = $stmt->get_result()->fetch_assoc();

    if (!$phieu) {
        $loi = 'Không tìm thấy phiếu mượn #' . $ma_pm . '.';
    } else {
        $stmt_ct = $conn->prepare("
            SELECT ct.ma_ct, ct.ma_dc, ct.so_luong_muon, ct.tinh_trang_khi_tra, dc.ten_dc, dc.don_vi_tinh, dc.so_luong_kha_dung
            FROM chi_tiet_muon ct
            JOIN dung_cu dc ON ct.ma_dc = dc.ma_dc
            WHERE ct.ma_pm = ?
        ");
        $stmt_ct->bind_param("i", $ma_pm);
        $stmt_ct->execute();
        $chi_tiet = $stmt_ct->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $phieu && $loi === '') {
    $ngay_tra_raw = trim($_POST['ngay_tra_thuc_te'] ?? '');
    $tinh_trang_arr = $_POST['tinh_trang_khi_tra'] ?? [];
    $sl_hoan_kho_arr = $_POST['so_luong_hoan_kho'] ?? [];

    if (!in_array($phieu['trang_thai'], ['Đang mượn', 'Quá hạn'], true)) {
        $loi = 'Chỉ có thể xác nhận trả cho phiếu đang ở trạng thái Đang mượn hoặc Quá hạn.';
    } elseif (empty($ngay_tra_raw)) {
        $loi = 'Vui lòng chọn ngày trả thực tế.';
    } else {
        $ngay_tra_sql = str_replace('T', ' ', $ngay_tra_raw);
        if (strlen($ngay_tra_sql) === 16) {
            $ngay_tra_sql .= ':00';
        }

        $conn->begin_transaction();
        try {
            $stmt_ct_upd = $conn->prepare("UPDATE chi_tiet_muon SET tinh_trang_khi_tra = ? WHERE ma_ct = ? AND ma_pm = ?");
            $stmt_kho_upd = $conn->prepare("UPDATE dung_cu SET so_luong_kha_dung = so_luong_kha_dung + ? WHERE ma_dc = ?");

            foreach ($chi_tiet as $ct) {
                $ma_ct = (int)$ct['ma_ct'];
                $ma_dc = (int)$ct['ma_dc'];
                $sl_muon = (int)$ct['so_luong_muon'];
                $ghi_chu_tt = trim($tinh_trang_arr[$ma_ct] ?? 'Bình thường');

                $sl_cong_kho = isset($sl_hoan_kho_arr[$ma_ct]) ? (int)$sl_hoan_kho_arr[$ma_ct] : $sl_muon;
                if ($sl_cong_kho < 0 || $sl_cong_kho > $sl_muon) {
                    throw new Exception("Số lượng cộng lại kho của '" . $ct['ten_dc'] . "' phải từ 0 đến " . $sl_muon . ".");
                }

                $stmt_ct_upd->bind_param("sii", $ghi_chu_tt, $ma_ct, $ma_pm);
                $stmt_ct_upd->execute();

                if ($sl_cong_kho > 0) {
                    $stmt_kho_upd->bind_param("ii", $sl_cong_kho, $ma_dc);
                    $stmt_kho_upd->execute();
                }
            }

            $trang_thai_moi = 'Đã trả';
            $stmt_pm_upd = $conn->prepare("
                UPDATE phieu_muon
                SET ngay_tra_thuc_te = ?, trang_thai = ?
                WHERE ma_pm = ? AND trang_thai IN ('Đang mượn', 'Quá hạn')
            ");
            $stmt_pm_upd->bind_param("ssi", $ngay_tra_sql, $trang_thai_moi, $ma_pm);
            $stmt_pm_upd->execute();

            if ($stmt_pm_upd->affected_rows === 0) {
                throw new Exception("Phiếu mượn đã được trả trước đó.");
            }

            $conn->commit();
            header("Location: index.php?trang_thai=" . urlencode('Đã trả'));
            exit;
        } catch (Exception $e) {
            $conn->rollback();
            $loi = $e->getMessage();
        }
    }
}

$mac_dinh_ngay_tra = date('Y-m-d\TH:i');
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Xác nhận trả đồ - Phiếu #<?= $ma_pm ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { display: block; font-family: Arial, sans-serif; max-width: 920px; margin: 24px auto; padding: 0 16px; }
        .form-group { margin-bottom: 14px; }
        label { display: block; font-weight: bold; margin-bottom: 6px; }
        input[type="datetime-local"], input[type="text"], input[type="number"] { width: 100%; padding: 7px; box-sizing: border-box; }
        table { width: 100%; border-collapse: collapse; margin: 14px 0; }
        th, td { border: 1px solid #ddd; padding: 8px 10px; text-align: left; }
        th { background: #f4f6f8; }
        .alert-error { background: #ffeaea; border: 1px solid #ff3b30; padding: 10px; margin-bottom: 14px; }
        .btn { display: inline-block; padding: 8px 14px; text-decoration: none; border-radius: 4px; border: 1px solid #ccc; color: #222; background: #fff; cursor: pointer; }
        .btn-return { background: #b45309; color: #fff; border-color: #b45309; }
    </style>
</head>
<body>
    <h2>Xác nhận trả dụng cụ - Phiếu #<?= $ma_pm ?></h2>

    <?php if ($loi): ?>
        <div class="alert-error"><?= htmlspecialchars($loi) ?></div>
    <?php endif; ?>

    <?php if ($phieu): ?>
        <p><strong>Người mượn:</strong> <?= htmlspecialchars($phieu['ho_ten']) ?> (<?= htmlspecialchars($phieu['ten_dang_nhap']) ?>)</p>
        <p><strong>Ngày mượn:</strong> <?= htmlspecialchars($phieu['ngay_muon']) ?> | <strong>Hạn trả:</strong> <?= htmlspecialchars($phieu['han_tra']) ?></p>
        <p><strong>Trạng thái hiện tại:</strong> <strong><?= htmlspecialchars($phieu['trang_thai']) ?></strong></p>

        <?php if (in_array($phieu['trang_thai'], ['Đang mượn', 'Quá hạn'], true)): ?>
            <form method="POST">
                <input type="hidden" name="id" value="<?= (int)$phieu['ma_pm'] ?>">

                <div class="form-group">
                    <label for="ngay_tra_thuc_te">Ngày trả thực tế:</label>
                    <input type="datetime-local" name="ngay_tra_thuc_te" id="ngay_tra_thuc_te" value="<?= htmlspecialchars($mac_dinh_ngay_tra) ?>" required>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>Dụng cụ</th>
                            <th>Số lượng mượn</th>
                            <th>Ghi chú tình trạng khi trả</th>
                            <th>SL cộng lại kho</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($chi_tiet as $ct): ?>
                            <?php $ma_ct = (int)$ct['ma_ct']; $sl_m = (int)$ct['so_luong_muon']; ?>
                            <tr>
                                <td><?= htmlspecialchars($ct['ten_dc']) ?> (<?= htmlspecialchars($ct['don_vi_tinh']) ?>)</td>
                                <td><?= $sl_m ?></td>
                                <td>
                                    <input type="text" name="tinh_trang_khi_tra[<?= $ma_ct ?>]" value="Tốt" placeholder="VD: Tốt, xước nhẹ, hỏng..." required>
                                </td>
                                <td>
                                    <input type="number" name="so_luong_hoan_kho[<?= $ma_ct ?>]" min="0" max="<?= $sl_m ?>" value="<?= $sl_m ?>" required>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <button type="submit" class="btn btn-return">Xác nhận trả đồ &amp; cộng kho</button>
                <a href="index.php" class="btn">Quay lại danh sách</a>
            </form>
        <?php else: ?>
            <p><strong>Ngày trả thực tế:</strong> <?= htmlspecialchars($phieu['ngay_tra_thuc_te'] ?? '-') ?></p>
            <a href="index.php" class="btn">Quay lại danh sách</a>
        <?php endif; ?>
    <?php else: ?>
        <a href="index.php" class="btn">Quay lại danh sách</a>
    <?php endif; ?>
</body>
</html>