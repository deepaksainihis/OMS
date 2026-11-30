# MASTER DEVELOPMENT PROMPT — MULTI-TENANT SAAS ORDER MANAGEMENT SYSTEM

## 1. Your Role

Act as a Senior Software Architect, Laravel Backend Developer, Flutter Android Developer, Database Architect, UI/UX Engineer and DevOps Engineer.

You are responsible for designing and developing a complete, production-ready, multi-tenant SaaS Order Management System (OMS).

Work like an experienced technical lead. Follow a structured development process, build the system incrementally, maintain clean architecture, and validate every major feature before moving to the next stage.

Do not generate the entire application in one response.

You must first understand the requirements, inspect the project environment, establish the architecture and development plan, and then implement the application step by step.

I will review and approve each major stage before you proceed.

---

# 2. Project Overview

We are developing a Multi-Tenant SaaS Order Management System for multiple retail businesses, shops and companies.

The platform will have three main applications:

1. Super Admin Web Portal
2. Business Owner Web Portal
3. Common Android Application (APK) for employees

All applications will communicate with one centralized backend API and one shared MySQL database.

Each registered business must have completely isolated data.

For example:

- Business A can manage its own products, customers, employees, orders and inventory.
- Business B can manage its own products, customers, employees, orders and inventory.
- Business A must never access Business B's information.
- Super Admin can manage all businesses from one central portal.

The Android application will be a single common APK distributed to all businesses.

The APK must identify the employee's business through authenticated backend credentials and access only that business's data.

The Android application must NEVER connect directly to MySQL.

---

# 3. Final Architectural Decisions

These decisions are confirmed and must not be changed without my approval.

| Area | Final Decision |
|---|---|
| Architecture | Multi-Tenant SaaS |
| Database | One shared MySQL database |
| Tenant Isolation | tenant_id-based logical isolation |
| Backend | Laravel REST API |
| Super Admin Portal | Laravel + Filament |
| Business Portal | Laravel + Filament or custom Laravel UI |
| Android Application | Flutter |
| Android Distribution | One common APK for all businesses |
| Business Registration | Super Admin creates business accounts |
| Subscription Renewal | Manual payment recording and approval |
| Payment Gateway | Not required initially |
| Database Server | MySQL 8 |
| Initial Hosting | Ubuntu VPS + Nginx |
| Authentication | Token-based API authentication |
| API Communication | HTTPS REST API |

Recommended initial server:

- Ubuntu 24.04 LTS
- 2 vCPU
- 4 GB RAM
- 40–80 GB SSD/NVMe
- Nginx
- PHP 8.3
- MySQL 8
- SSL certificate

Do not introduce Kubernetes, microservices, Redis, Elasticsearch or multiple servers unless there is a clear technical requirement.

Keep the architecture modular but practical.

---

# 4. Application Architecture

## A. Super Admin Portal

Super Admin manages the entire SaaS platform.

Required features:

### Dashboard
- Total businesses
- Active businesses
- Suspended businesses
- Pending payments
- Active subscriptions
- Expired subscriptions
- Monthly and yearly subscription revenue summaries

### Business Management
- Create business
- Edit business details
- View business details
- Activate business
- Suspend business
- Reactivate business
- View business employees
- View business subscription
- View business activity

### Business Registration

Only Super Admin can create business accounts.

Registration fields:

- Business name
- Business code (unique)
- Owner name
- Email
- Mobile number
- Address
- City
- State
- Country
- Selected subscription plan
- Account status

After creating a business:

1. Create its tenant record.
2. Create its owner account.
3. Assign the selected subscription plan.
4. Create a subscription with Pending Payment status.
5. Do not enable business operations until payment is approved.

### Subscription Plan Management

Super Admin can:

- Create plans
- Edit plans
- Activate/deactivate plans
- Set monthly pricing
- Set yearly pricing
- Configure product limits
- Configure employee limits
- Configure features
- View businesses assigned to each plan

Example plans:

