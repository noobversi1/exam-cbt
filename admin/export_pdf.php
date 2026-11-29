<?php
require_once '../config/database.php';
require_once '../config/helpers.php';
require_once '../config/leger_helper.php';
require_role(['admin', 'guru']);

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!file_exists($autoload)) {
    die('Library vendor belum terpasang. Jalankan perintah "composer install" di folder root aplikasi.');
}
require_once $autoload;

use Dompdf\Dompdf;
use Dompdf\Options;

$sekolah = $pdo->query("SELECT * FROM pengaturan_sekolah LIMIT 1")->fetch();
$tipe = $_GET['tipe'] ?? 'mapel';

// Konversi logo sekolah ke Base64 agar dirender mulus oleh Dompdf
$logo_html = '';
if (!empty($sekolah['logo_path'])) {
    $full_logo = __DIR__ . '/../uploads/kop/' . $sekolah['logo_path'];
    if (file_exists($full_logo)) {
        $mime = mime_content_type($full_logo) ?: 'image/png';
        $b64  = base64_encode(file_get_contents($full_logo));
        $logo_html = '<img src="data:' . $mime . ';base64,' . $b64 . '" style="height: 62px; width: auto;">';
    }
}

$bulan_id = [
    1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];
$tanggal_cetak = ($sekolah['kota'] ?? 'Kota') . ', ' . date('d') . ' ' . $bulan_id[(int)date('n')] . ' ' . date('Y');

