<?php
session_start();
require_once '../config/db.php';

// Chỉ cho phép Admin truy cập
if (!isset($_SESSION['ma_nd'])) {
    header("Location: login.php");
    exit();
}
if (!empty($_SESSION['bat_buoc_doi_mk'])) {
    header("Location: doi_mat_khau.php");
    exit();
}
if (($_SESSION['vai_tro'] ?? '') !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

$ma_nd_hien_tai = (int)$_SESSION['ma_nd'];
$ho_ten_admin = $_SESSION['ho_ten'] ?? 'Quản trị viên';

$words = preg_split('/\s+/', trim($ho_ten_admin));
$initials = count($words) >= 2
    ? mb_strtoupper(mb_substr($words[count($words) - 2], 0, 1) . mb_substr($words[count($words) - 1], 0, 1))
    : mb_strtoupper(mb_substr($ho_ten_admin, 0, 2));

$msg = '';
$msg_type = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. CẤP MỚI TÀI KHOẢN
    if ($action === 'create') {
        $ho_ten = trim($_POST['ho_ten'] ?? '');
        $ten_dang_nhap = trim($_POST['ten_dang_nhap'] ?? '');
        $mat_khau = trim($_POST['mat_khau'] ?? '');
        $vai_tro = $_POST['vai_tro'] ?? 'nguoimuon';

        if (!in_array($vai_tro, ['admin', 'thukho', 'nguoimuon'], true)) {
            $vai_tro = 'nguoimuon';
        }

        if ($ho_ten === '' || $ten_dang_nhap === '' || strlen($mat_khau) < 6) {
            $msg = 'Vui lòng nhập đủ Họ tên, Tên đăng nhập và Mật khẩu (tối thiểu 6 ký tự).';
            $msg_type = 'danger';
        } else {
            $stmt_chk = $conn->prepare("SELECT ma_nd FROM nguoi_dung WHERE ten_dang_nhap = ? LIMIT 1");
            $stmt_chk->bind_param("s", $ten_dang_nhap);
            $stmt_chk->execute();
            if ($stmt_chk->get_result()->fetch_assoc()) {
                $msg = "Tên đăng nhập '$ten_dang_nhap' đã tồn tại trong hệ thống.";
                $msg_type = 'danger';
                $stmt_chk->close();
            } else {
                $stmt_chk->close();
                $hash = password_hash($mat_khau, PASSWORD_DEFAULT);
                $stmt_ins = $conn->prepare("INSERT INTO nguoi_dung (ho_ten, ten_dang_nhap, mat_khau, vai_tro, trang_thai, bat_buoc_doi_mk) VALUES (?, ?, ?, ?, 'Active', 0)");
                $stmt_ins->bind_param("ssss", $ho_ten, $ten_dang_nhap, $hash, $vai_tro);
                if ($stmt_ins->execute()) {
                    $msg = "Đã cấp tài khoản mới '$ten_dang_nhap' thành công.";
                    $msg_type = 'success';
                } else {
                    $msg = 'Lỗi tạo tài khoản: ' . $conn->error;
                    $msg_type = 'danger';
                }
                $stmt_ins->close();
            }
        }
    }

    // 2. RESET MẬT KHẨU TẠM THỜI + ÉP ĐỔI Ở LẦN ĐĂNG NHẬP SAU
    elseif ($action === 'reset_password') {
        $target_id = (int)($_POST['target_id'] ?? 0);
        $mk_tam = trim($_POST['mat_khau_tam'] ?? '123456');
        if ($mk_tam === '') {
            $mk_tam = '123456';
        }

        if ($target_id <= 0 || strlen($mk_tam) < 6) {
            $msg = 'Mật khẩu tạm thời phải có ít nhất 6 ký tự.';
            $msg_type = 'danger';
        } else {
            $hash = password_hash($mk_tam, PASSWORD_DEFAULT);
            $stmt_rst = $conn->prepare("UPDATE nguoi_dung SET mat_khau = ?, bat_buoc_doi_mk = 1 WHERE ma_nd = ?");
            $stmt_rst->bind_param("si", $hash, $target_id);
            if ($stmt_rst->execute()) {
                $msg = "Đã cấp lại mật khẩu tạm thời là '$mk_tam'. Người dùng sẽ bắt buộc phải đổi mật khẩu mới ở lần đăng nhập tiếp theo.";
                $msg_type = 'success';
            } else {
                $msg = 'Lỗi reset mật khẩu: ' . $conn->error;
                $msg_type = 'danger';
            }
            $stmt_rst->close();
        }
    }

    // 3. KHÓA / MỞ KHÓA TÀI KHOẢN (GIỮ NGUYÊN LỊCH SỬ & CÔNG NỢ)
    elseif ($action === 'toggle_status') {
        $target_id = (int)($_POST['target_id'] ?? 0);
        $trang_thai_moi = ($_POST['trang_thai_moi'] ?? '') === 'Inactive' ? 'Inactive' : 'Active';

        if ($target_id === $ma_nd_hien_tai) {
            $msg = 'Không thể tự khóa tài khoản Quản trị viên đang đăng nhập.';
            $msg_type = 'danger';
        } elseif ($target_id > 0) {
            $stmt_upd = $conn->prepare("UPDATE nguoi_dung SET trang_thai = ? WHERE ma_nd = ?");
            $stmt_upd->bind_param("si", $trang_thai_moi, $target_id);
            if ($stmt_upd->execute()) {
                $stmt_upd->close();

                if ($trang_thai_moi === 'Inactive') {
                    // Kiểm tra xem tài khoản bị khóa có đang nợ dụng cụ chưa trả không
                    $stmt_no = $conn->prepare("SELECT COUNT(*) AS so_phieu_no FROM phieu_muon WHERE ma_nd = ? AND trang_thai IN ('Đang mượn', 'Quá hạn')");
                    $stmt_no->bind_param("i", $target_id);
                    $stmt_no->execute();
                    $so_phieu_no = (int)($stmt_no->get_result()->fetch_assoc()['so_phieu_no'] ?? 0);
                    $stmt_no->close();

                    if ($so_phieu_no > 0) {
                        $msg = "Đã khóa tài khoản (Inactive). Lưu ý: Tài khoản này vẫn còn $so_phieu_no phiếu mượn chưa trả — toàn bộ lịch sử và công nợ được giữ nguyên để thủ kho tiếp tục theo dõi thu hồi.";
                    } else {
                        $msg = "Đã chuyển trạng thái tài khoản sang Inactive (Khóa mượn). Toàn bộ lịch sử mượn/trả được giữ nguyên.";
                    }
                } else {
                    $msg = "Đã mở khóa tài khoản (Active) thành công.";
                }
                $msg_type = 'success';
            } else {
                $msg = 'Lỗi cập nhật trạng thái: ' . $conn->error;
                $msg_type = 'danger';
                $stmt_upd->close();
            }
        }
    }
}

