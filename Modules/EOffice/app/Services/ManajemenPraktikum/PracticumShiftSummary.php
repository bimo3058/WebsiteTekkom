<?php

namespace Modules\EOffice\Services\ManajemenPraktikum;

use Modules\EOffice\Models\AsprakPraktikum;
use Modules\EOffice\Models\DaftarPraktikan;
use Modules\EOffice\Models\PracticumBookingMeeting;

class PracticumShiftSummary
{
    public function rows($praktikum, $actor, string $role, bool $upcoming = false)
    {
        $allowed = $actor && ($actor->hasRole('superadmin') || match ($role) {
            'koor' => (string) $praktikum->koor_id === (string) $actor->id,
            'dosen' => $praktikum->dosens()->where('users.id', $actor->id)->exists(),
            'asprak' => AsprakPraktikum::where('praktikum_id', $praktikum->id)->where('user_id', $actor->id)->where('role', 'asprak')->exists(),
            'mahasiswa' => DaftarPraktikan::where('praktikum_id', $praktikum->id)->where('user_id', $actor->id)->exists(),
            default => false,
        });
        abort_unless($allowed, 403);
        if ($upcoming) {
            $now = now();
            return PracticumBookingMeeting::with('room')->where('praktikum_id', $praktikum->id)->official()
                ->whereDate('date', '>=', $now->toDateString())
                ->whereDate('date', '<=', $now->copy()->addDays(6)->toDateString())
                ->where(fn ($q) => $q->whereDate('date', '>', $now->toDateString())
                    ->orWhere('starts_at', '>=', $now->format('H:i:s')))
                ->orderBy('date')->orderBy('starts_at')->orderBy('shift')->orderBy('id')->get()
                ->map(fn ($meeting) => [
                    'module' => $meeting->module_name,
                    'shift' => $meeting->shift,
                    'date' => $meeting->date->locale('id')->translatedFormat('l, d M Y'),
                    'start' => substr($meeting->starts_at, 0, 5),
                    'end' => substr($meeting->ends_at, 0, 5),
                    'room' => $meeting->room?->nama ?? '—',
                ]);
        }
        $groupsByShift = DaftarPraktikan::where('praktikum_id', $praktikum->id)
            ->whereNotNull('shift')->whereNotNull('kelompok')
            ->where('shift', '!=', '')->where('kelompok', '!=', '')
            ->get(['shift', 'kelompok'])->groupBy('shift')
            ->map(fn ($members) => $this->groupLabel($members->pluck('kelompok')->all()));
        // Aggregate the complete official set, never a paginated subset of meetings.
        return PracticumBookingMeeting::where('praktikum_id', $praktikum->id)->official()
            ->orderBy('shift')->orderBy('date')->orderBy('starts_at')->get()
            ->map(fn ($meeting) => [
                'shift' => $meeting->shift,
                'groups' => $groupsByShift->get($meeting->shift, '—'),
                'day' => $meeting->date->dayOfWeekIso,
                'day_label' => $meeting->date->locale('id')->translatedFormat('l'),
                'start' => substr($meeting->starts_at, 0, 5),
                'end' => substr($meeting->ends_at, 0, 5),
            ])->unique(fn ($row) => json_encode([$row['shift'], $row['day'], $row['start'], $row['end']]))
            ->sortBy([['shift', 'asc'], ['day', 'asc'], ['start', 'asc']])->values();
    }

    private function groupLabel(array $groups): string
    {
        $groups = array_values(array_unique(array_map('strval', $groups)));
        natsort($groups);
        $ranges = [];
        $start = $end = null;
        foreach ($groups as $group) {
            $numeric = preg_match('/^[1-9][0-9]*$/D', $group);
            if ($numeric && $end !== null && ctype_digit($end) && (int) $group === (int) $end + 1) {
                $end = $group;
                continue;
            }
            if ($start !== null) $ranges[] = $start === $end ? $start : $start.'–'.$end;
            $start = $end = $group;
        }
        if ($start !== null) $ranges[] = $start === $end ? $start : $start.'–'.$end;
        return $ranges ? implode(', ', $ranges) : '—';
    }
}
