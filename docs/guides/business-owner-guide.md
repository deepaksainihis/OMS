# Business Owner Guide

Your Business Portal: `https://<your-domain>/business`. Sign in with your **business code**, your **username / mobile / email** and your password.

## 1. First-time setup
After the first sign-in the dashboard shows **Finish setting up your business**. Open *Settings → Business settings* and check:
- **Currency**: choose carefully; it is locked after the first order.
- **Tax mode**: *No tax*, *Standard (VAT / Sales tax)* or *GST (India)*, plus your GSTIN / VAT number and **state** (for GST: customers from another state are charged IGST, the same state CGST + SGST).
- **Selling prices include tax** (MRP style) and **Round totals** (to whole rupees / dirhams).
- **Discount limits**: the maximum % an employee may give per item and per order.
- **Guest mode** (if your plan includes it): a shared PIN for staff without their own login. Guests can only take orders and payments.
- **Invoice footer** text.

*Settings → Tax rates*: GST rates (0/5/12/18/28 %) are created automatically for GST businesses. Add VAT rates yourself.

## 2. Products
*Catalog → Products → New*: name, **SKU** (unique), category, unit (pieces, box, kg, litre…; kg and litre allow decimals such as 1.250), purchase and selling price, tax rate, HSN code, low-stock alert level, one or more **barcodes / QR codes**, image, and **opening stock**.
- Stock changes **only** through *Adjust stock* (add, deduct, or set to a counted quantity, with a remark), sales, returns and cancellations. Every change is in *Catalog → Stock movements*.
- **Import / Export** (if your plan includes it): download the template, fill it in Excel, import. Rows are matched by SKU. If any row has an error, nothing is imported and you see each row's problem. An import never changes the stock of existing products.
- Your plan limits how many active products you can have (shown when the limit is reached).

## 3. Customers
*Sales → Customers*: name, mobile, email, address, **state and GSTIN** (for GST invoices to businesses). The customer page shows their total purchases and order history. *Walk-in Customer* is used for counter sales.

## 4. Employees and permissions
*Team → Employees → New*: name, username (must contain a letter), optional mobile and email (also usable to log in), role, password.

| Default role | Can do |
|---|---|
| Manager | Everything except settings and employees: products, stock, all orders, discounts, payments, returns, cancellations, exports, reports |
| Sales employee | Sell, give discounts within limits, take payments, see **only their own** orders |
| Stock manager | Products, categories and stock only |
| Guest (PIN) | Take orders and payments only |

*Team → Roles & permissions*: change what each role may do, or create your own roles. **Reset password** signs the employee out of the app on every phone. **Deactivate** blocks them immediately. Forgot-password requests from employees come to you; reset their password here.

## 5. Orders
Orders are created in the **Android app** and appear here immediately. *Sales → Orders*: tabs (Today, Payment due, With returns, Cancelled), filters (dates, customer, employee, status). On an order:
- **Invoice PDF**: GST / VAT tax invoice; past invoices never change, even if prices change later.
- **Record payment**: cash, cheque (number, bank, date; counts as paid once marked *Cleared*) or online (UPI / card / bank transfer with transaction reference). Split payments are allowed.
- **Return items**: pick quantities per item, whether they go **back to stock** (untick for damaged goods), and refund the customer. The refund is calculated automatically, including discounts and tax.
- **Cancel order**: only before any return; all stock comes back and paid money is refunded.
- **Export to Excel**: Order Summary + Order Items sheets for a date range.

## 6. Reports
*Sales → Reports*: net sales, orders, tax collected, discounts, returns, money collected and outstanding; sales by day, by employee, top products, **GST tax summary per rate** (for your GST filing) and payments by method. **Download Excel** for your accountant.

## 7. Subscription
*Settings → Subscription*: plan, period, status and payment history. To renew, pay the platform and share the payment reference with them; access continues after approval. If your subscription ends, you get a **grace period** (warning banner) before work is paused. Your data is never deleted.

## 8. The Android app
*Download app*: download the APK and share the **business code** shown there with your staff. See the [Android user guide](android-user-guide.md).

## 9. Activity log
*Settings → Activity log*: who did what and when (sign-ins, failed sign-ins, settings changes, returns, cancellations, imports, exports).

## Tips
- Set a sensible low-stock alert level; the dashboard lists products that need re-ordering.
- Review *Payment due* orders and pending cheques weekly.
- Never share your owner password; create employees instead.
