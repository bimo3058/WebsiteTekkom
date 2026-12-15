<x-eoffice::manajemen-praktikum.layout :breadcrumbPraktikum="$praktikum ?? null" contentClass="mp-koor-announcements-page" pageTitle="{{ $praktikum ? $praktikum->nama : 'Belum Ada Praktikum' }} / Pengumuman">
    <x-eoffice::manajemen-praktikum.ui.datetime-picker-assets />
    @if(isset($praktikum) && $praktikum)
        <x-eoffice::manajemen-praktikum.koor-header :praktikum="$praktikum" />
    @endif


{{-- Page Header --}}
<div class="mp-page-header">
    <div class="mp-page-actions">
        @if($praktikum->is_active)
        <button onclick="document.getElementById('modalCreate').classList.remove('hidden');document.getElementById('modalCreate').classList.add('flex')" class="mp-btn primary md">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Buat Pengumuman
        </button>
        @endif
    </div>
</div>

<div class="sec-head">
    <span class="sec-bar"></span>
    <span class="sec-title">Daftar Pengumuman</span>
    <span class="sec-rule"></span>
    <span class="mp-badge neutral sm">{{ count($pengumuman ?? []) }} pengumuman</span>
</div>

<div class="flex flex-col gap-3 flex-1">
    @forelse($pengumuman ?? [] as $p)
    <div class="mp-card shrink-0" style="padding:20px;"
         onmouseover="this.style.borderColor='#B7C2DE';this.style.boxShadow='0 4px 14px rgba(11,38,110,.07)'"
         onmouseout="this.style.borderColor='#DFE1E7';this.style.boxShadow=''">
        <div class="flex items-start justify-between gap-4">
            <div class="flex-1 min-w-0">
                <div class="mp-announcement-heading flex items-center gap-2 mb-1">
                    <div style="font-size:14px;font-weight:700;color:#0D0D12;">{{ $p->judul }}</div>
                    <x-eoffice::manajemen-praktikum.ui.announcement-pin-badge :announcement="$p" />
                    @if($p->is_published)
                    <span class="mp-badge success sm"><span class="dot"></span>Dipublikasikan</span>
                    @else
                    <span class="mp-badge warning sm"><span class="dot"></span>Draft</span>
                    @endif
                </div>
                <div style="font-size:12px;color:#666D80;">{{ $p->created_at?->format('d M Y, H:i') }}</div>
                <div class="mp-announcement-copy" style="font-size:13px;color:#353849;margin-block-start:8px;line-height:1.6;">{{ $p->konten }}</div>
            </div>
            <div class="flex gap-2 shrink-0">
                @if($praktikum->is_active)
                <x-eoffice::manajemen-praktikum.ui.action-menu>
                @if((string)$p->user_id===(string)auth()->id())<x-eoffice::manajemen-praktikum.ui.announcement-pin-actions :announcement="$p" role="koor" />@endif
                <form method="POST" action="{{ route('eoffice.manprak.koor.pengumuman.destroy', $p->id) }}"
                      onsubmit="return confirm('Hapus pengumuman ini?')">
                    @csrf @method('DELETE')
                    <button type="submit" class="mp-delete-button mp-btn destructive sm" aria-label="Hapus" title="Hapus"><x-eoffice::manajemen-praktikum.ui.icon name="trash" :size="14" /></button>
                </form>
                </x-eoffice::manajemen-praktikum.ui.action-menu>
                @endif
            </div>
        </div>
    </div>
    @empty
    <div class="mp-card flex-1 flex items-center justify-center" style="min-block-size:200px;">
        <div style="padding:48px;text-align:center;">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#A4ABB8" stroke-width="1.5" stroke-linecap="round" style="margin:0 auto 12px;display:block;"><path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9M13.73 21a2 2 0 01-3.46 0"/></svg>
            <div style="font-size:13px;font-weight:500;color:#666D80;">Belum ada pengumuman.</div>
        </div>
    </div>
    @endforelse
</div>

{{-- Modal Create --}}
<div id="modalCreate" class="hidden fixed inset-0 z-50 items-center justify-center" style="background:rgba(0,0,0,0.4);" onkeydown="if(event.key==='Escape'){this.classList.add('hidden');this.classList.remove('flex')}">
    <div role="dialog" aria-modal="true" aria-label="Buat Pengumuman" tabindex="-1" class="mp-remaining-dialog bg-white rounded-2xl shadow-xl w-full max-w-lg mx-4 overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b border-[#DFE1E7]">
            <div class="font-bold text-[16px] text-[#0D0D12]">Buat Pengumuman Baru</div>
        </div>
        <form method="POST" action="{{ route('eoffice.manprak.koor.pengumuman.store') }}" class="p-6">
            @csrf
            <input type="hidden" name="praktikum_id" value="{{ $praktikum?->id }}">
            <div class="flex flex-col gap-4">
                <div>
                    <label class="block text-[12px] font-semibold text-[#353849] mb-1">Judul <span class="text-red-500">*</span></label>
                    <input type="text" name="judul" required placeholder="Judul pengumuman..." class="mp-input w-full">
                </div>
                <div>
                    <label class="block text-[12px] font-semibold text-[#353849] mb-1">Isi Pengumuman <span class="text-red-500">*</span></label>
                    <textarea name="konten" rows="5" required placeholder="Tulis isi pengumuman di sini..."
                              class="mp-input w-full resize-none"></textarea>
                </div>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="is_published" value="1" checked class="accent-[#0B266E]">
                    <span style="font-size:12px;font-weight:600;color:#353849;">Publikasikan langsung</span>
                </label>
            </div>
            <div class="mp-modal-footer mp-modal-footer-bleed flex gap-2 mt-5" style="--mp-modal-footer-radius:16px;">
                <button type="button" onclick="document.getElementById('modalCreate').classList.add('hidden');document.getElementById('modalCreate').classList.remove('flex')"
                        class="mp-btn secondary md flex-1">Batal</button>
                <button type="submit" class="mp-btn primary md flex-1">Simpan</button>
            </div>
        </form>
    </div>
</div>

</x-eoffice::manajemen-praktikum.layout>
