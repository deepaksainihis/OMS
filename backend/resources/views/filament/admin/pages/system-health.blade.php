<x-filament-panels::page>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        @foreach ($this->checks() as $check)
            @php $color = $check['ok'] ? 'success' : ($check['warn'] ? 'warning' : 'danger'); @endphp
            <x-filament::section>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-sm font-medium">{{ $check['check'] }}</span>
                    <x-filament::badge :color="$color">{{ $check['ok'] ? 'OK' : ($check['warn'] ? 'Check' : 'Problem') }}</x-filament::badge>
                </div>
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ $check['detail'] }}</p>
            </x-filament::section>
        @endforeach
    </div>

    <x-filament::section heading="Recent errors (last 72 hours)" description="From storage/logs. Each entry includes a request_id that matches the X-Request-Id response header.">
        @php $errors = $this->errors(); @endphp
        @if ($errors === [])
            <p class="text-sm text-gray-500 dark:text-gray-400">No errors logged. 🎉</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-left text-xs uppercase text-gray-500 dark:border-white/10">
                            <th class="py-2 pe-3">Time (UTC)</th><th class="py-2 pe-3">Level</th><th class="py-2">Message</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($errors as $e)
                            <tr class="border-b border-gray-100 align-top last:border-0 dark:border-white/5">
                                <td class="whitespace-nowrap py-2 pe-3">{{ $e['time'] }}</td>
                                <td class="py-2 pe-3"><x-filament::badge color="danger">{{ $e['level'] }}</x-filament::badge></td>
                                <td class="break-all py-2 font-mono text-xs">{{ $e['message'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
