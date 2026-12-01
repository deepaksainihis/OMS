<?php

namespace App\Filament\Admin\Pages;

use App\Models\PlatformUser;
use App\Services\SystemHealthService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Artisan;
use UnitEnum;

/** Self-hosted error monitoring and operations status (super admins only). */
class SystemHealth extends Page
{
    protected string $view = 'filament.admin.pages.system-health';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHeart;

    protected static string|UnitEnum|null $navigationGroup = 'Platform';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'System health';

    public static function canAccess(): bool
    {
        $user = auth('platform')->user();

        return $user instanceof PlatformUser && $user->isSuperAdmin();
    }

    public function checks(): array
    {
        return app(SystemHealthService::class)->checks();
    }

    public function errors(): array
    {
        return app(SystemHealthService::class)->recentErrors(50, 72);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backupNow')
                ->label('Run backup now')
                ->icon(Heroicon::OutlinedCircleStack)
                ->requiresConfirmation()
                ->modalDescription('Creates a full backup (database + files). It can take a minute.')
                ->action(function (): void {
                    $exit = Artisan::call('backup:run');
                    Notification::make()->{$exit === 0 ? 'success' : 'danger'}()
                        ->title($exit === 0 ? 'Backup completed' : 'Backup failed')
                        ->body(mb_substr(Artisan::output(), -500))->send();
                }),
            Action::make('verifyRestore')
                ->label('Test restore')
                ->icon(Heroicon::OutlinedShieldCheck)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Restores the latest backup into the scratch database and compares it with live data. The live database is not touched.')
                ->action(function (): void {
                    $exit = Artisan::call('oms:backup-verify-restore');
                    Notification::make()->{$exit === 0 ? 'success' : 'danger'}()
                        ->title($exit === 0 ? 'Restore verified' : 'Restore check failed')
                        ->body(collect(explode("\n", trim(Artisan::output())))->last())->send();
                }),
        ];
    }
}
