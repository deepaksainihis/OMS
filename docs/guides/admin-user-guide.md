# Super Admin User Guide

The Super Admin portal (`https://<your-domain>/admin`) manages the whole platform: businesses, plans, subscriptions and payments. Businesses never see this portal.

There are two kinds of platform users:
- **Super Admin**: everything, including **approving payments**, platform settings, the activity log and system health.
- **Admin (support)**: can register businesses and **record** payments, but **cannot approve** them.

## 1. Dashboard
- **Counters**: businesses (active / pending / suspended), payments waiting for approval, active / grace / expired subscriptions, revenue this month and this year (approved payments).
- **Payments awaiting approval**: approve or reject directly from here.
- **Renewals due**: subscriptions ending within 15 days or already in their grace period, with *Renew* and *Extend* buttons.

## 2. Register a new business
*Businesses → Register business*
1. **Business details**: name, **business code** (employees type this to log in; letters, numbers and dashes; cannot be changed later), owner name, email, mobile, address.
2. **Settings**: currency (can be changed until the first order), tax mode (No tax / Standard VAT / GST India), GSTIN or VAT number, timezone, grace period (empty = platform default).
3. **Owner login**: username (default `owner`) and password. Give these, with the business code, to the owner.
4. **Plan**: plan and billing cycle.

The business is created as **Pending activation** with a subscription **Pending payment**. It cannot work until a payment is approved.

## 3. Record and approve a payment
1. *Payments → Record payment* (or *Record payment* on the business page).
2. Choose the business and subscription. Enter the amount, method (bank transfer, UPI, cash, cheque, other), reference (UTR / receipt no.) and date.
3. A **Super Admin** opens *Payments → Pending approval* and clicks **Approve** (or **Reject** with a reason).

On approval:
- **New business**: the subscription starts today; the business becomes Active.
- **Early renewal**: the new period starts when the current one ends (status *Scheduled*).
- **Renewal during the grace period**: continues from the old end date, so grace days are not free days.
- **Renewal after expiry**: starts on the approval date.

## 4. Subscriptions
*Subscriptions* has tabs: Active & grace, Pending payment, Expiring in 15 days, Expired. Actions per subscription:
- **Extend**: add days, e.g. goodwill (a reason is required).
- **Suspend / Resume**: pause one subscription.
- **Cancel**: ends it; business data is kept.
- **Renew / change plan** (on the business page): creates a new subscription waiting for payment. A **downgrade is refused** while the business uses more products or employees than the new plan allows.

## 5. Suspend a business
Business page → *More → Suspend business* (reason required). All its users are blocked immediately in the portal and the app, and see "Business suspended". This is separate from subscription expiry. *Reactivate business* restores access. Data is never deleted.

## 6. Plans
*Plans*: create or edit plans with billing cycles (monthly 30 days / yearly 365 days), prices, product and employee limits (empty = unlimited) and features (inventory, invoices, Excel export, product import, guest mode). Editing a plan **does not** change existing subscriptions; each subscription keeps a copy of its plan. Deactivate a plan to stop offering it. A plan can only be deleted if it was never used.

## 7. Platform settings (Super Admin)
Default grace period (days), subscription currency, platform timezone.

## 8. App releases
Upload the signed APK (version name such as 1.1.0, plus a version code that always increases) and release notes. The newest active release appears in every Business Portal under *Download app*. Never upload development (Wi-Fi) builds to production.

## 9. Activity log (Super Admin)
Every important action, with who, when and from which IP: business changes, suspensions, payments, sign-ins (including failed attempts), settings changes, exports, imports. Filter by business, action and date.

## 10. System health (Super Admin)
Shows whether the database, scheduler, backups and the last restore test are OK, free disk space, and the errors from the last 72 hours. Buttons: **Run backup now**, **Test restore**. Check it weekly. See [../backup-and-recovery.md](../backup-and-recovery.md).

## Good practice
- Use a strong, unique password. Restrict `/admin` to your office IP with `OMS_ADMIN_ALLOWED_IPS` if possible.
- Approve payments only after checking the bank or UPI reference.
- Give support staff the **Admin** role, not Super Admin.
