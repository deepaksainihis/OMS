<x-filament-panels::page>
    @if (! \App\Tenancy\TenantContext::tenant()?->setup_completed_at)
        <div class="rounded-lg border border-primary-300 bg-primary-50 p-4 text-sm text-primary-900 dark:border-primary-500/40 dark:bg-primary-500/10 dark:text-primary-200">
            <strong>Welcome!</strong> Review your currency, tax and discount settings, then save to finish setting up your business.
        </div>
    @endif

    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <div>
            <x-filament::button type="submit">Save settings</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
