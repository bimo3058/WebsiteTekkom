<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ImportStatus;
use App\Models\Lecturer;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PermissionAssigner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Http\RedirectResponse;

class SuperAdminController extends Controller
{
    private const TTL_STATS  = 300;
    private const TTL_ROLES  = 3600;
    private const TTL_USERS  = 60;
    private const TTL_RECENT = 30;

    // ── Cache key helpers ──────────────────────────────────────────────────────

 
    private function userListCacheKey(string $search, string $role, int $page, int $perPage = 10, string $sortBy = 'created_at', string $sortDir = 'desc'): string
    {
        $version = (int) Cache::get('sa:users:version', 0);
    
        $parts = [
            'v='        . $version,
            'page='     . $page,
            'role='     . $role,
            'per_page=' . $perPage,
            'search='   . mb_strtolower(trim($search)),
            'sort_by='  . $sortBy,
            'sort_dir=' . $sortDir,
        ];
        sort($parts);
        return 'sa:users:' . implode(':', $parts);
    }

    private function bustUserListCache(): void
    {
        Cache::put('sa:users:version', (int) Cache::get('sa:users:version', 0) + 1, now()->addDays(30));
        try {
            Cache::tags(['sa_users'])->flush();
        } catch (\BadMethodCallException) {
            // Versioned keys invalidate the list cache for stores without tags.
        }
    }
 

    public function bustStatsCache()
    {
        $this->bustUserCache();
        return response()->json(['ok' => true]);
    }
    
    private function bustUserCache(): void
    {
        $currentVersion = (int) Cache::get('sa:users:version', 0);
        Cache::put('sa:users:version', $currentVersion + 1, now()->addDays(30));
    
        $statsKeys = [
            'sa:total_users', 'sa:total_superadmins', 'sa:total_lecturers',
            'sa:total_students', 'sa:total_gpm', 'sa:total_admin_modul',
            'sa:recent_users', 'sa:recent_logins', 'sa:new_registrations',
        ];
        foreach ($statsKeys as $key) {
            Cache::forget($key);
        }

        try {
            Cache::tags(['sa_users'])->flush();
        } catch (\BadMethodCallException $e) {
            // File/database driver — sudah ditangani dengan versioning di atas
        }
    }

    private function checkNoAccess(User $user): void
    {
        // Load fresh relations to be sure
        $user->load(['roles', 'permissions']);

        $hasRoles = $user->roles->isNotEmpty();
        // Direct permissions + permissions inherited from roles
        $hasPerms = $user->permissions->isNotEmpty() || $user->roles->flatMap->permissions->isNotEmpty();

        if ($hasRoles && !$hasPerms) {
            AuditLogger::log(
                module: 'user_management',
                action: 'NO_ACCESS',
                description: "User {$user->name} ({$user->email}) has roles assigned but 0 permissions.",
                subject: $user
            );
        }
    }

    // ── Dashboard ──────────────────────────────────────────────────────────────

    public function index()
    {
        $activeImport = \App\Models\ImportStatus::where('user_id', auth()->id())
            ->whereIn('status', ['pending', 'processing'])
            ->latest()
            ->first();

        $data = [
            'total_users'       => Cache::remember('sa:total_users',       self::TTL_STATS,  fn() => User::count()),
            'total_superadmins' => Cache::remember('sa:total_superadmins', self::TTL_STATS,  fn() => User::whereHas('roles', fn($q) => $q->where('name', 'superadmin'))->count()),
            'total_gpm'         => Cache::remember('sa:total_gpm',         self::TTL_STATS,  fn() => User::whereHas('roles', fn($q) => $q->where('name', 'gpm'))->count()),
            'total_admin_modul' => Cache::remember('sa:total_admin_modul', self::TTL_STATS,  fn() => User::whereHas('roles', fn($q) => $q->where('name', 'LIKE', 'admin_%'))->count()),
            'total_gpm'         => Cache::remember('sa:total_gpm',         self::TTL_STATS,  fn() => User::whereHas('roles', fn($q) => $q->where('name', 'gpm'))->count()),
            'total_admin_modul' => Cache::remember('sa:total_admin_modul', self::TTL_STATS,  fn() => User::whereHas('roles', fn($q) => $q->where('name', 'LIKE', 'admin_%'))->count()),
            'total_lecturers'   => Cache::remember('sa:total_lecturers',   self::TTL_STATS,  fn() => User::whereHas('roles', fn($q) => $q->where('name', 'dosen'))->count()),
            'total_students'    => Cache::remember('sa:total_students',    self::TTL_STATS,  fn() => User::whereHas('roles', fn($q) => $q->where('name', 'mahasiswa'))->count()),
            
            // 1. Variabel Baru: Khusus untuk tabel "Login Terakhir" (Diurutkan berdasarkan last_login)
            'recent_logins'     => Cache::remember('sa:recent_logins',     self::TTL_RECENT, fn() => 
                                    User::with('roles')->whereNotNull('last_login')->orderByDesc('last_login')->limit(5)->get()
                                ),

            // 2. Variabel Baru: Khusus untuk tabel "User Baru Terdaftar" (Diurutkan berdasarkan created_at)
            'new_registrations' => Cache::remember('sa:new_registrations', self::TTL_RECENT, fn() => 
                                    User::with('roles')->latest('created_at')->limit(5)->get()
                                ),

            'modules'           => Cache::remember('sa:modules_stats',     self::TTL_STATS,  fn() => $this->getModulesStats()),
            'moduleAccess'      => app(\App\Services\ModuleAccessOverview::class)->forDashboard(),
            'recent_logs' => Cache::remember('sa:recent_logs', 30, fn() =>
                AuditLog::with(['user' => fn($q) => $q->select('id', 'name', 'email', 'avatar_url')])
                    ->latest('created_at')->limit(8)->get()
            ),
            'activeImportId'    => $activeImport?->id, 
        ];

        return view('superadmin.dashboard.dashboard', $data);
    }

    private function getModulesStats(): array
    {
        // Ambil status aktif dari database
        $dbModules = \App\Models\SystemModule::pluck('is_active', 'slug')->toArray();

        return [
            'bank_soal' => [
                'name'        => 'Bank Soal',
                'slug'        => 'bank_soal',
                'is_active'   => $dbModules['bank_soal'] ?? false,
                'icon'        => 'book',
                'route'       => 'banksoal.dashboard',
                'pertanyaan'  => DB::table('bs_pertanyaan')->count(),
                'mata_kuliah' => DB::table('bs_mata_kuliah')->count(),
            ],
            'capstone' => [
                'name'      => 'Capstone',
                'slug'      => 'capstone',
                'is_active' => $dbModules['capstone'] ?? false,
                'icon'      => 'school',
                'route'     => 'capstone.dashboard',
                'groups'    => (function() { try { return DB::table('capstone_groups')->whereNull('deleted_at')->count(); } catch (\Throwable $e) { return DB::table('capstone_groups')->count(); } })(),
                'periods'   => DB::table('capstone_periods')->count(),
            ],
            'eoffice' => [
                'name'      => 'E-Office',
                'slug'      => 'eoffice',
                'is_active' => $dbModules['eoffice'] ?? false,
                'icon'      => 'work',
                'route'     => 'eoffice.dashboard',
            ],
            'manajemen_mahasiswa' => [
                'name'       => 'Manajemen Mahasiswa',
                'slug'       => 'manajemen_mahasiswa',
                'is_active'  => $dbModules['manajemen_mahasiswa'] ?? false,
                'icon'       => 'user',
                'route'      => 'manajemenmahasiswa.mahasiswa.dashboard',
                'students'   => DB::table('students')->count(),
                'alumni'     => DB::table('mk_alumni')->count(),
            ],
        ];
    }

    // ── Users — List ───────────────────────────────────────────────────────────

