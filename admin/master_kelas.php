<?php
require_once '../config/database.php';
require_once '../config/helpers.php';
require_role(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah') {
        $stmt = $pdo->prepare("INSERT INTO kelas (nama_kelas, tingkat, jurusan) VALUES (?, ?, ?)");
        $stmt->execute([
            trim($_POST['nama_kelas']),
            trim($_POST['tingkat']),
            trim($_POST['jurusan']) ?: null
        ]);
        set_flash('success', 'Data kelas berhasil ditambahkan.');
    } elseif ($aksi === 'edit') {
        $stmt = $pdo->prepare("UPDATE kelas SET nama_kelas = ?, tingkat = ?, jurusan = ? WHERE id = ?");
        $stmt->execute([
            trim($_POST['nama_kelas']),
            trim($_POST['tingkat']),
            trim($_POST['jurusan']) ?: null,
            (int)$_POST['id']
        ]);
        set_flash('success', 'Data kelas berhasil diperbarui.');
    } elseif ($aksi === 'hapus') {
        $stmt = $pdo->prepare("DELETE FROM kelas WHERE id = ?");
        $stmt->execute([(int)$_POST['id']]);
        set_flash('warning', 'Data kelas telah dihapus.');
    }
    header('Location: master_kelas.php');
    exit;
}

$kelas_list = $pdo->query("
    SELECT k.*,
           COUNT(DISTINCT s.id) AS jumlah_siswa,
           u.nama_lengkap AS wali_kelas
    FROM kelas k
    LEFT JOIN siswa s ON s.kelas_id = k.id
    LEFT JOIN users u ON u.wali_kelas_id = k.id
    GROUP BY k.id
    ORDER BY k.tingkat ASC, k.nama_kelas ASC
")->fetchAll();

$page_title = 'Master Data Kelas';
include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="fw-bold mb-0">Master Data Kelas</h4>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambahKelas">
        <i class="bi bi-plus-lg me-1"></i>Tambah Kelas
    </button>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th width="50">No</th>
                    <th>Nama Kelas</th>
                    <th>Tingkat</th>
                    <th>Jurusan / Peminatan</th>
                    <th>Wali Kelas</th>
                    <th class="text-center">Jumlah Siswa</th>
                    <th width="140" class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($kelas_list as $i => $row): ?>
                <tr>
                    <td><?= $i + 1 ?></td>
                    <td class="fw-semibold"><?= e($row['nama_kelas']) ?></td>
                    <td><?= e($row['tingkat']) ?></td>
                    <td><?= e($row['jurusan'] ?? '-') ?></td>
                    <td><?= e($row['wali_kelas'] ?? 'Belum diatur') ?></td>
                    <td class="text-center"><span class="badge bg-info text-dark"><?= (int)$row['jumlah_siswa'] ?> Siswa</span></td>
                    <td class="text-end">
                        <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#modalEdit<?= $row['id'] ?>">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <form method="POST" class="d-inline" onsubmit="return confirm('Hapus kelas ini? Seluruh siswa di kelas ini juga akan terhapus.')">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="aksi" value="hapus">
                            <input type="hidden" name="id" value="<?= $row['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>

                <!-- Modal Edit -->
                <div class="modal fade" id="modalEdit<?= $row['id'] ?>" tabindex="-1">
                    <div class="modal-dialog">
                        <form method="POST" class="modal-content">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="aksi" value="edit">
                            <input type="hidden" name="id" value="<?= $row['id'] ?>">
                            <div class="modal-header">
                                <h5 class="modal-title">Edit Kelas</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div class="mb-3">
                                    <label class="form-label">Nama Kelas</label>
                                    <input type="text" name="nama_kelas" class="form-control" value="<?= e($row['nama_kelas']) ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Tingkat</label>
                                    <input type="text" name="tingkat" class="form-control" value="<?= e($row['tingkat']) ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Jurusan (Opsional)</label>
                                    <input type="text" name="jurusan" class="form-control" value="<?= e($row['jurusan']) ?>">
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                            </div>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if (empty($kelas_list)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Belum ada data kelas.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah -->
<div class="modal fade" id="modalTambahKelas" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="aksi" value="tambah">
            <div class="modal-header">
                <h5 class="modal-title">Tambah Kelas Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Nama Kelas (Contoh: X IPA 1 / VII-A)</label>
                    <input type="text" name="nama_kelas" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Tingkat (Contoh: X / XI / XII atau 7 / 8 / 9)</label>
                    <input type="text" name="tingkat" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Jurusan / Peminatan (Opsional)</label>
                    <input type="text" name="jurusan" class="form-control" placeholder="MIPA / IPS / Umum">
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary">Simpan Kelas</button>
            </div>
        </form>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
