@if(session('success'))
    <div class="flash flash-success" role="status"><x-admin.icon name="circle-check" /><span>{{ session('success') }}</span></div>
@endif
@if(session('error'))
    <div class="flash flash-error" role="alert"><x-admin.icon name="circle-alert" /><span>{{ session('error') }}</span></div>
@endif
@if($errors->any())
    <div class="error-summary" id="ringkasan-galat" tabindex="-1" role="alert" data-error-summary>
        <h2>Periksa isian atau tindakan berikut</h2>
        <ul>
            @foreach($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif
