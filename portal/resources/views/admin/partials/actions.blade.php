<div class="row-actions">
    <a class="btn btn-secondary btn-sm" href="{{ route('admin.publikasi.edit', $item->id) }}"><x-admin.icon name="pencil" />Ubah</a>
    <form method="POST" action="{{ route($item->status === 'published' ? 'admin.publikasi.unpublish' : 'admin.publikasi.publish', $item->id) }}">
        @csrf
        @method('PATCH')
        <button class="btn btn-secondary btn-sm" type="submit">
            <x-admin.icon :name="$item->status === 'published' ? 'undo-2' : 'send'" />
            {{ $item->status === 'published' ? 'Tarik ke draf' : 'Terbitkan' }}
        </button>
    </form>
    <a class="btn btn-danger-ghost btn-sm" href="{{ route('admin.publikasi.confirm-delete', $item->id) }}"
       data-confirm-delete data-delete-title="{{ $item->title }}" data-delete-action="{{ route('admin.publikasi.destroy', $item->id) }}"
       aria-label="Hapus {{ $item->title }}"><x-admin.icon name="trash-2" />Hapus</a>
</div>
