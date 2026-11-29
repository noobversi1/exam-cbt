# Aplikasi Ujian Berbasis Komputer (CBT) Multi-Tipe Soal & Leger Raport

![PHP](https://img.shields.io/badge/PHP-%3E%3D8.0-777BB4?style=flat-square&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL%20%2F%20MariaDB-Database-4479A1?style=flat-square&logo=mysql&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?style=flat-square&logo=bootstrap&logoColor=white)
![License](https://img.shields.io/badge/License-MIT-green?style=flat-square)

Aplikasi **Computer-Based Test (CBT)** berbasis web yang ringan dan responsif untuk sekolah maupun madrasah. Dirancang mendukung **6 tipe soal standar asesmen / AKM**, penilaian otomatis maupun koreksi manual essay, penyimpanan jawaban *real-time* (AJAX), serta rekapitulasi nilai dalam **2 format leger** (Leger Rincian Per Mata Pelajaran dan Leger Gabungan Lintas Mata Pelajaran ala Raport) yang dapat diekspor ke **Excel (`.xlsx`)** dan **PDF siap cetak**.

---

## Fitur Utama

### 1. Dukungan 6 Tipe Soal (Standar AKM)
Konfigurasi opsi dan kunci jawaban disimpan dalam format JSON terstruktur sehingga satu bank soal dapat menampung enam variasi tipe soal sekaligus:
* **Pilihan Ganda (PG) Tunggal:** Koreksi otomatis (*auto-grading*) dengan fitur acak urutan opsi (A–E).
* **Pilihan Ganda Kompleks:** Mendukung lebih dari satu jawaban benar (*checkbox*) dengan perhitungan skor penuh maupun parsial.
* **Menjodohkan (*Matching*):** Memasangkan daftar pernyataan/premis di sisi kiri dengan pilihan jawaban di sisi kanan, dinilai otomatis berdasarkan jumlah pasangan yang tepat.
* **Benar / Salah (Majemuk):** Beberapa butir pernyataan dalam satu nomor soal yang dinilai secara otomatis per baris.
* **Isian Singkat:** Pencocokan otomatis berbasis daftar kata kunci jawaban (toleran terhadap huruf besar/kecil dan spasi berlebih).
* **Essay / Uraian:** Dilengkapi modul **Koreksi Manual Guru** dengan pedoman rubrik, input skor per butir, dan catatan umpan balik yang langsung mengakumulasi ulang nilai akhir siswa.

### 2. Sistem Penilaian Fleksibel
* **Dua Mode Perhitungan Nilai:**
  * `bobot_tipe`: Nilai akhir dihitung berdasarkan persentase bobot tiap tipe soal (total 100%).
  * `poin_maksimal`: Nilai akhir dihitung dari rasio total poin diperoleh terhadap poin maksimal, dikonversi ke skala `0–100`.
* **Predikat & Ketuntasan Otomatis:** Konversi predikat (`A`, `B`, `C`, `D`) dan status **Tuntas / Remedial** secara otomatis berdasarkan KKM masing-masing mata pelajaran.

### 3. Antarmuka Ujian Siswa (*Real-Time* & Aman)
* **Auto-Save Jawaban (AJAX):** Jawaban pilihan tersimpan instan saat diklik, sedangkan jawaban teks (isian/essay) tersimpan otomatis dengan *debounce* 700ms.
* **Timer Server-Side:** Hitung mundur berbasis waktu server dan pengumpulan otomatis (*auto-submit*) ketika durasi ujian berakhir.
* **Pengacakan Deterministik:** Pengacakan urutan soal dan opsi jawaban menggunakan *seed* sesi peserta sehingga urutan tetap konsisten meskipun halaman dimuat ulang (*refresh*).
* **Navigasi Soal & Penanda Ragu-Ragu:** Panel nomor soal interaktif dengan indikator warna untuk status *Sudah Dijawab*, *Ragu-Ragu*, dan *Belum Dijawab*.
* **Dukungan Media & Rumus:** Mendukung penyisipan gambar, audio (*listening*), serta rendering rumus matematika/eksakta menggunakan **MathJax 3**.
* **Manajemen Sesi & Keamanan:** Token ujian dinamis, proteksi CSRF (`csrf_token`), PDO *prepared statements*, serta fitur **Reset Login** oleh admin/proktor apabila siswa berpindah perangkat.

### 4. Leger Nilai & Export Excel / PDF
* **Leger Rincian Per Mata Pelajaran (`leger_mapel.php`):** Menampilkan rincian skor per tipe soal (PG, PG Kompleks, Menjodohkan, B/S, Isian, Essay), Nilai Akhir, Predikat, Keterangan KKM, dan Peringkat Kelas.
* **Leger Gabungan Lintas Mapel ala Raport (`leger_raport.php`):** Menampilkan matriks nilai seluruh mata pelajaran dalam satu kelas lengkap dengan kolom **Jumlah Nilai**, **Rata-Rata**, **Nilai Tertinggi/Terendah**, dan **Peringkat Kelas**.
* **Export Excel (`.xlsx`):** Menggunakan `PhpSpreadsheet` dengan rumus Excel aktif (`SUM`, `AVERAGE`, `MAX`, `MIN`, `RANK`, `IF`) sehingga siap diolah lebih lanjut.
* **Export PDF Siap Cetak:** Menggunakan `Dompdf` berformat kertas **A4 Landscape**, lengkap dengan kop sekolah dinamis (termasuk logo) dan blok tanda tangan Kepala Sekolah serta Wali Kelas / Guru Mapel.

### 5. Web Installer Otomatis & Pagination
* **Auto-Installer (`install.php`):** Mendeteksi instalasi pertama secara otomatis, membuat database beserta seluruh 9 tabel, menyimpan identitas sekolah, membuat akun Administrator pertama, menulis `config/database.php`, dan menghapus `install.php` secara otomatis setelah selesai.
* **Pagination Terpadu:** Helper navigasi halaman (`paginate_query`, `paginate_array`, `render_pagination`) pada seluruh daftar data master, bank soal, koreksi essay, jadwal siswa, maupun tabel leger dengan tetap mempertahankan parameter filter.

---

## Teknologi & Persyaratan Sistem

* **PHP:** Versi `>= 8.0` (ekstensi wajib: `pdo_mysql`, `mbstring`, `gd`, `zip`, `xml`)
* **Database:** MySQL `5.7+` atau MariaDB `10.3+`
* **Dependency Manager:** Composer
* **Library Backend (Composer):**
  * `phpoffice/phpspreadsheet` (`^2.1`)
  * `dompdf/dompdf` (`^3.0`)
* **Frontend (CDN):** Bootstrap `5.3.3`, Bootstrap Icons `1.11.3`, MathJax `3`

---

## Struktur Direktori Proyek

```text
cbt-sekolah/
├── admin/
│   ├── bank_soal.php         # Daftar & pratinjau butir soal per paket ujian
│   ├── dashboard.php         # Statistik ringkas & monitoring ujian real-time
│   ├── export_excel.php      # Generator laporan .xlsx (PhpSpreadsheet)
│   ├── export_pdf.php        # Generator laporan .pdf siap cetak (Dompdf)
│   ├── koreksi_essay.php     # Modul penilaian manual jawaban uraian siswa
│   ├── leger_mapel.php       # Leger 1: Rincian skor per tipe soal & mapel
│   ├── leger_raport.php      # Leger 2: Gabungan lintas mapel dalam 1 tabel
│   ├── master_kelas.php      # CRUD Data Kelas & Wali Kelas
│   ├── master_mapel.php      # CRUD Mata Pelajaran, KKM, & urutan raport
│   ├── master_siswa.php      # CRUD Siswa, Import massal CSV, & Reset Login
│   ├── pengaturan.php        # Pengaturan identitas sekolah, kepala sekolah, & kop
│   ├── soal_form.php         # Editor dinamis untuk 6 tipe soal
│   └── ujian_manage.php      # Pengaturan jadwal, token, & bobot tipe soal
├── assets/
│   ├── css/
│   │   └── custom.css        # Gaya tambahan antarmuka ujian & cetak
│   └── js/
│       └── cbt-exam.js       # Logika timer, navigasi soal, & auto-save AJAX
├── config/
│   ├── database.php          # Koneksi PDO MySQL (dibuat otomatis oleh installer)
│   ├── helpers.php           # Autentikasi, CSRF, format nilai, & helper pagination
│   ├── leger_helper.php      # Engine kalkulasi leger mapel, raport, & peringkat
│   └── scoring.php           # Engine auto-grading & rekalkulasi skor peserta
├── includes/
│   ├── footer.php            # Script JS global Bootstrap
│   ├── header.php            # Template HTML, Bootstrap 5, & konfigurasi MathJax
│   └── sidebar.php           # Navigasi menu dinamis berdasarkan role
├── siswa/
│   ├── ajax_simpan.php       # Endpoint penyimpanan jawaban real-time (JSON)
│   ├── dashboard.php         # Daftar ujian aktif & validasi token peserta
│   ├── ujian_mulai.php       # Lembar kerja CBT responsif 6 tipe soal
│   └── ujian_selesai.php     # Finalisasi sesi & kalkulasi skor otomatis
├── uploads/
│   ├── kop/                  # Penyimpanan logo sekolah/madrasah
│   └── soal/                 # Penyimpanan gambar & audio pendukung soal
├── vendor/                   # Library hasil instalasi Composer
├── composer.json             # Daftar dependensi PHP
├── database_cbt.sql          # Skema SQL cadangan (9 tabel)
├── index.php                 # Halaman Login tunggal (Admin, Guru, Siswa)
├── install.php               # Web installer otomatis (terhapus setelah instalasi)
└── logout.php                # Penghapusan sesi & reset status login siswa

Panduan Instalasi
1. Clone Repository
git clone [https://github.com/username-anda/cbt-sekolah.git](https://github.com/username-anda/cbt-sekolah.git)
cd cbt-sekolah

2. Install Dependensi Composer
Jalankan perintah berikut pada direktori utama proyek untuk memasang PhpSpreadsheet dan Dompdf:
composer install

3. Jalankan Web Installer Otomatis
 * Pastikan file config/database.php belum ada (jika baru di-clone, file ini memang belum tersedia).
 * Buka alamat aplikasi melalui browser (misalnya: http://localhost/cbt-sekolah/).
 * Sistem akan otomatis mengarahkan Anda ke halaman install.php.
 * Isi formulir instalasi yang meliputi:
   * Konfigurasi Database: Host, Port, Nama Database (otomatis dibuat jika belum ada), Username, dan Password MySQL.
   * Identitas Sekolah / Madrasah: Nama sekolah, kota, kepala sekolah, tahun ajaran, dan semester.
   * Akun Administrator Pertama: Nama lengkap, username, dan password admin.
 * Klik Mulai Instalasi Sekarang. Setelah berhasil, sistem akan membuat seluruh 9 tabel database, menulis file config/database.php, dan menghapus install.php secara otomatis.
> Alternatif Instalasi Manual: Jika ingin mengimpor database secara manual, jalankan skrip database_cbt.sql ke MySQL/MariaDB dan sesuaikan kredensial koneksi pada config/database.php (akun bawaan manual: username admin, password password).
> 
4. Pengaturan Izin Folder (Linux / VPS / Hosting)
Pastikan direktori uploads/ memiliki izin tulis agar unggahan gambar soal, audio listening, dan logo kop sekolah berjalan lancar:
chmod -R 755 uploads/

Skema Database & Struktur JSON Soal
Daftar Tabel Database (db_cbt_sekolah)
 * pengaturan_sekolah — Identitas sekolah/madrasah, kepala sekolah, tahun ajaran, semester, dan logo.
 * kelas — Data rombongan belajar, tingkat, dan jurusan.
 * users — Akun Administrator, Guru Mata Pelajaran, dan penugasan Wali Kelas.
 * mapel — Data mata pelajaran, kode mapel, KKM, dan urutan kolom pada leger raport.
 * siswa — Data peserta didik, NIS/NISN, kelas, akun login, dan status sesi (is_login).
 * ujian — Paket ujian, jadwal pelaksanaan, durasi, token, opsi acak, dan konfigurasi bobot 6 tipe soal.
 * soal — Bank soal multi-tipe beserta path media, opsi_json, kunci_json, dan bobot poin.
 * ujian_peserta — Sesi pengerjaan siswa, rincian skor per tipe soal, nilai akhir, dan status koreksi essay.
 * jawaban_siswa — Detail jawaban per butir soal, status ragu-ragu, skor per butir, dan catatan guru.
Format JSON pada Tabel soal
| Tipe Soal | Contoh opsi_json | Contoh kunci_json |
|---|---|---|
| pg | {"A":"Jakarta","B":"Bandung","C":"Surabaya","D":"Medan"} | {"jawaban":"A"} |
| pg_kompleks | {"A":"2","B":"3","C":"4","D":"5"} | {"jawaban":["A","B","D"]} |
| menjodohkan | {"kiri":[{"id":"L1","teks":"Jantung"}],"kanan":[{"id":"R1","teks":"Peredaran Darah"}]} | {"pasangan":{"L1":"R1"}} |
| benar_salah | {"pernyataan":[{"id":"P1","teks":"Air mendidih pada 100°C"}]} | {"jawaban":{"P1":"B"}} |
| isian | null | {"kata_kunci":["soekarno","ir. soekarno"]} |
| essay | null | {"rubrik":"Menyebutkan 3 faktor utama beserta penjelasannya."} |
Peran Pengguna (Role)
 * Administrator (admin): Mengelola data master (kelas, mata pelajaran, siswa, import CSV, reset login peserta), mengatur identitas sekolah dan wali kelas, membuat paket ujian, mengelola bank soal, mengoreksi essay, serta mencetak leger per mapel dan leger raport gabungan.
 * Guru (guru): Mengelola paket ujian dan bank soal pada kelas/mata pelajaran yang diampu, melakukan koreksi manual soal essay, serta melihat dan mengekspor leger nilai.
 * Siswa (siswa): Melihat jadwal ujian aktif sesuai kelas, memasukkan token ujian, mengerjakan soal CBT dengan fitur auto-save dan navigasi nomor, serta melihat nilai akhir (jika diaktifkan oleh guru/admin).
Lisensi
Proyek ini bersifat terbuka (open-source) dan dapat digunakan maupun dikembangkan lebih lanjut sesuai kebutuhan institusi pendidikan Anda.

Anda dapat langsung menyalin seluruh isi blok di atas ke dalam file `README.md` di repositori GitHub Anda, lalu menyesuaikan URL *clone* pada bagian panduan instalasi sesuai dengan alamat repositori akun GitHub Anda[span_0](start_span)[span_0](end_span)[span_1](start_span)[span_1](end_span)[span_2](start_span)[span_2](end_span).

