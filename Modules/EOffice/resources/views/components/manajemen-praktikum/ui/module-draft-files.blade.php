@props(['item', 'editable' => false])
<div style="margin-top:12px;display:grid;gap:8px;min-width:0">
    @if(!$item->hasFileSnapshotAttribute())
        <p class="mp-settings-description" role="status">{{ \Modules\EOffice\Models\PengajuanModulItem::SNAPSHOT_UNAVAILABLE }}</p>
    @elseif($item->file_snapshot === null && $item->modul_sumber_id)
        <p class="mp-settings-description">Draft lama belum memiliki snapshot file. Buat ulang draft sebelum diajukan.</p>
    @else
        @forelse($item->file_snapshot ?? [] as $index => $file)
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                @if(!empty($file['file_path']))
                <a class="mp-btn secondary sm" target="_blank" rel="noopener" href="{{ route('eoffice.manprak.module-draft-files.show', [$item, $index]) }}">{{ $file['judul'] }} @if($file['removed'] ?? false)(Tidak digunakan)@endif</a>
                @else<span>{{ $file['judul'] }}</span>@endif
            </div>
        @empty<p class="mp-settings-description">Belum ada file dalam draft.</p>@endforelse
    @endif
</div>
