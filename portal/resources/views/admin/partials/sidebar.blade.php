@php($currentType = $selectedType ?? ($item->type ?? ''))
@php($onAccounts = request()->routeIs('admin.akun.*'))
@php($onClasses = request()->routeIs('admin.kelas.*'))
@php($onAdmissions = request()->routeIs('admin.pendaftaran.*'))
@php($onSite = request()->routeIs('admin.situs.*'))
@php($preview = $adminPreview ?? false)
@php($canPublish = $preview || $operator->can('manage-publications'))
@php($canSetup = ! $preview && $operator->can('manage-school-data'))
<aside class="sidebar">
    <div class="side-top">
        <a class="side-brand" href="{{ route($canPublish ? 'admin.publikasi.index' : 'admin.kelas.index') }}">
            <img src="{{ asset('admin/images/logo.png') }}" width="52" height="33" alt="">
            <span><b>Panel operator</b><small>SMA Negeri 9 Takalar</small></span>
        </a>
        <button class="menu-toggle" type="button" data-menu-toggle aria-controls="menu-panel" aria-expanded="true" aria-label="Tutup menu" hidden>
            <x-admin.icon name="menu" />
        </button>
    </div>
    <div class="side-body" id="menu-panel">
        <nav class="side-nav" aria-label="Menu panel">
            @if($canPublish)
            <a href="{{ route('admin.publikasi.index') }}" @if($currentType === '' && !$onAccounts && !$onClasses && !$onSite && !$onAdmissions) aria-current="page" @endif>
                <x-admin.icon name="layout-list" />Semua konten
            </a>
            @foreach(config('admin.types') as $type => $meta)
                <a href="{{ route('admin.publikasi.index', ['type' => $type]) }}" @if($currentType === $type) aria-current="page" @endif>
                    <x-admin.icon :name="$meta['icon']" />{{ $meta['label'] }}
                </a>
            @endforeach
            @unless($preview)
            <a href="{{ route('admin.situs.edit') }}" @if($onSite) aria-current="page" @endif>
                <x-admin.icon name="globe" />Situs publik
            </a>
            @endunless
            @endif
            @if($canSetup)
            @if(config('admissions.enabled'))
            <a href="{{ route('admin.pendaftaran.index') }}" @if($onAdmissions) aria-current="page" @endif>
                <x-admin.icon name="clipboard-list" />Pendaftaran siswa
            </a>
            @endif
            <a href="{{ route('admin.kelas.index') }}" @if($onClasses) aria-current="page" @endif>
                <x-admin.icon name="school" />Data kelas
            </a>
            <a href="{{ route('admin.akun.index') }}" @if($onAccounts) aria-current="page" @endif>
                <x-admin.icon name="users" />Akun pengguna
            </a>
            @endif
            @if($canPublish)
            <a class="side-add" href="{{ route('admin.publikasi.create', ['type' => $currentType ?: 'announcement']) }}">
                <x-admin.icon name="plus" />Tambah konten
            </a>
            @endif
        </nav>
        <div class="side-foot">
            <div class="user"><span class="avatar" aria-hidden="true"><x-admin.icon name="user-round" /></span>
                <span><b>{{ $operator->name }}</b><small>{{ $operator->email }}</small></span>
            </div>
            <a class="side-link" href="{{ url('/') }}"><x-admin.icon name="external-link" />Lihat situs publik</a>
            <form method="POST" action="{{ route('admin.logout') }}">
                @csrf
                <button class="side-link" type="submit"><x-admin.icon name="log-out" />Keluar</button>
            </form>
        </div>
    </div>
</aside>
