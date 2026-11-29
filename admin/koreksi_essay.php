<?php
require_once '../config/database.php';
require_once '../config/helpers.php';
require_once '../config/scoring.php';
require_role(['admin', 'guru']);

$where_guru = ($_SESSION['role'] === 'guru') ? "WHERE u.guru_id = " . (int)$_SESSION['user_id'] : "";

// Ambil daftar paket ujian yang memiliki soal essay
$ujian_essay_list = $pdo->query("
    SELECT DISTINCT u.id, u.judul_ujian, m.nama_mapel, k.nama_kelas,
           (SELECT COUNT(*) FROM ujian_peserta up WHERE up.ujian_id = u.id AND up.status_ujian = 'selesai' AND up.status_koreksi_essay = 'belum_dikoreksi') AS antrian
    FROM ujian u
    JOIN mapel m ON u.mapel_id = m.id
    JOIN kelas k ON u.kelas_id = k.id
    JOIN soal s ON s.ujian_id = u.id AND s.tipe_soal = 'essay'
    {$where_guru}
    ORDER BY u.created_at DESC
")->fetchAll();

$ujian_id   = (int)($_GET['ujian_id'] ?? ($ujian_essay_list[0]['id'] ?? 0));
$peserta_id = (int)($_GET['peserta_id'] ?? 0);

// Proses simpan nilai koreksi essay
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan_koreksi') {
    verify_csrf();
    $target_peserta_id = (int)$_POST['ujian_peserta_id'];
    $target_ujian_id   = (int)$_POST['ujian_id'];
    $skor_input        = $_POST['skor_essay'] ?? [];
    $catatan_input     = $_POST['catatan_guru'] ?? [];

    foreach ($skor_input as $soal_id => $nilai_raw) {
        $soal_id = (int)$soal_id;
        // Ambil bobot maksimal soal agar tidak melampaui batas
        $stmt_b = $pdo->prepare("SELECT bobot_poin FROM soal WHERE id = ? AND ujian_id = ? AND tipe_soal = 'essay'");
        $stmt_b->execute([$soal_id, $target_ujian_id]);
        $maks_poin = (float)$stmt_b->fetchColumn();

        $skor_valid = max(0.0, min($maks_poin, (float)$nilai_raw));
        $catatan    = trim($catatan_input[$soal_id] ?? '');
        $is_benar   = ($skor_valid > 0) ? 1 : 0;

        $stmt_upsert = $pdo->prepare("
            INSERT INTO jawaban_siswa (ujian_peserta_id, soal_id, is_benar, skor_diperoleh, catatan_guru)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                is_benar = VALUES(is_benar),
                skor_diperoleh = VALUES(skor_diperoleh),
                catatan_guru = VALUES(catatan_guru)
        ");
        $stmt_upsert->execute([$target_peserta_id, $soal_id, $is_benar, $skor_valid, $catatan ?: null]);
    }

    // Tandai sudah dikoreksi & hitung ulang nilai akhir
    $pdo->prepare("UPDATE ujian_peserta SET status_koreksi_essay = 'sudah_dikoreksi' WHERE id = ?")
        ->execute([$target_peserta_id]);

    hitung_nilai_peserta($pdo, $target_peserta_id, false);

    set_flash('success', 'Nilai koreksi essay berhasil disimpan dan nilai akhir siswa telah diperbarui.');
    header("Location: koreksi_essay.php?ujian_id={$target_ujian_id}&peserta_id={$target_peserta_id}");
    exit;
}

// Ambil daftar peserta yang sudah selesai ujian pada paket terpilih
$peserta_list = [];
if ($ujian_id > 0) {
    $stmt_p = $pdo->prepare("
        SELECT up.*, s.nis, s.nama_lengkap
        FROM ujian_peserta up
        JOIN siswa s ON up.siswa_id = s.id
        WHERE up.ujian_id = ? AND up.status_ujian = 'selesai'
        ORDER BY FIELD(up.status_koreksi_essay, 'belum_dikoreksi', 'sudah_dikoreksi', 'tidak_ada'), s.nama_lengkap ASC
    ");
    $stmt_p->execute([$ujian_id]);
    $peserta_list = $stmt_p->fetchAll();

    if ($peserta_id === 0 && !empty($peserta_list)) {
        $peserta_id = (int)$peserta_list[0]['id'];
    }
}

// Ambil detail butir soal essay & jawaban siswa terpilih
$detail_essay = [];
$peserta_aktif = null;
if ($ujian_id > 0 && $peserta_id > 0) {
    $stmt_pa = $pdo->prepare("SELECT up.*, s.nis, s.nama_lengkap FROM ujian_peserta up JOIN siswa s ON up.siswa_id = s.id WHERE up.id = ?");
    $stmt_pa->execute([$peserta_id]);
    $peserta_aktif = $stmt_pa->fetch();

    $stmt_de = $pdo->prepare("
        SELECT s.id AS soal_id, s.nomor_urut, s.pertanyaan, s.kunci_json, s.bobot_poin,
               js.jawaban_json, js.skor_diperoleh, js.catatan_guru
        FROM soal s
        LEFT JOIN jawaban_siswa js ON js.soal_id = s.id AND js.ujian_peserta_id = ?
        WHERE s.ujian_id = ? AND s.tipe_soal = 'essay'
        ORDER BY s.nomor_urut ASC, s.id ASC
    ");
    $stmt_de->execute([$peserta_id, $ujian_id]);
    $detail_essay = $stmt_de->fetchAll();
}

$page_title = 'Koreksi Manual Jawaban Essay';
include '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-0">Koreksi Jawaban Essay / Uraian</h4>
        <small class="text-muted">Nilai essay otomatis terakumulasi ke skor akhir siswa dan leger nilai.</small>
    </div>
</div>

<!-- Filter Paket Ujian -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-center">
            <div class="col-auto"><label class="fw-semibold small">Pilih Paket Ujian:</label></div>
            <div class="col-md-6">
                <select name="ujian_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php if (empty($ujian_essay_list)): ?>
                        <option value="0">-- Tidak ada paket ujian yang memuat soal Essay --</option>
                    <?php endif; ?>
                    <?php foreach ($ujian_essay_list as $ue): ?>
                        <option value="<?= $ue['id'] ?>" <?= $ujian_id === (int)$ue['id'] ? 'selected' : '' ?>>
                            <?= e($ue['nama_mapel']) ?> - <?= e($ue['nama_kelas']) ?> (<?= e($ue['judul_ujian']) ?>) [Antrian: <?= (int)$ue['antrian'] ?>]
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>
</div>

<?php if (empty($peserta_list)): ?>
    <div class="card border-0 shadow-sm text-center py-5 text-muted">
        Belum ada peserta yang menyelesaikan ujian ini.
    </div>
<?php else: ?>
    <div class="row g-3">
        <!-- Daftar Siswa -->
        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-bold">Daftar Peserta (<?= count($peserta_list) ?>)</div>
                <div class="list-group list-group-flush" style="max-height: 70vh; overflow-y: auto;">
                    <?php foreach ($peserta_list as $p):
                        $is_selected = ((int)$p['id'] === $peserta_id);
                    ?>
                        <a href="koreksi_essay.php?ujian_id=<?= $ujian_id ?>&peserta_id=<?= $p['id'] ?>"
                           class="list-group-item list-group-item-action <?= $is_selected ? 'active' : '' ?>">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="fw-semibold"><?= e($p['nama_lengkap']) ?></div>
                                    <small class="<?= $is_selected ? 'text-white-50' : 'text-muted' ?>">NIS: <?= e($p['nis']) ?> &bull; Nilai Akhir: <?= format_nilai((float)$p['nilai_akhir']) ?></small>
                                </div>
                                <?php if ($p['status_koreksi_essay'] === 'belum_dikoreksi'): ?>
                                    <span class="badge bg-warning text-dark">Belum</span>
                                <?php else: ?>
                                    <span class="badge bg-success">Sudah</span>
                                <?php endif; ?>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Lembar Koreksi Siswa Terpilih -->
        <div class="col-md-8">
            <?php if ($peserta_aktif): ?>
                <form method="POST" class="card border-0 shadow-sm">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="aksi" value="simpan_koreksi">
                    <input type="hidden" name="ujian_id" value="<?= $ujian_id ?>">
                    <input type="hidden" name="ujian_peserta_id" value="<?= $peserta_id ?>">

                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="fw-bold mb-0"><?= e($peserta_aktif['nama_lengkap']) ?></h6>
                            <small class="text-muted">Skor Essay Saat Ini: <strong><?= format_nilai((float)$peserta_aktif['skor_essay']) ?></strong> &bull; Nilai Akhir: <strong><?= format_nilai((float)$peserta_aktif['nilai_akhir']) ?></strong></small>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm fw-semibold">
                            <i class="bi bi-save me-1"></i>Simpan Nilai Koreksi
                        </button>
                    </div>

                    <div class="card-body">
                        <?php foreach ($detail_essay as $de):
                            $kunci_arr = json_decode($de['kunci_json'] ?? 'null', true) ?: [];
                            $jwb_arr   = json_decode($de['jawaban_json'] ?? 'null', true) ?: [];
                            $teks_jwb  = trim((string)($jwb_arr['jawaban'] ?? ''));
                        ?>
                        <div class="border rounded-3 p-3 mb-3 bg-light">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="badge bg-dark">Soal No. <?= (int)$de['nomor_urut'] ?></span>
                                <span class="badge bg-primary">Poin Maksimal: <?= e($de['bobot_poin']) ?></span>
                            </div>

                            <div class="fw-semibold mb-2"><?= nl2br(e($de['pertanyaan'])) ?></div>

                            <div class="alert alert-secondary py-2 px-3 small mb-2">
                                <strong>Rubrik / Pedoman Jawaban:</strong><br>
                                <?= nl2br(e($kunci_arr['rubrik'] ?? 'Tidak ada rubrik khusus.')) ?>
                            </div>

                            <div class="bg-white border rounded p-3 mb-3">
                                <small class="text-muted d-block mb-1 fw-bold">Jawaban Siswa:</small>
                                <?php if ($teks_jwb !== ''): ?>
                                    <div><?= nl2br(e($teks_jwb)) ?></div>
                                <?php else: ?>
                                    <em class="text-danger small">(Siswa tidak mengisi jawaban pada nomor ini)</em>
                                <?php endif; ?>
                            </div>

                            <div class="row g-2 align-items-center">
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold mb-1">Input Skor (0 s/d <?= e($de['bobot_poin']) ?>)</label>
                                    <input type="number" step="0.01" min="0" max="<?= e($de['bobot_poin']) ?>"
                                           name="skor_essay[<?= $de['soal_id'] ?>]"
                                           class="form-control form-control-sm fw-bold border-primary"
                                           value="<?= e($de['skor_diperoleh'] ?? '0') ?>" required>
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label small fw-bold mb-1">Catatan / Umpan Balik Guru (Opsional)</label>
                                    <input type="text" name="catatan_guru[<?= $de['soal_id'] ?>]"
                                           class="form-control form-control-sm"
                                           value="<?= e($de['catatan_guru'] ?? '') ?>"
                                           placeholder="Catatan koreksi...">
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="card-footer bg-white text-end">
                        <button type="submit" class="btn btn-primary fw-semibold px-4">
                            <i class="bi bi-check2-circle me-1"></i>Simpan & Hitung Ulang Nilai Akhir
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
