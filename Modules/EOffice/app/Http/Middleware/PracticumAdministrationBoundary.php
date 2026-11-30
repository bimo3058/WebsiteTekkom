<?php

namespace Modules\EOffice\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\EOffice\Models\{Praktikum,AsprakPraktikum};

class PracticumAdministrationBoundary
{
    public function handle(Request $request, Closure $next)
    {
        if (!$request->isMethodSafe() && str_starts_with($request->route()?->getName() ?? '', 'eoffice.manprak.dosen.')) {
            return app(LecturerPracticumArchive::class)->handle($request, fn ($request) => $this->handleLecturerChecked($request, $next));
        }
        return $this->handleLecturerChecked($request, $next);
    }

    private function handleLecturerChecked(Request $request, Closure $next)
    {
        // Retired enrollment flow: membership is now managed by admin CSV/manual input.
        // Keep an explicit tombstone for old URLs without querying or changing historical data.
        $routeName = $request->route()?->getName() ?? '';
        abort_if(
            preg_match('/^eoffice\.manprak\.(mahasiswa|koor|admin)\.pendaftaran-praktikan\./', $routeName)
            || str_starts_with($routeName, 'eoffice.manprak.admin.periode-praktikan.')
            || (str_starts_with($routeName, 'eoffice.manprak.admin.pendaftaran.')
                && $request->route('type') === 'praktikan'),
            410,
            'Pendaftaran mandiri praktikan dan unggah IRS sudah dinonaktifkan. Data praktikan dikelola Admin Praktikum melalui impor CSV atau penambahan manual.'
        );
        abort_if(
            preg_match('/^eoffice\.manprak\.admin\.pendaftaran(?:-koor|-asprak)?\./', $routeName),
            403,
            'Pendaftaran koordinator dan asisten dikelola melalui Koordinator CERC.'
        );
        $action=$request->route()?->getActionMethod();
        $controller=class_basename($request->route()?->getControllerClass() ?? '');
        $staffing=($controller==='KelolRoleController' && in_array($action,['assignRole','revokeRole','restoreRole','revokeAll']))
            || ($controller==='PraktikumController' && $action==='assignKoor');
        $registration=in_array(strtolower($controller),['pendaftarankoorcontroller','pendaftaranasprakcontroller'])
            && in_array($action,['approve','reject']) && str_contains($request->route()?->getName() ?? '', '.admin.');
        abort_if($registration, 403, 'Keputusan akhir pendaftaran dikelola Koordinator CERC.');
        if ($staffing) {
            abort_unless($request->user()?->hasAnyRole(['superadmin','koordinator_cerc']),403,
                'Penugasan langsung dikelola Koordinator CERC.');
            return DB::transaction(function() use ($request,$next,$controller,$action) {
                if (in_array($action,['revokeRole','restoreRole'])) {
                    $practicumId=AsprakPraktikum::withTrashed()->findOrFail($request->route('id'))->praktikum_id;
                } else $practicumId=$request->route('praktikumId') ?? $request->route('id') ?? $request->input('praktikum_id');
                $practicum=Praktikum::lockForUpdate()->findOrFail($practicumId);
                abort_if(!$practicum->is_active && !$request->user()->hasRole('superadmin'),404);
                $response=$next($request);
                if ($response->getStatusCode()<400 && !session()->has('error')) {
                    \App\Services\AuditLogger::log('eoffice','UPDATE','Penugasan praktikum oleh Koordinator CERC: '.$action,$practicum,null,
                        ['route'=>$request->route()?->getName(),'user_id'=>$request->input('user_id')],$request->user()->id);
                    foreach (\App\Models\User::whereIn('id',AsprakPraktikum::withTrashed()->where('praktikum_id',$practicum->id)->pluck('user_id'))->get() as $member) {
                        $member->syncPermissionsFromRoles();
                        $member->clearUserCache();
                    }
                }
                return $response;
            });
        }
        if ($controller==='PraktikumController' && in_array($action,['store','update']) && $request->exists('koor_id') && !$request->user()?->hasRole('superadmin')) {
            $previous=$action==='update'?Praktikum::find($request->route('id') ?? $request->route('praktikum'))?->koor_id:null;
            abort_unless((string)$previous===(string)$request->input('koor_id'),403,'Penugasan koordinator dikelola Koordinator CERC.');
            $request->request->remove('koor_id');
        }
        return $next($request);
    }
}
