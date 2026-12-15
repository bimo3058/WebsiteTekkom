@props(['praktikum', 'role'])
@if($praktikum && \Illuminate\Support\Facades\Schema::hasTable('eo_prak_booking_meetings'))
@php($shiftRows = app(\Modules\EOffice\Services\ManajemenPraktikum\PracticumShiftSummary::class)->rows($praktikum, auth()->user(), $role, true))
<section id="jadwal-praktikum" class="mp-card mp-settings-card mp-scheduling-widget">
    <div class="mp-card-header"><div><h2 class="mp-card-title">Jadwal Praktikum</h2><p class="mp-page-sub">Menampilkan jadwal praktikum untuk tujuh hari kedepan</p></div></div>
    <div class="mp-data-scroll" role="region" aria-label="Jadwal praktikum 7 hari mendatang" tabindex="0">
        <table class="mp-table mp-settings-table" style="min-width:640px">
            <thead><tr><th scope="col">MODUL</th><th scope="col">SHIFT</th><th scope="col">TANGGAL</th><th scope="col">WAKTU</th><th scope="col">RUANG</th></tr></thead>
            <tbody>@forelse($shiftRows as $row)
                <tr><td>{{ $row['module'] }}</td><td>{{ $row['shift'] }}</td><td>{{ $row['date'] }}</td><td style="white-space:nowrap">{{ $row['start'] }}–{{ $row['end'] }}</td><td>{{ $row['room'] }}</td></tr>
                @empty<tr><td colspan="5" class="mp-settings-empty">Tidak ada jadwal mendatang dalam 7 hari ke depan.</td></tr>
            @endforelse</tbody>
        </table>
    </div>
</section>
@endif