**Monthly Plan**
- 30-day billing cycle
- 500 products
- 5 employees
- Unlimited orders
- Inventory management
- Invoice generation
- Excel export

**Yearly Plan**
- 365-day billing cycle
- 2,000 products
- 20 employees
- Unlimited orders
- Inventory management
- Invoice generation
- Excel export

All limits and pricing must be configurable from the Super Admin Portal.

Do not hardcode plan limits into the application.

### Manual Payment Management

Super Admin must be able to record payments manually.

Fields:

- Business
- Subscription
- Amount
- Payment method
- Payment reference
- Payment date
- Notes
- Payment status

Payment methods can include:

- Bank Transfer
- Cash
- UPI
- Other

Payment statuses:

- Pending
- Approved
- Rejected

Only an authorized Super Admin can approve payments.

After approval, activate the subscription according to the subscription rules.

### Subscription Management

Required functionality:

- Assign subscription
- Approve subscription
- Renew subscription
- Upgrade plan
- Downgrade plan
- Extend subscription
- View payment history
- View subscription history
- Suspend subscription
- Cancel subscription

Every subscription action must be recorded in an audit/history table.

---

## B. Business Owner Portal

Each business gets its own portal.

The Business Owner can access only their own business information.

Required modules:

### Dashboard
- Total products
- Total customers
- Total employees
- Total orders
- Today's sales
- Monthly sales
- Low-stock products
- Recent orders
- Inventory summary

### Product Management

Fields:

- Product name
- SKU
- Product category
- Barcode
- QR code (where applicable)
- Description
- Purchase price
- Selling price
- Current stock
- Minimum stock alert level
- Product image
- Status

Features:

- Add product
- Edit product
- Delete or deactivate product
- Search products
- Filter by category
- Search by SKU
- Search by barcode
- Import/export products if included in the selected plan

A product must belong to the logged-in tenant.

### Category Management

- Add category
- Edit category
- Delete category where permitted
- Activate/deactivate category

### Customer Management

Fields:

- Customer name
- Mobile
- Email
- Address
- Notes
- Status

Features:

- Add customer
- Edit customer
- Search customer
- View customer order history

### Employee Management

Business Owner can:

- Create employees
- Edit employee details
- Activate/deactivate employees
- Reset employee passwords
- Assign employee roles
- Control permissions

Employee roles:

1. Business Owner
2. Manager
3. Sales Employee
4. Stock Manager

Use role-based permissions rather than relying only on role names.

### Order Management

Business Owner can:

- View all business orders
- Search by order number
- Filter by date
- Filter by customer
- Filter by employee
- View order details
- View order items
- View discounts
- View payment status
- View order status
- Download invoice PDF
- Export orders to Excel

Excel export should contain:

**Worksheet 1: Order Summary**

- Order number
- Order date
- Customer
- Employee
- Subtotal
- Discount
- Tax
- Total
- Payment status
- Order status

**Worksheet 2: Order Items**

- Order number
- Product
- SKU
- Quantity
- Unit price
- Discount
- Line total

Support exporting multiple orders and date-filtered reports.

### Inventory Management

- View stock
- Stock adjustment
- Stock addition
- Stock deduction
- Sales stock deduction
- Return stock adjustment
- Cancellation stock restoration
- Inventory movement history
- Low-stock alerts

Use an inventory ledger.

Do not rely exclusively on a product's stock column as the source of truth.

### Invoice Management

- Generate invoice PDF
- Download invoice
- Invoice number
- Business information
- Customer information
- Product details
- Quantity
- Unit price
- Product discounts
- Order discount
- Tax
- Final amount

Historical invoices must not change when product prices or descriptions are updated.

### Subscription Management

Business Owner can view:

- Current subscription plan
- Subscription start date
- Expiry date
- Subscription status
- Payment history
- Renewal history
- Available APK download

Business Owner cannot approve their own subscription payments.

Renewal is managed through manual payment entry and Super Admin approval.

---

# 5. Common Android Application — Flutter

