<?php

namespace Modules\EOffice\Http\Controllers\ManajemenPraktikum\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\EOffice\Models\DaftarPraktikan;
use Modules\EOffice\Models\Praktikum;

/**
 * Admin: Unggah/menambah data praktikan berdasarkan praktikum.
 * Sesuai docx Role Admin: "Unggah/menambah data praktikan berdasarkan praktikum".
 */
class DaftarPraktikanController extends Controller
{
    public function index(Request $request)
    {
        $praktikumList = Praktikum::orderByDesc('created_at')->get();

        $praktikumId = $request->input('praktikum_id', $praktikumList->first()?->id);
        $praktikum   = $praktikumList->firstWhere('id', $praktikumId);

        $search = $request->input('search');

        $query = DaftarPraktikan::with(['user'])
            ->where('praktikum_id', $praktikumId);

        if ($search) {
            $query->whereHas('user', fn($q) => $q->whereLike('name', "%{$search}%")
                ->orWhereLike('email', "%{$search}%"));
        }

        $praktikans = $query->paginate(max(1, min(100, request()->integer('per_page', 20))))->withQueryString();

        return view('eoffice::manajemen-praktikum.admin.daftar-praktikan', compact(
            'praktikumList',
            'praktikum',
            'praktikans',
            'search'
        ));
    }

