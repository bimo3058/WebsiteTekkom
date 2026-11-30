<?php

namespace Modules\EOffice\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Periode pendaftaran koor/asprak per praktikum.
 * Tabel: manprak_periode_pendaftaran
 * jenis: koor | asprak | praktikan
 */
class PeriodePendaftaran extends Model
{
    protected $table = 'eo_prak_periode_pendaftaran';

    protected $fillable = [
        'praktikum_id',
        'jenis',
        'nama',
        'dibuka_pada',
        'ditutup_pada',
        'is_aktif',
        'judul',
        'deskripsi',
        'nama_berkas_tambahan',
        'jenis_berkas_tambahan',
        'keterangan_berkas_tambahan',
        'konfigurasi_kuis',
        'dibuka_oleh',
    ];

    protected $casts = [
        'dibuka_pada' => 'datetime',
        'ditutup_pada' => 'datetime',
        'is_aktif' => 'boolean',
        'konfigurasi_kuis' => 'array',
    ];

    public function praktikum()
    {
        return $this->belongsTo(Praktikum::class, 'praktikum_id');
    }

    public function dibukaOleh()
    {
        return $this->belongsTo(User::class, 'dibuka_oleh');
    }

    public function isSedangBuka(): bool
    {
        if (!$this->is_aktif)
            return false;
        if ($this->jenis === 'koor' && app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationResults::class)->coordinatorSelected($this->praktikum_id))
            return false;
        $now = now();
        if ($this->dibuka_pada && $now->lt($this->dibuka_pada))
            return false;
        if ($this->ditutup_pada && $now->gte($this->ditutup_pada))
            return false;
        return true;
    }

    public function scopeLatestOpenedForActivePracticums($query, string $jenis)
    {
        // Only the latest existing opening per practicum/type; retain older rows as history.
        $opened = self::query()->select('praktikum_id')->where('jenis', $jenis)
            ->where(fn ($q) => $q->whereNull('dibuka_pada')->orWhere('dibuka_pada', '<=', now()))
            ->distinct();
        $latest = self::query()->selectRaw('MAX(id)')->where('jenis', $jenis)->groupBy('praktikum_id');

        return $query->where('jenis', $jenis)->whereIn('id', $latest)
            ->whereIn('praktikum_id', $opened)
            ->whereHas('praktikum', fn ($q) => $q->where('is_active', true)->where('status', 'aktif'));
    }
}
