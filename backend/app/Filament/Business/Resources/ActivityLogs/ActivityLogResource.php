<?php

namespace App\Filament\Business\Resources\ActivityLogs;

use App\Filament\Business\Concerns\AuthorizesWithPermissions;
use App\Filament\Business\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Shared\ActivityLogTable;
use App\Models\ActivityLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/** This business's audit trail (tenant-scoped by the model). Owners / settings managers only. */
class ActivityLogResource extends Resource
{
    use AuthorizesWithPermissions;

    protected static array $permissions = ['viewAny' => 'settings.manage'];

    protected static ?string $model = ActivityLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Activity log';

    protected static ?string $slug = 'activity-log';

    public static function table(Table $table): Table
    {
        return ActivityLogTable::configure($table, platform: false);
    }

    public static function getPages(): array
    {
        return ['index' => ListActivityLogs::route('/')];
    }
}
