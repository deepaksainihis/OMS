<?php

namespace App\Http\Controllers;

use App\Models\AppRelease;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Streams the latest APK from private storage to signed-in business users. */
class AppDownloadController
{
    public function __invoke(): StreamedResponse
    {
        $release = AppRelease::latestActive();

        abort_unless($release && $release->file_path && Storage::disk('local')->exists($release->file_path), 404);

        return Storage::disk('local')->download(
            $release->file_path,
            "oms-{$release->version_name}.apk",
            ['Content-Type' => 'application/vnd.android.package-archive'],
        );
    }
}
