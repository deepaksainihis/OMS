<?php

namespace App\Filament\Business\Pages\Auth;

use App\Models\Tenant;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Business Portal login: Business Code + (username | email | mobile) + password.
 *
 * Identifiers are only unique per business, so the lookup is ALWAYS bound to
 * the tenant resolved from the business code. Unknown codes and wrong
 * credentials produce the same generic error (no account enumeration).
 * Rate limiting and timing protection come from Filament's base Login.
 */
class Login extends BaseLogin
{
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getBusinessCodeFormComponent(),
            $this->getLoginFormComponent(),
            $this->getPasswordFormComponent(),
            $this->getRememberFormComponent(),
        ]);
    }

    protected function getBusinessCodeFormComponent(): Component
    {
        return TextInput::make('business_code')
            ->label('Business code')
            ->required()
            ->maxLength(30)
            ->autocomplete('organization')
            ->autofocus();
    }

    protected function getLoginFormComponent(): Component
    {
        return TextInput::make('login')
            ->label('Username, email or mobile')
            ->required()
            ->maxLength(255)
            ->autocomplete('username');
    }

    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        $tenantId = Tenant::query()
            ->where('business_code', strtoupper(trim($data['business_code'])))
            ->value('id');

        $login = trim($data['login']);

        return [
            // Unknown business code → tenant 0 → no match (same error as a wrong password).
            'tenant_id' => $tenantId ?? 0,
            'login' => fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('username', $login)
                ->orWhere('email', $login)
                ->orWhere('mobile', $login)),
            'password' => $data['password'],
        ];
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.login' => __('filament-panels::auth/pages/login.messages.failed'),
        ]);
    }
}
