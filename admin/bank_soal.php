<?php
require_once '../config/database.php';
require_once '../config/helpers.php';
require_role(['admin', 'guru']);

$ujian_id = (int)($_GET['ujian_id'] ?? 0);
$stmt = $pdo->prepare("
    SELECT u.*, m.nama_mapel, k.nama_kelas
    FROM ujian u
    JOIN mapel m ON u.mapel_id = m.id
    JOIN kelas k ON u.kelas_id = k.id
    WHERE u.id = ?
");
$stmt->execute([$ujian_id]);
$ujian = $stmt->fetch();

if (!$ujian) {
    set_flash('danger', 'Paket ujian tidak ditemukan.');
    header('Location: ujian_manage.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'hapus_soal') {
    verify_csrf();
    $soal_id = (int)$_POST['soal_id'];
    $s_del = $pdo->prepare("SELECT file_media FROM soal WHERE id = ? AND ujian_id = ?");
    $s_del->execute([$soal_id, $ujian_id]);
    $media = $s_del->fetchColumn();
    if ($media && file_exists('../uploads/soal/' . $media)) {
        unlink('../uploads/soal/' . $media);
    }
    $pdo->prepare("DELETE FROM soal WHERE id = ? AND ujian_id = ?")->execute([$soal_id, $ujian_id]);
    set_flash('warning', 'Butir soal berhasil dihapus.');
    header("Location: bank_soal.php?ujian_id={$ujian_id}");
    exit;
}

$stmt_soal = $pdo->prepare("SELECT * FROM soal WHERE ujian_id = ? ORDER BY nomor_urut ASC, id ASC");
$stmt_soal->execute([$ujian_id]);
$soal_list = $stmt_soal->fetchAll();

$label_tipe = [
    'pg'          => ['Pilihan Ganda', 'primary'],
    'pg_kompleks' => ['PG Kompleks', 'info'],
    'menjodohkan' => ['Menjodohkan', 'warning'],
    'benar_salah' => ['Benar / Salah', 'secondary'],
    'isian'       => ['Isian Singkat', 'dark'],
    'essay'       => ['Essay / Uraian', 'success'],
];

$page_title = 'Bank Soal - ' . $ujian['judul_ujian'];
include '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <a href="ujian_manage.php" class="text-decoration-none small"><i class="bi bi-arrow-left"></i> Kembali ke Daftar Ujian</a>
        <h4 class="fw-bold mb-0 mt-1"><?= e($ujian['judul_ujian']) ?></h4>
        <div class="text-muted small">
            Mapel: <strong><?= e($ujian['nama_mapel']) ?></strong> &bull;
            Kelas: <strong><?= e($ujian['nama_kelas']) ?></strong> &bull;
            Total Soal: <strong><?= count($soal_list) ?> Butir</strong>
        </div>
    </div>
    <a href="soal_form.php?ujian_id=<?= $ujian_id ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg me-1"></i>Tambah Soal Baru
    </a>
</div>

<?php if (empty($soal_list)): ?>
    <div class="card border-0 shadow-sm">
        <div class="card-body text-center py-5">
            <i class="bi bi-journal-plus fs-1 text-muted"></i>
            <h5 class="mt-2">Bank Soal Masih Kosong</h5>
            <p class="text-muted small">Klik tombol <strong>Tambah Soal Baru</strong> untuk mulai menginput soal PG, Menjodohkan, Benar/Salah, Isian, maupun Essay.</p>
            <a href="soal_form.php?ujian_id=<?= $ujian_id ?>" class="btn btn-primary">Tambah Soal Pertama</a>
        </div>
    </div>
<?php else: ?>
    <?php foreach ($soal_list as $s):
        [$nama_tipe, $badge_color] = $label_tipe[$s['tipe_soal']] ?? [$s['tipe_soal'], 'secondary'];
        $opsi = json_decode($s['opsi_json'] ?? 'null', true);
        $kunci = json_decode($s['kunci_json'] ?? 'null', true);
    ?>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
                <span class="fw-bold me-2">Soal No. <?= (int)$s['nomor_urut'] ?></span>
                <span class="badge bg-<?= $badge_color ?>"><?= e($nama_tipe) ?></span>
                <span class="badge bg-light text-dark border ms-1">Bobot Poin: <?= e($s['bobot_poin']) ?></span>
            </div>
            <div class="d-flex gap-1">
                <a href="soal_form.php?ujian_id=<?= $ujian_id ?>&id=<?= $s['id'] ?>" class="btn btn-sm btn-outline-warning">
                    <i class="bi bi-pencil"></i> Edit
                </a>
                <form method="POST" onsubmit="return confirm('Hapus butir soal ini?')">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="aksi" value="hapus_soal">
                    <input type="hidden" name="soal_id" value="<?= $s['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                </form>
            </div>
        </div>
        <div class="card-body">
            <?php if ($s['tipe_media'] === 'gambar' && $s['file_media']): ?>
                <img src="../uploads/soal/<?= e($s['file_media']) ?>" class="img-fluid rounded border mb-2" style="max-height: 220px;" alt="Media Soal">
            <?php elseif ($s['tipe_media'] === 'audio' && $s['file_media']): ?>
                <div class="mb-2">
                    <audio controls src="../uploads/soal/<?= e($s['file_media']) ?>"></audio>
                </div>
            <?php endif; ?>

            <div class="mb-3"><?= nl2br(e($s['pertanyaan'])) ?></div>

            <?php if ($s['tipe_soal'] === 'pg' && is_array($opsi)): ?>
                <ul class="list-group list-group-flush small">
                    <?php foreach ($opsi as $huruf => $teks):
                        $is_kunci = (($kunci['jawaban'] ?? '') === $huruf);
                    ?>
                        <li class="list-group-item px-0 py-1 <?= $is_kunci ? 'text-success fw-bold' : '' ?>">
                            <strong><?= e($huruf) ?>.</strong> <?= e($teks) ?>
                            <?= $is_kunci ? '<i class="bi bi-check-circle-fill ms-1"></i>' : '' ?>
                        </li>
                    <?php endforeach; ?>
                </ul>

            <?php elseif ($s['tipe_soal'] === 'pg_kompleks' && is_array($opsi)): ?>
                <ul class="list-group list-group-flush small">
                    <?php foreach ($opsi as $huruf => $teks):
                        $is_kunci = in_array($huruf, $kunci['jawaban'] ?? [], true);
                    ?>
                        <li class="list-group-item px-0 py-1 <?= $is_kunci ? 'text-success fw-bold' : '' ?>">
                            <i class="bi <?= $is_kunci ? 'bi-check-square-fill' : 'bi-square' ?> me-1"></i>
                            <strong><?= e($huruf) ?>.</strong> <?= e($teks) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>

            <?php elseif ($s['tipe_soal'] === 'menjodohkan' && is_array($opsi)):
                $kanan_map = [];
                foreach ($opsi['kanan'] ?? [] as $r) $kanan_map[$r['id']] = $r['teks'];
                $pasangan = $kunci['pasangan'] ?? [];
            ?>
                <table class="table table-sm table-bordered small mb-0">
                    <thead class="table-light">
                        <tr><th>Pernyataan Kiri</th><th>Pasangan Kunci (Kanan)</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($opsi['kiri'] ?? [] as $l): ?>
                            <tr>
                                <td><?= e($l['teks']) ?></td>
                                <td class="text-success fw-semibold"><?= e($kanan_map[$pasangan[$l['id']] ?? ''] ?? '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

            <?php elseif ($s['tipe_soal'] === 'benar_salah' && is_array($opsi)):
                $jwb_bs = $kunci['jawaban'] ?? [];
            ?>
                <table class="table table-sm table-bordered small mb-0">
                    <thead class="table-light">
                        <tr><th>Pernyataan</th><th width="120" class="text-center">Kunci</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($opsi['pernyataan'] ?? [] as $p):
                            $val = $jwb_bs[$p['id']] ?? 'B';
                        ?>
                            <tr>
                                <td><?= e($p['teks']) ?></td>
                                <td class="text-center fw-bold <?= $val === 'B' ? 'text-success' : 'text-danger' ?>">
                                    <?= $val === 'B' ? 'BENAR' : 'SALAH' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

            <?php elseif ($s['tipe_soal'] === 'isian'): ?>
                <div class="alert alert-success py-2 px-3 small mb-0">
                    <strong>Kata Kunci Jawaban Benar:</strong> <?= e(implode(' | ', $kunci['kata_kunci'] ?? [])) ?>
                </div>

            <?php elseif ($s['tipe_soal'] === 'essay'): ?>
                <div class="alert alert-secondary py-2 px-3 small mb-0">
                    <strong>Rubrik / Pedoman Koreksi Guru:</strong><br><?= nl2br(e($kunci['rubrik'] ?? '-')) ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
