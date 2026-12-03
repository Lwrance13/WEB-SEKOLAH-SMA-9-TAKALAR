<?php

namespace App\Http\Controllers;

final class FeatureUnavailableController
{
    // Ganti per rute saat backend fitur tersebut siap. Jangan baca input atau fixture.
    public function __invoke(): never
    {
        abort(503, 'Layanan ini belum tersedia.', ['Cache-Control' => 'no-store']);
    }
}