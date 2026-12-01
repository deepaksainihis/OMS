<?php

namespace App\Filament\Business\Resources\Employees;

use App\Enums\RecordStatus;
use App\Exceptions\DomainException;
use App\Filament\Business\Concerns\AuthorizesWithPermissions;
use App\Filament\Business\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Business\Resources\Employees\Pages\EditEmployee;
use App\Filament\Business\Resources\Employees\Pages\ListEmployees;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\PlanLimitService;
use App\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;
use Spatie\Permission\Models\Role;
use UnitEnum;

/**
 * Business users (owner, managers, employees). The guest account is managed
 * in Settings and is not listed here. Identifiers are unique per business.
 */
class EmployeeResource extends Resource
{
    use AuthorizesWithPermissions;

    protected static array $permissions = [
        'viewAny' => 'employees.view',
        'create' => 'employees.manage',
        'update' => 'employees.manage',
    ];

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = 'Team';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Employees';

    protected static ?string $modelLabel = 'employee';

    protected static ?string $slug = 'employees';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('is_guest', false);
    }

    /** The owner's account is not editable from here (and never by employees). */
    public static function canEdit(Model $record): bool
    {
        return ! $record->is_owner && static::allowed('update');
    }

    /** @return array<string, string> assignable roles of this business */
    public static function roleOptions(): array
    {
        return Role::query()
            ->where('tenant_id', TenantContext::id())
            ->whereNotIn('name', ['owner', 'guest'])
            ->orderBy('name')->pluck('name', 'name')
            ->map(fn ($n) => str($n)->replace('_', ' ')->title()->toString())->all();
    }

    private static function tenantUnique(): \Closure
    {
        return fn (Unique $rule) => $rule->where('tenant_id', TenantContext::id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Employee')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(255),
                Select::make('role')->options(fn () => self::roleOptions())->required()
                    ->helperText('Permissions come from the role (Team → Roles & permissions).'),
                TextInput::make('username')->required()->maxLength(50)->alphaDash()
                    ->regex('/[A-Za-z]/')->validationMessages(['regex' => 'The username must contain at least one letter.'])
                    ->unique(ignoreRecord: true, modifyRuleUsing: self::tenantUnique())
                    ->helperText('Used to log in together with the business code.'),
                TextInput::make('mobile')->tel()->maxLength(20)
                    ->unique(ignoreRecord: true, modifyRuleUsing: self::tenantUnique()),
                TextInput::make('email')->email()->maxLength(255)
                    ->unique(ignoreRecord: true, modifyRuleUsing: self::tenantUnique()),
                Select::make('status')->options(RecordStatus::class)->default(RecordStatus::Active->value)->required(),
            ]),
            Section::make('Password')->visibleOn('create')->columns(2)->schema([
                TextInput::make('password')->password()->revealable()->required()->minLength(8)->same('password_confirmation'),
                TextInput::make('password_confirmation')->password()->revealable()->required()->dehydrated(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('roles'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->weight('medium')
                    ->description(fn (User $record) => $record->is_owner ? 'Business owner' : null),
                TextColumn::make('username')->searchable(),
                TextColumn::make('mobile')->searchable()->placeholder('—'),
                TextColumn::make('email')->searchable()->placeholder('—')->toggleable(),
                TextColumn::make('roles.name')->label('Role')->badge()
                    ->formatStateUsing(fn ($state) => str($state)->replace('_', ' ')->title()),
                TextColumn::make('status')->badge(),
                TextColumn::make('last_login_at')->label('Last login')->since()->placeholder('Never'),
            ])
            ->filters([SelectFilter::make('status')->options(RecordStatus::class)])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([self::resetPasswordAction(), self::toggleStatusAction()]),
            ]);
    }

    public static function resetPasswordAction(): Action
    {
        return Action::make('resetPassword')
            ->label('Reset password')
            ->icon(Heroicon::OutlinedKey)
            ->visible(fn (User $record) => ! $record->is_owner && static::allowed('update'))
            ->schema([
                TextInput::make('password')->label('New password')->password()->revealable()->required()->minLength(8)->same('password_confirmation'),
                TextInput::make('password_confirmation')->label('Confirm')->password()->revealable()->required(),
            ])
            ->action(function (User $record, array $data): void {
                $record->forceFill(['password' => $data['password']])->save();
                $record->tokens()->delete(); // sign the employee out of the app everywhere
                app(ActivityLogger::class)->log('employee.password_reset', $record);
                Notification::make()->success()->title("Password reset for {$record->name}")->body('They have been signed out of the app.')->send();
            });
    }

    public static function toggleStatusAction(): Action
    {
        return Action::make('toggleStatus')
            ->label(fn (User $record) => $record->status === RecordStatus::Active ? 'Deactivate' : 'Activate')
            ->icon(fn (User $record) => $record->status === RecordStatus::Active ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedCheckCircle)
            ->color(fn (User $record) => $record->status === RecordStatus::Active ? 'danger' : 'success')
            ->requiresConfirmation()
            ->visible(fn (User $record) => ! $record->is_owner && static::allowed('update'))
            ->action(function (User $record, Action $action): void {
                $activate = $record->status !== RecordStatus::Active;

                try {
                    if ($activate) {
                        app(PlanLimitService::class)->ensureCanAdd(TenantContext::tenant(), 'employees');
                    }
                } catch (DomainException $e) {
                    Notification::make()->danger()->title('Cannot activate')->body($e->getMessage())->send();
                    $action->halt();
                }

                $record->forceFill(['status' => $activate ? RecordStatus::Active : RecordStatus::Inactive])->save();
                if (! $activate) {
                    $record->tokens()->delete();
                }
                app(ActivityLogger::class)->log($activate ? 'employee.activated' : 'employee.deactivated', $record);
                Notification::make()->success()->title($activate ? 'Employee activated' : 'Employee deactivated')->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployees::route('/'),
            'create' => CreateEmployee::route('/create'),
            'edit' => EditEmployee::route('/{record}/edit'),
        ];
    }
}
