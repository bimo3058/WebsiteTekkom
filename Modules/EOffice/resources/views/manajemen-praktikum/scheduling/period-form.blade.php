<section class="mp-card mp-settings-card mp-period-card" x-data="{expanded:@js(!$period)}">
@if($period)
    <button type="button" class="mp-period-toggle" @click="expanded=!expanded" :aria-expanded="expanded" aria-controls="period-details-{{ $period->id }}">
        <span class="mp-period-title"><span class="mp-card-title">{{ $period->semester.' '.$period->tahun_ajaran }}</span><span class="mp-badge {{ $period->ends_on->lt(today())?'neutral':'success' }} sm">{{ $period->ends_on->lt(today())?'Arsip':'Aktif' }}</span></span>
        <x-eoffice::manajemen-praktikum.ui.icon name="chevron-down" size="18" x-bind:class="expanded ? 'is-expanded' : ''" />
    </button>
@else
    <div class="mp-card-header"><h2 class="mp-card-title">Tambah Periode</h2></div>
@endif
<div class="mp-period-expansion" @if($period) id="period-details-{{ $period->id }}" @endif :class="{'is-expanded':expanded}" :inert="!expanded" :aria-hidden="!expanded">
<div class="mp-period-expansion-inner">
    <p class="mp-settings-description mp-period-detail-note">Perubahan batas periode tidak menggeser booking resmi otomatis. Pengajuan yang menunggu perlu ditinjau ulang.</p>
    <form method="POST" action="{{ $period?route('eoffice.manprak.admin.schedule-periods.update',$period->id):route('eoffice.manprak.admin.schedule-periods.store') }}" x-data="{submitting:false,existing:@js((bool)$period),original:'',changed:false,snapshot(){return JSON.stringify(['tahun_ajaran','semester','starts_on','ends_on'].map(name=>[name,new FormData(this.$el).get(name)]))},check(){this.changed=this.snapshot()!==this.original}}" x-init="$nextTick(()=>original=snapshot())" @input="check()" @change="check()" @submit="if(submitting||(existing&amp;&amp;!changed)){$event.preventDefault()}else{submitting=true}">@csrf @if($period)@method('PUT')@endif<input type="hidden" name="version" value="{{ $period?->version??0 }}">
                <div class="mp-settings-body"><div class="mp-schedule-controls">
                    <div>
                        <label class="mp-settings-label">Tahun Ajaran</label>
                        <input class="mp-input" name="tahun_ajaran" value="{{ old('tahun_ajaran',$period?->tahun_ajaran) }}" placeholder="YYYY/YYYY" inputmode="numeric" maxlength="9" pattern="[0-9]{4}/[0-9]{4}" required
                            @input="const digits=$el.value.replace(/[^0-9]/g,'').slice(0,8);$el.value=digits.length>4?digits.slice(0,4)+'/'+digits.slice(4):digits">
                    </div>
                    <div><label class="mp-settings-label">Semester</label><x-eoffice::manajemen-praktikum.ui.select name="semester" :options="['Ganjil'=>'Ganjil','Genap'=>'Genap']" :selected="$period?->semester??'Ganjil'" /></div>
                    <div>
                        <label class="mp-settings-label">Tanggal Mulai</label>
                        <div class="mp-period-date-field">
                            <input class="mp-input" name="starts_on" type="text" placeholder="Langsung dimulai hari ini" autocomplete="off" data-mp-picker-lazy
                                x-init="$nextTick(()=>window.mpCreateDateTimePicker?.($el,{enableTime:false,dateFormat:'Y-m-d',altInput:true,altFormat:'d F Y',disable:[date=>{const value=window.flatpickr.formatDate(date,'Y-m-d');return value < @js(today()->toDateString()) &amp;&amp; value !== @js($period?->starts_on?->toDateString())}]}))"
                                value="{{ $period?->starts_on?->toDateString() }}">
                            <button type="button" class="mp-period-calendar-button" aria-label="Buka kalender tanggal mulai" @click="$el.parentElement.querySelector('input[name]')._flatpickr?.open()"><x-eoffice::manajemen-praktikum.ui.icon name="calendar" size="18" /></button>
                        </div>
                        <p class="mp-settings-description" style="margin-block-start:6px;">Kosongkan untuk langsung dimulai hari ini.</p>
                    </div>
                    <div>
                        <label class="mp-settings-label">Tanggal Akhir</label>
                        <div class="mp-period-date-field">
                            <input class="mp-input" name="ends_on" type="text" placeholder="DD/MM/YY" autocomplete="off" data-mp-picker-lazy
                                x-init="$nextTick(()=>window.mpCreateDateTimePicker?.($el,{enableTime:false,dateFormat:'Y-m-d',altInput:true,altFormat:'d F Y',disable:[date=>{const value=window.flatpickr.formatDate(date,'Y-m-d');return value < @js(today()->toDateString()) &amp;&amp; value !== @js($period?->ends_on?->toDateString())}]}))"
                                value="{{ $period?->ends_on?->toDateString() }}" required>
                            <button type="button" class="mp-period-calendar-button" aria-label="Buka kalender tanggal akhir" @click="$el.parentElement.querySelector('input[name]')._flatpickr?.open()"><x-eoffice::manajemen-praktikum.ui.icon name="calendar" size="18" /></button>
                        </div>
                    </div>
                </div></div>
                <div class="mp-settings-footer"><p class="mp-settings-description">Tanggal akhir harus setelah tanggal mulai. Periode maksimal 185 hari dan tanggal harus sesuai tahun ajaran. Periode yang telah berakhir otomatis masuk Arsip tanpa perlu dihapus.@if($period && $period->ends_on->lt(today()) && $period->booking_used) <span class="mp-period-archive-note">Periode akan tersimpan dalam arsip, Anda tetap bisa melihatnya.</span>@endif</p><div class="mp-period-save-actions">@if($period)<button type="submit" form="delete-period-{{ $period->id }}" class="mp-delete-button" @disabled($period->booking_used) :disabled="submitting||@js((bool)$period->booking_used)" aria-label="Hapus periode" title="{{ $period->booking_used?'Sudah digunakan; tidak dapat dihapus':'Hapus periode' }}"><x-eoffice::manajemen-praktikum.ui.icon name="trash" size="14" /></button>@endif<button class="mp-btn primary md" :disabled="submitting||(existing&amp;&amp;!changed)">Simpan Periode</button></div></div>
            </form>
    @if($period)
    <form id="delete-period-{{ $period->id }}" method="POST" action="{{ route('eoffice.manprak.admin.schedule-periods.destroy',$period->id) }}" x-data="{confirmOpen:false,confirmed:false,submitting:false}" x-ref="actionForm" @submit="if(submitting){$event.preventDefault();return}if(!confirmed){$event.preventDefault();confirmOpen=true}else{submitting=true}">
@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $period->version }}">

<x-eoffice::manajemen-praktikum.ui.schedule-confirmation title="Hapus Periode" message="Hapus periode yang belum digunakan ini? Tindakan ini tidak dapat dibatalkan." buttonLabel="Ya, Hapus" />
</form>
    @endif
</div>
</div>
</section>