    public function users(Request $request)
    {
        $search  = (string) $request->input('search', '');
        $role    = (string) $request->input('role', 'all');
        $ssoStatus = (string) $request->input('sso_status', 'all');
        if (! in_array($ssoStatus, ['all', 'enabled', 'disabled'], true)) {
            $ssoStatus = 'all';
        }
        $page    = (int)    $request->input('page', 1);

        $perPageInput = $request->input('per_page', $request->session()->get('um_per_page', 10));
        $perPage = in_array((int) $perPageInput, [10, 25, 50, 100]) ? (int) $perPageInput : 10;

        // Simpan ke session kalau ada di request
        if ($request->has('per_page')) {
            $request->session()->put('um_per_page', $perPage);
        }

        // ── Sort ──────────────────────────────────────────────────────────────
        $allowedSortBy  = ['name', 'created_at', 'role'];
        $allowedSortDir = ['asc', 'desc'];
        $sortBy  = in_array($request->input('sort_by'),  $allowedSortBy)  ? $request->input('sort_by')  : 'created_at';
        $sortDir = in_array($request->input('sort_dir'), $allowedSortDir) ? $request->input('sort_dir') : 'desc';

        $roles    = Cache::remember('sa:roles_list', self::TTL_ROLES, fn() => Role::orderBy('name')->get());
        $cacheKey = $this->userListCacheKey($search, $role.'|sso:'.$ssoStatus, $page, $perPage, $sortBy, $sortDir);

        // EAGER LOADING: 'permissions' = direct permissions via Spatie model_has_permissions
        $query = User::with(['roles', 'permissions'])
            ->whereNull('deleted_at')
            ->select('id', 'name', 'email', 'avatar_url', 'created_at', 'last_login', 'last_seen_at', 'deleted_at', 'suspended_at', 'suspension_reason', 'is_online', 'sso_enabled');

        if (in_array($ssoStatus, ['enabled', 'disabled'], true)) {
            $query->where('sso_enabled', $ssoStatus === 'enabled');
        }

        // Filter Role menggunakan whereExists agar performa lebih cepat pada PostgreSQL
        if ($role !== 'all') {
            $query->whereExists(function ($sub) use ($role) {
                $sub->select(DB::raw(1))
                    ->from('model_has_roles')
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->whereColumn('model_has_roles.model_id', 'users.id')
                    ->where('model_has_roles.model_type', 'App\\Models\\User')
                    ->where('roles.name', $role);
            });
        }

        // Pencarian dengan ILIKE (Case-Insensitive untuk PostgreSQL)
        if ($search !== '') {
            $term = '%' . $search . '%';
            $query->where(function ($q) use ($term) {
                $q->where('name',  'ILIKE', $term)
                ->orWhere('email', 'ILIKE', $term);
            });
        }

        // ── Apply sort ────────────────────────────────────────────────────────
        if ($sortBy === 'role') {
            // Sort berdasarkan nama role pertama via subquery
            $query->orderBy(
                Role::select('name')
                    ->join('model_has_roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->whereColumn('model_has_roles.model_id', 'users.id')
                    ->where('model_has_roles.model_type', 'App\\Models\\User')
                    ->orderBy('name')
                    ->limit(1),
                $sortDir
            );
        } else {
            $query->orderBy($sortBy, $sortDir);
        }

        // Menggunakan Cache Tags agar manajemen cache user lebih rapi
        $rememberCb = function() use ($query, $perPage) {
            return $query->paginate($perPage);
        };

        try {
            $users = Cache::tags(['sa_users'])->remember($cacheKey, self::TTL_USERS, $rememberCb);
        } catch (\BadMethodCallException $e) {
            $users = Cache::remember($cacheKey, self::TTL_USERS, $rememberCb);
        }

        $paginator = $users;

        // Support untuk AJAX Refresh (jika tabel di-update tanpa reload)
        if ($request->ajax()) {
            return response()->json([
                'rows'       => view('superadmin.users._table_rows', compact('users'))->render(),
                'pagination' => view('superadmin.users._pagination', compact('paginator'))->render(),
                'total'      => $users->total(),
            ]);
        }

        return view('superadmin.users.index', compact('users', 'roles', 'paginator', 'ssoStatus'));
    }

    public function updateSsoAccess(Request $request, User $user)
    {
        $validated = $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = (bool) $validated['enabled'];
        $before = (bool) $user->sso_enabled;

        if ($before === $enabled) {
            return back()->with('success', 'Status akses SSO tidak berubah.');
        }

        DB::transaction(function () use ($user, $enabled, $before) {
            $user->forceFill([
                'sso_enabled' => $enabled,
                'sso_enabled_at' => $enabled ? now() : null,
                'sso_enabled_by' => auth()->id(),
            ])->save();

            AuditLog::create([
                'user_id' => auth()->id(),
                'module' => 'user_management',
                'action' => $enabled ? 'SSO_ACCESS_ENABLED' : 'SSO_ACCESS_DISABLED',
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'description' => sprintf(
                    'Akses SSO %s untuk %s (%s): %s → %s',
                    $enabled ? 'diaktifkan' : 'dinonaktifkan',
                    $user->name,
                    $user->email,
                    $before ? 'aktif' : 'nonaktif',
                    $enabled ? 'aktif' : 'nonaktif'
                ),
                'created_at' => now(),
            ]);

            if (! $enabled) {
                $user->forceLogout();
            } else {
                $user->clearUserCache();
            }
        });

        $this->bustUserListCache();

        return back()->with('success', 'Akses SSO berhasil '.($enabled ? 'diaktifkan.' : 'dinonaktifkan.'));
    }

    // User Status (Online / Suspended)
    public function onlineUsers(Request $request)
    {
        // 1. Ambil parameter filter
        $search  = (string) $request->input('search', '');
        $role    = (string) $request->input('role', 'all');
        $perPage = in_array((int) $request->input('per_page', 10), [10, 25, 50, 100])
                ? (int) $request->input('per_page', 10)
                : 10;

        // 2. Ambil daftar role untuk dropdown
        $roles = \Illuminate\Support\Facades\Cache::remember('sa:roles_list', 3600, fn() => Role::orderBy('name')->get());

        $staleThreshold = now()->subMinutes(User::ONLINE_TIMEOUT_MINUTES);
        DB::table('users')
            ->where('is_online', true)
            ->where(function ($query) use ($staleThreshold) {
                $query->whereNull('last_seen_at')->orWhere('last_seen_at', '<', $staleThreshold);
            })
            ->update(['is_online' => false]);

        $query = \App\Models\User::with(['roles', 'permissions'])
            ->whereNull('deleted_at')
            ->online();

        // 3. Logic Filter Role
        if ($role !== 'all') {
            $query->whereExists(function ($sub) use ($role) {
                $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                    ->from('model_has_roles')
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->whereColumn('model_has_roles.model_id', 'users.id')
                    ->where('model_has_roles.model_type', 'App\\Models\\User')
                    ->where('roles.name', $role);
            });
        }

        // 4. Logic Filter Search
        if ($search !== '') {
            $term = '%' . $search . '%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'ILIKE', $term)->orWhere('email', 'ILIKE', $term);
            });
        }

        // 5. Paginate
        $users = $query->latest('last_login')->paginate($perPage);
        
