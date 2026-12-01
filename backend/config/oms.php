<?php

/*
|--------------------------------------------------------------------------
| OMS domain configuration
|--------------------------------------------------------------------------
| Static reference data that does not need database tables. Anything that
| the Super Admin or a business must be able to change lives in the DB
| (platform_settings / tenant_settings / subscription_plans) instead.
*/

return [

    // Shown in both portals while seeded demo data is in use.
    'demo_mode' => env('OMS_DEMO_MODE', false),

    // Production hardening (see docs/environment-config.md).
    'force_https' => env('OMS_FORCE_HTTPS', false),
    'admin_allowed_ips' => env('OMS_ADMIN_ALLOWED_IPS', ''),

    // Backups: where the mysql client lives (restore test) and the scratch DB used to verify restores.
    'mysql_bin_path' => env('OMS_MYSQL_BIN_PATH', ''),
    'restore_check_database' => env('OMS_RESTORE_CHECK_DATABASE', 'oms_restore_check'),

    /*
    | ISO 4217 currencies: code => [name, symbol, minor units (decimal places)].
    | Money is stored as DECIMAL(15,3) and rounded to the currency's minor units.
    */
    'currencies' => [
        'INR' => ['name' => 'Indian Rupee', 'symbol' => '₹', 'decimals' => 2],
        'USD' => ['name' => 'US Dollar', 'symbol' => '$', 'decimals' => 2],
        'EUR' => ['name' => 'Euro', 'symbol' => '€', 'decimals' => 2],
        'GBP' => ['name' => 'British Pound', 'symbol' => '£', 'decimals' => 2],
        'AED' => ['name' => 'UAE Dirham', 'symbol' => 'AED', 'decimals' => 2],
        'SAR' => ['name' => 'Saudi Riyal', 'symbol' => 'SAR', 'decimals' => 2],
        'QAR' => ['name' => 'Qatari Riyal', 'symbol' => 'QAR', 'decimals' => 2],
        'KWD' => ['name' => 'Kuwaiti Dinar', 'symbol' => 'KWD', 'decimals' => 3],
        'BHD' => ['name' => 'Bahraini Dinar', 'symbol' => 'BHD', 'decimals' => 3],
        'OMR' => ['name' => 'Omani Rial', 'symbol' => 'OMR', 'decimals' => 3],
        'NPR' => ['name' => 'Nepalese Rupee', 'symbol' => 'Rs', 'decimals' => 2],
        'LKR' => ['name' => 'Sri Lankan Rupee', 'symbol' => 'Rs', 'decimals' => 2],
        'BDT' => ['name' => 'Bangladeshi Taka', 'symbol' => '৳', 'decimals' => 2],
        'PKR' => ['name' => 'Pakistani Rupee', 'symbol' => 'Rs', 'decimals' => 2],
        'SGD' => ['name' => 'Singapore Dollar', 'symbol' => 'S$', 'decimals' => 2],
        'MYR' => ['name' => 'Malaysian Ringgit', 'symbol' => 'RM', 'decimals' => 2],
        'THB' => ['name' => 'Thai Baht', 'symbol' => '฿', 'decimals' => 2],
        'IDR' => ['name' => 'Indonesian Rupiah', 'symbol' => 'Rp', 'decimals' => 2],
        'PHP' => ['name' => 'Philippine Peso', 'symbol' => '₱', 'decimals' => 2],
        'JPY' => ['name' => 'Japanese Yen', 'symbol' => '¥', 'decimals' => 0],
        'CNY' => ['name' => 'Chinese Yuan', 'symbol' => '¥', 'decimals' => 2],
        'HKD' => ['name' => 'Hong Kong Dollar', 'symbol' => 'HK$', 'decimals' => 2],
        'KRW' => ['name' => 'South Korean Won', 'symbol' => '₩', 'decimals' => 0],
        'AUD' => ['name' => 'Australian Dollar', 'symbol' => 'A$', 'decimals' => 2],
        'NZD' => ['name' => 'New Zealand Dollar', 'symbol' => 'NZ$', 'decimals' => 2],
        'CAD' => ['name' => 'Canadian Dollar', 'symbol' => 'C$', 'decimals' => 2],
        'CHF' => ['name' => 'Swiss Franc', 'symbol' => 'CHF', 'decimals' => 2],
        'ZAR' => ['name' => 'South African Rand', 'symbol' => 'R', 'decimals' => 2],
        'NGN' => ['name' => 'Nigerian Naira', 'symbol' => '₦', 'decimals' => 2],
        'KES' => ['name' => 'Kenyan Shilling', 'symbol' => 'KSh', 'decimals' => 2],
        'EGP' => ['name' => 'Egyptian Pound', 'symbol' => 'E£', 'decimals' => 2],
        'TRY' => ['name' => 'Turkish Lira', 'symbol' => '₺', 'decimals' => 2],
        'BRL' => ['name' => 'Brazilian Real', 'symbol' => 'R$', 'decimals' => 2],
        'MXN' => ['name' => 'Mexican Peso', 'symbol' => 'MX$', 'decimals' => 2],
    ],

    /*
    | Selling units. allows_decimal=false units reject fractional quantities.
    */
    'units' => [
        'pcs' => ['label' => 'Pieces', 'allows_decimal' => false],
        'box' => ['label' => 'Box', 'allows_decimal' => false],
        'pack' => ['label' => 'Pack', 'allows_decimal' => false],
        'dozen' => ['label' => 'Dozen', 'allows_decimal' => false],
        'kg' => ['label' => 'Kilogram', 'allows_decimal' => true],
        'g' => ['label' => 'Gram', 'allows_decimal' => true],
        'l' => ['label' => 'Litre', 'allows_decimal' => true],
        'ml' => ['label' => 'Millilitre', 'allows_decimal' => true],
        'm' => ['label' => 'Metre', 'allows_decimal' => true],
    ],

    // Indian states / UTs used for the GST place-of-supply decision.
    'gst_states' => [
        'Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar',
        'Chandigarh', 'Chhattisgarh', 'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Goa',
        'Gujarat', 'Haryana', 'Himachal Pradesh', 'Jammu and Kashmir', 'Jharkhand', 'Karnataka',
        'Kerala', 'Ladakh', 'Lakshadweep', 'Madhya Pradesh', 'Maharashtra', 'Manipur', 'Meghalaya',
        'Mizoram', 'Nagaland', 'Odisha', 'Puducherry', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu',
        'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal',
    ],

    // Platform settings seeded on install (editable by the Super Admin).
    'platform_defaults' => [
        'default_grace_days' => '7',
        'platform_currency' => 'INR',
        'platform_timezone' => 'Asia/Kolkata',
    ],

    // Tenant settings created for every new business.
    'tenant_defaults' => [
        'prices_include_tax' => '0',
        'round_off' => '0',
        'max_line_discount_pct' => '100',
        'max_order_discount_pct' => '100',
        'guest_mode' => '0',
        'guest_max_discount_pct' => '0',
        'invoice_footer' => 'Thank you for your business!',
    ],

    /*
    | Tenant permissions (guard "web"). Roles are created per tenant from the
    | templates below, and owners can adjust them later.
    */
    'permissions' => [
        'dashboard.view',
        'products.view', 'products.create', 'products.update', 'products.delete',
        'categories.manage',
        'customers.view', 'customers.create', 'customers.update',
        'employees.view', 'employees.manage',
        'orders.view_own', 'orders.view_all', 'orders.create', 'orders.cancel', 'orders.export',
        'orders.apply_discount',
        'payments.create',
        'returns.create',
        'inventory.view', 'inventory.adjust',
        'invoices.view',
        'reports.view',
        'settings.manage',
        'subscription.view',
    ],

    'role_templates' => [
        'owner' => '*',
        'manager' => [
            'dashboard.view', 'products.view', 'products.create', 'products.update', 'categories.manage',
            'customers.view', 'customers.create', 'customers.update', 'employees.view',
            'orders.view_all', 'orders.create', 'orders.cancel', 'orders.export', 'orders.apply_discount',
            'payments.create', 'returns.create', 'inventory.view', 'inventory.adjust', 'invoices.view', 'reports.view',
        ],
        'sales_employee' => [
            'dashboard.view', 'products.view', 'customers.view', 'customers.create',
            'orders.view_own', 'orders.create', 'orders.apply_discount', 'payments.create', 'invoices.view',
        ],
        'stock_manager' => [
            'dashboard.view', 'products.view', 'products.create', 'products.update', 'categories.manage',
            'inventory.view', 'inventory.adjust',
        ],
        'guest' => [
            'products.view', 'customers.view', 'customers.create', 'orders.view_own', 'orders.create', 'payments.create',
        ],
    ],
];
