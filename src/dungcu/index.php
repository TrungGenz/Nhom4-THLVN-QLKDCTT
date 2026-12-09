<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['ma_nd']) && !isset($_SESSION['user_id']) && !isset($_SESSION['id']) && !isset($_SESSION['ten_dang_nhap'])) {
    header("Location: ../auth/login.php");
    exit();
}
if (!empty($_SESSION['bat_buoc_doi_mk'])) {
    header("Location: ../auth/doi_mat_khau.php");
    exit();
}

$ho_ten = $_SESSION['ho_ten'] ?? ($_SESSION['ten_dang_nhap'] ?? 'Quản trị viên');
$vai_tro_raw = strtolower((string)($_SESSION['vai_tro'] ?? 'admin'));
$vai_tro = match ($vai_tro_raw) {
    'admin', 'quan_tri', 'quản trị viên' => 'admin',
    'thukho', 'thu_kho', 'thủ kho' => 'thukho',
    default => 'nguoimuon',
};
$ten_vai_tro = match ($vai_tro) {
    'admin' => 'Quản trị viên',
    'thukho' => 'Thủ kho',
    default => 'Sinh viên',
};
$co_quyen_quan_ly = in_array($vai_tro, ['admin', 'thukho'], true);

$words = preg_split('/\s+/u', trim($ho_ten), -1, PREG_SPLIT_NO_EMPTY);
$initials = count($words) >= 2
    ? mb_strtoupper(mb_substr($words[count($words) - 2], 0, 1, 'UTF-8') . mb_substr($words[count($words) - 1], 0, 1, 'UTF-8'), 'UTF-8')
    : mb_strtoupper(mb_substr($ho_ten, 0, 2, 'UTF-8'), 'UTF-8');

$conn->set_charset('utf8mb4');
$colsInfo = $conn->query("SHOW COLUMNS FROM dung_cu")->fetch_all(MYSQLI_ASSOC);
$existingCols = array_column($colsInfo, 'Field');
$colTypes = [];
foreach ($colsInfo as $ci) {
    $colTypes[$ci['Field']] = strtolower((string)$ci['Type']);
}

$pickCol = function (array $candidates) use ($existingCols): ?string {
    foreach ($candidates as $c) {
        if (in_array($c, $existingCols, true)) return $c;
    }
    return null;
};

$idCol       = $pickCol(['ma_dc', 'id']) ?? 'ma_dc';
$codeCol     = $pickCol(['ma_dung_cu', 'ma_dc', 'id']) ?? $idCol;
$nameCol     = $pickCol(['ten_dc', 'ten_dung_cu']) ?? 'ten_dc';
$unitCol     = $pickCol(['don_vi_tinh', 'don_vi']);
$imgCol      = $pickCol(['hinh_anh', 'anh']);
$totalCol    = $pickCol(['so_luong_tong', 'tong_so_luong', 'so_luong']);
$borrowedCol = $pickCol(['so_luong_dang_muon', 'dang_muon']);
$reservedCol = $pickCol(['so_luong_giu', 'duoc_giu']);
$brokenCol   = $pickCol(['so_luong_hong', 'khong_the_cho_muon', 'hu_hong']);
$availCol    = $pickCol(['so_luong_kha_dung', 'kha_dung']) ?? 'so_luong_kha_dung';
$statusCol   = $pickCol(['tinh_trang', 'trang_thai']);

$catTextCol = null;
$joinSql = '';
$catSelect = "'Thể thao' AS _ten_nhom_mon";
$catFilterExpr = null;

