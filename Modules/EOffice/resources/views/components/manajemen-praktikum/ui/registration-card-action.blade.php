@props(['window', 'registration' => null])
@php
    $results = app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationResults::class);
    $isOpen = $results->isOpen($window);
    $ready = $registration && $results->ready($window);
@endphp
<div class="mt-auto" style="display:grid;gap:10px;">
    @if($isOpen)
        <button type="button" @click="open=true" class="mp-btn primary md w-full" style="background:#0B266E;color:#fff;justify-content:center;">Lihat Pendaftaran</button>
    @else
        <button type="button" disabled class="mp-btn md w-full" style="background:#E9EDF2;color:#808897;cursor:not-allowed;justify-content:center;">Pendaftaran ditutup</button>
    @endif
    @if($registration)
        @if($ready)
            <button type="button" @click="open=true" class="mp-btn primary md w-full" style="background:#0B266E;color:#fff;justify-content:center;"
                @if(request('hasil') === $window->jenis && request('praktikum_id') === (string) $window->praktikum_id) x-init="open=true" @endif>Lihat Pengumuman</button>
        @elseif(!$isOpen)
            <button type="button" @click="open=true" class="mp-btn secondary md w-full" style="justify-content:center;">Lihat Pendaftaran</button>
        @endif
    @endif
</div>
