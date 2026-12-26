<?php

namespace App\Http;

use App\Models\Room;
use App\Models\RoomJawaban;
use App\Models\RoomPemain;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Mesin room: semua aturan main ada di sini, controller hanya meneruskan.
 *
 *   lobi --mulai--> soal --tutup (host / waktu habis / semua sudah menjawab)--> hasil --lanjut--> soal ... --> selesai
 *
 * Aturan yang dijaga server (browser tidak bisa curang):
 *  - kunci jawaban tidak pernah dikirim sebelum soal ditutup
 *  - waktu menjawab dihitung dari jam server, bukan dari HP
 *  - satu jawaban per soal per pemain (dijaga juga oleh unique index di database)
 *  - perpindahan status memakai UPDATE bersyarat, jadi dua klik bersamaan tidak melompati status
 */
final class RoomMesin
{
    public static function sekarangMs(): int
    {
        return (int) round(microtime(true) * 1000);
    }

    /**
     * Salah = 0. Benar = dasar + bonus cepat.
     * Bonus turun linear dari $bonusMaks (jawab seketika) ke 0 (tepat di batas waktu).
     */
    public static function hitungPoin(bool $benar, int $waktuMs, int $batasMs, int $dasar, int $bonusMaks): int
    {
        if (! $benar) {
            return 0;
        }
        if ($batasMs <= 0) {
            return $dasar;
        }

        $sisa = max(0, min($batasMs, $batasMs - $waktuMs));

        return $dasar + (int) round($bonusMaks * $sisa / $batasMs);
    }

    // ------------------------------------------------------------------ siklus room

    /** Buat room baru: pilih soal acak per level (sesuai config room.komposisi) dan acak urutan opsinya. */
    public static function buat(): Room
    {
        $bank = config('kebodohan.soal');
        $pilih = [];

        foreach (config('room.komposisi') as $level => $jumlah) {
            $ids = array_keys(array_filter($bank, fn ($s) => $s['level'] === $level));
            shuffle($ids);

            foreach (array_slice($ids, 0, $jumlah) as $id) {
                $urut = array_keys($bank[$id]['opsi']);
                shuffle($urut);
                $pilih[] = ['id' => $id, 'urut' => $urut];
            }
        }

        return Room::create([
            'pin'           => Room::buatPin(),
            'status'        => 'lobi',
            'soal'          => $pilih,
            'nomor'         => 0,
            'mulai_soal_ms' => null,
            'batas_detik'   => (int) config('room.waktu_soal'),
            'host_token'    => Str::random(40),
        ]);
    }

