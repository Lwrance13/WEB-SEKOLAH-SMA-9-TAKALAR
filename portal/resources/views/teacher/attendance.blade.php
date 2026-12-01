@extends('layouts.teacher')
@section('title', $meeting->recorded ? 'Koreksi absensi' : 'Isi absensi')
@section('content')
<a class="back-link" href="{{ route('teacher.dashboard', ['date' => $meeting->date->toDateString()]) }}"><x-admin.icon name="arrow-left" />Kembali ke jadwal</a>
<div class="admin-head"><div><h1>{{ $meeting->recorded ? 'Koreksi absensi' : 'Isi absensi' }}</h1><p>{{ $meeting->subject }} · {{ $meeting->class_name }} · <x-public.date :value="$meeting->date" /></p><p>{{ $meeting->start }}–{{ $meeting->end }} WITA · Jam {{ $meeting->period }}</p></div><span class="badge {{ $meeting->recorded ? 'badge-published' : 'badge-draft' }}">{{ $meeting->recorded ? 'Tercatat' : 'Belum dicatat' }}</span></div>
<p class="attendance-note">Pilih status setiap siswa secara sengaja. Isian kosong berarti belum dicatat, bukan alpa. Hindari catatan medis rinci atau informasi keluarga.</p>
@if($students->isNotEmpty())
<form method="POST" action="{{ route('teacher.attendance.save', $meeting->id) }}" data-attendance-form>
    @csrf @method('PUT')
    <input type="hidden" name="version" value="{{ $meeting->version }}">
    <div class="attendance-toolbar">
        <button class="btn btn-secondary" type="button" data-fill-present hidden>Isi yang kosong: Hadir</button>
        <p data-attendance-summary role="status" aria-live="polite"></p>
    </div>
    <div class="attendance-roster">
    @foreach($students as $student)
        @php
            $record = $records->get($student->id);
            $statusField = 'attendance.'.$student->id.'.status';
            $noteField = 'attendance.'.$student->id.'.note';
        @endphp
        <fieldset class="panel student-attendance">
            <legend>{{ $student->name }}</legend>
            <div class="attendance-fields">
                <div class="field"><label for="status-{{ $student->id }}">Kehadiran <span class="req">Wajib</span></label>
                    <select id="status-{{ $student->id }}" name="attendance[{{ $student->id }}][status]" required data-attendance-status @error($statusField) aria-invalid="true" aria-describedby="galat-{{ $statusField }}" @enderror>
                        <option value="">Belum dicatat</option>
                        @foreach(config('attendance.statuses') as $value => $label)<option value="{{ $value }}" @selected(old($statusField, $record->status ?? '') === $value)>{{ $label }}</option>@endforeach
                    </select>
                    @include('admin.partials.field-error', ['field' => $statusField])
                </div>
                <div class="field"><label for="note-{{ $student->id }}">Catatan <span class="req">Opsional</span></label><input id="note-{{ $student->id }}" name="attendance[{{ $student->id }}][note]" maxlength="250" value="{{ old($noteField, $record->note ?? '') }}" @error($noteField) aria-invalid="true" aria-describedby="galat-{{ $noteField }}" @enderror>@include('admin.partials.field-error', ['field' => $noteField])</div>
            </div>
        </fieldset>
    @endforeach
    </div>
    <div class="panel attendance-submit">
        @if($meeting->recorded)
            <div class="field"><label for="reason">Alasan koreksi <span class="req">Wajib</span></label><textarea id="reason" name="reason" rows="3" maxlength="500" required @error('reason') aria-invalid="true" aria-describedby="galat-reason" @enderror>{{ old('reason') }}</textarea>@include('admin.partials.field-error', ['field' => 'reason'])<p class="hint">Perubahan dan alasan dicatat dalam riwayat oleh server.</p></div>
        @endif
        <p class="hint" data-unsaved hidden>Isian berubah dan belum tersimpan.</p>
        <div class="attendance-actions"><button class="btn btn-primary" type="submit"><x-admin.icon name="save" />{{ $meeting->recorded ? 'Simpan koreksi' : 'Simpan absensi' }}</button><a class="btn btn-secondary" href="{{ route('teacher.dashboard', ['date' => $meeting->date->toDateString()]) }}">Batal</a></div>
        <p class="hint">Penyimpanan tidak mengirim pesan orang tua secara otomatis. Periksa penerima dan isi pesan di menu Notifikasi.</p>
    </div>
</form>
@else
<div class="empty-admin"><h2>Daftar siswa belum tersedia</h2><p>Hubungi operator sebelum mencatat absensi.</p></div>
@endif
@if($history->isNotEmpty())
<section class="panel attendance-history"><h2>Riwayat pencatatan</h2><ul>@foreach($history as $entry)<li><b>{{ $entry->actor }}</b> · {{ $entry->at->format('d/m/Y H:i') }} WITA<p>{{ $entry->description }}</p></li>@endforeach</ul></section>
@endif
@endsection
