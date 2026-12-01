<?php

namespace App\Filament\Business\Pages;

use App\Enums\RecordStatus;
use App\Enums\TaxMode;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\PlanLimitService;
use App\Tenancy\TenantContext;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Business settings + first-time setup (currency, tax, discounts, guest mode).
 * Business name / code are managed by the platform. Currency is locked once
 * the business has orders.
 */
class BusinessSettings extends Page
{
    protected string $view = 'filament.business.pages.business-settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Business settings';

    protected static ?string $slug = 'settings';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('settings.manage');
    }

    private static function guestUser(): ?User
    {
        return User::query()->where('is_guest', true)->first();
    }

    private static function guestModeAvailable(): bool
    {
        return app(PlanLimitService::class)->hasFeature(TenantContext::tenant(), 'guest_mode');
    }

    public function mount(): void
    {
        $tenant = TenantContext::tenant();

        $this->form->fill([
            ...$tenant->only(['business_name', 'business_code', 'email', 'mobile', 'address', 'city', 'state', 'country', 'currency_code', 'tax_id', 'timezone']),
            'tax_mode' => $tenant->tax_mode?->value,
            'prices_include_tax' => TenantSetting::bool('prices_include_tax'),
            'round_off' => TenantSetting::bool('round_off'),
            'max_line_discount_pct' => TenantSetting::get('max_line_discount_pct'),
            'max_order_discount_pct' => TenantSetting::get('max_order_discount_pct'),
            'guest_mode' => TenantSetting::bool('guest_mode'),
            'invoice_footer' => TenantSetting::get('invoice_footer'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $locked = TenantContext::tenant()->isCurrencyLocked();

        return $schema->statePath('data')->components([
            Section::make('Business')->description('Name and business code are managed by the platform administrator.')
                ->columns(3)->schema([
                    TextInput::make('business_name')->disabled(),
                    TextInput::make('business_code')->disabled(),
                    TextInput::make('mobile')->tel()->required()->maxLength(20),
                    TextInput::make('email')->email()->required()->maxLength(255),
                    TextInput::make('city')->maxLength(100),
                    TextInput::make('state')->maxLength(100)->datalist(config('oms.gst_states'))
                        ->required(fn (Get $get) => $get('tax_mode') === TaxMode::GstIndia->value)
                        ->helperText('For GST, customers in other states are charged IGST.'),
                    TextInput::make('country')->maxLength(100),
                    Select::make('timezone')->options(fn () => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                        ->searchable()->placeholder('Platform default'),
                    Textarea::make('address')->maxLength(1000)->rows(2),
                ]),
            Section::make('Currency & tax')->columns(3)->schema([
                Select::make('currency_code')->label('Currency')
                    ->options(collect(config('oms.currencies'))->mapWithKeys(fn ($c, $code) => [$code => "{$code} — {$c['name']} ({$c['symbol']})"]))
                    ->searchable()->required()
                    ->disabled($locked)
                    ->helperText($locked ? 'Locked because the business already has orders.' : 'Choose carefully — it is locked after the first order.'),
                Select::make('tax_mode')->options(TaxMode::class)->required()->live(),
                TextInput::make('tax_id')->label(fn (Get $get) => $get('tax_mode') === TaxMode::GstIndia->value ? 'GSTIN' : 'Tax registration no.')->maxLength(30),
                Toggle::make('prices_include_tax')->label('Selling prices include tax (MRP style)'),
                Toggle::make('round_off')->label('Round order totals to whole currency units'),
            ]),
            Section::make('Discount limits')->description('Maximum percentage discount employees may give.')->columns(2)->schema([
                TextInput::make('max_line_discount_pct')->label('Per item (%)')->numeric()->minValue(0)->maxValue(100)->required()->suffix('%'),
                TextInput::make('max_order_discount_pct')->label('Per order (%)')->numeric()->minValue(0)->maxValue(100)->required()->suffix('%'),
            ]),
            Section::make('Guest mode')
                ->description('Lets staff without their own login enter orders in the app using the business code and a shared PIN. Guests can only create orders and take payment.')
                ->visible(fn () => self::guestModeAvailable())
                ->columns(2)->schema([
                    Toggle::make('guest_mode')->label('Enable guest mode')->live(),
                    TextInput::make('guest_pin')->label(fn () => self::guestUser() ? 'New guest PIN (leave empty to keep)' : 'Guest PIN')
                        ->password()->revealable()->regex('/^\d{4,6}$/')->validationMessages(['regex' => 'Use 4 to 6 digits.'])
                        ->required(fn (Get $get) => $get('guest_mode') && ! self::guestUser())
                        ->visible(fn (Get $get) => (bool) $get('guest_mode')),
                ]),
            Section::make('Invoice')->schema([
                Textarea::make('invoice_footer')->label('Invoice footer text')->maxLength(500)->rows(2),
            ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $tenant = TenantContext::tenant();

        DB::transaction(function () use ($data, $tenant): void {
            $fields = ['email', 'mobile', 'address', 'city', 'state', 'country', 'timezone', 'tax_mode', 'tax_id'];
            if (! $tenant->isCurrencyLocked() && filled($data['currency_code'] ?? null)) {
                $fields[] = 'currency_code';
            }
            $tenant->forceFill(collect($data)->only($fields)->map(fn ($v) => $v instanceof \BackedEnum ? $v->value : $v)->all());
            $tenant->setup_completed_at ??= now();
            $tenant->save();

            TenantSetting::put('prices_include_tax', $data['prices_include_tax'] ? '1' : '0');
            TenantSetting::put('round_off', $data['round_off'] ? '1' : '0');
            TenantSetting::put('max_line_discount_pct', (string) $data['max_line_discount_pct']);
            TenantSetting::put('max_order_discount_pct', (string) $data['max_order_discount_pct']);
            TenantSetting::put('invoice_footer', $data['invoice_footer'] ?? null);

            if (self::guestModeAvailable()) {
                $this->saveGuestMode((bool) ($data['guest_mode'] ?? false), $data['guest_pin'] ?? null);
            }
        });

        app(ActivityLogger::class)->log('business.settings_updated', $tenant, ['fields' => array_keys($data)]);

        $this->mount();
        Notification::make()->success()->title('Settings saved')->send();
    }

    /** One shared guest account per business, with a hashed PIN and the fixed "guest" role. */
    private function saveGuestMode(bool $enabled, ?string $pin): void
    {
        TenantSetting::put('guest_mode', $enabled ? '1' : '0');
        $guest = self::guestUser();

        if ($enabled) {
            if (! $guest) {
                $guest = new User(['name' => 'Guest', 'username' => 'guest-device', 'password' => bin2hex(random_bytes(16)), 'status' => RecordStatus::Active]);
                $guest->forceFill(['is_guest' => true]);
            }
            if (filled($pin)) {
                $guest->forceFill(['pin' => $pin]);
                $guest->tokens()->delete(); // a new PIN signs out existing guest sessions
            }
            $guest->forceFill(['status' => RecordStatus::Active])->save();
            $guest->syncRoles(['guest']);
        } elseif ($guest) {
            $guest->forceFill(['status' => RecordStatus::Inactive])->save();
            $guest->tokens()->delete();
        }
    }
}
