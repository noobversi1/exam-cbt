<?php
require_once '../config/database.php';
require_once '../config/helpers.php';
require_role(['admin', 'guru']);

$total_siswa = (int)$pdo->query("SELECT COUNT(*) FROM siswa")->fetchColumn();
$total_kelas = (int)$pdo->query("SELECT COUNT(*) FROM kelas")->fetchColumn();
$total_mapel = (int)$pdo->query("SELECT COUNT(*) FROM mapel")->fetchColumn();
$ujian_aktif = (int)$pdo->query("SELECT COUNT(*) FROM ujian WHERE status = 'aktif'")->fetchColumn();
$antrian_essay = (int)$pdo->query("SELECT COUNT(*) FROM ujian_peserta WHERE status_ujian = 'selesai' AND status_koreksi_essay = 'belum_dikoreksi'")->fetchColumn();

// Monitoring aktivitas pengerjaan ujian terbaru
$aktivitas = $pdo->query("
    SELECT up.*, s.nis, s.nama_lengkap, k.nama_kelas, u.judul_ujian, m.nama_mapel
    FROM ujian_peserta up
    JOIN siswa s ON up.siswa_id = s.id
    JOIN kelas k ON s.kelas_id = k.id
    JOIN ujian u ON up.ujian_id = u.id
    JOIN mapel m ON u.mapel_id = m.id
    ORDER BY COALESCE(up.waktu_selesai_siswa, up.waktu_mulai_siswa) DESC
    LIMIT 12
")->fetchAll();

$page_title = 'Dashboard EXAM CBT';
include '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-0">Dashboard Pengelola Ujian CBT</h4>
        <small class="text-muted">Selamat datang, <?= e($_SESSION['nama_lengkap']) ?> (<?= e(strtoupper($_SESSION['role'])) ?>)</small>
    </div>
    <?php if ($_SESSION['role'] === 'admin'): ?>
        <a href="pengaturan.php" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-gear me-1"></i>Identitas Sekolah & Wali Kelas
        </a>
    <?php endif; ?>
</div>

<!-- Kartu Statistik -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold">Total Peserta Siswa</div>
                <div class="fs-3 fw-bold text-primary mt-1"><?= $total_siswa ?></div>
                <small class="text-secondary"><?= $total_kelas ?> Rombel Kelas</small>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold">Paket Ujian Aktif</div>
                <div class="fs-3 fw-bold text-success mt-1"><?= $ujian_aktif ?></div>
                <small class="text-secondary"><?= $total_mapel ?> Mata Pelajaran</small>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold">Antrian Koreksi Essay</div>
                <div class="fs-3 fw-bold text-warning mt-1"><?= $antrian_essay ?></div>
                <a href="koreksi_essay.php" class="small text-decoration-none">Buka Koreksi &rarr;</a>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100 bg-primary text-white">
            <div class="card-body d-flex flex-column justify-content-between">
                <div class="small fw-semibold opacity-75">Rekapitulasi Nilai</div>
                <div class="d-flex flex-column gap-1 mt-2">
                    <a href="leger_mapel.php" class="btn btn-sm btn-light text-primary fw-semibold text-start">
                        <i class="bi bi-table me-1"></i>Leger Per Mapel
                    </a>
                    <a href="leger_raport.php" class="btn btn-sm btn-outline-light fw-semibold text-start">
                        <i class="bi bi-file-earmark-spreadsheet me-1"></i>Leger Raport Gabungan
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Monitoring Pengerjaan Terbaru -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
        <span>Monitoring Aktivitas Ujian Terbaru</span>
        <span class="badge bg-light text-dark border">Real-time Log</span>
    </div>
    <div class="card-body table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Peserta</th>
                    <th>Kelas</th>
                    <th>Mata Pelajaran & Paket Ujian</th>
                    <th>Waktu Mulai</th>
                    <th class="text-center">Status</th>
                    <th class="text-end">Nilai Akhir</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($aktivitas as $a): ?>
                <tr>
                    <td>
                        <div class="fw-semibold"><?= e($a['nama_lengkap']) ?></div>
                        <span class="text-muted">NIS: <?= e($a['nis']) ?></span>
                    </td>
                    <td><span class="badge bg-light text-dark border"><?= e($a['nama_kelas']) ?></span></td>
                    <td>
                        <div class="fw-semibold"><?= e($a['nama_mapel']) ?></div>
                        <span class="text-muted"><?= e($a['judul_ujian']) ?></span>
                    </td>
                    <td><?= $a['waktu_mulai_siswa'] ? date('d/m/Y H:i', strtotime($a['waktu_mulai_siswa'])) : '-' ?></td>
                    <td class="text-center">
                        <?php if ($a['status_ujian'] === 'selesai'): ?>
                            <span class="badge bg-success">Selesai</span>
                        <?php elseif ($a['status_ujian'] === 'mengerjakan'): ?>
                            <span class="badge bg-warning text-dark">Mengerjakan</span>
                        <?php else: ?>
                            <span class="badge bg-secondary">Belum</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end fw-bold">
                        <?= $a['status_ujian'] === 'selesai' ? format_nilai((float)$a['nilai_akhir']) : '-' ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($aktivitas)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Belum ada aktivitas pengerjaan ujian.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
