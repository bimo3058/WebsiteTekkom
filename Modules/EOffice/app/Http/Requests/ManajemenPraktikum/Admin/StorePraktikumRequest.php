<?php

namespace Modules\EOffice\Http\Requests\ManajemenPraktikum\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StorePraktikumRequest extends FormRequest
{
    use Concerns\ValidatesPracticumName;
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'execution_period_id' => ['required','uuid',\Illuminate\Validation\Rule::exists('eo_prak_schedule_periods','id')->where(fn($query)=>$query->whereDate('ends_on','>=',today()))],
            'nama' => ['required', 'string', 'max:255'],
            'kode' => ['nullable', 'string', 'max:50'],
            'matkul_id' => [
                'required',
                'integer',
                'exists:eo_prak_matkul_praktikum,id',
            ],
            'deskripsi' => ['nullable', 'string'],
            // dosen_ids & koor_id mengacu ke users.id yang bertipe bigint
            'dosen_ids' => ['required', 'array', 'min:1', 'max:3'],
            'dosen_ids.*' => ['required', 'integer', 'exists:users,id'],
            'koor_id' => ['nullable', 'integer', 'exists:users,id'],
            'tahun_ajaran' => ['required', 'string', 'regex:/^\d{4}\/\d{4}$/'],
            // Form kirim "Ganjil"/"Genap" (kapital), terima keduanya
            'semester' => ['required', 'in:Ganjil,Genap,ganjil,genap'],
            'status' => ['required', 'in:aktif,nonaktif'],
        ];
    }

    /**
     * Normalize semester ke Title Case sebelum validasi.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['status'=>'aktif']);
        if (is_string($this->input('nama'))) $this->merge(['nama'=>$this->normalizePracticumName($this->input('nama'))]);
        $period = is_string($this->input('execution_period_id')) && \Illuminate\Support\Str::isUuid($this->input('execution_period_id'))
            ? \Modules\EOffice\Models\PracticumSchedulePeriod::find($this->input('execution_period_id')) : null;
        $this->merge(['tahun_ajaran'=>$period?->tahun_ajaran,'semester'=>$period?->semester]);
        if ($this->has('semester')) {
            $this->merge(['semester' => ucfirst(strtolower($this->semester ?? ''))]);
        }
    }

    public function messages(): array
    {
        return [
            'execution_period_id.required' => 'Tetapkan dan pilih periode pelaksanaan terlebih dahulu.',
            'execution_period_id.exists' => 'Pilih periode pelaksanaan yang belum berakhir.',
        ];
    }
}