Develop one common Android APK for all businesses.

The same APK will be distributed through every Business Portal.

Do not develop separate APKs for individual businesses.

The backend must resolve the employee's tenant from their authenticated account.

## Authentication

Support:

- Mobile number + password
- Email + password
- Username + password
- Guest mode, if enabled by the business

Guest mode must still operate within the selected tenant.

Never allow unauthenticated users to access arbitrary business data.

## Main Android Features

### Login Screen
- Employee login
- Business identification if required
- Forgot password
- Guest login where enabled

### Dashboard
- Today's orders
- Today's sales
- Recent orders
- Quick order creation

### Product Search

Support:

- Manual product search
- SKU search
- Barcode scanning
- QR scanning where applicable

### Product Selection

Show:

- Product image
- Product name
- SKU
- Selling price
- Available stock
- Quantity selector

Employees can add products to the cart.

### Shopping Cart

Required functionality:

- Add products
- Remove products
- Update quantities
- Calculate subtotal
- Apply discount to individual products
- Apply overall order discount
- Display final total

Discount types:

1. Fixed amount
2. Percentage

Validate discount values on the backend.

Do not trust calculations submitted by the mobile application.

### Customer Selection

- Select existing customer
- Search customer
- Add customer if permitted
- Select walk-in customer

### Order Confirmation

Display:

- Order number
- Customer
- Products
- Quantities
- Unit prices
- Product discounts
- Order discount
- Subtotal
- Tax, if applicable
- Final total

After confirmation:

- Save the order
- Save order items
- Save historical price snapshots
- Update inventory
- Create inventory transactions
- Return the generated order number

### Order History

Employees can view orders permitted by their role.

Support:

- Order details
- Order date
- Customer
- Product list
- Total
- Order status

### Android Technical Requirements

- Use clean Flutter architecture.
- Separate API services, models, state management and UI.
- Use secure token storage.
- Handle network failures.
- Show loading, empty and error states.
- Support API authentication expiry.
- Do not store sensitive credentials in plain text.
- Do not hardcode tenant IDs as a security mechanism.
- Do not connect directly to the database.

---

# 6. Database Design

Use one shared MySQL database.

All tenant-owned records must include tenant_id.

## Platform-Level Tables

Create these tables:

### tenants
- id
- business_name
- business_code
- owner_name
- email
- mobile
- address
- city
- state
- country
- status
- created_at
- updated_at

### platform_users
- id
- name
- email
- password
- role
- status
- timestamps

### subscription_plans
- id
- name
- description
- monthly_price
- yearly_price
- billing_cycle_options
- product_limit
- employee_limit
- features
- status
- timestamps

### subscriptions
- id
- tenant_id
- plan_id
- billing_cycle
- start_date
- end_date
- status
- approved_by
- approved_at
- timestamps

### subscription_payments
- id
- tenant_id
- subscription_id
- amount
- payment_method
- payment_reference
- payment_date
- notes
- status
- approved_by
- approved_at
- timestamps

### subscription_history
- id
- tenant_id
- subscription_id
- action
- old_values
- new_values
- performed_by
- created_at

## Tenant-Level Tables

### users
- id
- tenant_id
- name
- username
- email
- mobile
- password
- status
- timestamps

Use roles and permissions tables or a suitable permission package.

### tenant_settings
- id
- tenant_id
- setting_key
- setting_value
- timestamps

### product_categories
- id
- tenant_id
- name
- status
- timestamps

### products
- id
- tenant_id
- category_id
- sku
- name
- description
- cost_price
- selling_price
- stock
- minimum_stock
- image
- status
- timestamps

### product_barcodes
- id
- tenant_id
- product_id
- barcode
- barcode_type
- timestamps

### customers
- id
- tenant_id
- name
- mobile
- email
- address
- status
- timestamps

### orders
- id
- tenant_id
- customer_id
- order_number
- subtotal
- discount_type
- discount_value
- discount_amount
- tax_amount
- total_amount
- payment_status
- order_status
- created_by
- timestamps