// Lấy danh sách tài khoản kèm thống kê lịch sử & công nợ chưa trả
$sql_users = "
    SELECT
        nd.ma_nd,
        nd.ho_ten,
        nd.ten_dang_nhap,
        nd.vai_tro,
        nd.trang_thai,
        nd.bat_buoc_doi_mk,
        COUNT(pm.ma_pm) AS tong_phieu,
        SUM(CASE WHEN pm.trang_thai IN ('Đang mượn', 'Quá hạn') THEN 1 ELSE 0 END) AS phieu_chua_tra
    FROM nguoi_dung nd
    LEFT JOIN phieu_muon pm ON nd.ma_nd = pm.ma_nd
    GROUP BY nd.ma_nd
    ORDER BY nd.ma_nd ASC
";
$ds_users = $conn->query($sql_users)->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý tài khoản - Hệ thống Quản lý Kho dụng cụ Thể thao</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .alert-banner { padding: 13px 18px; border-radius: 10px; margin-bottom: 20px; font-size: 13px; line-height: 1.5; }
        .alert-success { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
        .alert-danger { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
        .create-card { background: #fff; border: 1px solid var(--border-color); border-radius: 14px; padding: 20px 24px; margin-bottom: 24px; }
        .create-grid { display: grid; grid-template-columns: repeat(4, 1fr) auto; gap: 12px; align-items: end; margin-top: 14px; }
        .create-grid label { display: block; font-size: 12px; font-weight: 600; color: #334155; margin-bottom: 6px; }
        .create-grid input, .create-grid select {
            width: 100%; height: 38px; padding: 0 12px; border: 1px solid var(--border-color);
            border-radius: 8px; font-size: 13px; background: #fff;
        }
        .btn-primary-sm {
            height: 38px; padding: 0 18px; background: var(--primary-blue); color: #fff;
            border: none; border-radius: 8px; font-weight: 600; font-size: 13px; cursor: pointer;
        }
        .btn-primary-sm:hover { background: var(--primary-blue-hover); }
        .action-group { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
        .btn-xs {
            padding: 5px 10px; border-radius: 6px; font-size: 11px; font-weight: 600;
            border: 1px solid transparent; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 4px;
        }
        .btn-lock { background: #fee2e2; color: #dc2626; }
        .btn-lock:hover { background: #fecaca; }
        .btn-unlock { background: #dcfce7; color: #15803d; }
        .btn-unlock:hover { background: #bbf7d0; }
        .btn-reset-pw { background: #fef3c7; color: #b45309; }
        .btn-reset-pw:hover { background: #fde68a; }
        @media (max-width: 1024px) { .create-grid { grid-template-columns: 1fr 1fr; } }
    </style>
</head>
<body>

    <aside class="sidebar">
        <div>
            <div class="brand">
                <div class="brand-icon"><i class="fa-solid fa-bolt"></i></div>
                <div class="brand-name">Hệ thống Quản lý<br>Kho dụng cụ<br>Thể thao</div>
            </div>

            <div class="nav-section-title">Không gian quản trị</div>

            <ul class="nav-menu">
                <li><a href="dashboard.php" class="nav-link"><i class="fa-solid fa-table-cells-large"></i> Trang chủ</a></li>
                <li><a href="index.php" class="nav-link active"><i class="fa-solid fa-users"></i> Quản lý tài khoản</a></li>
                <li><a href="../dungcu/index.php" class="nav-link"><i class="fa-solid fa-cube"></i> Quản lý kho</a></li>
                <li><a href="../muontra/index.php" class="nav-link"><i class="fa-regular fa-circle-check"></i> Duyệt phiếu</a></li>
                <li><a href="../muontra/index.php?trang_thai=Quá+hạn" class="nav-link"><i class="fa-solid fa-triangle-exclamation"></i> Quản lý bàn giao/vi phạm</a></li>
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
                        <div class="user-footer-name"><?= htmlspecialchars($ho_ten_admin, ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="user-footer-role">Quản trị viên</div>
                    </div>
                </div>
                <a href="logout.php" class="btn-logout" title="Đăng xuất"><i class="fa-solid fa-right-from-bracket"></i></a>
            </div>
        </div>
    </aside>

    <div class="main-wrapper">
        <header class="top-header">
            <div class="breadcrumb">
                <i class="fa-solid fa-house"></i> <span>/</span> <span class="current">Quản lý tài khoản</span>
            </div>
            <div class="header-right">
                <div class="header-user">
                    <div>
                        <div class="header-user-name">Chào mừng <?= htmlspecialchars($ho_ten_admin, ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="header-user-role">Quản trị viên</div>
                    </div>
                    <div class="header-avatar"><?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </div>
        </header>

        <main class="content">
            <div class="page-header">
                <div>
                    <h1 class="page-title">Quản lý tài khoản người dùng</h1>
                    <p class="page-subtitle">Cấp mới tài khoản sinh viên/nhân viên, cấp lại mật khẩu tạm thời và khóa tài khoản vi phạm.</p>
                </div>
            </div>

            <?php if ($msg !== ''): ?>
                <div class="alert-banner <?= $msg_type === 'danger' ? 'alert-danger' : 'alert-success' ?>">
                    <?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <!-- FORM CẤP MỚI TÀI KHOẢN -->
            <div class="create-card">
                <h2 class="card-title">Cấp mới tài khoản</h2>
                <p class="card-subtitle">Tính năng tự do đăng ký đã được khóa; chỉ Quản trị viên mới có quyền tạo tài khoản mới.</p>

                <form method="POST" action="" class="create-grid">
                    <input type="hidden" name="action" value="create">
                    <div>
                        <label>Họ và tên *</label>
                        <input type="text" name="ho_ten" placeholder="VD: Nguyễn Văn B" required>
                    </div>
                    <div>
                        <label>Tên đăng nhập (MSSV / Mã NV) *</label>
                        <input type="text" name="ten_dang_nhap" placeholder="VD: 4751050001" required>
                    </div>
                    <div>
                        <label>Mật khẩu khởi tạo *</label>
                        <input type="text" name="mat_khau" value="123456" minlength="6" required>
                    </div>
                    <div>
                        <label>Vai trò *</label>
                        <select name="vai_tro">
                            <option value="nguoimuon">Sinh viên (Người mượn)</option>
                            <option value="thukho">Nhân viên kho / Giảng viên</option>
                            <option value="admin">Quản trị viên (Admin)</option>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="btn-primary-sm">+ Cấp tài khoản</button>
                    </div>
                </form>
            </div>

            <!-- DANH SÁCH TÀI KHOẢN -->
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">Danh sách tài khoản hệ thống (<?= count($ds_users) ?>)</h2>
                    <p class="card-subtitle">Khóa tài khoản (Inactive) sẽ cấm đăng nhập mượn đồ nhưng vẫn giữ nguyên lịch sử và công nợ chưa trả.</p>
                </div>

                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Mã</th>
                                <th>Họ và tên</th>
                                <th>Tên đăng nhập</th>
                                <th>Vai trò</th>
                                <th>Công nợ / Lịch sử</th>
                                <th>Trạng thái</th>
                                <th>Thao tác quản trị</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ds_users as $u): ?>
                                <?php
                                    $role_label = match ($u['vai_tro']) {
                                        'admin' => 'Quản trị viên',
                                        'thukho' => 'Thủ kho / GV',
                                        default => 'Sinh viên',
                                    };
                                    $is_active = $u['trang_thai'] === 'Active';
                                    $phieu_no = (int)($u['phieu_chua_tra'] ?? 0);
                                    $tong_phieu = (int)($u['tong_phieu'] ?? 0);
                                ?>
                                <tr>
                                    <td>#<?= (int)$u['ma_nd'] ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($u['ho_ten'], ENT_QUOTES, 'UTF-8') ?></strong>
                                        <?php if ((int)$u['bat_buoc_doi_mk'] === 1): ?>
                                            <div style="font-size:11px; color:#d97706; margin-top:2px;">
                                                <i class="fa-solid fa-key"></i> Chờ đổi mật khẩu mới
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($u['ten_dang_nhap'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><span class="pill pill-blue"><?= $role_label ?></span></td>
                                    <td>
                                        <?php if ($phieu_no > 0): ?>
                                            <span class="pill pill-amber">Đang nợ <?= $phieu_no ?> phiếu</span>
                                        <?php else: ?>
                                            <span style="color:#64748b;">Không nợ</span>
                                        <?php endif; ?>
                                        <div style="font-size:11px; color:#64748b; margin-top:3px;">Tổng lịch sử: <?= $tong_phieu ?> phiếu</div>
                                    </td>
                                    <td>
                                        <span class="pill <?= $is_active ? 'pill-green' : 'pill-red' ?>">
                                            <?= $is_active ? 'Active' : 'Inactive (Đã khóa)' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-group">
                                            <!-- Reset mật khẩu -->
                                            <form method="POST" action="" style="display:inline;"
                                                  onsubmit="const pw = prompt('Nhập mật khẩu tạm thời cấp cho <?= htmlspecialchars($u['ten_dang_nhap'], ENT_QUOTES, 'UTF-8') ?> (tối thiểu 6 ký tự):', '123456'); if(!pw) return false; this.mat_khau_tam.value = pw; return true;">
                                                <input type="hidden" name="action" value="reset_password">
                                                <input type="hidden" name="target_id" value="<?= (int)$u['ma_nd'] ?>">
                                                <input type="hidden" name="mat_khau_tam" value="123456">
                                                <button type="submit" class="btn-xs btn-reset-pw" title="Cấp lại mật khẩu tạm thời">
                                                    <i class="fa-solid fa-rotate-right"></i> Reset MK
                                                </button>
                                            </form>

                                            <!-- Khóa / Mở khóa -->
                                            <?php if ((int)$u['ma_nd'] !== $ma_nd_hien_tai): ?>
                                                <form method="POST" action="" style="display:inline;"
                                                      onsubmit="return confirm('<?= $is_active ? 'Khóa tài khoản này? Người dùng sẽ không thể đăng nhập mượn đồ, nhưng lịch sử và công nợ vẫn được giữ nguyên.' : 'Mở khóa lại tài khoản này?' ?>');">
                                                    <input type="hidden" name="action" value="toggle_status">
                                                    <input type="hidden" name="target_id" value="<?= (int)$u['ma_nd'] ?>">
                                                    <input type="hidden" name="trang_thai_moi" value="<?= $is_active ? 'Inactive' : 'Active' ?>">
                                                    <button type="submit" class="btn-xs <?= $is_active ? 'btn-lock' : 'btn-unlock' ?>">
                                                        <i class="fa-solid <?= $is_active ? 'fa-lock' : 'fa-unlock' ?>"></i>
                                                        <?= $is_active ? 'Khóa' : 'Mở khóa' ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

</body>
</html>