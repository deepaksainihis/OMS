<?php

namespace App\Filament\Business\Pages;

use App\Models\AppRelease;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * The common Android app (one APK for every business). Employees sign in with
 * the business code shown here plus their own username / mobile / email.
 */
class DownloadApp extends Page
{
    protected string $view = 'filament.business.pages.download-app';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static ?int $navigationSort = 90;

    protected static ?string $navigationLabel = 'Download app';

    protected static ?string $title = 'Android app';

    protected static ?string $slug = 'download-app';

    public function release(): ?AppRelease
    {
        return AppRelease::latestActive();
    }
}
