<?php
require_once '../config/database.php';
require_once '../config/helpers.php';
require_once '../config/leger_helper.php';
require_role(['admin', 'guru']);

$sekolah = $pdo->query("SELECT * FROM pengaturan_sekolah LIMIT 1")->fetch();
$kelas_list = $pdo->query("SELECT * FROM kelas ORDER BY tingkat ASC, nama_kelas ASC")->fetchAll();

// Daftar tahun ajaran unik dari tabel ujian + pengaturan aktif
$ta_rows = $pdo->query("SELECT DISTINCT tahun_ajaran FROM ujian ORDER BY tahun_ajaran DESC")->fetchAll(PDO::FETCH_COLUMN);
$ta_default = $sekolah['tahun_ajaran'] ?? '2026/2027';
if (!in_array($ta_default, $ta_rows, true)) {
    array_unshift($ta_rows, $ta_default);
}

$default_kelas_id = !empty($_SESSION['wali_kelas']) ? (int)$_SESSION['wali_kelas'] : (int)($kelas_list[0]['id'] ?? 0);

$kelas_id     = (int)($_GET['kelas_id'] ?? $default_kelas_id);
$jenis_ujian  = $_GET['jenis_ujian'] ?? 'PAS';
$tahun_ajaran = $_GET['tahun_ajaran'] ?? $ta_default;
$semester     = $_GET['semester'] ?? ($sekolah['semester'] ?? 'Ganjil');

$data_raport = ($kelas_id > 0)
    ? get_data_leger_raport($pdo, $kelas_id, $jenis_ujian, $tahun_ajaran, $semester)
    : null;

$query_export = http_build_query([
    'tipe'         => 'raport',
    'kelas_id'     => $kelas_id,
    'jenis_ujian'  => $jenis_ujian,
    'tahun_ajaran' => $tahun_ajaran,
    'semester'     => $semester,
]);

