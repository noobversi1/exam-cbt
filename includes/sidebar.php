<?php
$current_page = basename($_SERVER['PHP_SELF']);
$role = $_SESSION['role'] ?? '';
?>
<nav class="col-md-3 col-lg-2 d-md-block sidebar collapse p-3">
    <div class="d-flex align-items-center mb-3 pb-3 border-bottom border-secondary">
        <i class="bi bi-laptop fs-4 text-info me-2"></i>
        <div>
            <div class="fw-bold lh-1">EXAM CBT</div>
            <small class="text-secondary"><?= e(strtoupper($role)) ?></small>
        </div>
    </div>

    <ul class="nav flex-column">
        <li class="nav-item">
            <a class="nav-link <?= $current_page === 'dashboard.php' ? 'active' : '' ?>" href="dashboard.php">
                <i class="bi bi-speedometer2 me-2"></i>Dashboard
            </a>
        </li>

        <?php if ($role === 'admin'): ?>
            <div class="sidebar-heading">Master Data</div>
            <li class="nav-item">
                <a class="nav-link <?= $current_page === 'master_kelas.php' ? 'active' : '' ?>" href="master_kelas.php">
                    <i class="bi bi-building me-2"></i>Data Kelas
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $current_page === 'master_mapel.php' ? 'active' : '' ?>" href="master_mapel.php">
                    <i class="bi bi-book me-2"></i>Mata Pelajaran
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $current_page === 'master_siswa.php' ? 'active' : '' ?>" href="master_siswa.php">
                    <i class="bi bi-people me-2"></i>Data Siswa
                </a>
            </li>
        <?php endif; ?>

        <div class="sidebar-heading">Asesmen & Soal</div>
        <li class="nav-item">
            <a class="nav-link <?= in_array($current_page, ['ujian_manage.php', 'bank_soal.php', 'soal_form.php']) ? 'active' : '' ?>" href="ujian_manage.php">
                <i class="bi bi-journal-text me-2"></i>Ujian & Bank Soal
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $current_page === 'koreksi_essay.php' ? 'active' : '' ?>" href="koreksi_essay.php">
                <i class="bi bi-pencil-square me-2"></i>Koreksi Essay
            </a>
        </li>

        <div class="sidebar-heading">Leger & Raport</div>
        <li class="nav-item">
            <a class="nav-link <?= $current_page === 'leger_mapel.php' ? 'active' : '' ?>" href="leger_mapel.php">
                <i class="bi bi-table me-2"></i>Leger Per Mapel
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $current_page === 'leger_raport.php' ? 'active' : '' ?>" href="leger_raport.php">
                <i class="bi bi-file-earmark-spreadsheet me-2"></i>Leger Raport Gabungan
            </a>
        </li>

        <hr class="border-secondary my-3">
        <li class="nav-item">
            <a class="nav-link text-danger" href="../logout.php" onclick="return confirm('Keluar dari aplikasi?')">
                <i class="bi bi-box-arrow-left me-2"></i>Keluar (<?= e($_SESSION['nama_lengkap'] ?? '') ?>)
            </a>
        </li>
    </ul>
</nav>
