<?php
require_once '../config/database.php';
require_once '../config/helpers.php';
require_role(['admin', 'guru']);

$ujian_id = (int)($_GET['ujian_id'] ?? 0);
$soal_id  = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT u.*, m.nama_mapel, k.nama_kelas FROM ujian u JOIN mapel m ON u.mapel_id = m.id JOIN kelas k ON u.kelas_id = k.id WHERE u.id = ?");
$stmt->execute([$ujian_id]);
$ujian = $stmt->fetch();

if (!$ujian) {
    set_flash('danger', 'Paket ujian tidak ditemukan.');
    header('Location: ujian_manage.php');
    exit;
}

$soal_edit = null;
if ($soal_id > 0) {
    $stmt_s = $pdo->prepare("SELECT * FROM soal WHERE id = ? AND ujian_id = ?");
    $stmt_s->execute([$soal_id, $ujian_id]);
    $soal_edit = $stmt_s->fetch();
}

// Nomor urut default otomatis untuk soal baru
$stmt_max = $pdo->prepare("SELECT COALESCE(MAX(nomor_urut), 0) + 1 FROM soal WHERE ujian_id = ?");
$stmt_max->execute([$ujian_id]);
$default_nomor = (int)$stmt_max->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $tipe_soal  = $_POST['tipe_soal'];
    $nomor_urut = (int)$_POST['nomor_urut'];
    $bobot_poin = (float)$_POST['bobot_poin'];
    $pertanyaan = trim($_POST['pertanyaan']);

    $opsi_json  = null;
    $kunci_json = null;

    if ($tipe_soal === 'pg') {
        $opsi = [];
        foreach (['A', 'B', 'C', 'D', 'E'] as $huruf) {
            $teks = trim($_POST['pg_opsi'][$huruf] ?? '');
            if ($teks !== '') {
                $opsi[$huruf] = $teks;
            }
        }
        $kunci_jwb = $_POST['pg_kunci'] ?? 'A';
        $opsi_json  = json_encode($opsi, JSON_UNESCAPED_UNICODE);
        $kunci_json = json_encode(['jawaban' => $kunci_jwb], JSON_UNESCAPED_UNICODE);

    } elseif ($tipe_soal === 'pg_kompleks') {
        $opsi = [];
        foreach (['A', 'B', 'C', 'D', 'E'] as $huruf) {
            $teks = trim($_POST['pgk_opsi'][$huruf] ?? '');
            if ($teks !== '') {
                $opsi[$huruf] = $teks;
            }
        }
        $kunci_arr = array_values($_POST['pgk_kunci'] ?? []);
        $opsi_json  = json_encode($opsi, JSON_UNESCAPED_UNICODE);
        $kunci_json = json_encode(['jawaban' => $kunci_arr], JSON_UNESCAPED_UNICODE);

    } elseif ($tipe_soal === 'menjodohkan') {
        $kiri_list  = [];
        $kanan_list = [];
        $pasangan   = [];

        $kiri_teks   = $_POST['jodoh_kiri'] ?? [];
        $kiri_target = $_POST['jodoh_pasangan'] ?? [];
        $kanan_teks  = $_POST['jodoh_kanan'] ?? [];

        foreach ($kanan_teks as $idx => $teks_r) {
            $teks_r = trim($teks_r);
            if ($teks_r !== '') {
                $r_id = 'R' . ($idx + 1);
                $kanan_list[] = ['id' => $r_id, 'teks' => $teks_r];
            }
        }

        foreach ($kiri_teks as $idx => $teks_l) {
            $teks_l = trim($teks_l);
            if ($teks_l !== '') {
                $l_id = 'L' . ($idx + 1);
                $kiri_list[] = ['id' => $l_id, 'teks' => $teks_l];
                $pasangan[$l_id] = $kiri_target[$idx] ?? 'R1';
            }
        }

        $opsi_json  = json_encode(['kiri' => $kiri_list, 'kanan' => $kanan_list], JSON_UNESCAPED_UNICODE);
        $kunci_json = json_encode(['pasangan' => $pasangan], JSON_UNESCAPED_UNICODE);

    } elseif ($tipe_soal === 'benar_salah') {
        $pernyataan_list = [];
        $jawaban_bs      = [];
        $bs_teks  = $_POST['bs_teks'] ?? [];
        $bs_kunci = $_POST['bs_kunci'] ?? [];

        foreach ($bs_teks as $idx => $teks_p) {
            $teks_p = trim($teks_p);
            if ($teks_p !== '') {
                $p_id = 'P' . ($idx + 1);
                $pernyataan_list[] = ['id' => $p_id, 'teks' => $teks_p];
                $jawaban_bs[$p_id] = (($bs_kunci[$idx] ?? 'B') === 'S') ? 'S' : 'B';
            }
        }

        $opsi_json  = json_encode(['pernyataan' => $pernyataan_list], JSON_UNESCAPED_UNICODE);
        $kunci_json = json_encode(['jawaban' => $jawaban_bs], JSON_UNESCAPED_UNICODE);

    } elseif ($tipe_soal === 'isian') {
        $raw_kunci = $_POST['isian_kunci'] ?? '';
        $parts = array_filter(array_map(fn($v) => mb_strtolower(trim($v)), explode(',', $raw_kunci)));
        $kunci_json = json_encode(['kata_kunci' => array_values($parts)], JSON_UNESCAPED_UNICODE);

    } elseif ($tipe_soal === 'essay') {
        $rubrik = trim($_POST['essay_rubrik'] ?? '');
        $kunci_json = json_encode(['rubrik' => $rubrik], JSON_UNESCAPED_UNICODE);
    }

    // Penanganan Upload Media (Gambar / Audio)
    $file_media = $soal_edit['file_media'] ?? null;
    $tipe_media = $soal_edit['tipe_media'] ?? 'none';

    if (isset($_POST['hapus_media']) && $file_media) {
        if (file_exists('../uploads/soal/' . $file_media)) {
            unlink('../uploads/soal/' . $file_media);
        }
        $file_media = null;
        $tipe_media = 'none';
    }

    if (!empty($_FILES['file_media']['name']) && $_FILES['file_media']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['file_media']['name'], PATHINFO_EXTENSION));
        $allowed_img = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $allowed_aud = ['mp3', 'ogg', 'wav'];

        if (in_array($ext, array_merge($allowed_img, $allowed_aud), true)) {
            if (!is_dir('../uploads/soal')) {
                mkdir('../uploads/soal', 0755, true);
            }
            if ($file_media && file_exists('../uploads/soal/' . $file_media)) {
                unlink('../uploads/soal/' . $file_media);
            }
            $new_name = uniqid('soal_', true) . '.' . $ext;
            move_uploaded_file($_FILES['file_media']['tmp_name'], '../uploads/soal/' . $new_name);
            $file_media = $new_name;
            $tipe_media = in_array($ext, $allowed_img, true) ? 'gambar' : 'audio';
        }
    }

    if ($soal_edit) {
        $stmt_upd = $pdo->prepare("
            UPDATE soal SET nomor_urut=?, tipe_soal=?, pertanyaan=?, file_media=?, tipe_media=?, opsi_json=?, kunci_json=?, bobot_poin=?
            WHERE id=? AND ujian_id=?
        ");
        $stmt_upd->execute([$nomor_urut, $tipe_soal, $pertanyaan, $file_media, $tipe_media, $opsi_json, $kunci_json, $bobot_poin, $soal_id, $ujian_id]);
        set_flash('success', 'Perubahan soal berhasil disimpan.');
    } else {
        $stmt_ins = $pdo->prepare("
            INSERT INTO soal (ujian_id, nomor_urut, tipe_soal, pertanyaan, file_media, tipe_media, opsi_json, kunci_json, bobot_poin)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt_ins->execute([$ujian_id, $nomor_urut, $tipe_soal, $pertanyaan, $file_media, $tipe_media, $opsi_json, $kunci_json, $bobot_poin]);
        set_flash('success', 'Butir soal baru berhasil ditambahkan.');
    }

    header("Location: bank_soal.php?ujian_id={$ujian_id}");
    exit;
}

// Persiapkan data awal untuk mode Edit
$cur_tipe  = $soal_edit['tipe_soal'] ?? 'pg';
$cur_opsi  = json_decode($soal_edit['opsi_json'] ?? 'null', true) ?: [];
$cur_kunci = json_decode($soal_edit['kunci_json'] ?? 'null', true) ?: [];

$page_title = ($soal_edit ? 'Edit Soal' : 'Tambah Soal') . ' - ' . $ujian['judul_ujian'];
include '../includes/header.php';
?>

<div class="mb-3">
    <a href="bank_soal.php?ujian_id=<?= $ujian_id ?>" class="text-decoration-none small"><i class="bi bi-arrow-left"></i> Kembali ke Bank Soal</a>
    <h4 class="fw-bold mb-0 mt-1"><?= $soal_edit ? 'Edit Butir Soal' : 'Tambah Butir Soal Baru' ?></h4>
    <small class="text-muted"><?= e($ujian['judul_ujian']) ?> &bull; <?= e($ujian['nama_mapel']) ?> (<?= e($ujian['nama_kelas']) ?>)</small>
</div>

<form method="POST" enctype="multipart/form-data" class="card border-0 shadow-sm">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <div class="card-body p-4">
        <div class="row g-3 mb-4">
            <div class="col-md-5">
                <label class="form-label fw-semibold">Tipe Soal *</label>
                <select name="tipe_soal" id="selectTipeSoal" class="form-select border-primary fw-semibold" onchange="gantiFormTipe()">
                    <option value="pg" <?= $cur_tipe === 'pg' ? 'selected' : '' ?>>1. Pilihan Ganda (PG Tunggal)</option>
                    <option value="pg_kompleks" <?= $cur_tipe === 'pg_kompleks' ? 'selected' : '' ?>>2. Pilihan Ganda Kompleks (Multi Jawaban)</option>
                    <option value="menjodohkan" <?= $cur_tipe === 'menjodohkan' ? 'selected' : '' ?>>3. Menjodohkan (Matching)</option>
                    <option value="benar_salah" <?= $cur_tipe === 'benar_salah' ? 'selected' : '' ?>>4. Benar / Salah (Majemuk)</option>
                    <option value="isian" <?= $cur_tipe === 'isian' ? 'selected' : '' ?>>5. Isian Singkat (Auto-Grading)</option>
                    <option value="essay" <?= $cur_tipe === 'essay' ? 'selected' : '' ?>>6. Essay / Uraian (Koreksi Guru)</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">Nomor Urut</label>
                <input type="number" name="nomor_urut" class="form-control" value="<?= (int)($soal_edit['nomor_urut'] ?? $default_nomor) ?>" min="1" required>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-semibold">Bobot Poin Butir Soal</label>
                <input type="number" step="0.01" name="bobot_poin" class="form-control" value="<?= e($soal_edit['bobot_poin'] ?? '1.00') ?>" min="0.1" required>
            </div>

            <div class="col-12">
                <label class="form-label fw-semibold">Pertanyaan / Stimulus Soal *</label>
                <textarea name="pertanyaan" class="form-control" rows="4" placeholder="Tuliskan pertanyaan soal di sini. Gunakan $...$ untuk rumus matematika LaTeX, contoh: $\frac{1}{2}x^2$" required><?= e($soal_edit['pertanyaan'] ?? '') ?></textarea>
            </div>

            <div class="col-md-6">
                <label class="form-label fw-semibold">Media Pendukung (Gambar / Audio Listening — Opsional)</label>
                <input type="file" name="file_media" class="form-control" accept=".jpg,.jpeg,.png,.webp,.gif,.mp3,.ogg,.wav">
                <small class="text-muted">Mendukung JPG, PNG, WEBP, atau MP3/OGG untuk soal listening.</small>
            </div>
            <?php if (!empty($soal_edit['file_media'])): ?>
                <div class="col-md-6 d-flex align-items-center">
                    <div class="border rounded p-2 bg-light w-100 d-flex justify-content-between align-items-center">
                        <span class="small"><i class="bi bi-paperclip"></i> File aktif: <code><?= e($soal_edit['file_media']) ?></code></span>
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" name="hapus_media" id="hapusMedia">
                            <label class="form-check-label small text-danger" for="hapusMedia">Hapus file</label>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <hr>

        <!-- PANEL 1: PILIHAN GANDA TUNGGAL -->
        <div id="panel-pg" class="panel-tipe d-none">
            <h6 class="fw-bold text-primary mb-3">Opsi Jawaban & Kunci (Pilihan Ganda Tunggal)</h6>
            <?php foreach (['A', 'B', 'C', 'D', 'E'] as $huruf):
                $val_opsi = ($cur_tipe === 'pg') ? ($cur_opsi[$huruf] ?? '') : '';
                $checked  = ($cur_tipe === 'pg' && ($cur_kunci['jawaban'] ?? 'A') === $huruf) || ($cur_tipe !== 'pg' && $huruf === 'A');
            ?>
            <div class="input-group mb-2">
                <div class="input-group-text bg-light">
                    <input class="form-check-input mt-0 me-2" type="radio" name="pg_kunci" value="<?= $huruf ?>" <?= $checked ? 'checked' : '' ?>>
                    <strong><?= $huruf ?></strong>
                </div>
                <input type="text" name="pg_opsi[<?= $huruf ?>]" class="form-control" value="<?= e($val_opsi) ?>" placeholder="Teks pilihan <?= $huruf ?> <?= $huruf === 'E' ? '(Kosongkan jika hanya sampai D)' : '' ?>">
            </div>
            <?php endforeach; ?>
            <small class="text-muted">Pilih tombol bulat di sisi kiri untuk menandai satu jawaban benar.</small>
        </div>

        <!-- PANEL 2: PILIHAN GANDA KOMPLEKS -->
        <div id="panel-pg_kompleks" class="panel-tipe d-none">
            <h6 class="fw-bold text-info mb-3">Opsi Jawaban & Kunci (Pilihan Ganda Kompleks — Centang Semua Jawaban Benar)</h6>
            <?php foreach (['A', 'B', 'C', 'D', 'E'] as $huruf):
                $val_opsi = ($cur_tipe === 'pg_kompleks') ? ($cur_opsi[$huruf] ?? '') : '';
                $checked  = ($cur_tipe === 'pg_kompleks' && in_array($huruf, $cur_kunci['jawaban'] ?? [], true));
            ?>
            <div class="input-group mb-2">
                <div class="input-group-text bg-light">
                    <input class="form-check-input mt-0 me-2" type="checkbox" name="pgk_kunci[]" value="<?= $huruf ?>" <?= $checked ? 'checked' : '' ?>>
                    <strong><?= $huruf ?></strong>
                </div>
                <input type="text" name="pgk_opsi[<?= $huruf ?>]" class="form-control" value="<?= e($val_opsi) ?>" placeholder="Teks pilihan <?= $huruf ?>">
            </div>
            <?php endforeach; ?>
            <small class="text-muted">Centang lebih dari satu kotak di sebelah kiri sebagai kunci jawaban benar.</small>
        </div>

        <!-- PANEL 3: MENJODOHKAN -->
        <div id="panel-menjodohkan" class="panel-tipe d-none">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold text-warning-emphasis mb-0">Pasangan Item Menjodohkan</h6>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="tambahKananJodoh()">+ Tambah Pilihan Kanan</button>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="tambahKiriJodoh()">+ Tambah Premis Kiri</button>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-md-5">
                    <label class="form-label small fw-bold">Daftar Pilihan Jawaban (Sisi Kanan)</label>
                    <div id="container-kanan"></div>
                </div>
                <div class="col-md-7">
                    <label class="form-label small fw-bold">Daftar Premis (Sisi Kiri) & Pasangan Benarnya</label>
                    <div id="container-kiri"></div>
                </div>
            </div>
        </div>

        <!-- PANEL 4: BENAR / SALAH MAJEMUK -->
        <div id="panel-benar_salah" class="panel-tipe d-none">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold text-secondary mb-0">Daftar Pernyataan Benar / Salah</h6>
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="tambahBarisBS()">+ Tambah Pernyataan</button>
            </div>
            <div id="container-bs"></div>
        </div>

        <!-- PANEL 5: ISIAN SINGKAT -->
        <div id="panel-isian" class="panel-tipe d-none">
            <h6 class="fw-bold text-dark mb-2">Kata Kunci Jawaban Isian Singkat</h6>
            <input type="text" name="isian_kunci" class="form-control"
                   value="<?= e(($cur_tipe === 'isian') ? implode(', ', $cur_kunci['kata_kunci'] ?? []) : '') ?>"
                   placeholder="Contoh: soekarno, ir. soekarno, ir soekarno">
            <small class="text-muted">Pisahkan beberapa variasi jawaban yang dianggap benar dengan tanda koma (<code>,</code>). Pencocokan tidak membedakan huruf besar/kecil.</small>
        </div>

        <!-- PANEL 6: ESSAY / URAIAN -->
        <div id="panel-essay" class="panel-tipe d-none">
            <h6 class="fw-bold text-success mb-2">Pedoman Penskoran / Rubrik Koreksi Guru</h6>
            <textarea name="essay_rubrik" class="form-control" rows="4" placeholder="Tuliskan poin-poin jawaban ideal sebagai acuan guru saat mengoreksi jawaban essay siswa..."><?= e(($cur_tipe === 'essay') ? ($cur_kunci['rubrik'] ?? '') : '') ?></textarea>
        </div>

        <div class="mt-4 pt-3 border-top d-flex justify-content-end gap-2">
            <a href="bank_soal.php?ujian_id=<?= $ujian_id ?>" class="btn btn-light">Batal</a>
            <button type="submit" class="btn btn-primary px-4 fw-semibold">
                <i class="bi bi-save me-1"></i>Simpan Butir Soal
            </button>
        </div>
    </div>
</form>

<script>
const existingTipe  = <?= json_encode($cur_tipe) ?>;
const existingOpsi  = <?= json_encode($cur_opsi) ?>;
const existingKunci = <?= json_encode($cur_kunci) ?>;

function gantiFormTipe() {
    const tipe = document.getElementById('selectTipeSoal').value;
    document.querySelectorAll('.panel-tipe').forEach(el => el.classList.add('d-none'));
    const target = document.getElementById('panel-' + tipe);
    if (target) target.classList.remove('d-none');
}

// --- Dinamis Menjodohkan ---
function renderDropdownKanan(selectedVal = 'R1') {
    const kananInputs = document.querySelectorAll('.input-jodoh-kanan');
    let html = '';
    kananInputs.forEach((inp, idx) => {
        const kode = 'R' + (idx + 1);
        const label = inp.value.trim() ? `${kode} - ${inp.value.trim().substring(0, 30)}` : kode;
        html += `<option value="${kode}" ${selectedVal === kode ? 'selected' : ''}>${label}</option>`;
    });
    return html;
}

function refreshSemuaDropdownJodoh() {
    document.querySelectorAll('.select-jodoh-pasangan').forEach(sel => {
        const cur = sel.value || sel.dataset.selected || 'R1';
        sel.innerHTML = renderDropdownKanan(cur);
    });
}

function tambahKananJodoh(teks = '') {
    const container = document.getElementById('container-kanan');
    const idx = container.children.length + 1;
    const div = document.createElement('div');
    div.className = 'input-group input-group-sm mb-2';
    div.innerHTML = `
        <span class="input-group-text fw-bold">R${idx}</span>
        <input type="text" name="jodoh_kanan[]" class="form-control input-jodoh-kanan" value="${teks.replace(/"/g, '&quot;')}" placeholder="Pilihan kanan ${idx}" oninput="refreshSemuaDropdownJodoh()">
        <button type="button" class="btn btn-outline-danger" onclick="this.parentElement.remove(); reindexJodoh();"><i class="bi bi-x"></i></button>
    `;
    container.appendChild(div);
    refreshSemuaDropdownJodoh();
}

function tambahKiriJodoh(teks = '', pasangan = 'R1') {
    const container = document.getElementById('container-kiri');
    const idx = container.children.length + 1;
    const div = document.createElement('div');
    div.className = 'input-group input-group-sm mb-2';
    div.innerHTML = `
        <span class="input-group-text fw-bold">L${idx}</span>
        <input type="text" name="jodoh_kiri[]" class="form-control" value="${teks.replace(/"/g, '&quot;')}" placeholder="Premis kiri ${idx}">
        <select name="jodoh_pasangan[]" class="form-select select-jodoh-pasangan" style="max-width: 170px;" data-selected="${pasangan}">
            ${renderDropdownKanan(pasangan)}
        </select>
        <button type="button" class="btn btn-outline-danger" onclick="this.parentElement.remove();"><i class="bi bi-x"></i></button>
    `;
    container.appendChild(div);
}

function reindexJodoh() {
    document.querySelectorAll('#container-kanan .input-group-text').forEach((el, idx) => el.textContent = 'R' + (idx + 1));
    refreshSemuaDropdownJodoh();
}

// --- Dinamis Benar / Salah ---
function tambahBarisBS(teks = '', kunci = 'B') {
    const container = document.getElementById('container-bs');
    const idx = container.children.length;
    const div = document.createElement('div');
    div.className = 'input-group mb-2';
    div.innerHTML = `
        <span class="input-group-text fw-bold">P${idx + 1}</span>
        <input type="text" name="bs_teks[]" class="form-control" value="${teks.replace(/"/g, '&quot;')}" placeholder="Tulis butir pernyataan...">
        <select name="bs_kunci[]" class="form-select" style="max-width: 130px;">
            <option value="B" ${kunci === 'B' ? 'selected' : ''}>Benar</option>
            <option value="S" ${kunci === 'S' ? 'selected' : ''}>Salah</option>
        </select>
        <button type="button" class="btn btn-outline-danger" onclick="this.parentElement.remove();"><i class="bi bi-trash"></i></button>
    `;
    container.appendChild(div);
}

// Inisialisasi saat halaman dimuat
document.addEventListener('DOMContentLoaded', () => {
    gantiFormTipe();

    if (existingTipe === 'menjodohkan' && existingOpsi.kanan) {
        existingOpsi.kanan.forEach(r => tambahKananJodoh(r.teks));
        (existingOpsi.kiri || []).forEach(l => {
            const target = (existingKunci.pasangan && existingKunci.pasangan[l.id]) ? existingKunci.pasangan[l.id] : 'R1';
            tambahKiriJodoh(l.teks, target);
        });
    } else {
        tambahKananJodoh(); tambahKananJodoh(); tambahKananJodoh();
        tambahKiriJodoh('', 'R1'); tambahKiriJodoh('', 'R2');
    }

    if (existingTipe === 'benar_salah' && existingOpsi.pernyataan) {
        existingOpsi.pernyataan.forEach(p => {
            const k = (existingKunci.jawaban && existingKunci.jawaban[p.id]) ? existingKunci.jawaban[p.id] : 'B';
            tambahBarisBS(p.teks, k);
        });
    } else {
        tambahBarisBS('', 'B');
        tambahBarisBS('', 'S');
    }
});
</script>

<?php include '../includes/footer.php'; ?>