    /**
     * Tambah praktikan manual atau import CSV.
     */
    public function store(Request $request)
    {
        $request->validate([
            'praktikum_id' => 'required|uuid|exists:eo_prak_praktikum,id',
            'file'         => 'required_without:user_ids|nullable|file|mimes:csv,xlsx,xls|max:5120',
            'user_ids'     => 'required_without:file|nullable|array|min:1',
            'user_ids.*'   => 'required|integer|distinct|exists:users,id',
        ]);

        $praktikum = Praktikum::findOrFail($request->praktikum_id);
        abort_if($praktikum->status !== 'aktif' || $praktikum->is_active === false, 403, 'Praktikum tidak aktif.');
        abort_if(app(\Modules\EOffice\Services\PracticumGroupingLock::class)->isLocked($praktikum->id),
            403, 'Mahasiswa tidak dapat ditambahkan karena aktivitas praktikum sudah tercatat.');

        $added = 0;

        // Tambah manual by ID
        if ($request->has('user_ids')) {
            return \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
                $praktikum = Praktikum::whereKey($request->praktikum_id)->lockForUpdate()->firstOrFail();
                abort_if($praktikum->status !== 'aktif' || $praktikum->is_active === false, 403, 'Praktikum tidak aktif.');
                abort_if(app(\Modules\EOffice\Services\PracticumGroupingLock::class)->isLocked($praktikum->id), 403,
                    'Mahasiswa tidak dapat ditambahkan karena aktivitas praktikum sudah tercatat.');
                $users = User::whereIn('id', $request->user_ids)->whereHas('student')->get();
                if ($users->count() !== count($request->user_ids)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['user_ids' => 'Pilih akun mahasiswa yang terdaftar di SITKOM.']);
                }
                if (DaftarPraktikan::where('praktikum_id', $praktikum->id)->whereIn('user_id', $request->user_ids)->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['user_ids' => 'Mahasiswa yang dipilih sudah terdaftar pada praktikum ini.']);
                }
                foreach ($users as $user) {
                    \Modules\EOffice\Services\ManajemenPraktikum\ActiveStudent::ensure($user);
                    DaftarPraktikan::create(['praktikum_id' => $praktikum->id, 'user_id' => $user->id, 'status' => 'terdaftar']);
                }
                \App\Services\AuditLogger::log('eoffice', 'CREATE', 'Menambahkan mahasiswa secara manual ke praktikum', null,
                    null, ['praktikum_id' => $praktikum->id, 'user_ids' => $users->pluck('id')->all()]);
                return back()->with('success', $users->count().' mahasiswa berhasil ditambahkan. Koordinator dapat mengatur kelompok dan shiftnya.');
            });
        }

        // Import dari file Excel / CSV yang strukturnya bisa dinamis (seperti dari SSO)
        if ($request->hasFile('file')) {
            $path = $request->file('file')->getRealPath();

            try {
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
                $worksheet   = $spreadsheet->getActiveSheet();
                $rows        = $worksheet->toArray();

            } catch (\Throwable $e) {
                report($e);
                return back()->with('error', 'File tidak dapat dibaca. Periksa format Excel atau CSV yang diunggah.');
            }

            $result = app(\Modules\EOffice\Services\PraktikanImportService::class)->import($praktikum->id, $rows);
            $key='participant_import_reports.'.$praktikum->id;
            if (empty($result['issues'])) {
                return back()->with('success',$request->session()->has($key)
                    ? 'Impor terbaru selesai tanpa masalah. Hasil pemeriksaan sebelumnya tetap tersedia sampai ditandai selesai.'
                    : 'Semua praktikan sudah terdaftar');
            }
            $previous=$request->session()->get($key);
            if (!empty($previous['issues'])) {
                $result['added']+=(int)($previous['added']??0);
                $result['duplicate']+=(int)($previous['duplicate']??0);
                $result['issues']=collect(array_merge($previous['issues'],$result['issues']))->unique(fn($issue)=>json_encode($issue))->values()->all();
            }
            $result['token']=(string)\Illuminate\Support\Str::uuid();
            $request->session()->put($key,$result);
            return back()->with('success',
                $result['added'].' mahasiswa ditambahkan, '.$result['duplicate'].' duplikat dilewati, '.count($result['issues']).' baris perlu diperiksa.');
        }

        return back()->with('success', "{$added} praktikan berhasil ditambahkan.");
    }

    /**
     * Hapus praktikan dari daftar.
     */
    public function destroy(string $id)
    {
        abort_unless(\Illuminate\Support\Str::isUuid($id),404);
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($id) {
                $candidate=DaftarPraktikan::findOrFail($id);
                $practicum=Praktikum::lockForUpdate()->findOrFail($candidate->praktikum_id);
                $participant=DaftarPraktikan::lockForUpdate()->findOrFail($id);
                $participant->delete();
                \App\Services\AuditLogger::log('eoffice','DELETE','Menghapus praktikan dari praktikum',$practicum,
                    ['praktikan_id'=>$id],['praktikum_id'=>$practicum->id],Auth::id());
            });
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->handleDeleteConstraint($exception);
        }

        return back()->with('success', 'Praktikan berhasil dihapus dari daftar.');
    }

    public function destroyAll(Request $request, string $id)
    {
        /** @var User|null $actor */
        $actor=Auth::user();
        abort_unless($actor?->hasAnyRole(['admin_praktikum','superadmin']),403);
        abort_unless(\Illuminate\Support\Str::isUuid($id),404);
        $data=$request->validate(['confirmed'=>'required|accepted','expected_count'=>'required|integer|min:1']);
        try {
        $count=\Illuminate\Support\Facades\DB::transaction(function () use ($id,$data) {
            $praktikum=Praktikum::lockForUpdate()->findOrFail($id);
            $participants=DaftarPraktikan::where('praktikum_id',$id)->lockForUpdate()->get();
            if($participants->count()!==(int)$data['expected_count']) {
                throw \Illuminate\Validation\ValidationException::withMessages(['praktikan'=>'Jumlah praktikan berubah. Muat ulang halaman sebelum menghapus.']);
            }
            foreach($participants as $participant)$participant->delete();
            $praktikum->update(['draft_pembagian'=>null]);
            \App\Services\AuditLogger::log('eoffice','DELETE','Hapus seluruh praktikan pada praktikum',$praktikum,
                ['praktikan_ids'=>$participants->modelKeys()],['jumlah_dihapus'=>$participants->count()],Auth::id());
            return $participants->count();
        });
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->handleDeleteConstraint($exception);
        }
        return back()->with('success',"Seluruh {$count} praktikan pada praktikum ini berhasil dihapus. Akun mahasiswa tidak dihapus.");
    }

    private function handleDeleteConstraint(\Illuminate\Database\QueryException $exception): never
    {
        if ((string)$exception->getCode()==='23503' || str_contains(strtolower($exception->getMessage()),'foreign key')) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'praktikan'=>'Praktikan masih memiliki data akademik terkait yang melarang penghapusan. Tidak ada perubahan yang disimpan.',
            ]);
        }
        throw $exception;
    }

    public function completeImport(Request $request, string $id)
    {
        abort_unless(\Illuminate\Support\Str::isUuid($id),404);
        Praktikum::findOrFail($id);
        $data=$request->validate(['report_token'=>'required|string','confirmed'=>'required|accepted'],[
            'confirmed.required'=>'Konfirmasikan penyelesaian hasil impor terlebih dahulu.',
            'confirmed.accepted'=>'Konfirmasikan penyelesaian hasil impor terlebih dahulu.',
        ]);
        $key='participant_import_reports.'.$id;
        $report=$request->session()->get($key);
        if (!$report || !hash_equals((string)($report['token']??''),$data['report_token'])) {
            return back()->with('error','Hasil impor telah berubah. Muat ulang halaman terlebih dahulu.');
        }
        $request->session()->forget($key);
        return back()->with('success','Hasil impor ditandai selesai.');
    }
}
