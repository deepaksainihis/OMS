<?php

namespace App\Filament\Business\Widgets;

use App\Filament\Business\Pages\BusinessSettings;
use App\Tenancy\TenantContext;
use Filament\Widgets\Widget;

/** Shown to owners until first-time setup (currency, tax) has been saved. */
class SetupReminderWidget extends Widget
{
    protected static ?int $sort = 0;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.business.widgets.setup-reminder';

    public static function canView(): bool
    {
        return TenantContext::tenant()?->setup_completed_at === null && BusinessSettings::canAccess();
    }
}
