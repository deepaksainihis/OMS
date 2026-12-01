<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-sparkles" icon-color="primary" heading="Finish setting up your business">
        <p class="text-sm">Confirm your currency, tax mode and discount limits before your team starts taking orders.</p>
        <div class="mt-3">
            <x-filament::button tag="a" :href="\App\Filament\Business\Pages\BusinessSettings::getUrl()" icon="heroicon-o-cog-6-tooth">
                Open settings
            </x-filament::button>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
