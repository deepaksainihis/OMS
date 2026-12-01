<?php

/**
 * Test helper (NOT part of the application): boots the app in its own PHP
 * process and places one order, starting at an agreed moment so several
 * workers hit the database at the same time.
 *
 * Usage: php place_order_worker.php <tenantId> <userId> <productId> <quantity> <startAtMicrotime>
 * Prints one JSON line: {"ok":true,"order":"ORD-..."} or {"ok":false,"code":"INSUFFICIENT_STOCK"}
 */

use App\Exceptions\DomainException;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Orders\OrderService;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantScope;
use Illuminate\Contracts\Console\Kernel;

[, $tenantId, $userId, $productId, $quantity, $startAt] = $argv;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$tenant = Tenant::query()->findOrFail($tenantId);
$user = User::query()->withoutGlobalScope(TenantScope::class)->findOrFail($userId);

// Barrier: all workers start together.
while (microtime(true) < (float) $startAt) {
    usleep(500);
}

try {
    $order = TenantContext::runAs($tenant, fn () => app(OrderService::class)->place(
        ['items' => [['product_id' => (int) $productId, 'quantity' => $quantity]]],
        $user,
    ));
    echo json_encode(['ok' => true, 'order' => $order->order_number]), PHP_EOL;
} catch (DomainException $e) {
    echo json_encode(['ok' => false, 'code' => $e->errorCode]), PHP_EOL;
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'code' => 'ERROR', 'message' => $e->getMessage()]), PHP_EOL;
}
