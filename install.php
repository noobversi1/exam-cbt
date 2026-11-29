<?php
session_start();

$config_dir  = __DIR__ . '/config';
$config_file = $config_dir . '/database.php';

// Jika aplikasi sudah terinstal, hapus file installer dan arahkan ke halaman login
if (file_exists($config_file)) {
    @unlink(__FILE__);
    header('Location: index.php');
    exit;
}

if (empty($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
}

function esc(?string $val): string {
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}

// Pemeriksaan kesiapan server
$checks = [
    'php_version' => [
        'label' => 'Versi PHP >= 8.0 (Saat ini: ' . PHP_VERSION . ')',
        'ok'    => PHP_VERSION_ID >= 80000
    ],
    'pdo_mysql' => [
        'label' => 'Ekstensi PHP PDO MySQL',
        'ok'    => extension_loaded('pdo_mysql')
    ],
    'writable_dir' => [
        'label' => 'Izin Tulis Folder Konfigurasi & Root',
        'ok'    => is_dir($config_dir) ? is_writable($config_dir) : is_writable(__DIR__)
    ]
];
$syarat_terpenuhi = !in_array(false, array_column($checks, 'ok'), true);

$errors = [];
$sukses = false;
$file_terhapus = false;

// Nilai default form
$form = [
    'db_host'      => $_POST['db_host'] ?? 'localhost',
    'db_port'      => $_POST['db_port'] ?? '3306',
    'db_name'      => $_POST['db_name'] ?? 'db_cbt_sekolah',
    'db_user'      => $_POST['db_user'] ?? 'root',
    'db_pass'      => $_POST['db_pass'] ?? '',
    'nama_sekolah' => $_POST['nama_sekolah'] ?? 'SMA / MA NEGERI CONTOH NUSANTARA',
    'kota'         => $_POST['kota'] ?? 'Medan',
    'nama_kepsek'  => $_POST['nama_kepsek'] ?? '',
    'tahun_ajaran' => $_POST['tahun_ajaran'] ?? '2026/2027',
    'semester'     => $_POST['semester'] ?? 'Ganjil',
    'admin_nama'   => $_POST['admin_nama'] ?? 'Administrator CBT',
    'admin_user'   => $_POST['admin_user'] ?? 'admin',
    'admin_nip'    => $_POST['admin_nip'] ?? '-',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['install_csrf'], $csrf)) {
        $errors[] = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    }

    $db_host      = trim($form['db_host']);
    $db_port      = trim($form['db_port']) ?: '3306';
    $db_name      = trim($form['db_name']);
    $db_user      = trim($form['db_user']);
    $db_pass      = $form['db_pass'];
    $nama_sekolah = trim($form['nama_sekolah']);
    $kota         = trim($form['kota']) ?: 'Indonesia';
    $nama_kepsek  = trim($form['nama_kepsek']) ?: 'Kepala Sekolah';
    $tahun_ajaran = trim($form['tahun_ajaran']) ?: '2026/2027';
    $semester     = in_array($form['semester'], ['Ganjil', 'Genap'], true) ? $form['semester'] : 'Ganjil';

    $admin_nama   = trim($form['admin_nama']);
    $admin_user   = trim($form['admin_user']);
    $admin_nip    = trim($form['admin_nip']) ?: '-';
    $admin_pass   = $_POST['admin_pass'] ?? '';
    $admin_pass2  = $_POST['admin_pass2'] ?? '';

    if (!$syarat_terpenuhi) {
        $errors[] = 'Pastikan seluruh persyaratan server di atas terpenuhi sebelum melanjutkan.';
    }
    if ($db_host === '' || $db_user === '' || $db_name === '') {
        $errors[] = 'Host, Username, dan Nama Database wajib diisi.';
    }
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $db_name)) {
        $errors[] = 'Nama database hanya boleh berisi huruf, angka, dan garis bawah (_).';
    }
    if ($nama_sekolah === '') {
        $errors[] = 'Nama Sekolah / Madrasah wajib diisi.';
    }
    if ($admin_nama === '' || $admin_user === '') {
        $errors[] = 'Nama Lengkap dan Username Admin wajib diisi.';
    }
    if (!preg_match('/^[a-zA-Z0-9_.-]+$/', $admin_user)) {
        $errors[] = 'Username Admin hanya boleh berisi huruf, angka, titik, strip, atau garis bawah.';
    }
    if (strlen($admin_pass) < 6) {
        $errors[] = 'Password Admin minimal 6 karakter.';
    }
    if ($admin_pass !== $admin_pass2) {
        $errors[] = 'Konfirmasi password Admin tidak cocok.';
    }

    if (empty($errors)) {
        try {
            // 1. Hubungkan ke server MySQL & buat database jika belum ada
            $dsn_server = "mysql:host={$db_host};port={$db_port};charset=utf8mb4";
            $pdo = new PDO($dsn_server, $db_user, $db_pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);

            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db_name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("USE `{$db_name}`");

            // 2. Buat seluruh 9 tabel database CBT
            $queries = [
                "CREATE TABLE IF NOT EXISTS pengaturan_sekolah (
                    id INT PRIMARY KEY AUTO_INCREMENT,
                    nama_sekolah VARCHAR(150) NOT NULL,
                    npsn VARCHAR(30) DEFAULT NULL,
                    alamat TEXT,
                    kota VARCHAR(100) DEFAULT 'Medan',
                    nama_kepsek VARCHAR(120) NOT NULL,
                    nip_kepsek VARCHAR(40) DEFAULT '-',
                    tahun_ajaran VARCHAR(20) NOT NULL DEFAULT '2026/2027',
                    semester ENUM('Ganjil', 'Genap') NOT NULL DEFAULT 'Ganjil',
                    logo_path VARCHAR(255) DEFAULT NULL
                ) ENGINE=InnoDB",

                "CREATE TABLE IF NOT EXISTS kelas (
                    id INT PRIMARY KEY AUTO_INCREMENT,
                    nama_kelas VARCHAR(50) NOT NULL,
                    tingkat VARCHAR(10) NOT NULL,
                    jurusan VARCHAR(50) DEFAULT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB",

                "CREATE TABLE IF NOT EXISTS users (
                    id INT PRIMARY KEY AUTO_INCREMENT,
                    nama_lengkap VARCHAR(120) NOT NULL,
                    username VARCHAR(50) NOT NULL UNIQUE,
                    nip VARCHAR(40) DEFAULT NULL,
                    password VARCHAR(255) NOT NULL,
                    role ENUM('admin', 'guru') NOT NULL DEFAULT 'guru',
                    wali_kelas_id INT DEFAULT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    CONSTRAINT fk_user_walikelas FOREIGN KEY (wali_kelas_id) REFERENCES kelas(id) ON DELETE SET NULL
                ) ENGINE=InnoDB",

                "CREATE TABLE IF NOT EXISTS mapel (
                    id INT PRIMARY KEY AUTO_INCREMENT,
                    kode_mapel VARCHAR(20) NOT NULL UNIQUE,
                    nama_mapel VARCHAR(120) NOT NULL,
                    kelompok VARCHAR(50) DEFAULT 'Umum',
                    kkm DECIMAL(5,2) NOT NULL DEFAULT 75.00,
                    urutan_raport INT NOT NULL DEFAULT 1
                ) ENGINE=InnoDB",

                "CREATE TABLE IF NOT EXISTS siswa (
                    id INT PRIMARY KEY AUTO_INCREMENT,
                    nis VARCHAR(30) NOT NULL UNIQUE,
                    nisn VARCHAR(30) DEFAULT NULL,
                    nama_lengkap VARCHAR(120) NOT NULL,
                    jenis_kelamin ENUM('L', 'P') NOT NULL,
                    kelas_id INT NOT NULL,
                    username VARCHAR(50) NOT NULL UNIQUE,
                    password VARCHAR(255) NOT NULL,
                    is_login TINYINT(1) NOT NULL DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    CONSTRAINT fk_siswa_kelas FOREIGN KEY (kelas_id) REFERENCES kelas(id) ON DELETE CASCADE
                ) ENGINE=InnoDB",

                "CREATE TABLE IF NOT EXISTS ujian (
                    id INT PRIMARY KEY AUTO_INCREMENT,
                    judul_ujian VARCHAR(150) NOT NULL,
                    jenis_ujian ENUM('UH', 'PTS', 'PAS', 'PAT', 'TRYOUT') NOT NULL DEFAULT 'PAS',
                    tahun_ajaran VARCHAR(20) NOT NULL,
                    semester ENUM('Ganjil', 'Genap') NOT NULL,
                    mapel_id INT NOT NULL,
                    kelas_id INT NOT NULL,
                    guru_id INT NOT NULL,
                    waktu_mulai DATETIME NOT NULL,
                    waktu_selesai DATETIME NOT NULL,
                    durasi_menit INT NOT NULL DEFAULT 90,
                    token VARCHAR(10) NOT NULL,
                    acak_soal TINYINT(1) NOT NULL DEFAULT 1,
                    acak_opsi TINYINT(1) NOT NULL DEFAULT 1,
                    tampilkan_nilai TINYINT(1) NOT NULL DEFAULT 0,
                    mode_penilaian ENUM('bobot_tipe', 'poin_maksimal') NOT NULL DEFAULT 'bobot_tipe',
                    bobot_pg DECIMAL(5,2) NOT NULL DEFAULT 50.00,
                    bobot_pg_kompleks DECIMAL(5,2) NOT NULL DEFAULT 10.00,
                    bobot_menjodohkan DECIMAL(5,2) NOT NULL DEFAULT 10.00,
                    bobot_benar_salah DECIMAL(5,2) NOT NULL DEFAULT 10.00,
                    bobot_isian DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                    bobot_essay DECIMAL(5,2) NOT NULL DEFAULT 20.00,
                    status ENUM('draft', 'aktif', 'selesai') NOT NULL DEFAULT 'draft',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    CONSTRAINT fk_ujian_mapel FOREIGN KEY (mapel_id) REFERENCES mapel(id) ON DELETE CASCADE,
                    CONSTRAINT fk_ujian_kelas FOREIGN KEY (kelas_id) REFERENCES kelas(id) ON DELETE CASCADE,
                    CONSTRAINT fk_ujian_guru FOREIGN KEY (guru_id) REFERENCES users(id) ON DELETE CASCADE
                ) ENGINE=InnoDB",

                "CREATE TABLE IF NOT EXISTS soal (
                    id INT PRIMARY KEY AUTO_INCREMENT,
                    ujian_id INT NOT NULL,
                    nomor_urut INT NOT NULL DEFAULT 1,
                    tipe_soal ENUM('pg', 'pg_kompleks', 'menjodohkan', 'benar_salah', 'isian', 'essay') NOT NULL,
                    pertanyaan LONGTEXT NOT NULL,
                    file_media VARCHAR(255) DEFAULT NULL,
                    tipe_media ENUM('none', 'gambar', 'audio') NOT NULL DEFAULT 'none',
                    opsi_json JSON DEFAULT NULL,
                    kunci_json JSON DEFAULT NULL,
                    bobot_poin DECIMAL(6,2) NOT NULL DEFAULT 1.00,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    CONSTRAINT fk_soal_ujian FOREIGN KEY (ujian_id) REFERENCES ujian(id) ON DELETE CASCADE
                ) ENGINE=InnoDB",

                "CREATE TABLE IF NOT EXISTS ujian_peserta (
                    id INT PRIMARY KEY AUTO_INCREMENT,
                    ujian_id INT NOT NULL,
                    siswa_id INT NOT NULL,
                    waktu_mulai_siswa DATETIME DEFAULT NULL,
                    waktu_selesai_siswa DATETIME DEFAULT NULL,
                    status_ujian ENUM('belum', 'mengerjakan', 'selesai') NOT NULL DEFAULT 'belum',
                    skor_pg DECIMAL(6,2) NOT NULL DEFAULT 0.00,
                    skor_pg_kompleks DECIMAL(6,2) NOT NULL DEFAULT 0.00,
                    skor_menjodohkan DECIMAL(6,2) NOT NULL DEFAULT 0.00,
                    skor_benar_salah DECIMAL(6,2) NOT NULL DEFAULT 0.00,
                    skor_isian DECIMAL(6,2) NOT NULL DEFAULT 0.00,
                    skor_essay DECIMAL(6,2) NOT NULL DEFAULT 0.00,
                    nilai_akhir DECIMAL(6,2) NOT NULL DEFAULT 0.00,
                    status_koreksi_essay ENUM('tidak_ada', 'belum_dikoreksi', 'sudah_dikoreksi') NOT NULL DEFAULT 'tidak_ada',
                    UNIQUE KEY uq_ujian_siswa (ujian_id, siswa_id),
                    CONSTRAINT fk_peserta_ujian FOREIGN KEY (ujian_id) REFERENCES ujian(id) ON DELETE CASCADE,
                    CONSTRAINT fk_peserta_siswa FOREIGN KEY (siswa_id) REFERENCES siswa(id) ON DELETE CASCADE
                ) ENGINE=InnoDB",

                "CREATE TABLE IF NOT EXISTS jawaban_siswa (
                    id INT PRIMARY KEY AUTO_INCREMENT,
                    ujian_peserta_id INT NOT NULL,
                    soal_id INT NOT NULL,
                    jawaban_json JSON DEFAULT NULL,
                    ragu_ragu TINYINT(1) NOT NULL DEFAULT 0,
                    is_benar TINYINT(1) DEFAULT NULL,
                    skor_diperoleh DECIMAL(6,2) NOT NULL DEFAULT 0.00,
                    catatan_guru TEXT DEFAULT NULL,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_peserta_soal (ujian_peserta_id, soal_id),
                    CONSTRAINT fk_jawaban_peserta FOREIGN KEY (ujian_peserta_id) REFERENCES ujian_peserta(id) ON DELETE CASCADE,
                    CONSTRAINT fk_jawaban_soal FOREIGN KEY (soal_id) REFERENCES soal(id) ON DELETE CASCADE
                ) ENGINE=InnoDB"
            ];

            foreach ($queries as $sql) {
                $pdo->exec($sql);
            }

            // 3. Simpan pengaturan awal sekolah (jika tabel masih kosong)
            $cek_sekolah = (int)$pdo->query("SELECT COUNT(*) FROM pengaturan_sekolah")->fetchColumn();
            if ($cek_sekolah === 0) {
                $stmt_sek = $pdo->prepare("
                    INSERT INTO pengaturan_sekolah (nama_sekolah, alamat, kota, nama_kepsek, tahun_ajaran, semester)
                    VALUES (?, '-', ?, ?, ?, ?)
                ");
                $stmt_sek->execute([$nama_sekolah, $kota, $nama_kepsek, $tahun_ajaran, $semester]);
            }

            // 4. Buat akun Admin pertama
            $hash_admin = password_hash($admin_pass, PASSWORD_DEFAULT);
            $stmt_adm = $pdo->prepare("
                INSERT INTO users (nama_lengkap, username, nip, password, role)
                VALUES (?, ?, ?, ?, 'admin')
                ON DUPLICATE KEY UPDATE
                    nama_lengkap = VALUES(nama_lengkap),
                    nip = VALUES(nip),
                    password = VALUES(password),
                    role = 'admin'
            ");
            $stmt_adm->execute([$admin_nama, $admin_user, $admin_nip, $hash_admin]);

            // 5. Buat folder config & uploads jika belum tersedia
            if (!is_dir($config_dir)) {
                mkdir($config_dir, 0755, true);
            }
            foreach ([__DIR__ . '/uploads/soal', __DIR__ . '/uploads/kop'] as $up_dir) {
                if (!is_dir($up_dir)) {
                    @mkdir($up_dir, 0755, true);
                }
            }

            // 6. Tulis file konfigurasi koneksi config/database.php
            $v_host = var_export($db_host, true);
            $v_port = var_export($db_port, true);
            $v_name = var_export($db_name, true);
            $v_user = var_export($db_user, true);
            $v_pass = var_export($db_pass, true);

            $config_php = <<<PHP
<?php
date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

\$db_host = {$v_host};
\$db_port = {$v_port};
\$db_name = {$v_name};
\$db_user = {$v_user};
\$db_pass = {$v_pass};

try {
    \$pdo = new PDO(
        "mysql:host={\$db_host};port={\$db_port};dbname={\$db_name};charset=utf8mb4",
        \$db_user,
        \$db_pass,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException \$e) {
    die("Koneksi database gagal: " . htmlspecialchars(\$e->getMessage()));
}

PHP;

            if (file_put_contents($config_file, $config_php) === false) {
                throw new RuntimeException('Gagal menulis file config/database.php. Periksa izin tulis folder.');
            }

            // 7. Hapus file install.php secara otomatis setelah instalasi berhasil
            unset($_SESSION['install_csrf']);
            @unlink(__FILE__);
            $file_terhapus = !file_exists(__FILE__);
            $sukses = true;

        } catch (Throwable $e) {
            $errors[] = 'Proses instalasi gagal: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Instalasi Aplikasi CBT Sekolah</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
</head>
<body class="bg-light py-4">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-lg-8">

            <div class="text-center mb-4">
                <i class="bi bi-laptop fs-1 text-primary"></i>
                <h3 class="fw-bold mb-1">Instalasi Aplikasi CBT Sekolah</h3>
                <p class="text-muted small">Konfigurasi Database &amp; Pembuatan Akun Administrator Pertama</p>
            </div>

            <?php if ($sukses): ?>
                <div class="card border-0 shadow-sm rounded-4">
                    <div class="card-body p-4 p-md-5 text-center">
                        <div class="text-success mb-3">
                            <i class="bi bi-check-circle-fill" style="font-size: 3.5rem;"></i>
                        </div>
                        <h4 class="fw-bold mb-2">Instalasi Berhasil!</h4>
                        <p class="text-muted mb-4">
                            Database beserta 9 tabel CBT telah berhasil dibuat dan terhubung ke <code>config/database.php</code>.
                        </p>

                        <?php if ($file_terhapus): ?>
                            <div class="alert alert-success small text-start">
                                <i class="bi bi-shield-check me-1"></i>
                                <strong>Keamanan Terjaga:</strong> File <code>install.php</code> telah dihapus secara otomatis dari server.
                            </div>
                        <?php else: ?>
                            <div class="alert alert-warning small text-start">
                                <i class="bi bi-exclamation-triangle me-1"></i>
                                <strong>Perhatian:</strong> Sistem server memblokir penghapusan otomatis <code>install.php</code> (hak akses file). Silakan hapus file <code>install.php</code> secara manual demi keamanan.
                            </div>
                        <?php endif; ?>

                        <div class="bg-light border rounded-3 p-3 text-start mb-4 small">
                            <div class="fw-bold mb-1">Detail Akun Administrator Anda:</div>
                            <div>Nama: <strong><?= esc($form['admin_nama']) ?></strong></div>
                            <div>Username: <code><?= esc($form['admin_user']) ?></code></div>
                            <div>Role Login: <strong>Guru / Proktor / Admin</strong></div>
                        </div>

                        <a href="index.php" class="btn btn-primary btn-lg px-5 fw-semibold">
                            Masuk ke Halaman Login <i class="bi bi-arrow-right ms-1"></i>
                        </a>
                    </div>
                </div>
            <?php else: ?>

                <!-- Pemeriksaan Lingkungan Server -->
                <div class="card border-0 shadow-sm rounded-4 mb-3">
                    <div class="card-header bg-white fw-bold py-3">
                        <i class="bi bi-cpu me-1 text-primary"></i>Pemeriksaan Kesiapan Server
                    </div>
                    <div class="card-body py-2">
                        <ul class="list-group list-group-flush small">
                            <?php foreach ($checks as $chk): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                    <span><?= esc($chk['label']) ?></span>
                                    <?php if ($chk['ok']): ?>
                                        <span class="badge bg-success"><i class="bi bi-check-lg"></i> Siap</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger"><i class="bi bi-x-lg"></i> Gagal</span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger shadow-sm">
                        <div class="fw-bold mb-1"><i class="bi bi-exclamation-circle me-1"></i>Terjadi Kesalahan:</div>
                        <ul class="mb-0 small">
                            <?php foreach ($errors as $err): ?>
                                <li><?= esc($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" class="card border-0 shadow-sm rounded-4">
                    <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['install_csrf']) ?>">
                    <div class="card-body p-4">

                        <!-- Bagian 1: Koneksi Database -->
                        <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">
                            <i class="bi bi-database me-1"></i>1. Konfigurasi Database MySQL / MariaDB
                        </h6>
                        <div class="row g-3 mb-4">
                            <div class="col-md-8">
                                <label class="form-label small fw-semibold">Host Database *</label>
                                <input type="text" name="db_host" class="form-control" value="<?= esc($form['db_host']) ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Port</label>
                                <input type="text" name="db_port" class="form-control" value="<?= esc($form['db_port']) ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Nama Database *</label>
                                <input type="text" name="db_name" class="form-control" value="<?= esc($form['db_name']) ?>" required>
                                <div class="form-text">Otomatis dibuat jika belum ada.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Username Database *</label>
                                <input type="text" name="db_user" class="form-control" value="<?= esc($form['db_user']) ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Password Database</label>
                                <input type="password" name="db_pass" class="form-control" placeholder="Kosongkan jika tanpa password">
                            </div>
                        </div>

                        <!-- Bagian 2: Identitas Sekolah -->
                        <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">
                            <i class="bi bi-building me-1"></i>2. Identitas Sekolah / Madrasah (Untuk Header Leger)
                        </h6>
                        <div class="row g-3 mb-4">
                            <div class="col-md-8">
                                <label class="form-label small fw-semibold">Nama Sekolah / Madrasah *</label>
                                <input type="text" name="nama_sekolah" class="form-control" value="<?= esc($form['nama_sekolah']) ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Kota / Kabupaten</label>
                                <input type="text" name="kota" class="form-control" value="<?= esc($form['kota']) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Nama Kepala Sekolah</label>
                                <input type="text" name="nama_kepsek" class="form-control" value="<?= esc($form['nama_kepsek']) ?>" placeholder="Contoh: Drs. Ahmad Fauzi, M.Pd.">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Tahun Ajaran</label>
                                <input type="text" name="tahun_ajaran" class="form-control" value="<?= esc($form['tahun_ajaran']) ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Semester</label>
                                <select name="semester" class="form-select">
                                    <option value="Ganjil" <?= $form['semester'] === 'Ganjil' ? 'selected' : '' ?>>Ganjil</option>
                                    <option value="Genap" <?= $form['semester'] === 'Genap' ? 'selected' : '' ?>>Genap</option>
                                </select>
                            </div>
                        </div>

                        <!-- Bagian 3: Akun Admin Pertama -->
                        <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">
                            <i class="bi bi-person-badge me-1"></i>3. Pembuatan Akun Administrator Pertama
                        </h6>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Nama Lengkap Admin *</label>
                                <input type="text" name="admin_nama" class="form-control" value="<?= esc($form['admin_nama']) ?>" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Username Admin *</label>
                                <input type="text" name="admin_user" class="form-control" value="<?= esc($form['admin_user']) ?>" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">NIP (Opsional)</label>
                                <input type="text" name="admin_nip" class="form-control" value="<?= esc($form['admin_nip']) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Password Admin (Min. 6 Karakter) *</label>
                                <input type="password" name="admin_pass" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Ulangi Password Admin *</label>
                                <input type="password" name="admin_pass2" class="form-control" required>
                            </div>
                        </div>

                    </div>
                    <div class="card-footer bg-white py-3 text-end rounded-bottom-4">
                        <button type="submit" class="btn btn-primary btn-lg px-4 fw-semibold" <?= !$syarat_terpenuhi ? 'disabled' : '' ?>>
                            <i class="bi bi-gear-wide-connected me-1"></i>Mulai Instalasi Sekarang
                        </button>
                    </div>
                </form>

            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>
