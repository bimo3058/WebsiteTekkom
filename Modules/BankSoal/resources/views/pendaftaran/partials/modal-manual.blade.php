<!-- Modal Popup: Tambah Peserta Manual -->
<div id="modal-tambah-manual" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 sm:p-6"
    role="dialog" aria-modal="true" aria-labelledby="modal-tambah-manual-title">

    <!-- Dimmed Backdrop -->
    <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm" onclick="closeTambahManual()"></div>

    <!-- Modal Content Wrapper -->
    <div class="relative w-full max-w-xl bg-white rounded-lg shadow-lg flex flex-col max-h-full z-10">

        <!-- Modal Header -->
        <div class="px-6 py-4 flex items-center justify-between border-b border-gray-200">
            <h3 id="modal-tambah-manual-title" class="text-lg font-semibold text-gray-900">Tambah Peserta</h3>
            <button type="button" onclick="closeTambahManual()" aria-label="Tutup modal"
                class="text-gray-400 hover:text-gray-500">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12">
                    </path>
                </svg>
            </button>
        </div>

        <!-- Modal Body -->
        <div class="px-6 py-4 overflow-y-auto">
            <!-- Form -->
            <form method="POST" action="{{ route('banksoal.pendaftaran.store') }}" id="form-tambah-manual"
                class="space-y-5" novalidate>
                @csrf

                {{-- Hidden: periode_ujian_id dari URL --}}
                <input type="hidden" name="periode_ujian_id" id="input-periode-id" value="{{ request('periode_id') }}">

                @if($selectedPeriode ?? null)
                    <div class="rounded-md border border-gray-200 bg-gray-50 px-3 py-2.5 text-sm text-gray-600">
                        Periode tujuan:
                        <span class="font-semibold text-gray-900">{{ $selectedPeriode->nama_periode }}</span>
                    </div>
                @endif

                @error('periode_ujian_id', 'pendaftar')
                    <p class="text-xs text-red-600 font-medium" data-form-error>{{ $message }}</p>
                @enderror

                <!-- NIM -->
                <div>
                    <label for="input-nim" class="block text-sm font-medium text-gray-700 mb-1">NIM (Nomor Induk Mahasiswa) <span
                            class="text-red-500">*</span></label>
                    <div class="flex gap-2">
                        <input type="text" name="nim" id="input-nim" value="{{ old('nim') }}" required
                            autocomplete="off" placeholder="NIM"
                            class="flex-1 px-3 py-2 bg-white border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 focus:border-blue-500 text-gray-900 @error('nim', 'pendaftar') border-red-500 @enderror">
                        <button type="button" id="btn-cari-nim" aria-label="Cari NIM"
                            class="px-4 py-2 bg-gray-100 hover:bg-gray-200 border border-gray-300 rounded-md text-sm font-medium text-gray-700 disabled:opacity-50 disabled:cursor-not-allowed">
                            Cari
                        </button>
                    </div>
                    @error('nim', 'pendaftar')
                        <p class="text-xs text-red-600 mt-1.5 font-medium" data-form-error>{{ $message }}</p>
                    @enderror
                    <p id="nim-status" class="text-xs mt-1.5 font-medium hidden" role="status" aria-live="polite"></p>
                </div>

                <!-- Nama Lengkap (auto-fill dari NIM lookup) -->
                <div>
                    <label for="input-nama" class="block text-sm font-medium text-gray-700 mb-1">Nama Lengkap <span
                            class="text-red-500">*</span></label>
                    <input type="text" name="nama_lengkap" id="input-nama" value="{{ old('nama_lengkap') }}" required
                        readonly placeholder="Nama Mahasiswa"
                        class="w-full px-3 py-2 bg-gray-50 border border-gray-300 rounded-md text-sm text-gray-900 @error('nama_lengkap', 'pendaftar') border-red-500 @enderror">
                    @error('nama_lengkap', 'pendaftar')
                        <p class="text-xs text-red-600 mt-1.5 font-medium" data-form-error>{{ $message }}</p>
                    @enderror
                </div>

                <!-- Semester Aktif -->
                <div>
                    <label for="input-semester" class="block text-sm font-medium text-gray-700 mb-1">Semester <span
                            class="text-red-500">*</span></label>
                    <input type="text" name="semester_aktif" id="input-semester" value="{{ old('semester_aktif') }}" required
                        readonly placeholder="Semester"
                        class="w-full px-3 py-2 bg-gray-50 border border-gray-300 rounded-md text-sm text-gray-900 @error('semester_aktif', 'pendaftar') border-red-500 @enderror">
                    @error('semester_aktif', 'pendaftar')
                        <p class="text-xs text-red-600 mt-1.5 font-medium" data-form-error>{{ $message }}</p>
                    @enderror
                </div>
            </form>
        </div>

        <!-- Modal Footer -->
        <div
            class="px-6 py-4 flex flex-col sm:flex-row items-center justify-end gap-3 bg-gray-50 border-t border-gray-200 rounded-b-lg">
            <button type="button" onclick="closeTambahManual()"
                class="w-full sm:w-auto px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-md hover:bg-gray-50">
                Batal
            </button>
            <button type="submit" form="form-tambah-manual" id="btn-simpan-peserta" disabled aria-disabled="true"
                class="w-full sm:w-auto px-4 py-2 text-sm font-medium text-white bg-primary rounded-md hover:bg-primary/90 shadow-sm disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2">
                <svg id="btn-simpan-spinner" class="w-4 h-4 animate-spin hidden" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                <span id="btn-simpan-text">Simpan Peserta</span>
            </button>
        </div>
    </div>
