<?php
require_once '../config/database.php';
require_once '../config/helpers.php';
require_once '../config/leger_helper.php';
require_role(['admin', 'guru']);

$where_guru = ($_SESSION['role'] === 'guru') ? "WHERE u.guru_id = " . (int)$_SESSION['user_id'] : "";
$ujian_list = $pdo->query("
    SELECT u.id, u.judul_ujian, u.jenis_ujian, u.tahun_ajaran, u.semester, m.nama_mapel, k.nama_kelas
    FROM ujian u
    JOIN mapel m ON u.mapel_id = m.id
    JOIN kelas k ON u.kelas_id = k.id
    {$where_guru}
    ORDER BY u.created_at DESC
")->fetchAll();

$ujian_id = (int)($_GET['ujian_id'] ?? ($ujian_list[0]['id'] ?? 0));
$data_leger = ($ujian_id > 0) ? get_data_leger_mapel($pdo, $ujian_id) : null;

$page_title = 'Leger Rincian Per Mata Pelajaran';
include '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-0">Leger Rincian Skor Per Mata Pelajaran</h4>
        <small class="text-muted">Menampilkan rincian skor tiap tipe soal, nilai akhir, ketuntasan KKM, dan peringkat kelas.</small>
    </div>
    <?php if ($data_leger): ?>
        <div class="d-flex gap-2">
            <a href="export_excel.php?tipe=mapel&ujian_id=<?= $ujian_id ?>" class="btn btn-success">
                <i class="bi bi-file-earmark-excel me-1"></i>Export Excel (.xlsx)
            </a>
            <a href="export_pdf.php?tipe=mapel&ujian_id=<?= $ujian_id ?>" target="_blank" class="btn btn-danger">
                <i class="bi bi-file-earmark-pdf me-1"></i>Export PDF Siap Cetak
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- Filter Paket Ujian -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-center">
            <div class="col-auto"><label class="fw-semibold small">Pilih Paket Ujian:</label></div>
            <div class="col-md-7">
                <select name="ujian_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php if (empty($ujian_list)): ?>
                        <option value="0">-- Belum ada paket ujian --</option>
                    <?php endif; ?>
                    <?php foreach ($ujian_list as $u): ?>
                        <option value="<?= $u['id'] ?>" <?= $ujian_id === (int)$u['id'] ? 'selected' : '' ?>>
                            [<?= e($u['jenis_ujian']) ?>] <?= e($u['nama_mapel']) ?> - <?= e($u['nama_kelas']) ?> | <?= e($u['judul_ujian']) ?> (<?= e($u['tahun_ajaran']) ?> - <?= e($u['semester']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>
</div>

<?php if ($data_leger):
    $u = $data_leger['ujian'];
    $stat = $data_leger['statistik'];
    $persen_tuntas = ($data_leger['jml_selesai'] > 0)
        ? round(($data_leger['jml_tuntas'] / $data_leger['jml_selesai']) * 100, 2)
        : 0;
?>
    <!-- Info Ringkas Ujian -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-3">
            <div class="row g-2 small">
                <div class="col-md-4">
                    <div>Mata Pelajaran: <strong><?= e($u['nama_mapel']) ?></strong></div>
                    <div>Kelas: <strong><?= e($u['nama_kelas']) ?></strong></div>
                </div>
                <div class="col-md-4">
                    <div>Guru Pengampu: <strong><?= e($u['nama_guru']) ?></strong></div>
                    <div>KKM: <span class="badge bg-dark"><?= format_nilai((float)$u['kkm']) ?></span></div>
                </div>
                <div class="col-md-4">
                    <div>Peserta Selesai: <strong><?= $data_leger['jml_selesai'] ?> / <?= $data_leger['total_siswa'] ?> Siswa</strong></div>
                    <div>Ketuntasan Klasikal: <strong class="text-success"><?= $data_leger['jml_tuntas'] ?> Siswa (<?= format_nilai($persen_tuntas) ?>%)</strong></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tabel Leger Rincian -->
    <div class="card border-0 shadow-sm">
        <div class="card-body table-responsive p-0">
            <table class="table table-bordered table-hover align-middle mb-0 small">
                <thead class="table-dark text-center">
                    <tr>
                        <th rowspan="2" width="40">No</th>
                        <th rowspan="2" width="110">NIS</th>
                        <th rowspan="2" class="text-start">Nama Peserta Didik</th>
                        <th rowspan="2" width="40">L/P</th>
                        <th colspan="6">Rincian Skor Per Tipe Soal (Skala 0–100)</th>
                        <th rowspan="2" width="85" class="bg-primary">Nilai Akhir</th>
                        <th rowspan="2" width="65">Predikat</th>
                        <th rowspan="2" width="95">Keterangan</th>
                        <th rowspan="2" width="65">Peringkat</th>
                    </tr>
                    <tr>
                        <th width="65">PG</th>
                        <th width="65">PG Komp</th>
                        <th width="65">Jodoh</th>
                        <th width="65">B / S</th>
                        <th width="65">Isian</th>
                        <th width="65">Essay</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($data_leger['rows'] as $idx => $r):
                        $is_remedial = ($r['sudah_selesai'] && $r['nilai_akhir'] < (float)$u['kkm']);
                    ?>
                    <tr class="<?= $is_remedial ? 'table-danger' : '' ?>">
                        <td class="text-center"><?= $idx + 1 ?></td>
                        <td class="text-center"><?= e($r['nis']) ?></td>
                        <td class="fw-semibold"><?= e($r['nama_lengkap']) ?></td>
                        <td class="text-center"><?= e($r['jenis_kelamin']) ?></td>
                        <?php if ($r['sudah_selesai']): ?>
                            <td class="text-end"><?= format_nilai((float)$r['skor_pg']) ?></td>
                            <td class="text-end"><?= format_nilai((float)$r['skor_pg_kompleks']) ?></td>
                            <td class="text-end"><?= format_nilai((float)$r['skor_menjodohkan']) ?></td>
                            <td class="text-end"><?= format_nilai((float)$r['skor_benar_salah']) ?></td>
                            <td class="text-end"><?= format_nilai((float)$r['skor_isian']) ?></td>
                            <td class="text-end">
                                <?= format_nilai((float)$r['skor_essay']) ?>
                                <?php if ($r['status_koreksi_essay'] === 'belum_dikoreksi'): ?>
                                    <i class="bi bi-exclamation-circle-fill text-warning" title="Essay belum dikoreksi"></i>
                                <?php endif; ?>
                            </td>
                            <td class="text-end fw-bold fs-6 <?= $is_remedial ? 'text-danger' : 'text-primary' ?>">
                                <?= format_nilai($r['nilai_akhir']) ?>
                            </td>
                            <td class="text-center fw-bold"><?= e($r['predikat']) ?></td>
                            <td class="text-center">
                                <span class="badge <?= $is_remedial ? 'bg-danger' : 'bg-success' ?>"><?= e($r['keterangan']) ?></span>
                            </td>
                            <td class="text-center fw-bold"><?= e((string)$r['peringkat']) ?></td>
                        <?php else: ?>
                            <td colspan="8" class="text-center text-muted fst-italic">Belum menyelesaikan ujian</td>
                            <td class="text-center"><span class="badge bg-secondary">Belum</span></td>
                            <td class="text-center">-</td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td colspan="4" class="text-end">JUMLAH SKOR</td>
                        <td class="text-end"><?= format_nilai($stat['skor_pg']['jumlah']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_pg_kompleks']['jumlah']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_menjodohkan']['jumlah']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_benar_salah']['jumlah']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_isian']['jumlah']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_essay']['jumlah']) ?></td>
                        <td class="text-end text-primary"><?= format_nilai($stat['nilai_akhir']['jumlah']) ?></td>
                        <td colspan="3"></td>
                    </tr>
                    <tr>
                        <td colspan="4" class="text-end">RATA-RATA KELAS</td>
                        <td class="text-end"><?= format_nilai($stat['skor_pg']['rata_rata']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_pg_kompleks']['rata_rata']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_menjodohkan']['rata_rata']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_benar_salah']['rata_rata']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_isian']['rata_rata']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_essay']['rata_rata']) ?></td>
                        <td class="text-end text-primary"><?= format_nilai($stat['nilai_akhir']['rata_rata']) ?></td>
                        <td colspan="3"></td>
                    </tr>
                    <tr>
                        <td colspan="4" class="text-end">NILAI TERTINGGI</td>
                        <td class="text-end"><?= format_nilai($stat['skor_pg']['tertinggi']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_pg_kompleks']['tertinggi']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_menjodohkan']['tertinggi']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_benar_salah']['tertinggi']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_isian']['tertinggi']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_essay']['tertinggi']) ?></td>
                        <td class="text-end text-success"><?= format_nilai($stat['nilai_akhir']['tertinggi']) ?></td>
                        <td colspan="3"></td>
                    </tr>
                    <tr>
                        <td colspan="4" class="text-end">NILAI TERENDAH</td>
                        <td class="text-end"><?= format_nilai($stat['skor_pg']['terendah']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_pg_kompleks']['terendah']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_menjodohkan']['terendah']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_benar_salah']['terendah']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_isian']['terendah']) ?></td>
                        <td class="text-end"><?= format_nilai($stat['skor_essay']['terendah']) ?></td>
                        <td class="text-end text-danger"><?= format_nilai($stat['nilai_akhir']['terendah']) ?></td>
                        <td colspan="3"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
<?php else: ?>
    <div class="card border-0 shadow-sm text-center py-5 text-muted">
        Silakan pilih paket ujian terlebih dahulu untuk menampilkan leger rincian nilai.
    </div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
