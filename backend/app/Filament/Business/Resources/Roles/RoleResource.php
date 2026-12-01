<?php

namespace App\Filament\Business\Resources\Roles;

use App\Filament\Business\Concerns\AuthorizesWithPermissions;
use App\Filament\Business\Resources\Roles\Pages\ManageRoles;
use App\Services\ActivityLogger;
use App\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use UnitEnum;

/**
 * Per-business roles and their permissions (spatie "teams", team = tenant).
 * The owner role (all permissions) and the guest role (fixed) are locked.
 */
class RoleResource extends Resource
{
    use AuthorizesWithPermissions;

    protected static array $permissions = [
        'viewAny' => 'employees.manage',
        'create' => 'employees.manage',
        'update' => 'employees.manage',
    ];

    protected static ?string $model = Role::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Team';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Roles & permissions';

    protected static ?string $modelLabel = 'role';

    public const LOCKED = ['owner', 'guest'];

    /** Only THIS business's roles; roles are never shared between businesses. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('tenant_id', TenantContext::id())->where('guard_name', 'web');
    }

    public static function canEdit(Model $record): bool
    {
        return ! in_array($record->name, self::LOCKED, true) && static::allowed('update');
    }

    /** Permission checkboxes grouped by area. */
    private static function permissionGroups(): array
    {
        $labels = [
            'dashboard' => 'Dashboard', 'products' => 'Products', 'categories' => 'Categories', 'customers' => 'Customers',
            'employees' => 'Employees', 'orders' => 'Orders', 'payments' => 'Payments', 'returns' => 'Returns',
            'inventory' => 'Inventory', 'invoices' => 'Invoices', 'reports' => 'Reports', 'settings' => 'Settings', 'subscription' => 'Subscription',
        ];

        return collect(config('oms.permissions'))
            ->groupBy(fn (string $p) => str($p)->before('.')->toString())
            ->map(fn ($perms, string $group) => CheckboxList::make("permission_groups.{$group}")
                ->label($labels[$group] ?? ucfirst($group))
                ->options($perms->mapWithKeys(fn ($p) => [$p => str($p)->after('.')->replace('_', ' ')->ucfirst()->toString()])->all())
                ->bulkToggleable()->columns(2))
            ->values()->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Role name')->required()->maxLength(50)->alphaDash()
                ->dehydrateStateUsing(fn (string $state) => strtolower($state))
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('tenant_id', TenantContext::id())->where('guard_name', 'web'))
                ->notIn(self::LOCKED),
            Section::make('Permissions')->columns(3)->schema(self::permissionGroups()),
        ])->columns(1);
    }

    /** Flattens grouped checkbox state into permission names and syncs them. */
    public static function syncPermissions(Role $role, array $data): void
    {
        $names = collect($data['permission_groups'] ?? [])->flatten()->filter()->values()->all();
        $valid = Permission::query()->where('guard_name', 'web')->whereIn('name', $names)->pluck('name')->all();

        $role->syncPermissions($valid);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(ActivityLogger::class)->log('role.permissions_updated', $role, ['permissions' => $valid], TenantContext::id());
    }

    public static function fillPermissions(Role $role): array
    {
        return $role->permissions->pluck('name')
            ->groupBy(fn (string $p) => str($p)->before('.')->toString())
            ->map(fn ($p) => $p->values()->all())->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('permissions'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->formatStateUsing(fn ($state) => str($state)->replace('_', ' ')->title())->weight('medium')
                    ->description(fn (Role $record) => match ($record->name) {
                        'owner' => 'All permissions (locked)',
                        'guest' => 'Guest order entry (locked)',
                        default => null,
                    }),
                TextColumn::make('permissions_count')->label('Permissions')->badge()->color('info'),
                TextColumn::make('users')->label('Users')->badge()->color('gray')
                    ->state(fn (Role $record) => \Illuminate\Support\Facades\DB::table('model_has_roles')->where('role_id', $record->id)->where('tenant_id', TenantContext::id())->count()),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(fn (array $data, Role $record) => $data + ['permission_groups' => self::fillPermissions($record)])
                    ->using(function (Role $record, array $data): Role {
                        $record->update(['name' => $data['name']]);
                        self::syncPermissions($record, $data);

                        return $record;
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageRoles::route('/')];
    }
}
