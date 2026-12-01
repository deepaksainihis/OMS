<?php

namespace App\Console\Commands;

use App\Enums\RecordStatus;
use App\Models\AppRelease;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Registers a built APK as the active app release, with no manual upload.
 * Used by deploy/scripts/release-apk.ps1 after it has copied the APK to the
 * server:
 *
 *   php artisan oms:publish-apk /path/app-release.apk --version-name=1.0.4 --version-code=5
 *
 * The file is copied into private storage (apk/) and every Business Portal
 * offers it under "Download app" immediately.
 */
class PublishApk extends Command
{
    protected $signature = 'oms:publish-apk
        {file : Path to the APK on this server}
        {--version-name= : e.g. 1.0.4}
        {--version-code= : Android versionCode; must be higher than every existing release}
        {--notes= : Release notes shown to business owners}
        {--mandatory : Mark the update as mandatory}
        {--delete-source : Delete the uploaded file after it has been stored}';

    protected $description = 'Publish an APK as the latest app release (Business Portal → Download app)';

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        $name = trim((string) $this->option('version-name'));
        $code = (int) $this->option('version-code');

        if (! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }
        if (! preg_match('/^\d+\.\d+\.\d+$/', $name) || $code < 1) {
            $this->error('Give --version-name=X.Y.Z and a positive --version-code.');

            return self::FAILURE;
        }

        // An APK is a zip with an AndroidManifest.xml and a signature block.
        $zip = new ZipArchive;
        if ($zip->open($file) !== true || $zip->locateName('AndroidManifest.xml') === false) {
            $this->error('Not a valid APK file.');

            return self::FAILURE;
        }
        $zip->close();

        $highest = (int) AppRelease::query()->max('version_code');
        if ($code <= $highest) {
            $this->error("Version code {$code} must be higher than the latest release ({$highest}).");

            return self::FAILURE;
        }

        $path = "apk/oms-{$name}-{$code}.apk";
        $stream = fopen($file, 'rb');
        Storage::disk('local')->put($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }

        $release = AppRelease::query()->create([
            'version_name' => $name,
            'version_code' => $code,
            'file_path' => $path,
            'file_size' => Storage::disk('local')->size($path),
            'release_notes' => $this->option('notes') ?: null,
            'is_mandatory' => (bool) $this->option('mandatory'),
            'status' => RecordStatus::Active,
            'released_at' => now(),
        ]);

        if ($this->option('delete-source')) {
            @unlink($file);
        }

        $this->info("Published OMS {$release->version_name} (code {$release->version_code}, ".round($release->file_size / 1048576, 1).' MB). Business Portals now offer it under "Download app".');

        return self::SUCCESS;
    }
}
