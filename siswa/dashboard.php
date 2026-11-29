<?php
require_once '../config/database.php';
require_once '../config/helpers.php';
require_role(['siswa']);

$siswa_id = (int)$_SESSION['user_id'];
$kelas_id = (int)$_SESSION['kelas_id'];

// Proses Mulai Ujian (Validasi Token & Jadwal)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'mulai_ujian') {
    verify_csrf();
    $ujian_id    = (int)$_POST['ujian_id'];
    $token_input = strtoupper(trim($_POST['token'] ?? ''));

    $stmt = $pdo->prepare("SELECT * FROM ujian WHERE id = ? AND kelas_id = ? AND status = 'aktif'");
    $stmt->execute([$ujian_id, $kelas_id]);
    $ujian = $stmt->fetch();

    if (!$ujian) {
        set_flash('danger', 'Paket ujian tidak tersedia atau belum diaktifkan.');
        header('Location: dashboard.php');
        exit;
    }

    $now = time();
    if ($now < strtotime($ujian['waktu_mulai']) || $now > strtotime($ujian['waktu_selesai'])) {
        set_flash('warning', 'Saat ini di luar jadwal pelaksanaan ujian.');
        header('Location: dashboard.php');
        exit;
    }

    // Cek sesi peserta
    $stmt_p = $pdo->prepare("SELECT * FROM ujian_peserta WHERE ujian_id = ? AND siswa_id = ?");
    $stmt_p->execute([$ujian_id, $siswa_id]);
    $peserta = $stmt_p->fetch();

    if ($peserta && $peserta['status_ujian'] === 'selesai') {
        set_flash('info', 'Anda sudah menyelesaikan ujian ini.');
        header('Location: dashboard.php');
        exit;
    }

    if (!$peserta || $peserta['status_ujian'] === 'belum') {
        if ($token_input !== strtoupper($ujian['token'])) {
            set_flash('danger', 'Token ujian salah! Silakan periksa kembali token dari pengawas.');
            header('Location: dashboard.php');
            exit;
        }

        if ($peserta) {
            $pdo->prepare("UPDATE ujian_peserta SET waktu_mulai_siswa = NOW(), status_ujian = 'mengerjakan' WHERE id = ?")
                ->execute([$peserta['id']]);
        } else {
            $pdo->prepare("INSERT INTO ujian_peserta (ujian_id, siswa_id, waktu_mulai_siswa, status_ujian) VALUES (?, ?, NOW(), 'mengerjakan')")
                ->execute([$ujian_id, $siswa_id]);
        }
    }

    header("Location: ujian_mulai.php?ujian_id={$ujian_id}");
    exit;
}

// Ambil daftar ujian untuk kelas siswa ini
$stmt_list = $pdo->prepare("
    SELECT u.*, m.nama_mapel, m.kkm,
           up.status_ujian, up.nilai_akhir, up.status_koreksi_essay,
           (SELECT COUNT(*) FROM soal s WHERE s.ujian_id = u.id) AS jumlah_soal
    FROM ujian u
    JOIN mapel m ON u.mapel_id = m.id
    LEFT JOIN ujian_peserta up ON up.ujian_id = u.id AND up.siswa_id = ?
    WHERE u.kelas_id = ? AND u.status IN ('aktif', 'selesai')
    ORDER BY u.waktu_mulai DESC
");
$stmt_list->execute([$siswa_id, $kelas_id]);
$daftar_ujian = $stmt_list->fetchAll();

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Peserta Ujian CBT</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
    <div class="container">
        <span class="navbar-brand fw-bold"><i class="bi bi-laptop me-2"></i>CBT UJIAN SISWA</span>
        <div class="d-flex align-items-center text-white gap-3">
            <div class="text-end d-none sm-block">
                <div class="fw-semibold small"><?= e($_SESSION['nama_lengkap']) ?></div>
                <div class="small opacity-75">NIS: <?= e($_SESSION['nis']) ?> &bull; <?= e($_SESSION['nama_kelas']) ?></div>
            </div>
            <a href="../logout.php" class="btn btn-sm btn-outline-light" onclick="return confirm('Keluar dari sesi ujian?')">
                <i class="bi bi-box-arrow-right"></i> Keluar
            </a>
        </div>
    </div>
</nav>

<div class="container py-4">
    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show">
            <?= e($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center">
            <div>
                <h5 class="fw-bold mb-1">Selamat Datang, <?= e($_SESSION['nama_lengkap']) ?></h5>
                <p class="text-muted small mb-0">Kelas: <strong><?= e($_SESSION['nama_kelas']) ?></strong> &bull; Pastikan koneksi internet stabil sebelum menekan tombol kerjakan.</p>
            </div>
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2">
                Waktu Server: <?= date('d M Y, H:i') ?> WIB
            </span>
        </div>
    </div>

    <h6 class="fw-bold text-uppercase text-secondary mb-3">Daftar Paket Ujian Anda</h6>

    <div class="row g-3">
        <?php foreach ($daftar_ujian as $u):
            $now = time();
            $mulai = strtotime($u['waktu_mulai']);
            $selesai = strtotime($u['waktu_selesai']);
            $status_siswa = $u['status_ujian'] ?? 'belum';
        ?>
        <div class="col-md-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <span class="badge bg-primary"><?= e($u['jenis_ujian']) ?></span>
                            <?php if ($status_siswa === 'selesai'): ?>
                                <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Selesai Dikerjakan</span>
                            <?php elseif ($status_siswa === 'mengerjakan'): ?>
                                <span class="badge bg-warning text-dark"><i class="bi bi-hourglass-split me-1"></i>Sedang Berlangsung</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Belum Dikerjakan</span>
                            <?php endif; ?>
                        </div>

                        <h5 class="fw-bold mb-1"><?= e($u['nama_mapel']) ?></h5>
                        <div class="text-muted small mb-3"><?= e($u['judul_ujian']) ?></div>

                        <ul class="list-unstyled small text-secondary mb-3">
                            <li><i class="bi bi-calendar-event me-2"></i>Jadwal: <?= date('d/m/Y H:i', $mulai) ?> s/d <?= date('d/m/Y H:i', $selesai) ?></li>
                            <li><i class="bi bi-clock me-2"></i>Durasi: <strong><?= (int)$u['durasi_menit'] ?> Menit</strong> &bull; Jumlah Soal: <strong><?= (int)$u['jumlah_soal'] ?> Butir</strong></li>
                        </ul>
                    </div>

                    <div class="pt-2 border-top">
                        <?php if ($status_siswa === 'selesai'): ?>
                            <?php if ((int)$u['tampilkan_nilai'] === 1): ?>
                                <div class="d-flex justify-content-between align-items-center bg-light p-2 rounded">
                                    <span class="small fw-semibold">Nilai Akhir Anda:</span>
                                    <span class="fs-5 fw-bold text-primary"><?= format_nilai((float)$u['nilai_akhir']) ?></span>
                                </div>
                                <?php if ($u['status_koreksi_essay'] === 'belum_dikoreksi'): ?>
                                    <small class="text-warning-emphasis d-block mt-1">* Nilai sementara (menunggu koreksi soal essay oleh guru).</small>
                                <?php endif; ?>
                            <?php else: ?>
                                <div class="text-muted small text-center py-1">Jawaban telah tersimpan. Hasil ujian akan diumumkan oleh guru/wali kelas.</div>
                            <?php endif; ?>

                        <?php elseif ($status_siswa === 'mengerjakan'): ?>
                            <a href="ujian_mulai.php?ujian_id=<?= $u['id'] ?>" class="btn btn-warning w-100 fw-bold">
                                <i class="bi bi-play-fill me-1"></i>Lanjutkan Mengerjakan Ujian
                            </a>

                        <?php elseif ($now >= $mulai && $now <= $selesai && $u['status'] === 'aktif'): ?>
                            <button class="btn btn-primary w-100 fw-semibold" data-bs-toggle="modal" data-bs-target="#modalToken<?= $u['id'] ?>">
                                <i class="bi bi-key me-1"></i>Masukkan Token & Mulai Ujian
                            </button>

                            <!-- Modal Token -->
                            <div class="modal fade" id="modalToken<?= $u['id'] ?>" tabindex="-1">
                                <div class="modal-dialog modal-dialog-centered">
                                    <form method="POST" class="modal-content">
                                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                        <input type="hidden" name="aksi" value="mulai_ujian">
                                        <input type="hidden" name="ujian_id" value="<?= $u['id'] ?>">
                                        <div class="modal-header">
                                            <h5 class="modal-title fw-bold">Konfirmasi Mulai Ujian</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <p class="small text-muted">Anda akan memulai ujian <strong><?= e($u['nama_mapel']) ?></strong> dengan durasi <strong><?= (int)$u['durasi_menit'] ?> menit</strong>. Waktu berjalan otomatis setelah Anda menekan tombol mulai.</p>
                                            <label class="form-label fw-semibold">Masukkan Token Ujian</label>
                                            <input type="text" name="token" class="form-control form-control-lg text-center text-uppercase font-monospace fw-bold" placeholder="TOKEN" required>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="submit" class="btn btn-primary w-100 fw-bold">Mulai Kerjakan Sekarang</button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                        <?php elseif ($now < $mulai): ?>
                            <button class="btn btn-outline-secondary w-100" disabled>Belum Dimulai</button>
                        <?php else: ?>
                            <button class="btn btn-outline-danger w-100" disabled>Waktu Ujian Telah Berakhir</button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>

        <?php if (empty($daftar_ujian)): ?>
            <div class="col-12">
                <div class="card border-0 shadow-sm text-center py-5 text-muted">
                    Belum ada jadwal ujian aktif untuk kelas Anda saat ini.
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
