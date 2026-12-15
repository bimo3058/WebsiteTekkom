<x-eoffice::manajemen-praktikum.layout contentClass="mp-scheduling-page mp-execution-period-page" pageTitle="Periode Pelaksanaan Praktikum">
    <x-eoffice::manajemen-praktikum.ui.schedule-styles />
    <x-eoffice::manajemen-praktikum.ui.datetime-picker-assets />
    <div class="mp-page-header"><div><h1 class="mp-page-title">Periode Pelaksanaan</h1><p class="mp-page-sub">Batas pelaksanaan seluruh praktikum per semester, termasuk pergeseran minggu akibat hari libur.</p></div></div>
    @include('eoffice::manajemen-praktikum.scheduling.messages')
    @include('eoffice::manajemen-praktikum.scheduling.period-form',['period'=>null])
    <div class="mp-period-divider" role="separator" aria-label="Periode tersimpan"></div>
    <section id="periode-tersimpan" class="mp-card mp-period-list">
        <div class="mp-card-header mp-period-list-header">
        <h2 class="mp-card-title">Periode Tersimpan</h2>
        <form method="GET" action="{{ route('eoffice.manprak.admin.schedule-periods.index') }}#periode-tersimpan" class="mp-period-filters">
            <x-eoffice::manajemen-praktikum.ui.select name="status" :selected="$status" :options="['active'=>'Aktif','archive'=>'Arsip','all'=>'Semua']" onChange="$event.target.form.requestSubmit()" />
            <input class="mp-input" type="text" name="year" value="{{ request('year','') }}" placeholder="Tahun ajaran" title="Tahun ajaran, contoh: 2025/2026" aria-label="Filter tahun ajaran" pattern="[0-9]{4}/[0-9]{4}" onchange="if(!this.value||this.checkValidity())this.form.requestSubmit()">
            <x-eoffice::manajemen-praktikum.ui.select name="semester" :selected="request('semester','')" :options="[''=>'Semua Semester','Ganjil'=>'Ganjil','Genap'=>'Genap']" onChange="$event.target.form.requestSubmit()" />
            <input type="hidden" name="per_page" value="{{ $periods->perPage() }}">
        </form>
        </div>
        <div class="mp-period-records">
        @forelse($periods as $period)
            @include('eoffice::manajemen-praktikum.scheduling.period-form',['period'=>$period])
        @empty
            <div class="mp-period-empty" role="status">Tidak ada periode yang sesuai filter. Periode yang telah berakhir tetap tersimpan dan dapat dilihat melalui filter Arsip.</div>
        @endforelse
        </div>
        <x-eoffice::manajemen-praktikum.ui.pagination :paginator="$periods" :options="[5,10,20]" fragment="periode-tersimpan" />
    </section>
</x-eoffice::manajemen-praktikum.layout>
