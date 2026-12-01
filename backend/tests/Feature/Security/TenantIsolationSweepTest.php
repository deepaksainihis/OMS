<?php

namespace Tests\Feature\Security;

use App\Enums\RecordStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PaymentRecord;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\Orders\OrderService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

/**
 * Tenant-isolation penetration sweep (Stage 3).
 *
 * Signs in as business A and calls EVERY parameterised Business Portal and
 * API route with business B's record ids. Every call must be refused (403/404)
 * and B's data must be unchanged. The route list is read from the router, so
 * a new route that is not mapped here fails the test — new endpoints cannot
 * silently skip the isolation check.
 */
class TenantIsolationSweepTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    /** Public / unauthenticated routes that are allowed by design. */
    private const PUBLIC_ROUTES = [
        'api/v1/auth/login', 'api/v1/auth/guest-login', 'api/v1/app/version', 'up',
        'business/login', 'admin/login', '/',
    ];

    public function test_every_parameterised_route_refuses_another_businesss_records(): void
    {
        $a = $this->createTenant('ALPHA');
        $b = $this->createTenant('BRAVO');
        $victim = $this->seedVictim($b);
        $ownerA = $this->ownerOf($a);

        $token = $this->postJson('/api/v1/auth/login', ['business_code' => 'ALPHA', 'login' => 'owner', 'password' => 'secret-pass', 'device_name' => 'sweep'])->json('data.token');

        $checked = 0;
        foreach ($this->parameterisedRoutes() as $route) {
            $uri = $route->uri();
            [$url, $body] = $this->target($uri, $victim);
            $method = in_array('POST', $route->methods(), true) ? 'POST' : 'GET';

            $this->app['auth']->forgetGuards();
            $response = str_starts_with($uri, 'api/')
                ? $this->withHeaders(['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'])->json($method, $url, $body)
                : $this->actingAs($ownerA, 'web')->call($method, $url, $body);

            $this->assertContains($response->getStatusCode(), [403, 404],
                "{$method} {$url} returned {$response->getStatusCode()} for another business's record");
            $checked++;
        }

        $this->assertGreaterThanOrEqual(15, $checked);

        // B's data is untouched.
        TenantContext::runAs($b, function () use ($victim) {
            $order = Order::query()->findOrFail($victim['order']);
            $this->assertSame('confirmed', $order->order_status->value);
            $this->assertSame(1, PaymentRecord::query()->count());
            $this->assertSame('pending', PaymentRecord::query()->first()->payment_status->value);
            $this->assertSame('9.000', Product::query()->findOrFail($victim['product'])->stock);
        });
    }

    public function test_every_route_requires_authentication_except_the_public_allow_list(): void
    {
        $unprotected = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! preg_match('#^(api/|business|admin)#', $uri) || in_array($uri, self::PUBLIC_ROUTES, true)) {
                continue;
            }
            if (preg_match('#(password-reset|email-verification|livewire|filament/exports|filament/imports)#', $uri)) {
                continue; // framework routes with their own signed / guarded flows
            }

            $middleware = implode(' ', $route->gatherMiddleware());
            $hasAuth = str_contains($middleware, 'auth:') || str_contains($middleware, 'Authenticate')
                || str_contains($middleware, 'Filament\Http\Middleware\Authenticate');

            if (! $hasAuth && ! $this->isFilamentLogout($route)) {
                $unprotected[] = implode('|', $route->methods()).' '.$uri;
            }
        }

        $this->assertSame([], $unprotected, 'Routes without authentication: '.implode(', ', $unprotected));
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<int, RouteDefinition> */
    private function parameterisedRoutes(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RouteDefinition $r) => preg_match('#^(api/v1|business)/#', $r->uri()) && str_contains($r->uri(), '{'))
            ->values()->all();
    }

    /** Maps a route to B's record of the right type (unmapped routes fail loudly). */
    private function target(string $uri, array $victim): array
    {
        $map = [
            '#^api/v1/orders/\{id\}/payments$#' => [$victim['order'], ['method' => 'cash', 'amount' => 1]],
            '#^api/v1/orders/\{id\}/returns(/preview)?$#' => [$victim['order'], ['items' => [['order_item_id' => $victim['order_item'], 'quantity' => 1]]]],
            '#^api/v1/orders/\{id\}/cancel$#' => [$victim['order'], ['reason' => 'sweep']],
            '#^api/v1/orders/\{(id|order)\}(/invoice)?$#' => [$victim['order'], []],
            '#^api/v1/payments/\{paymentId\}/settle$#' => [$victim['payment'], ['cleared' => true]],
            '#^api/v1/products/\{id\}$#' => [$victim['product'], []],
            '#^business/orders/\{(record|order)\}#' => [$victim['order'], []],
            '#^business/products/\{record\}#' => [$victim['product'], []],
            '#^business/customers/\{record\}#' => [$victim['customer'], []],
            '#^business/employees/\{record\}#' => [$victim['employee'], []],
        ];

        foreach ($map as $pattern => [$id, $body]) {
            if (preg_match($pattern, $uri)) {
                return ['/'.preg_replace('/\{[^}]+\}/', (string) $id, $uri), $body];
            }
        }

        $this->fail("Route {$uri} is not covered by the isolation sweep — add it to TenantIsolationSweepTest::target().");
    }

    private function isFilamentLogout(RouteDefinition $route): bool
    {
        return str_ends_with($route->uri(), '/logout');
    }

    /** B's records: product, customer, employee, an order with a pending cheque. */
    private function seedVictim(Tenant $b): array
    {
        return TenantContext::runAs($b, function () use ($b) {
            $product = Product::query()->create(['sku' => 'SECRET', 'name' => 'Bravo secret', 'selling_price' => '100', 'status' => RecordStatus::Active]);
            app(InventoryService::class)->opening($product, '10');
            $customer = Customer::query()->create(['name' => 'Bravo customer', 'status' => RecordStatus::Active]);
            $employee = User::query()->create(['name' => 'Bravo staff', 'username' => 'staff', 'password' => 'x', 'status' => RecordStatus::Active]);
            $order = app(OrderService::class)->place([
                'customer_id' => $customer->id,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
                'payments' => [['method' => 'cheque', 'amount' => '100', 'reference' => '1', 'cheque_bank' => 'X', 'cheque_date' => now()->toDateString()]],
            ], $this->ownerOf($b));

            return [
                'product' => $product->id,
                'customer' => $customer->id,
                'employee' => $employee->id,
                'order' => $order->id,
                'order_item' => $order->items->first()->id,
                'payment' => PaymentRecord::query()->value('id'),
            ];
        });
    }
}
