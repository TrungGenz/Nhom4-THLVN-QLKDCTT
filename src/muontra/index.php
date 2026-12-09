<?php
session_start();
date_default_timezone_set('Asia/Ho_Chi_Minh');
require_once '../config/db.php';

if (!isset($_SESSION['ma_nd'])) {
    header("Location: ../auth/login.php");
    exit();
}
if (!empty($_SESSION['bat_buoc_doi_mk'])) {
    header("Location: ../auth/doi_mat_khau.php");
    exit();
}

$ma_nd    = (int)$_SESSION['ma_nd'];
$vai_tro  = $_SESSION['vai_tro'] ?? 'nguoimuon';
$la_quan_ly = in_array($vai_tro, ['admin', 'thukho'], true);

// Tự động cập nhật quá hạn
$now = date('Y-m-d H:i:s');
$stmt_overdue = $conn->prepare("UPDATE phieu_muon SET trang_thai = 'Quá hạn' WHERE trang_thai = 'Đang mượn' AND han_tra < ?");
if ($stmt_overdue) {
    $stmt_overdue->bind_param("s", $now);
    $stmt_overdue->execute();
    $stmt_overdue->close();
}

// Xử lý Hủy phiếu mượn đang "Chờ duyệt" (TC_04_01)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel_pm') {
    $cancel_id = (int)($_POST['ma_pm'] ?? 0);
    if ($cancel_id > 0) {
        $conn->begin_transaction();
        try {
            $sql_find = $la_quan_ly
                ? "SELECT ma_pm, trang_thai FROM phieu_muon WHERE ma_pm = ? FOR UPDATE"
                : "SELECT ma_pm, trang_thai FROM phieu_muon WHERE ma_pm = ? AND ma_nd = ? FOR UPDATE";
            $stmt_f = $conn->prepare($sql_find);
            if ($la_quan_ly) {
                $stmt_f->bind_param("i", $cancel_id);
            } else {
                $stmt_f->bind_param("ii", $cancel_id, $ma_nd);
            }
            $stmt_f->execute();
            $pm_row = $stmt_f->get_result()->fetch_assoc();
            $stmt_f->close();

            if (!$pm_row || $pm_row['trang_thai'] !== 'Chờ duyệt') {
                throw new Exception("Chỉ có thể hủy phiếu mượn đang ở trạng thái Chờ duyệt.");
            }

            $dc_cols = array_column($conn->query("SHOW COLUMNS FROM dung_cu")->fetch_all(MYSQLI_ASSOC), 'Field');
            $has_giu = in_array('so_luong_giu', $dc_cols, true);

            // Hoàn trả số lượng đã giữ về kho
            $stmt_items = $conn->prepare("SELECT ma_dc, so_luong_muon FROM chi_tiet_muon WHERE ma_pm = ?");
            $stmt_items->bind_param("i", $cancel_id);
            $stmt_items->execute();
            $items_cancel = $stmt_items->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt_items->close();

            $stmt_restore = $has_giu
                ? $conn->prepare("UPDATE dung_cu SET so_luong_kha_dung = so_luong_kha_dung + ?, so_luong_giu = GREATEST(0, so_luong_giu - ?) WHERE ma_dc = ?")
                : $conn->prepare("UPDATE dung_cu SET so_luong_kha_dung = so_luong_kha_dung + ? WHERE ma_dc = ?");

            foreach ($items_cancel as $it) {
                $sl_back = (int)$it['so_luong_muon'];
                $dc_id   = (int)$it['ma_dc'];
                if ($has_giu) {
                    $stmt_restore->bind_param("iii", $sl_back, $sl_back, $dc_id);
                } else {
                    $stmt_restore->bind_param("ii", $sl_back, $dc_id);
                }
                $stmt_restore->execute();
            }
            $stmt_restore->close();

            $stmt_upd = $conn->prepare("UPDATE phieu_muon SET trang_thai = 'Đã hủy' WHERE ma_pm = ?");
            $stmt_upd->bind_param("i", $cancel_id);
            $stmt_upd->execute();
            $stmt_upd->close();

            $conn->commit();
            header("Location: index.php?msg=" . urlencode("Đã hủy phiếu mượn #$cancel_id và hoàn trả dụng cụ về kho.") . "&type=success");
            exit();
        } catch (Exception $e) {
            $conn->rollback();
            header("Location: index.php?msg=" . urlencode($e->getMessage()) . "&type=danger");
            exit();
        }
    }
}