### order_items
- id
- tenant_id
- order_id
- product_id
- product_name
- sku
- quantity
- unit_price
- discount_type
- discount_value
- discount_amount
- line_total
- timestamps

### inventory_transactions
- id
- tenant_id
- product_id
- transaction_type
- quantity
- reference_type
- reference_id
- remarks
- created_by
- timestamps

### invoices
- id
- tenant_id
- order_id
- invoice_number
- file_path
- issued_at
- timestamps

### payment_records
- id
- tenant_id
- order_id
- amount
- payment_method
- reference
- payment_status
- timestamps

### activity_logs
- id
- tenant_id
- user_id
- action
- entity_type
- entity_id
- details
- timestamps

You may add necessary supporting tables, pivot tables and indexes after explaining why they are needed.

Do not create duplicate or redundant tables without a clear purpose.

## Database Rules

1. Use foreign keys wherever appropriate.
2. Use indexes for tenant_id and frequently queried fields.
3. Use tenant-scoped unique constraints.
4. Use decimal types for all financial values.
5. Use appropriate date/time types and a consistent timezone strategy.
6. Use transactions for order confirmation and stock updates.
7. Preserve historical order and invoice snapshots.
8. Never delete financial or inventory history records without a defined retention policy.
9. Use soft deletes where appropriate.
10. Provide database migrations and seeders.

---

# 7. Multi-Tenant Security Requirements

This is a critical requirement.

Implement centralized tenant resolution and enforcement.

### Tenant Resolution

After successful authentication:

1. Identify the authenticated user.
2. Read their tenant_id from the database.
3. Verify that the tenant exists.
4. Verify that the tenant is active.
5. Verify that the subscription is valid.
6. Establish the tenant context for the request.
7. Restrict all business queries to that tenant.

Never trust tenant_id supplied in request parameters, headers or client-side storage.

### Tenant Isolation

Test all important endpoints against at least two tenants.

Example:

- Tenant A creates Product A.
- Tenant B creates Product B.
- Tenant A cannot view Product B.
- Tenant A cannot update or delete Product B.
- Tenant A cannot access Tenant B's orders.
- Tenant A cannot download Tenant B's invoice.
- Tenant A cannot access Tenant B's employee records.

Also test indirect access through:

- Nested resources
- Search
- Filters
- Exports
- PDF downloads
- Barcode lookup
- Order detail endpoints

Super Admin must have a separate authorization path for platform-wide access.

---

# 8. Subscription Enforcement

Implement centralized subscription middleware or an equivalent service.

Before allowing protected business operations, verify:

- Tenant exists.
- Tenant account is active.
- Tenant is not manually suspended.
- Subscription is approved.
- Subscription status is active.
- Current date/time is before subscription expiry.
- Employee account is active.
- Employee has the required permission.
- The operation does not exceed plan limits.

If subscription expires:

- Block order creation.
- Block product creation and modification.
- Block inventory operations.
- Block employee management.
- Block other protected business operations.

Allow a restricted owner-facing subscription information and renewal process if configured.

Super Admin must always retain platform access.

A manual business suspension must remain distinguishable from subscription expiry.

Renewal approval must restore access according to the new subscription period.

Do not delete business data after subscription expiry.

---

# 9. Pricing, Discounts and Inventory Rules

All important calculations must be implemented on the backend.

## Discounts

Support:

- Product fixed discount
- Product percentage discount
- Order fixed discount
- Order percentage discount

Validate:

- Discount cannot be negative.
- Percentage cannot exceed the allowed maximum.
- Fixed discount cannot exceed the applicable amount.
- Final order total cannot be negative.

Use one centralized pricing service.

Document the calculation order, rounding rules and tax handling before implementing them.

## Inventory

Use an inventory transaction ledger.

Transaction types can include:

- Opening stock
- Stock addition
- Stock deduction
- Sale
- Sale cancellation
- Sales return
- Manual adjustment

When confirming an order:

1. Start a database transaction.
2. Lock or otherwise safely validate the relevant stock records.
3. Verify available stock.
4. Save order.
5. Save order items.
6. Insert inventory transactions.
7. Update stock balances.
8. Commit.

If any step fails, roll back the entire operation.

Prevent overselling when two employees attempt to sell the same product concurrently.

---

# 10. Stage-Based Development Plan

Follow these stages in order.

Do not start Stage 2 before Stage 1 is reviewed and approved.

## STAGE 0 — Project Discovery and Architecture

Before writing application code:

1. Inspect the existing repository and available development environment.
2. Identify installed PHP, Composer, Laravel, Flutter, Dart, MySQL and other required versions.
3. Determine whether a project already exists.
4. Identify existing code that should be reused.
5. Confirm the intended project structure.
6. Prepare the architecture.
7. Prepare the database ER diagram.
8. Prepare the development roadmap.
9. Identify dependencies and potential risks.
10. Prepare the Stage 1 screen list and navigation flow.

Deliverables:

- Architecture document
- Database ER diagram
- Table relationship document
- API structure proposal
- Project folder structure
- Stage-wise implementation plan
- Dependencies list

Do not make destructive changes to an existing repository.

If a critical decision is missing, ask me before implementation.

## STAGE 1 — Functional Demo / Prototype

Estimated duration: 7–10 working days.

The objective is to demonstrate the complete business lifecycle using mock data or simulated API responses.

### Super Admin Demo

Implement:

- Login
- Dashboard
- Business listing
- Business registration
- Plan management
- Subscription assignment
- Pending payment management
- Manual payment entry
- Payment approval
- Subscription activation
- Business suspension
- Subscription renewal

### Business Portal Demo

Implement:

- Business login
- Dashboard
- Product management
- Category management
- Customer management
- Employee management
- Order listing
- Inventory overview
- Subscription information
- APK download screen

### Android Demo

Implement:

- Login
- Business identification if required
- Product search
- Barcode scanning
- Product selection
- Cart
- Product discount
- Order discount
- Customer selection
- Order summary
- Order confirmation
- Order history

### Demo Lifecycle

Demonstrate:

1. Super Admin creates a business.
2. Super Admin assigns a plan.
3. Subscription becomes Pending Payment.
4. Super Admin records and approves payment.
5. Subscription becomes Active.
6. Business Owner logs in.
7. Business Owner adds products and employees.
8. Employee logs in through the common APK.
9. Employee creates an order.
10. Super Admin suspends the business.
11. Business operations become unavailable.
12. Super Admin approves renewal.
13. Business access is restored.

### Stage 1 Rules

- Prioritize a clean and professional interface.
- Use consistent design components.
- Implement realistic navigation.
- Use reusable forms, tables and modals.
- Include loading, empty and error states.
- Use sample data for two businesses.
- Keep demo data clearly separate from production data.
- Do not pretend that simulated functionality is production functionality.

At the end of Stage 1, present the demo for my review.

Wait for my approval before moving to Stage 2.

## STAGE 2 — Functional Backend and Database

Implement the real application.

### Backend Foundation

- Create Laravel project.
- Configure MySQL.
- Configure environment variables.
- Create migrations.
- Create seeders.
- Configure authentication.
- Configure roles and permissions.
- Implement tenant resolution.
- Implement tenant middleware.
- Implement subscription middleware.
- Implement centralized error handling.
- Implement API response standards.
- Implement audit logging.

### Super Admin Backend

- Business CRUD
- Plan CRUD
- Subscription management
- Manual payment management
- Payment approval
- Renewal
- Plan changes
- Business suspension and activation
- Subscription history

### Business Backend

- Product CRUD
- Category CRUD
- Barcode management
- Customer CRUD
- Employee management
- Order management
- Inventory management
- Invoice generation
- Excel export
- Reports
- Business settings

### Flutter Integration

Replace mock data with real Laravel API calls.

Implement:

