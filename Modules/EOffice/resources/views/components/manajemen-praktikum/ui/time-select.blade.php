@props(['min'=>'00:00','max'=>'23:59','label'=>'Waktu','editable'=>false])
@php
    $timeHours=[];
    for($hour=(int)substr($min,0,2);$hour<=(int)substr($max,0,2);$hour++){$key=sprintf('%02d',$hour);$timeHours[$key]=$key;}
@endphp
<div x-data="{
    timeValue:'',timeMin:@js($min),timeMax:@js($max),
    commitTimePart(input,part){
        const text=input.value.trim(),number=Number(text);
        const low=part==='hour'?Number(this.timeMin.slice(0,2)):(this.timeHour===this.timeMin.slice(0,2)?Number(this.timeMin.slice(3,5)):0);
        const high=part==='hour'?Number(this.timeMax.slice(0,2)):(this.timeHour===this.timeMax.slice(0,2)?Number(this.timeMax.slice(3,5)):59);
        if(!/^\d{1,2}$/.test(text)||number<low||number>high){input.setCustomValidity('Masukkan angka '+low+' sampai '+high+'.');input.reportValidity();return}
        input.setCustomValidity('');const value=String(number).padStart(2,'0');
        if(part==='hour')this.timeHour=value;else this.timeMinute=value;
        input.value=value;
    },
    get timeHour(){return this.timeValue.slice(0,2)},
    set timeHour(hour){let minute=this.timeMinute||'00';const low=hour===this.timeMin.slice(0,2)?this.timeMin.slice(3,5):'00',high=hour===this.timeMax.slice(0,2)?this.timeMax.slice(3,5):'59';minute=minute<low?low:(minute>high?high:minute);this.timeValue=hour+':'+minute},
    get timeMinute(){return this.timeValue.slice(3,5)},
    set timeMinute(minute){if(this.timeHour)this.timeValue=this.timeHour+':'+minute},
    get timeMinuteOptions(){const hour=this.timeHour,low=hour===this.timeMin.slice(0,2)?Number(this.timeMin.slice(3,5)):0,high=hour===this.timeMax.slice(0,2)?Number(this.timeMax.slice(3,5)):59;return Object.fromEntries(Array.from({length:high-low+1},(_,i)=>{const value=String(i+low).padStart(2,'0');return [value,value]}))}
}" x-modelable="timeValue" {{ $attributes }} class="mp-schedule-time-select" role="group" aria-label="{{ $label }}">
    @if($editable)
    <div><input type="text" class="mp-input" inputmode="numeric" maxlength="2" pattern="[0-9]{1,2}" required :value="timeHour" aria-label="{{ $label }}: jam" @focus="$el.select()" @click="$el.select()" @input="$el.setCustomValidity('')" @change="commitTimePart($el,'hour')" @keydown.enter.stop.prevent="$el.blur()"></div>
    @else
    <div><x-eoffice::manajemen-praktikum.ui.ta-select x-model="timeHour" :options="$timeHours" placeholder="Jam" aria-label="{{ $label }}: jam" /></div>
    @endif
    <span aria-hidden="true">:</span>
    @if($editable)
    <div><input type="text" class="mp-input" inputmode="numeric" maxlength="2" pattern="[0-9]{1,2}" required :value="timeMinute" aria-label="{{ $label }}: menit" @focus="$el.select()" @click="$el.select()" @input="$el.setCustomValidity('')" @change="commitTimePart($el,'minute')" @keydown.enter.stop.prevent="$el.blur()"></div>
    @else
    <div><x-eoffice::manajemen-praktikum.ui.ta-select x-model="timeMinute" :options="[]" x-effect="options=timeMinuteOptions" placeholder="Menit" aria-label="{{ $label }}: menit" /></div>
    @endif
</div>
