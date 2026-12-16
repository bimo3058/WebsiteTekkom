<?php

namespace Modules\BankSoal\Http\Requests\Komprehensif;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi form tambah peserta manual oleh admin.
 *
 * Duplikat NIM cek di sini (unique scoped periode + whereNull deleted_at)
 * agar error langsung masuk bag 'pendaftar', plus guard atomik di controller + DB index.
 */
class StoreAdminPendaftarRequest extends FormRequest
{
    /**
     * Bag error khusus agar modal tambah peserta dapat menampilkan error inline
     * dan otomatis dibuka kembali setelah validasi gagal.
     */
    protected $errorBag = 'pendaftar';

    public function authorize(): bool
    {
        return auth()->check();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'nim' => trim((string) $this->input('nim')),
        ]);
    }

    public function rules(): array
    {
        return [
            'periode_ujian_id' => ['required', 'exists:bs_periode_ujians,id'],
            'nim' => [
                'required', 'string', 'max:50',
                Rule::unique('bs_pendaftar_ujians', 'nim')->where(function ($query) {
                    return $query->where('periode_ujian_id', $this->input('periode_ujian_id'))
                        ->whereNull('deleted_at');
                }),
            ],
            'nama_lengkap' => ['required', 'string', 'max:255'],
            'semester_aktif' => ['required', 'integer', 'min:7', 'max:20'],
            'target_wisuda' => ['nullable', 'string', 'max:100'],
            'dosen_pembimbing_1_id' => ['nullable', 'exists:users,id'],
            'dosen_pembimbing_2_id' => ['nullable', 'exists:users,id'],
            'catatan_admin' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'periode_ujian_id.required' => 'Periode ujian wajib dipilih.',
            'periode_ujian_id.exists' => 'Periode ujian yang dipilih tidak valid.',
            'nim.required' => 'NIM wajib diisi.',
            'nim.unique' => 'Mahasiswa dengan NIM ini sudah terdaftar pada periode ujian tersebut.',
            'nama_lengkap.required' => 'Nama lengkap wajib diisi.',
            'semester_aktif.required' => 'Semester aktif wajib diisi.',
            'semester_aktif.integer' => 'Semester aktif harus berupa angka.',
            'semester_aktif.min' => 'Semester aktif minimal 7.',
            'semester_aktif.max' => 'Semester aktif maksimal 20.',
            'dosen_pembimbing_1_id.exists' => 'Dosen pembimbing 1 tidak ditemukan.',
            'dosen_pembimbing_2_id.exists' => 'Dosen pembimbing 2 tidak ditemukan.',
            'catatan_admin.max' => 'Catatan admin maksimal 500 karakter.',
        ];
    }
}
