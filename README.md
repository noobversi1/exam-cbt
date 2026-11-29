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
