<section class="wrap highlight" aria-labelledby="judul-sorotan">
    <div class="highlight-copy"><span class="chip"><x-admin.icon name="sparkles" />Sorotan</span><h2 id="judul-sorotan">Kegiatan dan berita sekolah</h2>
        <p>Potret upacara, kepramukaan, paskibra, dan kegiatan siswa lainnya.</p>
        <div class="actions"><a class="btn btn-primary" href="{{ route('public.berita') }}">Semua berita<x-admin.icon name="arrow-right" /></a>
            <button type="button" class="btn btn-secondary" data-pause-highlights aria-controls="sorotan-foto" aria-pressed="false" hidden>Jeda sorotan</button>
        </div>
    </div>
    <div class="rail" id="sorotan-foto" tabindex="0" aria-label="Foto kegiatan sekolah. Gulir untuk melihat seluruh foto.">
        @foreach([0, 1] as $column)
            <div class="rail-col"><ul class="rail-track {{ $column ? 'turun' : '' }}">
                @foreach([false, true] as $clone)
                    @foreach(collect(config('site.activities'))->filter(fn ($activity, $key) => $key % 2 === $column) as $activity)
                        <li @if($clone) aria-hidden="true" data-rail-clone @endif>
                            <figure class="rail-card">
                                <img src="{{ asset('site/images/'.$activity['photo']) }}" alt="{{ $clone ? '' : $activity['alt'] }}" width="400" height="300" loading="lazy">
                                <figcaption class="rail-body"><span class="chip">{{ $activity['label'] }}</span><b>{{ $activity['title'] }}</b></figcaption>
                            </figure>
                        </li>
                    @endforeach
                @endforeach
            </ul></div>
        @endforeach
    </div>
</section>
