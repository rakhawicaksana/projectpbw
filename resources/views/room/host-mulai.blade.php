@extends('layouts.app')

@section('judul', 'Buat Room - ' . config('kebodohan.nama'))

@push('styles')
<link rel="stylesheet" href="{{ asset('css/room.css') }}">
<style>
.langkah{list-style:none;padding:0;margin:44px auto 0;max-width:760px;display:grid;gap:14px;text-align:left}
.langkah li{border:3px solid var(--ungu);background:var(--panel);padding:16px 18px;line-height:1.5}
.langkah b{color:var(--kuning)}
</style>
@endpush

@section('isi')
<section class="tengah">
    <p class="hs">MODE ROOM</p>
    <h1 class="judul judul--besar" style="font-size:clamp(2.6rem,10vw,5.6rem)">MAIN<br>BARENG</h1>
    <p class="sub">Tampilkan di proyektor. Semua orang menjawab dari HP, skor muncul langsung di layar.</p>

    <form method="POST" action="{{ route('host.buat') }}" style="margin-top:38px">
        @csrf
        <button type="submit" class="tombol kedip">▶ BUAT ROOM</button>
    </form>

    <ol class="langkah">
        <li><b>1. Buka layar ini di laptop</b> yang tersambung ke proyektor, lalu tekan Buat Room.</li>
        <li><b>2. Peserta masuk</b> dengan scan kode QR atau mengetik PIN di halaman Gabung Room.</li>
        <li><b>3. Host menekan Mulai.</b> Setiap soal punya batas waktu, makin cepat menjawab makin besar poinnya.</li>
        <li><b>4. Papan skor</b> muncul setelah tiap soal dan di akhir permainan.</li>
    </ol>

    <p class="bantu" style="margin-top:26px">Peserta? <a href="{{ route('gabung') }}">Gabung ke room</a>.</p>
</section>
@endsection
