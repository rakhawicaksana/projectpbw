# Kontrak mode room (layar host)

Tambahan untuk `docs/KONTRAK.md`. Nama-nama di sini harus sama antar-orang, jangan diubah tanpa kabar ke yang lain.

## Status room
```
lobi --mulai--> soal --tutup--> hasil --lanjut--> soal (berikutnya) ... --lanjut--> selesai
```
- `tutup` terjadi saat: host menekan Tutup Soal, **atau** waktu habis (batas + toleransi), **atau** semua pemain sudah menjawab. Dua yang terakhir dijalankan otomatis oleh `RoomMesin::sinkron()` setiap ada permintaan status atau jawaban (tanpa proses latar belakang).
- Perpindahan status memakai UPDATE bersyarat, jadi klik ganda tidak melompati status. Perintah yang kalah balapan mengembalikan 409 dan layar cukup mengabaikannya.

## Database (A)
| Tabel | Kolom penting |
|---|---|
| `room` | `pin` (6 angka, unik), `status`, `soal` (json: `[{id, urut}]`), `nomor` (mulai 0), `mulai_soal_ms` (jam server), `batas_detik`, `host_token` |
| `room_pemain` | `room_id`, `nama` (unik per room), `sprite`, `token`, `skor` |
| `room_jawaban` | `room_id`, `room_pemain_id`, `nomor`, `pilihan` (posisi opsi), `benar`, `waktu_ms`, `poin`. Unik per (`room_pemain_id`, `nomor`) |

Model: `Room`, `RoomPemain`, `RoomJawaban`. `Room` dicari lewat **PIN** (`getRouteKeyName`), jadi `{room}` di URL berisi PIN.

## Config (B): `config/room.php`
`pin_panjang`, `maks_pemain`, `nama_maks`, `komposisi`, `waktu_soal`, `toleransi_ms`, `poin_dasar`, `poin_bonus_cepat`, `poll_ms`, `sprite`, `url_publik`.
Soal tetap diambil dari bank soal `config/kebodohan.php`.

## Route (B)
| Nama | Metode dan alamat | Pemilik controller |
|---|---|---|
| `host` | GET `/host` (halaman Buat Room) | E |
| `host.buat` | POST `/host` | E |
| `host.layar` | GET `/host/{room}` | E |
| `host.status` | GET `/host/{room}/status` (JSON) | E |
| `host.mulai`, `host.tutup`, `host.lanjut` | POST `/host/{room}/mulai`, `/tutup`, `/lanjut` (JSON) | E |
| `gabung` | GET `/gabung/{pin?}` | B |
| `gabung.kirim` | POST `/gabung` | B |
| `main` | GET `/main/{room}` | B |
| `main.status` | GET `/main/{room}/status` (JSON) | B |
| `main.jawab` | POST `/main/{room}/jawab` (JSON) | B |

Semua POST memakai header `X-CSRF-TOKEN`. Tidak ada throttle per IP (satu kelas biasanya satu Wi-Fi, jadi semua HP berbagi satu IP).

## Mesin (E): `App\Http\RoomMesin`
`buat()`, `gabung($room, $nama)`, `mulai($room)`, `tutup($room)`, `lanjut($room)`, `sinkron($room)`, `jawab($room, $pemain, $pilihan)`,
`hitungPoin($benar, $waktuMs, $batasMs, $dasar, $bonusMaks)` (murni, mudah diuji),
`soalAktif`, `kunci`, `sebaran`, `papan`, `peringkat`, `menjawab`, `sisaMs`, `sekarangMs`.
Pelanggaran aturan melempar `App\Http\RoomGalat`, pesannya aman ditampilkan. Controller mengubahnya jadi 409 (JSON) atau pesan di form.

Poin: salah = 0. Benar = `poin_dasar` + bonus yang turun linear dari `poin_bonus_cepat` (langsung jawab) ke 0 (tepat di batas waktu). Waktu dihitung server.

