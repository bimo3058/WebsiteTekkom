<x-eoffice::manajemen-praktikum.layout contentClass="mp-module-history-page" :breadcrumbPraktikum="$praktikum" pageTitle="Riwayat Modul">
    <div class="mp-page-header"><div><h1 class="mp-page-title">Riwayat Modul</h1><p class="mp-page-sub">{{ $source->nama }} · {{ $source->semester }} {{ $source->tahun_ajaran }}. Hanya baca; perubahan dilakukan pada draft tahun ajaran tujuan.</p></div></div>
    @foreach($source->modul->sortBy('urutan') as $module)
    <section class="mp-card" style="padding:16px;margin-block-end:16px"><h2 class="mp-card-title">{{ $module->urutan }}. {{ $module->nama }}</h2>
        @forelse($module->materi as $material)
        <div class="mp-module-history-material" style="margin-block-start:8px;overflow-wrap:anywhere">
            @if($material->file_path)<a class="mp-btn secondary sm" target="_blank" rel="noopener" href="{{ route('eoffice.manprak.module-history.document', [$praktikum, $source, $material]) }}">{{ $material->judul }}</a>@else{{ $material->judul }}@endif
            <span class="mp-module-history-author">Penyusun: {{ $material->user?->name ?? 'Tidak tersedia' }}</span>
        </div>
        @empty<p>Belum ada file.</p>@endforelse
    </section>
    @endforeach
    <section class="mp-card" style="padding:16px"><h2 class="mp-card-title">Histori Persetujuan</h2>
        @forelse($source->pengajuanModul->sortByDesc('versi') as $proposal)
        <p style="margin-block-start:8px;overflow-wrap:anywhere">Versi {{ $proposal->versi }} · {{ $proposal->status }} · Penyusun: {{ $proposal->pengaju?->name ?? 'Tidak tersedia' }} · Reviewer: {{ $proposal->reviewer?->name ?? 'Belum direview' }} · {{ $proposal->direview_at?->format('d M Y, H:i') }} · {{ $proposal->catatan_reviewer }}</p>
        @empty<p>Belum ada histori persetujuan.</p>@endforelse
    </section>
</x-eoffice::manajemen-praktikum.layout>
