/* Layar host (proyektor), milik D.
   Alurnya: tanya status ke server tiap beberapa detik -> tampilkan bagian yang sesuai.
   Penilaian dan waktu ada di server; di sini hanya tampilan, hitung mundur, dan tombol kendali. */
(function () {
    'use strict';

    var root = document.getElementById('host');
    if (!root) { return; }

    var token = document.querySelector('meta[name="csrf-token"]').content;
    var $ = function (id) { return document.getElementById(id); };
    var JEDA = parseInt(root.dataset.poll, 10) || 2000;
    var TINGKAT = {1: 'AMAN', 2: 'MULAI CURIGA', 3: 'JANGAN TERLALU PD'};

    var s = {d: null, terima: 0, timer: null, sudahTampil: {}, aksiJalan: false};
    var el = {
        bagian: Array.prototype.slice.call(root.querySelectorAll('[data-state]')),
        opsi: Array.prototype.slice.call($('opsi').querySelectorAll('.opsi-room__item')),
        galat: $('galat'), qr: $('qr'),
        jumlah: $('jumlah-pemain'), grid: $('pemain-grid'), kosong: $('lobi-kosong'),
        mulai: $('tombol-mulai'), tutup: $('tombol-tutup'), lanjut: $('tombol-lanjut'),
        penanda: $('penanda'), level: $('badge-level'), hitung: $('hitung'),
        barWaktu: $('bar-waktu'), isiWaktu: $('isi-waktu'), tanya: $('tanya'),
        menjawab: $('menjawab'), kotakJelas: $('penjelasan-kotak'), jelas: $('penjelasan'),
        papanMini: $('papan-mini'), papanAkhir: $('papan-akhir')
    };

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function galat(teks) { el.galat.textContent = teks; el.galat.hidden = !teks; }

    function api(url, method) {
        return fetch(url, {
            method: method || 'GET', credentials: 'same-origin',
            headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token}
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (d) {
                if (!r.ok) { throw {status: r.status, data: d}; }
                return d;
            });
        });
    }

    // ---------------------------------------------------------------- polling

    function ambil() {
        clearTimeout(s.timer);
        api(root.dataset.urlStatus).then(function (d) { galat(''); render(d); })
            .catch(function (e) {
                if (e.status === 403) { galat('Layar ini bukan milik host room ini. Buat room baru lewat halaman Buat Room.'); }
                else if (e.status === 404) { galat('Room tidak ditemukan. Buat room baru.'); }
                else { galat('Koneksi terputus. Mencoba lagi...'); }
            })
            .then(function () { s.timer = setTimeout(ambil, JEDA); });
    }

    function render(d) {
        s.d = d; s.terima = performance.now();
        el.bagian.forEach(function (b) { b.hidden = b.dataset.state.split(' ').indexOf(d.status) === -1; });

        if (d.status === 'lobi') { renderLobi(d); }
        else if (d.status === 'soal' || d.status === 'hasil') { renderSoal(d); }
        else { isiPapan(el.papanAkhir, d.papan); }
        gambarWaktu();
    }

    // ---------------------------------------------------------------- lobi

    function renderLobi(d) {
        d.pemain.forEach(function (p) {
            if (s.sudahTampil[p.nama]) { return; }
            s.sudahTampil[p.nama] = true;
            var chip = document.createElement('span');
            chip.className = 'pemain-chip pemain-chip--baru';
            chip.appendChild(spriteImg(p.sprite));
            chip.appendChild(document.createTextNode(p.nama));   // nama dari pemain: selalu lewat textContent
            el.grid.appendChild(chip);
        });
        el.jumlah.textContent = d.jumlah_pemain;
        el.kosong.hidden = d.jumlah_pemain > 0;
        el.mulai.disabled = d.jumlah_pemain === 0;
    }

    function spriteImg(nama) {
        var img = document.createElement('img');
        img.alt = '';
        img.src = root.dataset.urlSprite + '/sprite-' + encodeURIComponent(nama) + '.svg';
        return img;
    }

    // ---------------------------------------------------------------- soal dan hasil soal

    function renderSoal(d) {
        var q = d.soal, hasil = d.status === 'hasil';

        el.penanda.textContent = 'SOAL ' + pad(q.nomor) + ' / ' + pad(q.total);
        el.level.textContent = 'TINGKAT ' + q.level + ': ' + TINGKAT[q.level];
        el.tanya.textContent = q.tanya;

        el.opsi.forEach(function (item, i) {
            item.hidden = i >= q.opsi.length;
            if (item.hidden) { return; }
            var jumlah = item.querySelector('.opsi-room__jumlah');
            var bar = item.querySelector('.opsi-room__bar');
            var benar = hasil && i === d.kunci.posisi_benar;

            item.querySelector('.opsi-room__teks').textContent = q.opsi[i];
            item.classList.toggle('opsi-room__item--benar', benar);
            item.classList.toggle('opsi-room__item--redup', hasil && !benar);
            jumlah.hidden = !hasil;

            if (hasil) {
                var n = d.sebaran[i] || 0;
                jumlah.textContent = n;
                bar.style.width = (d.jumlah_pemain ? n / d.jumlah_pemain * 100 : 0) + '%';
            } else {
                bar.style.width = '0';
            }
        });

        el.menjawab.textContent = d.menjawab + ' dari ' + d.jumlah_pemain + ' pemain sudah menjawab';
        el.hitung.hidden = hasil;
        el.barWaktu.hidden = hasil;
        el.kotakJelas.hidden = !hasil;
        el.papanMini.hidden = !hasil;

        if (hasil) {
            el.jelas.textContent = d.kunci.penjelasan;
            isiPapan(el.papanMini, d.papan);
        }

        el.tutup.hidden = hasil;
        el.lanjut.hidden = !hasil;
        el.lanjut.textContent = q.nomor >= q.total ? 'LIHAT HASIL AKHIR ▶' : 'SOAL BERIKUTNYA ▶';
    }

    // hitung mundur: server mengirim sisa waktu, jam di sini hanya menurunkannya di antara dua polling
    function gambarWaktu() {
        var d = s.d;
        if (!d || d.status !== 'soal') { return; }
        var sisa = Math.max(0, d.soal.sisa_ms - (performance.now() - s.terima));
        el.hitung.textContent = Math.ceil(sisa / 1000);
        el.hitung.classList.toggle('hitung--habis', sisa === 0);
        el.isiWaktu.style.width = (sisa / (d.soal.batas_detik * 1000) * 100) + '%';
    }
    setInterval(gambarWaktu, 200);

    // ---------------------------------------------------------------- papan skor

    function isiPapan(ol, daftar) {
        ol.innerHTML = '';
        daftar.forEach(function (p) {
            var li = document.createElement('li');
            li.className = 'peringkat__baris';

            var no = document.createElement('span');
            no.className = 'peringkat__no';
            no.textContent = pad(p.peringkat);

            var nama = document.createElement('span');
            nama.className = 'peringkat__nama';
            nama.appendChild(spriteImg(p.sprite));
            nama.appendChild(document.createTextNode(p.nama));

            var skor = document.createElement('span');
            skor.className = 'peringkat__skor';
            skor.textContent = p.skor;

            var piala = document.createElement('span');
            piala.setAttribute('aria-hidden', 'true');
            piala.textContent = p.peringkat === 1 ? '🏆' : '';

            li.appendChild(no); li.appendChild(nama); li.appendChild(skor); li.appendChild(piala);
            ol.appendChild(li);
        });
    }

    // ---------------------------------------------------------------- tombol kendali

    function aksi(url) {
        if (s.aksiJalan) { return; }
        s.aksiJalan = true;
        api(url, 'POST')
            .catch(function (e) { if (e.status !== 409) { galat('Perintah gagal dijalankan. Coba lagi.'); } })
            .then(function () { s.aksiJalan = false; ambil(); });
    }

    el.mulai.addEventListener('click', function () { aksi(root.dataset.urlMulai); });
    el.tutup.addEventListener('click', function () { aksi(root.dataset.urlTutup); });
    el.lanjut.addEventListener('click', function () { aksi(root.dataset.urlLanjut); });

    // spasi atau Enter menjalankan tombol yang sedang tampil (berguna dengan presenter/clicker); F = layar penuh
    document.addEventListener('keydown', function (e) {
        if (e.key === 'f' || e.key === 'F') {
            if (document.fullscreenElement) { document.exitFullscreen(); }
            else if (document.documentElement.requestFullscreen) { document.documentElement.requestFullscreen(); }
            return;
        }
        if (e.key !== ' ' && e.key !== 'Enter') { return; }
        var tombol = Array.prototype.find.call(root.querySelectorAll('[data-aksi]'), function (b) {
            return !b.disabled && b.offsetParent !== null;
        });
        if (tombol) { e.preventDefault(); tombol.click(); }
    });

    // ---------------------------------------------------------------- awal

    if (window.QRCode) {
        new QRCode(el.qr, {text: root.dataset.urlGabung, width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M});
    } else {
        el.qr.hidden = true;
    }

    try {
        var host = new URL(root.dataset.urlGabung).hostname;
        if (host === 'localhost' || host === '127.0.0.1' || host === '[::1]') { $('peringatan-alamat').hidden = false; }
    } catch (e) { /* alamat tidak terbaca: lewati peringatan */ }

    ambil();
})();
