@props(['type' => 'AC'])
<span x-data="{open:false}" style="display:inline-flex;vertical-align:middle">
    <button type="button" @click.stop="open=true" class="mp-icon-button" aria-label="Informasi Tenggat {{ $type }}" title="Informasi Tenggat {{ $type }}" style="border:0;background:transparent;color:#666D80;padding:2px;min-inline-size:24px;min-block-size:24px;display:inline-flex;align-items:center;justify-content:center"><x-eoffice::manajemen-praktikum.ui.icon name="info" :size="16" /></button>
    <template x-teleport="body">
        <div class="mp-confirm-special" x-show="open" x-cloak @click.self="open=false" @keydown.escape.window="open=false" style="display:none">
            <section role="dialog" aria-modal="true" aria-label="Informasi Tenggat {{ $type }}" style="inline-size:480px;max-inline-size:calc(100vw - 32px);max-block-size:calc(100dvh - 32px);overflow:auto;background:white;border-radius:14px;box-shadow:0 20px 60px #0003">
                <h2 style="margin:0;padding:20px 22px;border-block-end:1px solid #DFE1E7;font-size:16px;font-weight:700;color:#353849">Informasi Tenggat {{ $type }}</h2>
                <div style="padding:20px 22px;font-size:13px;line-height:1.7;color:#666D80">
                    @if($type === 'AC')
                        Apabila mahasiswa mengumpulkan tugas melebihi tenggat AC sebelum tenggat ACC maka status pengumpulannya <span class="mp-badge warning sm">Terlambat</span>.
                    @else
                        Apabila tenggat ACC sudah terlewat, mahasiswa tidak dapat mengumpulkan tugas. Hubungi asisten terkait untuk mengubahnya.
                    @endif
                </div>
                <div class="mp-modal-footer"><button type="button" class="mp-btn primary md" @click="open=false">Mengerti</button></div>
            </section>
        </div>
    </template>
</span>
