<x-filament-panels::page>
    @php
        $release = $this->release();
        $tenant = \App\Tenancy\TenantContext::tenant();
    @endphp

    <div class="grid gap-6 md:grid-cols-2">
        <x-filament::section icon="heroicon-o-device-phone-mobile" heading="Download">
            @if ($release && $release->file_path)
                <p class="text-sm">Version <strong>{{ $release->version_name }}</strong>
                    · released {{ $release->released_at?->format('d M Y') }}
                    @if ($release->file_size) · {{ \Illuminate\Support\Number::fileSize($release->file_size, 1) }} @endif
                </p>
                @if ($release->release_notes)
                    <p class="mt-2 whitespace-pre-line text-sm text-gray-500 dark:text-gray-400">{{ $release->release_notes }}</p>
                @endif
                <div class="mt-4">
                    <x-filament::button tag="a" :href="route('business.app.download')" icon="heroicon-o-arrow-down-tray">
                        Download APK
                    </x-filament::button>
                </div>
                <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">On the phone, allow installation from this source when Android asks.</p>
            @else
                <p class="text-sm text-gray-500 dark:text-gray-400">The app has not been published yet. Please check back later.</p>
            @endif
        </x-filament::section>

        <x-filament::section icon="heroicon-o-key" heading="How employees sign in">
            <ol class="list-decimal space-y-2 ps-5 text-sm">
                <li>Install the app and open it.</li>
                <li>Enter the business code: <strong class="font-mono text-base">{{ $tenant->business_code }}</strong></li>
                <li>Enter their username, mobile number or email, and their password.</li>
                <li>Staff without their own login can use <em>Guest login</em> with the guest PIN (if guest mode is enabled in Settings).</li>
            </ol>
        </x-filament::section>
    </div>
</x-filament-panels::page>
