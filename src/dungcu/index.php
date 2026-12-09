<?php
session_start();
require_once __DIR__ . '/../config/db.php';

// Kiểm tra đăng nhập đồng bộ với auth/dashboard.php
if (!isset($_SESSION['ma_nd']) && !isset($_SESSION['user_id']) && !isset($_SESSION['id']) && !isset($_SESSION['ten_dang_nhap'])) {
    header("Location: ../auth/login.php");
    exit();
}

// Bắt buộc đổi mật khẩu nếu tài khoản vừa được Admin reset
if (!empty($_SESSION['bat_buoc_doi_mk'])) {
    header("Location: ../auth/doi_mat_khau.php");
    exit();
}

$ho_ten = $_SESSION['ho_ten']
    ?? ($_SESSION['user']['ho_ten'] ?? ($_SESSION['ten_dang_nhap'] ?? 'Quản trị viên'));

$vai_tro_raw = strtolower((string)($_SESSION['vai_tro']
    ?? ($_SESSION['user']['vai_tro'] ?? ($_SESSION['role'] ?? 'admin'))));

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

// Tạo chữ cái viết tắt cho Avatar giống dashboard.php
$words = preg_split('/\s+/u', trim($ho_ten), -1, PREG_SPLIT_NO_EMPTY);
if (count($words) >= 2) {
    $initials = mb_strtoupper(
        mb_substr($words[count($words) - 2], 0, 1, 'UTF-8') .
        mb_substr($words[count($words) - 1], 0, 1, 'UTF-8'),
        'UTF-8'
    );
} else {
    $initials = mb_strtoupper(mb_substr($ho_ten, 0, 2, 'UTF-8'), 'UTF-8');
}

// Chuẩn hóa kết nối CSDL (hỗ trợ cả mysqli và PDO)
$dbMode = null;
if (isset($conn) && $conn instanceof mysqli) {
    $dbMode = 'mysqli';
    $conn->set_charset('utf8mb4');
} elseif (isset($pdo) && $pdo instanceof PDO) {
    $dbMode = 'pdo';
} else {
    $conn = new mysqli('localhost', 'root', '', 'qlkdctt');
    $conn->set_charset('utf8mb4');
    $dbMode = 'mysqli';
}