        return view('superadmin.users.online', compact('users', 'roles'));
    }

    public function suspendedUsers(Request $request)
    {
        $search  = (string) $request->input('search', '');
        $role    = (string) $request->input('role', 'all');
        $perPage = in_array((int) $request->input('per_page', 10), [10, 25, 50, 100])
                ? (int) $request->input('per_page', 10)
                : 10;

        $roles = \Illuminate\Support\Facades\Cache::remember('sa:roles_list', 3600, fn() => Role::orderBy('name')->get());

        $query = \App\Models\User::with(['roles', 'permissions'])
            ->whereNull('deleted_at')
            ->whereNotNull('suspended_at');

        if ($role !== 'all') {
            $query->whereExists(function ($sub) use ($role) {
                $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                    ->from('model_has_roles')
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->whereColumn('model_has_roles.model_id', 'users.id')
                    ->where('model_has_roles.model_type', 'App\\Models\\User')
                    ->where('roles.name', $role);
            });
        }

        if ($search !== '') {
            $term = '%' . $search . '%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'ILIKE', $term)->orWhere('email', 'ILIKE', $term);
            });
        }

        $users = $query->latest('suspended_at')->paginate($perPage);
        
        return view('superadmin.users.suspended', compact('users', 'roles'));
    }

    public function show(User $user)
    {
        // Eager load relasi untuk menghindari N+1 query
        $user->load(['roles', 'permissions']);

        // Ambil semua daftar role untuk keperluan dropdown edit di halaman detail
        $roles = \App\Models\Role::orderBy('name')->get();

        return view('superadmin.users.show', compact('user', 'roles'));
    }

    public function edit(User $user)
    {
        $user->load(['roles', 'permissions']);
        $roles = \App\Models\Role::orderBy('name')->get();
        return view('superadmin.users.edit', compact('user', 'roles'));
    }

    // ── Users — Store ──────────────────────────────────────────────────────────

    public function storeUser(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'name'            => ['required', 'string', 'max:255'],
            'email'           => ['required', 'email', 'max:255', 'unique:users,email'],
            'password'        => ['required', 'string', 'min:8', 'confirmed'],
            'external_id'     => ['required', 'string', 'max:255', 'unique:users,external_id'],
            'roles'           => ['nullable', 'array'],
            'roles.*'         => ['exists:roles,id'],
            'employee_number' => ['nullable', 'string', 'max:50'],
            'student_number'  => ['nullable', 'string', 'max:50'],
            'cohort_year'     => ['nullable', 'integer', 'min:2000', 'max:' . (date('Y') + 1)],
        ]);

        if ($validator->fails()) {
            return redirect()->route('superadmin.users.index')
                ->withErrors($validator)
                ->withInput();
        }

        $validated = $validator->validated();

        // ── Custom Validation for Roles ──────────────────────────────────────────
        $roleIds = $validated['roles'] ?? [];
        $roleNames = \App\Models\Role::whereIn('id', $roleIds)->pluck('name');

        if ($roleNames->contains('dosen') && empty($validated['employee_number'])) {
            return redirect()->route('superadmin.users.index')
                ->withErrors(['employee_number' => 'NIP/Nomor Pegawai wajib diisi untuk role Dosen.'])
                ->withInput();
        }

        if ($roleNames->contains('mahasiswa') && empty($validated['student_number'])) {
            return redirect()->route('superadmin.users.index')
                ->withErrors(['student_number' => 'NIM wajib diisi untuk role Mahasiswa.'])
                ->withInput();
        }

        DB::beginTransaction();
        try {
            $user = User::create([
                'name'        => $validated['name'],
                'email'       => $validated['email'],
                'password'    => Hash::make($validated['password']),
                'external_id' => $validated['external_id'],
            ]);

            if (!empty($roleIds)) {
                $user->roles()->sync($roleIds);
                // Sync permissions immediately after roles are assigned
                $user->syncPermissionsFromRoles();
            }

            if ($roleNames->contains('dosen')) {
                Lecturer::create(['user_id' => $user->id, 'employee_number' => $validated['employee_number']]);
            }

            if ($roleNames->contains('mahasiswa')) {
                Student::create([
                    'user_id'        => $user->id,
                    'student_number' => $validated['student_number'],
                    'cohort_year'    => $validated['cohort_year'] ?? date('Y'),
                ]);
            }

            // ── Ganti UserAuditLog → AuditLogger ──────────────────────────────
            AuditLogger::create(
                module:  'user_management',
                desc:    "Menambah user baru: {$user->name} ({$user->email})",
                subject: $user,
                newData: [
                    'name'  => $user->name,
                    'email' => $user->email,
                    'roles' => $roleNames->values()->toArray(),
                ],
            );

            $this->bustUserCache();
            DB::commit();

            $this->checkNoAccess($user);

            return redirect()->route('superadmin.users.index')
                ->with('success', "User \"{$user->name}\" berhasil ditambahkan.");

        } catch (\Throwable $e) {
            DB::rollBack();
            // Log the error for debugging
            \Illuminate\Support\Facades\Log::error("Error in storeUser: " . $e->getMessage(), [
                'exception' => $e,
                'request' => $request->all()
            ]);
            return back()->withInput()->with('error', 'Gagal menambahkan user: ' . $e->getMessage());
        }
    }

    // ── Users — Update Permissions ─────────────────────────────────────────────
    public function updatePermissions(Request $request, User $user): RedirectResponse
    {
        if ($user->hasRole('superadmin')) {
            return back()->with('error', 'Tidak dapat mengubah permission superadmin.');
        }

        $request->validate([
            'roles' => ['nullable', 'array'],
            'roles.*' => ['exists:roles,id'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
        ]);

        DB::beginTransaction();
        try {
            // ── 1. Update Roles ──────────────────────────────────────────────
            $oldRoleNames = $user->roles->pluck('name')->all();
            $roleIds = $request->input('roles', []);
            $user->roles()->sync($roleIds);

            // ── 2. Full Sync Direct Permissions ─────────────────────────────
            // Ambil semua nama permission yang valid dari DB
            $roleNames = Role::whereIn('id', $roleIds)->pluck('name')->all();
            $newAcademicRoles = array_intersect(array_diff($roleNames, $oldRoleNames), ['dosen', 'mahasiswa']);
            $permissionNames = $newAcademicRoles && ! $request->hasAny(['permissions', 'permissions_present'])
                && PermissionAssigner::restrictedModules($roleNames) === null
                ? PermissionAssigner::defaultPermissionNames($roleNames)
                : $request->input('permissions', []);
            $checkedNames = collect(PermissionAssigner::syncSelection($user, $roleNames, $permissionNames));

            // ── 4. Audit log ──────────────────────────────────────────────────
            \App\Services\AuditLogger::update(
                module:  'user_management',
                desc:    "Update permissions user: {$user->name} ({$user->email})",
                subject: $user,
                oldData: [],
                newData: [
                    'roles'       => $roleIds,
                    'permissions' => $checkedNames->values(),
                ],
            );

            DB::commit();
            $this->checkNoAccess($user);
            return back()->with('success', "Permission user \"{$user->name}\" berhasil diperbarui.");

        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal update permission: ' . $e->getMessage());
        }
    }

    // ── Modules — Update Config ───────────────
    public function updateConfig(Request $request, $slug)
    {
        $request->validate([
            'name'                    => 'required|string|max:255',
            'settings.max_upload'     => 'nullable|integer|min:1|max:100',
            'settings.quota'          => 'nullable|integer|min:1|max:500',
            'settings.debug_mode'     => 'nullable',
        ]);

        $module = \App\Models\SystemModule::where('slug', $slug)->firstOrFail();

        // Merge settings baru dengan yang lama (agar tidak kehilangan setting lain)
        $currentSettings = $module->settings ?? [];
        $newSettings = [
            'max_upload' => (int) $request->input('settings.max_upload', $currentSettings['max_upload'] ?? 10),
            'quota'      => (int) $request->input('settings.quota', $currentSettings['quota'] ?? 5),
            'debug_mode' => $request->has('settings.debug_mode'),
        ];

        $oldData = ['name' => $module->name, 'settings' => $currentSettings];

        $module->update([
            'name'     => $request->name,
            'settings' => array_merge($currentSettings, $newSettings),
        ]);

        // Bust cache
        Cache::forget("module_active_{$slug}");
        Cache::forget('sa:modules_stats');

        AuditLogger::update(
            module:  'user_management',
            desc:    "Update konfigurasi modul: {$module->name}",
            subject: $module,
            oldData: $oldData,
            newData: ['name' => $request->name, 'settings' => $newSettings],
        );

        return back()->with('success', "Konfigurasi modul {$module->name} berhasil diperbarui!");
    }

    // ── Modules — Purge Cache ─────────────────────────────────────────────────
    public function purgeModuleCache(Request $request, $slug)
    {
        $module = \App\Models\SystemModule::where('slug', $slug)->firstOrFail();

        // Hapus cache terkait modul
        Cache::forget("module_active_{$slug}");
        Cache::forget('sa:modules_stats');

        // Hapus cache spesifik per modul
        $moduleCacheKeys = match($slug) {
            'bank_soal'            => ['bs_dashboard_stats', 'bs_mata_kuliah_list'],
            'capstone'             => ['capstone_dashboard_stats', 'capstone_periods'],
            'eoffice'              => ['eo_dashboard_stats'],
            'manajemen_mahasiswa'  => ['mk_dashboard_stats', 'mk_alumni_count'],
            default                => [],
        };

        foreach ($moduleCacheKeys as $key) {
            Cache::forget($key);
        }

        AuditLogger::update(
            module:  'user_management',
            desc:    "Purge cache modul: {$module->name}",
            subject: $module,
            oldData: [],
            newData: ['action' => 'purge_cache'],
        );

        return back()->with('success', "Cache modul {$module->name} berhasil dibersihkan!");
    }

    // ── Users — Update Roles ───────────────────────────────────────────────────
    public function updateRole(Request $request, User $user)
    {
        $validated = $request->validate([
            'roles'           => ['nullable', 'array'],
            'roles.*'         => ['exists:roles,id'],
            'employee_number' => ['nullable', 'string', 'max:50'],
            'student_number'  => ['nullable', 'string', 'max:50'],
            'cohort_year'     => ['nullable', 'integer', 'min:2000', 'max:' . (date('Y') + 1)],
        ]);

        DB::beginTransaction();
        try {
            $oldRoleNames = $user->roles->pluck('name')->values()->toArray(); // snapshot sebelum sync

            $newRoleIds   = $validated['roles'] ?? [];
            $user->roles()->sync($newRoleIds);
            $newRoleNames = Role::whereIn('id', $newRoleIds)->pluck('name');
            PermissionAssigner::assignByRoles($user, $newRoleNames->all());

            if ($newRoleNames->contains('dosen') && !$user->lecturer && !empty($validated['employee_number'])) {
                Lecturer::create(['user_id' => $user->id, 'employee_number' => $validated['employee_number']]);
            }

            if ($newRoleNames->contains('mahasiswa') && !$user->student && !empty($validated['student_number'])) {
                Student::create([
                    'user_id'        => $user->id,
                    'student_number' => $validated['student_number'],
                    'cohort_year'    => $validated['cohort_year'] ?? date('Y'),
                ]);
            }

            // ── Ganti UserAuditLog → AuditLogger ──────────────────────────────
            AuditLogger::update(
                module:  'user_management',
                desc:    "Mengubah role user: {$user->name} ({$user->email})",
                subject: $user,
                oldData: ['roles' => $oldRoleNames],
                newData: ['roles' => $newRoleNames->values()->toArray()],
            );

            $this->bustUserCache();
            DB::commit();

            $this->checkNoAccess($user);

            return back()->with('success', "Role untuk {$user->name} berhasil diperbarui.");

        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal update role: ' . $e->getMessage());
        }
    }

    // ── Users — Delete ─────────────────────────────────────────────────────────
    public function destroyUser(Request $request, User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Anda tidak dapat menghapus akun sendiri.');
        }

        DB::beginTransaction();
        try {
            $type = $request->input('delete_type', 'soft'); // Default: hapus biasa
            $oldData = [
                'name'  => $user->name,
                'email' => $user->email,
                'roles' => $user->roles->pluck('name')->toArray(),
            ];

            if ($type === 'permanent') {
                // Hapus Permanen dari DB
                $user->roles()->detach(); // Putus relasi pivot

                // Hapus data profil terkait agar tidak menjadi orphan
                if ($user->student) {
                    $user->student()->delete();
                }
                if ($user->lecturer) {
                    $user->lecturer()->delete();
                }

                $user->forceDelete();
                $msg = "User \"{$user->name}\" dihapus permanen.";
            } else {
                // Hapus Biasa (Soft Delete)
                $user->delete();
                $msg = "User \"{$user->name}\" dipindahkan ke sampah.";
            }

            AuditLogger::delete(
                module: 'user_management',
                desc: $msg,
                subject: $user,
                oldData: $oldData
            );

            $this->bustUserCache();
            DB::commit();

            return back()->with('success', $msg);

        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal: ' . $e->getMessage());
        }
    }

    // ── Permissions — Bulk Update ─────────────────────────────────────────────
    public function bulkUpdatePermissions(Request $request)
    {
        $request->validate([
            'role'          => ['nullable', 'string'],
            'permissions'   => ['nullable', 'array'],
            'permissions.*' => ['string'],
            'user_ids'      => ['nullable', 'array'],
            'user_ids.*'    => ['exists:users,id']
        ]);

        DB::beginTransaction();
        try {
            // Bersihkan array permission dari nilai kosong
            $permissionsNames = collect($request->input('permissions', []))->filter()->toArray();
            $userIds          = collect($request->input('user_ids', []))->filter()->toArray();
            $roleName         = $request->input('role');

            $updatedUsersCount = 0;

            // Jika ada user_ids yang dikirimkan, update secara massal permissions mereka
            if (!empty($userIds)) {
                $users = User::whereIn('id', $userIds)->get();

                foreach ($users as $user) {
                    // Proteksi agar permission Superadmin tidak ter-override
                    if (!$user->hasRole('superadmin')) {
                        PermissionAssigner::syncSelection($user, $user->roles->pluck('name')->all(), $permissionsNames);
                        $updatedUsersCount++;
                    }
                }

                \App\Services\AuditLogger::update(
                    module:  'user_management',
                    desc:    "Bulk update permissions untuk {$updatedUsersCount} users di role: " . ($roleName ?: 'Campuran'),
                    subject: null,
                    oldData: [],
                    newData: [
                        'user_ids'    => $userIds,
                        'permissions' => $permissionsNames
                    ],
                );
            }

            // Opsi: Jika logic Anda bertujuan mengupdate default permissions pada Role itu sendiri
            if (empty($userIds) && !empty($roleName)) {
                $role = Role::where('name', $roleName)->first();
                if ($role && $role->name !== 'superadmin') {
                    $role->syncPermissions(\App\Models\Permission::query()
                        ->whereIn('name', PermissionAssigner::filterPermissionNames([$role->name], $permissionsNames))
                        ->get());

                    \App\Services\AuditLogger::update(
                        module:  'user_management',
                        desc:    "Bulk update permissions untuk role: {$role->name}",
                        subject: null,
                        oldData: [],
                        newData: [
                            'role'        => $role->name,
                            'permissions' => $permissionsNames
                        ],
                    );
                }
            }

            // Bersihkan cache global
            $this->bustUserCache();
            DB::commit();

            return back()->with('success', 'Permission berhasil diperbarui secara massal.');

        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal memperbarui permission: ' . $e->getMessage());
        }
    }

    // ── Users -- Bulk Delete ────────────────────────────────────────────────────────
    public function bulkDestroy(Request $request)
    {
        // 1. Validasi Input
        $ids = $request->input('ids');
        $type = $request->input('delete_type', 'soft');

        if (empty($ids)) {
            $errorMsg = 'Tidak ada user yang dipilih.';
            if ($request->wantsJson()) {
                return response()->json(['status' => 'error', 'message' => $errorMsg], 422);
            }
            return back()->with('error', $errorMsg);
        }

        // 2. Proteksi Diri Sendiri (Jangan biarkan admin menghapus akunnya sendiri)
        $ids = array_diff($ids, [auth()->id()]);

        DB::beginTransaction();
        try {
            // 3. Ambil data user untuk keperluan Audit Log
            $users = User::whereIn('id', $ids)->get();
            $count = $users->count();

            if ($count === 0) {
                throw new \Exception("User tidak ditemukan atau Anda mencoba menghapus akun sendiri.");
            }

            // 4. Eksekusi Penghapusan
            foreach ($users as $user) {
                if ($type === 'permanent') {
                    $user->roles()->detach(); // Putus semua relasi role

                    // Hapus data profil terkait agar tidak menjadi orphan
                    if ($user->student) {
                        $user->student()->delete();
                    }
                    if ($user->lecturer) {
                        $user->lecturer()->delete();
                    }

                    $user->forceDelete();     // Hapus permanen dari DB
                } else {
                    $user->delete();          // Soft delete (masuk ke trashed)
                }
            }

            // 5. Logging Aktivitas
            AuditLogger::delete(
                module: 'user_management',
                desc: "Bulk Delete ($type): " . $count . " users",
                subject: null,
                oldData: ['ids' => $ids, 'type' => $type],
            );

            DB::commit();

            // 6. BUST CACHE (Krusial agar data langsung hilang saat reload)
            $this->bustUserCache(); 

            $successMsg = $count . " user berhasil dihapus ($type).";

            // 7. Handle Response
            if ($request->wantsJson()) {
                // Flash ke session secara manual agar dibaca oleh Blade alert setelah reload
                session()->flash('success', $successMsg); 
                
                return response()->json([
                    'status' => 'success',
                    'message' => $successMsg
                ]);
            }

            return back()->with('success', $successMsg);

        } catch (\Throwable $e) {
            DB::rollBack();
            $errDetail = 'Gagal menghapus massal: ' . $e->getMessage();

            if ($request->wantsJson()) {
                session()->flash('error', $errDetail);
                return response()->json(['status' => 'error', 'message' => $errDetail], 500);
            }

            return back()->with('error', $errDetail);
        }
    }

    // ── Account Control ────────────────────────────────────────────────────────
    public function updateUser(Request $request, User $user)
    {
        $validated = $request->validate([
            'name'            => ['required', 'string', 'max:255'],
            'email'           => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone'           => ['nullable', 'string', 'max:20'],
            'roles'           => ['nullable', 'array'],
            'roles.*'         => ['exists:roles,name'],
            'permissions'     => ['nullable', 'array'],
            'permissions.*'   => ['string'],
            'employee_number' => ['nullable', 'string', 'max:50'],
            'student_number'  => ['nullable', 'string', 'max:50'],
            'cohort_year'     => ['nullable', 'integer', 'min:2000', 'max:' . (date('Y') + 1)],
        ]);

        DB::beginTransaction();
        try {
            $oldData = [
                'name'        => $user->name,
                'email'       => $user->email,
                'roles'       => $user->roles->pluck('name')->toArray(),
                'permissions' => $user->permissions->pluck('name')->toArray(),
            ];
            
            // 2. Update Info Dasar
            $user->update([
                'name'     => $validated['name'],
                'email'    => $validated['email'],
                'whatsapp' => $validated['phone'] ?? $user->whatsapp,
            ]);

            // 3. Sync Roles
            $roleNames = $validated['roles'] ?? [];
            // 👈 Konversi nama role dari input form menjadi array ID dari database
            $roleIds = \App\Models\Role::whereIn('name', $roleNames)->pluck('id')->toArray();
            
            $user->roles()->sync($roleIds);

            // 4. Upsert data Lecturer / Student berdasarkan role yang aktif setelah sync
            $user->refresh(); // pastikan relasi segar setelah roles sync
            $activeRoleNames = collect($roleNames);

            // -- Dosen --
            if ($activeRoleNames->contains('dosen')) {
                if ($user->lecturer) {
                    if (!empty($validated['employee_number'])) {
                        $user->lecturer->update(['employee_number' => $validated['employee_number']]);
                    }
                } elseif (!empty($validated['employee_number'])) {
                    Lecturer::create([
                        'user_id'         => $user->id,
                        'employee_number' => $validated['employee_number'],
                    ]);
                }
            }

            // -- Mahasiswa --
            if ($activeRoleNames->contains('mahasiswa')) {
                if ($user->student) {
                    $updateData = [];
                    if (!empty($validated['student_number'])) {
                        $updateData['student_number'] = $validated['student_number'];
                    }
                    if (!empty($validated['cohort_year'])) {
                        $updateData['cohort_year'] = $validated['cohort_year'];
                    }
                    if (!empty($updateData)) {
                        $user->student->update($updateData);
                    }
                } elseif (!empty($validated['student_number'])) {
                    Student::create([
                        'user_id'        => $user->id,
                        'student_number' => $validated['student_number'],
                        'cohort_year'    => $validated['cohort_year'] ?? date('Y'),
                    ]);
                }
            }

            // 5. Sync Permissions
            $newAcademicRoles = array_intersect(array_diff($roleNames, $oldData['roles']), ['dosen', 'mahasiswa']);
            $permissionNames = $newAcademicRoles && ! $request->hasAny(['permissions', 'permissions_present'])
                && PermissionAssigner::restrictedModules($roleNames) === null
                ? PermissionAssigner::defaultPermissionNames($roleNames)
                : $request->input('permissions', []);
            $checkedNames = collect(PermissionAssigner::syncSelection($user, $roleNames, $permissionNames));

            // Catat ke Log
            AuditLogger::update(
                module:  'user_management',
                desc:    "Update info & permissions user: {$user->name}",
                subject: $user,
                oldData: $oldData,
                newData: [
                    'name'        => $validated['name'],
                    'email'       => $validated['email'],
                    'roles'       => $roleNames, // Catat log dengan nama role agar mudah dibaca
                    'permissions' => $checkedNames->toArray(),
                ],
            );

            $this->bustUserCache();
            DB::commit();

            return back()->with('success', "Info dan permission user \"{$user->name}\" berhasil diperbarui.");

        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal update user: ' . $e->getMessage());
        }
    }

    public function forceLogout(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Tidak dapat force logout akun sendiri.');
        }

        $user->forceLogout();

        AuditLogger::update(
            module:  'user_management',
            desc:    "Force logout user: {$user->name} ({$user->email})",
            subject: $user,
            oldData: [],
            newData: ['action' => 'force_logout'],
        );

        return back()->with('success', "User \"{$user->name}\" berhasil di-logout paksa.");
    }

    public function suspend(Request $request, User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Tidak dapat suspend akun sendiri.');
        }
    
        if ($user->hasRole('superadmin')) {
            return back()->with('error', 'Tidak dapat suspend akun superadmin.');
        }
    
        $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
    
        $user->suspend($request->reason ?? '');
    
        $user->clearUserCache();
    
        AuditLogger::update(
            module:  'user_management',
            desc:    "Suspend user: {$user->name} ({$user->email})",
            subject: $user,
            oldData: ['suspended' => false],
            newData: ['suspended' => true, 'reason' => $request->reason],
        );
    
        $this->bustUserCache();
    
        return back()->with('success', "User \"{$user->name}\" berhasil disuspend.");
    }

    public function unsuspend(User $user)
    {
        $user->unsuspend();
    
        $user->clearUserCache();
    
        AuditLogger::update(
            module:  'user_management',
            desc:    "Unsuspend user: {$user->name} ({$user->email})",
            subject: $user,
            oldData: ['suspended' => true],
            newData: ['suspended' => false],
        );

        $this->bustUserCache();
    
        return back()->with('success', "User \"{$user->name}\" berhasil di-unsuspend.");
    }

    public function usersByCategory(Request $request, $category)
    {
        $categories = [
            'Admins'    => ['superadmin', 'admin', 'admin_banksoal', 'admin_capstone', 'admin_eoffice', 'admin_praktikum', 'admin_kemahasiswaan'],
            'Unassigned' => [],
            'Dosen'     => ['dosen'],
            'GPM'       => ['gpm'], 
            'Mahasiswa' => ['mahasiswa'],
        ];

        if (!isset($categories[$category])) {
            abort(404);
        }

        $search  = $request->input('search');
        $role    = $request->input('role', 'all'); // tambah ini
        $perPage = in_array((int) $request->input('per_page', 10), [10, 25, 50, 100])
            ? (int) $request->input('per_page', 10)
            : 10;

        // --- LOGIKA QUERY ---
        $query = User::query();

        if ($category === 'Unassigned') {
            // Cari user yang tidak punya role ATAU tidak punya permission sama sekali
            $query->where(function($q) {
                $q->doesntHave('roles')
                  ->orWhere(function($sq) {
                      $sq->doesntHave('permissions')
                        ->whereDoesntHave('roles.permissions');
                  });
            });
        } else {
            // Cari user berdasarkan role yang didefinisikan di atas
            $slugs = $categories[$category];
            $query->whereHas('roles', fn($q) => $q->whereIn('name', $slugs));
        }

        if ($category === 'Admins' && $role !== 'all') {
            $query->whereHas('roles', fn($q) => $q->where('name', $role));
        }

        // Tambahkan filter search jika ada
        $users = $query
            ->when($search, function($q) use ($search) {
                $q->where(function($inner) use ($search) {
                    $inner->where('name', 'ILIKE', "%{$search}%")
                        ->orWhere('email', 'ILIKE', "%{$search}%");
                });
            })
            ->with(['roles.permissions', 'permissions'])
            ->select('id', 'name', 'email', 'avatar_url', 'suspended_at')
            ->orderByRaw("
                CASE WHEN EXISTS (
                    SELECT 1 FROM model_has_roles mhr
                    JOIN roles r ON r.id = mhr.role_id
                    WHERE mhr.model_id = users.id AND mhr.model_type = 'App\\\\Models\\\\User' AND r.name = 'superadmin'
                ) THEN 0 ELSE 1 END ASC
            ")
            ->orderBy('name')
            ->paginate($perPage);

        // Data pendukung untuk UI Permission (agar card bisa di-edit langsung)
        $roles       = \App\Models\Role::with('permissions')->get();
        $permissions = \App\Models\Permission::all()->groupBy('module');

        return view('superadmin.permission.category', compact('users', 'category', 'roles', 'permissions'));
    }
    
    // ── Users — Bulk Import ─────────────────────────────────────────────────
    public function downloadImportTemplate()
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data User');
        $sheet->fromArray([
            ['NIM/NIP', 'Nama', 'Email'],
            ['23060122140001', 'Budi Santoso', 'budi.santoso@students.undip.ac.id'],
            ['NIP-198501012010011001', 'Dr. Siti Rahayu', 'siti.rahayu@lecturer.undip.ac.id'],
        ]);
        $sheet->getStyle('A1:C1')->getFont()->setBold(true);
        $sheet->getColumnDimension('A')->setWidth(28);
        $sheet->getColumnDimension('B')->setWidth(30);
        $sheet->getColumnDimension('C')->setWidth(42);
        $sheet->getStyle('A2:A1000')->getNumberFormat()->setFormatCode('@');
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:C3');

        return response()->streamDownload(function () use ($spreadsheet) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, 'template_bulk_import_user.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    public function previewBulkImport(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:xlsx|max:10240']);
        $file = $request->file('file');
        $excelReader = app(\App\Services\BulkUserImportExcel::class);

        try {
            $parsed = $excelReader->readFile($file->getRealPath());
        } catch (\Throwable $e) {
            return response()->json(['status' => 'error', 'message' => 'File Excel tidak dapat dibaca. Pastikan file berformat .xlsx yang valid.'], 422);
        }

        $header = $excelReader->normalizeHeader($parsed['header']);
        $emailCol = $excelReader->index($header, ['email']);
        $nameCol = $excelReader->index($header, ['name', 'nama']);
        $identityCol = $excelReader->index($header, ['nim/nip', 'nimnip', 'nomorinduk', 'nim', 'nip']);
        if ($emailCol === false || $nameCol === false || $identityCol === false) {
            return response()->json(['status' => 'error', 'message' => 'File Excel harus memiliki kolom NIM/NIP, Nama, dan Email.'], 422);
        }

        $previewRows = [];
        foreach ($parsed['rows'] as $rowIndex => $row) {
            $mapped = $excelReader->mapRow($header, $row);
            $email = strtolower(trim($mapped[1]));
            $role = $excelReader->emailRole($email);
            if ($email !== '' && ! $role) {
                return response()->json(['status' => 'error', 'message' => "Role otomatis tidak dapat ditentukan dari email {$email}. Gunakan domain students.undip.ac.id atau lecturer.undip.ac.id."], 422);
            }
            $previewRows[] = [
                'index' => $rowIndex,
                'identity' => $mapped[4],
                'name' => $mapped[0],
                'email' => $email,
                'role' => $role,
            ];
        }

        if ($previewRows === []) {
            return response()->json(['status' => 'error', 'message' => 'Tidak ada data user dalam file Excel.'], 422);
        }

        return response()->json([
            'status' => 'success',
            'rows' => $previewRows,
            'hash' => hash_file('sha256', $file->getRealPath()),
        ]);
    }

    public function bulkImport(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx|max:10240',
            'preview_confirmed' => ['required', 'in:1'],
            'preview_file_hash' => ['required', 'regex:/\A[a-f0-9]{64}\z/'],
            'sso_access' => ['required', 'array', 'min:1'],
        ]);

        $ssoAccessByRow = [];
        foreach ((array) $request->input('sso_access', []) as $rowIndex => $enabled) {
            if (! ctype_digit((string) $rowIndex) || ! in_array((string) $enabled, ['0', '1'], true)) {
                return response()->json(['status' => 'error', 'message' => 'Pilihan akses SSO pada preview tidak valid.'], 422);
            }
            $ssoAccessByRow[(int) $rowIndex] = (string) $enabled === '1';
        }

        $file = $request->file('file');
        if (! hash_equals($request->string('preview_file_hash')->toString(), hash_file('sha256', $file->getRealPath()))) {
            return response()->json(['status' => 'error', 'message' => 'File berubah setelah preview. Silakan pratinjau ulang.'], 422);
        }

        // ==========================================
        // ✅ 1. CEK SIDIK JARI FILE (HASHING)
        // ==========================================
        $fileHash = md5_file($file->getRealPath());

        $existingImport = \App\Models\ImportStatus::where('file_hash', $fileHash)
                            ->where('status', 'completed')
                            ->whereNotNull('path')
                            ->latest()
                            ->first();

        // ==========================================
        // Validate Excel structure
        // ==========================================
        $excelReader = app(\App\Services\BulkUserImportExcel::class);
        try {
            $parsed = $excelReader->readFile($file->getRealPath());
        } catch (\Throwable $e) {
            return response()->json(['status' => 'error', 'message' => 'File Excel tidak dapat dibaca. Pastikan file berformat .xlsx yang valid.'], 422);
        }

        $header = $excelReader->normalizeHeader($parsed['header']);
        $emailCol = $excelReader->index($header, ['email']);
        $nameCol = $excelReader->index($header, ['name', 'nama']);
        $identityCol = $excelReader->index($header, ['nim/nip', 'nimnip', 'nomorinduk', 'nim', 'nip']);

        if ($emailCol === false || $nameCol === false || $identityCol === false) {
            return response()->json([
                'status'  => 'error',
                'message' => 'File Excel harus memiliki kolom NIM/NIP, Nama, dan Email.',
            ], 422);
        }

        // ==========================================
        // Collect imported emails and external IDs
        // ==========================================
        $csvEmails     = [];
        $csvExternalIds = [];
        $totalRows     = 0;
        $validRowFound = false;
        $unsupportedRoleEmails = [];
        $dataRowIndex = 0;

        foreach ($parsed['rows'] as $row) {
            $rowIndex = $dataRowIndex++;
            $totalRows++;
            $mapped = $excelReader->mapRow($header, $row);
            $email = $mapped[1] !== '' ? $mapped[1] : null;

            if ($email && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $validRowFound    = true;
                $csvEmails[]      = strtolower($email);
                if (! $excelReader->emailRole($email)) {
                    $unsupportedRoleEmails[] = $email;
                }
                foreach ([$mapped[4], $mapped[5]] as $externalId) {
                    if ($externalId !== '') {
                        $csvExternalIds[] = $externalId;
                    }
                }
            }
        }
        $expectedRowIndexes = $dataRowIndex > 0 ? range(0, $dataRowIndex - 1) : [];
        $submittedRowIndexes = array_keys($ssoAccessByRow);
        sort($submittedRowIndexes);
        if ($submittedRowIndexes !== $expectedRowIndexes) {
            return response()->json(['status' => 'error', 'message' => 'Pilihan akses SSO tidak cocok dengan data preview. Silakan pratinjau ulang.'], 422);
        }

        if (!$validRowFound) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Tidak ada data valid dalam file.'
            ], 422);
        }

        if ($unsupportedRoleEmails !== []) {
            return response()->json([
                'status' => 'error',
                'message' => 'Role otomatis hanya tersedia untuk email @students.undip.ac.id dan @lecturer.undip.ac.id. Periksa: '.implode(', ', array_slice(array_unique($unsupportedRoleEmails), 0, 5)),
            ], 422);
        }

        // ==========================================
        // ✅ 4. CEK DUPLIKASI EMAIL DI DATABASE
        // ==========================================
        $duplicateUsers = \App\Models\User::whereIn(
                DB::raw('LOWER(email)'), $csvEmails
            )
            ->select('id', 'name', 'email', 'avatar_url', 'created_at')
            ->with('roles:id,name')
            ->get();

        // Cek juga external_id jika ada
        $duplicateExternalIds = collect();
        if (!empty($csvExternalIds)) {
            $duplicateExternalIds = \App\Models\User::whereIn('external_id', $csvExternalIds)
                ->select('id', 'name', 'email', 'avatar_url', 'created_at')
                ->with('roles:id,name')
                ->get();
        }

        // Merge dan deduplicate by id
        $allDuplicates = $duplicateUsers
            ->merge($duplicateExternalIds)
            ->unique('id')
            ->values();

        if ($allDuplicates->isNotEmpty()) {
            return response()->json([
                'status'     => 'duplicate',
                'message'    => $allDuplicates->count() . ' data dalam file sudah terdaftar di sistem.',
                'duplicates' => $allDuplicates->map(fn($u) => [
                    'id'         => $u->id,
                    'name'       => $u->name,
                    'email'      => $u->email,
                    'avatar_url' => $u->avatar_url,
                    'roles'      => $u->roles->pluck('name')->toArray(),
                    'created_at' => $u->created_at->format('d M Y'),
                ]),
            ], 422);
        }

        // ==========================================
        // ✅ 5. LOGIKA DEDUPLIKASI BUCKET
        // ==========================================
        $storage = new \App\Services\SupabaseStorage();

        if ($existingImport) {
            $testUrl = $storage->signedUrl($existingImport->path, 60, 'data_user');
            if ($testUrl) {
                $path    = $existingImport->path;
                $message = 'File identik ditemukan. Menggunakan aset yang sudah ada.';
            } else {
                // Path lama tidak valid, upload ulang ke csv_imports
                $path    = $storage->upload($file, 'csv_imports', 'data_user');
                $message = 'File baru berhasil diunggah.';
            }
        } else {
            $path    = $storage->upload($file, 'csv_imports', 'data_user');
            $message = 'File baru berhasil diunggah.';
        }

        if (!$path) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Gagal memproses file ke storage'
            ], 500);
        }

        // ==========================================
        // ✅ 6. SIMPAN STATUS & DISPATCH
        // ==========================================
        $import = \App\Models\ImportStatus::create([
            'user_id'        => auth()->id(),
            'filename'       => $file->getClientOriginalName(),
            'file_hash'      => $fileHash,
            'path'           => $path,
            'total_rows'     => $totalRows,
            'processed_rows' => 0,
            'status'         => 'pending',
            'kind'           => 'bulk_user',
            'result_summary' => ['sso_access_by_row' => $ssoAccessByRow],
        ]);

        \App\Jobs\ProcessBulkImport::dispatch(
            $path,
            'data_user',
            $import->id,
        )->delay(now()->addSeconds(2));

        return response()->json([
            'status'    => 'success',
            'message'   => $message,
            'import_id' => $import->id
        ]);
    }

    // ── Users — Import Status ─────────────────────────────────────────────────
    public function getImportStatus($id)
    {
        try {
            $import = \App\Models\ImportStatus::find($id);
            
            if (!$import) {
                // Jika import status tidak ditemukan, hapus session
                session()->forget('import_id');
                return response()->json([
                    'status' => 'not_found',
                    'message' => 'Import record not found'
                ], 404);
            }
            
            // Jika status sudah completed atau failed dan sudah lama, hapus dari session
            if (in_array($import->status, ['completed', 'failed'])) {
                $createdAt = $import->created_at;
                $hoursSince = $createdAt ? now()->diffInHours($createdAt) : 0;
                
                // Hapus dari session jika sudah lebih dari 1 jam
                if ($hoursSince > 1) {
                    session()->forget('import_id');
                }
            }
            
            return response()->json([
                'id' => $import->id,
                'status' => $import->status,
                'processed' => $import->processed_rows,
                'total' => $import->total_rows,
                'filename' => $import->filename,
                'error_message' => $import->error_message,
                'percentage' => $import->percentage,
                'kind' => $import->kind,
                'summary' => $import->kind === 'sso_access' ? $import->result_summary : null,
                'row_errors' => $import->kind === 'sso_access'
                    ? $import->rows()->whereIn('status', ['failed', 'skipped'])->orderBy('row_number')->limit(200)
                        ->get(['row_number', 'email', 'status', 'message'])
                    : []
            ]);
            
        } catch (\Exception $e) {
            \Log::error("Error getting import status", [
                'id' => $id,
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to get import status'
            ], 500);
        }
    }

    // ─ Users — Cancel Import ─────────────────────────────────────────────────
    public function cancelImport($id)
    {
        $status = \App\Models\ImportStatus::findOrFail($id);
        
        // Update status di DB agar Job berhenti di baris berikutnya
        $status->update(['status' => 'failed']); 

        return response()->json(['message' => 'Proses dibatalkan']);
    }

    // ── Modules ────────────────────────────────────────────────────────────────
    public function modules()
    {
        // Ambil data dari database sekarang, bukan hardcode array lagi
        $modules = \App\Models\SystemModule::all();
        return view('superadmin.modules.index', compact('modules'));
    }

    public function toggleModule(Request $request, $slug)
    {
        $module = \App\Models\SystemModule::where('slug', $slug)->firstOrFail();

        DB::table('system_modules')
            ->where('slug', $slug)
            ->update([
                'is_active'  => DB::raw('NOT is_active'),
                'updated_at' => now(),
            ]);

        Cache::forget("module_active_{$slug}");
        Cache::forget("module_data_{$slug}");
        Cache::forget('sa:modules_stats');

        $module->refresh();

        return back()->with('success', "Status modul {$module->name} berhasil diubah!");
    }
    
    // ── Permissions ────────────────────────────────────────────────────────────

    public function permissions(Request $request)
    {
        $search = $request->input('search');

        $query = User::with(['roles.permissions', 'permissions']) 
            ->whereNull('deleted_at');

        // Tambahkan Logika Search agar filter berfungsi
        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('name', 'ILIKE', "%{$search}%") // Gunakan ILIKE untuk PostgreSQL atau LIKE untuk MySQL
                ->orWhere('email', 'ILIKE', "%{$search}%");
            });
        }

        // Ambil data (Gunakan get() karena dashboard utama menampilkan kategori, 
        // tapi filter pencarian akan membatasi user yang muncul di dalam kategori tersebut)
        $users = $query->orderBy('name')->get();

        $permissions = \App\Models\Permission::all()->groupBy('module');
        $roles = Role::with('permissions')->get();

        return view('superadmin.permission.permissions', compact('users', 'permissions', 'roles'));
    }

    public function permissionsIndex(Request $request)
    {
        // Reuse query sama seperti permissions() tapi untuk index table
        $roles = \App\Models\Role::withCount('users')->with('permissions')->orderBy('name')->get();
        $dbModules = \App\Models\SystemModule::all();

        return view('superadmin.permission.index', compact('roles', 'dbModules'));
    }

    public function permissionsShow(Request $request, string $role)
    {
        // Reuse query persis seperti permissions()
        $search = $request->input('search');

        $users = User::with(['roles.permissions', 'permissions'])
            ->whereNull('deleted_at')
            ->when($search, fn($q) => $q->where(function($q) use ($search) {
                $q->where('name', 'ILIKE', "%{$search}%")
                ->orWhere('email', 'ILIKE', "%{$search}%");
            }))
            ->orderBy('name')
            ->get();

        $permissions = \App\Models\Permission::all()->groupBy('module');
        $roles       = Role::with('permissions')->get();

        return view('superadmin.permission.permissions', compact('users', 'permissions', 'roles'));
    }

    public function repairAllPermissions(Request $request)
    {
        $dryRun = $request->input('dry_run', false);
        
        if ($dryRun) {
            // Dry run - only check, don't repair
            $needsRepair = [];
            User::chunk(100, function ($users) use (&$needsRepair) {
                foreach ($users as $user) {
                    $verification = PermissionAssigner::verifyPermissions($user);
                    if (!$verification['has_correct_permissions']) {
                        $needsRepair[] = [
                            'user'    => $user->email,
                            'missing' => $verification['missing'],
                            'excess'  => $verification['excess'],
                        ];
                    }
                }
            });
            
            return response()->json([
                'message' => 'Dry run completed',
                'users_needing_repair' => $needsRepair,
                'total' => count($needsRepair)
            ]);
        }
        
        // Actually repair
        $repaired = 0;
        User::chunk(100, function ($users) use (&$repaired) {
            foreach ($users as $user) {
                PermissionAssigner::repairPermissions($user);
                $repaired++;
            }
        });

        return response()->json([
            'message' => "Repaired permissions for {$repaired} users"
        ]);
        
    }

    // ── Storage Test — Upload ──────────────────────────────────────────────────
 
    public function testUpload(Request $request)
    {
        $request->validate([
            'file' => [
                'required',
                'file',
                'max:10240', // max 10MB
                'mimes:jpeg,jpg,png,webp,pdf,doc,docx',
            ],
        ]);
 
        $storage = new \App\Services\SupabaseStorage();
        $path    = $storage->upload($request->file('file'), 'test-uploads');
 
        if (!$path) {
            return back()->with('upload_error', 'Upload ke Supabase gagal. Cek service role key dan nama bucket.');
        }
 
        $publicUrl = $storage->publicUrl($path);
 
        return back()->with([
            'upload_success' => true,
            'upload_path'    => $path,
            'upload_url'     => $publicUrl,
            'upload_name'    => $request->file('file')->getClientOriginalName(),
            'upload_size'    => $request->file('file')->getSize(),
        ]);
    }
 
    // ── Storage Test — Delete ──────────────────────────────────────────────────
 
    public function testDelete(Request $request)
    {
        $request->validate([
            'path' => ['required', 'string'],
        ]);
 
        $storage = new \App\Services\SupabaseStorage();
        $deleted = $storage->delete($request->input('path'));
 
        if (!$deleted) {
            return back()->with('upload_error', 'Gagal menghapus file dari Supabase.');
        }
 
        return back()->with('delete_success', 'File berhasil dihapus dari Supabase Storage.');
    }

    // ── Audit Logs ─────────────────────────────────────────────────────────────

    public function auditLogs(Request $request)
    {
        // Kolom yang boleh di-sort (whitelist untuk keamanan)
        $allowedSortBy  = ['created_at', 'module', 'action'];
        $allowedSortDir = ['asc', 'desc'];
    
        $sortBy  = in_array($request->sort_by, $allowedSortBy)  ? $request->sort_by  : 'created_at';
        $sortDir = in_array($request->sort_dir, $allowedSortDir) ? $request->sort_dir : 'desc';
        $perPage = in_array((int) $request->per_page, [5, 10, 25, 50]) ? (int) $request->per_page : 10;
    
        $query = \App\Models\AuditLog::with('user')
            ->when($request->module,   fn($q) => $q->where('module', $request->module))
            ->when($request->action,   fn($q) => $q->where('action', $request->action))
            ->when($request->user_id,  fn($q) => $q->where('user_id', $request->user_id))
            ->when($request->date_from,fn($q) => $q->whereDate('created_at', '>=', $request->date_from))
            ->when($request->date_to,  fn($q) => $q->whereDate('created_at', '<=', $request->date_to))
            ->when($request->search,   fn($q) => $q->where('description', 'like', '%' . $request->search . '%'))
            ->orderBy($sortBy, $sortDir);
    
        $logs = $query->paginate($perPage)->withQueryString();
    
        // Data untuk filter dropdowns
        $modules = \App\Models\AuditLog::distinct()->pluck('module')->filter()->sort()->values();
        $actions = \App\Models\AuditLog::distinct()->pluck('action')->filter()->sort()->values();
        $users   = \App\Models\User::select('id', 'name')->orderBy('name')->get();
    
        return view('superadmin.audit-logs.audit-logs', compact(
            'logs', 'modules', 'actions', 'users'
        ));
    }

    public function bulkForceLogout(Request $request)
    {
        $ids = array_filter((array) $request->input('ids', []), 'is_numeric');
    
        if (empty($ids)) {
            return back()->with('error', 'Tidak ada user yang dipilih.');
        }
    
        $ids = array_diff($ids, [auth()->id()]);
    
        $users = \App\Models\User::whereIn('id', $ids)
            ->online()
            ->get();
    
        if ($users->isEmpty()) {
            return back()->with('error', 'Tidak ada user online yang valid untuk di-logout.');
        }
    
        foreach ($users as $user) {
            $user->forceLogout();       // sudah include clearUserCache() di dalamnya
        }
    
        AuditLogger::update(
            module:  'user_management',
            desc:    "Bulk force logout: {$users->count()} user",
            subject: auth()->user(),
            oldData: [],
            newData: ['action' => 'bulk_force_logout', 'count' => $users->count()],
        );
    
        $this->bustUserCache();
    
        return back()->with('success', "{$users->count()} user berhasil di-logout paksa.");
    }
    
    public function bulkUnsuspend(Request $request)
    {
        $ids = array_filter((array) $request->input('ids', []), 'is_numeric');
    
        if (empty($ids)) {
            return back()->with('error', 'Tidak ada user yang dipilih.');
        }
    
        $users = \App\Models\User::whereIn('id', $ids)
            ->whereNotNull('suspended_at')
            ->get();
    
        if ($users->isEmpty()) {
            return back()->with('error', 'Tidak ada user tersuspend yang valid.');
        }
    
        foreach ($users as $user) {
            $user->unsuspend();
            $user->clearUserCache();
        }
    
        AuditLogger::update(
            module:  'user_management',
            desc:    "Bulk unsuspend: {$users->count()} user",
            subject: auth()->user(),
            oldData: [],
            newData: ['action' => 'bulk_unsuspend', 'count' => $users->count()],
        );
    
        $this->bustUserCache();
    
        return back()->with('success', "{$users->count()} user berhasil di-unsuspend.");
    }

    public function bulkDeleteAuditLogs(Request $request)
    {
        $ids = $request->input('ids', []);
        $timeOption = $request->input('time_option', '');
        $deleteType = $request->input('delete_type', 'selected'); // 'selected', '6hours', '12hours', '24hours'
        
        try {
            DB::beginTransaction();
            
            $query = AuditLog::query();
            
            // Filter berdasarkan jenis hapus
            if ($deleteType === 'selected' && !empty($ids)) {
                $query->whereIn('id', $ids);
                $count = count($ids);
                $description = "Menghapus {$count} log terpilih";
            } 
            elseif ($deleteType === '6hours') {
                $query->where('created_at', '<', now()->subHours(6));
                $count = $query->count();
                $description = "Menghapus log lebih dari 6 jam yang lalu ({$count} log)";
            }
            elseif ($deleteType === '12hours') {
                $query->where('created_at', '<', now()->subHours(12));
                $count = $query->count();
                $description = "Menghapus log lebih dari 12 jam yang lalu ({$count} log)";
            }
            elseif ($deleteType === '24hours') {
                $query->where('created_at', '<', now()->subHours(24));
                $count = $query->count();
                $description = "Menghapus log lebih dari 24 jam yang lalu ({$count} log)";
            }
            else {
                return back()->with('error', 'Tidak ada log yang dipilih untuk dihapus.');
            }
            
            if ($count === 0) {
                return back()->with('error', 'Tidak ada log yang memenuhi kriteria untuk dihapus.');
            }
            
            // Hapus log
            $deleted = $query->delete();
            
            // Audit log untuk aksi bulk delete
            AuditLogger::delete(
                module: 'user_management',
                desc: $description,
                subject: null,
                oldData: [
                    'delete_type' => $deleteType,
                    'ids' => $ids,
                    'count' => $deleted
                ]
            );
            
            DB::commit();
            
            return back()->with('success', "Berhasil menghapus {$deleted} log aktivitas.");
            
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal menghapus log: ' . $e->getMessage());
        }
    }
}
