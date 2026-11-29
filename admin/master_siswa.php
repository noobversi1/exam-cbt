<?php
require_once '../config/database.php';
require_once '../config/helpers.php';
require_role(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi = $_POST['aksi'] ?? '';

    try {
        if ($aksi === 'tambah') {
            $nis = trim($_POST['nis']);
            $username = trim($_POST['username']) ?: $nis;
            $password = trim($_POST['password']) ?: $nis;
            $stmt = $pdo->prepare("INSERT INTO siswa (nis, nisn, nama_lengkap, jenis_kelamin, kelas_id, username, password) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $nis,
                trim($_POST['nisn']) ?: null,
                trim($_POST['nama_lengkap']),
                $_POST['jenis_kelamin'],
                (int)$_POST['kelas_id'],
                $username,
                password_hash($password, PASSWORD_DEFAULT)
            ]);
            set_flash('success', 'Data siswa berhasil ditambahkan.');
        } elseif ($aksi === 'edit') {
            $id = (int)$_POST['id'];
            if (!empty(trim($_POST['password']))) {
                $stmt = $pdo->prepare("UPDATE siswa SET nis=?, nisn=?, nama_lengkap=?, jenis_kelamin=?, kelas_id=?, username=?, password=? WHERE id=?");
                $stmt->execute([
                    trim($_POST['nis']),
                    trim($_POST['nisn']) ?: null,
                    trim($_POST['nama_lengkap']),
                    $_POST['jenis_kelamin'],
                    (int)$_POST['kelas_id'],
                    trim($_POST['username']),
                    password_hash(trim($_POST['password']), PASSWORD_DEFAULT),
                    $id
                ]);
            } else {
                $stmt = $pdo->prepare("UPDATE siswa SET nis=?, nisn=?, nama_lengkap=?, jenis_kelamin=?, kelas_id=?, username=? WHERE id=?");
                $stmt->execute([
                    trim($_POST['nis']),
                    trim($_POST['nisn']) ?: null,
                    trim($_POST['nama_lengkap']),
                    $_POST['jenis_kelamin'],
                    (int)$_POST['kelas_id'],
                    trim($_POST['username']),
                    $id
                ]);
            }
            set_flash('success', 'Data siswa berhasil diperbarui.');
        } elseif ($aksi === 'reset_login') {
            $pdo->prepare("UPDATE siswa SET is_login = 0 WHERE id = ?")->execute([(int)$_POST['id']]);
            set_flash('info', 'Status login siswa berhasil di-reset.');
        } elseif ($aksi === 'hapus') {
            $pdo->prepare("DELETE FROM siswa WHERE id = ?")->execute([(int)$_POST['id']]);
            set_flash('warning', 'Data siswa telah dihapus.');
        } elseif ($aksi === 'import_csv' && isset($_FILES['file_csv'])) {
            $kelas_id = (int)$_POST['kelas_id'];
            $file = $_FILES['file_csv']['tmp_name'];
            if (($handle = fopen($file, 'r')) !== false) {
                $first_line = fgets($handle);
                $delimiter = (substr_count($first_line, ';') > substr_count($first_line, ',')) ? ';' : ',';
                rewind($handle);

                $imported = 0;
                $row_num = 0;
                $stmt = $pdo->prepare("INSERT IGNORE INTO siswa (nis, nisn, nama_lengkap, jenis_kelamin, kelas_id, username, password) VALUES (?, ?, ?, ?, ?, ?, ?)");
                while (($data = fgetcsv($handle, 1000, $delimiter)) !== false) {
                    $row_num++;
                    if ($row_num === 1 && stripos($data[0] ?? '', 'nis') !== false) continue; // Lewati header
                    $nis = trim($data[0] ?? '');
                    $nisn = trim($data[1] ?? '');
                    $nama = trim($data[2] ?? '');
                    $jk = strtoupper(trim($data[3] ?? 'L')) === 'P' ? 'P' : 'L';
                    $pass_raw = trim($data[4] ?? '') ?: $nis;

                    if ($nis !== '' && $nama !== '') {
                        $stmt->execute([$nis, $nisn ?: null, $nama, $jk, $kelas_id, $nis, password_hash($pass_raw, PASSWORD_DEFAULT)]);
                        $imported += $stmt->rowCount();
                    }
                }
                fclose($handle);
                set_flash('success', "Import selesai: {$imported} siswa baru berhasil ditambahkan.");
            }
        }
    } catch (PDOException $ex) {
        set_flash('danger', 'Terjadi kesalahan database (NIS/Username mungkin sudah terdaftar): ' . $ex->getMessage());
    }
    header('Location: master_siswa.php' . (!empty($_GET['kelas_id']) ? '?kelas_id=' . (int)$_GET['kelas_id'] : ''));
    exit;
}