foreach (['nhom_mon', 'mon_the_thao', 'loai_dung_cu', 'danh_muc', 'the_loai'] as $c) {
    if (in_array($c, $existingCols, true) && (str_contains($colTypes[$c], 'char') || str_contains($colTypes[$c], 'text') || str_contains($colTypes[$c], 'enum'))) {
        $catTextCol = $c;
        break;
    }
}
if ($catTextCol !== null) {
    $catSelect = "dc.`$catTextCol` AS _ten_nhom_mon";
    $catFilterExpr = "dc.`$catTextCol`";
} else {
    $catFkCol = $pickCol(['ma_nhom', 'ma_danh_muc', 'nhom_mon_id', 'danh_muc_id', 'loai_id']);
    if ($catFkCol !== null) {
        $allTables = array_map(fn($r) => (string)array_values($r)[0], $conn->query("SHOW TABLES")->fetch_all());
        foreach (['nhom_mon', 'nhom_mon_the_thao', 'danh_muc', 'loai_dung_cu'] as $tbl) {
            if (in_array($tbl, $allTables, true)) {
                $tCols = array_column($conn->query("SHOW COLUMNS FROM `$tbl`")->fetch_all(MYSQLI_ASSOC), 'Field');
                $tPk = null;
                foreach (['ma_nhom', 'ma_danh_muc', 'id'] as $pk) if (in_array($pk, $tCols, true)) { $tPk = $pk; break; }
                $tName = null;
                foreach (['ten_nhom', 'ten_nhom_mon', 'ten_danh_muc', 'ten_loai', 'ten'] as $nm) if (in_array($nm, $tCols, true)) { $tName = $nm; break; }
                if ($tPk && $tName) {
                    $joinSql = "LEFT JOIN `$tbl` dm ON dc.`$catFkCol` = dm.`$tPk`";
                    $catSelect = "COALESCE(dm.`$tName`, 'Thể thao') AS _ten_nhom_mon";
                    $catFilterExpr = "dm.`$tName`";
                    break;
                }
            }
        }
    }
}

$categories = [];
if ($catFilterExpr !== null) {
    $catRows = $conn->query("SELECT DISTINCT $catFilterExpr AS ten_nhom FROM dung_cu dc $joinSql WHERE $catFilterExpr IS NOT NULL AND $catFilterExpr != '' ORDER BY ten_nhom ASC")->fetch_all(MYSQLI_ASSOC);
    $categories = array_column($catRows, 'ten_nhom');
}

// Tham số lọc: Nhóm môn, Trạng thái kho (Còn kho / Hết kho), Từ khóa
$selectedCat   = trim($_GET['nhom_mon'] ?? '');
$stockFilter   = trim($_GET['trang_thai_kho'] ?? '');
$keyword       = trim($_GET['q'] ?? '');

$whereClauses = [];
if ($selectedCat !== '' && $catFilterExpr !== null) {
    $whereClauses[] = "$catFilterExpr = '" . $conn->real_escape_string($selectedCat) . "'";
}
if ($stockFilter === 'con_kho') {
    $whereClauses[] = "dc.`$availCol` > 0";
} elseif ($stockFilter === 'het_kho') {
    $whereClauses[] = "dc.`$availCol` <= 0";
}
if ($keyword !== '') {
    $escapedLike = "'" . $conn->real_escape_string('%' . $keyword . '%') . "'";
    $whereClauses[] = ($codeCol !== $nameCol)
        ? "(dc.`$nameCol` LIKE $escapedLike OR dc.`$codeCol` LIKE $escapedLike)"
        : "dc.`$nameCol` LIKE $escapedLike";
}
$whereSql = count($whereClauses) > 0 ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';

$allFilteredRows = $conn->query("SELECT dc.*, $catSelect FROM dung_cu dc $joinSql $whereSql ORDER BY dc.`$idCol` ASC")->fetch_all(MYSQLI_ASSOC);

$totalTypes = count($allFilteredRows);
$sumTotalUnits = 0;
$sumAvailUnits = 0;
foreach ($allFilteredRows as $r) {
    $a = (int)$r[$availCol];
    $b = $borrowedCol ? (int)$r[$borrowedCol] : 0;
    $g = $reservedCol ? (int)$r[$reservedCol] : 0;
    $k = $brokenCol ? (int)$r[$brokenCol] : 0;
    $t = ($totalCol && (int)$r[$totalCol] > 0) ? (int)$r[$totalCol] : ($a + $b + $g + $k);
    $sumTotalUnits += $t;
    $sumAvailUnits += $a;
}

$perPage = 10;
$totalPages = max(1, (int)ceil($totalTypes / $perPage));
$page = max(1, min($totalPages, (int)($_GET['page'] ?? 1)));
$items = array_slice($allFilteredRows, ($page - 1) * $perPage, $perPage);

