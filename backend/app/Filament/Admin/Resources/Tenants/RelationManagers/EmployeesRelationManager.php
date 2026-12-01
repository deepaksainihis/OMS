<?php

namespace App\Filament\Admin\Resources\Tenants\RelationManagers;

use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/** Read-only view of a business's users (managed by the business owner). */
class EmployeesRelationManager extends RelationManager
{
    protected static string $relationship = 'users';

    protected static ?string $title = 'Employees';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('username')->searchable(),
                TextColumn::make('mobile')->placeholder('—'),
                TextColumn::make('email')->placeholder('—')->toggleable(),
                TextColumn::make('role')->badge()->state(fn (User $record) => $this->roleOf($record)),
                IconColumn::make('is_owner')->label('Owner')->boolean(),
                TextColumn::make('status')->badge(),
                TextColumn::make('last_login_at')->dateTime()->placeholder('Never'),
            ]);
    }

    /** Roles are tenant ("team") scoped: read them for the user's own tenant. */
    private function roleOf(User $user): string
    {
        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', $user->getMorphClass())
            ->where('model_has_roles.model_id', $user->id)
            ->where('model_has_roles.tenant_id', $user->tenant_id)
            ->pluck('roles.name')
            ->map(fn ($r) => str($r)->replace('_', ' ')->title())
            ->implode(', ') ?: '—';
    }
}
