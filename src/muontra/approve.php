<?php
if (session_status() === PHP_SESSION_NONE) session_start();
date_default_timezone_set('Asia/Ho_Chi_Minh');

if (!isset($_SESSION['ma_nd'])) {
    header("Location: ../auth/login.php");
    exit();
}
if (!in_array($_SESSION['vai_tro'] ?? '', ['admin', 'thukho'], true)) {
    header("Location: index.php?msg=" . urlencode("Bạn không có quyền duyệt phiếu!") . "&type=danger");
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
        SELECT pm.ma_pm, pm.ngay_muon, pm.han_tra, pm.trang_thai, pm.ghi_chu, nd.ho_ten, nd.ten_dang_nhap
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
            SELECT ct.ma_ct, ct.ma_dc, ct.so_luong_muon, dc.ten_dc, dc.don_vi_tinh, dc.so_luong_kha_dung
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
    if ($phieu['trang_thai'] !== 'Chờ duyệt') {
        $loi = 'Chỉ có thể duyệt phiếu đang ở trạng thái Chờ duyệt.';
    } elseif (empty($chi_tiet)) {
        $loi = 'Phiếu mượn không có dụng cụ nào để xuất kho.';
    } else {
        $dc_cols = array_column($conn->query("SHOW COLUMNS FROM dung_cu")->fetch_all(MYSQLI_ASSOC), 'Field');
        $has_giu  = in_array('so_luong_giu', $dc_cols, true);
        $has_muon = in_array('so_luong_dang_muon', $dc_cols, true);

        $conn->begin_transaction();
        try {
            $stmt_lock = $conn->prepare("SELECT * FROM dung_cu WHERE ma_dc = ? FOR UPDATE");

            foreach ($chi_tiet as $item) {
                $ma_dc = (int)$item['ma_dc'];
                $sl_muon = (int)$item['so_luong_muon'];

                $stmt_lock->bind_param("i", $ma_dc);
                $stmt_lock->execute();
                $dc_now = $stmt_lock->get_result()->fetch_assoc();
                if (!$dc_now) throw new Exception("Không tìm thấy dụng cụ mã #$ma_dc.");

                $giu_hien_tai = $has_giu ? (int)$dc_now['so_luong_giu'] : 0;
                if ($has_giu && $giu_hien_tai >= $sl_muon) {
                    // Đã giữ từ lúc tạo phiếu -> chuyển sang Đang mượn
                    $sql_upd_dc = $has_muon
                        ? "UPDATE dung_cu SET so_luong_giu = so_luong_giu - ?, so_luong_dang_muon = so_luong_dang_muon + ? WHERE ma_dc = ?"
                        : "UPDATE dung_cu SET so_luong_giu = so_luong_giu - ? WHERE ma_dc = ?";
                    $st = $conn->prepare($sql_upd_dc);
                    if ($has_muon) $st->bind_param("iii", $sl_muon, $sl_muon, $ma_dc);
                    else $st->bind_param("ii", $sl_muon, $ma_dc);
                    $st->execute();
                    $st->close();
                } else {
                    if ((int)$dc_now['so_luong_kha_dung'] < $sl_muon) {
                        throw new Exception("Dụng cụ '" . $item['ten_dc'] . "' không đủ số lượng khả dụng trong kho.");
                    }
                    $sql_upd_dc = $has_muon
                        ? "UPDATE dung_cu SET so_luong_kha_dung = so_luong_kha_dung - ?, so_luong_dang_muon = so_luong_dang_muon + ? WHERE ma_dc = ?"
                        : "UPDATE dung_cu SET so_luong_kha_dung = so_luong_kha_dung - ? WHERE ma_dc = ?";
                    $st = $conn->prepare($sql_upd_dc);
                    if ($has_muon) $st->bind_param("iii", $sl_muon, $sl_muon, $ma_dc);
                    else $st->bind_param("ii", $sl_muon, $ma_dc);
                    $st->execute();
                    $st->close();
                }
            }

            $stmt_upd = $conn->prepare("UPDATE phieu_muon SET trang_thai = 'Đang mượn' WHERE ma_pm = ? AND trang_thai = 'Chờ duyệt'");
            $stmt_upd->bind_param("i", $ma_pm);
            $stmt_upd->execute();

            $conn->commit();
            header("Location: index.php?trang_thai=" . urlencode('Đang mượn'));
            exit;
        } catch (Exception $e) {
            $conn->rollback();
            $loi = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Duyệt phiếu mượn #<?= $ma_pm ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { display: block; font-family: Arial, sans-serif; max-width: 820px; margin: 24px auto; padding: 0 16px; }
        table { width: 100%; border-collapse: collapse; margin: 14px 0; }
        th, td { border: 1px solid #ddd; padding: 8px 10px; text-align: left; }
        th { background: #f4f6f8; }
        .alert-error { background: #ffeaea; border: 1px solid #ff3b30; padding: 10px; margin-bottom: 14px; }
        .btn { display: inline-block; padding: 8px 14px; text-decoration: none; border-radius: 4px; border: 1px solid #ccc; color: #222; background: #fff; cursor: pointer; }
        .btn-approve { background: #15803d; color: #fff; border-color: #15803d; }
    </style>
</head>
<body>
    <h2>Duyệt phiếu mượn #<?= $ma_pm ?></h2>
    <?php if ($loi): ?><div class="alert-error"><?= htmlspecialchars($loi) ?></div><?php endif; ?>
    <?php if ($phieu): ?>
        <p><strong>Người mượn:</strong> <?= htmlspecialchars($phieu['ho_ten']) ?> (<?= htmlspecialchars($phieu['ten_dang_nhap']) ?>)</p>
        <p><strong>Ngày nhận:</strong> <?= htmlspecialchars($phieu['ngay_muon']) ?> | <strong>Hạn trả:</strong> <?= htmlspecialchars($phieu['han_tra']) ?></p>
        <table>
            <thead><tr><th>Dụng cụ</th><th>Số lượng mượn</th><th>Khả dụng hiện tại</th></tr></thead>
            <tbody>
                <?php foreach ($chi_tiet as $ct): ?>
                    <tr>
                        <td><?= htmlspecialchars($ct['ten_dc']) ?></td>
                        <td><?= (int)$ct['so_luong_muon'] ?> <?= htmlspecialchars($ct['don_vi_tinh']) ?></td>
                        <td><?= (int)$ct['so_luong_kha_dung'] ?> <?= htmlspecialchars($ct['don_vi_tinh']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php if ($phieu['trang_thai'] === 'Chờ duyệt' && empty($loi)): ?>
            <form method="POST">
                <input type="hidden" name="id" value="<?= (int)$phieu['ma_pm'] ?>">
                <button type="submit" class="btn btn-approve">Xác nhận duyệt &amp; xuất kho</button>
                <a href="index.php" class="btn">Quay lại danh sách</a>
            </form>
        <?php else: ?>
            <a href="index.php" class="btn">Quay lại danh sách</a>
        <?php endif; ?>
    <?php endif; ?>
</body>
</html>