<?php

namespace Modules\EOffice\Http\Requests\ManajemenPraktikum\Admin\Concerns;

use Illuminate\Support\Str;
use Illuminate\Validation\Validator;
use Modules\EOffice\Models\Praktikum;

trait ValidatesPracticumName
{
    private function normalizePracticumName(string $name): string
    {
        return trim(preg_replace('/\s+/u',' ',$name) ?? $name);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->any()) return;
            $routePracticum=$this->route('praktikum');
            $current=$routePracticum instanceof Praktikum ? $routePracticum
                : (is_string($routePracticum) && Str::isUuid($routePracticum) ? Praktikum::find($routePracticum) : null);
            $name=$this->input('nama',$current?->nama);
            if (!is_string($name)) return;
            $normalized=mb_strtolower($this->normalizePracticumName($name));
            $query=Praktikum::where('matkul_id',$this->input('matkul_id'))
                ->where('tahun_ajaran',$this->input('tahun_ajaran',$current?->tahun_ajaran))
                ->where('semester',$this->input('semester',$current?->semester));
            if ($current) $query->whereKeyNot($current->getKey());
            // Normalize historical names as well; SQL-specific whitespace functions are unnecessary.
            $duplicate=$query->get(['id','nama'])->contains(fn($candidate)=>
                mb_strtolower($this->normalizePracticumName($candidate->nama))===$normalized);
            if ($duplicate) $validator->errors()->add('nama',
                'Nama praktikum sudah digunakan untuk mata kuliah, tahun ajaran, dan semester ini. Gunakan nama berbeda, misalnya [PERBAIKAN] diikuti nama praktikum.');
        });
    }
}
