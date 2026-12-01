<?php

namespace App\Http\Controllers;

use App\Http\Api\ApiResponse;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\InvoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Invoice PDF download (Business Portal + API).
 * The order is looked up through the tenant-scoped model and, for users
 * without orders.view_all, only among their own orders — another business's
 * invoice is a plain 404.
 */
class InvoiceController
{
    public function __invoke(Request $request, int $order, InvoiceService $invoices): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->can('invoices.view')) {
            return $this->deny($request, 'You are not allowed to view invoices.', 'FORBIDDEN');
        }
        if (! $invoices->featureEnabled()) {
            return $this->deny($request, 'Invoices are not included in your subscription plan.', 'FEATURE_NOT_IN_PLAN');
        }

        $record = Order::query()
            ->when(! $user->can('orders.view_all'), fn ($q) => $q->where('created_by', $user->id))
            ->findOrFail($order);

        [$path, $filename] = $invoices->pdf($record);

        return Storage::disk('local')->response($path, $filename, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline')."; filename=\"{$filename}\"",
        ]);
    }

    private function deny(Request $request, string $message, string $code): Response
    {
        return $request->is('api/*') ? ApiResponse::error($message, $code, 403) : abort(403, $message);
    }
}