function buildPageUrl(int $targetPage, string $cat, string $stock, string $kw): string {
    $params = ['page' => $targetPage];
    if ($cat !== '')   $params['nhom_mon'] = $cat;
    if ($stock !== '') $params['trang_thai_kho'] = $stock;
    if ($kw !== '')    $params['q'] = $kw;
    return 'index.php?' . http_build_query($params);
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $co_quyen_quan_ly ? 'Quản lý kho' : 'Tra cứu dụng cụ' ?> - Hệ thống Quản lý Kho dụng cụ Thể thao</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .btn-primary-add { display: inline-flex; align-items: center; gap: 8px; background: #2563eb; color: #fff; font-size: 13.5px; font-weight: 600; padding: 10px 16px; border-radius: 10px; text-decoration: none; white-space: nowrap; }
        .btn-primary-add:hover { background: #1d4ed8; }
        .filter-box { padding: 16px 20px; margin-bottom: 20px; }
        .filter-form { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .filter-control { height: 38px; padding: 0 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-family: inherit; font-size: 13.5px; background: #fff; outline: none; }
        .filter-select { min-width: 190px; }
        .filter-input { min-width: 220px; flex: 1; max-width: 300px; }
        .btn-filter { height: 38px; padding: 0 14px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; color: #334155; font-size: 13.5px; font-weight: 500; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; }
        .btn-reset-filter { height: 38px; padding: 0 10px; color: #64748b; text-decoration: none; font-size: 13px; display: inline-flex; align-items: center; gap: 5px; }
        .card-header-flex { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
        .badge-type-count { display: inline-block; margin-left: 8px; padding: 2px 9px; border-radius: 999px; background: #eff6ff; color: #2563eb; font-size: 12px; font-weight: 600; }
        .stock-summary { font-size: 13px; color: #64748b; display: flex; align-items: center; gap: 8px; }
        .stock-summary .avail-text { color: #16a34a; font-weight: 600; }
        .thumb-box { width: 38px; height: 38px; border-radius: 8px; background: #f1f5f9; border: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: center; color: #94a3b8; overflow: hidden; }
        .thumb-box img { width: 100%; height: 100%; object-fit: cover; }
        .item-meta { font-size: 12px; color: #64748b; margin-top: 2px; }
        .text-center { text-align: center !important; }
        .action-btns { display: inline-flex; align-items: center; gap: 6px; }
        .btn-icon-action { width: 30px; height: 30px; border-radius: 7px; display: inline-flex; align-items: center; justify-content: center; text-decoration: none; font-size: 12.5px; }
        .btn-icon-edit { background: #eff6ff; color: #2563eb; }
        .btn-icon-delete { background: #fef2f2; color: #ef4444; }
        .table-pagination { padding: 14px 20px; border-top: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; font-size: 13px; color: #64748b; flex-wrap: wrap; gap: 10px; }
        .page-links { display: flex; align-items: center; gap: 5px; }
        .page-btn { padding: 5px 11px; border-radius: 7px; border: 1px solid #e2e8f0; background: #fff; color: #334155; text-decoration: none; font-size: 12.5px; font-weight: 500; }
        .page-btn.active { background: #2563eb; border-color: #2563eb; color: #fff; }
        .page-btn.disabled { pointer-events: none; opacity: 0.45; }
    </style>
</head>
<body>
    <aside class="sidebar">
        <div>
            <div class="brand">
                <div class="brand-icon"><i class="fa-solid fa-bolt"></i></div>
                <div class="brand-name">Hệ thống Quản lý<br>Kho dụng cụ<br>Thể thao</div>
            </div>
            <div class="nav-section-title"><?= $vai_tro === 'nguoimuon' ? 'Không gian sinh viên' : 'Không gian quản trị' ?></div>
            <ul class="nav-menu">
                <li><a href="../auth/dashboard.php" class="nav-link"><i class="fa-solid fa-table-cells-large"></i> Trang chủ</a></li>
                <?php if ($vai_tro === 'admin'): ?>
                    <li><a href="../auth/index.php" class="nav-link"><i class="fa-solid fa-users"></i> Quản lý tài khoản</a></li>
                <?php endif; ?>
                <?php if ($co_quyen_quan_ly): ?>
                    <li><a href="index.php" class="nav-link active"><i class="fa-solid fa-cube"></i> Quản lý kho</a></li>
                    <li><a href="../muontra/index.php" class="nav-link"><i class="fa-regular fa-circle-check"></i> Duyệt phiếu</a></li>
                    <li><a href="../muontra/bien_ban.php" class="nav-link"><i class="fa-solid fa-triangle-exclamation"></i> Biên bản vi phạm</a></li>
                <?php else: ?>
                    <li><a href="index.php" class="nav-link active"><i class="fa-solid fa-basketball"></i> Tra cứu dụng cụ</a></li>
                    <li><a href="../muontra/index.php" class="nav-link"><i class="fa-solid fa-file-lines"></i> Phiếu mượn của tôi</a></li>
                <?php endif; ?>
            </ul>
        </div>
        <div class="sidebar-bottom">
            <div class="system-status-box">
                <div class="system-status-title"><i class="fa-solid fa-box-archive"></i> Kho dụng cụ thể thao</div>
                <div class="system-status-sub"><span class="dot-green"></span> Hệ thống đang hoạt động</div>
            </div>
            <div class="user-footer">
                <div class="user-footer-info">
                    <div class="avatar-circle"><?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?></div>
                    <div>
                        <div class="user-footer-name"><?= htmlspecialchars($ho_ten, ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="user-footer-role"><?= $ten_vai_tro ?></div>
                    </div>
                </div>
                <a href="../auth/logout.php" class="btn-logout" title="Đăng xuất"><i class="fa-solid fa-right-from-bracket"></i></a>
            </div>
        </div>
    </aside>

    <div class="main-wrapper">
        <header class="top-header">
            <div class="breadcrumb">
                <a href="../auth/dashboard.php" style="color:inherit;text-decoration:none;"><i class="fa-solid fa-house"></i></a>
                <span>/</span>
                <span class="current"><?= $co_quyen_quan_ly ? 'Quản lý kho' : 'Tra cứu dụng cụ' ?></span>
            </div>
            <div class="header-right">
                <div class="header-user">
                    <div>
                        <div class="header-user-name">Chào mừng <?= htmlspecialchars($ho_ten, ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="header-user-role"><?= $ten_vai_tro ?></div>
                    </div>
                    <div class="header-avatar"><?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </div>
        </header>

        <main class="content">
            <div class="page-header">
                <div>
                    <h1 class="page-title"><?= $co_quyen_quan_ly ? 'Quản lý kho dụng cụ' : 'Danh mục dụng cụ thể thao' ?></h1>
                    <p class="page-subtitle">Quản lý danh mục, theo dõi số lượng và tình trạng dụng cụ trong kho.</p>
                </div>
                <?php if ($co_quyen_quan_ly): ?>
                    <a href="them.php" class="btn-primary-add"><i class="fa-solid fa-plus"></i> Thêm dụng cụ</a>
                <?php endif; ?>
            </div>

            <div class="card filter-box">
                <form method="GET" action="index.php" class="filter-form">
                    <select name="nhom_mon" class="filter-control filter-select" onchange="this.form.submit()">
                        <option value="">Chọn nhóm môn thể thao</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>" <?= $selectedCat === $cat ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <!-- Bộ lọc trạng thái kho Còn kho / Hết kho (TC_02_04) -->
                    <select name="trang_thai_kho" class="filter-control filter-select" onchange="this.form.submit()">
                        <option value="">Trạng thái kho (Tất cả)</option>
                        <option value="con_kho" <?= $stockFilter === 'con_kho' ? 'selected' : '' ?>>Còn kho</option>
                        <option value="het_kho" <?= $stockFilter === 'het_kho' ? 'selected' : '' ?>>Hết kho</option>
                    </select>

                    <input type="text" name="q" class="filter-control filter-input" placeholder="Tìm tên dụng cụ..." value="<?= htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8') ?>">

                    <button type="submit" class="btn-filter"><i class="fa-solid fa-magnifying-glass"></i> Tìm kiếm</button>

                    <?php if ($selectedCat !== '' || $stockFilter !== '' || $keyword !== ''): ?>
                        <a href="index.php" class="btn-reset-filter"><i class="fa-solid fa-rotate-left"></i> Đặt lại</a>
                    <?php endif; ?>
                </form>
            </div>

            <div class="card">
                <div class="card-header card-header-flex">
                    <div>
                        <h2 class="card-title">Chi tiết Kho thiết bị <span class="badge-type-count"><?= $totalTypes ?> loại dụng cụ</span></h2>
                        <p class="card-subtitle">Danh sách dụng cụ và số lượng hiện có trong kho.</p>
                    </div>
                    <div class="stock-summary">
                        <span><?= $sumTotalUnits ?> dụng cụ</span>
                        <span>•</span>
                        <span class="avail-text"><?= $sumAvailUnits ?> khả dụng</span>
                    </div>
                </div>

                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Mã đồ dùng</th>
                                <th>Hình ảnh</th>
                                <th>Tên dụng cụ</th>
                                <th class="text-center">Tổng số lượng</th>
                                <th class="text-center">Đang mượn</th>
                                <th class="text-center">Được giữ</th>
                                <th class="text-center">Không thể cho mượn</th>
                                <th class="text-center">Khả dụng</th>
                                <th class="text-center">Tình trạng</th>
                                <?php if ($co_quyen_quan_ly): ?>
                                    <th class="text-center">Hành động</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($items)): ?>
                                <tr>
                                    <td colspan="<?= $co_quyen_quan_ly ? 10 : 9 ?>" style="text-align:center; padding:28px; color:#64748b;">Không tìm thấy dụng cụ nào phù hợp trong kho.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($items as $row):
                                    $idVal       = $row[$idCol] ?? '';
                                    $rawCode     = (string)($row[$codeCol] ?? $idVal);
                                    $codeVal     = ctype_digit($rawCode) ? ('DC' . str_pad($rawCode, 3, '0', STR_PAD_LEFT)) : $rawCode;
                                    $nameVal     = $row[$nameCol] ?? 'Chưa đặt tên';
                                    $catVal      = $row['_ten_nhom_mon'] ?? 'Thể thao';
                                    $unitVal     = $unitCol ? ($row[$unitCol] ?? 'Cái') : 'Cái';
                                    $imgVal      = $imgCol ? trim((string)($row[$imgCol] ?? '')) : '';
                                    $availVal    = (int)$row[$availCol];
                                    $borrowedVal = $borrowedCol ? (int)$row[$borrowedCol] : 0;
                                    $reservedVal = $reservedCol ? (int)$row[$reservedCol] : 0;
                                    $brokenVal   = $brokenCol ? (int)$row[$brokenCol] : 0;
                                    $totalVal    = ($totalCol && (int)$row[$totalCol] > 0) ? (int)$row[$totalCol] : ($availVal + $borrowedVal + $reservedVal + $brokenVal);
                                    $statusVal   = $statusCol ? trim((string)($row[$statusCol] ?? 'Tốt')) : 'Tốt';
                                    if ($statusVal === '') $statusVal = 'Tốt';
                                    $pillClass   = $availVal > 0 ? 'pill-green' : 'pill-red';
                                ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($codeVal, ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td>
                                            <div class="thumb-box">
                                                <?php if ($imgVal !== ''): ?>
                                                    <img src="<?= htmlspecialchars($imgVal, ENT_QUOTES, 'UTF-8') ?>" alt="">
                                                <?php else: ?>
                                                    <i class="fa-regular fa-image"></i>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <strong><?= htmlspecialchars($nameVal, ENT_QUOTES, 'UTF-8') ?></strong>
                                            <div class="item-meta"><?= htmlspecialchars($catVal, ENT_QUOTES, 'UTF-8') ?> • Đơn vị: <?= htmlspecialchars($unitVal, ENT_QUOTES, 'UTF-8') ?></div>
                                        </td>
                                        <td class="text-center"><strong><?= $totalVal ?></strong></td>
                                        <td class="text-center"><?= $borrowedVal ?></td>
                                        <td class="text-center"><?= $reservedVal ?></td>
                                        <td class="text-center"><?= $brokenVal ?></td>
                                        <td class="text-center" style="font-weight:700; color:<?= $availVal > 0 ? '#16a34a' : '#dc2626' ?>;"><?= $availVal ?></td>
                                        <td class="text-center"><span class="pill <?= $pillClass ?>"><?= $availVal > 0 ? htmlspecialchars($statusVal, ENT_QUOTES, 'UTF-8') : 'Hết kho' ?></span></td>
                                        <?php if ($co_quyen_quan_ly): ?>
                                            <td class="text-center">
                                                <div class="action-btns">
                                                    <a href="sua.php?id=<?= urlencode((string)$idVal) ?>" class="btn-icon-action btn-icon-edit" title="Sửa"><i class="fa-solid fa-pen"></i></a>
                                                    <a href="xoa.php?id=<?= urlencode((string)$idVal) ?>" class="btn-icon-action btn-icon-delete" title="Xóa" onclick="return confirm('Xóa dụng cụ này?');"><i class="fa-regular fa-trash-can"></i></a>
                                                </div>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="table-pagination">
                    <div>Hiển thị <?= count($items) ?> / <?= $totalTypes ?> loại dụng cụ</div>
                    <?php if ($totalPages > 1): ?>
                        <div class="page-links">
                            <a href="<?= buildPageUrl(max(1, $page - 1), $selectedCat, $stockFilter, $keyword) ?>" class="page-btn <?= $page <= 1 ? 'disabled' : '' ?>">Trước</a>
                            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                                <a href="<?= buildPageUrl($p, $selectedCat, $stockFilter, $keyword) ?>" class="page-btn <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
                            <?php endfor; ?>
                            <a href="<?= buildPageUrl(min($totalPages, $page + 1), $selectedCat, $stockFilter, $keyword) ?>" class="page-btn <?= $page >= $totalPages ? 'disabled' : '' ?>">Sau</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</body>
</html>