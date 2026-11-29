<?php
require_once '../config/database.php';
require_once '../config/helpers.php';
require_role(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'simpan_sekolah') {
        $sekolah_cur = $pdo->query("SELECT logo_path FROM pengaturan_sekolah LIMIT 1")->fetch();
        $logo_path = $sekolah_cur['logo_path'] ?? null;

        if (!empty($_FILES['logo']['name']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                if (!is_dir('../uploads/kop')) {
                    mkdir('../uploads/kop', 0755, true);
                }
                $new_logo = 'logo_sekolah.' . $ext;
                move_uploaded_file($_FILES['logo']['tmp_name'], '../uploads/kop/' . $new_logo);
                $logo_path = $new_logo;
            }
        }

        $stmt = $pdo->prepare("
            UPDATE pengaturan_sekolah
            SET nama_sekolah = ?, npsn = ?, alamat = ?, kota = ?,
                nama_kepsek = ?, nip_kepsek = ?, tahun_ajaran = ?, semester = ?, logo_path = ?
            WHERE id = 1
        ");
        $stmt->execute([
            trim($_POST['nama_sekolah']),
            trim($_POST['npsn']),
            trim($_POST['alamat']),
            trim($_POST['kota']),
            trim($_POST['nama_kepsek']),
            trim($_POST['nip_kepsek']),
            trim($_POST['tahun_ajaran']),
            $_POST['semester'],
            $logo_path
        ]);
        set_flash('success', 'Identitas sekolah berhasil disimpan.');

    } elseif ($aksi === 'tambah_guru') {
        $wk_id = !empty($_POST['wali_kelas_id']) ? (int)$_POST['wali_kelas_id'] : null;
        $stmt = $pdo->prepare("INSERT INTO users (nama_lengkap, username, nip, password, role, wali_kelas_id) VALUES (?, ?, ?, ?, 'guru', ?)");
        $stmt->execute([
            trim($_POST['nama_lengkap']),
            trim($_POST['username']),
            trim($_POST['nip']) ?: '-',
            password_hash(trim($_POST['password']), PASSWORD_DEFAULT),
            $wk_id
        ]);
        set_flash('success', 'Akun Guru / Wali Kelas berhasil ditambahkan.');

    } elseif ($aksi === 'hapus_guru') {
        $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'guru'")->execute([(int)$_POST['id']]);
        set_flash('warning', 'Akun guru berhasil dihapus.');
    }

    header('Location: pengaturan.php');
    exit;
}

