@extends('layouts.admin')
@section('title', 'Akun pengguna')
@section('content')
<div class="admin-head">
    <div><h1>Akun pengguna</h1><p>Operator publikasi mengelola situs. Operator penyiapan mengelola akun dan data kelas. Guru mengisi absensi kelasnya.</p></div>
    <a class="btn btn-primary" href="{{ route('admin.akun.create') }}"><x-admin.icon name="user-plus" />Tambah akun</a>
</div>
@php
    $roles = static fn ($user) => array_filter([
        $user->is_operator ? 'Operator publikasi' : null,
        $user->is_setup ? 'Operator penyiapan' : null,
        $user->is_teacher ? 'Guru' : null,
    ]);
@endphp
<p class="count account-count">{{ $daftar->total() }} akun</p>
<div class="table-card">
    <table>
        <caption class="sr-only">Daftar akun pengguna</caption>
        <thead><tr><th scope="col">Nama</th><th scope="col">Email</th><th scope="col">Peran</th><th scope="col">Dibuat</th><th scope="col">Tindakan</th></tr></thead>
        <tbody>
            @foreach($daftar as $user)
                <tr>
                    <td>{{ $user->name }}@if($user->id === $operator->id) <span class="hint">(Anda)</span>@endif</td>
                    <td class="email-cell">{{ $user->email }}</td>
                    <td><span class="role-list">
                        @forelse($roles($user) as $role)
                            <span class="badge badge-role">{{ $role }}</span>
                        @empty
                            <span class="badge badge-draft">Tanpa peran</span>
                        @endforelse
                    </span></td>
                    <td class="date-cell">{{ $user->created_at ? \Illuminate\Support\Carbon::parse($user->created_at)->timezone('Asia/Makassar')->format('d/m/Y H:i').' WITA' : '-' }}</td>

                    <td><div class="row-actions"><a class="btn btn-secondary btn-sm" href="{{ route('admin.akun.edit', $user->id) }}"><x-admin.icon name="pencil" />Ubah<span class="sr-only"> {{ $user->name }}</span></a><a class="btn btn-secondary btn-sm" href="{{ route('admin.akun.password', $user->id) }}"><x-admin.icon name="key-round" />Atur ulang sandi</a></div></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<div class="cards">
    @foreach($daftar as $user)
        <article class="content-card">
            <div class="content-card-top"><span class="role-list">
                @forelse($roles($user) as $role)
                    <span class="badge badge-role">{{ $role }}</span>
                @empty
                    <span class="badge badge-draft">Tanpa peran</span>
                @endforelse
            </span></div>
            <h2>{{ $user->name }}@if($user->id === $operator->id) <span class="hint">(Anda)</span>@endif</h2>
            <p class="hint email-cell">{{ $user->email }}</p>
            <div class="row-actions"><a class="btn btn-secondary btn-sm" href="{{ route('admin.akun.edit', $user->id) }}"><x-admin.icon name="pencil" />Ubah<span class="sr-only"> {{ $user->name }}</span></a><a class="btn btn-secondary btn-sm" href="{{ route('admin.akun.password', $user->id) }}"><x-admin.icon name="key-round" />Atur ulang sandi</a></div>
        </article>
    @endforeach
</div>
{{ $daftar->links('admin.partials.pagination') }}
@endsection
