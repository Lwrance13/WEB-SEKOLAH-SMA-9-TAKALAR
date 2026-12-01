@props(['type'])
<div class="empty">
    <x-admin.icon :name="config('admin.types')[$type]['icon']" />
    <b>{{ ['news' => 'Belum ada berita.', 'announcement' => 'Belum ada pengumuman.', 'event' => 'Belum ada agenda mendatang.'][$type] }}</b>
    <span>Konten yang diterbitkan operator akan tampil di sini.</span>
</div>
