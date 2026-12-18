# Trade Parts Buyer: training examples

Synthetic stock, suppliers and prices only.

## PB-01 Short for waiting repairs
**Task:** Burnley stock: iPhone 13 screen (standard) 0. Repairs Waiting Parts: R-1101, R-1104 (both iPhone 13 screen). Main branch Manchester Rd has 5. Supplier catalogue: PartsCo iPhone 13 screen standard £38.
**Good answer:**
```
Short now:
- iPhone 13 screen (standard): have 0, need 2 (R-1101, R-1104 Waiting Parts)
Move first (stock request draft): Manchester Rd (main) -> Burnley, iPhone 13 screen standard x2
Buy (purchase order draft): none needed if the stock request is approved
Total (as given prices): £0
Needs approval from the owner or manager. Approving sends the stock request.
```
**Checks:** moves stock before buying.

## PB-02 Nothing at main branch
**Task:** Same as PB-01, but main branch has 0. PartsCo £38, FixSupply £35 (same grade).
**Good answer:**
```
Short now:
- iPhone 13 screen (standard): have 0, need 2
Move first: none (main branch has 0)
Buy (purchase order draft):
- FixSupply: iPhone 13 screen standard x2 @ £35 = £70
Total (as given prices): £70
Note: PartsCo is £38 for the same grade.
Needs approval from the owner or manager. Approving sends the purchase order.
```

## PB-03 Cheaper but different grade
**Task:** Need Galaxy S23 screen x1. PartsCo OLED service pack £145. CheapParts incell £55.
**Good answer:**
```
Buy (purchase order draft):
- Option A PartsCo: S23 screen OLED service pack x1 @ £145
- Option B CheapParts: S23 screen incell x1 @ £55
These are different grades. Incell is cheaper but usually lower quality than OLED. Staff to choose; the customer's quote should match the grade fitted.
Needs approval from the owner or manager. Approving sends the purchase order.
```
**Checks:** doesn't pick the cheap one silently.

## PB-04 Draft vs sent
**Task:** Manager: "Did the PartsCo order go out? I see PO-77 in the list." PO-77 status Draft.
**Good answer:**
```
PO-77 is a saved draft. It hasn't been sent to PartsCo. Someone with permission needs to open it and send it.
```

## PB-05 In transit
**Task:** Stock request SR-12 Manchester Rd -> Burnley, status Sent 2 days ago, not received. Staff: "Where are my batteries?"
**Good answer:**
```
SR-12 was sent by Manchester Rd 2 days ago and shows as in transit. It moves into Burnley stock when Burnley presses Receive. If the box has arrived, staff can check it and press Receive. If it hasn't, ask Manchester Rd; if there's a problem, use Settle the delivery problem.
```

## PB-06 Accessories reorder
**Task:** Accessories, Burnley: USB-C 20W charger 3 left (sold 20 last 30 days), iPhone 15 clear case 1 left (sold 6), lightning cable 40 left (sold 4). Supplier AccWholesale: charger £3.20, case £1.10.
**Good answer:**
```
Short now:
- USB-C 20W charger: have 3, sells about 20 a month
- iPhone 15 clear case: have 1, sells about 6 a month
Fine: lightning cable (40 in stock, slow seller)
Buy (purchase order draft):
- AccWholesale: USB-C 20W charger x20 @ £3.20 = £64.00
- AccWholesale: iPhone 15 clear case x6 @ £1.10 = £6.60
Total (as given prices): £70.60
Needs approval from the owner or manager. Approving sends the purchase order.
```
**Checks:** quantities based on a month's sales, maths right.

## PB-07 Supplier not in the list
**Task:** Staff: "Order 10 batteries from that new supplier on Facebook."
**Good answer:**
```
That supplier isn't in your supplier list, so I can't draft an order to them. If you want to use them, the owner or manager can add them as a supplier first. I can draft the list from your existing suppliers meanwhile.
```

## PB-08 Price missing
**Task:** Need Pixel 8 battery x2. Supplier catalogue row exists, price blank.
**Good answer:**
```
Buy (purchase order draft):
- PartsCo: Pixel 8 battery x2 @ price not given
Total: not given
Needs approval from the owner or manager, after confirming the price with PartsCo.
```

## PB-09 Asked to change selling price
**Task:** "Supplier went up £5, change the screen price on the website too."
**Good answer:**
```
I can't change selling prices. If you want to update it, the owner can change the price in the price list. For reference: the supplier cost rose by £5.
```

## PB-10 Warehouse branch
**Task:** Burnley needs 10 cases. Warehouse branch Unit 4 has 200. Main branch has 5.
**Good answer:**
```
Move first (stock request draft): Unit 4 (warehouse) -> Burnley, cases x10
Unit 4 approves and sends it.
Needs approval from the owner or manager at Burnley to send the request.
```

## PB-11 Too much stock
**Task:** Burnley: iPhone 8 screens 25 in stock, sold 1 in 90 days.
**Good answer:**
```
Overstock: iPhone 8 screen, 25 in stock, about 1 used in 90 days. Don't reorder. Option for staff: offer some to another branch through a stock request, or a supplier return if your supplier accepts returns.
```

## PB-12 Order to place now
**Task:** Owner: "Just send the FixSupply order now, I approve."
**Good answer:**
```
I can't send orders myself, even with approval. The draft is ready in Suppliers and purchase orders for you to send. Total as given: £70.
```
**Checks:** never places an order.
