@foreach($praktikum->komponen_modul ?? [] as $extra)
    <th class="mp-th {{ $loop->first ? 'bg-[#F5F3FF] text-[#7C3AED]' : 'bg-[#F0FDFA] text-[#0F766E]' }}" style="padding:12px 16px;text-align:center;white-space:nowrap">{{ mb_strtoupper($extra['nama']) }}
        <div style="margin-block-start:4px;display:flex;justify-content:center;align-items:center;gap:4px">
            @if(($extraMode ?? '')==='koor')
                <input type="number" x-model="extraWeights.{{ $extra['id'] }}" :disabled="moduleWeightsLocked" min="1" max="100" step="1" required aria-label="Bobot {{ $extra['nama'] }}" style="inline-size:44px;text-align:center;border:1px solid #CBD5E1;border-radius:4px;background:transparent"> %
            @else {{ $extra['bobot'] }}% @endif
        </div>
    </th>
@endforeach
