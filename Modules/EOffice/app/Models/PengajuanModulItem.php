<?php

namespace Modules\EOffice\Models;

use Illuminate\Database\Eloquent\Model;

class PengajuanModulItem extends Model
{
    public const SNAPSHOT_UNAVAILABLE = 'Fitur draft file modul belum siap. Migrasi file_snapshot perlu diterapkan oleh pengelola sistem, lalu muat ulang halaman.';

    public function hasFileSnapshotAttribute(): bool
    {
        return array_key_exists('file_snapshot', $this->getAttributes());
    }

    public static function ensureSnapshotSchema(): void
    {
        $model = new static;
        if (!$model->getConnection()->getSchemaBuilder()->hasColumn($model->getTable(), 'file_snapshot')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['pengajuan' => self::SNAPSHOT_UNAVAILABLE]);
        }
    }

    protected $table = 'eo_prak_pengajuan_modul_item';

    protected $fillable = [
        'pengajuan_modul_id',
        'modul_sumber_id',
        'aksi',
        'nama_lama',
        'urutan_lama',
        'nama_baru',
        'urutan_baru',
        'file_snapshot',
    ];

    protected $casts = ['file_snapshot' => 'array'];

    public function pengajuan()
    {
        return $this->belongsTo(PengajuanModul::class, 'pengajuan_modul_id');
    }

    public function modulSumber()
    {
        return $this->belongsTo(Modul::class, 'modul_sumber_id');
    }
}
