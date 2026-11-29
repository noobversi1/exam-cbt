<?php
require_once '../config/database.php';
require_once '../config/helpers.php';
require_once '../config/scoring.php';
require_role(['siswa']);

$siswa_id = (int)$_SESSION['user_id'];
$ujian_id = (int)($_GET['ujian_id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT u.*, m.nama_mapel
    FROM ujian u
    JOIN mapel m ON u.mapel_id = m.id
    WHERE u.id = ? AND u.kelas_id = ?
");
$stmt->execute([$ujian_id, (int)$_SESSION['kelas_id']]);
$ujian = $stmt->fetch();

if (!$ujian) {
    header('Location: dashboard.php');
    exit;
}

$stmt_p = $pdo->prepare("SELECT * FROM ujian_peserta WHERE ujian_id = ? AND siswa_id = ?");
$stmt_p->execute([$ujian_id, $siswa_id]);
$peserta = $stmt_p->fetch();

if (!$peserta || $peserta['status_ujian'] !== 'mengerjakan') {
    header('Location: dashboard.php');
    exit;
}

$peserta_id = (int)$peserta['id'];

// Hitung sisa waktu berdasarkan waktu mulai siswa + durasi, dibatasi waktu tutup ujian
$batas_durasi = strtotime($peserta['waktu_mulai_siswa']) + ((int)$ujian['durasi_menit'] * 60);
$batas_tutup  = strtotime($ujian['waktu_selesai']);
$batas_akhir  = min($batas_durasi, $batas_tutup);
$sisa_detik   = $batas_akhir - time();

if ($sisa_detik <= 0) {
    hitung_nilai_peserta($pdo, $peserta_id, true);
    $pdo->prepare("UPDATE ujian_peserta SET status_ujian = 'selesai', waktu_selesai_siswa = NOW() WHERE id = ?")
        ->execute([$peserta_id]);
    set_flash('info', 'Waktu ujian telah habis. Jawaban Anda telah disimpan otomatis.');
    header('Location: dashboard.php');
    exit;
}

// Pengacakan deterministik berbasis seed agar konsisten saat refresh
function seeded_shuffle(array $items, int $seed): array {
    $count = count($items);
    if ($count <= 1) return $items;
    $state = abs($seed) ?: 1;
    for ($i = $count - 1; $i > 0; $i--) {
        $state = ($state * 1103515245 + 12345) & 0x7fffffff;
        $j = $state % ($i + 1);
        [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
    }
    return $items;
}

// Ambil seluruh butir soal
$stmt_soal = $pdo->prepare("SELECT * FROM soal WHERE ujian_id = ? ORDER BY nomor_urut ASC, id ASC");
$stmt_soal->execute([$ujian_id]);
$soal_list = $stmt_soal->fetchAll();

if ((int)$ujian['acak_soal'] === 1) {
    $soal_list = seeded_shuffle($soal_list, $peserta_id + $ujian_id);
}

// Ambil jawaban tersimpan siswa
$stmt_jwb = $pdo->prepare("SELECT soal_id, jawaban_json, ragu_ragu FROM jawaban_siswa WHERE ujian_peserta_id = ?");
$stmt_jwb->execute([$peserta_id]);
$jawaban_map = [];
foreach ($stmt_jwb->fetchAll() as $row) {
    $jawaban_map[(int)$row['soal_id']] = [
        'data' => json_decode($row['jawaban_json'] ?? 'null', true) ?: [],
        'ragu' => (int)$row['ragu_ragu']
    ];
}

$label_tipe = [
    'pg'          => 'Pilihan Ganda',
    'pg_kompleks' => 'Pilihan Ganda Kompleks (Pilih lebih dari satu)',
    'menjodohkan' => 'Menjodohkan',
    'benar_salah' => 'Benar / Salah',
    'isian'       => 'Isian Singkat',
    'essay'       => 'Essay / Uraian'
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ujian: <?= e($ujian['nama_mapel']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <script>
        window.MathJax = {
            tex: { inlineMath: [['$', '$'], ['\\(', '\\)']] },
            svg: { fontCache: 'global' }
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/mathjax@3/es5/tex-svg.js" async></script>
    <style>
        body { background-color: #f1f5f9; user-select: none; }
        .soal-card { display: none; }
        .soal-card.active { display: block; }
        .nav-nomor-btn { width: 42px; height: 42px; font-weight: 600; position: relative; }
        .nav-nomor-btn.current { outline: 3px solid #0d6efd; outline-offset: 2px; }
        .opsi-box { cursor: pointer; transition: all 0.15s ease; }
        .opsi-box:hover { background-color: #f8fafc; border-color: #0d6efd !important; }
    </style>
</head>
<body>

<!-- Topbar Sticky -->
<nav class="navbar navbar-dark bg-dark sticky-top shadow-sm py-2">
    <div class="container-fluid px-3">
        <div>
            <span class="fw-bold text-white"><?= e($ujian['nama_mapel']) ?></span>
            <span class="text-secondary small d-none d-md-inline ms-2">&bull; <?= e($_SESSION['nama_lengkap']) ?> (<?= e($_SESSION['nama_kelas']) ?>)</span>
        </div>
        <div class="d-flex align-items-center gap-3">
            <span id="statusSimpan" class="badge bg-success-subtle text-success small">
                <i class="bi bi-cloud-check"></i> Tersimpan
            </span>
            <div class="bg-danger text-white px-3 py-1 rounded fw-bold font-monospace fs-5" id="timerDisplay">
                --:--:--
            </div>
        </div>
    </div>
</nav>

<div class="container-fluid py-3 px-3">
    <div class="row g-3">
        <!-- Kolom Kiri: Lembar Kerja Soal -->
        <div class="col-lg-9">
            <?php foreach ($soal_list as $idx => $s):
                $no_tampil = $idx + 1;
                $sid       = (int)$s['id'];
                $tipe      = $s['tipe_soal'];
                $opsi      = json_decode($s['opsi_json'] ?? 'null', true) ?: [];
                $saved     = $jawaban_map[$sid]['data'] ?? [];
                $is_ragu   = ($jawaban_map[$sid]['ragu'] ?? 0) === 1;
            ?>
            <div class="card border-0 shadow-sm soal-card <?= $idx === 0 ? 'active' : '' ?>"
                 id="soal-card-<?= $idx ?>"
                 data-index="<?= $idx ?>"
                 data-soal-id="<?= $sid ?>"
                 data-tipe="<?= e($tipe) ?>">

                <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                    <div>
                        <span class="badge bg-primary fs-6 me-2">Soal No. <?= $no_tampil ?></span>
                        <span class="badge bg-light text-dark border"><?= e($label_tipe[$tipe] ?? $tipe) ?></span>
                    </div>
                    <span class="text-muted small">Dari <?= count($soal_list) ?> Soal</span>
                </div>

                <div class="card-body p-4">
                    <?php if ($s['tipe_media'] === 'gambar' && $s['file_media']): ?>
                        <div class="mb-3">
                            <img src="../uploads/soal/<?= e($s['file_media']) ?>" class="img-fluid rounded border" style="max-height: 300px;" alt="Gambar Soal">
                        </div>
                    <?php elseif ($s['tipe_media'] === 'audio' && $s['file_media']): ?>
                        <div class="mb-3 p-2 bg-light rounded border">
                            <small class="d-block text-muted mb-1"><i class="bi bi-volume-up"></i> Putar Audio Soal:</small>
                            <audio controls src="../uploads/soal/<?= e($s['file_media']) ?>" class="w-100"></audio>
                        </div>
                    <?php endif; ?>

                    <div class="fs-5 mb-4 lh-base"><?= nl2br(e($s['pertanyaan'])) ?></div>

                    <!-- 1. PILIHAN GANDA TUNGGAL -->
                    <?php if ($tipe === 'pg'):
                        $keys = array_keys($opsi);
                        if ((int)$ujian['acak_opsi'] === 1) {
                            $keys = seeded_shuffle($keys, $peserta_id + $sid);
                        }
                        $jwb_pg = $saved['jawaban'] ?? '';
                        $label_tampil = ['A', 'B', 'C', 'D', 'E'];
                    ?>
                        <div class="d-flex flex-column gap-2">
                            <?php foreach ($keys as $k_idx => $huruf_asli): ?>
                                <label class="border rounded-3 p-3 d-flex align-items-start gap-3 opsi-box">
                                    <input class="form-check-input mt-1 input-jawaban" type="radio"
                                           name="pg_<?= $sid ?>"
                                           value="<?= e($huruf_asli) ?>"
                                           <?= $jwb_pg === $huruf_asli ? 'checked' : '' ?>>
                                    <div>
                                        <span class="fw-bold me-2"><?= $label_tampil[$k_idx] ?? $huruf_asli ?>.</span>
                                        <span><?= e($opsi[$huruf_asli]) ?></span>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                        </div>

                    <!-- 2. PILIHAN GANDA KOMPLEKS -->
                    <?php elseif ($tipe === 'pg_kompleks'):
                        $keys = array_keys($opsi);
                        if ((int)$ujian['acak_opsi'] === 1) {
                            $keys = seeded_shuffle($keys, $peserta_id + $sid);
                        }
                        $jwb_pgk = is_array($saved['jawaban'] ?? null) ? $saved['jawaban'] : [];
                        $label_tampil = ['A', 'B', 'C', 'D', 'E'];
                    ?>
                        <div class="alert alert-info py-2 small"><i class="bi bi-info-circle me-1"></i>Pilih lebih dari satu jawaban yang menurut Anda benar.</div>
                        <div class="d-flex flex-column gap-2">
                            <?php foreach ($keys as $k_idx => $huruf_asli): ?>
                                <label class="border rounded-3 p-3 d-flex align-items-start gap-3 opsi-box">
                                    <input class="form-check-input mt-1 input-jawaban" type="checkbox"
                                           name="pgk_<?= $sid ?>[]"
                                           value="<?= e($huruf_asli) ?>"
                                           <?= in_array($huruf_asli, $jwb_pgk, true) ? 'checked' : '' ?>>
                                    <div>
                                        <span class="fw-bold me-2"><?= $label_tampil[$k_idx] ?? $huruf_asli ?>.</span>
                                        <span><?= e($opsi[$huruf_asli]) ?></span>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                        </div>

                    <!-- 3. MENJODOHKAN -->
                    <?php elseif ($tipe === 'menjodohkan'):
                        $kiri_items  = $opsi['kiri'] ?? [];
                        $kanan_items = $opsi['kanan'] ?? [];
                        if ((int)$ujian['acak_opsi'] === 1) {
                            $kanan_items = seeded_shuffle($kanan_items, $peserta_id + $sid);
                        }
                        $saved_pasangan = $saved['pasangan'] ?? [];
                    ?>
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th width="50%">Pernyataan / Premis</th>
                                        <th width="50%">Pilih Pasangan Jawaban</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($kiri_items as $l_item):
                                        $l_id = $l_item['id'];
                                        $selected_r = $saved_pasangan[$l_id] ?? '';
                                    ?>
                                    <tr>
                                        <td class="fw-medium"><?= e($l_item['teks']) ?></td>
                                        <td>
                                            <select class="form-select input-jodoh" data-kiri-id="<?= e($l_id) ?>">
                                                <option value="">-- Pilih Pasangan --</option>
                                                <?php foreach ($kanan_items as $r_item): ?>
                                                    <option value="<?= e($r_item['id']) ?>" <?= $selected_r === $r_item['id'] ? 'selected' : '' ?>>
                                                        <?= e($r_item['teks']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                    <!-- 4. BENAR / SALAH MAJEMUK -->
                    <?php elseif ($tipe === 'benar_salah'):
                        $pernyataan = $opsi['pernyataan'] ?? [];
                        $saved_bs   = $saved['jawaban'] ?? [];
                    ?>
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Pernyataan</th>
                                        <th width="110" class="text-center">Benar</th>
                                        <th width="110" class="text-center">Salah</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pernyataan as $p):
                                        $pid = $p['id'];
                                        $val = $saved_bs[$pid] ?? '';
                                    ?>
                                    <tr>
                                        <td><?= e($p['teks']) ?></td>
                                        <td class="text-center">
                                            <input class="form-check-input input-bs" type="radio"
                                                   name="bs_<?= $sid ?>_<?= e($pid) ?>"
                                                   data-pid="<?= e($pid) ?>"
                                                   value="B" <?= $val === 'B' ? 'checked' : '' ?>>
                                        </td>
                                        <td class="text-center">
                                            <input class="form-check-input input-bs" type="radio"
                                                   name="bs_<?= $sid ?>_<?= e($pid) ?>"
                                                   data-pid="<?= e($pid) ?>"
                                                   value="S" <?= $val === 'S' ? 'checked' : '' ?>>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                    <!-- 5. ISIAN SINGKAT -->
                    <?php elseif ($tipe === 'isian'): ?>
                        <div class="col-md-8">
                            <label class="form-label fw-semibold">Ketik Jawaban Singkat Anda:</label>
                            <input type="text" class="form-control form-control-lg input-isian"
                                   value="<?= e($saved['jawaban'] ?? '') ?>"
                                   placeholder="Tulis jawaban singkat di sini...">
                        </div>

                    <!-- 6. ESSAY / URAIAN -->
                    <?php elseif ($tipe === 'essay'): ?>
                        <div>
                            <label class="form-label fw-semibold">Tuliskan Jawaban Uraian Anda:</label>
                            <textarea class="form-control input-essay" rows="6"
                                      placeholder="Ketik jawaban uraian secara lengkap dan jelas..."><?= e($saved['jawaban'] ?? '') ?></textarea>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Footer Navigasi Soal -->
                <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                    <button type="button" class="btn btn-outline-secondary" onclick="pindahSoal(<?= $idx - 1 ?>)" <?= $idx === 0 ? 'disabled' : '' ?>>
                        <i class="bi bi-arrow-left me-1"></i>Sebelumnya
                    </button>

                    <div class="form-check bg-warning-subtle border border-warning px-3 py-2 rounded">
                        <input class="form-check-input check-ragu" type="checkbox" id="ragu-<?= $sid ?>" <?= $is_ragu ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold text-warning-emphasis" for="ragu-<?= $sid ?>">
                            Ragu-ragu
                        </label>
                    </div>

                    <?php if ($idx < count($soal_list) - 1): ?>
                        <button type="button" class="btn btn-primary" onclick="pindahSoal(<?= $idx + 1 ?>)">
                            Berikutnya<i class="bi bi-arrow-right ms-1"></i>
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn btn-success fw-bold" onclick="konfirmasiSelesai()">
                            <i class="bi bi-check2-circle me-1"></i>Selesai Ujian
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Kolom Kanan: Navigasi Nomor Soal -->
        <div class="col-lg-3">
            <div class="card border-0 shadow-sm sticky-top" style="top: 70px;">
                <div class="card-header bg-white fw-bold">Navigasi Nomor Soal</div>
                <div class="card-body">
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <?php foreach ($soal_list as $idx => $s):
                            $sid = (int)$s['id'];
                            $has_jwb = !empty($jawaban_map[$sid]['data']);
                            $is_ragu = ($jawaban_map[$sid]['ragu'] ?? 0) === 1;
                            $btn_class = 'btn-outline-secondary';
                            if ($is_ragu) $btn_class = 'btn-warning text-dark';
                            elseif ($has_jwb) $btn_class = 'btn-success';
                        ?>
                            <button type="button"
                                    class="btn <?= $btn_class ?> nav-nomor-btn <?= $idx === 0 ? 'current' : '' ?>"
                                    id="nav-btn-<?= $idx ?>"
                                    onclick="pindahSoal(<?= $idx ?>)">
                                <?= $idx + 1 ?>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <div class="small text-muted border-top pt-2 mb-3">
                        <div><span class="badge bg-success me-1">&nbsp;</span> Sudah dijawab</div>
                        <div><span class="badge bg-warning me-1">&nbsp;</span> Ragu-ragu</div>
                        <div><span class="badge border text-dark me-1">&nbsp;</span> Belum dijawab</div>
                    </div>

                    <form id="formSelesaiUjian" method="POST" action="ujian_selesai.php">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="ujian_peserta_id" value="<?= $peserta_id ?>">
                        <button type="button" class="btn btn-danger w-100 fw-bold" onclick="konfirmasiSelesai()">
                            <i class="bi bi-send-check me-1"></i>Kumpulkan Jawaban
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
window.CBT_CONFIG = {
    pesertaId: <?= $peserta_id ?>,
    csrfToken: <?= json_encode(csrf_token()) ?>,
    sisaDetik: <?= (int)$sisa_detik ?>,
    totalSoal: <?= count($soal_list) ?>
};
</script>
<script src="../assets/js/cbt-exam.js"></script>
</body>
</html>