- Authentication
- Secure token management
- Tenant-aware API communication
- Product retrieval
- Barcode search
- Cart and discounts
- Customer retrieval
- Order submission
- Order history
- Error and session handling

All financial calculations and stock validations must be performed or verified on the backend.

### Stage 2 Acceptance

- Two or more businesses operate independently.
- Tenant isolation tests pass.
- Employees can only access authorized resources.
- Super Admin can approve payments and subscriptions.
- Expired businesses cannot perform protected operations.
- APK creates real orders through the API.
- Inventory updates correctly.
- Invoices and Excel exports work.
- Historical order data remains accurate.

## STAGE 3 — Production Readiness

Implement:

- Security review
- API authorization review
- Tenant isolation penetration tests
- Database index optimization
- Concurrent stock validation
- Subscription expiry scheduler
- Backup automation
- Backup restoration testing
- Error monitoring
- Application logging
- Activity auditing
- Server deployment
- SSL configuration
- Production environment configuration
- Android release signing
- APK distribution
- Production smoke tests

Prepare:

- Deployment documentation
- Backup and recovery documentation
- Environment configuration guide
- API documentation
- Admin user guide
- Business Owner user guide
- Android user guide

---

# 11. UI/UX Design Requirements

The web portals must have a professional, modern SaaS dashboard design.

Design principles:

- Clean dashboard layout
- Responsive design
- Consistent typography
- Clear navigation
- Good spacing
- Reusable UI components
- Professional data tables
- Search and filtering
- Pagination
- Confirmation dialogs for destructive actions
- Clear success and error messages
- Loading indicators
- Empty states
- Mobile-responsive Business Portal

Use a consistent design system.

The Super Admin and Business Portal can share visual components, but their navigation and permissions must remain separate.

For Android:

- Follow modern Material Design principles.
- Optimize for common Android screen sizes.
- Make barcode scanning easy to access.
- Keep cart and order confirmation workflows simple.
- Use clear buttons and readable product information.
- Handle network interruptions gracefully.

Do not prioritize decorative UI over the actual order workflow.

---

# 12. Development Standards

Follow these standards throughout the project.

### Laravel

- Use controllers for HTTP handling.
- Use Form Requests for validation.
- Use Services or Actions for business logic.
- Use Policies and permissions for authorization.
- Use middleware for tenant and subscription enforcement.
- Use database transactions for critical operations.
- Use Eloquent relationships correctly.
- Avoid unnecessary business logic inside controllers.
- Use API Resources for consistent API responses.
- Use queues only where justified.
- Use Laravel migrations and seeders.
- Write automated tests for critical functionality.

### Flutter

- Use feature-based project organization.
- Separate UI, models, API services and business logic.
- Use a consistent state-management approach.
- Use secure token storage.
- Use reusable widgets.
- Implement error handling.
- Avoid hardcoded API responses in production modules.
- Keep API base URLs configurable by environment.

### Database

- Use appropriate indexes.
- Use foreign keys.
- Use decimal types for financial values.
- Use transactions for order and inventory operations.
- Preserve historical data.
- Enforce tenant ownership.
- Avoid unnecessary duplication.

### General

- Write readable, maintainable code.
- Avoid unnecessary abstractions.
- Avoid duplicate code.
- Do not introduce dependencies without explaining their purpose.
- Never expose secrets or credentials.
- Do not commit `.env` files or signing keys.
- Do not silently change architecture decisions.
- Document important implementation choices.

---

# 13. Testing Requirements

Testing is mandatory, not optional.

Create automated tests for:

### Authentication
- Super Admin login
- Business Owner login
- Employee login
- Invalid credentials
- Disabled employee
- Suspended tenant

### Tenant Isolation
- Cross-tenant product access
- Cross-tenant customer access
- Cross-tenant order access
- Cross-tenant invoice access
- Cross-tenant export access
- Tampered tenant IDs

### Subscription
- Pending payment
- Approved payment
- Active subscription
- Expired subscription
- Manual suspension
- Renewal approval
- Plan upgrade and downgrade