</div>


<script>
    (function () {
        const modal = document.getElementById('modal-tambah-manual');
        const form = document.getElementById('form-tambah-manual');
        if (!modal || !form) return;

        const nimInput = document.getElementById('input-nim');
        const namaInput = document.getElementById('input-nama');
        const semesterInput = document.getElementById('input-semester');
        const periodeInput = document.getElementById('input-periode-id');
        const statusEl = document.getElementById('nim-status');
        const cariBtn = document.getElementById('btn-cari-nim');
        const saveBtn = document.getElementById('btn-simpan-peserta');
        const spinner = document.getElementById('btn-simpan-spinner');
        const saveText = document.getElementById('btn-simpan-text');
        const lookupUrl = @json(route('banksoal.pendaftaran.lookupNIM'));

        let lookupValid = false;
        let submitting = false;
        let lookupRequestId = 0;

        function setStatus(message, tone) {
            if (!statusEl) return;

            statusEl.textContent = message || '';
            statusEl.classList.remove(
                'hidden', 'text-slate-500', 'text-amber-600', 'text-red-600', 'text-emerald-600'
            );

            if (!message) {
                statusEl.classList.add('hidden');
                return;
            }

            const toneClass = {
                success: 'text-emerald-600',
                error: 'text-red-600',
                warning: 'text-amber-600',
            }[tone] || 'text-slate-500';

            statusEl.classList.add(toneClass);
        }

        function clearStudentFields() {
            if (namaInput) namaInput.value = '';
            if (semesterInput) semesterInput.value = '';
        }

        function clearFieldErrors() {
            form.querySelectorAll('[data-form-error]').forEach(function (element) {
                element.remove();
            });

            [nimInput, namaInput, semesterInput].forEach(function (input) {
                if (input) input.classList.remove('border-red-500');
            });
        }

        function setLookupValid(valid) {
            lookupValid = valid;
            syncSaveButton();
        }

        function syncSaveButton() {
            if (!saveBtn) return;
            saveBtn.disabled = submitting || !lookupValid;
            saveBtn.setAttribute('aria-disabled', saveBtn.disabled ? 'true' : 'false');
        }

        function resetSubmitButton() {
            if (spinner) spinner.classList.add('hidden');
            if (saveText) saveText.textContent = 'Simpan Peserta';
        }

        async function lookupNIM() {
            if (submitting) return;

            const nim = nimInput ? nimInput.value.trim() : '';
            const periodeId = periodeInput ? periodeInput.value : '';
            const requestId = ++lookupRequestId;

            clearFieldErrors();
            setLookupValid(false);
            clearStudentFields();

            if (!nim) {
                setStatus('Masukkan NIM terlebih dahulu.', 'warning');
                return;
            }

            if (!periodeId) {
                setStatus('Periode ujian tidak ditemukan. Muat ulang halaman ini.', 'error');
                return;
            }

            setStatus('Mencari data mahasiswa...', 'info');
            if (cariBtn) cariBtn.disabled = true;

            try {
                const url = new URL(lookupUrl, window.location.origin);
                url.searchParams.set('nim', nim);
                url.searchParams.set('periode_id', periodeId);

                const response = await fetch(url.toString(), {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                });

                const data = await response.json().catch(() => null);

                if (requestId !== lookupRequestId) return;

                if (!response.ok || !data) {
                    throw new Error(data?.message || 'Gagal mencari NIM. Silakan coba lagi.');
                }

                if (data.found && data.can_add !== false) {
                    if (namaInput) namaInput.value = data.nama || '';
                    if (semesterInput) semesterInput.value = data.semester ?? '';
                    setLookupValid(true);
                    setStatus(data.message || 'Mahasiswa ditemukan.', 'success');
                } else {
                    setLookupValid(false);
                    clearStudentFields();
                    setStatus(data.message || 'Mahasiswa tidak dapat ditambahkan.', 'error');
                }
            } catch (error) {
                if (requestId !== lookupRequestId) return;

                setLookupValid(false);
                clearStudentFields();
                setStatus(error?.message || 'Gagal menghubungi server.', 'error');
            } finally {
                if (requestId === lookupRequestId && cariBtn) {
                    cariBtn.disabled = false;
                }
            }
        }

        function resetForm() {
            lookupRequestId++;
            submitting = false;
            form.reset();
            if (nimInput) nimInput.value = '';
            clearStudentFields();
            clearFieldErrors();
            setLookupValid(false);
            setStatus('', null);
            resetSubmitButton();
            if (cariBtn) cariBtn.disabled = false;
        }

        window.closeTambahManual = function () {
            modal.classList.add('hidden');
            resetForm();
        };

        window.openTambahManual = function () {
            modal.classList.remove('hidden');
            window.setTimeout(function () {
                if (nimInput) nimInput.focus();
            }, 0);
        };

        if (nimInput) {
            nimInput.addEventListener('input', function () {
                // Data lama tidak boleh dipakai lagi saat NIM diubah.
                lookupRequestId++;
                clearFieldErrors();
                setLookupValid(false);
                clearStudentFields();
                setStatus('', null);
                if (cariBtn) cariBtn.disabled = false;
            });

            nimInput.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    lookupNIM();
                }
            });
        }

        if (cariBtn) {
            cariBtn.addEventListener('click', lookupNIM);
        }

        form.addEventListener('submit', function (event) {
            if (!lookupValid) {
                event.preventDefault();
                setStatus('Cari dan verifikasi NIM terlebih dahulu.', 'warning');
                if (nimInput) nimInput.focus();
                return;
            }

            if (submitting) {
                event.preventDefault();
                return;
            }

            submitting = true;
            syncSaveButton();
            if (spinner) spinner.classList.remove('hidden');
            if (saveText) saveText.textContent = 'Memproses...';
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
                window.closeTambahManual();
            }
        });

        window.addEventListener('pageshow', function () {
            submitting = false;
            syncSaveButton();
            resetSubmitButton();
        });

        syncSaveButton();
    })();
</script>
