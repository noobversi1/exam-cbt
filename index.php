<?php
// Otomatis jalankan installer jika file konfigurasi database belum terbentuk
if (!file_exists(__DIR__ . '/config/database.php') && file_exists(__DIR__ . '/install.php')) {
    header('Location: install.php');
    exit;
}

require_once 'config/database.php';
require_once 'config/helpers.php';

if (!empty($_SESSION['user_id'])) {
    $dest = ($_SESSION['role'] === 'siswa') ? 'siswa/dashboard.php' : 'admin/dashboard.php';
    header("Location: $dest");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $tipe_akun = $_POST['tipe_akun'] ?? 'siswa';

    if ($tipe_akun === 'staf') {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id']      = $user['id'];
            $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
            $_SESSION['role']         = $user['role'];
            $_SESSION['wali_kelas']   = $user['wali_kelas_id'];
            header('Location: admin/dashboard.php');
            exit;
        }
        $error = 'Username atau password Guru/Admin salah.';
    } else {
        $stmt = $pdo->prepare("SELECT s.*, k.nama_kelas FROM siswa s JOIN kelas k ON s.kelas_id = k.id WHERE s.username = ? LIMIT 1");
        $stmt->execute([$username]);
        $siswa = $stmt->fetch();

        if ($siswa && password_verify($password, $siswa['password'])) {
            if ((int)$siswa['is_login'] === 1) {
                $error = 'Akun sedang aktif di perangkat lain. Hubungi proktor untuk reset login.';
            } else {
                session_regenerate_id(true);
                $pdo->prepare("UPDATE siswa SET is_login = 1 WHERE id = ?")->execute([$siswa['id']]);
                $_SESSION['user_id']      = $siswa['id'];
                $_SESSION['nama_lengkap'] = $siswa['nama_lengkap'];
                $_SESSION['nis']          = $siswa['nis'];
                $_SESSION['kelas_id']     = $siswa['kelas_id'];
                $_SESSION['nama_kelas']   = $siswa['nama_kelas'];
                $_SESSION['role']         = 'siswa';
                header('Location: siswa/dashboard.php');
                exit;
            }
        } else {
            $error = 'Username atau password Siswa tidak sesuai.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Exam CBT</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-5 col-lg-4">
            <div class="card shadow-sm border-0 rounded-4">
                <div class="card-body p-4">
                    <h4 class="text-center fw-bold mb-1">EXAM CBT</h4>
                    <p class="text-center text-muted small mb-4">Silakan masuk menggunakan akun Anda</p>

                    <?php if ($error): ?>
                        <div class="alert alert-danger py-2 small"><?= e($error) ?></div>
                    <?php endif; ?>

                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Masuk Sebagai</label>
                            <select name="tipe_akun" class="form-select">
                                <option value="siswa">Peserta Ujian (Siswa)</option>
                                <option value="staf">Guru / Proktor / Admin</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Username / NIS</label>
                            <input type="text" name="username" class="form-control" required autofocus>
                        </div>
                        <div class="mb-4">
                            <label class="form-label small fw-semibold">Password</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 fw-semibold">Masuk ke Aplikasi</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
