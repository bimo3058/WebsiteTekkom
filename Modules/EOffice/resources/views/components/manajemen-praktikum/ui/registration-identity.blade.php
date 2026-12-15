<div class="grid grid-cols-1 sm:grid-cols-2 gap-4" style="margin-bottom:16px;">
    <label style="display:block;min-width:0;font-size:13px;font-weight:600;color:#353849;">
        <span style="display:block;margin-bottom:6px;">Nama Mahasiswa</span>
        <input type="text" value="{{ auth()->user()->name }}" class="mp-input w-full" disabled
            style="background:#E9EDF2;color:#535B6B;border-color:#D5DAE1;opacity:1;-webkit-text-fill-color:#535B6B;cursor:not-allowed;">
    </label>
    <label style="display:block;min-width:0;font-size:13px;font-weight:600;color:#353849;">
        <span style="display:block;margin-bottom:6px;">NIM</span>
        <input type="text" value="{{ auth()->user()->student?->student_number ?? auth()->user()->username ?? '-' }}" class="mp-input w-full" disabled
            style="background:#E9EDF2;color:#535B6B;border-color:#D5DAE1;opacity:1;-webkit-text-fill-color:#535B6B;cursor:not-allowed;">
    </label>
</div>
