<template x-teleport="body">
    <div x-show="slotOpen" x-cloak x-transition.opacity class="mp-schedule-modal-mask" @click.self="slotOpen=false;$dispatch('calendar-selection-cancelled')" @keydown.escape.window="slotOpen=false;$dispatch('calendar-selection-cancelled')">
        <section class="mp-schedule-modal mp-scheduling-dialog" style="display:flex;flex-direction:column;overflow:hidden;border:1px solid var(--c-border,#DFE1E7);" role="dialog" aria-modal="true" aria-labelledby="slot-dialog-title">
            <div class="mp-schedule-modal-header"><div><h2 id="slot-dialog-title">Rancangan Booking Praktikum</h2><p x-text="calendarSlot ? calendarSlot.roomName+' · '+calendarSlot.date.split('-').reverse().join('/')+' · '+slotStart+'–'+slotEnd+' WIB' : ''"></p></div></div>
            <form @submit.prevent="applyCalendarSlot()" style="display:flex;flex-direction:column;min-block-size:0;overflow:hidden;">
                <div class="mp-settings-body" style="overflow-y:auto;min-block-size:0;">
                    @php
                        $borrower = isset($package) && $package->exists ? $package->requester : auth()->user();
                        $borrowerStudent = $borrower && \Illuminate\Support\Facades\Schema::hasTable('students') ? $borrower->student : null;
                        $borrowerNumber = $borrowerStudent?->student_number;
                        $borrowerPhone = $borrower?->getAttributes()['whatsapp'] ?? '';
                    @endphp
                    <fieldset disabled aria-label="Data akun peminjam" style="border:0;padding:0;margin:0;min-inline-size:0">
                        <div class="mp-schedule-controls">
                            <div><label class="mp-settings-label" for="slot-borrower-name">Nama <span class="mp-schedule-field-error">*</span></label><input id="slot-borrower-name" class="mp-input" style="background:#F3F4F6;color:#4B5563;cursor:default;" type="text" value="{{ $borrower?->name ?? '' }}" placeholder="Tidak tersedia" aria-required="true" readonly></div>
                            <div><label class="mp-settings-label" for="slot-borrower-nim">NIM <span class="mp-schedule-field-error">*</span></label><input id="slot-borrower-nim" class="mp-input" style="background:#F3F4F6;color:#4B5563;cursor:default;" type="text" value="{{ $borrowerNumber }}" placeholder="Belum tersedia di profil" aria-required="true" readonly></div>
                        </div>
                        <div style="margin-block-start:12px"><label class="mp-settings-label" for="slot-borrower-phone">No. Telepon / WhatsApp <span class="mp-schedule-field-error">*</span></label><input id="slot-borrower-phone" class="mp-input" style="background:#F3F4F6;color:#4B5563;cursor:default;" type="tel" value="{{ $borrowerPhone }}" placeholder="Belum diisi di profil" aria-required="true" readonly></div>
                    </fieldset>
                    <p class="mp-settings-description" x-show="editingMeetingId" x-text="editingMeeting?.module_name"></p>
                    <fieldset :disabled="!!editingMeetingId" style="border:0;padding:0;margin:0;display:grid;gap:16px">
                    <div><label class="mp-settings-label">Nama Praktikum <span class="mp-schedule-field-error">*</span></label><x-eoffice::manajemen-praktikum.ui.ta-select x-model="slotPracticum" :options="[]" x-effect="options=Object.fromEntries(visiblePlans.map(p=>[p.id,p.name]))" placeholder="Pilih praktikum aktif..." :searchable="true" search-placeholder="Cari nama praktikum...">
                        <span style="display:grid;gap:8px;min-inline-size:0;inline-size:100%;padding:6px 0;white-space:normal;text-align:start;overflow-wrap:anywhere;line-height:1.5">
                            <span style="font-size:14px;font-weight:600;color:#111827" x-text="entry[1]"></span>
                            <span style="display:flex;flex-wrap:wrap;align-items:center;gap:8px"><span class="mp-badge sm" :class="practicumReadiness[entry[0]]?.ready ? 'success' : 'warning'" x-text="practicumReadiness[entry[0]]?.ready ? 'Shift & modul lengkap' : 'Belum lengkap'"></span><span style="font-size:12px;color:#666D80" x-text="practicumReadiness[entry[0]]?.counts"></span></span>
                            <span style="display:block;font-size:12px;color:#666D80" x-show="practicumReadiness[entry[0]]?.description" x-text="practicumReadiness[entry[0]]?.description"></span>
                        </span>
                    </x-eoffice::manajemen-praktikum.ui.ta-select><p class="mp-settings-description" style="font-size:12px;line-height:18px;margin:6px 0 0;">Pengajuan hanya dapat dikirim setelah pembagian kelompok/shift final dan modul tersedia. Ketersediaan ruang serta kelengkapan seluruh jadwal tetap diperiksa.</p></div>
                    <div><label class="mp-settings-label" for="slot-shift">Shift <span class="mp-schedule-field-error">*</span></label><input id="slot-shift" class="mp-input" type="number" inputmode="numeric" min="1" step="1" x-model="slotShift" placeholder="Contoh: 1" required><p class="mp-settings-description" style="font-size:12px;line-height:18px;margin:6px 0 0;">Gunakan angka shift sesuai pembagian praktikan.</p></div>
                    </fieldset>
                    <div><div class="mp-schedule-controls">
                        <div><label class="mp-settings-label">Jam Mulai <span class="mp-schedule-field-error">*</span></label><x-eoffice::manajemen-praktikum.ui.time-select :editable="true" x-model="slotStart" :min="$calendar['settings']['open']" :max="$calendar['settings']['close']" label="Jam mulai" /></div>
                        <div><label class="mp-settings-label">Jam Selesai <span class="mp-schedule-field-error">*</span></label><x-eoffice::manajemen-praktikum.ui.time-select :editable="true" x-model="slotEnd" :min="$calendar['settings']['open']" :max="$calendar['settings']['close']" label="Jam selesai" /></div>
                    </div>
                    <p class="mp-settings-description mp-slot-help" style="font-size:12px;line-height:18px;margin:6px 0 0;" x-text="editingMeetingId ? 'Perubahan hanya berlaku untuk pertemuan ini. Pertemuan dan shift lainnya tetap.' : 'Rentang jam terpilih digunakan setiap minggu selama modul berjalan. Periksa kembali jadwal shift lain sebelum menyimpan rancangan.'"></p></div>
                    <p class="mp-schedule-field-error" x-show="slotError" x-text="slotError" role="alert"></p>
                </div>
                <div class="mp-settings-footer"><template x-if="editingMeetingId"><button type="button" class="mp-delete-button mp-btn destructive md" :disabled="submitting" style="margin-inline-end:auto" @click="askDeleteDraftMeeting()" aria-label="Hapus pertemuan dari rancangan" title="Hapus pertemuan dari rancangan"><x-eoffice::manajemen-praktikum.ui.icon name="trash" :size="14" /></button></template><button type="button" class="mp-btn secondary md" @click="slotOpen=false;$dispatch('calendar-selection-cancelled')">Batal</button><button type="submit" class="mp-btn primary md" :disabled="submitting||!slotPracticum||!slotShift||(editingMeetingId&&meetingFormUnchanged)" x-text="editingMeetingId ? 'Simpan Perubahan' : 'Simpan'"></button></div>
            </form>
        </section>
    </div>
</template>
<template x-teleport="body">
    <div x-show="deleteConfirmOpen" x-cloak x-transition.opacity class="mp-schedule-modal-mask" @click.self="if(!submitting){deleteConfirmOpen=false;slotOpen=true}" @keydown.escape.window="if(deleteConfirmOpen&&!submitting){deleteConfirmOpen=false;slotOpen=true}">
        <section class="mp-schedule-modal mp-scheduling-dialog" role="dialog" aria-modal="true" aria-labelledby="delete-draft-title">
            <div class="mp-schedule-modal-header"><h2 id="delete-draft-title">Hapus Bagian Rancangan</h2></div>
            <div class="mp-settings-body"><p class="mp-settings-description" style="margin:0">Yakin ingin menghapus pertemuan ini dari rancangan? Pertemuan dan shift lainnya tidak akan dihapus.</p><div><strong x-text="editingMeeting?.practicum_name"></strong><p class="mp-settings-description" x-text="editingMeeting ? editingMeeting.module_name+' · Shift '+editingMeeting.shift+' · '+editingMeeting.date.split('-').reverse().join('/') : ''"></p></div></div>
            <div class="mp-settings-footer"><button type="button" class="mp-btn secondary md" :disabled="submitting" @click="deleteConfirmOpen=false;slotOpen=true">Batal</button><button type="button" class="mp-btn destructive md" :disabled="submitting" @click="deleteDraftMeeting()">Ya, Hapus</button></div>
        </section>
    </div>
</template>
