<?php
require_once '../config/database.php';
require_once '../config/helpers.php';
require_role(['admin', 'guru']);

$sekolah = $pdo->query("SELECT * FROM pengaturan_sekolah LIMIT 1")->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah') {
        $token = strtoupper(trim($_POST['token'] ?? '')) ?: substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6);
        $stmt = $pdo->prepare("
            INSERT INTO ujian (
                judul_ujian, jenis_ujian, tahun_ajaran, semester, mapel_id, kelas_id, guru_id,
                waktu_mulai, waktu_selesai, durasi_menit, token, acak_soal, acak_opsi, tampilkan_nilai,
                mode_penilaian, bobot_pg, bobot_pg_kompleks, bobot_menjodohkan, bobot_benar_salah, bobot_isian, bobot_essay, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            trim($_POST['judul_ujian']),
            $_POST['jenis_ujian'],
            trim($_POST['tahun_ajaran']),
            $_POST['semester'],
            (int)$_POST['mapel_id'],
            (int)$_POST['kelas_id'],
            (int)$_SESSION['user_id'],
            $_POST['waktu_mulai'],
            $_POST['waktu_selesai'],
            (int)$_POST['durasi_menit'],
            $token,
            isset($_POST['acak_soal']) ? 1 : 0,
            isset($_POST['acak_opsi']) ? 1 : 0,
            isset($_POST['tampilkan_nilai']) ? 1 : 0,
            $_POST['mode_penilaian'],
            (float)$_POST['bobot_pg'],
            (float)$_POST['bobot_pg_kompleks'],
            (float)$_POST['bobot_menjodohkan'],
            (float)$_POST['bobot_benar_salah'],
            (float)$_POST['bobot_isian'],
            (float)$_POST['bobot_essay'],
            $_POST['status']
        ]);
        set_flash('success', 'Paket ujian berhasil dibuat. Silakan tambahkan butir soal.');
    } elseif ($aksi === 'ubah_status') {
        $stmt = $pdo->prepare("UPDATE ujian SET status = ? WHERE id = ?");
        $stmt->execute([$_POST['status'], (int)$_POST['id']]);
        set_flash('info', 'Status ujian diperbarui.');
    } elseif ($aksi === 'hapus') {
        $pdo->prepare("DELETE FROM ujian WHERE id = ?")->execute([(int)$_POST['id']]);
        set_flash('warning', 'Paket ujian berhasil dihapus.');
    }
    header('Location: ujian_manage.php');
    exit;
}

$mapel_list = $pdo->query("SELECT * FROM mapel ORDER BY urutan_raport ASC")->fetchAll();
$kelas_list = $pdo->query("SELECT * FROM kelas ORDER BY tingkat ASC, nama_kelas ASC")->fetchAll();

