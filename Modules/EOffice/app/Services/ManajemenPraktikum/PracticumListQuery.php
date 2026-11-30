<?php

namespace Modules\EOffice\Services\ManajemenPraktikum;

use Illuminate\Http\Request;

class PracticumListQuery
{
    public static function apply($query, Request $request, bool $filterStatus = false)
    {
        $data = $request->validate([
            'search' => 'nullable|string|max:200',
            'status' => $filterStatus ? 'nullable|in:aktif,nonaktif' : 'nullable|string',
            'per_page' => 'nullable|integer|in:6,12,18',
            'page' => 'nullable|integer|min:1',
        ]);
        $search = trim($data['search'] ?? '');
        if ($search !== '') {
            $query->where(fn ($q) => $q->whereRaw('LOWER(nama) LIKE ?', ['%'.mb_strtolower($search).'%']));
        }
        if ($filterStatus && !empty($data['status'])) {
            $query->where('is_active', $data['status'] === 'aktif');
        }
        return $query;
    }

    public static function perPage(Request $request): int
    {
        return (int) $request->input('per_page', 6);
    }
}
