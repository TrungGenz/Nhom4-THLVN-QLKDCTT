<?php
require_once '../config/db.php';

$trang_thai_loc = $_GET['trang_thai'] ?? '';
$ds_trang_thai = ['Chờ duyệt', 'Đang mượn', 'Đã trả', 'Quá hạn'];

$sql = "
    SELECT
        pm.ma_pm,
        pm.ma_nd,
        nd.ho_ten,
        nd.ten_dang_nhap,
        pm.ngay_muon,
        pm.han_tra,
        pm.ngay_tra_thuc_te,
        pm.trang_thai,
        pm.ghi_chu,
        COUNT(ct.ma_ct) AS so_loai_dc,
        COALESCE(SUM(ct.so_luong_muon), 0) AS tong_so_luong
    FROM phieu_muon pm
    JOIN nguoi_dung nd ON pm.ma_nd = nd.ma_nd
    LEFT JOIN chi_tiet_muon ct ON pm.ma_pm = ct.ma_pm
";

$params = [];
$types = '';

if ($trang_thai_loc !== '' && in_array($trang_thai_loc, $ds_trang_thai, true)) {
    $sql .= " WHERE pm.trang_thai = ?";
    $params[] = $trang_thai_loc;
    $types .= 's';
}

$sql .= " GROUP BY pm.ma_pm ORDER BY pm.ma_pm DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Danh sách phiếu mượn</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { display: block; font-family: Arial, sans-serif; max-width: 1050px; margin: 24px auto; padding: 0 16px; }
        .top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; gap: 12px; flex-wrap: wrap; }
        .filter-bar { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; }
        .filter-btn { padding: 6px 12px; border: 1px solid #ccc; text-decoration: none; color: #222; border-radius: 4px; }
        .filter-btn.active { background: #1d4ed8; color: #fff; border-color: #1d4ed8; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #ddd; padding: 8px 10px; text-align: left; vertical-align: top; }
        th { background: #f4f6f8; }
        .btn { display: inline-block; padding: 5px 10px; text-decoration: none; border-radius: 4px; font-size: 13px; border: 1px solid #ccc; color: #222; background: #fff; }
        .btn-primary { background: #1d4ed8; color: #fff; border-color: #1d4ed8; }
        .btn-approve { background: #15803d; color: #fff; border-color: #15803d; }
        .btn-return { background: #b45309; color: #fff; border-color: #b45309; }
    </style>
</head>
<body>
    <div class="top-bar">
        <h2>Danh sách phiếu mượn dụng cụ</h2>
        <div>
        <a href="../auth/dashboard.php" class="btn">← Quay lại Trang chủ</a>
        <a href="create.php" class="btn btn-primary">+ Lập phiếu mượn</a>
    </div>

    <div class="filter-bar">
        <a href="index.php" class="filter-btn <?= $trang_thai_loc === '' ? 'active' : '' ?>">Tất cả</a>
        <?php foreach ($ds_trang_thai as $tt): ?>
            <a href="index.php?trang_thai=<?= urlencode($tt) ?>" class="filter-btn <?= $trang_thai_loc === $tt ? 'active' : '' ?>">
                <?= htmlspecialchars($tt) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <table>
        <thead>
            <tr>
                <th>Mã PM</th>
                <th>Người mượn</th>
                <th>Ngày mượn</th>
                <th>Hạn trả</th>
                <th>Ngày trả thực tế</th>
                <th>Số lượng</th>
                <th>Trạng thái</th>
                <th>Ghi chú</th>
                <th>Thao tác</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($result->num_rows === 0): ?>
                <tr>
                    <td colspan="9">Không có phiếu mượn nào phù hợp với bộ lọc.</td>
                </tr>
            <?php else: ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <tr>
                        <td>#<?= (int)$row['ma_pm'] ?></td>
                        <td>
                            <?= htmlspecialchars($row['ho_ten']) ?><br>
                            <small>(<?= htmlspecialchars($row['ten_dang_nhap']) ?>)</small>
                        </td>
                        <td><?= htmlspecialchars($row['ngay_muon']) ?></td>
                        <td><?= htmlspecialchars($row['han_tra']) ?></td>
                        <td><?= htmlspecialchars($row['ngay_tra_thuc_te'] ?? '-') ?></td>
                        <td><?= (int)$row['tong_so_luong'] ?> món (<?= (int)$row['so_loai_dc'] ?> loại)</td>
                        <td><strong><?= htmlspecialchars($row['trang_thai']) ?></strong></td>
                        <td><?= htmlspecialchars($row['ghi_chu'] ?? '') ?></td>
                        <td>
                            <?php if ($row['trang_thai'] === 'Chờ duyệt'): ?>
                                <a href="approve.php?id=<?= (int)$row['ma_pm'] ?>" class="btn btn-approve">Duyệt phiếu</a>
                            <?php elseif ($row['trang_thai'] === 'Đang mượn' || $row['trang_thai'] === 'Quá hạn'): ?>
                                <a href="return.php?id=<?= (int)$row['ma_pm'] ?>" class="btn btn-return">Xác nhận trả</a>
                            <?php else: ?>
                                <span>Hoàn tất</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html>