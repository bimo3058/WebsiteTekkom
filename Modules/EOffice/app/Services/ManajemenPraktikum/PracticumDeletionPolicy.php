<?php

namespace Modules\EOffice\Services\ManajemenPraktikum;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\EOffice\Models\Praktikum;

class PracticumDeletionPolicy
{
    public const MESSAGE='Praktikum sudah digunakan dan tidak boleh dihapus. Nonaktifkan praktikum sebagai arsip agar data serta riwayatnya tetap tersimpan.';

    public function hasUsage(Praktikum $practicum): bool
    {
        return in_array((string)$practicum->id,$this->usedIds(collect([$practicum])),true);
    }

    /** Batch lookup for list pages; raw queries intentionally include soft-deleted history. */
    public function usedIds(Collection $practicums): array
    {
        $ids=$practicums->pluck('id')->map(fn($id)=>(string)$id)->all();
        if (!$ids) return [];
        $used=$practicums->filter(fn($p)=>($p->koor_id??null) || ($p->draft_pembagian??null) || ($p->final_grade_batch_id??null))
            ->pluck('id')->map(fn($id)=>(string)$id)->all();
        foreach ([
            'eo_prak_daftar_praktikan','eo_prak_asprak_praktikum','eo_prak_modul_praktikum',
            'eo_prak_pengajuan_modul','eo_prak_periode_pendaftaran','eo_prak_pendaftaran_koordinator',
            'eo_prak_pendaftaran_asprak','eo_prak_pendaftaran_praktikan','eo_prak_pengumuman_praktikum',
            'eo_prak_tugas_akhir','eo_prak_booking_meetings','eo_prak_grade_batches',
        ] as $table) {
            if (Schema::hasTable($table)) {
                $used=array_merge($used,DB::table($table)->whereIn('praktikum_id',$ids)->distinct()->pluck('praktikum_id')->all());
            }
        }
        // grade_settings is global (active_policy_id), not attached to a practicum.
        // final_results belongs to a batch; its practicum is already covered by grade_batches.
        if (Schema::hasTable('eo_prak_booking_requests')) {
            foreach ($ids as $id) {
                $requests=DB::table('eo_prak_booking_requests');
                if (DB::connection()->getDriverName()==='sqlite') {
                    // SQLite's json_contains emulation does not compare nested JSON objects.
                    $requests->whereRaw("EXISTS (SELECT 1 FROM json_each(json_extract(plan, '$.plans')) AS planned WHERE json_extract(planned.value, '$.praktikum_id') = ?)",[$id]);
                } else {
                    $requests->whereJsonContains('plan->plans',[['praktikum_id'=>$id]]);
                }
                if ($requests->exists()) $used[]=$id;
            }
        }
        // Preserve usage after participants were removed, even if their rows were hard-deleted.
        if (Schema::hasTable('eo_audit_logs')) {
            $selector=DB::connection()->getQueryGrammar()->wrap('new_data->praktikum_id');
            $events=DB::table('eo_audit_logs')->whereIn('description',[
                'Menambahkan mahasiswa secara manual ke praktikum',
                'Hapus seluruh praktikan pada praktikum','Menghapus praktikan dari praktikum',
            ])->where(function($query) use ($ids,$selector) {
                $query->whereIn('subject_id',$ids)->orWhereIn(DB::raw("CAST({$selector} AS TEXT)"),$ids);
            })->get(['subject_id','new_data']);
            foreach ($events as $event) {
                $data=json_decode($event->new_data??'{}',true);
                $id=(string)($data['praktikum_id']??$event->subject_id??'');
                if (in_array($id,$ids,true)) $used[]=$id;
            }
        }
        return array_values(array_unique(array_map('strval',$used)));
    }
}
