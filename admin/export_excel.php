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

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

$sekolah = $pdo->query("SELECT * FROM pengaturan_sekolah LIMIT 1")->fetch();
$tipe = $_GET['tipe'] ?? 'mapel';

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();

$styleHeaderTabel = [
    'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
    'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]]
];

$styleBodyBorder = [
    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '475569']]],
    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER]
];

$styleFooter = [
    'font'    => ['bold' => true, 'size' => 10],
    'fill'    => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]]
];

if ($tipe === 'mapel') {
    $ujian_id = (int)($_GET['ujian_id'] ?? 0);
    $data = get_data_leger_mapel($pdo, $ujian_id);
    if (!$data) {
        die('Data ujian tidak ditemukan.');
    }

    $u = $data['ujian'];
    $sheet->setTitle('Leger Per Mapel');
    $lastCol = 'N'; // Kolom A s/d N (14 kolom)

    // Kop Sekolah
    $sheet->mergeCells("A1:{$lastCol}1")->setCellValue('A1', strtoupper($sekolah['nama_sekolah'] ?? 'SEKOLAH'));
    $sheet->mergeCells("A2:{$lastCol}2")->setCellValue('A2', 'LEGER NILAI UJIAN BERBASIS KOMPUTER (CBT) - RINCIAN PER MATA PELAJARAN');
    $sheet->mergeCells("A3:{$lastCol}3")->setCellValue('A3', "Mata Pelajaran: {$u['nama_mapel']} | Kelas: {$u['nama_kelas']} | Jenis: {$u['jenis_ujian']} | TA {$u['tahun_ajaran']} ({$u['semester']}) | KKM: {$u['kkm']}");

    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
    $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(11);
    $sheet->getStyle('A3')->getFont()->setSize(10);
    $sheet->getStyle("A1:{$lastCol}3")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    // Header Tabel (Baris 5-6)
    $headers = [
        'A5' => 'No', 'B5' => 'NIS', 'C5' => 'Nama Peserta Didik', 'D5' => 'L/P',
        'E5' => 'Skor PG', 'F5' => 'PG Kompleks', 'G5' => 'Menjodohkan',
        'H5' => 'Benar/Salah', 'I5' => 'Isian', 'J5' => 'Essay',
        'K5' => 'Nilai Akhir', 'L5' => 'Predikat', 'M5' => 'Keterangan', 'N5' => 'Peringkat'
    ];
    foreach ($headers as $cell => $text) {
        $sheet->setCellValue($cell, $text);
    }
    $sheet->getStyle("A5:{$lastCol}5")->applyFromArray($styleHeaderTabel);
    $sheet->getRowDimension(5)->setRowHeight(28);

    $startRow = 6;
    $curRow = $startRow;
    $kkm = (float)$u['kkm'];

    foreach ($data['rows'] as $idx => $r) {
        $sheet->setCellValue("A{$curRow}", $idx + 1);
        $sheet->setCellValue("B{$curRow}", $r['nis']);
        $sheet->setCellValue("C{$curRow}", $r['nama_lengkap']);
        $sheet->setCellValue("D{$curRow}", $r['jenis_kelamin']);

        if ($r['sudah_selesai']) {
            $sheet->setCellValue("E{$curRow}", (float)$r['skor_pg']);
            $sheet->setCellValue("F{$curRow}", (float)$r['skor_pg_kompleks']);
            $sheet->setCellValue("G{$curRow}", (float)$r['skor_menjodohkan']);
            $sheet->setCellValue("H{$curRow}", (float)$r['skor_benar_salah']);
            $sheet->setCellValue("I{$curRow}", (float)$r['skor_isian']);
            $sheet->setCellValue("J{$curRow}", (float)$r['skor_essay']);
            $sheet->setCellValue("K{$curRow}", (float)$r['nilai_akhir']);
            $sheet->setCellValue("L{$curRow}", $r['predikat']);
            $sheet->setCellValue("M{$curRow}", "=IF(K{$curRow}>={$kkm},\"Tuntas\",\"Remedial\")");
            $endDataRowTmp = $startRow + count($data['rows']) - 1;
            $sheet->setCellValue("N{$curRow}", "=RANK(K{$curRow},\$K\${$startRow}:\$K\${$endDataRowTmp})");

            if ($r['nilai_akhir'] < $kkm) {
                $sheet->getStyle("K{$curRow}:M{$curRow}")->getFont()->getColor()->setRGB('DC2626');
                $sheet->getStyle("K{$curRow}:M{$curRow}")->getFont()->setBold(true);
            }
        } else {
            $sheet->mergeCells("E{$curRow}:M{$curRow}")->setCellValue("E{$curRow}", 'Belum Mengerjakan');
            $sheet->setCellValue("N{$curRow}", '-');
        }
        $curRow++;
    }

    $endRow = max($startRow, $curRow - 1);
    $sheet->getStyle("A{$startRow}:{$lastCol}{$endRow}")->applyFromArray($styleBodyBorder);
    $sheet->getStyle("E{$startRow}:K{$endRow}")->getNumberFormat()->setFormatCode('0.00');
    $sheet->getStyle("A{$startRow}:B{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("D{$startRow}:D{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("L{$startRow}:N{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    // Baris Ringkasan Statistik (Rumus Excel Aktif)
    $summaryDefs = [
        ['JUMLAH SKOR', 'SUM'],
        ['RATA-RATA KELAS', 'AVERAGE'],
        ['NILAI TERTINGGI', 'MAX'],
        ['NILAI TERENDAH', 'MIN'],
    ];

    foreach ($summaryDefs as [$label, $func]) {
        $sheet->mergeCells("A{$curRow}:D{$curRow}")->setCellValue("A{$curRow}", $label);
        $sheet->getStyle("A{$curRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        foreach (['E', 'F', 'G', 'H', 'I', 'J', 'K'] as $col) {
            $sheet->setCellValue("{$col}{$curRow}", "={$func}({$col}{$startRow}:{$col}{$endRow})");
        }
        $sheet->getStyle("A{$curRow}:{$lastCol}{$curRow}")->applyFromArray($styleFooter);
        $sheet->getStyle("E{$curRow}:K{$curRow}")->getNumberFormat()->setFormatCode('0.00');
        $curRow++;
    }

    // Blok Tanda Tangan
    $ttdRow = $curRow + 2;
    $tanggal = ($sekolah['kota'] ?? 'Kota') . ', ' . date('d F Y');
    $sheet->setCellValue("B{$ttdRow}", 'Mengetahui,');
    $sheet->setCellValue("B" . ($ttdRow + 1), 'Kepala Sekolah');
    $sheet->setCellValue("B" . ($ttdRow + 5), $sekolah['nama_kepsek'] ?? '...........................');
    $sheet->setCellValue("B" . ($ttdRow + 6), 'NIP. ' . ($sekolah['nip_kepsek'] ?? '-'));

    $sheet->setCellValue("K{$ttdRow}", $tanggal);
    $sheet->setCellValue("K" . ($ttdRow + 1), 'Guru Mata Pelajaran');
    $sheet->setCellValue("K" . ($ttdRow + 5), $u['nama_guru']);
    $sheet->setCellValue("K" . ($ttdRow + 6), 'NIP. ' . ($u['nip_guru'] ?? '-'));

    foreach (range('A', $lastCol) as $colID) {
        $sheet->getColumnDimension($colID)->setAutoSize(true);
    }
    $sheet->getColumnDimension('C')->setWidth(30);

    $filename = 'Leger_Mapel_' . preg_replace('/[^A-Za-z0-9_]/', '_', $u['nama_mapel'] . '_' . $u['nama_kelas']) . '.xlsx';

} else {
    // EXPORT LEGER RAPORT GABUNGAN LINTAS MAPEL
    $kelas_id     = (int)($_GET['kelas_id'] ?? 0);
    $jenis_ujian  = $_GET['jenis_ujian'] ?? 'PAS';
    $tahun_ajaran = $_GET['tahun_ajaran'] ?? ($sekolah['tahun_ajaran'] ?? '2026/2027');
    $semester     = $_GET['semester'] ?? ($sekolah['semester'] ?? 'Ganjil');

    $data = get_data_leger_raport($pdo, $kelas_id, $jenis_ujian, $tahun_ajaran, $semester);
    if (!$data) {
        die('Data kelas tidak ditemukan.');
    }

    $sheet->setTitle('Leger Raport Gabungan');
    $mapel_list = $data['mapel_list'];
    $jml_mapel  = count($mapel_list);

    // Kolom: A=No, B=NIS, C=Nama, D=L/P, E..(4+jml_mapel)=Mapel, berikutnya Jumlah, Rata-rata, Peringkat
    $firstMapelIdx = 5; // E
    $lastMapelIdx  = 4 + max(1, $jml_mapel);
    $colJumlahIdx  = $lastMapelIdx + 1;
    $colRataIdx    = $lastMapelIdx + 2;
    $colRankIdx    = $lastMapelIdx + 3;

    $firstMapelCol = Coordinate::stringFromColumnIndex($firstMapelIdx);
    $lastMapelCol  = Coordinate::stringFromColumnIndex($lastMapelIdx);
    $colJumlah     = Coordinate::stringFromColumnIndex($colJumlahIdx);
    $colRata       = Coordinate::stringFromColumnIndex($colRataIdx);
    $colRank       = Coordinate::stringFromColumnIndex($colRankIdx);

    // Kop Sekolah
    $sheet->mergeCells("A1:{$colRank}1")->setCellValue('A1', strtoupper($sekolah['nama_sekolah'] ?? 'SEKOLAH'));
    $sheet->mergeCells("A2:{$colRank}2")->setCellValue('A2', "LEGER REKAPITULASI NILAI RAPORT ({$jenis_ujian}) - KELAS {$data['kelas']['nama_kelas']}");
    $sheet->mergeCells("A3:{$colRank}3")->setCellValue('A3', "Tahun Ajaran: {$tahun_ajaran} | Semester: {$semester} | Wali Kelas: {$data['wali_kelas']['nama_lengkap']}");

    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
    $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(11);
    $sheet->getStyle("A1:{$colRank}3")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    // Header Tabel (Baris 5)
    $sheet->setCellValue('A5', 'No');
    $sheet->setCellValue('B5', 'NIS');
    $sheet->setCellValue('C5', 'Nama Peserta Didik');
    $sheet->setCellValue('D5', 'L/P');

    foreach ($mapel_list as $m_idx => $m) {
        $cLetter = Coordinate::stringFromColumnIndex($firstMapelIdx + $m_idx);
        $sheet->setCellValue("{$cLetter}5", $m['kode_mapel'] . "\n(KKM " . (int)$m['kkm'] . ")");
    }
    $sheet->setCellValue("{$colJumlah}5", 'Jumlah Nilai');
    $sheet->setCellValue("{$colRata}5", 'Rata-Rata');
    $sheet->setCellValue("{$colRank}5", 'Peringkat');

    $sheet->getStyle("A5:{$colRank}5")->applyFromArray($styleHeaderTabel);
    $sheet->getRowDimension(5)->setRowHeight(32);

    $startRow = 6;
    $curRow = $startRow;
    $totalSiswa = count($data['rows']);
    $endDataRowTmp = $startRow + max(0, $totalSiswa - 1);

    foreach ($data['rows'] as $idx => $r) {
        $sheet->setCellValue("A{$curRow}", $idx + 1);
        $sheet->setCellValue("B{$curRow}", $r['nis']);
        $sheet->setCellValue("C{$curRow}", $r['nama_lengkap']);
        $sheet->setCellValue("D{$curRow}", $r['jenis_kelamin']);

        foreach ($mapel_list as $m_idx => $m) {
            $mid = (int)$m['id'];
            $cLetter = Coordinate::stringFromColumnIndex($firstMapelIdx + $m_idx);
            $val = $r['nilai_mapel'][$mid];
            if ($val !== null) {
                $sheet->setCellValue("{$cLetter}{$curRow}", (float)$val);
                if ($val < (float)$m['kkm']) {
                    $sheet->getStyle("{$cLetter}{$curRow}")->getFont()->getColor()->setRGB('DC2626');
                    $sheet->getStyle("{$cLetter}{$curRow}")->getFont()->setBold(true);
                }
            } else {
                $sheet->setCellValue("{$cLetter}{$curRow}", '');
            }
        }

        $sheet->setCellValue("{$colJumlah}{$curRow}", "=SUM({$firstMapelCol}{$curRow}:{$lastMapelCol}{$curRow})");
        $sheet->setCellValue("{$colRata}{$curRow}", "=IFERROR(AVERAGE({$firstMapelCol}{$curRow}:{$lastMapelCol}{$curRow}),0)");
        $sheet->setCellValue("{$colRank}{$curRow}", "=IF({$colJumlah}{$curRow}>0,RANK({$colJumlah}{$curRow},\${$colJumlah}\${$startRow}:\${$colJumlah}\${$endDataRowTmp}),\"-\")");
        $curRow++;
    }

    $endRow = max($startRow, $curRow - 1);
    $sheet->getStyle("A{$startRow}:{$colRank}{$endRow}")->applyFromArray($styleBodyBorder);
    $sheet->getStyle("{$firstMapelCol}{$startRow}:{$colRata}{$endRow}")->getNumberFormat()->setFormatCode('0.00');
    $sheet->getStyle("A{$startRow}:B{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("D{$startRow}:D{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("{$colRank}{$startRow}:{$colRank}{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle("{$colJumlah}{$startRow}:{$colRata}{$endRow}")->getFont()->setBold(true);

    // Baris Ringkasan Statistik Bawah
    $summaryDefs = [
        ['JUMLAH NILAI', 'SUM'],
        ['RATA-RATA KELAS', 'AVERAGE'],
        ['NILAI TERTINGGI', 'MAX'],
        ['NILAI TERENDAH', 'MIN'],
    ];

    foreach ($summaryDefs as [$label, $func]) {
        $sheet->mergeCells("A{$curRow}:D{$curRow}")->setCellValue("A{$curRow}", $label);
        $sheet->getStyle("A{$curRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        for ($cIdx = $firstMapelIdx; $cIdx <= $colRataIdx; $cIdx++) {
            $cLetter = Coordinate::stringFromColumnIndex($cIdx);
            $sheet->setCellValue("{$cLetter}{$curRow}", "=IFERROR({$func}({$cLetter}{$startRow}:{$cLetter}{$endRow}),0)");
        }
        $sheet->getStyle("A{$curRow}:{$colRank}{$curRow}")->applyFromArray($styleFooter);
        $sheet->getStyle("{$firstMapelCol}{$curRow}:{$colRata}{$curRow}")->getNumberFormat()->setFormatCode('0.00');
        $curRow++;
    }

    // Blok Tanda Tangan
    $ttdRow = $curRow + 2;
    $tanggal = ($sekolah['kota'] ?? 'Kota') . ', ' . date('d F Y');
    $sheet->setCellValue("B{$ttdRow}", 'Mengetahui,');
    $sheet->setCellValue("B" . ($ttdRow + 1), 'Kepala Sekolah');
    $sheet->setCellValue("B" . ($ttdRow + 5), $sekolah['nama_kepsek'] ?? '...........................');
    $sheet->setCellValue("B" . ($ttdRow + 6), 'NIP. ' . ($sekolah['nip_kepsek'] ?? '-'));

    $ttdKananCol = Coordinate::stringFromColumnIndex(max(5, $colJumlahIdx - 1));
    $sheet->setCellValue("{$ttdKananCol}{$ttdRow}", $tanggal);
    $sheet->setCellValue("{$ttdKananCol}" . ($ttdRow + 1), 'Wali Kelas ' . $data['kelas']['nama_kelas']);
    $sheet->setCellValue("{$ttdKananCol}" . ($ttdRow + 5), $data['wali_kelas']['nama_lengkap']);
    $sheet->setCellValue("{$ttdKananCol}" . ($ttdRow + 6), 'NIP. ' . ($data['wali_kelas']['nip'] ?? '-'));

    for ($cIdx = 1; $cIdx <= $colRankIdx; $cIdx++) {
        $cLetter = Coordinate::stringFromColumnIndex($cIdx);
        $sheet->getColumnDimension($cLetter)->setAutoSize(true);
    }
    $sheet->getColumnDimension('C')->setWidth(30);

    $filename = 'Leger_Raport_' . preg_replace('/[^A-Za-z0-9_]/', '_', $data['kelas']['nama_kelas'] . '_' . $jenis_ujian) . '.xlsx';
}

if (ob_get_length()) {
    ob_end_clean();
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
