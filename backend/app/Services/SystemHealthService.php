<?php

namespace App\Services;

use App\Models\PlatformSetting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Self-hosted monitoring (no external service needed): checks the things that
 * silently break a production OMS. Used by the System health page and by the
 * `oms:smoke-test` command after each deployment.
 */
class SystemHealthService
{
    /**
     * @return array<int, array{check: string, ok: bool, warn?: bool, detail: string}>
     */
    public function checks(): array
    {
        return [
            $this->check('Database', function () {
                DB::select('SELECT 1');
                $pending = count(array_diff(
                    collect(File::files(database_path('migrations')))->map(fn ($f) => $f->getFilenameWithoutExtension())->all(),
                    DB::table('migrations')->pluck('migration')->all(),
                ));

                return [$pending === 0, $pending === 0 ? 'Connected, all migrations applied' : "{$pending} migration(s) pending — run php artisan migrate --force"];
            }),
            $this->check('Scheduler (cron)', function () {
                $beat = Cache::get('oms:scheduler_heartbeat');
                if (! $beat) {
                    return [false, 'No heartbeat yet — is the cron entry installed?'];
                }
                $age = CarbonImmutable::parse($beat)->diffInMinutes(now());

                return [$age <= 5, 'Last run '.CarbonImmutable::parse($beat)->diffForHumans()];
            }),
            $this->check('Latest backup', function () {
                $disk = Storage::disk(config('backup.backup.destination.disks')[0] ?? 'backups');
                $latest = collect($disk->allFiles())->filter(fn ($f) => str_ends_with($f, '.zip'))->map(fn ($f) => $disk->lastModified($f))->max();
                if (! $latest) {
                    return [false, 'No backup found'];
                }
                $hours = (int) round((time() - $latest) / 3600);

                return [$hours <= 26, 'Created '.CarbonImmutable::createFromTimestamp($latest)->diffForHumans()];
            }),
            $this->check('Last restore test', function () {
                $result = json_decode((string) PlatformSetting::get('last_restore_check', ''), true);
                if (! $result) {
                    return [false, 'Never run — php artisan oms:backup-verify-restore', true];
                }

                return [(bool) $result['ok'], $result['message'].' ('.CarbonImmutable::parse($result['at'])->diffForHumans().')'];
            }),
            $this->check('Storage writable', function () {
                Storage::disk('local')->put('health-check.tmp', 'ok');
                Storage::disk('local')->delete('health-check.tmp');
                $free = @disk_free_space(storage_path());

                return [$free === false || $free > 1024 ** 3, 'Writable · '.($free ? round($free / 1024 ** 3, 1).' GB free' : 'free space unknown')];
            }),
            $this->check('Failed jobs', function () {
                $failed = DB::table('failed_jobs')->count();

                return [$failed === 0, $failed === 0 ? 'None' : "{$failed} failed job(s)"];
            }),
            $this->check('Errors (last 24 h)', function () {
                $count = count($this->recentErrors(500, 24));

                return [$count === 0, $count === 0 ? 'No errors logged' : "{$count} error(s) logged", $count > 0 && $count < 10];
            }),
            $this->check('Production settings', function () {
                $issues = array_filter([
                    config('app.debug') ? 'APP_DEBUG is on' : null,
                    app()->isProduction() && ! config('oms.force_https') ? 'OMS_FORCE_HTTPS is off' : null,
                    app()->isProduction() && ! config('session.secure') ? 'SESSION_SECURE_COOKIE is off' : null,
                    app()->isProduction() && config('oms.demo_mode') ? 'OMS_DEMO_MODE is on' : null,
                    app()->isProduction() && ! config('backup.backup.password') ? 'BACKUP_ARCHIVE_PASSWORD not set' : null,
                ]);

                return [$issues === [], $issues === [] ? (app()->isProduction() ? 'Hardened' : 'Development environment') : implode(' · ', $issues), ! app()->isProduction()];
            }),
        ];
    }

    /**
     * Most recent ERROR / CRITICAL / EMERGENCY entries from the Laravel logs.
     *
     * @return array<int, array{time: string, level: string, message: string}>
     */
    public function recentErrors(int $limit = 50, int $withinHours = 72): array
    {
        $since = now()->subHours($withinHours);
        $entries = [];

        foreach (collect(File::glob(storage_path('logs/*.log')))->sortByDesc(fn ($f) => filemtime($f))->take(4) as $file) {
            if (filemtime($file) < $since->getTimestamp()) {
                continue;
            }
            // Read only the tail of large files.
            $handle = fopen($file, 'rb');
            fseek($handle, max(0, filesize($file) - 2_000_000));
            $content = stream_get_contents($handle);
            fclose($handle);

            preg_match_all('/^\[(\d{4}-\d{2}-\d{2}[ T][\d:.+\-]+)\] \w+\.(ERROR|CRITICAL|ALERT|EMERGENCY): (.*)$/m', $content, $m, PREG_SET_ORDER);
            foreach ($m as [, $time, $level, $message]) {
                if (CarbonImmutable::parse($time)->greaterThanOrEqualTo($since)) {
                    $entries[] = ['time' => $time, 'level' => $level, 'message' => mb_substr($message, 0, 300)];
                }
            }
        }

        return collect($entries)->sortByDesc('time')->take($limit)->values()->all();
    }

    private function check(string $name, callable $probe): array
    {
        try {
            [$ok, $detail, $warn] = array_pad($probe(), 3, false);

            return ['check' => $name, 'ok' => (bool) $ok, 'warn' => (bool) $warn, 'detail' => $detail];
        } catch (Throwable $e) {
            return ['check' => $name, 'ok' => false, 'warn' => false, 'detail' => 'Check failed: '.$e->getMessage()];
        }
    }
}