ob_start();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 14mm 12mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 9pt; color: #111; }
        .kop-table { width: 100%; border-bottom: 3px double #000; padding-bottom: 6px; margin-bottom: 10px; }
        .kop-title { font-size: 13pt; font-weight: bold; margin: 0; }
        .kop-sub { font-size: 9pt; margin: 2px 0 0 0; color: #333; }
        .doc-title { text-align: center; font-size: 11pt; font-weight: bold; margin: 6px 0 2px 0; text-transform: uppercase; }
        .doc-meta { text-align: center; font-size: 9pt; margin-bottom: 10px; }
        table.leger { width: 100%; border-collapse: collapse; font-size: 8pt; }
        table.leger th, table.leger td { border: 1px solid #333; padding: 4px 5px; }
        table.leger thead th { background-color: #1e293b; color: #ffffff; text-align: center; font-weight: bold; }
        table.leger tfoot td { background-color: #f1f5f9; font-weight: bold; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .remedial { background-color: #fee2e2; color: #b91c1c; font-weight: bold; }
        .ttd-table { width: 100%; margin-top: 18px; page-break-inside: avoid; font-size: 9pt; }
    </style>
</head>
<body>

<table class="kop-table">
    <tr>
        <?php if ($logo_html): ?>
            <td width="75" class="text-center"><?= $logo_html ?></td>
        <?php endif; ?>
        <td class="text-center">
            <div class="kop-title"><?= e(strtoupper($sekolah['nama_sekolah'] ?? 'SEKOLAH')) ?></div>
            <div class="kop-sub"><?= e($sekolah['alamat'] ?? '') ?> <?= !empty($sekolah['npsn']) ? '| NPSN: ' . e($sekolah['npsn']) : '' ?></div>
        </td>
        <?php if ($logo_html): ?>
            <td width="75"></td>
        <?php endif; ?>
    </tr>
</table>

<?php if ($tipe === 'mapel'):
    $ujian_id = (int)($_GET['ujian_id'] ?? 0);
    $data = get_data_leger_mapel($pdo, $ujian_id);
    if (!$data) {
        die('Data ujian tidak ditemukan.');
    }
    $u = $data['ujian'];
    $stat = $data['statistik'];
    $kkm = (float)$u['kkm'];
    $filename_pdf = 'Leger_Mapel_' . preg_replace('/[^A-Za-z0-9_]/', '_', $u['nama_mapel'] . '_' . $u['nama_kelas']) . '.pdf';
?>
    <div class="doc-title">LEGER HASIL UJIAN BERBASIS KOMPUTER (CBT) - PER MATA PELAJARAN</div>
    <div class="doc-meta">
        Mata Pelajaran: <strong><?= e($u['nama_mapel']) ?></strong> &bull;
        Kelas: <strong><?= e($u['nama_kelas']) ?></strong> &bull;
        Asesmen: <strong><?= e($u['jenis_ujian']) ?></strong> &bull;
        TA <?= e($u['tahun_ajaran']) ?> (<?= e($u['semester']) ?>) &bull;
        KKM: <strong><?= format_nilai($kkm) ?></strong>
    </div>

    <table class="leger">
        <thead>
            <tr>
                <th rowspan="2" width="24">No</th>
                <th rowspan="2" width="65">NIS</th>
                <th rowspan="2" class="text-left">Nama Peserta Didik</th>
                <th rowspan="2" width="24">L/P</th>
                <th colspan="6">Rincian Skor Tipe Soal</th>
                <th rowspan="2" width="52">Nilai Akhir</th>
                <th rowspan="2" width="42">Predikat</th>
                <th rowspan="2" width="58">Ket.</th>
                <th rowspan="2" width="42">Rank</th>
            </tr>
            <tr>
                <th width="42">PG</th>
                <th width="42">PG Komp</th>
                <th width="42">Jodoh</th>
                <th width="42">B/S</th>
                <th width="42">Isian</th>
                <th width="42">Essay</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($data['rows'] as $idx => $r):
                $is_rem = ($r['sudah_selesai'] && $r['nilai_akhir'] < $kkm);
            ?>
            <tr>
                <td class="text-center"><?= $idx + 1 ?></td>
                <td class="text-center"><?= e($r['nis']) ?></td>
                <td><?= e($r['nama_lengkap']) ?></td>
                <td class="text-center"><?= e($r['jenis_kelamin']) ?></td>
                <?php if ($r['sudah_selesai']): ?>
                    <td class="text-right"><?= format_nilai((float)$r['skor_pg']) ?></td>
                    <td class="text-right"><?= format_nilai((float)$r['skor_pg_kompleks']) ?></td>
                    <td class="text-right"><?= format_nilai((float)$r['skor_menjodohkan']) ?></td>
                    <td class="text-right"><?= format_nilai((float)$r['skor_benar_salah']) ?></td>
                    <td class="text-right"><?= format_nilai((float)$r['skor_isian']) ?></td>
                    <td class="text-right"><?= format_nilai((float)$r['skor_essay']) ?></td>
                    <td class="text-right <?= $is_rem ? 'remedial' : '' ?>"><strong><?= format_nilai($r['nilai_akhir']) ?></strong></td>
                    <td class="text-center"><?= e($r['predikat']) ?></td>
                    <td class="text-center <?= $is_rem ? 'remedial' : '' ?>"><?= e($r['keterangan']) ?></td>
                    <td class="text-center"><strong><?= e((string)$r['peringkat']) ?></strong></td>
                <?php else: ?>
                    <td colspan="9" class="text-center" style="color:#666;">Belum Mengerjakan</td>
                    <td class="text-center">-</td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" class="text-right">JUMLAH SKOR</td>
                <td class="text-right"><?= format_nilai($stat['skor_pg']['jumlah']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_pg_kompleks']['jumlah']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_menjodohkan']['jumlah']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_benar_salah']['jumlah']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_isian']['jumlah']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_essay']['jumlah']) ?></td>
                <td class="text-right"><?= format_nilai($stat['nilai_akhir']['jumlah']) ?></td>
                <td colspan="3"></td>
            </tr>
            <tr>
                <td colspan="4" class="text-right">RATA-RATA KELAS</td>
                <td class="text-right"><?= format_nilai($stat['skor_pg']['rata_rata']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_pg_kompleks']['rata_rata']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_menjodohkan']['rata_rata']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_benar_salah']['rata_rata']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_isian']['rata_rata']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_essay']['rata_rata']) ?></td>
                <td class="text-right"><?= format_nilai($stat['nilai_akhir']['rata_rata']) ?></td>
                <td colspan="3"></td>
            </tr>
            <tr>
                <td colspan="4" class="text-right">NILAI TERTINGGI</td>
                <td class="text-right"><?= format_nilai($stat['skor_pg']['tertinggi']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_pg_kompleks']['tertinggi']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_menjodohkan']['tertinggi']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_benar_salah']['tertinggi']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_isian']['tertinggi']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_essay']['tertinggi']) ?></td>
                <td class="text-right"><?= format_nilai($stat['nilai_akhir']['tertinggi']) ?></td>
                <td colspan="3"></td>
            </tr>
            <tr>
                <td colspan="4" class="text-right">NILAI TERENDAH</td>
                <td class="text-right"><?= format_nilai($stat['skor_pg']['terendah']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_pg_kompleks']['terendah']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_menjodohkan']['terendah']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_benar_salah']['terendah']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_isian']['terendah']) ?></td>
                <td class="text-right"><?= format_nilai($stat['skor_essay']['terendah']) ?></td>
                <td class="text-right"><?= format_nilai($stat['nilai_akhir']['terendah']) ?></td>
                <td colspan="3"></td>
            </tr>
        </tfoot>
    </table>

    <table class="ttd-table">
        <tr>
            <td width="10%"></td>
            <td width="40%">
                Mengetahui,<br>Kepala Sekolah<br><br><br><br>
                <strong><u><?= e($sekolah['nama_kepsek'] ?? '...........................') ?></u></strong><br>
                NIP. <?= e($sekolah['nip_kepsek'] ?? '-') ?>
            </td>
            <td width="15%"></td>
            <td width="35%">
                <?= e($tanggal_cetak) ?><br>Guru Mata Pelajaran<br><br><br><br>
                <strong><u><?= e($u['nama_guru']) ?></u></strong><br>
                NIP. <?= e($u['nip_guru'] ?? '-') ?>
            </td>
        </tr>
    </table>

