<?php

namespace App\Http\Controllers;

use App\Http\RoomGalat;
use App\Http\RoomMesin;
use App\Models\Room;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * Sisi host (layar proyektor). Bentuk JSON status ada di docs/KONTRAK-ROOM.md.
 * Host dikenali dari token rahasia di session browser yang membuat room.
 */
class RoomHostController extends Controller
{
    /** Halaman "Buat room". */
    public function form(): View
    {
        return view('room.host-mulai');
    }

    public function buat(): RedirectResponse
    {
        $room = RoomMesin::buat();
        session(['host_' . $room->pin => $room->host_token]);

        return redirect()->route('host.layar', $room);
    }

    /** Variabel view room.host: $pin, $pin_format, $total, $url_gabung, $poll_ms */
    public function layar(Room $room): View
    {
        $this->pastikanHost($room);

        $dasar = rtrim((string) (config('room.url_publik') ?: url('/')), '/');

        return view('room.host', [
            'pin'        => $room->pin,
            'pin_format' => $room->pin_format,
            'total'      => count($room->soal),
            'url_gabung' => $dasar . '/gabung/' . $room->pin,
            'poll_ms'    => (int) config('room.poll_ms'),
        ]);
    }

    public function status(Room $room): JsonResponse
    {
        $this->pastikanHost($room);

        $room = RoomMesin::sinkron($room);
        $lobi = $room->status === 'lobi';

        $data = [
            'pin'           => $room->pin,
            'status'        => $room->status,
            'nomor'         => $lobi ? 0 : $room->nomor + 1,
            'total'         => count($room->soal),
            'jumlah_pemain' => $room->pemain()->count(),
            'pemain'        => $lobi
                ? $room->pemain()->orderBy('id')->get(['nama', 'sprite'])
                    ->map(fn ($p) => ['nama' => $p->nama, 'sprite' => $p->sprite])->all()
                : [],
        ];

        if (in_array($room->status, ['soal', 'hasil'], true)) {
            $data['soal'] = RoomMesin::soalAktif($room);
            $data['menjawab'] = RoomMesin::menjawab($room);
        }
        if ($room->status === 'hasil') {
            $data['kunci'] = RoomMesin::kunci($room);
            $data['sebaran'] = RoomMesin::sebaran($room);
            $data['papan'] = RoomMesin::papan($room, 5);
        }
        if ($room->status === 'selesai') {
            $data['papan'] = RoomMesin::papan($room, 10);
        }

        return response()->json($data);
    }

    public function mulai(Room $room): JsonResponse
    {
        return $this->aksi($room, fn () => RoomMesin::mulai($room));
    }

    public function tutup(Room $room): JsonResponse
    {
        return $this->aksi($room, fn () => RoomMesin::tutup($room));
    }

    public function lanjut(Room $room): JsonResponse
    {
        return $this->aksi($room, fn () => RoomMesin::lanjut($room));
    }

    private function aksi(Room $room, Closure $kerja): JsonResponse
    {
        $this->pastikanHost($room);

        try {
            $kerja();
        } catch (RoomGalat $e) {
            return response()->json(['pesan' => $e->getMessage()], 409);
        }

        return response()->json(['ok' => true]);
    }

    private function pastikanHost(Room $room): void
    {
        $token = session('host_' . $room->pin);

        abort_unless(is_string($token) && hash_equals($room->host_token, $token), 403, 'Ini bukan layar host untuk room ini.');
    }
}
