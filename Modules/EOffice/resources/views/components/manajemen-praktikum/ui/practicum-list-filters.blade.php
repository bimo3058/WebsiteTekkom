@props(['statusFilter' => false])
<form method="GET" class="mp-practicum-list-filters" x-data="{}" style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin:0;padding:24px;border-bottom:1px solid var(--c-border,#DFE1E7)">
    <div class="mp-list-search" style="flex:1 1 200px;min-width:0">
        <div style="position:relative">
            <span aria-hidden="true" style="position:absolute;left:12px;top:50%;transform:translateY(-50%);pointer-events:none;color:var(--c-fg-muted)"><x-eoffice::manajemen-praktikum.ui.icon name="search" :size="16" /></span>
            <input id="practicum-search" type="search" name="search" class="mp-input" maxlength="200" value="{{ request('search') }}" placeholder="Nama praktikum" aria-label="Cari nama praktikum" style="padding-left:36px" @input.debounce.450ms="$el.form.requestSubmit()">
        </div>
    </div>
    @if($statusFilter)
    <div class="mp-list-status" style="flex:0 1 180px;min-width:0">
        <x-eoffice::manajemen-praktikum.ui.select name="status" placeholder="Semua status"
            :options="[['value'=>'','label'=>'Semua status'],['value'=>'aktif','label'=>'Aktif'],['value'=>'nonaktif','label'=>'Nonaktif']]"
            :selected="(string)request('status','')" onChange="$event.target.form.requestSubmit()" />
    </div>
    @endif
    <input type="hidden" name="per_page" value="{{ request('per_page', 6) }}">
    <a href="{{ url()->current() }}" class="mp-btn secondary md">Reset</a>
</form>
