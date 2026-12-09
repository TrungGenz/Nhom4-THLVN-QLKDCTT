<?php
session_start();
date_default_timezone_set('Asia/Ho_Chi_Minh');
require_once '../config/db.php';

if (!isset($_SESSION['ma_nd'])) {
    header("Location: ../auth/login.php");
    exit();
}
if (!in_array($_SESSION['vai_tro'] ?? '', ['admin', 'thukho'], true)) {
    header("Location: index.php");
    exit();
}

// Tự động đảm bảo bảng bien_ban_vi_pham tồn tại
$conn->query("
    CREATE TABLE IF NOT EXISTS bien_ban_vi_pham (
        ma_bb INT AUTO_INCREMENT PRIMARY KEY,
        ma_pm INT NOT NULL,
        ma_nd INT NOT NULL,
        noi_dung_vi_pham TEXT NULL,
        tam_ngung_muon TINYINT(1) NOT NULL DEFAULT 0,
        tu_ngay DATE NULL,
        den_ngay DATE NULL,
        co_boi_hoan TINYINT(1) NOT NULL DEFAULT 0,
        hinh_thuc_boi_hoan VARCHAR(100) NULL,
        so_tien_boi_hoan DECIMAL(12,2) NOT NULL DEFAULT 0,
        vat_boi_hoan VARCHAR(255) NULL,
        ngay_lap DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Tạo mã biên bản tự động dạng BB-2026-xxx
$row_next = $conn->query("SELECT COALESCE(MAX(ma_bb), 0) + 1 AS next_id FROM bien_ban_vi_pham")->fetch_assoc();
$next_bb_num = (int)($row_next['next_id'] ?? 1);
$ma_bb_code  = 'BB-' . date('Y') . '-' . str_pad((string)$next_bb_num, 3, '0', STR_PAD_LEFT);

$pending = $_SESSION['pending_violation'] ?? null;
$ma_pm_prefill   = (int)($_GET['ma_pm'] ?? ($pending['ma_pm'] ?? 0));
$noi_dung_prefill = ($pending && (int)$pending['ma_pm'] === $ma_pm_prefill) ? ($pending['noi_dung'] ?? '') : '';

$phieu_info = null;
if ($ma_pm_prefill > 0) {
    $st = $conn->prepare("
        SELECT pm.ma_pm, pm.ma_nd, nd.ho_ten, nd.ten_dang_nhap
        FROM phieu_muon pm
        JOIN nguoi_dung nd ON pm.ma_nd = nd.ma_nd
        WHERE pm.ma_pm = ?
    ");
    $st->bind_param("i", $ma_pm_prefill);
    $st->execute();
    $phieu_info = $st->get_result()->fetch_assoc();
    $st->close();
}

$loi = '';
$thanh_cong = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ma_pm            = (int)($_POST['ma_pm'] ?? 0);
    $ma_nd            = (int)($_POST['ma_nd'] ?? 0);
    $noi_dung_vi_pham = trim($_POST['noi_dung_vi_pham'] ?? '');

    $tam_ngung_muon = isset($_POST['tam_ngung_muon']) ? 1 : 0;
    $tu_ngay        = trim($_POST['tu_ngay'] ?? '');
    $den_ngay       = trim($_POST['den_ngay'] ?? '');

    $co_boi_hoan        = isset($_POST['co_boi_hoan']) ? 1 : 0;
    $hinh_thuc_boi_hoan = trim($_POST['hinh_thuc_boi_hoan'] ?? 'Nộp tiền phạt');
    $so_tien_raw        = str_replace([',', '.', ' '], '', trim((string)($_POST['so_tien_boi_hoan'] ?? '0')));
    $so_tien_boi_hoan   = (float)$so_tien_raw;
    $vat_boi_hoan       = trim($_POST['vat_boi_hoan'] ?? '');

    if ($ma_pm <= 0 || $ma_nd <= 0) {
        $loi = 'Vui lòng chọn phiếu mượn / sinh viên vi phạm.';
    } elseif ($tam_ngung_muon === 1 && ($tu_ngay === '' || $den_ngay === '' || strtotime($den_ngay) <= strtotime($tu_ngay))) {
        // Pass TC_TN_02
        $loi = 'Ngày kết thúc ngưng quyền mượn phải sau ngày bắt đầu';
    } elseif ($co_boi_hoan === 1 && $so_tien_boi_hoan <= 0) {
        // Pass TC_BH_02
        $loi = 'Số tiền bồi hoàn phải lớn hơn 0';
    } else {
        $tu_ngay_sql  = ($tam_ngung_muon === 1) ? $tu_ngay : null;
        $den_ngay_sql = ($tam_ngung_muon === 1) ? $den_ngay : null;
        $ht_sql       = ($co_boi_hoan === 1) ? $hinh_thuc_boi_hoan : null;
        $tien_sql     = ($co_boi_hoan === 1) ? $so_tien_boi_hoan : 0;
        $vat_sql      = ($co_boi_hoan === 1) ? $vat_boi_hoan : null;

        $stmt_ins = $conn->prepare("
            INSERT INTO bien_ban_vi_pham
                (ma_pm, ma_nd, noi_dung_vi_pham, tam_ngung_muon, tu_ngay, den_ngay, co_boi_hoan, hinh_thuc_boi_hoan, so_tien_boi_hoan, vat_boi_hoan)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt_ins->bind_param(
            "iisissisds",
            $ma_pm,
            $ma_nd,
            $noi_dung_vi_pham,
            $tam_ngung_muon,
            $tu_ngay_sql,
            $den_ngay_sql,
            $co_boi_hoan,
            $ht_sql,
            $tien_sql,
            $vat_sql
        );

        if ($stmt_ins->execute()) {
            unset($_SESSION['pending_violation']);
            $thanh_cong = "Lưu biên bản vi phạm $ma_bb_code thành công!";
        } else {
            $loi = 'Lỗi lưu biên bản: ' . $conn->error;
        }
        $stmt_ins->close();
    }
}

$ds_phieu = $conn->query("
    SELECT pm.ma_pm, pm.ma_nd, nd.ho_ten, nd.ten_dang_nhap
    FROM phieu_muon pm
    JOIN nguoi_dung nd ON pm.ma_nd = nd.ma_nd
    ORDER BY pm.ma_pm DESC
")->fetch_all(MYSQLI_ASSOC);

$ds_bien_ban = $conn->query("
    SELECT bb.*, nd.ho_ten, nd.ten_dang_nhap
    FROM bien_ban_vi_pham bb
    JOIN nguoi_dung nd ON bb.ma_nd = nd.ma_nd
    ORDER BY bb.ma_bb DESC
")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Lập biên bản vi phạm <?= htmlspecialchars($ma_bb_code) ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { display: block; font-family: Arial, sans-serif; max-width: 960px; margin: 24px auto; padding: 0 16px; background: #f8fafc; color: #0f172a; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px; margin-bottom: 20px; }
        .form-group { margin-bottom: 14px; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        label { display: block; font-weight: 600; font-size: 13.5px; margin-bottom: 6px; }
        input[type="text"], input[type="number"], input[type="date"], select, textarea {
            width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 8px; box-sizing: border-box; font-size: 14px;
        }
        .section-box { border: 1px solid #e2e8f0; background: #f8fafc; padding: 14px 16px; border-radius: 10px; margin-bottom: 14px; }
        .checkbox-label { display: flex; align-items: center; gap: 8px; font-weight: 700; cursor: pointer; margin-bottom: 10px; }
        .checkbox-label input { width: 16px; height: 16px; }
        .btn { display: inline-block; padding: 9px 15px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #1e293b; text-decoration: none; font-weight: 600; font-size: 13.5px; cursor: pointer; }
        .btn-primary { background: #2563eb; border-color: #2563eb; color: #fff; }
        .alert-success { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; padding: 12px 14px; border-radius: 8px; margin-bottom: 16px; font-weight: 600; }
        .alert-error { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; padding: 12px 14px; border-radius: 8px; margin-bottom: 16px; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #e2e8f0; padding: 9px 11px; text-align: left; font-size: 13px; }
        th { background: #f1f5f9; }
    </style>
</head>
<body>
    <div style="margin-bottom: 14px;">
        <a href="index.php" class="btn">← Quay lại danh sách phiếu mượn</a>
    </div>

    <div class="card">
        <h2 style="margin:0 0 16px;">Lập biên bản vi phạm <?= htmlspecialchars($ma_bb_code) ?></h2>

        <?php if ($loi !== ''): ?>
            <div class="alert-error"><?= htmlspecialchars($loi, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php if ($thanh_cong !== ''): ?>
            <div class="alert-success"><?= htmlspecialchars($thanh_cong, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <div class="form-group">
                <label for="ma_pm_select">Phiếu mượn &amp; Sinh viên vi phạm:</label>
                <select id="ma_pm_select" name="ma_pm" onchange="syncMaNd(this)" required>
                    <option value="">-- Chọn phiếu mượn --</option>
                    <?php foreach ($ds_phieu as $p): ?>
                        <option value="<?= (int)$p['ma_pm'] ?>"
                                data-mand="<?= (int)$p['ma_nd'] ?>"
                                <?= (int)$p['ma_pm'] === $ma_pm_prefill ? 'selected' : '' ?>>
                            Phiếu #<?= (int)$p['ma_pm'] ?> — <?= htmlspecialchars($p['ho_ten']) ?> (<?= htmlspecialchars($p['ten_dang_nhap']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="hidden" id="ma_nd" name="ma_nd" value="<?= (int)($phieu_info['ma_nd'] ?? ($_POST['ma_nd'] ?? 0)) ?>">
            </div>

            <div class="form-group">
                <label for="noi_dung_vi_pham">Nội dung vi phạm / Thiết bị hư hỏng:</label>
                <textarea id="noi_dung_vi_pham" name="noi_dung_vi_pham" rows="3" placeholder="Mô tả chi tiết thiết bị hư hỏng hoặc mất mát..."><?= htmlspecialchars($_POST['noi_dung_vi_pham'] ?? $noi_dung_prefill, ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <!-- Tạm ngưng quyền mượn (TC_TN_01, TC_TN_02) -->
            <div class="section-box">
                <label class="checkbox-label">
                    <input type="checkbox" name="tam_ngung_muon" id="tam_ngung_muon" <?= isset($_POST['tam_ngung_muon']) ? 'checked' : '' ?>>
                    Tạm ngưng quyền mượn
                </label>
                <div class="grid-2">
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="tu_ngay">Từ ngày (Ngày bắt đầu):</label>
                        <input type="date" id="tu_ngay" name="tu_ngay" value="<?= htmlspecialchars($_POST['tu_ngay'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="den_ngay">Đến ngày (Ngày kết thúc):</label>
                        <input type="date" id="den_ngay" name="den_ngay" value="<?= htmlspecialchars($_POST['den_ngay'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                </div>
            </div>

            <!-- Ghi nhận bồi hoàn (TC_BH_01, TC_BH_02) -->
            <div class="section-box">
                <label class="checkbox-label">
                    <input type="checkbox" name="co_boi_hoan" id="co_boi_hoan" <?= isset($_POST['co_boi_hoan']) ? 'checked' : '' ?>>
                    Ghi nhận bồi hoàn
                </label>
                <div class="grid-2">
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="hinh_thuc_boi_hoan">Hình thức bồi hoàn:</label>
                        <select id="hinh_thuc_boi_hoan" name="hinh_thuc_boi_hoan">
                            <option value="Nộp tiền phạt" <?= ($_POST['hinh_thuc_boi_hoan'] ?? '') === 'Nộp tiền phạt' ? 'selected' : '' ?>>Nộp tiền phạt</option>
                            <option value="Mua đền vật tư" <?= ($_POST['hinh_thuc_boi_hoan'] ?? '') === 'Mua đền vật tư' ? 'selected' : '' ?>>Mua đền vật tư</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="so_tien_boi_hoan">Số tiền bồi hoàn (VNĐ):</label>
                        <input type="number" id="so_tien_boi_hoan" name="so_tien_boi_hoan" value="<?= htmlspecialchars($_POST['so_tien_boi_hoan'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Ví dụ: 200000">
                    </div>
                </div>
                <div class="form-group" style="margin-top:10px; margin-bottom:0;">
                    <label for="vat_boi_hoan">Vật bồi hoàn / Chi tiết thêm:</label>
                    <input type="text" id="vat_boi_hoan" name="vat_boi_hoan" value="<?= htmlspecialchars($_POST['vat_boi_hoan'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Ghi chú biên lai hoặc vật tư thay thế">
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Lưu biên bản</button>
        </form>
    </div>

    <div class="card">
        <h3 style="margin:0 0 12px;">Lịch sử biên bản vi phạm &amp; bồi hoàn</h3>
        <table>
            <thead>
                <tr>
                    <th>Mã BB</th>
                    <th>Phiếu mượn</th>
                    <th>Sinh viên</th>
                    <th>Nội dung vi phạm</th>
                    <th>Tạm ngưng quyền mượn</th>
                    <th>Bồi hoàn</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($ds_bien_ban)): ?>
                    <tr><td colspan="6" style="text-align:center; color:#64748b;">Chưa có biên bản vi phạm nào.</td></tr>
                <?php else: ?>
                    <?php foreach ($ds_bien_ban as $bb):
                        $code = 'BB-' . date('Y', strtotime($bb['ngay_lap'])) . '-' . str_pad((string)$bb['ma_bb'], 3, '0', STR_PAD_LEFT);
                    ?>
                        <tr>
                            <td><strong><?= $code ?></strong></td>
                            <td>#<?= (int)$bb['ma_pm'] ?></td>
                            <td><?= htmlspecialchars($bb['ho_ten']) ?> (<?= htmlspecialchars($bb['ten_dang_nhap']) ?>)</td>
                            <td><?= htmlspecialchars($bb['noi_dung_vi_pham'] ?? '') ?></td>
                            <td>
                                <?php if ((int)$bb['tam_ngung_muon'] === 1): ?>
                                    <span style="color:#dc2626; font-weight:600;"><?= htmlspecialchars($bb['tu_ngay']) ?> → <?= htmlspecialchars($bb['den_ngay']) ?></span>
                                <?php else: ?>
                                    Không
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ((int)$bb['co_boi_hoan'] === 1): ?>
                                    <span style="color:#15803d; font-weight:600;"><?= htmlspecialchars($bb['hinh_thuc_boi_hoan']) ?>: <?= number_format((float)$bb['so_tien_boi_hoan'], 0, ',', '.') ?> VNĐ</span>
                                <?php else: ?>
                                    Không
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <script>
        function syncMaNd(sel) {
            const opt = sel.options[sel.selectedIndex];
            document.getElementById('ma_nd').value = opt ? (opt.getAttribute('data-mand') || 0) : 0;
        }
        syncMaNd(document.getElementById('ma_pm_select'));
    </script>
</body>
</html>