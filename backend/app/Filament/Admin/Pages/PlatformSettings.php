<?php

namespace App\Filament\Admin\Pages;

use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use App\Services\ActivityLogger;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Platform-wide settings (Super Admin only): default grace period,
 * subscription currency and platform timezone.
 */
class PlatformSettings extends Page
{
    protected string $view = 'filament.admin.pages.platform-settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Platform';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Platform settings';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth('platform')->user();

        return $user instanceof PlatformUser && $user->isSuperAdmin();
    }

    public function mount(): void
    {
        $this->form->fill([
            'default_grace_days' => (int) PlatformSetting::get('default_grace_days'),
            'platform_currency' => PlatformSetting::get('platform_currency'),
            'platform_timezone' => PlatformSetting::get('platform_timezone'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Subscriptions')->columns(2)->schema([
                    TextInput::make('default_grace_days')->label('Default grace period (days)')
                        ->helperText('After a subscription ends, the business keeps working for this many days with a renewal warning. Can be overridden per business.')
                        ->numeric()->integer()->minValue(0)->maxValue(90)->required(),
                    Select::make('platform_currency')->label('Subscription currency')
                        ->helperText('Currency of plan prices and subscription payments. Existing subscriptions keep their currency.')
                        ->options(collect(config('oms.currencies'))->mapWithKeys(fn ($c, $code) => [$code => "{$code} — {$c['name']}"]))
                        ->searchable()->required(),
                ]),
                Section::make('Regional')->schema([
                    Select::make('platform_timezone')->label('Platform timezone')
                        ->helperText('Default for businesses without their own timezone (dates are stored in UTC).')
                        ->options(fn () => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                        ->searchable()->required(),
                ]),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $before = collect(array_keys($data))->mapWithKeys(fn ($k) => [$k => PlatformSetting::get($k)])->all();

        foreach ($data as $key => $value) {
            PlatformSetting::put($key, (string) $value);
        }

        app(ActivityLogger::class)->log('platform.settings_updated', null, ['before' => $before, 'after' => $data]);

        Notification::make()->success()->title('Settings saved')->send();
    }
}