<?php else:
    // PDF LEGER RAPORT GABUNGAN LINTAS MAPEL
    $kelas_id     = (int)($_GET['kelas_id'] ?? 0);
    $jenis_ujian  = $_GET['jenis_ujian'] ?? 'PAS';
    $tahun_ajaran = $_GET['tahun_ajaran'] ?? ($sekolah['tahun_ajaran'] ?? '2026/2027');
    $semester     = $_GET['semester'] ?? ($sekolah['semester'] ?? 'Ganjil');

    $data = get_data_leger_raport($pdo, $kelas_id, $jenis_ujian, $tahun_ajaran, $semester);
    if (!$data) {
        die('Data kelas tidak ditemukan.');
    }
    $mapel_list = $data['mapel_list'];
    $stat_mapel = $data['stat_mapel'];
    $stat_total = $data['stat_total'];
    $filename_pdf = 'Leger_Raport_' . preg_replace('/[^A-Za-z0-9_]/', '_', $data['kelas']['nama_kelas'] . '_' . $jenis_ujian) . '.pdf';
?>
    <div class="doc-title">LEGER REKAPITULASI NILAI RAPORT (<?= e($jenis_ujian) ?>)</div>
    <div class="doc-meta">
        Kelas: <strong><?= e($data['kelas']['nama_kelas']) ?></strong> &bull;
        Tahun Ajaran: <strong><?= e($tahun_ajaran) ?></strong> &bull;
        Semester: <strong><?= e($semester) ?></strong> &bull;
        Wali Kelas: <strong><?= e($data['wali_kelas']['nama_lengkap']) ?></strong>
    </div>

    <table class="leger">
        <thead>
            <tr>
                <th rowspan="2" width="22">No</th>
                <th rowspan="2" width="60">NIS</th>
                <th rowspan="2" class="text-left">Nama Peserta Didik</th>
                <th rowspan="2" width="22">L/P</th>
                <th colspan="<?= max(1, count($mapel_list)) ?>">Nilai Mata Pelajaran</th>
                <th rowspan="2" width="48">Jumlah</th>
                <th rowspan="2" width="44">Rata2</th>
                <th rowspan="2" width="34">Rank</th>
            </tr>
            <tr>
                <?php foreach ($mapel_list as $m): ?>
                    <th><?= e($m['kode_mapel']) ?><br><span style="font-weight:normal; font-size:6.5pt;">(<?= (int)$m['kkm'] ?>)</span></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($data['rows'] as $idx => $r): ?>
            <tr>
                <td class="text-center"><?= $idx + 1 ?></td>
                <td class="text-center"><?= e($r['nis']) ?></td>
                <td><?= e($r['nama_lengkap']) ?></td>
                <td class="text-center"><?= e($r['jenis_kelamin']) ?></td>
                <?php foreach ($mapel_list as $m):
                    $mid = (int)$m['id'];
                    $val = $r['nilai_mapel'][$mid];
                    $rem = ($val !== null && $val < (float)$m['kkm']);
                ?>
                    <td class="text-right <?= $rem ? 'remedial' : '' ?>">
                        <?= $val !== null ? format_nilai($val) : '-' ?>
                    </td>
                <?php endforeach; ?>
                <td class="text-right"><strong><?= $r['ada_nilai'] ? format_nilai($r['jumlah_nilai']) : '-' ?></strong></td>
                <td class="text-right"><strong><?= $r['ada_nilai'] ? format_nilai($r['rata_rata']) : '-' ?></strong></td>
                <td class="text-center"><strong><?= e((string)$r['peringkat']) ?></strong></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" class="text-right">JUMLAH NILAI</td>
                <?php foreach ($mapel_list as $m): ?>
                    <td class="text-right"><?= format_nilai($stat_mapel[(int)$m['id']]['jumlah']) ?></td>
                <?php endforeach; ?>
                <td class="text-right"><?= format_nilai($stat_total['jumlah_sum']) ?></td>
                <td class="text-right"><?= format_nilai($stat_total['rata_sum']) ?></td>
                <td></td>
            </tr>
            <tr>
                <td colspan="4" class="text-right">RATA-RATA KELAS</td>
                <?php foreach ($mapel_list as $m): ?>
                    <td class="text-right"><?= format_nilai($stat_mapel[(int)$m['id']]['rata_rata']) ?></td>
                <?php endforeach; ?>
                <td class="text-right"><?= format_nilai($stat_total['jumlah_avg']) ?></td>
                <td class="text-right"><?= format_nilai($stat_total['rata_avg']) ?></td>
                <td></td>
            </tr>
            <tr>
                <td colspan="4" class="text-right">NILAI TERTINGGI</td>
                <?php foreach ($mapel_list as $m): ?>
                    <td class="text-right"><?= format_nilai($stat_mapel[(int)$m['id']]['tertinggi']) ?></td>
                <?php endforeach; ?>
                <td class="text-right"><?= format_nilai($stat_total['jumlah_max']) ?></td>
                <td class="text-right"><?= format_nilai($stat_total['rata_max']) ?></td>
                <td></td>
            </tr>
            <tr>
                <td colspan="4" class="text-right">NILAI TERENDAH</td>
                <?php foreach ($mapel_list as $m): ?>
                    <td class="text-right"><?= format_nilai($stat_mapel[(int)$m['id']]['terendah']) ?></td>
                <?php endforeach; ?>
                <td class="text-right"><?= format_nilai($stat_total['jumlah_min']) ?></td>
                <td class="text-right"><?= format_nilai($stat_total['rata_min']) ?></td>
                <td></td>
            </tr>
        </tfoot>
    </table>

    <table class="ttd-table">
        <tr>
            <td width="10%"></td>
            <td width="40%">
                Mengetahui,<br>Kepala Sekolah<br><br><br><br>
                <strong><u><?= e($sekolah['nama_kepsek'] ?? '...........................') ?></u></strong><br>
                NIP. <?= e($sekolah['nip_kepsek'] ?? '-') ?>
            </td>
            <td width="15%"></td>
            <td width="35%">
                <?= e($tanggal_cetak) ?><br>Wali Kelas <?= e($data['kelas']['nama_kelas']) ?><br><br><br><br>
                <strong><u><?= e($data['wali_kelas']['nama_lengkap']) ?></u></strong><br>
                NIP. <?= e($data['wali_kelas']['nip'] ?? '-') ?>
            </td>
        </tr>
    </table>
<?php endif; ?>

</body>
</html>
<?php
$html = ob_get_clean();

$options = new Options();
$options->set('isHtml5ParserEnabled', true);
$options->set('defaultFont', 'Arial');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'landscape');
$dompdf->render();

$dompdf->stream($filename_pdf, ['Attachment' => false]);
exit;