    /** Pemain masuk lobi. Nama dibersihkan, dipotong, dan harus unik di room (tanpa membedakan huruf besar/kecil). */
    public static function gabung(Room $room, string $nama): RoomPemain
    {
        if ($room->status !== 'lobi') {
            throw new RoomGalat('Room sudah dimulai. Tunggu room berikutnya.');
        }

        $nama = trim((string) preg_replace('/\s+/u', ' ', $nama));
        $nama = mb_substr($nama, 0, (int) config('room.nama_maks'));

        if ($nama === '') {
            throw new RoomGalat('Nama tidak boleh kosong.');
        }

        $jumlah = $room->pemain()->count();

        if ($jumlah >= (int) config('room.maks_pemain')) {
            throw new RoomGalat('Room sudah penuh.');
        }
        if ($room->pemain()->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])->exists()) {
            throw new RoomGalat('Nama sudah dipakai di room ini. Pakai nama lain.');
        }

        $sprite = config('room.sprite');

        try {
            return $room->pemain()->create([
                'nama'   => $nama,
                'sprite' => $sprite[$jumlah % count($sprite)],
                'token'  => Str::random(40),
                'skor'   => 0,
            ]);
        } catch (QueryException $e) {
            // dua orang memakai nama yang sama di detik yang sama: unique index menolak yang kedua
            throw new RoomGalat('Nama sudah dipakai di room ini. Pakai nama lain.');
        }
    }

    /** lobi -> soal pertama. */
    public static function mulai(Room $room): void
    {
        if (! $room->pemain()->exists()) {
            throw new RoomGalat('Belum ada pemain yang masuk.');
        }

        $diubah = Room::where('id', $room->id)->where('status', 'lobi')->update([
            'status'        => 'soal',
            'nomor'         => 0,
            'mulai_soal_ms' => self::sekarangMs(),
        ]);

        if ($diubah === 0) {
            throw new RoomGalat('Room sudah dimulai.');
        }
    }

    /** soal -> hasil. Skor sudah dihitung saat jawaban masuk, jadi di sini hanya ganti status. */
    public static function tutup(Room $room): void
    {
        $diubah = Room::where('id', $room->id)
            ->where('status', 'soal')
            ->where('nomor', $room->nomor)
            ->update(['status' => 'hasil']);

        if ($diubah === 0) {
            throw new RoomGalat('Tidak ada soal yang sedang berjalan.');
        }
    }

    /** hasil -> soal berikutnya, atau selesai bila soal terakhir sudah dibahas. */
    public static function lanjut(Room $room): void
    {
        if ($room->status !== 'hasil') {
            throw new RoomGalat('Belum waktunya lanjut.');
        }

        $berikut = $room->nomor + 1;
        $data = $berikut < count($room->soal)
            ? ['status' => 'soal', 'nomor' => $berikut, 'mulai_soal_ms' => self::sekarangMs()]
            : ['status' => 'selesai'];

        $diubah = Room::where('id', $room->id)
            ->where('status', 'hasil')
            ->where('nomor', $room->nomor)
            ->update($data);

        if ($diubah === 0) {
            throw new RoomGalat('Perintah lanjut sudah dijalankan.');
        }
    }

    /**
     * Tutup soal otomatis bila waktunya habis atau semua pemain sudah menjawab.
     * Dipanggil setiap ada permintaan status/jawaban (tidak butuh proses di latar belakang).
     */
    public static function sinkron(Room $room): Room
    {
        if ($room->status !== 'soal') {
            return $room;
        }

        $batasMs = $room->batas_detik * 1000 + (int) config('room.toleransi_ms');
        $habis = self::sekarangMs() >= $room->mulai_soal_ms + $batasMs;

        $jumlahPemain = $room->pemain()->count();
        $semuaMenjawab = $jumlahPemain > 0 && self::menjawab($room) >= $jumlahPemain;

        if ($habis || $semuaMenjawab) {
            try {
                self::tutup($room);
            } catch (RoomGalat $e) {
                // sudah ditutup oleh permintaan lain: tidak apa-apa
            }
            $room->refresh();
        }

        return $room;
    }

    /** Terima jawaban pemain. Kembalikan catatan jawaban (poin sudah masuk ke skor pemain). */
    public static function jawab(Room $room, RoomPemain $pemain, int $pilihan): RoomJawaban
    {
        $room = self::sinkron($room);

        if ($room->status !== 'soal') {
            throw new RoomGalat('Waktu untuk soal ini sudah habis.');
        }

        $item = $room->soal[$room->nomor];

        if (! isset($item['urut'][$pilihan])) {
            throw new RoomGalat('Pilihan tidak valid.');
        }
        if ($room->jawaban()->where('room_pemain_id', $pemain->id)->where('nomor', $room->nomor)->exists()) {
            throw new RoomGalat('Kamu sudah menjawab soal ini.');
        }

        $soal = config('kebodohan.soal')[$item['id']];
        $waktuMs = max(0, self::sekarangMs() - $room->mulai_soal_ms);
        $benar = $item['urut'][$pilihan] === $soal['benar'];
        $poin = self::hitungPoin(
            $benar,
            $waktuMs,
            $room->batas_detik * 1000,
            (int) config('room.poin_dasar'),
            (int) config('room.poin_bonus_cepat'),
        );

        try {
            $jawaban = DB::transaction(function () use ($room, $pemain, $pilihan, $benar, $waktuMs, $poin) {
                $catatan = RoomJawaban::create([
                    'room_id'        => $room->id,
                    'room_pemain_id' => $pemain->id,
                    'nomor'          => $room->nomor,
                    'pilihan'        => $pilihan,
                    'benar'          => $benar,
                    'waktu_ms'       => $waktuMs,
                    'poin'           => $poin,
                ]);

                if ($poin > 0) {
                    $pemain->increment('skor', $poin);
                }

                return $catatan;
            });
        } catch (QueryException $e) {
            // dua tap bersamaan: unique index (pemain, soal) menolak yang kedua
            throw new RoomGalat('Kamu sudah menjawab soal ini.');
        }

        self::sinkron($room); // kalau ini jawaban terakhir, soal langsung ditutup

        return $jawaban;
    }

    // ------------------------------------------------------------------ bahan untuk tampilan

    public static function menjawab(Room $room): int
    {
        return $room->jawaban()->where('nomor', $room->nomor)->count();
    }

    public static function sisaMs(Room $room): int
    {
        if ($room->status !== 'soal' || $room->mulai_soal_ms === null) {
            return 0;
        }

        return max(0, $room->mulai_soal_ms + $room->batas_detik * 1000 - self::sekarangMs());
    }

    /** Soal yang sedang aktif. TIDAK berisi kunci jawaban. */
    public static function soalAktif(Room $room): array
    {
        $item = $room->soal[$room->nomor];
        $s = config('kebodohan.soal')[$item['id']];

        return [
            'nomor'       => $room->nomor + 1,
            'total'       => count($room->soal),
            'level'       => $s['level'],
            'tanya'       => $s['tanya'],
            'opsi'        => array_map(fn ($k) => $s['opsi'][$k], $item['urut']),
            'batas_detik' => $room->batas_detik,
            'sisa_ms'     => self::sisaMs($room),
        ];
    }

    /** Kunci dan penjelasan soal aktif. Hanya boleh dikirim setelah soal ditutup (status hasil). */
    public static function kunci(Room $room): array
    {
        $item = $room->soal[$room->nomor];
        $s = config('kebodohan.soal')[$item['id']];

        return [
            'posisi_benar' => array_search($s['benar'], $item['urut'], true),
            'penjelasan'   => $s['penjelasan'],
        ];
    }

    /** Berapa pemain memilih tiap posisi opsi pada soal aktif, mis. [3, 12, 1, 0]. */
    public static function sebaran(Room $room): array
    {
        $hitung = array_fill(0, count($room->soal[$room->nomor]['urut']), 0);

        $room->jawaban()
            ->where('nomor', $room->nomor)
            ->selectRaw('pilihan, COUNT(*) as n')
            ->groupBy('pilihan')
            ->get()
            ->each(function ($baris) use (&$hitung) {
                if (isset($hitung[$baris->pilihan])) {
                    $hitung[$baris->pilihan] = (int) $baris->n;
                }
            });

        return $hitung;
    }

    /** Papan skor: skor tertinggi dulu, seri diurutkan siapa yang masuk lebih dulu. */
    public static function papan(Room $room, ?int $batas = null): array
    {
        $query = $room->pemain()->orderByDesc('skor')->orderBy('id');

        if ($batas !== null) {
            $query->limit($batas);
        }

        return $query->get()->values()->map(fn ($p, $i) => [
            'id'        => $p->id,
            'peringkat' => $i + 1,
            'nama'      => $p->nama,
            'sprite'    => $p->sprite,
            'skor'      => $p->skor,
        ])->all();
    }

    /** Peringkat satu pemain, memakai urutan yang sama dengan papan(). */
    public static function peringkat(Room $room, RoomPemain $pemain): int
    {
        $lebihAtas = $room->pemain()->where(function ($q) use ($pemain) {
            $q->where('skor', '>', $pemain->skor)
              ->orWhere(fn ($seri) => $seri->where('skor', $pemain->skor)->where('id', '<', $pemain->id));
        })->count();

        return $lebihAtas + 1;
    }
}
