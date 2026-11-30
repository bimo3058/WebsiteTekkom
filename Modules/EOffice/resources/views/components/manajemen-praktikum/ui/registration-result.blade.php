@props(['window', 'registration' => null])
@php
    $results = app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationResults::class);
    $ready = $registration && $results->ready($window);
    $accepted = $ready ? $results->accepted($window, auth()->id()) : collect();
@endphp
@if($ready)
    <p style="font-size:13px;color:#666D80;margin:0 0 16px;">Daftar mahasiswa yang diterima sebagai {{ $window->jenis === 'koor' ? 'koordinator' : 'asisten praktikum' }}.</p>
    <div style="overflow-x:auto;border:1px solid #DFE1E7;border-radius:10px;">
        <table class="w-full" style="font-size:13px;border-collapse:collapse;">
            <thead style="background:#F9FAFB;"><tr><th class="mp-th text-left" style="padding:12px;width:44px;">No</th><th class="mp-th text-left" style="padding:12px;">Nama Mahasiswa</th></tr></thead>
            <tbody>
                @forelse($accepted as $student)
                    <tr style="border-top:1px solid #DFE1E7;">
                        <td style="padding:12px;vertical-align:top;">{{ $loop->iteration }}</td>
                        <td style="padding:12px;overflow-wrap:anywhere;"><x-eoffice::manajemen-praktikum.ui.staff-person :user="$student" :showEmail="true" :wrap="true" /></td>
                    </tr>
                @empty
                    <tr><td colspan="2" style="padding:24px;text-align:center;color:#666D80;">Belum ada mahasiswa yang diterima.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@else
    <div style="display:flex;align-items:center;justify-content:center;gap:12px;padding:24px 0;color:#666D80;">
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true" style="flex-shrink:0;"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
        <span style="font-size:14px;font-weight:600;">Tunggu informasi selanjutnya</span>
    </div>
@endif