$page_title = 'Leger Gabungan Raport Kelas';
include '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-0">Leger Gabungan Lintas Mata Pelajaran (Raport)</h4>
        <small class="text-muted">Rekapitulasi nilai seluruh mata pelajaran dalam satu tabel kelas lengkap dengan jumlah, rata-rata, dan peringkat.</small>
    </div>
    <?php if ($data_raport): ?>
        <div class="d-flex gap-2">
            <a href="export_excel.php?<?= $query_export ?>" class="btn btn-success">
                <i class="bi bi-file-earmark-excel me-1"></i>Export Excel (.xlsx)
            </a>
            <a href="export_pdf.php?<?= $query_export ?>" target="_blank" class="btn btn-danger">
                <i class="bi bi-file-earmark-pdf me-1"></i>Export PDF Siap Cetak
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- Filter Leger Raport -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-3">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Kelas</label>
                <select name="kelas_id" class="form-select form-select-sm">
                    <?php foreach ($kelas_list as $k): ?>
                        <option value="<?= $k['id'] ?>" <?= $kelas_id === (int)$k['id'] ? 'selected' : '' ?>><?= e($k['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Jenis Asesmen</label>
                <select name="jenis_ujian" class="form-select form-select-sm">
                    <?php foreach (['PAS' => 'PAS (Akhir Semester)', 'PAT' => 'PAT (Akhir Tahun)', 'PTS' => 'PTS (Tengah Semester)', 'UH' => 'UH (Rata-rata Ulangan Harian)', 'TRYOUT' => 'Try Out'] as $kd => $lbl): ?>
                        <option value="<?= $kd ?>" <?= $jenis_ujian === $kd ? 'selected' : '' ?>><?= $lbl ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Tahun Ajaran</label>
                <select name="tahun_ajaran" class="form-select form-select-sm">
                    <?php foreach ($ta_rows as $ta): ?>
                        <option value="<?= e($ta) ?>" <?= $tahun_ajaran === $ta ? 'selected' : '' ?>><?= e($ta) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Semester</label>
                <select name="semester" class="form-select form-select-sm">
                    <option value="Ganjil" <?= $semester === 'Ganjil' ? 'selected' : '' ?>>Ganjil</option>
                    <option value="Genap" <?= $semester === 'Genap' ? 'selected' : '' ?>>Genap</option>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">
                    <i class="bi bi-filter me-1"></i>Tampilkan Leger
                </button>
            </div>
        </form>
    </div>
</div>

<?php if ($data_raport):
    $mapel_list = $data_raport['mapel_list'];
    $stat_mapel = $data_raport['stat_mapel'];
    $stat_total = $data_raport['stat_total'];
?>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2 d-flex flex-wrap justify-content-between align-items-center small">
            <div>
                Kelas: <strong><?= e($data_raport['kelas']['nama_kelas']) ?></strong> &bull;
                Wali Kelas: <strong><?= e($data_raport['wali_kelas']['nama_lengkap']) ?></strong> &bull;
                Periode: <strong><?= e($jenis_ujian) ?> — TA <?= e($tahun_ajaran) ?> (<?= e($semester) ?>)</strong>
            </div>
            <div class="text-danger">
                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Angka Merah</span> = Nilai di bawah KKM
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body table-responsive p-0">
            <table class="table table-bordered table-hover align-middle mb-0 small">
                <thead class="table-dark text-center">
                    <tr>
                        <th rowspan="2" width="40">No</th>
                        <th rowspan="2" width="100">NIS</th>
                        <th rowspan="2" class="text-start" style="min-width: 190px;">Nama Peserta Didik</th>
                        <th rowspan="2" width="40">L/P</th>
                        <th colspan="<?= max(1, count($mapel_list)) ?>">Nilai Mata Pelajaran</th>
                        <th rowspan="2" width="85" class="bg-primary">Jumlah Nilai</th>
                        <th rowspan="2" width="75" class="bg-info text-dark">Rata-Rata</th>
                        <th rowspan="2" width="70">Peringkat</th>
                    </tr>
                    <tr>
                        <?php foreach ($mapel_list as $m): ?>
                            <th width="65" title="<?= e($m['nama_mapel']) ?> (KKM: <?= e($m['kkm']) ?>)">
                                <?= e($m['kode_mapel']) ?><br>
                                <span class="fw-normal text-white-50" style="font-size: 0.68rem;">KKM <?= (int)$m['kkm'] ?></span>
                            </th>
                        <?php endforeach; ?>
                        <?php if (empty($mapel_list)): ?>
                            <th>Belum ada mapel</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($data_raport['rows'] as $idx => $r): ?>
                    <tr>
                        <td class="text-center"><?= $idx + 1 ?></td>
                        <td class="text-center"><?= e($r['nis']) ?></td>
                        <td class="fw-semibold"><?= e($r['nama_lengkap']) ?></td>
                        <td class="text-center"><?= e($r['jenis_kelamin']) ?></td>

                        <?php foreach ($mapel_list as $m):
                            $mid = (int)$m['id'];
                            $val = $r['nilai_mapel'][$mid];
                            $bawah_kkm = ($val !== null && $val < (float)$m['kkm']);
                        ?>
                            <td class="text-end <?= $bawah_kkm ? 'bg-danger-subtle text-danger fw-bold' : '' ?>">
                                <?= $val !== null ? format_nilai($val) : '-' ?>
                            </td>
                        <?php endforeach; ?>
                        <?php if (empty($mapel_list)): ?>
                            <td class="text-center">-</td>
                        <?php endif; ?>

                        <td class="text-end fw-bold bg-light"><?= $r['ada_nilai'] ? format_nilai($r['jumlah_nilai']) : '-' ?></td>
                        <td class="text-end fw-bold text-primary"><?= $r['ada_nilai'] ? format_nilai($r['rata_rata']) : '-' ?></td>
                        <td class="text-center fw-bold"><?= e((string)$r['peringkat']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td colspan="4" class="text-end">JUMLAH NILAI</td>
                        <?php foreach ($mapel_list as $m): ?>
                            <td class="text-end"><?= format_nilai($stat_mapel[(int)$m['id']]['jumlah']) ?></td>
                        <?php endforeach; ?>
                        <td class="text-end"><?= format_nilai($stat_total['jumlah_sum']) ?></td>
                        <td class="text-end"><?= format_nilai($stat_total['rata_sum']) ?></td>
                        <td></td>
                    </tr>
                    <tr>
                        <td colspan="4" class="text-end">RATA-RATA KELAS</td>
                        <?php foreach ($mapel_list as $m): ?>
                            <td class="text-end"><?= format_nilai($stat_mapel[(int)$m['id']]['rata_rata']) ?></td>
                        <?php endforeach; ?>
                        <td class="text-end text-primary"><?= format_nilai($stat_total['jumlah_avg']) ?></td>
                        <td class="text-end text-primary"><?= format_nilai($stat_total['rata_avg']) ?></td>
                        <td></td>
                    </tr>
                    <tr>
                        <td colspan="4" class="text-end">NILAI TERTINGGI</td>
                        <?php foreach ($mapel_list as $m): ?>
                            <td class="text-end text-success"><?= format_nilai($stat_mapel[(int)$m['id']]['tertinggi']) ?></td>
                        <?php endforeach; ?>
                        <td class="text-end text-success"><?= format_nilai($stat_total['jumlah_max']) ?></td>
                        <td class="text-end text-success"><?= format_nilai($stat_total['rata_max']) ?></td>
                        <td></td>
                    </tr>
                    <tr>
                        <td colspan="4" class="text-end">NILAI TERENDAH</td>
                        <?php foreach ($mapel_list as $m): ?>
                            <td class="text-end text-danger"><?= format_nilai($stat_mapel[(int)$m['id']]['terendah']) ?></td>
                        <?php endforeach; ?>
                        <td class="text-end text-danger"><?= format_nilai($stat_total['jumlah_min']) ?></td>
                        <td class="text-end text-danger"><?= format_nilai($stat_total['rata_min']) ?></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
