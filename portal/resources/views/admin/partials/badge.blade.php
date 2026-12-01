@if($item->status === 'published')
    <span class="badge badge-published"><x-admin.icon name="circle-check" />Terbit</span>
@else
    <span class="badge badge-draft"><x-admin.icon name="file-pen-line" />Draf</span>
@endif