$sekolah = $pdo->query("SELECT * FROM pengaturan_sekolah LIMIT 1")->fetch();
$kelas_list = $pdo->query("SELECT * FROM kelas ORDER BY tingkat ASC, nama_kelas ASC")->fetchAll();
$guru_list = $pdo->query("
    SELECT u.*, k.nama_kelas AS nama_wali_kelas
    FROM users u
    LEFT JOIN kelas k ON u.wali_kelas_id = k.id
    WHERE u.role = 'guru'
    ORDER BY u.nama_lengkap ASC
")->fetchAll();

$page_title = 'Pengaturan Sekolah & Wali Kelas';
include '../includes/header.php';
?>

<h4 class="fw-bold mb-3">Pengaturan Identitas Sekolah & Akun Guru</h4>

<div class="row g-4">
    <!-- Identitas Sekolah -->
    <div class="col-lg-6">
        <form method="POST" enctype="multipart/form-data" class="card border-0 shadow-sm">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="aksi" value="simpan_sekolah">
            <div class="card-header bg-white fw-bold">Identitas Kop Leger (Excel & PDF)</div>
            <div class="card-body row g-3">
                <div class="col-md-8">
                    <label class="form-label small fw-semibold">Nama Sekolah / Madrasah *</label>
                    <input type="text" name="nama_sekolah" class="form-control" value="<?= e($sekolah['nama_sekolah']) ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">NPSN</label>
                    <input type="text" name="npsn" class="form-control" value="<?= e($sekolah['npsn']) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Alamat Lengkap</label>
                    <input type="text" name="alamat" class="form-control" value="<?= e($sekolah['alamat']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Kota / Kabupaten (Titimangsa)</label>
                    <input type="text" name="kota" class="form-control" value="<?= e($sekolah['kota']) ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Tahun Ajaran Aktif</label>
                    <input type="text" name="tahun_ajaran" class="form-control" value="<?= e($sekolah['tahun_ajaran']) ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Semester</label>
                    <select name="semester" class="form-select">
                        <option value="Ganjil" <?= $sekolah['semester'] === 'Ganjil' ? 'selected' : '' ?>>Ganjil</option>
                        <option value="Genap" <?= $sekolah['semester'] === 'Genap' ? 'selected' : '' ?>>Genap</option>
                    </select>
                </div>
                <div class="col-md-7">
                    <label class="form-label small fw-semibold">Nama Kepala Sekolah *</label>
                    <input type="text" name="nama_kepsek" class="form-control" value="<?= e($sekolah['nama_kepsek']) ?>" required>
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-semibold">NIP Kepala Sekolah</label>
                    <input type="text" name="nip_kepsek" class="form-control" value="<?= e($sekolah['nip_kepsek']) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Logo Sekolah (PNG/JPG untuk Kop PDF)</label>
                    <input type="file" name="logo" class="form-control" accept=".png,.jpg,.jpeg,.webp">
                    <?php if (!empty($sekolah['logo_path'])): ?>
                        <small class="text-success">Logo aktif: <code><?= e($sekolah['logo_path']) ?></code></small>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-footer bg-white text-end">
                <button type="submit" class="btn btn-primary fw-semibold">Simpan Identitas Sekolah</button>
            </div>
        </form>
    </div>

    <!-- Akun Guru & Wali Kelas -->
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-bold">Tambah Akun Guru / Wali Kelas</div>
            <form method="POST" class="card-body row g-2">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="aksi" value="tambah_guru">
                <div class="col-md-6">
                    <input type="text" name="nama_lengkap" class="form-control form-control-sm" placeholder="Nama Lengkap & Gelar *" required>
                </div>
                <div class="col-md-6">
                    <input type="text" name="nip" class="form-control form-control-sm" placeholder="NIP (Opsional)">
                </div>
                <div class="col-md-4">
                    <input type="text" name="username" class="form-control form-control-sm" placeholder="Username *" required>
                </div>
                <div class="col-md-4">
                    <input type="password" name="password" class="form-control form-control-sm" placeholder="Password *" required>
                </div>
                <div class="col-md-4">
                    <select name="wali_kelas_id" class="form-select form-select-sm">
                        <option value="">-- Bukan Wali Kelas --</option>
                        <?php foreach ($kelas_list as $k): ?>
                            <option value="<?= $k['id'] ?>">Wali: <?= e($k['nama_kelas']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 text-end mt-2">
                    <button type="submit" class="btn btn-sm btn-success fw-semibold">+ Tambah Akun Guru</button>
                </div>
            </form>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Daftar Guru & Wali Kelas</div>
            <div class="card-body table-responsive p-0">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Nama Guru</th>
                            <th>Username</th>
                            <th>Tugas Wali Kelas</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($guru_list as $g): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($g['nama_lengkap']) ?></div>
                                <span class="text-muted">NIP: <?= e($g['nip']) ?></span>
                            </td>
                            <td><code><?= e($g['username']) ?></code></td>
                            <td>
                                <?= $g['nama_wali_kelas'] ? '<span class="badge bg-info text-dark">' . e($g['nama_wali_kelas']) . '</span>' : '-' ?>
                            </td>
                            <td class="text-end">
                                <form method="POST" onsubmit="return confirm('Hapus akun guru ini?')">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="aksi" value="hapus_guru">
                                    <input type="hidden" name="id" value="<?= $g['id'] ?>">
                                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($guru_list)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">Belum ada akun guru terdaftar.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
