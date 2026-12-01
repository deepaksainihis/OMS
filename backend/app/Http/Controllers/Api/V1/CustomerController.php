<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RecordStatus;
use App\Http\Api\ApiResponse;
use App\Http\Resources\Api\V1\CustomerResource;
use App\Models\Customer;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('customers.view'), 403, 'You are not allowed to view customers.');
        $search = $request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? null;

        $customers = Customer::query()
            ->where('status', RecordStatus::Active)
            ->when($search, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('mobile', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")))
            ->orderByDesc('is_walk_in')->orderBy('name')
            ->paginate(30);

        return ApiResponse::ok(CustomerResource::collection($customers));
    }

    public function store(Request $request, ActivityLogger $logger): JsonResponse
    {
        abort_unless($request->user()->can('customers.create'), 403, 'You are not allowed to add customers.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'state' => ['nullable', 'string', 'max:100'],
            'tax_id' => ['nullable', 'string', 'max:30'],
        ]);

        $customer = Customer::query()->create($data + ['status' => RecordStatus::Active]);
        $logger->log('customer.created', $customer, ['via' => 'app']);

        return ApiResponse::ok(new CustomerResource($customer), 'Customer added', 201);
    }
}
