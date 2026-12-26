<?php

namespace App\Http;

/** Pelanggaran aturan room (bukan bug). Pesannya aman ditampilkan ke pemain dan host. */
final class RoomGalat extends \RuntimeException
{
}
