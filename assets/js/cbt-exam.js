let currentIdx = 0;
let sisaDetik = window.CBT_CONFIG.sisaDetik;
let debounceTimers = {};

function formatWaktu(detik) {
    if (detik < 0) detik = 0;
    const jam = Math.floor(detik / 3600);
    const menit = Math.floor((detik % 3600) / 60);
    const sisa = detik % 60;
    return [jam, menit, sisa].map(v => String(v).padStart(2, '0')).join(':');
}

function mulaiTimer() {
    const el = document.getElementById('timerDisplay');
    el.textContent = formatWaktu(sisaDetik);

    const interval = setInterval(() => {
        sisaDetik--;
        el.textContent = formatWaktu(sisaDetik);

        if (sisaDetik <= 300) {
            el.classList.add('animate-pulse');
        }

        if (sisaDetik <= 0) {
            clearInterval(interval);
            alert('Waktu ujian telah habis! Jawaban Anda akan dikumpulkan secara otomatis.');
            document.getElementById('formSelesaiUjian').submit();
        }
    }, 1000);
}

function pindahSoal(targetIdx) {
    if (targetIdx < 0 || targetIdx >= window.CBT_CONFIG.totalSoal) return;

    document.getElementById(`soal-card-${currentIdx}`).classList.remove('active');
    document.getElementById(`nav-btn-${currentIdx}`).classList.remove('current');

    currentIdx = targetIdx;

    document.getElementById(`soal-card-${currentIdx}`).classList.add('active');
    document.getElementById(`nav-btn-${currentIdx}`).classList.add('current');
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function kumpulkanDataSoal(cardEl) {
    const tipe = cardEl.dataset.tipe;
    const soalId = parseInt(cardEl.dataset.soalId, 10);
    const ragu = cardEl.querySelector('.check-ragu').checked ? 1 : 0;
    let payloadJawaban = null;
    let terisi = false;

    if (tipe === 'pg') {
        const checked = cardEl.querySelector('input[type="radio"]:checked');
        if (checked) {
            payloadJawaban = { jawaban: checked.value };
            terisi = true;
        }
    } else if (tipe === 'pg_kompleks') {
        const checkedList = Array.from(cardEl.querySelectorAll('input[type="checkbox"].input-jawaban:checked')).map(el => el.value);
        if (checkedList.length > 0) {
            payloadJawaban = { jawaban: checkedList };
            terisi = true;
        }
    } else if (tipe === 'menjodohkan') {
        const selects = cardEl.querySelectorAll('.input-jodoh');
        const pasangan = {};
        let adaTerpilih = false;
        selects.forEach(sel => {
            if (sel.value !== '') {
                pasangan[sel.dataset.kiriId] = sel.value;
                adaTerpilih = true;
            }
        });
        if (adaTerpilih) {
            payloadJawaban = { pasangan: pasangan };
            terisi = true;
        }
    } else if (tipe === 'benar_salah') {
        const radios = cardEl.querySelectorAll('.input-bs:checked');
        const jawabanBs = {};
        radios.forEach(rad => {
            jawabanBs[rad.dataset.pid] = rad.value;
        });
        if (Object.keys(jawabanBs).length > 0) {
            payloadJawaban = { jawaban: jawabanBs };
            terisi = true;
        }
    } else if (tipe === 'isian') {
        const val = cardEl.querySelector('.input-isian').value.trim();
        if (val !== '') {
            payloadJawaban = { jawaban: val };
            terisi = true;
        }
    } else if (tipe === 'essay') {
        const val = cardEl.querySelector('.input-essay').value.trim();
        if (val !== '') {
            payloadJawaban = { jawaban: val };
            terisi = true;
        }
    }

    // Perbarui warna tombol navigasi nomor
    const idx = cardEl.dataset.index;
    const navBtn = document.getElementById(`nav-btn-${idx}`);
    navBtn.classList.remove('btn-success', 'btn-warning', 'btn-outline-secondary', 'text-dark');
    if (ragu === 1) {
        navBtn.classList.add('btn-warning', 'text-dark');
    } else if (terisi) {
        navBtn.classList.add('btn-success');
    } else {
        navBtn.classList.add('btn-outline-secondary');
    }

    return { soalId, jawaban: payloadJawaban, ragu };
}

function kirimAutoSave(cardEl) {
    const statusEl = document.getElementById('statusSimpan');
    statusEl.className = 'badge bg-warning-subtle text-warning-emphasis small';
    statusEl.innerHTML = '<i class="bi bi-arrow-repeat"></i> Menyimpan...';

    const data = kumpulkanDataSoal(cardEl);

    fetch('ajax_simpan.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            csrf_token: window.CBT_CONFIG.csrfToken,
            ujian_peserta_id: window.CBT_CONFIG.pesertaId,
            soal_id: data.soalId,
            jawaban: data.jawaban,
            ragu_ragu: data.ragu
        })
    })
    .then(res => res.json())
    .then(res => {
        if (res.status === 'ok') {
            statusEl.className = 'badge bg-success-subtle text-success small';
            statusEl.innerHTML = `<i class="bi bi-cloud-check"></i> Tersimpan (${res.saved_at})`;
        } else if (res.status === 'timeout') {
            alert('Waktu ujian telah berakhir.');
            document.getElementById('formSelesaiUjian').submit();
        } else {
            statusEl.className = 'badge bg-danger small';
            statusEl.textContent = 'Gagal menyimpan!';
        }
    })
    .catch(() => {
        statusEl.className = 'badge bg-danger small';
        statusEl.textContent = 'Koneksi terputus!';
    });
}

function konfirmasiSelesai() {
    const belumDijawab = document.querySelectorAll('.nav-nomor-btn.btn-outline-secondary').length;
    const raguRagu = document.querySelectorAll('.nav-nomor-btn.btn-warning').length;

    let pesan = 'Apakah Anda yakin ingin mengakhiri ujian dan mengumpulkan semua jawaban?';
    if (belumDijawab > 0 || raguRagu > 0) {
        pesan += `\n\nPerhatian: Masih terdapat ${belumDijawab} soal belum dijawab dan ${raguRagu} soal ditandai ragu-ragu.`;
    }

    if (confirm(pesan)) {
        document.getElementById('formSelesaiUjian').submit();
    }
}

document.addEventListener('DOMContentLoaded', () => {
    mulaiTimer();

    document.querySelectorAll('.soal-card').forEach(card => {
        // Event perubahan langsung untuk radio, checkbox, dropdown, dan ragu-ragu
        card.querySelectorAll('input[type="radio"], input[type="checkbox"], select').forEach(el => {
            el.addEventListener('change', () => kirimAutoSave(card));
        });

        // Event ketikan teks dengan debounce 700ms untuk isian singkat & essay
        card.querySelectorAll('.input-isian, .input-essay').forEach(el => {
            el.addEventListener('input', () => {
                const sid = card.dataset.soalId;
                clearTimeout(debounceTimers[sid]);
                debounceTimers[sid] = setTimeout(() => kirimAutoSave(card), 700);
            });
        });
    });
});
