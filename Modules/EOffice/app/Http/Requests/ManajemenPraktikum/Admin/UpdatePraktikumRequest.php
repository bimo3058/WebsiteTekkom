<?php

namespace Modules\EOffice\Http\Requests\ManajemenPraktikum\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePraktikumRequest extends FormRequest
{
    use Concerns\ValidatesPracticumName;
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama' => ['sometimes', 'string', 'max:255'],
            'kode' => ['nullable', 'string', 'max:50'],
            'matkul_id' => [
                'required',
                'integer',
                'exists:eo_prak_matkul_praktikum,id',
            ],
            'deskripsi' => ['nullable', 'string'],
            'dosen_ids' => ['required_if:status,aktif', 'nullable', 'array', 'max:3'],
            'dosen_ids.*' => ['nullable', 'integer', 'exists:users,id'],
            'koor_id' => ['nullable', 'integer', 'exists:users,id'],
            'tahun_ajaran' => ['sometimes', 'string', 'regex:/^\d{4}\/\d{4}$/'],
            'semester' => ['sometimes', 'in:Ganjil,Genap,ganjil,genap'],
            'status' => ['required', 'in:aktif,nonaktif'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('nama'))) $this->merge(['nama'=>$this->normalizePracticumName($this->input('nama'))]);
        if (is_string($this->input('semester'))) {
            $this->merge(['semester' => ucfirst(strtolower($this->semester))]);
        }
    }

    public function messages(): array
    {
        return [
        ];
    }
}
