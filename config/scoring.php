<?php

/**
 * Menghitung skor per butir soal objektif secara otomatis,
 * lalu mengakumulasikan skor per tipe soal dan nilai akhir siswa.
 */
function hitung_nilai_peserta(PDO $pdo, int $ujian_peserta_id, bool$auto_grade_objektif = true): void
{
    // Ambil data peserta & konfigurasi bobot ujian
    $stmt =$pdo->prepare("
        SELECT up.*, u.mode_penilaian,
               u.bobot_pg, u.bobot_pg_kompleks, u.bobot_menjodohkan,
               u.bobot_benar_salah, u.bobot_isian, u.bobot_essay
        FROM ujian_peserta up
        JOIN ujian u ON up.ujian_id = u.id
        WHERE up.id = ?
    ");
    $stmt->execute([$ujian_peserta_id]);
    $peserta =$stmt->fetch();

    if (!$peserta) {
        return;
    }

    $ujian_id = (int)$peserta['ujian_id'];

    // Ambil seluruh butir soal pada paket ujian beserta jawaban siswa (jika ada)
    $stmt_soal =$pdo->prepare("
        SELECT s.id AS soal_id, s.tipe_soal, s.kunci_json, s.bobot_poin,
               js.id AS jawaban_id, js.jawaban_json, js.skor_diperoleh
        FROM soal s
        LEFT JOIN jawaban_siswa js
               ON js.soal_id = s.id AND js.ujian_peserta_id = ?
        WHERE s.ujian_id = ?
    ");
    $stmt_soal->execute([$ujian_peserta_id,$ujian_id]);
    $daftar_soal =$stmt_soal->fetchAll();

    $semua_tipe = ['pg', 'pg_kompleks', 'menjodohkan', 'benar_salah', 'isian', 'essay'];$poin_maks_tipe = array_fill_keys($semua_tipe, 0.0);$poin_dapat_tipe = array_fill_keys($semua_tipe, 0.0);$ada_essay = false;

    $stmt_upd_jwb =$pdo->prepare("
        UPDATE jawaban_siswa
        SET is_benar = ?, skor_diperoleh = ?
        WHERE id = ?
    ");

    foreach ($daftar_soal as $item) {$tipe       = $item['tipe_soal'];$bobot_poin = (float)$item['bobot_poin'];$poin_maks_tipe[$tipe] +=$bobot_poin;

        if ($tipe === 'essay') {$ada_essay = true;
            // Skor essay berasal dari input koreksi manual guru
            $poin_dapat_tipe['essay'] += (float)($item['skor_diperoleh'] ?? 0);
            continue;
        }

        $skor_butir = 0.0;
        $is_benar   = 0;

        if ($auto_grade_objektif) {
            $kunci = json_decode($item['kunci_json'] ?? 'null', true) ?: [];
            $jwb   = json_decode($item['jawaban_json'] ?? 'null', true) ?: [];

            if (!empty($jwb)) {
                if ($tipe === 'pg') {
                    $kunci_pg =$kunci['jawaban'] ?? '';
                    $jwb_pg   =$jwb['jawaban'] ?? '';
                    if ($kunci_pg !== '' && $jwb_pg ===$kunci_pg) {
                        $skor_butir =$bobot_poin;
                        $is_benar   = 1;
                    }

                } elseif ($tipe === 'pg_kompleks') {$kunci_arr = $kunci['jawaban'] ?? [];$jwb_arr   = is_array($jwb['jawaban'] ?? null) ? $jwb['jawaban'] : [];
                    if (!empty($kunci_arr) && !empty($jwb_arr)) {$benar_dipilih = count(array_intersect($jwb_arr,$kunci_arr));
                        $salah_dipilih = count(array_diff($jwb_arr, $kunci_arr));$rasio = max(0, ($benar_dipilih -$salah_dipilih) / count($kunci_arr));$skor_butir = round($rasio * $bobot_poin, 2);
                        $is_benar   = ($rasio >= 1.0) ? 1 : 0;
                    }

                } elseif ($tipe === 'menjodohkan') {$kunci_pasangan = $kunci['pasangan'] ?? [];$jwb_pasangan   = is_array($jwb['pasangan'] ?? null) ? $jwb['pasangan'] : [];
                    $total_pasangan = count($kunci_pasangan);
                    if ($total_pasangan > 0) {$cocok = 0;
                        foreach ($kunci_pasangan as $kiri_id =>$kanan_benar) {
                            if (($jwb_pasangan[$kiri_id] ?? '') === $kanan_benar) {$cocok++;
                            }
                        }
                        $rasio = $cocok / $total_pasangan;
                        $skor_butir = round($rasio * $bobot_poin, 2);$is_benar   = ($cocok ===$total_pasangan) ? 1 : 0;
                    }

                } elseif ($tipe === 'benar_salah') {$kunci_bs = $kunci['jawaban'] ?? [];$jwb_bs   = is_array($jwb['jawaban'] ?? null) ? $jwb['jawaban'] : [];
                    $total_p  = count($kunci_bs);
                    if ($total_p > 0) {$cocok = 0;
                        foreach ($kunci_bs as $p_id =>$val_benar) {
                            if (($jwb_bs[$p_id] ?? '') === $val_benar) {$cocok++;
                            }
                        }
                        $rasio = $cocok / $total_p;
                        $skor_butir = round($rasio * $bobot_poin, 2);$is_benar   = ($cocok ===$total_p) ? 1 : 0;
                    }

                } elseif ($tipe === 'isian') {
                    $daftar_kunci =$kunci['kata_kunci'] ?? [];
                    $teks_jwb     = mb_strtolower(trim((string)($jwb['jawaban'] ?? '')));
                    if ($teks_jwb !== '' && !empty($daftar_kunci)) {
                        foreach ($daftar_kunci as$kw) {
                            if ($teks_jwb === mb_strtolower(trim((string)$kw))) {
                                $skor_butir =$bobot_poin;
                                $is_benar   = 1;
                                break;
                            }
                        }
                    }
                }
            }

            if (!empty($item['jawaban_id'])) {
                $stmt_upd_jwb->execute([$is_benar, $skor_butir, (int)$item['jawaban_id']]);
            }
        } else {
            $skor_butir = (float)($item['skor_diperoleh'] ?? 0);
        }

        $poin_dapat_tipe[$tipe] +=$skor_butir;
    }

    // Hitung skor skala 0-100 untuk masing-masing tipe soal
    $skor_skala = [];
    foreach ($semua_tipe as$t) {
        $skor_skala[$t] = ($poin_maks_tipe[$t] > 0)
            ? round(($poin_dapat_tipe[$t] / $poin_maks_tipe[$t]) * 100, 2)
            : 0.00;
    }

    // Hitung nilai akhir sesuai mode penilaian ujian
    $nilai_akhir = 0.00;
    if ($peserta['mode_penilaian'] === 'poin_maksimal') {
        $total_maks  = array_sum($poin_maks_tipe);
        $total_dapat = array_sum($poin_dapat_tipe);
        $nilai_akhir = ($total_maks > 0) ? round(($total_dapat / $total_maks) * 100, 2) : 0.00;
    } else {
        // Mode 'bobot_tipe': normalisasi terhadap bobot tipe soal yang memiliki butir soal aktif
        $bobot_map = [
            'pg'          => (float)$peserta['bobot_pg'],
            'pg_kompleks' => (float)$peserta['bobot_pg_kompleks'],
            'menjodohkan' => (float)$peserta['bobot_menjodohkan'],
            'benar_salah' => (float)$peserta['bobot_benar_salah'],
            'isian'       => (float)$peserta['bobot_isian'],
            'essay'       => (float)$peserta['bobot_essay'],
        ];

        $total_bobot_aktif = 0.0;
        $akumulasi_tertimbang = 0.0;

        foreach ($semua_tipe as$t) {
            if ($poin_maks_tipe[$t] > 0 && $bobot_map[$t] > 0) {
                $total_bobot_aktif +=$bobot_map[$t];$akumulasi_tertimbang += ($skor_skala[$t] * $bobot_map[$t]);
            }
        }

        $nilai_akhir = ($total_bobot_aktif > 0)
            ? round($akumulasi_tertimbang / $total_bobot_aktif, 2)
            : 0.00;
    }

    // Tentukan status koreksi essay
    $status_essay =$peserta['status_koreksi_essay'];
    if ($auto_grade_objektif) {
        $status_essay =$ada_essay ? 'belum_dikoreksi' : 'tidak_ada';
    }

    $stmt_save =$pdo->prepare("
        UPDATE ujian_peserta
        SET skor_pg = ?,
            skor_pg_kompleks = ?,
            skor_menjodohkan = ?,
            skor_benar_salah = ?,
            skor_isian = ?,
            skor_essay = ?,
            nilai_akhir = ?,
            status_koreksi_essay = ?
        WHERE id = ?
    ");
    $stmt_save->execute([$skor_skala['pg'],
        $skor_skala['pg_kompleks'],$skor_skala['menjodohkan'],
        $skor_skala['benar_salah'],$skor_skala['isian'],
        $skor_skala['essay'],$nilai_akhir,
        $status_essay,$ujian_peserta_id
    ]);
}
