@extends('layouts.app')

{{-- Variabel dari RoomHostController@layar: $pin, $pin_format, $total, $url_gabung, $poll_ms
     Markup saja. Semua isinya diisi oleh public/js/room-host.js (milik D) dari JSON /host/{room}/status. --}}
@section('judul', 'Layar Host - ' . config('kebodohan.nama'))
@section('tanpa-nav', '1')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/room.css') }}">
@endpush

@section('isi')
<div class="room" id="host"
     data-url-status="{{ route('host.status', $pin) }}"
     data-url-mulai="{{ route('host.mulai', $pin) }}"
     data-url-tutup="{{ route('host.tutup', $pin) }}"
     data-url-lanjut="{{ route('host.lanjut', $pin) }}"
     data-url-gabung="{{ $url_gabung }}"
     data-url-sprite="{{ asset('img') }}"
     data-poll="{{ $poll_ms }}"
     data-total="{{ $total }}">

    <noscript><p class="galat">Layar host butuh JavaScript. Aktifkan dulu, ya.</p></noscript>
    <p class="galat" id="galat" hidden></p>
    <p class="peringatan" id="peringatan-alamat" hidden>
        Alamat ini hanya bisa dibuka dari laptop ini, jadi HP peserta tidak bisa masuk lewat QR code.
        Buka layar host dengan alamat IP laptop (misalnya http://192.168.1.5:8000/host) atau isi ROOM_URL di file .env.
    </p>

    {{-- lobi: PIN, QR, daftar pemain yang masuk --}}
    <section data-state="lobi" hidden>
        <div class="lobi">
            <div class="pin">
                <p class="pin__label">Buka di HP, lalu masukkan PIN</p>
                <p class="pin__angka" id="pin">{{ $pin_format }}</p>
                <div class="qr" id="qr" aria-label="Kode QR untuk bergabung"></div>
                <p class="bantu" id="alamat">{{ $url_gabung }}</p>
            </div>
            <div>
                <p class="status-bar"><span class="pk"><span id="jumlah-pemain">0</span> pemain di lobi</span></p>
                <div class="pemain-grid" id="pemain-grid" aria-live="polite"></div>
                <p class="bantu" id="lobi-kosong">Belum ada yang masuk. Mereka akan muncul di sini begitu bergabung.</p>
                <p style="margin-top:28px">
                    <button type="button" class="tombol" id="tombol-mulai" data-aksi disabled>▶ MULAI MAIN</button>
                </p>
                <p class="bantu">Pintasan keyboard: spasi atau Enter untuk lanjut, F untuk layar penuh.</p>
            </div>
        </div>
    </section>

    {{-- soal dan hasil soal memakai tampilan yang sama; bagian hasil dibuka oleh JS --}}
    <section data-state="soal hasil" hidden>
        <div class="status-bar">
            <span class="pk" id="penanda"></span>
            <span class="yl" id="badge-level"></span>
            <span class="hitung" id="hitung" aria-label="Sisa waktu">0</span>
        </div>
        <div class="progres" id="bar-waktu" aria-hidden="true"><i id="isi-waktu" style="width:100%"></i></div>

        <h2 class="tanya-besar" id="tanya"></h2>

        <div class="opsi-room" id="opsi">
            @foreach (['▲', '◆', '●', '■'] as $i => $bentuk)
                <div class="opsi-room__item" data-pos="{{ $i }}" hidden>
                    <span class="opsi-room__huruf">{{ chr(65 + $i) }} {{ $bentuk }}</span>
                    <span class="opsi-room__teks"></span>
                    <span class="opsi-room__jumlah" hidden></span>
                    <i class="opsi-room__bar"></i>
                </div>
            @endforeach
        </div>

        <p class="bantu" id="menjawab" style="margin-top:16px"></p>

        <div class="hasil-room" id="penjelasan-kotak" hidden>
            <p class="hasil-room__judul">Penjelasan</p>
            <p class="hasil-room__teks" id="penjelasan"></p>
        </div>
        <ol class="peringkat kotak" id="papan-mini" hidden></ol>

        <p style="text-align:right;margin-top:26px">
            <button type="button" class="tombol" id="tombol-tutup" data-aksi>TUTUP SOAL ▶</button>
            <button type="button" class="tombol" id="tombol-lanjut" data-aksi hidden>SOAL BERIKUTNYA ▶</button>
        </p>
    </section>

    {{-- selesai: papan akhir --}}
    <section class="tengah" data-state="selesai" hidden>
        <p class="hs">— PERMAINAN SELESAI —</p>
        <h1 class="judul" style="font-size:clamp(2.2rem,8vw,4.6rem)">PAPAN AKHIR</h1>
        <ol class="peringkat kotak" id="papan-akhir"></ol>
        <p style="margin-top:30px"><a class="tombol tombol--putih" href="{{ route('host') }}">ROOM BARU ▶</a></p>
    </section>
</div>
@endsection

@push('scripts')
{{-- QR code dibuat di browser. Bila CDN tidak terjangkau, PIN dan alamat teks tetap tampil. --}}
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="{{ asset('js/room-host.js') }}"></script>
@endpush
