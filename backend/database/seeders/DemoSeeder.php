<?php

namespace Database\Seeders;

use App\Enums\BarcodeType;
use App\Enums\BillingCycle;
use App\Enums\RecordStatus;
use App\Enums\SubscriptionPaymentMethod;
use App\Enums\TaxMode;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PlatformUser;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductCategory;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\TaxRate;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\Orders\OrderService;
use App\Services\Orders\ReturnService;
use App\Services\SubscriptionService;
use App\Services\TenantProvisioningService;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * DEMO DATA ONLY (tenants.is_demo = true). Never runs in production.
 *
 *  SHARMA — Sharma Electronics, Pune: INR, GST India, Yearly plan, guest mode on
 *  GREEN  — Green Grocers, Dubai: AED, standard VAT, Monthly plan, kg/litre items
 *  PATEL  — Patel Hardware: just registered, payment recorded, awaiting approval
 *
 * All demo users share the password "Demo@123" (guest PIN 1234).
 */
class DemoSeeder extends Seeder
{
    private const PASSWORD = 'Demo@123';

    public function __construct(
        private readonly TenantProvisioningService $provisioning,
        private readonly SubscriptionService $subscriptions,
        private readonly InventoryService $inventory,
    ) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder must never run in production.');
        }

        $admin = PlatformUser::query()->where('email', env('SEED_SUPER_ADMIN_EMAIL', 'superadmin@oms.test'))->firstOrFail();
        $monthly = SubscriptionPlan::query()->where('name', 'Monthly Plan')->firstOrFail();
        $yearly = SubscriptionPlan::query()->where('name', 'Yearly Plan')->firstOrFail();

        $this->seedSharma($admin, $yearly);
        $this->seedGreen($admin, $monthly);
        $this->seedPatel($admin, $monthly);
    }

    private function seedSharma(PlatformUser $admin, SubscriptionPlan $plan): void
    {
        $tenant = $this->createActiveBusiness($admin, $plan, BillingCycle::Yearly, [
            'business_name' => 'Sharma Electronics',
            'business_code' => 'SHARMA',
            'owner_name' => 'Rajesh Sharma',
            'email' => 'rajesh@sharma-electronics.test',
            'mobile' => '9876500001',
            'address' => '12 MG Road, Camp',
            'city' => 'Pune', 'state' => 'Maharashtra', 'country' => 'India',
            'currency_code' => 'INR',
            'tax_mode' => TaxMode::GstIndia->value,
            'tax_id' => '27ABCDE1234F1Z5',
        ], '9999.000', SubscriptionPaymentMethod::BankTransfer, 'NEFT-SH-0001');

        TenantContext::runAs($tenant, function () {
            TenantSetting::put('guest_mode', '1');
            TenantSetting::put('round_off', '1');

            $this->employee('Rahul Verma', 'rahul', 'manager', mobile: '9876500002');
            $this->employee('Priya Nair', 'priya', 'sales_employee', mobile: '9876500003');
            $this->employee('Amit Kale', 'amit', 'stock_manager');
            $this->employee('Counter Guest', 'guest', 'guest', isGuest: true);

            $gst18 = TaxRate::query()->where('name', 'GST 18%')->firstOrFail();
            $gst12 = TaxRate::query()->where('name', 'GST 12%')->firstOrFail();

            $mobiles = ProductCategory::query()->create(['name' => 'Mobiles', 'status' => RecordStatus::Active]);
            $accessories = ProductCategory::query()->create(['name' => 'Accessories', 'status' => RecordStatus::Active]);
            $audio = ProductCategory::query()->create(['name' => 'Audio', 'status' => RecordStatus::Active]);

            $this->product($mobiles, $gst18, 'MOB-SAM-A15', 'Samsung Galaxy A15 (4/128)', '12500', '14999', '25', '5', '8517', '8806095301234');
            $this->product($mobiles, $gst18, 'MOB-RED-13C', 'Redmi 13C (6/128)', '8200', '9999', '18', '5', '8517', '6941812734567');
            $this->product($accessories, $gst18, 'ACC-CHG-25W', 'USB-C Fast Charger 25W', '450', '899', '60', '10', '8504', '8901234500011');
            $this->product($accessories, $gst18, 'ACC-CBL-C1M', 'USB-C Cable 1m', '90', '249', '120', '20', '8544', '8901234500028');
            $this->product($accessories, $gst18, 'ACC-TG-A15', 'Tempered Glass — Galaxy A15', '40', '199', '4', '10', '7007', '8901234500035');
            $this->product($audio, $gst18, 'AUD-BUD-PRO', 'Wireless Earbuds Pro', '1100', '1999', '30', '5', '8518', '8901234500042');
            $this->product($audio, $gst12, 'AUD-SPK-MINI', 'Bluetooth Mini Speaker', '650', '1299', '12', '3', '8518', '8901234500059');

            Customer::query()->create(['name' => 'Anil Deshmukh', 'mobile' => '9822000001', 'state' => 'Maharashtra', 'status' => RecordStatus::Active]);
            Customer::query()->create(['name' => 'Meera Joshi', 'mobile' => '9822000002', 'email' => 'meera@example.test', 'state' => 'Maharashtra', 'status' => RecordStatus::Active]);
            Customer::query()->create(['name' => 'TechZone Retail (Goa)', 'mobile' => '9822000003', 'state' => 'Goa', 'tax_id' => '30AAACT1234K1Z2', 'notes' => 'B2B — inter-state (IGST)', 'status' => RecordStatus::Active]);

            $this->sharmaOrders();
        });
    }

    /** Realistic order history: discounts, split payments, IGST, pending cheque, a return and a cancellation. */
    private function sharmaOrders(): void
    {
        $priya = User::query()->where('username', 'priya')->firstOrFail();
        $rahul = User::query()->where('username', 'rahul')->firstOrFail();
        $p = fn (string $sku) => Product::query()->where('sku', $sku)->value('id');
        $c = fn (string $name) => Customer::query()->where('name', $name)->value('id');

        $this->order($priya, 3, [
            'customer_id' => $c('Anil Deshmukh'),
            'items' => [['product_id' => $p('MOB-SAM-A15'), 'quantity' => 1], ['product_id' => $p('ACC-TG-A15'), 'quantity' => 1, 'discount_type' => 'percentage', 'discount_value' => 50]],
            'payments' => [['method' => 'cash', 'amount' => '5000'], ['method' => 'online', 'channel' => 'upi', 'reference' => 'UPI-31245678901', 'amount' => '12816']],
        ]);
        $this->order($priya, 2, [
            'items' => [['product_id' => $p('ACC-CBL-C1M'), 'quantity' => 2], ['product_id' => $p('ACC-CHG-25W'), 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => '1648']],
        ]);
        // Inter-state B2B (IGST), pending cheque, order discount
        $this->order($rahul, 1, [
            'customer_id' => $c('TechZone Retail (Goa)'),
            'items' => [['product_id' => $p('AUD-BUD-PRO'), 'quantity' => 5], ['product_id' => $p('AUD-SPK-MINI'), 'quantity' => 2]],
            'order_discount_type' => 'percentage', 'order_discount_value' => 5,
            'payments' => [['method' => 'cheque', 'reference' => '004512', 'cheque_bank' => 'HDFC Bank', 'cheque_date' => now()->toDateString(), 'amount' => '13000']],
        ]);
        // Partially returned
        $returned = $this->order($priya, 1, [
            'customer_id' => $c('Meera Joshi'),
            'items' => [['product_id' => $p('MOB-RED-13C'), 'quantity' => 1], ['product_id' => $p('AUD-BUD-PRO'), 'quantity' => 2]],
            'payments' => [['method' => 'online', 'channel' => 'card', 'reference' => 'CARD-7781-2231', 'amount' => '16516']],
        ]);
        app(ReturnService::class)->create($returned, [['order_item_id' => $returned->items->firstWhere('sku', 'AUD-BUD-PRO')->id, 'quantity' => 1, 'restock' => true]],
            $rahul, 'Left earbud not charging', ['method' => 'online', 'channel' => 'card', 'reference' => 'CARD-REFUND-0091']);
        // Cancelled
        $cancelled = $this->order($priya, 0, ['items' => [['product_id' => $p('ACC-CHG-25W'), 'quantity' => 2]], 'payments' => [['method' => 'cash', 'amount' => '2122']]]);
        app(OrderService::class)->cancel($cancelled, $rahul, 'Customer bought a different model');
        // Today, unpaid
        $this->order($priya, 0, ['customer_id' => $c('Anil Deshmukh'), 'items' => [['product_id' => $p('ACC-CBL-C1M'), 'quantity' => 3]]]);
    }

    private function greenOrders(): void
    {
        $sara = User::query()->where('username', 'sara')->firstOrFail();
        $p = fn (string $sku) => Product::query()->where('sku', $sku)->value('id');

        $this->order($sara, 2, [
            'items' => [['product_id' => $p('VEG-TOM'), 'quantity' => '1.250'], ['product_id' => $p('FRU-BAN'), 'quantity' => '0.800'], ['product_id' => $p('DRY-MILK'), 'quantity' => '2']],
            'payments' => [['method' => 'cash', 'amount' => '21.78']],
        ]);
        $this->order($sara, 0, [
            'customer_id' => Customer::query()->where('name', 'Karama Café')->value('id'),
            'items' => [['product_id' => $p('STP-RICE-BAS'), 'quantity' => '25'], ['product_id' => $p('STP-OIL-OLV1'), 'quantity' => 4]],
            'order_discount_type' => 'fixed', 'order_discount_value' => '15',
            'payments' => [['method' => 'online', 'channel' => 'bank_transfer', 'reference' => 'FAB-TRX-55120', 'amount' => '200']],
        ]);
    }

    /** Places an order through OrderService (the real workflow), then back-dates it for demo history. */
    private function order(User $by, int $daysAgo, array $input): Order
    {
        $order = app(OrderService::class)->place($input, $by);

        if ($daysAgo > 0) {
            $order->forceFill(['created_at' => now()->subDays($daysAgo)->setTime(11 + $daysAgo, 15)])->saveQuietly();
        }

        return $order;
    }

    private function seedGreen(PlatformUser $admin, SubscriptionPlan $plan): void
    {
        $tenant = $this->createActiveBusiness($admin, $plan, BillingCycle::Monthly, [
            'business_name' => 'Green Grocers',
            'business_code' => 'GREEN',
            'owner_name' => 'Fatima Al Mansoori',
            'email' => 'fatima@greengrocers.test',
            'mobile' => '+971500000001',
            'address' => 'Shop 4, Al Karama',
            'city' => 'Dubai', 'state' => 'Dubai', 'country' => 'United Arab Emirates',
            'currency_code' => 'AED',
            'tax_mode' => TaxMode::Standard->value,
            'tax_id' => '100123456700003',
            'timezone' => 'Asia/Dubai',
        ], '999.000', SubscriptionPaymentMethod::Upi, 'UPI-GG-7781');

        TenantContext::runAs($tenant, function () {
            TenantSetting::put('prices_include_tax', '1');

            $this->employee('Omar Haddad', 'omar', 'manager', mobile: '+971500000002');
            $this->employee('Sara Khan', 'sara', 'sales_employee');

            $vat5 = TaxRate::query()->create(['name' => 'VAT 5%', 'rate' => '5', 'status' => RecordStatus::Active]);
            $vat0 = TaxRate::query()->create(['name' => 'VAT 0%', 'rate' => '0', 'status' => RecordStatus::Active]);

            $produce = ProductCategory::query()->create(['name' => 'Fresh Produce', 'status' => RecordStatus::Active]);
            $staples = ProductCategory::query()->create(['name' => 'Staples', 'status' => RecordStatus::Active]);
            $dairy = ProductCategory::query()->create(['name' => 'Dairy', 'status' => RecordStatus::Active]);

            $this->product($produce, $vat0, 'VEG-TOM', 'Tomatoes', '3.20', '5.50', '85.500', '20', null, '2000000000015', unit: 'kg');
            $this->product($produce, $vat0, 'FRU-BAN', 'Bananas', '4.00', '6.75', '40.250', '15', null, '2000000000022', unit: 'kg');
            $this->product($staples, $vat5, 'STP-RICE-BAS', 'Basmati Rice (loose)', '6.50', '9.95', '250', '50', null, '2000000000039', unit: 'kg');
            $this->product($staples, $vat5, 'STP-OIL-OLV1', 'Olive Oil 1L Bottle', '18.00', '27.50', '36', '10', null, '6291100000046');
            $this->product($dairy, $vat5, 'DRY-MILK', 'Fresh Milk (loose)', '3.10', '4.75', '60.000', '20', null, '2000000000053', unit: 'l');

            Customer::query()->create(['name' => 'Hassan Ali', 'mobile' => '+971551111111', 'status' => RecordStatus::Active]);
            Customer::query()->create(['name' => 'Karama Café', 'mobile' => '+971552222222', 'tax_id' => '100987654300003', 'notes' => 'Weekly bulk order', 'status' => RecordStatus::Active]);

            $this->greenOrders();
        });
    }

    private function seedPatel(PlatformUser $admin, SubscriptionPlan $plan): void
    {
        $tenant = $this->provisioning->provision([
            'business_name' => 'Patel Hardware',
            'business_code' => 'PATEL',
            'owner_name' => 'Kiran Patel',
            'email' => 'kiran@patelhardware.test',
            'mobile' => '9876511111',
            'city' => 'Ahmedabad', 'state' => 'Gujarat', 'country' => 'India',
            'currency_code' => 'INR',
            'tax_mode' => TaxMode::GstIndia->value,
        ], ['username' => 'owner', 'password' => self::PASSWORD], $plan, BillingCycle::Monthly, $admin, isDemo: true);

        // Payment recorded but NOT approved → stays "Pending payment" for the approval demo.
        $subscription = TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $tenant->id)->firstOrFail());
        $this->subscriptions->recordPayment($subscription, [
            'amount' => '999.000',
            'payment_method' => SubscriptionPaymentMethod::Cash,
            'payment_reference' => 'RCPT-0091',
            'payment_date' => now()->toDateString(),
            'notes' => 'Cash collected at office',
        ], $admin);
    }

    private function createActiveBusiness(PlatformUser $admin, SubscriptionPlan $plan, BillingCycle $cycle, array $business, string $amount, SubscriptionPaymentMethod $method, string $reference): Tenant
    {
        $tenant = $this->provisioning->provision($business, ['username' => 'owner', 'password' => self::PASSWORD], $plan, $cycle, $admin, isDemo: true);

        $subscription = TenantContext::bypass(fn () => Subscription::query()->where('tenant_id', $tenant->id)->firstOrFail());
        $payment = $this->subscriptions->recordPayment($subscription, [
            'amount' => $amount,
            'payment_method' => $method,
            'payment_reference' => $reference,
            'payment_date' => now()->toDateString(),
        ], $admin);
        $this->subscriptions->approvePayment($payment, $admin);

        $tenant->refresh();
        $tenant->forceFill(['setup_completed_at' => now()])->save();

        return $tenant;
    }

    private function employee(string $name, string $username, string $role, ?string $mobile = null, bool $isGuest = false): User
    {
        $user = new User([
            'name' => $name,
            'username' => $username,
            'mobile' => $mobile,
            'password' => self::PASSWORD,
            'status' => RecordStatus::Active,
        ]);
        $user->forceFill(['is_guest' => $isGuest, 'pin' => $isGuest ? '1234' : null])->save();
        $user->assignRole($role);

        return $user;
    }

    private function product(ProductCategory $category, TaxRate $tax, string $sku, string $name, string $cost, string $price, string $openingStock, string $minStock, ?string $hsn, string $barcode, string $unit = 'pcs'): Product
    {
        $product = Product::query()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $tax->id,
            'sku' => $sku,
            'name' => $name,
            'unit' => $unit,
            'hsn_code' => $hsn,
            'cost_price' => $cost,
            'selling_price' => $price,
            'minimum_stock' => $minStock,
            'status' => RecordStatus::Active,
        ]);

        ProductBarcode::query()->create([
            'product_id' => $product->id,
            'barcode' => $barcode,
            'barcode_type' => strlen($barcode) === 13 ? BarcodeType::Ean13 : BarcodeType::Other,
        ]);

        $this->inventory->opening($product, $openingStock);

        return $product;
    }
}