## JSON status host: GET `/host/{room}/status` (E -> D)
Selalu ada: `pin`, `status`, `nomor` (0 di lobi, selain itu mulai 1), `total`, `jumlah_pemain`, `pemain`.
- `pemain`: `[{nama, sprite}]`, **hanya terisi di lobi**.
- status `soal` dan `hasil`: tambahan `soal` = `{nomor, total, level, tanya, opsi:[teks...], batas_detik, sisa_ms}` dan `menjawab` (jumlah yang sudah menjawab).
- status `hasil`: tambahan `kunci` = `{posisi_benar, penjelasan}`, `sebaran` = `[jumlah per posisi opsi]`, `papan` = 5 teratas.
- status `selesai`: tambahan `papan` = 10 teratas.
- Baris papan: `{id, peringkat, nama, sprite, skor}`.
- Kunci jawaban (`kunci`, `sebaran`) **tidak pernah** ada sebelum status `hasil`.

## JSON status pemain: GET `/main/{room}/status` (E/B -> C)
Selalu ada: `pin`, `status`, `nomor`, `total`, `jumlah_pemain`, `nama`, `sprite`, `skor`.
- status `soal` dan `hasil`: `soal` (sama seperti host), `sudah_jawab` (bool), `pilihan` (posisi atau null).
- status `hasil`: `hasil` = `{benar, poin, terlambat, posisi_benar, penjelasan}` dan `peringkat`.
- status `selesai`: `peringkat` dan `papan` (5 teratas, tiap baris ada `aku`: true/false).
- Status 409 berarti pemain belum terdaftar di room ini (session hilang): arahkan ke `route('gabung')`.

`POST /main/{room}/jawab` body `{pilihan: posisi opsi, mulai 0}` -> `{ok:true}`, atau 409 `{pesan}` (sudah menjawab, waktu habis, pilihan tidak valid), atau 422 bila `pilihan` tidak ada.
Aksi host (`mulai`, `tutup`, `lanjut`) -> `{ok:true}` atau 409 `{pesan}`.

## Session (E dan B)
- Host: `host_{pin}` = `host_token` room. Tanpa itu semua rute `/host/{room}/...` menjawab 403.
- Pemain: `pemain_{pin}` = `{id, token}`. Tanpa itu `/main/...` mengarahkan ke form gabung (HTML) atau 409 (JSON).

## Variabel view
| View | Pemilik | Variabel |
|---|---|---|
| `room.host-mulai` | D | (tidak ada) |
| `room.host` | D | `$pin`, `$pin_format`, `$total`, `$url_gabung`, `$poll_ms` |
| `room.gabung` | C | `$pin` (string atau null) |
| `room.main` | C | `$pin`, `$nama`, `$sprite`, `$poll_ms` |

Layout (C): view yang tidak ingin navigasi menulis `@section('tanpa-nav', '1')` (dipakai layar host dan layar HP).
View room memuat gayanya dengan `@push('styles') <link rel="stylesheet" href="{{ asset('css/room.css') }}"> @endpush`.

## Kelas CSS room (C, `public/css/room.css`)
`room`, `room--sempit`, `status-bar`, `bantu`, `peringatan`, `lobi`, `pin`, `pin__label`, `pin__angka`, `qr`, `pemain-grid`, `pemain-chip`, `pemain-chip--baru`,
`hitung`, `hitung--habis`, `tanya-besar`, `opsi-room`, `opsi-room__item` (atribut `data-pos` 0-3), `opsi-room__huruf`, `opsi-room__teks`, `opsi-room__jumlah`, `opsi-room__bar`,
`opsi-room__item--benar`, `--redup`, `--dipilih`, `hasil-room`, `hasil-room--salah`, `hasil-room__judul`, `hasil-room__poin`, `hasil-room__teks`,
`peringkat`, `peringkat__baris`, `peringkat__baris--aku`, `peringkat__no`, `peringkat__nama`, `peringkat__skor`, `hp-sprite`, `menunggu`, `form-gabung`, `galat-isian`.

## Markup host yang dibaca JavaScript (D)
Elemen dengan `id`: `host`, `galat`, `peringatan-alamat`, `qr`, `jumlah-pemain`, `pemain-grid`, `lobi-kosong`, `tombol-mulai`, `tombol-tutup`, `tombol-lanjut`, `penanda`, `badge-level`, `hitung`, `bar-waktu`, `isi-waktu`, `tanya`, `opsi`, `menjawab`, `penjelasan-kotak`, `penjelasan`, `papan-mini`, `papan-akhir`.
Bagian layar memakai atribut `data-state` (`lobi`, `soal hasil`, `selesai`). Tombol kendali memakai atribut `data-aksi`.
D membuat `host.blade.php` (markup) dan `room-host.js` bersama-sama: ubah satu, cek yang lain.
