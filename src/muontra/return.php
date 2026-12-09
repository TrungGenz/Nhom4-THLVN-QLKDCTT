<?php
session_start();
date_default_timezone_set('Asia/Ho_Chi_Minh');
require_once '../config/db.php';

if (!isset($_SESSION['ma_nd'])) {
    header("Location: ../auth/login.php");
    exit();
}
if (!in_array($_SESSION['vai_tro'] ?? '', ['admin', 'thukho'], true)) {
    header("Location: index.php?msg=" . urlencode("Bạn không có quyền nhận trả thiết bị!") . "&type=danger");
    exit();
}

$ma_pm = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$loi = '';
$phieu = null;
$chi_tiet = [];

if ($ma_pm <= 0) {
    $loi = 'Mã phiếu mượn không hợp lệ.';
} else {
    $stmt = $conn->prepare("
        SELECT pm.ma_pm, pm.ma_nd, pm.ngay_muon, pm.han_tra, pm.trang_thai, pm.ghi_chu, nd.ho_ten, nd.ten_dang_nhap
        FROM phieu_muon pm
        JOIN nguoi_dung nd ON pm.ma_nd = nd.ma_nd
        WHERE pm.ma_pm = ?
    ");
    $stmt->bind_param("i", $ma_pm);
    $stmt->execute();
    $phieu = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$phieu) {
        $loi = "Không tìm thấy phiếu mượn #$ma_pm.";
    } else {
        $stmt_ct = $conn->prepare("
            SELECT ct.ma_ct, ct.ma_dc, ct.so_luong_muon, dc.ten_dc, dc.don_vi_tinh
            FROM chi_tiet_muon ct
            JOIN dung_cu dc ON ct.ma_dc = dc.ma_dc
            WHERE ct.ma_pm = ?
        ");
        $stmt_ct->bind_param("i", $ma_pm);
        $stmt_ct->execute();
        $chi_tiet = $stmt_ct->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt_ct->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $phieu && $loi === '') {
    if (!in_array($phieu['trang_thai'], ['Đang mượn', 'Quá hạn'], true)) {
        $loi = 'Chỉ có thể nhận trả phiếu đang ở trạng thái Đang mượn hoặc Quá hạn.';
    } else {
        $sl_dat_post  = $_POST['so_luong_dat'] ?? [];
        $sl_hong_post = $_POST['so_luong_hong'] ?? [];

        $tong_muon_phieu = 0;
        $tong_kiem_dem   = 0;
        $tong_hong_all   = 0;
        $vi_pham_lines   = [];
        $parsed_items    = [];

        foreach ($chi_tiet as $ct) {
            $ma_ct   = (int)$ct['ma_ct'];
            $sl_muon = (int)$ct['so_luong_muon'];
            $sl_dat  = (int)($sl_dat_post[$ma_ct] ?? 0);
            $sl_hong = (int)($sl_hong_post[$ma_ct] ?? 0);

            $tong_muon_phieu += $sl_muon;
            $tong_kiem_dem   += ($sl_dat + $sl_hong);

            if ($sl_dat < 0 || $sl_hong < 0 || ($sl_dat + $sl_hong) !== $sl_muon) {
                $loi = "Tổng số lượng kiểm đếm phải bằng tổng số lượng đã mượn ($sl_muon)";
                break;
            }

            if ($sl_hong > 0) {
                $tong_hong_all += $sl_hong;
                $vi_pham_lines[] = "{$ct['ten_dc']}: hư hỏng/mất {$sl_hong} {$ct['don_vi_tinh']} (trên tổng {$sl_muon} mượn)";
            }

            $parsed_items[] = [
                'ma_dc'   => (int)$ct['ma_dc'],
                'sl_muon' => $sl_muon,
                'sl_dat'  => $sl_dat,
                'sl_hong' => $sl_hong,
            ];
        }

        if ($loi === '' && $tong_kiem_dem !== $tong_muon_phieu) {
            $loi = "Tổng số lượng kiểm đếm phải bằng tổng số lượng đã mượn ($tong_muon_phieu)";
        }

        if ($loi === '') {
            $dc_cols  = array_column($conn->query("SHOW COLUMNS FROM dung_cu")->fetch_all(MYSQLI_ASSOC), 'Field');
            $has_muon = in_array('so_luong_dang_muon', $dc_cols, true);
            $has_hong = in_array('so_luong_hong', $dc_cols, true);

            $conn->begin_transaction();
            try {
                foreach ($parsed_items as $p) {
                    $sets = ["so_luong_kha_dung = so_luong_kha_dung + ?"];
                    $types = "i";
                    $vals  = [$p['sl_dat']];

                    if ($has_muon) {
                        $sets[] = "so_luong_dang_muon = GREATEST(0, so_luong_dang_muon - ?)";
                        $types .= "i";
                        $vals[]  = $p['sl_muon'];
                    }
                    if ($has_hong && $p['sl_hong'] > 0) {
                        $sets[] = "so_luong_hong = so_luong_hong + ?";
                        $types .= "i";
                        $vals[]  = $p['sl_hong'];
                    }

                    $types .= "i";
                    $vals[]  = $p['ma_dc'];

                    $sql_dc = "UPDATE dung_cu SET " . implode(', ', $sets) . " WHERE ma_dc = ?";
                    $st_dc = $conn->prepare($sql_dc);
                    $st_dc->bind_param($types, ...$vals);
                    $st_dc->execute();
                    $st_dc->close();
                }

                $now = date('Y-m-d H:i:s');
                $stmt_pm = $conn->prepare("UPDATE phieu_muon SET trang_thai = 'Đã trả', ngay_tra_thuc_te = ? WHERE ma_pm = ?");
                $stmt_pm->bind_param("si", $now, $ma_pm);
                $stmt_pm->execute();
                $stmt_pm->close();

                $conn->commit();

                // Nếu có phát sinh hư hỏng / mất mát -> tự động chuyển sang form Lập biên bản vi phạm (TC_NT_02, TC_BB_01)
                if ($tong_hong_all > 0) {
                    $_SESSION['pending_violation'] = [
                        'ma_pm'    => $ma_pm,
                        'ma_nd'    => (int)$phieu['ma_nd'],
                        'noi_dung' => implode("; ", $vi_pham_lines),
                    ];
                    header("Location: bien_ban.php?ma_pm=" . $ma_pm);
                    exit();
                }

                header("Location: index.php?msg=" . urlencode("Đã nhận trả đầy đủ thiết bị cho phiếu #$ma_pm.") . "&type=success");
                exit();
            } catch (Exception $e) {
                $conn->rollback();
                $loi = 'Lỗi: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Nhận trả thiết bị - Phiếu #<?= $ma_pm ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { display: block; font-family: Arial, sans-serif; max-width: 860px; margin: 24px auto; padding: 0 16px; background: #f8fafc; color: #0f172a; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px; }
        table { width: 100%; border-collapse: collapse; margin: 16px 0; }
        th, td { border: 1px solid #e2e8f0; padding: 10px 12px; text-align: left; font-size: 13.5px; }
        th { background: #f1f5f9; }
        input[type="number"] { width: 90px; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 6px; }
        .alert-error { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; padding: 12px 14px; border-radius: 8px; margin-bottom: 16px; font-weight: 600; }
        .btn { display: inline-block; padding: 9px 15px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #1e293b; text-decoration: none; font-weight: 600; font-size: 13.5px; cursor: pointer; }
        .btn-primary { background: #2563eb; border-color: #2563eb; color: #fff; }
    </style>
</head>
<body>
    <div style="margin-bottom: 14px;">
        <a href="index.php" class="btn">← Quay lại danh sách</a>
    </div>

    <div class="card">
        <h2 style="margin:0 0 12px;">Nhận trả thiết bị — Phiếu #<?= $ma_pm ?></h2>

        <?php if ($loi !== ''): ?>
            <div class="alert-error"><?= htmlspecialchars($loi, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($phieu): ?>
            <p style="margin:4px 0;"><strong>Người mượn:</strong> <?= htmlspecialchars($phieu['ho_ten']) ?> (<?= htmlspecialchars($phieu['ten_dang_nhap']) ?>)</p>
            <p style="margin:4px 0 14px;"><strong>Ngày nhận:</strong> <?= htmlspecialchars($phieu['ngay_muon']) ?> | <strong>Hạn trả:</strong> <?= htmlspecialchars($phieu['han_tra']) ?></p>

            <form method="POST" novalidate>
                <input type="hidden" name="id" value="<?= (int)$phieu['ma_pm'] ?>">
                <table>
                    <thead>
                        <tr>
                            <th>Tên dụng cụ</th>
                            <th>Số lượng mượn</th>
                            <th>Số lượng đạt (Tốt)</th>
                            <th>Hư hỏng / Mất mát</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($chi_tiet as $ct):
                            $cid = (int)$ct['ma_ct'];
                            $slm = (int)$ct['so_luong_muon'];
                            $val_dat  = isset($_POST['so_luong_dat'][$cid]) ? (int)$_POST['so_luong_dat'][$cid] : $slm;
                            $val_hong = isset($_POST['so_luong_hong'][$cid]) ? (int)$_POST['so_luong_hong'][$cid] : 0;
                        ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($ct['ten_dc']) ?></strong></td>
                                <td><strong><?= $slm ?></strong> <?= htmlspecialchars($ct['don_vi_tinh']) ?></td>
                                <td><input type="number" name="so_luong_dat[<?= $cid ?>]" value="<?= $val_dat ?>" min="0"></td>
                                <td><input type="number" name="so_luong_hong[<?= $cid ?>]" value="<?= $val_hong ?>" min="0"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <button type="submit" class="btn btn-primary">Ghi nhận / Lưu</button>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>