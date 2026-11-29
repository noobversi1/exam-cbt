<?php
require_once '../config/database.php';
require_once '../config/helpers.php';
require_role(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi = $_POST['aksi'] ?? '';

    try {
        if ($aksi === 'tambah') {
            $stmt = $pdo->prepare("INSERT INTO mapel (kode_mapel, nama_mapel, kelompok, kkm, urutan_raport) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([
                strtoupper(trim($_POST['kode_mapel'])),
                trim($_POST['nama_mapel']),
                trim($_POST['kelompok']),
                (float)$_POST['kkm'],
                (int)$_POST['urutan_raport']
            ]);
            set_flash('success', 'Mata pelajaran berhasil ditambahkan.');
        } elseif ($aksi === 'edit') {
            $stmt = $pdo->prepare("UPDATE mapel SET kode_mapel = ?, nama_mapel = ?, kelompok = ?, kkm = ?, urutan_raport = ? WHERE id = ?");
            $stmt->execute([
                strtoupper(trim($_POST['kode_mapel'])),
                trim($_POST['nama_mapel']),
                trim($_POST['kelompok']),
                (float)$_POST['kkm'],
                (int)$_POST['urutan_raport'],
                (int)$_POST['id']
            ]);
            set_flash('success', 'Mata pelajaran berhasil diperbarui.');
        } elseif ($aksi === 'hapus') {
            $stmt = $pdo->prepare("DELETE FROM mapel WHERE id = ?");
            $stmt->execute([(int)$_POST['id']]);
            set_flash('warning', 'Mata pelajaran telah dihapus.');
        }
    } catch (PDOException $ex) {
        set_flash('danger', 'Gagal menyimpan data (pastikan Kode Mapel tidak duplikat): ' . $ex->getMessage());
    }
    header('Location: master_mapel.php');
    exit;
}

$mapel_list = $pdo->query("SELECT * FROM mapel ORDER BY urutan_raport ASC, nama_mapel ASC")->fetchAll();
$next_urutan = count($mapel_list) + 1;

$page_title = 'Master Mata Pelajaran';
include '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-0">Master Mata Pelajaran</h4>
        <small class="text-muted">Urutan raport menentukan urutan kolom mata pelajaran pada Leger Gabungan.</small>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambahMapel">
        <i class="bi bi-plus-lg me-1"></i>Tambah Mapel
    </button>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th width="90">Urutan</th>
                    <th width="120">Kode</th>
                    <th>Nama Mata Pelajaran</th>
                    <th>Kelompok</th>
                    <th class="text-center">KKM</th>
                    <th width="130" class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($mapel_list as $row): ?>
                <tr>
                    <td><span class="badge bg-secondary">#<?= (int)$row['urutan_raport'] ?></span></td>
                    <td class="fw-bold text-primary"><?= e($row['kode_mapel']) ?></td>
                    <td class="fw-semibold"><?= e($row['nama_mapel']) ?></td>
                    <td><?= e($row['kelompok']) ?></td>
                    <td class="text-center fw-semibold"><?= format_nilai((float)$row['kkm']) ?></td>
                    <td class="text-end">
                        <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#modalEditMapel<?= $row['id'] ?>">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <form method="POST" class="d-inline" onsubmit="return confirm('Hapus mata pelajaran ini?')">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="aksi" value="hapus">
                            <input type="hidden" name="id" value="<?= $row['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>

                <!-- Modal Edit -->
                <div class="modal fade" id="modalEditMapel<?= $row['id'] ?>" tabindex="-1">
                    <div class="modal-dialog">
                        <form method="POST" class="modal-content">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="aksi" value="edit">
                            <input type="hidden" name="id" value="<?= $row['id'] ?>">
                            <div class="modal-header">
                                <h5 class="modal-title">Edit Mata Pelajaran</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Kode Mapel</label>
                                        <input type="text" name="kode_mapel" class="form-control" value="<?= e($row['kode_mapel']) ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Urutan Kolom Raport</label>
                                        <input type="number" name="urutan_raport" class="form-control" value="<?= (int)$row['urutan_raport'] ?>" min="1" required>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Nama Mata Pelajaran</label>
                                        <input type="text" name="nama_mapel" class="form-control" value="<?= e($row['nama_mapel']) ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Kelompok</label>
                                        <select name="kelompok" class="form-select">
                                            <?php foreach (['Umum', 'Kelompok A (Wajib)', 'Kelompok B (Wajib)', 'Peminatan', 'Muatan Lokal'] as $kel): ?>
                                                <option value="<?= $kel ?>" <?= $row['kelompok'] === $kel ? 'selected' : '' ?>><?= $kel ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">KKM</label>
                                        <input type="number" step="0.01" name="kkm" class="form-control" value="<?= e($row['kkm']) ?>" required>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                            </div>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if (empty($mapel_list)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Belum ada data mata pelajaran.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah -->
<div class="modal fade" id="modalTambahMapel" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="aksi" value="tambah">
            <div class="modal-header">
                <h5 class="modal-title">Tambah Mata Pelajaran</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Kode Mapel (Contoh: MTK)</label>
                        <input type="text" name="kode_mapel" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Urutan Kolom Raport</label>
                        <input type="number" name="urutan_raport" class="form-control" value="<?= $next_urutan ?>" min="1" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Nama Mata Pelajaran</label>
                        <input type="text" name="nama_mapel" class="form-control" placeholder="Matematika Wajib" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Kelompok</label>
                        <select name="kelompok" class="form-select">
                            <option value="Umum">Umum</option>
                            <option value="Kelompok A (Wajib)">Kelompok A (Wajib)</option>
                            <option value="Kelompok B (Wajib)">Kelompok B (Wajib)</option>
                            <option value="Peminatan">Peminatan</option>
                            <option value="Muatan Lokal">Muatan Lokal</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">KKM</label>
                        <input type="number" step="0.01" name="kkm" class="form-control" value="75.00" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary">Simpan Mapel</button>
            </div>
        </form>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
