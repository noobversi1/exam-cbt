<?php
require_once '../config/database.php';
require_once '../config/helpers.php';

header('Content-Type: application/json');

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'siswa') {
    http_response_code(403);
    echo json_encode(['status' => 'unauthorized']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input) || !hash_equals($_SESSION['csrf_token'] ?? '', $input['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['status' => 'invalid_csrf']);
    exit;
}

$siswa_id   = (int)$_SESSION['user_id'];
$peserta_id = (int)($input['ujian_peserta_id'] ?? 0);
$soal_id    = (int)($input['soal_id'] ?? 0);
$ragu_ragu  = !empty($input['ragu_ragu']) ? 1 : 0;
$jawaban    = $input['jawaban'] ?? null;

// Validasi kepemilikan sesi dan sisa waktu server
$stmt = $pdo->prepare("
    SELECT up.*, u.durasi_menit, u.waktu_selesai
    FROM ujian_peserta up
    JOIN ujian u ON up.ujian_id = u.id
    WHERE up.id = ? AND up.siswa_id = ?
");
$stmt->execute([$peserta_id, $siswa_id]);
$peserta = $stmt->fetch();

if (!$peserta || $peserta['status_ujian'] !== 'mengerjakan') {
    echo json_encode(['status' => 'closed']);
    exit;
}

$batas_akhir = min(
    strtotime($peserta['waktu_mulai_siswa']) + ((int)$peserta['durasi_menit'] * 60),
    strtotime($peserta['waktu_selesai'])
);

// Beri toleransi latensi jaringan 10 detik
if (time() > ($batas_akhir + 10)) {
    echo json_encode(['status' => 'timeout']);
    exit;
}

$jawaban_json = ($jawaban !== null) ? json_encode($jawaban, JSON_UNESCAPED_UNICODE) : null;

$stmt_upsert = $pdo->prepare("
    INSERT INTO jawaban_siswa (ujian_peserta_id, soal_id, jawaban_json, ragu_ragu)
    VALUES (?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        jawaban_json = VALUES(jawaban_json),
        ragu_ragu = VALUES(ragu_ragu)
");
$stmt_upsert->execute([$peserta_id, $soal_id, $jawaban_json, $ragu_ragu]);

echo json_encode([
    'status'   => 'ok',
    'saved_at' => date('H:i:s')
]);
