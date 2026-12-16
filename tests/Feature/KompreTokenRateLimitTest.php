<?php

namespace Tests\Feature;

use App\Http\Middleware\ApplyPageMetadata;
use App\Http\Middleware\CheckModuleActive;
use App\Http\Middleware\CheckSessionVersion;
use App\Http\Middleware\CheckSuspended;
use App\Http\Middleware\EnsureMicrosoftSsoSession;
use App\Http\Middleware\PreventBackHistory;
use App\Http\Middleware\RedirectBasedOnRole;
use App\Http\Middleware\RequireInitialPasswordChange;
use App\Http\Middleware\UpdateUserOnlineStatus;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Middleware\RoleMiddleware;
use Tests\TestCase;

class KompreTokenRateLimitTest extends TestCase
{
    private const THROTTLE_MIDDLEWARE = 'throttle:cbt-token-validation';

    private const THROTTLE_MESSAGE = 'Terlalu banyak percobaan. Silakan tunggu 1 menit sebelum mencoba lagi.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->runMigration('database/migrations/2026_02_15_111353_create_users_table.php');
        $this->runMigration('database/migrations/2026_02_18_104631_add_auth_columns_to_users_table.php');
        $this->runMigration('database/migrations/2026_02_20_085615_add_password_to_users_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_03_27_092214_create_bs_periode_ujians_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_03_27_092217_create_bs_jadwal_ujians_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_04_23_231013_add_status_and_token_to_bs_jadwal_ujians_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_03_27_092220_create_bs_pendaftar_ujians_table.php');

        // Biarkan throttle, auth, session, dan middleware inti tetap berjalan.
        $this->withoutMiddleware([
            RoleMiddleware::class,
            CheckModuleActive::class,
            EnsureMicrosoftSsoSession::class,
            UpdateUserOnlineStatus::class,
            CheckSuspended::class,
            CheckSessionVersion::class,
            RequireInitialPasswordChange::class,
            PreventBackHistory::class,
            RedirectBasedOnRole::class,
            ApplyPageMetadata::class,
        ]);

        Cache::flush();
    }

    protected function tearDown(): void
    {
        Cache::flush();

        parent::tearDown();
    }

    public function test_kedua_endpoint_token_memakai_rate_limiter_yang_sama(): void
    {
        foreach ([
            'komprehensif.mahasiswa.engine.check-token',
            'komprehensif.mahasiswa.engine.validate',
        ] as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, "Route {$routeName} tidak ditemukan.");
            $this->assertContains(
                self::THROTTLE_MIDDLEWARE,
                $route->gatherMiddleware(),
                "Route {$routeName} harus memakai rate limiter token."
            );
        }
    }

    public function test_check_token_dibatasi_setelah_lima_percobaan_per_menit(): void
    {
        $user = User::factory()->create();
        $url = route('komprehensif.mahasiswa.engine.check-token');

        $this->actingAs($user);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson($url, ['token' => 'WRONG'.$i])
                ->assertOk()
                ->assertJson(['valid' => false]);
        }

        $response = $this->postJson($url, ['token' => 'WRONG5']);

        $response->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('valid', false)
            ->assertJsonPath('message', self::THROTTLE_MESSAGE)
            ->assertJsonStructure(['valid', 'message', 'retry_after']);

        $this->assertGreaterThan(0, $response->json('retry_after'));
        $this->assertLessThanOrEqual(60, $response->json('retry_after'));
    }

    public function test_request_json_tanpa_header_accept_json_tetap_mendapat_429_json(): void
    {
        $user = User::factory()->create();
        $url = route('komprehensif.mahasiswa.engine.check-token');

        $this->actingAs($user);

        for ($i = 0; $i < 5; $i++) {
            $this->postJsonLikeBrowser($url, 'WRONG'.$i)
                ->assertOk()
                ->assertJson(['valid' => false]);
        }

        $response = $this->postJsonLikeBrowser($url, 'WRONG5');

        $response->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('valid', false)
            ->assertJsonPath('message', self::THROTTLE_MESSAGE)
            ->assertJsonStructure(['valid', 'message', 'retry_after']);

        $this->assertGreaterThan(0, $response->json('retry_after'));
    }

    public function test_kuota_dipakai_bersama_antara_check_token_dan_validate_token(): void
    {
        $user = User::factory()->create();
        $checkUrl = route('komprehensif.mahasiswa.engine.check-token');
        $validateUrl = route('komprehensif.mahasiswa.engine.validate');
        $dashboardUrl = route('komprehensif.mahasiswa.dashboard');

        $this->actingAs($user);

        for ($i = 0; $i < 3; $i++) {
            $this->postJson($checkUrl, ['token' => 'WRONG'.$i])
                ->assertOk()
                ->assertJson(['valid' => false]);
        }

        for ($i = 3; $i < 5; $i++) {
            $this->from($dashboardUrl)
                ->post($validateUrl, ['token' => 'WRONG'.$i])
                ->assertRedirect($dashboardUrl)
                ->assertSessionHas('error');
        }

        $this->postJson($checkUrl, ['token' => 'WRONG5'])
            ->assertStatus(429)
            ->assertJsonPath('valid', false);

        $this->from($dashboardUrl)
            ->post($validateUrl, ['token' => 'WRONG6'])
            ->assertRedirect($dashboardUrl)
            ->assertSessionHasErrors(['token' => self::THROTTLE_MESSAGE]);
    }

    public function test_rate_limit_terpisah_untuk_setiap_user(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $url = route('komprehensif.mahasiswa.engine.check-token');

        $this->actingAs($userA);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson($url, ['token' => 'WRONG'.$i])->assertOk();
        }

        $this->postJson($url, ['token' => 'WRONG5'])->assertStatus(429);

        $this->actingAs($userB);

        $this->postJson($url, ['token' => 'WRONG5'])
            ->assertOk()
            ->assertJson(['valid' => false]);
    }

    private function postJsonLikeBrowser(string $url, string $token): TestResponse
    {
        return $this->call(
            'POST',
            $url,
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => '*/*',
            ],
            json_encode(['token' => $token])
        );
    }

    private function runMigration(string $relativePath): void
    {
        $migration = require base_path($relativePath);
        $migration->up();
    }
}
