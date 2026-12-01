<x-filament-panels::page>
    @php
        $decision = $this->decision();
        $subscription = $this->latestSubscription();
        $tenant = \App\Tenancy\TenantContext::tenant();
        $color = match ($decision->code) {
            \App\Services\Access\AccessDecision::OK => 'success',
            \App\Services\Access\AccessDecision::GRACE, \App\Services\Access\AccessDecision::PENDING_PAYMENT => 'warning',
            default => 'danger',
        };
    @endphp

    <x-filament::section :icon="$decision->allowed ? 'heroicon-o-check-circle' : 'heroicon-o-lock-closed'" :icon-color="$color">
        <x-slot name="heading">
            {{ match ($decision->code) {
                \App\Services\Access\AccessDecision::TENANT_SUSPENDED => 'Business suspended',
                \App\Services\Access\AccessDecision::PENDING_PAYMENT => 'Awaiting payment approval',
                \App\Services\Access\AccessDecision::SUBSCRIPTION_SUSPENDED => 'Subscription suspended',
                \App\Services\Access\AccessDecision::EXPIRED => 'Subscription expired',
                \App\Services\Access\AccessDecision::GRACE => 'Subscription in grace period',
                default => 'Subscription active',
            } }}
        </x-slot>

        <p class="text-sm">{{ $decision->message }}</p>

        @unless ($decision->allowed)
            <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                Business operations (orders, products, inventory, employees) are paused. Your data is safe and will be available again once access is restored.
                @if ($this->isOwner())
                    To renew, make the payment to the platform and share the payment reference with the platform administrator for approval.
                @else
                    Please contact your business owner.
                @endif
            </p>
        @endunless
    </x-filament::section>

    @if ($this->isOwner())
        <x-filament::section heading="Current subscription">
            @if ($subscription)
                <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-4">
                    <div><dt class="text-gray-500 dark:text-gray-400">Business</dt><dd class="font-medium">{{ $tenant->business_name }} ({{ $tenant->business_code }})</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">Plan</dt><dd class="font-medium">{{ $subscription->plan_snapshot['name'] ?? $subscription->plan?->name }} · {{ $subscription->billing_cycle->getLabel() }}</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">Period</dt><dd class="font-medium">{{ $subscription->start_date?->format('d M Y') ?? '—' }} → {{ $subscription->end_date?->format('d M Y') ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">Status</dt><dd><x-filament::badge :color="$subscription->status->getColor()">{{ $subscription->status->getLabel() }}</x-filament::badge></dd></div>
                </dl>
            @else
                <p class="text-sm text-gray-500">No subscription found.</p>
            @endif
        </x-filament::section>

        <x-filament::section heading="Payment history">
            @forelse ($this->payments() as $payment)
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 py-2 text-sm last:border-0 dark:border-white/10">
                    <span>{{ $payment->payment_date->format('d M Y') }}</span>
                    <span>{{ $payment->payment_method->getLabel() }} {{ $payment->payment_reference ? '· '.$payment->payment_reference : '' }}</span>
                    <span class="font-medium">{{ $payment->currency_code }} {{ number_format((float) $payment->amount, 2) }}</span>
                    <x-filament::badge :color="$payment->status->getColor()">{{ $payment->status->getLabel() }}</x-filament::badge>
                </div>
            @empty
                <p class="text-sm text-gray-500">No payments recorded yet.</p>
            @endforelse
        </x-filament::section>
    @endif
</x-filament-panels::page>
