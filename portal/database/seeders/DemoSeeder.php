<?php

namespace Database\Seeders;

use App\Models\Publication;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local', 'demo') || config('site.demo') !== true) {
            throw new RuntimeException('DemoSeeder hanya untuk lingkungan local/demo dengan SITE_DEMO=true.');
        }

        DB::transaction(function (): void {
            $author = User::where('is_operator', true)->orderBy('id')->lockForUpdate()->first();
            if ($author === null) {
                throw new RuntimeException('Siapkan operator dengan php artisan operator:create sebelum menjalankan DemoSeeder.');
            }

            $slug = 'demo-layanan-perpustakaan';
            if (Publication::where('type', Publication::TYPE_ANNOUNCEMENT)->where('slug', $slug)->exists()) {
                return;
            }

            $item = new Publication([
                'title' => '[DEMO] Informasi layanan perpustakaan',
                'body' => '[DEMO] Contoh draf untuk latihan operator, bukan jadwal resmi sekolah.',
            ]);
            $item->type = Publication::TYPE_ANNOUNCEMENT;
            $item->slug = $slug;
            $item->author()->associate($author);
            $item->saveOrFail();
        });
    }
}