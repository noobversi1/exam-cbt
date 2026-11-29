<?php
require_once '../config/database.php';
require_once '../config/helpers.php';
require_once '../config/scoring.php';
require_role(['siswa']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

verify_csrf();

$siswa_id   = (int)$_SESSION['user_id'];
$peserta_id = (int)($_POST['ujian_peserta_id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM ujian_peserta WHERE id = ? AND siswa_id = ?");
$stmt->execute([$peserta_id, $siswa_id]);
$peserta = $stmt->fetch();

if ($peserta && $peserta['status_ujian'] === 'mengerjakan') {
    hitung_nilai_peserta($pdo, $peserta_id, true);

    $pdo->prepare("UPDATE ujian_peserta SET status_ujian = 'selesai', waktu_selesai_siswa = NOW() WHERE id = ?")
        ->execute([$peserta_id]);

    set_flash('success', 'Ujian telah selesai dan seluruh jawaban Anda berhasil dikumpulkan.');
}

header('Location: dashboard.php');
exit;
