<?php

namespace Modules\EOffice\Services\ManajemenPraktikum;

use App\Models\Role;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\EOffice\Models\AsprakPraktikum;
use Modules\EOffice\Models\PendaftaranAsprak;
use Modules\EOffice\Models\PendaftaranKoordinator;
use Modules\EOffice\Models\Praktikum;
use Modules\EOffice\Services\KoorPraktikumService;
use Modules\EOffice\Services\NotifikasiService;

class RegistrationDecisionService
{
    public function decide(string $type, int $id, bool $approve, $actor, ?string $reason = null): void
    {
        abort_unless($actor?->hasAnyRole(['superadmin', 'koordinator_cerc']), 403);
        abort_unless(in_array($type, ['koor', 'asprak'], true), 404);
        $reason = trim($reason ?? '') ?: null;
        if (!$approve && mb_strlen($reason ?? '') > 1000) {
            throw ValidationException::withMessages(['alasan_penolakan' => 'Alasan penolakan maksimal 1000 karakter.']);
        }
        $model = $type === 'koor' ? PendaftaranKoordinator::class : PendaftaranAsprak::class;
        DB::transaction(function () use ($model, $type, $id, $approve, $actor, $reason) {
            // Keep the same parent-first lock order as direct CERC appointments.
            $parentId = $model::findOrFail($id)->praktikum_id;
            $praktikum = Praktikum::lockForUpdate()->findOrFail($parentId);
            abort_unless($praktikum->is_active || $actor->hasRole('superadmin'), 404);
            $registration = $model::with('user')->lockForUpdate()->findOrFail($id);
            if ($registration->status !== 'pending') {
                throw ValidationException::withMessages(['approval' => 'Pendaftaran sudah diproses.']);
            }
            abort_unless($registration->user, 422, 'Akun pelamar tidak tersedia.');
            if ($approve && $type === 'koor' && $praktikum->koor_id && (string) $praktikum->koor_id !== (string) $registration->user_id) {
                throw ValidationException::withMessages(['approval' => 'Praktikum sudah memiliki koordinator lain.']);
            }
            $before = $registration->getAttributes();
            // Reviewer identity, notes and status belong to the original reviewer, not CERC.
            $registration->update(['status' => $approve ? 'approved' : 'rejected', 'alasan_penolakan' => $approve ? null : $reason]);
            if ($approve) ActiveStudent::ensure($registration->user);
            if ($approve && $type === 'koor') {
                app(KoorPraktikumService::class)->assign($praktikum, $registration->user);
                app(RegistrationResults::class)->closeCoordinator($praktikum->id);
            } elseif ($approve) {
                $role = Role::where('name', 'asprak')->where('module', 'eoffice')->firstOrFail();
                $registration->user->roles()->syncWithoutDetaching([$role->id]);
                $membership = AsprakPraktikum::withTrashed()->firstOrNew([
                    'praktikum_id' => $praktikum->id, 'user_id' => $registration->user_id, 'role' => 'asprak',
                ]);
                $membership->deleted_at = null;
                $membership->save();
            }
            if ($approve) {
                $registration->user->syncPermissionsFromRoles();
                $registration->user->clearUserCache();
            }
            AuditLogger::log('eoffice', $approve ? 'APPROVE' : 'REJECT', 'Keputusan akhir pendaftaran oleh Koordinator CERC.',
                $registration,
                array_merge($before, ['context' => $praktikum->nama, 'summary' => [$registration->user->name.' — Menunggu keputusan CERC']]),
                array_merge($registration->getAttributes(), ['context' => $praktikum->nama,
                    'summary' => array_values(array_filter([$registration->user->name.' — '.($approve ? 'Disetujui' : 'Ditolak'), $reason]))]),
                $actor->id);
            app(NotifikasiService::class)->kirim($registration->user_id,
                'Pendaftaran '.($type === 'koor' ? 'Koordinator' : 'Asisten').' '.($approve ? 'Diterima' : 'Ditolak'),
                'Keputusan Koordinator CERC untuk '.$praktikum->nama.': '.($approve ? 'diterima.' : 'ditolak. '.$reason), null, 'mahasiswa', ['section' => 'pendaftaran-'. $type]);
        });
    }
}