$kelas_list = $pdo->query("SELECT * FROM kelas ORDER BY tingkat ASC, nama_kelas ASC")->fetchAll();
$filter_kelas = isset($_GET['kelas_id']) ? (int)$_GET['kelas_id'] : 0;

if ($filter_kelas > 0) {
    $stmt = $pdo->prepare("SELECT s.*, k.nama_kelas FROM siswa s JOIN kelas k ON s.kelas_id = k.id WHERE s.kelas_id = ? ORDER BY s.nama_lengkap ASC");
    $stmt->execute([$filter_kelas]);
    $siswa_list = $stmt->fetchAll();
} else {
    $siswa_list = $pdo->query("SELECT s.*, k.nama_kelas FROM siswa s JOIN kelas k ON s.kelas_id = k.id ORDER BY k.nama_kelas ASC, s.nama_lengkap ASC")->fetchAll();
}

$page_title = 'Master Data Siswa';
include '../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h4 class="fw-bold mb-0">Master Data Siswa</h4>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#modalImportSiswa">
            <i class="bi bi-file-earmark-arrow-up me-1"></i>Import CSV
        </button>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambahSiswa">
            <i class="bi bi-person-plus me-1"></i>Tambah Siswa
        </button>
    </div>
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-center">
            <div class="col-auto"><label class="fw-semibold small">Filter Kelas:</label></div>
            <div class="col-md-4">
                <select name="kelas_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="0">-- Semua Kelas --</option>
                    <?php foreach ($kelas_list as $k): ?>
                        <option value="<?= $k['id'] ?>" <?= $filter_kelas === (int)$k['id'] ? 'selected' : '' ?>><?= e($k['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th width="45">No</th>
                    <th>NIS / NISN</th>
                    <th>Nama Lengkap</th>
                    <th class="text-center">L/P</th>
                    <th>Kelas</th>
                    <th>Username</th>
                    <th class="text-center">Status Sesi</th>
                    <th width="170" class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($siswa_list as $i => $s): ?>
                <tr>
                    <td><?= $i + 1 ?></td>
                    <td>
                        <div class="fw-semibold"><?= e($s['nis']) ?></div>
                        <small class="text-muted"><?= e($s['nisn'] ?? '-') ?></small>
                    </td>
                    <td class="fw-semibold"><?= e($s['nama_lengkap']) ?></td>
                    <td class="text-center"><?= e($s['jenis_kelamin']) ?></td>
                    <td><span class="badge bg-light text-dark border"><?= e($s['nama_kelas']) ?></span></td>
                    <td><code><?= e($s['username']) ?></code></td>
                    <td class="text-center">
                        <?php if ((int)$s['is_login'] === 1): ?>
                            <span class="badge bg-success">Online</span>
                        <?php else: ?>
                            <span class="badge bg-secondary">Offline</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?php if ((int)$s['is_login'] === 1): ?>
                            <form method="POST" class="d-inline" title="Reset Login">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="aksi" value="reset_login">
                                <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                <button class="btn btn-sm btn-outline-info"><i class="bi bi-arrow-counterclockwise"></i></button>
                            </form>
                        <?php endif; ?>
                        <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#modalEditSiswa<?= $s['id'] ?>">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <form method="POST" class="d-inline" onsubmit="return confirm('Hapus siswa ini?')">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="aksi" value="hapus">
                            <input type="hidden" name="id" value="<?= $s['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>

                <!-- Modal Edit Siswa -->
                <div class="modal fade" id="modalEditSiswa<?= $s['id'] ?>" tabindex="-1">
                    <div class="modal-dialog">
                        <form method="POST" class="modal-content">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="aksi" value="edit">
                            <input type="hidden" name="id" value="<?= $s['id'] ?>">
                            <div class="modal-header">
                                <h5 class="modal-title">Edit Data Siswa</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">NIS</label>
                                        <input type="text" name="nis" class="form-control" value="<?= e($s['nis']) ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">NISN</label>
                                        <input type="text" name="nisn" class="form-control" value="<?= e($s['nisn']) ?>">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Nama Lengkap</label>
                                        <input type="text" name="nama_lengkap" class="form-control" value="<?= e($s['nama_lengkap']) ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Jenis Kelamin</label>
                                        <select name="jenis_kelamin" class="form-select">
                                            <option value="L" <?= $s['jenis_kelamin'] === 'L' ? 'selected' : '' ?>>Laki-laki (L)</option>
                                            <option value="P" <?= $s['jenis_kelamin'] === 'P' ? 'selected' : '' ?>>Perempuan (P)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Kelas</label>
                                        <select name="kelas_id" class="form-select" required>
                                            <?php foreach ($kelas_list as $k): ?>
                                                <option value="<?= $k['id'] ?>" <?= (int)$s['kelas_id'] === (int)$k['id'] ? 'selected' : '' ?>><?= e($k['nama_kelas']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Username</label>
                                        <input type="text" name="username" class="form-control" value="<?= e($s['username']) ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Password Baru</label>
                                        <input type="text" name="password" class="form-control" placeholder="Kosongkan jika tetap">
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
                <?php if (empty($siswa_list)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">Belum ada data siswa.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah Siswa -->
<div class="modal fade" id="modalTambahSiswa" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="aksi" value="tambah">
            <div class="modal-header">
                <h5 class="modal-title">Tambah Siswa Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">NIS *</label>
                        <input type="text" name="nis" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">NISN</label>
                        <input type="text" name="nisn" class="form-control">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Nama Lengkap *</label>
                        <input type="text" name="nama_lengkap" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Jenis Kelamin</label>
                        <select name="jenis_kelamin" class="form-select">
                            <option value="L">Laki-laki (L)</option>
                            <option value="P">Perempuan (P)</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Kelas *</label>
                        <select name="kelas_id" class="form-select" required>
                            <?php foreach ($kelas_list as $k): ?>
                                <option value="<?= $k['id'] ?>"><?= e($k['nama_kelas']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Username (Default: NIS)</label>
                        <input type="text" name="username" class="form-control" placeholder="Otomatis sama dengan NIS">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Password (Default: NIS)</label>
                        <input type="text" name="password" class="form-control" placeholder="Otomatis sama dengan NIS">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary">Simpan Siswa</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Import CSV -->
<div class="modal fade" id="modalImportSiswa" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" enctype="multipart/form-data" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="aksi" value="import_csv">
            <div class="modal-header">
                <h5 class="modal-title">Import Data Siswa (CSV)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info small">
                    Format urutan kolom CSV:<br>
                    <code>NIS, NISN, Nama Lengkap, L/P, Password(opsional)</code><br>
                    Simpan file dari Excel menggunakan format <strong>CSV (Comma delimited)</strong>.
                </div>
                <div class="mb-3">
                    <label class="form-label">Pilih Kelas Tujuan</label>
                    <select name="kelas_id" class="form-select" required>
                        <?php foreach ($kelas_list as $k): ?>
                            <option value="<?= $k['id'] ?>"><?= e($k['nama_kelas']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">File CSV</label>
                    <input type="file" name="file_csv" class="form-control" accept=".csv" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-success">Mulai Import</button>
            </div>
        </form>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
