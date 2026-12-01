<?php

namespace App\Console\Commands;

use App\Exports\SimpleSheet;
use App\Services\SystemHealthService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Production smoke test — run after every deployment:
 *   php artisan oms:smoke-test --url=https://oms.sdcreativetech.com
 * Fails (exit 1) if any critical check fails.
 */
class SmokeTest extends Command
{
    protected $signature = 'oms:smoke-test {--url= : Public base URL to test over HTTP (default APP_URL)}';

    protected $description = 'Verify a deployment: health checks, PDF/Excel generation and live HTTP endpoints';

    private array $results = [];

    public function handle(SystemHealthService $health): int
    {
        foreach ($health->checks() as $c) {
            // Backups / restore tests may legitimately be missing right after the first deploy.
            $critical = ! in_array($c['check'], ['Latest backup', 'Last restore test', 'Errors (last 24 h)', 'Failed jobs'], true)
                && ($c['check'] !== 'Production settings' || app()->isProduction());
            $this->record($c['check'], $c['ok'] || ! $critical, $c['detail'], ! $c['ok']);
        }

        $this->probe('PDF rendering', fn () => str_starts_with(Pdf::loadHTML('<p>OMS ✓ ₹</p>')->output(), '%PDF'));
        $this->probe('Excel generation', fn () => strlen(Excel::raw(new class implements Export, WithMultipleSheets
        {
            public function sheets(): array
            {
                return [new SimpleSheet('Check', ['a'], [[1]])];
            }
        }, \Maatwebsite\Excel\Excel::XLSX)) > 1000);

        $base = rtrim((string) ($this->option('url') ?: config('app.url')), '/');
        $http = fn () => Http::timeout(15)->withOptions(['allow_redirects' => false])->acceptJson();

        $this->probe("GET {$base}/up", fn () => $http()->get("{$base}/up")->ok());
        $this->probe('Super Admin login page', fn () => $http()->get("{$base}/admin/login")->ok());
        $this->probe('Business login page', fn () => $http()->get("{$base}/business/login")->ok());
        $this->probe('API app/version', fn () => $http()->get("{$base}/api/v1/app/version")->json('success') === true);
        $this->probe('API rejects bad login', fn () => $http()->post("{$base}/api/v1/auth/login", [
            'business_code' => 'SMOKE-TEST', 'login' => 'nobody', 'password' => 'x', 'device_name' => 'smoke',
        ])->json('error_code') === 'INVALID_CREDENTIALS');
        $this->probe('API requires a token', fn () => $http()->get("{$base}/api/v1/products")->status() === 401);
        $this->probe('Security headers', function () use ($http, $base) {
            $r = $http()->get("{$base}/business/login");

            return $r->header('X-Content-Type-Options') === 'nosniff' && $r->header('X-Frame-Options') === 'SAMEORIGIN'
                && (! str_starts_with($base, 'https://') || str_contains((string) $r->header('Strict-Transport-Security'), 'max-age'));
        });
        if (str_starts_with($base, 'https://')) {
            $this->probe('HTTP redirects to HTTPS', fn () => in_array($http()->get('http://'.substr($base, 8).'/up')->status(), [301, 302, 308], true));
        }

        $this->table(['Check', 'Result', 'Detail'], array_map(fn ($r) => [$r[0], $r[1] ? ($r[3] ? '<comment>WARN</comment>' : '<info>PASS</info>') : '<error>FAIL</error>', $r[2]], $this->results));

        $failed = collect($this->results)->where(1, false)->count();
        $failed === 0 ? $this->info('Smoke test passed.') : $this->error("{$failed} check(s) failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function probe(string $name, callable $check): void
    {
        try {
            $ok = (bool) $check();
            $this->record($name, $ok, $ok ? 'OK' : 'Unexpected response');
        } catch (Throwable $e) {
            $this->record($name, false, mb_substr($e->getMessage(), 0, 150));
        }
    }

    private function record(string $name, bool $ok, string $detail, bool $warn = false): void
    {
        $this->results[] = [$name, $ok, $detail, $warn && $ok];
    }
}
