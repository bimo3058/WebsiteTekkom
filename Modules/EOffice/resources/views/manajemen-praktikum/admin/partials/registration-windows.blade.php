@if(isset($registrationWindows) && $registrationWindows)
<section class="mp-card" style="margin-block-end:16px">
    <div class="mp-card-header"><h2 class="mp-card-title">Masa Pendaftaran</h2></div>
    <div class="mp-data-scroll" tabindex="0" role="region" aria-label="Seluruh masa pendaftaran">
        <table class="mp-table" style="min-inline-size:640px">
            <thead><tr><th>Praktikum</th><th>Dibuka oleh</th><th>Mulai</th><th>Selesai</th><th>Status</th></tr></thead>
            <tbody>@forelse($registrationWindows as $window)<tr>
                <td><a href="{{ request()->fullUrlWithQuery(['praktikum_id' => $window->praktikum_id, 'page' => 1]) }}#daftar-pendaftaran">{{ $window->praktikum?->nama ?? 'Arsip praktikum' }}</a></td>
                <td>{{ $window->dibukaOleh?->name ?? 'Tidak tersedia' }}</td>
                <td>{{ $window->dibuka_pada?->format('d M Y, H:i') ?? '—' }}</td>
                <td>{{ $window->ditutup_pada?->format('d M Y, H:i') ?? '—' }}</td>
                <td>
                    @if($window->isSedangBuka())
                    <span class="mp-badge success sm">Dibuka</span>
                    @elseif($window->is_aktif && $window->dibuka_pada?->isFuture())
                    <span class="mp-badge warning sm">Terjadwal</span>
                    @else
                    <span class="mp-badge sm">Ditutup</span>
                    @endif
                </td>
            </tr>@empty<tr><td colspan="5">Belum ada masa pendaftaran.</td></tr>@endforelse</tbody>
        </table>
    </div>
    <x-eoffice::manajemen-praktikum.ui.pagination :paginator="$registrationWindows" :options="[10]" perPageName="windows_per_page" />
</section>
@endif
