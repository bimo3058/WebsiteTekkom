<template x-teleport="body">
    <div x-show="bulkOpen" x-cloak class="mp-submission-bulk-overlay" @click.self="closeBulk()" @keydown.escape.window="if(bulkOpen)closeBulk()">
        <section role="dialog" aria-modal="true" aria-label="Isi Nilai Sekaligus" class="mp-submission-bulk-dialog">
            <h2 class="mp-card-title">Isi Nilai Sekaligus</h2>
            <p class="mp-page-sub">Nilai akan diterapkan pada <strong x-text="selected.length"></strong> mahasiswa yang dipilih di halaman ini. Klik Simpan setelah selesai untuk menyimpan perubahan.</p>
            <label class="mp-settings-label" for="submission-bulk-value">Nilai (0–100)</label>
            <input id="submission-bulk-value" x-ref="submissionBulkValue" class="mp-input" type="number" min="0" max="100" step="1" inputmode="numeric" x-model="bulkValue" @keydown.enter.prevent="applyBulk()">
            <p x-show="bulkError" x-text="bulkError" role="alert" class="mp-submission-bulk-error"></p>
            <div class="mp-submission-bulk-buttons">
                <button type="button" class="mp-btn secondary md" @click="closeBulk()">Batal</button>
                <button type="button" class="mp-btn primary md" @click="applyBulk()">Terapkan Nilai</button>
            </div>
        </section>
    </div>
</template>
