@php
    $pageTitle = ($praktikum->nama ?? 'Praktikum') . ' / Pengumuman';
@endphp
<x-eoffice::manajemen-praktikum.layout contentClass="mp-assistant-announcements-page" :breadcrumbPraktikum="$praktikum ?? null" :pageTitle="$pageTitle">
    <x-eoffice::manajemen-praktikum.ui.datetime-picker-assets />

    <div x-data="pengumumanManager()">
        {{-- Flash Messages --}}
        @if(session('success'))
            <div class="mp-flash mp-flash-success shrink-0 mb-4">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
                    stroke-linecap="round">
                    <polyline points="20 6 9 17 4 12" />
                </svg>
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="mp-flash mp-flash-error shrink-0 mb-4">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
                    stroke-linecap="round">
                    <circle cx="12" cy="12" r="10" />
                    <line x1="15" y1="9" x2="9" y2="15" />
                    <line x1="9" y1="9" x2="15" y2="15" />
                </svg>
                {{ session('error') }}
            </div>
        @endif

        @if(isset($praktikum) && $praktikum)
            <x-eoffice::manajemen-praktikum.asprak-header :praktikum="$praktikum" activeTab="pengumuman" />
        @endif

        @if($praktikumList->isEmpty())
            <div class="mp-alert warning shrink-0">Anda belum terdaftar sebagai asisten praktikum di praktikum manapun.
                Hubungi koordinator untuk aktivasi.</div>
        @else

            {{-- -- Daftar Pengumuman -- --}}
            <div style="display:flex; flex-direction:column; gap:16px;">
                @forelse($pengumumans as $p)
                    @php
                        $isMine = $p->user_id === auth()->id();
                        $editableAttachments=$isMine?collect($p->lampiran??[])->map(function($file){
                            $path=is_array($file)?($file['path']??''):$file;
                            $name=is_array($file)?($file['name']??basename($path)):basename($path);
                            return ['path'=>$path,'name'=>$name,'url'=>app(\Modules\EOffice\Services\ManajemenPraktikum\PracticumAttachments::class)->publicUrl($path,'eoffice',$name)];
                        })->values()->all():[];
                    @endphp
                    <div style="min-inline-size:0;max-inline-size:100%;overflow-wrap:anywhere;border:1px solid #DFE1E7; background:#fff; border-radius:14px; padding:15px 24px; position:relative; box-shadow: 0 2px 4px rgba(0,0,0,0.02); transition:all 0.2s ease;"
                        onmouseover="this.style.boxShadow='0 4px 14px rgba(17,24,39,0.05)';"
                        onmouseout="this.style.boxShadow='0 2px 4px rgba(0,0,0,0.02)';">

                        {{-- Pengarang --}}
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-block-end:10px;">
                            <x-eoffice::manajemen-praktikum.ui.announcement-author :announcement="$p" />

                            @if($isMine && $praktikum?->is_active)
                                <x-eoffice::manajemen-praktikum.ui.action-menu>
                                    <x-eoffice::manajemen-praktikum.ui.announcement-pin-actions :announcement="$p" role="asprak" />
                                    <button type="button" class="primary" data-judul="{{ $p->judul }}" data-konten="{{ $p->konten }}" data-files="{{ json_encode($editableAttachments) }}"
                                        @click="openEditModal({{ $p->id }}, $el.dataset.judul, $el.dataset.konten, JSON.parse($el.dataset.files))">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z" /></svg>Edit Pengumuman
                                    </button>
                                    <form method="POST" action="{{ route('eoffice.manprak.asprak.pengumuman.destroy', $p->id) }}"
                                        onsubmit="return confirm('Apakah Anda yakin ingin menghapus pengumuman ini?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="destructive" aria-label="Hapus Pengumuman" title="Hapus Pengumuman"><x-eoffice::manajemen-praktikum.ui.icon name="trash" :size="14" />Hapus Pengumuman</button>
                                    </form>
                                </x-eoffice::manajemen-praktikum.ui.action-menu>
                            @endif
                        </div>

                        {{-- Konten --}}
                        <div style="margin:10px 0 0 0;">
                            <h3
                                style="font-size:15px; font-weight:700; color:#111827; margin:0 0 4px 0; line-height:1.4; padding:0;">
                                {{ $p->judul }}
                                <x-eoffice::manajemen-praktikum.ui.announcement-pin-badge :announcement="$p" />
                            </h3>
                            <p class="mp-announcement-copy" style="font-size:13px; color:#374151; margin:0; padding:0; line-height:1.6;">{{ $p->konten }}</p>
                        </div>

                        {{-- Lampiran if any --}}
                        @if(!empty($p->lampiran))
                            <div class="mp-announcement-attachments" style="display:flex; gap:12px; flex-wrap:wrap; margin-block-start: 10px;">
                                @foreach($p->lampiran as $lamp)
                                    @php $baseName = isset($lamp['name']) ? $lamp['name'] : pathinfo($lamp['path'], PATHINFO_BASENAME); @endphp
                                    <a rel="noopener noreferrer" href="{{ app(\Modules\EOffice\Services\ManajemenPraktikum\PracticumAttachments::class)->publicUrl($lamp['path'], 'eoffice', $baseName) }}"
                                        target="_blank" title="{{ $baseName }}"
                                        style="display: flex; flex-direction: column; inline-size: 140px; block-size: 140px; border: 1px solid #DFE1E7; border-radius: 8px; overflow: hidden; text-decoration: none; background: #fff; box-shadow: 0 1px 2px rgba(0,0,0,0.02); transition:transform 0.15s, box-shadow 0.15s;"
                                        onmouseover="this.style.transform='translateY(-2px)'; this.style.boxShadow='0 4px 12px rgba(0,0,0,0.05)';"
                                        onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='none';">
                                        <div
                                            style="flex: 1; display: flex; align-items: center; justify-content: center; background: #F9FAFB;">
                                            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#D1D5DB"
                                                stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M13 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"></path>
                                                <polyline points="13 2 13 9 20 9"></polyline>
                                            </svg>
                                        </div>
                                        <div
                                            style="background: #0B266E; color: #fff; padding: 10px 12px; font-size: 13px; font-weight: 600; text-align: center; text-overflow: ellipsis; overflow: hidden; white-space: nowrap;">
                                            {{ $baseName }}
                                        </div>
                                    </a>
                                @endforeach
                            </div>
                        @else
                            <div style="display:none;"></div>
                        @endif
                    </div>
                @empty
                    <div class="mp-card shrink-0"
                        style="min-block-size:180px;display:flex;align-items:center;justify-content:center;">
                        <div style="padding:36px;text-align:center;">
                            <x-eoffice::manajemen-praktikum.ui.empty-icon name="bell" />
                            <div style="font-size:14px;font-weight:600;color:#0D0D12;margin-block-end:4px;">Belum Ada Pengumuman
                            </div>
                            <div style="font-size:12px;color:#666D80;">Jadilah yang pertama menulis pengumuman untuk praktikum
                                ini.</div>
                        </div>
                    </div>
                @endforelse
            </div>

            {{-- Floating Buat Pengumuman Button --}}
            <button @click="showModal = true" type="button"
                data-announcement-create style="position:fixed; inset-block-end:32px; inset-inline-end:24px; z-index:50; background:#0B266E; color:white; border:none; border-radius:8px; padding:10px 20px; font-size:14px; font-weight:600; cursor:pointer; display:flex; align-items:center; gap:8px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1), 0 2px 4px -1px rgba(0,0,0,0.06); transition:transform 0.2s, background 0.2s;"
                onmouseover="this.style.transform='translateY(-2px)'; this.style.background='#1F2D59';"
                onmouseout="this.style.transform='translateY(0)'; this.style.background='#293C79';">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                    stroke-linecap="round">
                    <line x1="12" y1="5" x2="12" y2="19"></line>
                    <line x1="5" y1="12" x2="19" y2="12"></line>
                </svg>
                Buat Pengumuman
            </button>

            {{-- Modal Form Buat Pengumuman (Admin-style animation) --}}
            <div x-show="showModal" style="display:none;"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 transition-all duration-300"
                x-cloak>
                <div role="dialog" aria-modal="true" aria-label="Buat Pengumuman" tabindex="-1" class="mp-remaining-dialog relative bg-white rounded-xl shadow-2xl w-150 max-w-[90%] max-h-[90vh] overflow-y-auto"
                    style="border:1px solid #E5E7EB;" @keydown.escape.window="showModal = false" @click.away="showModal = false" x-show="showModal"
                    x-transition:enter="transition ease-out duration-300"
                    x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave="transition ease-in duration-200"
                    x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95">

                    <div
                        style="padding:20px 24px; border-block-end:1px solid #E5E7EB; display:flex; justify-content:space-between; align-items:center;">
                        <h2 style="font-size:18px; font-weight:700; color:#111827; margin:0;">Tulis Pengumuman Baru</h2>
                    </div>

                    <div style="padding:24px;">
                        <form method="POST" action="{{ route('eoffice.manprak.asprak.pengumuman.store') }}"
                            enctype="multipart/form-data" style="display:flex; flex-direction:column; gap:16px;">
                            @csrf
                            <input type="hidden" name="praktikum_id" value="{{ $asprak->praktikum_id ?? $praktikum->id }}">

                            <div>
                                <label
                                    style="display:block; font-size:13px; font-weight:600; margin-block-end:6px; color:#374151;">
                                    Judul Pengumuman <span style="color:#DC2626;">*</span>
                                </label>
                                <input name="judul" required placeholder="Masukkan judul..."
                                    style="inline-size:100%; padding:10px 14px; border:1px solid #D1D5DB; border-radius:8px; font-size:14px; color:#111827;"
                                    value="{{ old('judul') }}">
                            </div>

                            <div>
                                <label
                                    style="display:block; font-size:13px; font-weight:600; margin-block-end:6px; color:#374151;">
                                    Isi Pengumuman <span style="color:#DC2626;">*</span>
                                </label>
                                <textarea name="konten" class="mp-announcement-textarea" rows="10" maxlength="1000" required
                                    placeholder="Tulis isi pengumuman... (Maks. 1000 karakter)"
                                    style="inline-size:100%; padding:10px 14px; border:1px solid #D1D5DB; border-radius:8px; font-size:14px; color:#111827; resize:vertical; min-block-size:80px; max-block-size:120px;">{{ old('konten') }}</textarea>
                            </div>

                            <div>
                                <label
                                    style="display:block; font-size:13px; font-weight:600; margin-block-end:6px; color:#374151;">
                                    Lampiran
                                </label>

                                <div style="display:flex;flex-direction:column;gap:8px;margin-block-end:8px;">
                                    <button type="button" @click="$refs.fileInput.click()"
                                        style="inline-size:100%; padding:10px; border:1px dashed #D1D5DB; border-radius:8px; background:#F9FAFB; color:#293C79; font-size:13px; font-weight:600; cursor:pointer; display:flex; justify-content:center; align-items:center; gap:8px; transition:all 0.2s;"
                                        onmouseover="this.style.background='#F3F4F6'; this.style.borderColor='#9CA3AF';"
                                        onmouseout="this.style.background='#F9FAFB'; this.style.borderColor='#D1D5DB';">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                            stroke-width="2" stroke-linecap="round">
                                            <line x1="12" y1="5" x2="12" y2="19"></line>
                                            <line x1="5" y1="12" x2="19" y2="12"></line>
                                        </svg>
                                        Tambah Berkas
                                    </button>
                                    <div
                                        style="display:flex; justify-content:space-between; align-items:center; font-size:11px; color:#9CA3AF;">
                                        <span x-text="files.length + ' / 3 file terpilih'"></span>
                                        <span>Maks. 5MB per file</span>
                                    </div>
                                </div>
                                <input type="file" x-ref="fileInput" style="display:none" multiple accept="*/*"
                                    @change="addFiles($event, 'create')">
                                <input type="file" id="hidden-lampiran" name="lampiran[]" multiple style="display:none">

                                <div style="display:flex;flex-direction:column;gap:6px;">
                                    <template x-for="(file, index) in files" :key="index">
                                        <div
                                            style="display:flex;align-items:center;justify-content:space-between;padding:8px 12px;background:#F9FAFB;border:1px solid #E5E7EB;border-radius:6px;">
                                            <div style="display:flex;align-items:center;gap:8px;overflow:hidden;">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#6B7280"
                                                    stroke-width="2" stroke-linecap="round">
                                                    <path
                                                        d="M21.44 11.05l-9.19 9.19a6 6 0 01-8.49-8.49l9.19-9.19a4 4 0 015.66 5.66l-9.2 9.19a2 2 0 01-2.83-2.83l8.49-8.48" />
                                                </svg>
                                                <span x-text="file.name"
                                                    style="font-size:12px;color:#374151;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-inline-size:300px;"></span>
                                            </div>
                                            <button type="button" @click="removeFile(index, 'create')" title="Hapus"
                                                style="color:#DC2626;background:none;border:none;cursor:pointer;">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                                                    stroke="currentColor" stroke-width="2" stroke-linecap="round">
                                                    <line x1="18" y1="6" x2="6" y2="18" />
                                                    <line x1="6" y1="6" x2="18" y2="18" />
                                                </svg>
                                            </button>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <div class="mp-modal-footer mp-modal-footer-bleed" style="display:flex;justify-content:flex-end; gap:12px; margin-block-start:8px;">
                                <button type="button" @click="showModal = false" class="mp-btn secondary md" style="color:#353849;">Batal</button>
                                <button type="submit" class="mp-btn primary md" style="background:#0B266E;color:#FFFFFF;">Kirim Pengumuman</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Modal Form Edit Pengumuman --}}
            <div x-show="editModal.open" style="display:none;"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 transition-all duration-300"
                x-cloak>
                <div role="dialog" aria-modal="true" aria-label="Edit Pengumuman" tabindex="-1" class="mp-remaining-dialog relative bg-white rounded-xl shadow-2xl w-150 max-w-[90%] max-h-[90vh] overflow-y-auto"
                    style="border:1px solid #E5E7EB;" @keydown.escape.window="editModal.open = false" @click.away="editModal.open = false" x-show="editModal.open"
                    x-transition:enter="transition ease-out duration-300"
                    x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave="transition ease-in duration-200"
                    x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95">

                    <div
                        style="padding:20px 24px; border-block-end:1px solid #E5E7EB; display:flex; justify-content:space-between; align-items:center;">
                        <h2 style="font-size:18px; font-weight:700; color:#111827; margin:0;">Edit Pengumuman</h2>
                    </div>

                    <div style="padding:24px;">
                        <form method="POST"
                            :action="`{{ route('eoffice.manprak.asprak.pengumuman.index') }}/${editModal.id}`"
                            enctype="multipart/form-data" style="display:flex; flex-direction:column; gap:16px;">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="attachments_managed" value="1">
                            <input type="hidden" name="praktikum_id" value="{{ $asprak->praktikum_id ?? $praktikum->id }}">

                            <div>
                                <label
                                    style="display:block; font-size:13px; font-weight:600; margin-block-end:6px; color:#374151;">
                                    Judul Pengumuman <span style="color:#DC2626;">*</span>
                                </label>
                                <input name="judul" x-model="editModal.judul" required placeholder="Masukkan judul..."
                                    style="inline-size:100%; padding:10px 14px; border:1px solid #D1D5DB; border-radius:8px; font-size:14px; color:#111827;">
                            </div>

                            <div>
                                <label
                                    style="display:block; font-size:13px; font-weight:600; margin-block-end:6px; color:#374151;">
                                    Isi Pengumuman <span style="color:#DC2626;">*</span>
                                </label>
                                <textarea name="konten" class="mp-announcement-textarea" x-model="editModal.konten" rows="10" maxlength="1000" required
                                    placeholder="Tulis isi pengumuman... (Maks. 1000 karakter)"
                                    style="inline-size:100%; padding:10px 14px; border:1px solid #D1D5DB; border-radius:8px; font-size:14px; color:#111827; resize:vertical; min-block-size:80px; max-block-size:120px;"></textarea>
                            </div>

                            <div>
                                <label
                                    style="display:block; font-size:13px; font-weight:600; margin-block-end:6px; color:#374151;">
                                    Berkas Lampiran
                                </label>
                                <div x-show="retainedFiles.length" style="margin-block-end:16px">
                                    <div style="font-size:13px;font-weight:600;color:#353849;margin-block-end:8px">Berkas Saat Ini:</div>
                                    <template x-for="(file,index) in retainedFiles" :key="file.path">
                                        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:8px 12px;border:1px solid #DFE1E7;border-radius:8px;background:#F8F9FB;margin-block-end:6px;min-inline-size:0">
                                            <input type="hidden" name="retained_files[]" :value="file.path">
                                            <a :href="file.url" target="_blank" rel="noopener noreferrer" :title="file.name" style="display:flex;align-items:center;gap:8px;min-inline-size:0;color:#0B266E;font-size:13px;text-decoration:none"><x-eoffice::manajemen-praktikum.ui.icon name="file" size="16" /><span x-text="file.name" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis"></span></a>
                                            <button type="button" @click="retainedFiles.splice(index,1)" aria-label="Hapus lampiran" style="flex-shrink:0;border:0;background:transparent;color:#DF1C41;cursor:pointer;padding:4px" class="mp-delete-button" title="Hapus"><x-eoffice::manajemen-praktikum.ui.icon name="trash" :size="14" /></button>
                                        </div>
                                    </template>
                                </div>

                                <div style="display:flex;flex-direction:column;gap:8px;margin-block-end:8px;">
                                    <button type="button" @click="$refs.fileInputEdit.click()"
                                        style="inline-size:100%; padding:10px; border:1px dashed #D1D5DB; border-radius:8px; background:#F9FAFB; color:#293C79; font-size:13px; font-weight:600; cursor:pointer; display:flex; justify-content:center; align-items:center; gap:8px; transition:all 0.2s;"
                                        onmouseover="this.style.background='#F3F4F6'; this.style.borderColor='#9CA3AF';"
                                        onmouseout="this.style.background='#F9FAFB'; this.style.borderColor='#D1D5DB';">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                            stroke-width="2" stroke-linecap="round">
                                            <line x1="12" y1="5" x2="12" y2="19"></line>
                                            <line x1="5" y1="12" x2="19" y2="12"></line>
                                        </svg>
                                        Tambah Berkas
                                    </button>
                                    <div
                                        style="display:flex; justify-content:space-between; align-items:center; font-size:11px; color:#9CA3AF;">
                                        <span x-text="(retainedFiles.length + editFiles.length) + ' / 3 berkas terpilih'"></span>
                                        <span>Maks. 5MB per file</span>
                                    </div>
                                </div>
                                <input type="file" x-ref="fileInputEdit" style="display:none" multiple accept="*/*"
                                    @change="addFiles($event, 'edit')">
                                <input type="file" id="hidden-lampiran-edit" name="lampiran[]" multiple
                                    style="display:none">

                                <div style="display:flex;flex-direction:column;gap:6px;">
                                    <template x-for="(file, index) in editFiles" :key="index">
                                        <div
                                            style="display:flex;align-items:center;justify-content:space-between;padding:8px 12px;background:#F9FAFB;border:1px solid #E5E7EB;border-radius:6px;">
                                            <div style="display:flex;align-items:center;gap:8px;overflow:hidden;">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#6B7280"
                                                    stroke-width="2" stroke-linecap="round">
                                                    <path
                                                        d="M21.44 11.05l-9.19 9.19a6 6 0 01-8.49-8.49l9.19-9.19a4 4 0 015.66 5.66l-9.2 9.19a2 2 0 01-2.83-2.83l8.49-8.48" />
                                                </svg>
                                                <span x-text="file.name"
                                                    style="font-size:12px;color:#374151;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-inline-size:300px;"></span>
                                            </div>
                                            <button type="button" @click="removeFile(index, 'edit')" title="Hapus"
                                                style="color:#DC2626;background:none;border:none;cursor:pointer;">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                                                    stroke="currentColor" stroke-width="2" stroke-linecap="round">
                                                    <line x1="18" y1="6" x2="6" y2="18" />
                                                    <line x1="6" y1="6" x2="18" y2="18" />
                                                </svg>
                                            </button>
                                        </div>
                                    </template>
                                </div>
                            </div>


                            <div class="mp-modal-footer mp-modal-footer-bleed" style="display:flex;justify-content:flex-end; gap:12px; margin-block-start:8px;">
                                <button type="button" @click="editModal.open = false" class="mp-btn secondary md" style="color:#353849;">Batal</button>
                                <button type="submit" class="mp-btn primary md" style="background:#0B266E;color:#FFFFFF;">Simpan Perubahan</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

        @endif {{-- end if praktikumList not empty --}}

    </div>

    <script>
        function pengumumanManager() {
            return {
                showModal: false,
                files: [],
                editFiles: [],
                retainedFiles: [],
                editModal: {
                    open: false,
                    id: null,
                    judul: '',
                    konten: ''
                },
                addFiles(e, type) {
                    let selectedFiles = Array.from(e.target.files);
                    const oversizedFile = selectedFiles.find(file => file.size > 5 * 1024 * 1024);
                    if (oversizedFile) {
                        alert('File ' + oversizedFile.name + ' melebihi batas 5MB.');
                        e.target.value = '';
                        return;
                    }
                    let currentFiles = type === 'edit' ? this.editFiles : this.files;
                    let retainedCount = type === 'edit' ? this.retainedFiles.length : 0;
                    let totalFiles = currentFiles.length + retainedCount + selectedFiles.length;

                    if (totalFiles > 3) {
                        alert('Maksimal 3 file yang dapat diunggah!');
                        selectedFiles = selectedFiles.slice(0, Math.max(0, 3 - currentFiles.length - retainedCount));
                    }

                    if (type === 'edit') {
                        this.editFiles = [...this.editFiles, ...selectedFiles];
                    } else {
                        this.files = [...this.files, ...selectedFiles];
                    }

                    this.syncInput(type);
                    e.target.value = ''; // reset so same file can be picked again
                },
                removeFile(index, type) {
                    if (type === 'edit') {
                        this.editFiles.splice(index, 1);
                    } else {
                        this.files.splice(index, 1);
                    }
                    this.syncInput(type);
                },
                syncInput(type) {
                    let dt = new DataTransfer();
                    let currentFiles = type === 'edit' ? this.editFiles : this.files;

                    currentFiles.forEach(file => dt.items.add(file));

                    if (type === 'edit') {
                        document.getElementById('hidden-lampiran-edit').files = dt.files;
                    } else {
                        document.getElementById('hidden-lampiran').files = dt.files;
                    }
                },
                openEditModal(id, judul, konten, existingFiles = []) {
                    this.editModal.id = id;
                    this.editModal.judul = judul;
                    this.editModal.konten = konten;
                    this.editFiles = [];
                    this.retainedFiles = existingFiles.map(file => ({...file}));
                    this.syncInput('edit');
                    this.editModal.open = true;
                }
            }
        }
    </script>
</x-eoffice::manajemen-praktikum.layout>