$thong_bao      = $_GET['msg'] ?? '';
$loai_thong_bao = $_GET['type'] ?? 'success';
$trang_thai_loc = $_GET['trang_thai'] ?? '';
$ds_trang_thai  = ['Chờ duyệt', 'Đang mượn', 'Đã trả', 'Quá hạn', 'Đã hủy'];

$sql = "
    SELECT
        pm.ma_pm, pm.ma_nd, nd.ho_ten, nd.ten_dang_nhap,
        pm.ngay_muon, pm.han_tra, pm.ngay_tra_thuc_te, pm.trang_thai, pm.ghi_chu,
        COUNT(ct.ma_ct) AS so_loai_dc,
        COALESCE(SUM(ct.so_luong_muon), 0) AS tong_so_luong
    FROM phieu_muon pm
    JOIN nguoi_dung nd ON pm.ma_nd = nd.ma_nd
    LEFT JOIN chi_tiet_muon ct ON pm.ma_pm = ct.ma_pm
";

$conditions = [];
$params = [];
$types = '';

if (!$la_quan_ly) {
    $conditions[] = "pm.ma_nd = ?";
    $params[] = $ma_nd;
    $types .= 'i';
}
if ($trang_thai_loc !== '' && in_array($trang_thai_loc, $ds_trang_thai, true)) {
    $conditions[] = "pm.trang_thai = ?";
    $params[] = $trang_thai_loc;
    $types .= 's';
}
if (!empty($conditions)) {
    $sql .= " WHERE " . implode(" AND ", $conditions);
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
    <title><?= !$la_quan_ly ? 'Phiếu mượn của tôi' : 'Danh sách phiếu mượn' ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { display: block; font-family: Arial, sans-serif; max-width: 1120px; margin: 24px auto; padding: 0 16px; background: #f8fafc; color: #0f172a; }
        .top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; gap: 12px; flex-wrap: wrap; }
        .filter-bar { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; }
        .filter-btn { padding: 6px 12px; border: 1px solid #cbd5e1; text-decoration: none; color: #334155; border-radius: 6px; background: #fff; font-size: 13px; }
        .filter-btn.active { background: #1d4ed8; color: #fff; border-color: #1d4ed8; font-weight: 600; }
        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 14px; }
        .alert-success { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
        .alert-danger { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
        table { width: 100%; border-collapse: collapse; background: #fff; }
        th, td { border: 1px solid #e2e8f0; padding: 10px 12px; text-align: left; vertical-align: middle; font-size: 13px; }
        th { background: #f1f5f9; color: #475569; font-weight: 600; }
        .btn { display: inline-block; padding: 6px 11px; text-decoration: none; border-radius: 6px; font-size: 12.5px; border: 1px solid #cbd5e1; color: #1e293b; background: #fff; font-weight: 600; cursor: pointer; }
        .btn-primary { background: #1d4ed8; color: #fff; border-color: #1d4ed8; }
        .btn-approve { background: #15803d; color: #fff; border-color: #15803d; }
        .btn-return { background: #b45309; color: #fff; border-color: #b45309; }
        .btn-cancel { background: #dc2626; color: #fff; border-color: #dc2626; }
        .status-overdue { color: #dc2626; font-weight: 700; }
        .status-borrowing { color: #2563eb; font-weight: 700; }
        .status-returned { color: #16a34a; font-weight: 700; }
        .status-pending { color: #d97706; font-weight: 700; }
        .status-cancelled { color: #64748b; font-weight: 700; }
    </style>
</head>
<body>
    <div class="top-bar">
        <h2><?= !$la_quan_ly ? 'Phiếu mượn dụng cụ của tôi' : 'Danh sách phiếu mượn dụng cụ' ?></h2>
        <div style="display:flex; gap:8px;">
            <a href="../auth/dashboard.php" class="btn">← Quay lại Trang chủ</a>
            <?php if ($la_quan_ly): ?>
                <a href="bien_ban.php" class="btn">Biên bản vi phạm</a>
            <?php endif; ?>
            <a href="create.php" class="btn btn-primary">+ Lập phiếu mượn</a>
        </div>
    </div>

    <?php if ($thong_bao !== ''): ?>
        <div class="alert alert-<?= $loai_thong_bao === 'danger' ? 'danger' : 'success' ?>">
            <?= htmlspecialchars($thong_bao, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <div class="filter-bar">
        <a href="index.php" class="filter-btn <?= $trang_thai_loc === '' ? 'active' : '' ?>">Tất cả</a>
        <?php foreach ($ds_trang_thai as $tt): ?>
            <a href="index.php?trang_thai=<?= urlencode($tt) ?>" class="filter-btn <?= $trang_thai_loc === $tt ? 'active' : '' ?>">
                <?= htmlspecialchars($tt, ENT_QUOTES, 'UTF-8') ?>
            </a>
        <?php endforeach; ?>
    </div>

    <table>
        <thead>
            <tr>
                <th>Mã PM</th>
                <th>Người mượn</th>
                <th>Ngày nhận</th>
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
                <tr><td colspan="9" style="text-align:center; color:#64748b; padding:24px;">Không có phiếu mượn nào phù hợp với bộ lọc.</td></tr>
            <?php else: ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <?php
                        $statusClass = match ($row['trang_thai']) {
                            'Quá hạn'   => 'status-overdue',
                            'Đang mượn' => 'status-borrowing',
                            'Đã trả'    => 'status-returned',
                            'Đã hủy'    => 'status-cancelled',
                            default     => 'status-pending',
                        };
                    ?>
                    <tr>
                        <td><strong>#<?= (int)$row['ma_pm'] ?></strong></td>
                        <td>
                            <?= htmlspecialchars($row['ho_ten'], ENT_QUOTES, 'UTF-8') ?><br>
                            <small style="color:#64748b;">(<?= htmlspecialchars($row['ten_dang_nhap'], ENT_QUOTES, 'UTF-8') ?>)</small>
                        </td>
                        <td><?= htmlspecialchars($row['ngay_muon'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="<?= $row['trang_thai'] === 'Quá hạn' ? 'status-overdue' : '' ?>"><?= htmlspecialchars($row['han_tra'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($row['ngay_tra_thuc_te'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= (int)$row['tong_so_luong'] ?> món (<?= (int)$row['so_loai_dc'] ?> loại)</td>
                        <td><span class="<?= $statusClass ?>"><?= htmlspecialchars($row['trang_thai'], ENT_QUOTES, 'UTF-8') ?></span></td>
                        <td><?= htmlspecialchars($row['ghi_chu'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                        <td>
                            <?php if ($la_quan_ly): ?>
                                <?php if ($row['trang_thai'] === 'Chờ duyệt'): ?>
                                    <a href="approve.php?id=<?= (int)$row['ma_pm'] ?>" class="btn btn-approve">Duyệt phiếu</a>
                                <?php elseif ($row['trang_thai'] === 'Đang mượn' || $row['trang_thai'] === 'Quá hạn'): ?>
                                    <a href="return.php?id=<?= (int)$row['ma_pm'] ?>" class="btn btn-return">Nhận trả thiết bị</a>
                                <?php else: ?>
                                    <span style="color:#64748b;">Hoàn tất</span>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php if ($row['trang_thai'] === 'Chờ duyệt'): ?>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Bạn có chắc chắn muốn hủy phiếu mượn #<?= (int)$row['ma_pm'] ?> không?');">
                                        <input type="hidden" name="action" value="cancel_pm">
                                        <input type="hidden" name="ma_pm" value="<?= (int)$row['ma_pm'] ?>">
                                        <button type="submit" class="btn btn-cancel">Hủy phiếu mượn</button>
                                    </form>
                                <?php elseif ($row['trang_thai'] === 'Đang mượn'): ?>
                                    <span style="color:#2563eb; font-weight:600;">Đang mượn</span>
                                <?php elseif ($row['trang_thai'] === 'Quá hạn'): ?>
                                    <span style="color:#dc2626; font-weight:600;">Quá hạn</span>
                                <?php elseif ($row['trang_thai'] === 'Đã hủy'): ?>
                                    <span style="color:#64748b; font-weight:600;">Đã hủy</span>
                                <?php else: ?>
                                    <span style="color:#16a34a; font-weight:600;">Hoàn tất</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html>