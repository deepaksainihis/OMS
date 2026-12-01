<?php

namespace Tests\Feature\Admin;

use App\Enums\RecordStatus;
use App\Models\AppRelease;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class PublishApkCommandTest extends TestCase
{
    use RefreshDatabase;

    private function fakeApk(bool $valid = true): string
    {
        $path = tempnam(sys_get_temp_dir(), 'apk');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString($valid ? 'AndroidManifest.xml' : 'readme.txt', 'x');
        $zip->close();

        return $path;
    }

    public function test_publishes_apk_as_latest_active_release(): void
    {
        Storage::fake('local');
        $apk = $this->fakeApk();

        $this->artisan('oms:publish-apk', [
            'file' => $apk, '--version-name' => '1.0.4', '--version-code' => 5,
            '--notes' => 'First production release', '--delete-source' => true,
        ])->assertSuccessful();

        $release = AppRelease::latestActive();
        $this->assertSame('1.0.4', $release->version_name);
        $this->assertSame(5, $release->version_code);
        $this->assertSame(RecordStatus::Active, $release->status);
        $this->assertSame('apk/oms-1.0.4-5.apk', $release->file_path);
        Storage::disk('local')->assertExists('apk/oms-1.0.4-5.apk');
        $this->assertFileDoesNotExist($apk);
    }

    public function test_rejects_non_increasing_version_code_and_invalid_files(): void
    {
        Storage::fake('local');
        $this->artisan('oms:publish-apk', ['file' => $this->fakeApk(), '--version-name' => '1.0.4', '--version-code' => 5])->assertSuccessful();

        $this->artisan('oms:publish-apk', ['file' => $this->fakeApk(), '--version-name' => '1.0.5', '--version-code' => 5])->assertFailed();
        $this->artisan('oms:publish-apk', ['file' => $this->fakeApk(false), '--version-name' => '1.0.5', '--version-code' => 6])->assertFailed();
        $this->artisan('oms:publish-apk', ['file' => $this->fakeApk(), '--version-name' => 'latest', '--version-code' => 6])->assertFailed();

        $this->assertSame(1, AppRelease::query()->count());
    }
}