function dbFetchAll($mode, $conn, $pdo, string $sql): array {
    if ($mode === 'mysqli') {
        $res = $conn->query($sql);
        return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    }
    $stmt = $pdo->query($sql);
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function dbEscape($mode, $conn, $pdo, string $val): string {
    if ($mode === 'mysqli') {
        return "'" . $conn->real_escape_string($val) . "'";
    }
    return $pdo->quote($val);
}

// Tự động dò cấu trúc bảng dung_cu và bảng danh mục/nhóm môn liên kết
$colsInfo = dbFetchAll($dbMode, $conn ?? null, $pdo ?? null, "SHOW COLUMNS FROM dung_cu");
$existingCols = array_column($colsInfo, 'Field');
$colTypes = [];
foreach ($colsInfo as $ci) {
    $colTypes[$ci['Field']] = strtolower((string)$ci['Type']);
}

$pickCol = function (array $candidates) use ($existingCols): ?string {
    foreach ($candidates as $c) {
        if (in_array($c, $existingCols, true)) {
            return $c;
        }
    }
    return null;
};

$idCol       = $pickCol(['ma_dc', 'id', 'id_dung_cu', 'ma_dung_cu']) ?? 'id';
$codeCol     = $pickCol(['ma_dung_cu', 'ma_dc', 'ma_do_dung', 'ma_thiet_bi', 'id']) ?? $idCol;
$nameCol     = $pickCol(['ten_dung_cu', 'ten_dc', 'ten']) ?? 'ten_dung_cu';
$unitCol     = $pickCol(['don_vi_tinh', 'don_vi', 'dvt']);
$imgCol      = $pickCol(['hinh_anh', 'anh', 'image']);
$totalCol    = $pickCol(['so_luong_tong', 'tong_so_luong', 'so_luong']);
$borrowedCol = $pickCol(['so_luong_dang_muon', 'dang_muon', 'so_luong_muon']);
$reservedCol = $pickCol(['so_luong_giu', 'duoc_giu', 'giu_cho']);
$brokenCol   = $pickCol(['so_luong_hong', 'khong_the_cho_muon', 'hu_hong', 'so_luong_khong_kha_dung']);
$availCol    = $pickCol(['so_luong_kha_dung', 'kha_dung', 'so_luong_con']);
$statusCol   = $pickCol(['tinh_trang', 'trang_thai']);

// Xác định cột nhóm môn trực tiếp hoặc qua khóa ngoại
$catTextCol    = null;
$catFkCol      = null;
$joinSql       = '';
$catSelect     = "'Thể thao' AS _ten_nhom_mon";
$catFilterExpr = null;

foreach (['nhom_mon', 'mon_the_thao', 'loai_dung_cu', 'danh_muc', 'the_loai'] as $c) {
    if (in_array($c, $existingCols, true) && (str_contains($colTypes[$c], 'char') || str_contains($colTypes[$c], 'text') || str_contains($colTypes[$c], 'enum'))) {
        $catTextCol = $c;
        break;
    }
}

if ($catTextCol !== null) {
    $catSelect     = "dc.`$catTextCol` AS _ten_nhom_mon";
    $catFilterExpr = "dc.`$catTextCol`";
} else {
    $catFkCol = $pickCol(['ma_nhom', 'ma_danh_muc', 'nhom_mon_id', 'danh_muc_id', 'loai_id', 'the_loai_id', 'id_nhom_mon', 'id_danh_muc', 'id_loai', 'nhom_mon', 'danh_muc', 'loai_dung_cu']);
    if ($catFkCol !== null) {
        $tablesRows = dbFetchAll($dbMode, $conn ?? null, $pdo ?? null, "SHOW TABLES");
        $allTables = array_map(fn($r) => (string)array_values($r)[0], $tablesRows);
        foreach (['nhom_mon', 'nhom_mon_the_thao', 'danh_muc', 'danh_muc_dung_cu', 'loai_dung_cu', 'the_loai'] as $tbl) {
            if (in_array($tbl, $allTables, true)) {
                $tCols = array_column(dbFetchAll($dbMode, $conn ?? null, $pdo ?? null, "SHOW COLUMNS FROM `$tbl`"), 'Field');
                $tPk = null;
                foreach (['ma_nhom', 'ma_danh_muc', 'id', 'id_nhom_mon', 'id_danh_muc', 'id_loai'] as $pkCandidate) {
                    if (in_array($pkCandidate, $tCols, true)) {
                        $tPk = $pkCandidate;
                        break;
                    }
                }
                $tName = null;
                foreach (['ten_nhom', 'ten_nhom_mon', 'ten_danh_muc', 'ten_loai', 'ten', 'name'] as $nameCandidate) {
                    if (in_array($nameCandidate, $tCols, true)) {
                        $tName = $nameCandidate;
                        break;
                    }
                }
                if ($tPk && $tName) {
                    $joinSql       = "LEFT JOIN `$tbl` dm ON dc.`$catFkCol` = dm.`$tPk`";
                    $catSelect     = "COALESCE(dm.`$tName`, 'Thể thao') AS _ten_nhom_mon";
                    $catFilterExpr = "dm.`$tName`";
                    break;
                }
            }
        }
    }
}

// Lấy danh sách nhóm môn thể thao cho dropdown lọc
$categories = [];
if ($catFilterExpr !== null) {
    try {
        $catRows = dbFetchAll(
            $dbMode,
            $conn ?? null,
            $pdo ?? null,
            "SELECT DISTINCT $catFilterExpr AS ten_nhom FROM dung_cu dc $joinSql WHERE $catFilterExpr IS NOT NULL AND $catFilterExpr != '' ORDER BY ten_nhom ASC"
        );
        $categories = array_column($catRows, 'ten_nhom');
    } catch (Throwable $e) {
        $categories = [];
    }
}

// Xử lý tham số lọc & tìm kiếm
$selectedCat = trim($_GET['nhom_mon'] ?? '');
$keyword     = trim($_GET['q'] ?? '');

$whereClauses = [];
if ($selectedCat !== '' && $catFilterExpr !== null) {
    $whereClauses[] = "$catFilterExpr = " . dbEscape($dbMode, $conn ?? null, $pdo ?? null, $selectedCat);
}
if ($keyword !== '') {
    $escapedLike = dbEscape($dbMode, $conn ?? null, $pdo ?? null, '%' . $keyword . '%');
    if ($codeCol !== $nameCol) {
        $whereClauses[] = "(dc.`$nameCol` LIKE $escapedLike OR dc.`$codeCol` LIKE $escapedLike)";
    } else {
        $whereClauses[] = "dc.`$nameCol` LIKE $escapedLike";
    }
}
$whereSql = count($whereClauses) > 0 ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';

// Truy vấn dữ liệu dụng cụ
try {
    $allFilteredRows = dbFetchAll(
        $dbMode,
        $conn ?? null,
        $pdo ?? null,
        "SELECT dc.*, $catSelect FROM dung_cu dc $joinSql $whereSql ORDER BY dc.`$idCol` ASC"
    );
} catch (Throwable $e) {
    $allFilteredRows = dbFetchAll(
        $dbMode,
        $conn ?? null,
        $pdo ?? null,
        "SELECT dc.*, 'Thể thao' AS _ten_nhom_mon FROM dung_cu dc ORDER BY dc.`$idCol` ASC"
    );
}

$totalTypes    = count($allFilteredRows);
$sumTotalUnits = 0;
$sumAvailUnits = 0;

foreach ($allFilteredRows as $r) {
    $t = $totalCol ? (int)$r[$totalCol] : 0;
    $b = $borrowedCol ? (int)$r[$borrowedCol] : 0;
    $g = $reservedCol ? (int)$r[$reservedCol] : 0;
    $k = $brokenCol ? (int)$r[$brokenCol] : 0;
    $a = $availCol ? (int)$r[$availCol] : max(0, $t - $b - $g - $k);

    $sumTotalUnits += $t;
    $sumAvailUnits += $a;
}

// Phân trang
$perPage    = 5;
$totalPages = max(1, (int)ceil($totalTypes / $perPage));
$page       = max(1, min($totalPages, (int)($_GET['page'] ?? 1)));
$offset     = ($page - 1) * $perPage;
$items      = array_slice($allFilteredRows, $offset, $perPage);

function buildPageUrl(int $targetPage, string $cat, string $kw): string {
    $params = ['page' => $targetPage];
    if ($cat !== '') $params['nhom_mon'] = $cat;
    if ($kw !== '')  $params['q'] = $kw;
    return 'index.php?' . http_build_query($params);
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $co_quyen_quan_ly ? 'Quản lý kho' : 'Tra cứu dụng cụ'; ?> - Hệ thống Quản lý Kho dụng cụ Thể thao</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        /* Chỉ bổ sung style riêng cho bộ lọc, ảnh thu nhỏ, nút thao tác và phân trang để đồng bộ 100% với style.css */
        .btn-primary-add {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #2563eb;
            color: #ffffff;
            font-size: 13.5px;
            font-weight: 600;
            padding: 10px 16px;
            border-radius: 10px;
            text-decoration: none;
            transition: background 0.2s;
            white-space: nowrap;
        }
        .btn-primary-add:hover {
            background: #1d4ed8;
        }
        .filter-box {
            padding: 16px 20px;
            margin-bottom: 20px;
        }
        .filter-form {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .filter-control {
            height: 38px;
            padding: 0 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-family: inherit;
            font-size: 13.5px;
            color: inherit;
            background: #ffffff;
            outline: none;
        }
        .filter-control:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }
        .filter-select {
            min-width: 210px;
        }
        .filter-input {
            min-width: 240px;
            flex: 1;
            max-width: 320px;
        }
        .btn-filter {
            height: 38px;
            padding: 0 14px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: #ffffff;
            color: #334155;
            font-family: inherit;
            font-size: 13.5px;
            font-weight: 500;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-filter:hover {
            background: #f8fafc;
            border-color: #94a3b8;
        }
        .btn-reset-filter {
            height: 38px;
            padding: 0 10px;
            color: #64748b;
            text-decoration: none;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .btn-reset-filter:hover {
            color: #0f172a;
        }
        .card-header-flex {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }
        .badge-type-count {
            display: inline-block;
            margin-left: 8px;
            padding: 2px 9px;
            border-radius: 999px;
            background: #eff6ff;
            color: #2563eb;
            font-size: 12px;
            font-weight: 600;
            vertical-align: middle;
        }
        .stock-summary {
            font-size: 13px;
            color: #64748b;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .stock-summary .avail-text {
            color: #16a34a;
            font-weight: 600;
        }
        .thumb-box {
            width: 38px;
            height: 38px;
            border-radius: 8px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #94a3b8;
            overflow: hidden;
        }
        .thumb-box img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .item-meta {
            font-size: 12px;
            color: #64748b;
            margin-top: 2px;
        }
        .text-center {
            text-align: center !important;
        }
        .action-btns {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-icon-action {
            width: 30px;
            height: 30px;
            border-radius: 7px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            font-size: 12.5px;
            transition: background 0.15s;
        }
        .btn-icon-edit {
            background: #eff6ff;
            color: #2563eb;
        }
        .btn-icon-edit:hover {
            background: #dbeafe;
        }
        .btn-icon-delete {
            background: #fef2f2;
            color: #ef4444;
        }
        .btn-icon-delete:hover {
            background: #fee2e2;
        }
        .table-pagination {
            padding: 14px 20px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 13px;
            color: #64748b;
            flex-wrap: wrap;
            gap: 10px;
        }
        .page-links {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .page-btn {
            padding: 5px 11px;
            border-radius: 7px;
            border: 1px solid #e2e8f0;
            background: #ffffff;
            color: #334155;
            text-decoration: none;
            font-size: 12.5px;
            font-weight: 500;
        }
        .page-btn:hover {
            background: #f8fafc;
        }
        .page-btn.active {
            background: #2563eb;
            border-color: #2563eb;
            color: #ffffff;
        }
        .page-btn.disabled {
            pointer-events: none;
            opacity: 0.45;
        }
    </style>
</head>
<body>

    <aside class="sidebar">
        <div>
            <div class="brand">
                <div class="brand-icon"><i class="fa-solid fa-bolt"></i></div>
                <div class="brand-name">
                    Hệ thống Quản lý<br>
                    Kho dụng cụ<br>
                    Thể thao
                </div>
            </div>

            <div class="nav-section-title">
                <?php echo $vai_tro === 'nguoimuon' ? 'Không gian sinh viên' : 'Không gian quản trị'; ?>
            </div>

            <ul class="nav-menu">
                <li>
                    <a href="../auth/dashboard.php" class="nav-link">
                        <i class="fa-solid fa-table-cells-large"></i> Trang chủ
                    </a>
                </li>

                <?php if ($vai_tro === 'admin'): ?>
                    <li>
                        <a href="../auth/index.php" class="nav-link">
                            <i class="fa-solid fa-users"></i> Quản lý tài khoản
                        </a>
                    </li>
                <?php endif; ?>

                <?php if ($co_quyen_quan_ly): ?>
                    <li>
                        <a href="index.php" class="nav-link active">
                            <i class="fa-solid fa-cube"></i> Quản lý kho
                        </a>
                    </li>
                    <li>
                        <a href="../muontra/index.php" class="nav-link">
                            <i class="fa-regular fa-circle-check"></i> Duyệt phiếu
                        </a>
                    </li>
                    <li>
                        <a href="../muontra/index.php?trang_thai=Quá+hạn" class="nav-link">
                            <i class="fa-solid fa-triangle-exclamation"></i> Quản lý bàn giao/vi phạm
                        </a>
                    </li>
                <?php else: ?>
                    <li>
                        <a href="index.php" class="nav-link active">
                            <i class="fa-solid fa-basketball"></i> Tra cứu dụng cụ
                        </a>
                    </li>
                    <li>
                        <a href="../muontra/index.php" class="nav-link">
                            <i class="fa-solid fa-file-lines"></i> Phiếu mượn của tôi
                        </a>
                    </li>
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
                    <div class="avatar-circle"><?php echo htmlspecialchars($initials, ENT_QUOTES, 'UTF-8'); ?></div>
                    <div>
                        <div class="user-footer-name"><?php echo htmlspecialchars($ho_ten, ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="user-footer-role"><?php echo $ten_vai_tro; ?></div>
                    </div>
                </div>
                <a href="../auth/logout.php" class="btn-logout" title="Đăng xuất">
                    <i class="fa-solid fa-right-from-bracket"></i>
                </a>
            </div>
        </div>
    </aside>

    <div class="main-wrapper">
        <header class="top-header">
            <div class="breadcrumb">
                <a href="../auth/dashboard.php" style="color: inherit; text-decoration: none;" title="Trang chủ">
                    <i class="fa-solid fa-house"></i>
                </a>
                <span>/</span>
                <span class="current"><?php echo $co_quyen_quan_ly ? 'Quản lý kho' : 'Tra cứu dụng cụ'; ?></span>
            </div>
            <div class="header-right">
                <button type="button" class="icon-btn" title="Thông báo"><i class="fa-regular fa-bell"></i></button>
                <div class="header-user">
                    <div>
                        <div class="header-user-name">Chào mừng <?php echo htmlspecialchars($ho_ten, ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="header-user-role"><?php echo $ten_vai_tro; ?></div>
                    </div>
                    <div class="header-avatar"><?php echo htmlspecialchars($initials, ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            </div>
        </header>

        <main class="content">
            <div class="page-header">
                <div>
                    <h1 class="page-title"><?php echo $co_quyen_quan_ly ? 'Quản lý kho dụng cụ' : 'Danh mục dụng cụ thể thao'; ?></h1>
                    <p class="page-subtitle">Quản lý danh mục, theo dõi số lượng và tình trạng dụng cụ trong kho.</p>
                </div>
                <?php if ($co_quyen_quan_ly): ?>
                    <a href="them.php" class="btn-primary-add">
                        <i class="fa-solid fa-plus"></i> Thêm dụng cụ
                    </a>
                <?php endif; ?>
            </div>

            <!-- Thanh lọc & tìm kiếm -->
            <div class="card filter-box">
                <form method="GET" action="index.php" class="filter-form">
                    <select name="nhom_mon" class="filter-control filter-select" onchange="this.form.submit()">
                        <option value="">Chọn nhóm môn thể thao</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $selectedCat === $cat ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <input
                        type="text"
                        name="q"
                        class="filter-control filter-input"
                        placeholder="Tìm tên dụng cụ..."
                        value="<?php echo htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8'); ?>"
                    >

                    <button type="submit" class="btn-filter">
                        <i class="fa-solid fa-magnifying-glass"></i> Tìm kiếm
                    </button>

                    <?php if ($selectedCat !== '' || $keyword !== ''): ?>
                        <a href="index.php" class="btn-reset-filter">
                            <i class="fa-solid fa-rotate-left"></i> Đặt lại
                        </a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Bảng chi tiết kho thiết bị -->
            <div class="card">
                <div class="card-header card-header-flex">
                    <div>
                        <h2 class="card-title">
                            Chi tiết Kho thiết bị
                            <span class="badge-type-count"><?php echo $totalTypes; ?> loại dụng cụ</span>
                        </h2>
                        <p class="card-subtitle">
                            Danh sách dụng cụ và số lượng hiện có trong kho (Trang <?php echo $page; ?>/<?php echo $totalPages; ?>).
                        </p>
                    </div>
                    <div class="stock-summary">
                        <span><?php echo $sumTotalUnits; ?> dụng cụ</span>
                        <span>•</span>
                        <span class="avail-text"><?php echo $sumAvailUnits; ?> khả dụng</span>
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
                                    <td colspan="<?php echo $co_quyen_quan_ly ? 10 : 9; ?>" style="text-align: center; padding: 28px; color: #64748b;">
                                        Không tìm thấy dụng cụ nào phù hợp trong kho.
                                    </td>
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

                                    $totalVal    = $totalCol ? (int)$row[$totalCol] : 0;
                                    $borrowedVal = $borrowedCol ? (int)$row[$borrowedCol] : 0;
                                    $reservedVal = $reservedCol ? (int)$row[$reservedCol] : 0;
                                    $brokenVal   = $brokenCol ? (int)$row[$brokenCol] : 0;
                                    $availVal    = $availCol ? (int)$row[$availCol] : max(0, $totalVal - $borrowedVal - $reservedVal - $brokenVal);

                                    $statusVal   = $statusCol ? trim((string)($row[$statusCol] ?? 'Tốt')) : 'Tốt';
                                    if ($statusVal === '') $statusVal = 'Tốt';

                                    $statusLower = mb_strtolower($statusVal, 'UTF-8');
                                    $pillClass   = 'pill-green';
                                    if (str_contains($statusLower, 'bảo trì') || str_contains($statusLower, 'cũ')) {
                                        $pillClass = 'pill-amber';
                                    } elseif (str_contains($statusLower, 'hỏng') || str_contains($statusLower, 'ngừng')) {
                                        $pillClass = 'pill-red';
                                    }
                                ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($codeVal, ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                        <td>
                                            <div class="thumb-box">
                                                <?php if ($imgVal !== ''): ?>
                                                    <img src="<?php echo htmlspecialchars($imgVal, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($nameVal, ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php else: ?>
                                                    <i class="fa-regular fa-image"></i>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($nameVal, ENT_QUOTES, 'UTF-8'); ?></strong>
                                            <div class="item-meta">
                                                <?php echo htmlspecialchars($catVal, ENT_QUOTES, 'UTF-8'); ?> • Đơn vị: <?php echo htmlspecialchars($unitVal, ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                        </td>
                                        <td class="text-center"><strong><?php echo $totalVal; ?></strong></td>
                                        <td class="text-center"><?php echo $borrowedVal; ?></td>
                                        <td class="text-center"><?php echo $reservedVal; ?></td>
                                        <td class="text-center"><?php echo $brokenVal; ?></td>
                                        <td class="text-center" style="font-weight: 700; color: <?php echo $availVal > 0 ? '#16a34a' : '#dc2626'; ?>;">
                                            <?php echo $availVal; ?>
                                        </td>
                                        <td class="text-center">
                                            <span class="pill <?php echo $pillClass; ?>">
                                                <?php echo htmlspecialchars($statusVal, ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </td>
                                        <?php if ($co_quyen_quan_ly): ?>
                                            <td class="text-center">
                                                <div class="action-btns">
                                                    <a href="sua.php?id=<?php echo urlencode((string)$idVal); ?>" class="btn-icon-action btn-icon-edit" title="Sửa dụng cụ">
                                                        <i class="fa-solid fa-pen"></i>
                                                    </a>
                                                    <a href="xoa.php?id=<?php echo urlencode((string)$idVal); ?>"
                                                       class="btn-icon-action btn-icon-delete"
                                                       title="Xóa dụng cụ"
                                                       onclick="return confirm('Bạn có chắc chắn muốn xóa dụng cụ <?php echo htmlspecialchars(addslashes($nameVal), ENT_QUOTES, 'UTF-8'); ?> không?');">
                                                        <i class="fa-regular fa-trash-can"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Phân trang -->
                <div class="table-pagination">
                    <div>
                        Hiển thị <?php echo count($items); ?> / <?php echo $totalTypes; ?> loại dụng cụ
                    </div>
                    <?php if ($totalPages > 1): ?>
                        <div class="page-links">
                            <a href="<?php echo buildPageUrl(max(1, $page - 1), $selectedCat, $keyword); ?>"
                               class="page-btn <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                Trước
                            </a>
                            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                                <a href="<?php echo buildPageUrl($p, $selectedCat, $keyword); ?>"
                                   class="page-btn <?php echo $p === $page ? 'active' : ''; ?>">
                                    <?php echo $p; ?>
                                </a>
                            <?php endfor; ?>
                            <a href="<?php echo buildPageUrl(min($totalPages, $page + 1), $selectedCat, $keyword); ?>"
                               class="page-btn <?php echo $page >= $totalPages ? 'disabled' : ''; ?>">
                                Sau
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="page-note">
                <span><i class="fa-solid fa-circle-info"></i> Dữ liệu đồng bộ trực tiếp từ bảng <code>dung_cu</code>.</span>
                <span>Hệ thống Quản lý Kho dụng cụ Thể thao · Quản lý kho</span>
            </div>
        </main>
    </div>

</body>
</html>