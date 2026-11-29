<?php

/**
 * Mengambil & menghitung data Leger Rincian Per Mata Pelajaran (6 Tipe Soal)
 */
function get_data_leger_mapel(PDO $pdo, int $ujian_id): ?array
{
    $stmt = $pdo->prepare("
        SELECT u.*, m.kode_mapel, m.nama_mapel, m.kkm,
               k.id AS kelas_id, k.nama_kelas, k.tingkat, k.jurusan,
               usr.nama_lengkap AS nama_guru, usr.nip AS nip_guru
        FROM ujian u
        JOIN mapel m ON u.mapel_id = m.id
        JOIN kelas k ON u.kelas_id = k.id
        JOIN users usr ON u.guru_id = usr.id
        WHERE u.id = ?
    ");
    $stmt->execute([$ujian_id]);
    $ujian = $stmt->fetch();

    if (!$ujian) {
        return null;
    }

    // Ambil Wali Kelas untuk tanda tangan laporan
    $stmt_wk = $pdo->prepare("SELECT nama_lengkap, nip FROM users WHERE wali_kelas_id = ? LIMIT 1");
    $stmt_wk->execute([(int)$ujian['kelas_id']]);
    $wali_kelas = $stmt_wk->fetch() ?: ['nama_lengkap' => '....................................', 'nip' => '-'];

    // Ambil seluruh siswa di kelas target beserta hasil ujiannya
    $stmt_siswa = $pdo->prepare("
        SELECT s.id AS siswa_id, s.nis, s.nisn, s.nama_lengkap, s.jenis_kelamin,
               up.id AS peserta_id, up.status_ujian, up.status_koreksi_essay,
               COALESCE(up.skor_pg, 0) AS skor_pg,
               COALESCE(up.skor_pg_kompleks, 0) AS skor_pg_kompleks,
               COALESCE(up.skor_menjodohkan, 0) AS skor_menjodohkan,
               COALESCE(up.skor_benar_salah, 0) AS skor_benar_salah,
               COALESCE(up.skor_isian, 0) AS skor_isian,
               COALESCE(up.skor_essay, 0) AS skor_essay,
               COALESCE(up.nilai_akhir, 0) AS nilai_akhir
        FROM siswa s
        LEFT JOIN ujian_peserta up ON up.siswa_id = s.id AND up.ujian_id = ?
        WHERE s.kelas_id = ?
        ORDER BY s.nama_lengkap ASC
    ");
    $stmt_siswa->execute([$ujian_id, (int)$ujian['kelas_id']]);
    $rows = $stmt_siswa->fetchAll();

    $kkm = (float)$ujian['kkm'];
    $nilai_valid = [];

    foreach ($rows as &$r) {
        $sudah_selesai = (($r['status_ujian'] ?? 'belum') === 'selesai');
        $r['sudah_selesai'] = $sudah_selesai;
        $r['nilai_akhir']   = (float)$r['nilai_akhir'];
        $r['predikat']      = $sudah_selesai ? predikat_nilai($r['nilai_akhir'], $kkm) : '-';
        $r['keterangan']    = !$sudah_selesai
            ? 'Belum Ujian'
            : ($r['nilai_akhir'] >= $kkm ? 'Tuntas' : 'Remedial');

        if ($sudah_selesai) {
            $nilai_valid[] = $r['nilai_akhir'];
        }
    }
    unset($r);

    // Hitung Peringkat Kelas (Standard Competition Ranking: 1, 2, 2, 4)
    $sorted_scores = $nilai_valid;
    rsort($sorted_scores);
    foreach ($rows as &$r) {
        if ($r['sudah_selesai']) {
            $pos = array_search($r['nilai_akhir'], $sorted_scores, true);
            $r['peringkat'] = ($pos !== false) ? ($pos + 1) : '-';
        } else {
            $r['peringkat'] = '-';
        }
    }
    unset($r);

    // Statistik Kelas per Kolom
    $kolom_skor = ['skor_pg', 'skor_pg_kompleks', 'skor_menjodohkan', 'skor_benar_salah', 'skor_isian', 'skor_essay', 'nilai_akhir'];
    $statistik = [];
    $peserta_selesai = array_filter($rows, fn($item) => $item['sudah_selesai']);
    $jml_selesai = count($peserta_selesai);

    foreach ($kolom_skor as $kol) {
        if ($jml_selesai > 0) {
            $vals = array_column($peserta_selesai, $kol);
            $statistik[$kol] = [
                'jumlah'    => round(array_sum($vals), 2),
                'rata_rata' => round(array_sum($vals) / $jml_selesai, 2),
                'tertinggi' => round(max($vals), 2),
                'terendah'  => round(min($vals), 2),
            ];
        } else {
            $statistik[$kol] = ['jumlah' => 0, 'rata_rata' => 0, 'tertinggi' => 0, 'terendah' => 0];
        }
    }

    $jml_tuntas = count(array_filter($peserta_selesai, fn($item) => $item['nilai_akhir'] >= $kkm));

    return [
        'ujian'       => $ujian,
        'wali_kelas'  => $wali_kelas,
        'rows'        => $rows,
        'statistik'   => $statistik,
        'total_siswa' => count($rows),
        'jml_selesai' => $jml_selesai,
        'jml_tuntas'  => $jml_tuntas,
    ];
}

/**
 * Mengambil & menghitung data Leger Gabungan Lintas Mata Pelajaran (Ala Raport)
 */
function get_data_leger_raport(PDO $pdo, int $kelas_id, string $jenis_ujian, string $tahun_ajaran, string $semester): ?array
{
    $stmt_k = $pdo->prepare("SELECT * FROM kelas WHERE id = ?");
    $stmt_k->execute([$kelas_id]);
    $kelas = $stmt_k->fetch();

    if (!$kelas) {
        return null;
    }

    $stmt_wk = $pdo->prepare("SELECT nama_lengkap, nip FROM users WHERE wali_kelas_id = ? LIMIT 1");
    $stmt_wk->execute([$kelas_id]);
    $wali_kelas = $stmt_wk->fetch() ?: ['nama_lengkap' => '....................................', 'nip' => '-'];

    // Ambil seluruh mata pelajaran sesuai urutan raport
    $mapel_list = $pdo->query("SELECT * FROM mapel ORDER BY urutan_raport ASC, nama_mapel ASC")->fetchAll();

    // Ambil seluruh siswa di kelas
    $stmt_s = $pdo->prepare("SELECT id, nis, nisn, nama_lengkap, jenis_kelamin FROM siswa WHERE kelas_id = ? ORDER BY nama_lengkap ASC");
    $stmt_s->execute([$kelas_id]);
    $siswa_list = $stmt_s->fetchAll();

    // Ambil rekap nilai selesai per siswa & mapel pada periode terpilih
    $stmt_n = $pdo->prepare("
        SELECT up.siswa_id, u.mapel_id, ROUND(AVG(up.nilai_akhir), 2) AS nilai_mapel
        FROM ujian_peserta up
        JOIN ujian u ON up.ujian_id = u.id
        WHERE u.kelas_id = ?
          AND u.jenis_ujian = ?
          AND u.tahun_ajaran = ?
          AND u.semester = ?
          AND up.status_ujian = 'selesai'
        GROUP BY up.siswa_id, u.mapel_id
    ");
    $stmt_n->execute([$kelas_id, $jenis_ujian, $tahun_ajaran, $semester]);

    $nilai_matrix = [];
    $mapel_teruji_ids = [];
    foreach ($stmt_n->fetchAll() as $n) {
        $sid = (int)$n['siswa_id'];
        $mid = (int)$n['mapel_id'];
        $nilai_matrix[$sid][$mid] = (float)$n['nilai_mapel'];
        $mapel_teruji_ids[$mid] = true;
    }

    $pembagi_rata = max(1, count($mapel_teruji_ids));
    $rows = [];
    $daftar_jumlah = [];

    foreach ($siswa_list as $s) {
        $sid = (int)$s['id'];
        $nilai_per_mapel = [];
        $jumlah_nilai = 0.0;
        $ada_nilai = false;

        foreach ($mapel_list as $m) {
            $mid = (int)$m['id'];
            if (isset($nilai_matrix[$sid][$mid])) {
                $val = $nilai_matrix[$sid][$mid];
                $nilai_per_mapel[$mid] = $val;
                $jumlah_nilai += $val;
                $ada_nilai = true;
            } else {
                $nilai_per_mapel[$mid] = null;
            }
        }

        $jumlah_nilai = round($jumlah_nilai, 2);
        $rata_rata    = $ada_nilai ? round($jumlah_nilai / $pembagi_rata, 2) : 0.00;

        if ($ada_nilai) {
            $daftar_jumlah[] = $jumlah_nilai;
        }

        $rows[] = [
            'siswa_id'      => $sid,
            'nis'           => $s['nis'],
            'nisn'          => $s['nisn'],
            'nama_lengkap'  => $s['nama_lengkap'],
            'jenis_kelamin' => $s['jenis_kelamin'],
            'nilai_mapel'   => $nilai_per_mapel,
            'jumlah_nilai'  => $jumlah_nilai,
            'rata_rata'     => $rata_rata,
            'ada_nilai'     => $ada_nilai,
        ];
    }

    // Hitung Peringkat Kelas berdasarkan Jumlah Nilai
    rsort($daftar_jumlah);
    foreach ($rows as &$r) {
        if ($r['ada_nilai']) {
            $pos = array_search($r['jumlah_nilai'], $daftar_jumlah, true);
            $r['peringkat'] = ($pos !== false) ? ($pos + 1) : '-';
        } else {
            $r['peringkat'] = '-';
        }
    }
    unset($r);

    // Statistik per kolom Mapel & Total
    $stat_mapel = [];
    foreach ($mapel_list as $m) {
        $mid = (int)$m['id'];
        $vals = [];
        foreach ($rows as $r) {
            if ($r['nilai_mapel'][$mid] !== null) {
                $vals[] = $r['nilai_mapel'][$mid];
            }
        }
        $stat_mapel[$mid] = !empty($vals) ? [
            'jumlah'    => round(array_sum($vals), 2),
            'rata_rata' => round(array_sum($vals) / count($vals), 2),
            'tertinggi' => round(max($vals), 2),
            'terendah'  => round(min($vals), 2),
        ] : ['jumlah' => 0, 'rata_rata' => 0, 'tertinggi' => 0, 'terendah' => 0];
    }

    $peserta_aktif = array_filter($rows, fn($r) => $r['ada_nilai']);
    $stat_total = !empty($peserta_aktif) ? [
        'jumlah_sum'    => round(array_sum(array_column($peserta_aktif, 'jumlah_nilai')), 2),
        'jumlah_avg'    => round(array_sum(array_column($peserta_aktif, 'jumlah_nilai')) / count($peserta_aktif), 2),
        'jumlah_max'    => round(max(array_column($peserta_aktif, 'jumlah_nilai')), 2),
        'jumlah_min'    => round(min(array_column($peserta_aktif, 'jumlah_nilai')), 2),
        'rata_sum'      => round(array_sum(array_column($peserta_aktif, 'rata_rata')), 2),
        'rata_avg'      => round(array_sum(array_column($peserta_aktif, 'rata_rata')) / count($peserta_aktif), 2),
        'rata_max'      => round(max(array_column($peserta_aktif, 'rata_rata')), 2),
        'rata_min'      => round(min(array_column($peserta_aktif, 'rata_rata')), 2),
    ] : [
        'jumlah_sum' => 0, 'jumlah_avg' => 0, 'jumlah_max' => 0, 'jumlah_min' => 0,
        'rata_sum' => 0, 'rata_avg' => 0, 'rata_max' => 0, 'rata_min' => 0,
    ];

    return [
        'kelas'        => $kelas,
        'wali_kelas'   => $wali_kelas,
        'jenis_ujian'  => $jenis_ujian,
        'tahun_ajaran' => $tahun_ajaran,
        'semester'     => $semester,
        'mapel_list'   => $mapel_list,
        'rows'         => $rows,
        'stat_mapel'   => $stat_mapel,
        'stat_total'   => $stat_total,
    ];
}