$where_guru = ($_SESSION['role'] === 'guru') ? "WHERE u.guru_id = " . (int)$_SESSION['user_id'] : "";
$ujian_list = $pdo->query("
    SELECT u.*, m.nama_mapel, k.nama_kelas, usr.nama_lengkap AS nama_guru,
           (SELECT COUNT(*) FROM soal s WHERE s.ujian_id = u.id) AS total_soal
    FROM ujian u
    JOIN mapel m ON u.mapel_id = m.id
    JOIN kelas k ON u.kelas_id = k.id
    JOIN users usr ON u.guru_id = usr.id
    {$where_guru}
    ORDER BY u.created_at DESC
")->fetchAll();

$page_title = 'Manajemen Ujian & Bank Soal';
include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="fw-bold mb-0">Manajemen Ujian & Bank Soal</h4>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalBuatUjian">
        <i class="bi bi-plus-circle me-1"></i>Buat Paket Ujian
    </button>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Paket Ujian</th>
                    <th>Mapel & Kelas</th>
                    <th>Jadwal & Durasi</th>
                    <th class="text-center">Token</th>
                    <th class="text-center">Jumlah Soal</th>
                    <th class="text-center">Status</th>
                    <th width="210" class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($ujian_list as $u): ?>
                <tr>
                    <td>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle mb-1"><?= e($u['jenis_ujian']) ?></span>
                        <div class="fw-bold"><?= e($u['judul_ujian']) ?></div>
                        <small class="text-muted">TA <?= e($u['tahun_ajaran']) ?> (<?= e($u['semester']) ?>) &bull; Guru: <?= e($u['nama_guru']) ?></small>
                    </td>
                    <td>
                        <div class="fw-semibold"><?= e($u['nama_mapel']) ?></div>
                        <span class="badge bg-light text-dark border"><?= e($u['nama_kelas']) ?></span>
                    </td>
                    <td class="small">
                        <div>Mulai: <?= date('d/m/Y H:i', strtotime($u['waktu_mulai'])) ?></div>
                        <div>Tutup: <?= date('d/m/Y H:i', strtotime($u['waktu_selesai'])) ?></div>
                        <span class="text-muted"><i class="bi bi-clock"></i> <?= (int)$u['durasi_menit'] ?> Menit</span>
                    </td>
                    <td class="text-center">
                        <span class="badge bg-dark fs-6 font-monospace"><?= e($u['token']) ?></span>
                    </td>
                    <td class="text-center">
                        <a href="bank_soal.php?ujian_id=<?= $u['id'] ?>" class="btn btn-sm btn-outline-primary fw-semibold">
                            <i class="bi bi-list-check me-1"></i><?= (int)$u['total_soal'] ?> Soal
                        </a>
                    </td>
                    <td class="text-center">
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="aksi" value="ubah_status">
                            <input type="hidden" name="id" value="<?= $u['id'] ?>">
                            <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="draft" <?= $u['status'] === 'draft' ? 'selected' : '' ?>>Draft</option>
                                <option value="aktif" <?= $u['status'] === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                                <option value="selesai" <?= $u['status'] === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                            </select>
                        </form>
                    </td>
                    <td class="text-end">
                        <a href="bank_soal.php?ujian_id=<?= $u['id'] ?>" class="btn btn-sm btn-primary" title="Kelola Bank Soal">
                            <i class="bi bi-folder2-open"></i> Soal
                        </a>
                        <a href="leger_mapel.php?ujian_id=<?= $u['id'] ?>" class="btn btn-sm btn-success" title="Lihat Leger Nilai">
                            <i class="bi bi-table"></i>
                        </a>
                        <form method="POST" class="d-inline" onsubmit="return confirm('Hapus paket ujian beserta seluruh soal dan nilai siswa?')">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="aksi" value="hapus">
                            <input type="hidden" name="id" value="<?= $u['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($ujian_list)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Belum ada paket ujian yang dibuat.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Buat Paket Ujian -->
<div class="modal fade" id="modalBuatUjian" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="aksi" value="tambah">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Buat Paket Ujian Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label">Judul Ujian *</label>
                        <input type="text" name="judul_ujian" class="form-control" placeholder="Penilaian Akhir Semester Ganjil" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Jenis Asesmen *</label>
                        <select name="jenis_ujian" class="form-select">
                            <option value="PAS">PAS (Akhir Semester)</option>
                            <option value="PAT">PAT (Akhir Tahun)</option>
                            <option value="PTS">PTS (Tengah Semester)</option>
                            <option value="UH">UH (Ulangan Harian)</option>
                            <option value="TRYOUT">Try Out</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Mata Pelajaran *</label>
                        <select name="mapel_id" class="form-select" required>
                            <?php foreach ($mapel_list as $m): ?>
                                <option value="<?= $m['id'] ?>"><?= e($m['nama_mapel']) ?> (KKM: <?= e($m['kkm']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Kelas Target *</label>
                        <select name="kelas_id" class="form-select" required>
                            <?php foreach ($kelas_list as $k): ?>
                                <option value="<?= $k['id'] ?>"><?= e($k['nama_kelas']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Tahun Ajaran</label>
                        <input type="text" name="tahun_ajaran" class="form-control" value="<?= e($sekolah['tahun_ajaran'] ?? '2026/2027') ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Semester</label>
                        <select name="semester" class="form-select">
                            <option value="Ganjil" <?= ($sekolah['semester'] ?? '') === 'Ganjil' ? 'selected' : '' ?>>Ganjil</option>
                            <option value="Genap" <?= ($sekolah['semester'] ?? '') === 'Genap' ? 'selected' : '' ?>>Genap</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Durasi (Menit)</label>
                        <input type="number" name="durasi_menit" class="form-control" value="90" min="5" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Waktu Mulai Dibuka *</label>
                        <input type="datetime-local" name="waktu_mulai" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Waktu Ditutup *</label>
                        <input type="datetime-local" name="waktu_selesai" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Token Ujian (6 Karakter)</label>
                        <input type="text" name="token" class="form-control text-uppercase font-monospace" maxlength="10" placeholder="Otomatis jika kosong">
                    </div>

                    <div class="col-12"><hr class="my-1"><h6 class="fw-bold text-primary mb-0">Pengaturan Pembobotan 6 Tipe Soal</h6></div>
                    <div class="col-md-6">
                        <label class="form-label">Mode Perhitungan Nilai Akhir</label>
                        <select name="mode_penilaian" class="form-select">
                            <option value="bobot_tipe">Persentase Bobot Per Tipe Soal (Total 100%)</option>
                            <option value="poin_maksimal">Akumulasi Poin Per Butir Soal (Skala 100)</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Status Awal</label>
                        <select name="status" class="form-select">
                            <option value="draft">Draft (Belum tampil di siswa)</option>
                            <option value="aktif">Aktif (Siap dikerjakan)</option>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <label class="form-label small">PG (%)</label>
                        <input type="number" step="0.01" name="bobot_pg" class="form-control form-control-sm" value="50">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">PG Komp (%)</label>
                        <input type="number" step="0.01" name="bobot_pg_kompleks" class="form-control form-control-sm" value="10">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">Jodoh (%)</label>
                        <input type="number" step="0.01" name="bobot_menjodohkan" class="form-control form-control-sm" value="10">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">B / S (%)</label>
                        <input type="number" step="0.01" name="bobot_benar_salah" class="form-control form-control-sm" value="10">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">Isian (%)</label>
                        <input type="number" step="0.01" name="bobot_isian" class="form-control form-control-sm" value="0">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">Essay (%)</label>
                        <input type="number" step="0.01" name="bobot_essay" class="form-control form-control-sm" value="20">
                    </div>

                    <div class="col-12 d-flex gap-4 pt-2">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="acak_soal" id="acakSoal" checked>
                            <label class="form-check-label small" for="acakSoal">Acak Urutan Soal</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="acak_opsi" id="acakOpsi" checked>
                            <label class="form-check-label small" for="acakOpsi">Acak Opsi PG</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="tampilkan_nilai" id="tampilNilai">
                            <label class="form-check-label small" for="tampilNilai">Tampilkan Nilai ke Siswa Setelah Selesai</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary">Simpan Paket Ujian</button>
            </div>
        </form>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