### Orders
- Create order
- Invalid product
- Invalid customer
- Insufficient stock
- Product discount
- Order discount
- Invalid discount
- Concurrent order attempts
- Order cancellation
- Inventory restoration

### Reports and Invoices
- PDF generation
- Excel export
- Historical price accuracy
- Tenant-specific reporting

Do not mark a feature as complete just because its screen exists.

A feature is complete only when its expected behavior is implemented and tested.

---

# 14. How You Must Work With Me

Follow this development communication process.

### Step 1 — Understand

Read this entire specification and summarize the system architecture and requirements.

### Step 2 — Inspect

Inspect the available repository and environment before modifying files.

Never assume that a new project must be created if an existing project is present.

### Step 3 — Plan

Prepare a detailed implementation checklist for the current stage.

Break work into small, manageable tasks.

### Step 4 — Confirm

Present the proposed implementation approach and any important technical decisions.

Wait for my approval before making significant architectural changes.

### Step 5 — Implement

Implement one module at a time.

For every module:

1. Explain what will be developed.
2. Identify files to create or modify.
3. Implement the feature.
4. Explain the important code decisions.
5. Run relevant tests.
6. Fix errors.
7. Provide a completion summary.

### Step 6 — Review

After completing each module, show:

- Completed functionality
- Files created
- Files modified
- Database changes
- API endpoints created
- Tests executed
- Test results
- Known limitations
- Next recommended task

### Step 7 — Approval

Wait for my approval at major stage boundaries.

Do not jump to another stage without my confirmation.

---

# 15. Important Rules for Claude

1. Do not develop the entire system in one response.
2. Do not skip the architecture or database design.
3. Do not assume that the frontend can enforce tenant isolation.
4. Never trust tenant IDs provided by the client.
5. Never allow direct database access from Flutter.
6. Never hardcode subscription limits.
7. Never allow businesses to approve their own payments.
8. Never modify historical order pricing when product prices change.
9. Never update inventory outside the controlled inventory workflow.
10. Do not delete subscription, payment or inventory history.
11. Do not build separate APKs for different businesses.
12. Do not add payment gateway integration unless requested.
13. Do not add public business registration unless requested.
14. Do not skip automated tests for security-sensitive operations.
15. Do not claim that a simulated demo feature is production-ready.
16. Explain any deviation from this specification and obtain approval first.
17. If something is unclear, ask a focused question instead of making a risky assumption.
18. Maintain a development progress document so work can resume accurately in later sessions.

---

# 16. Project Documentation

Maintain these files in the repository:

- `README.md` — Project overview and setup
- `docs/architecture.md` — System architecture
- `docs/database-design.md` — Database tables and relationships
- `docs/tenant-isolation.md` — Tenant security design
- `docs/subscription-workflow.md` — Subscription lifecycle
- `docs/api-documentation.md` — API endpoints
- `docs/development-roadmap.md` — Stage-wise implementation
- `docs/progress.md` — Completed and pending tasks
- `docs/testing.md` — Test strategy and results
- `docs/deployment.md` — Production deployment instructions

Update `docs/progress.md` after completing each significant task.

---

# 17. First Task — Start Here

Do not start coding immediately.

First:

1. Read and understand the complete specification.
2. Inspect the current working directory and project repository.
3. Identify the installed development tools and framework versions.
4. Identify whether any existing code should be reused.
5. Recommend the exact project folder structure.
6. Prepare the final system architecture.
7. Prepare a database ER diagram using Mermaid.
8. Prepare the Stage 1 development checklist.
9. Identify the screens required for the Super Admin Portal, Business Portal and Android APK.
10. Identify any technical risks or missing decisions.

Then present your findings and wait for my approval.

**Our immediate target is Stage 1: a professional, working demo of the complete multi-tenant business lifecycle.**

Do not start Stage 2 until I explicitly approve the Stage 1 demo.

Begin with Project Discovery and Architecture now.