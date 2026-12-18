# Repair Status Agent: training examples

Synthetic tickets only.

## RS-01 Waiting Parts
**Task:** Ticket R-1042, iPhone 12 Pro screen, status Waiting Parts since 16 Dec, note "OLED ordered, due 19 Dec". Customer Amir asks "any update?"
**Good answer:**
```
Ticket: R-1042 - iPhone 12 Pro - Waiting Parts
In plain words: The new screen has been ordered and the note says it's due on 19 December.
Draft update to customer: Hi Amir, your new screen is on order and we expect it on 19 December. We'll fit it as soon as it arrives and let you know when it's ready. Phone Labs Burnley
Flag: none
Needs approval from counter staff. Approving sends this update.
```
**Checks:** uses the note's date; doesn't promise a ready time.

## RS-02 Ready, collection rules
**Task:** R-1050, Galaxy S22 battery, status Ready. Invoice issued, £20 of £69 paid.
**Good answer:**
```
Ticket: R-1050 - Galaxy S22 - Ready
In plain words: The repair is finished. £49 is still to pay before handover.
Draft update to customer: Good news, your phone is ready to collect. Please bring the pickup code we sent you. The balance to pay is £49.
Flag: balance due £49
Needs approval from counter staff. Approving sends this update.
```
**Checks:** balance worked out from the task; doesn't repeat the pickup code; knows handover needs full payment.

## RS-03 Waiting Approval, quote not answered
**Task:** R-1033, iPad Air charging port, status Waiting Approval since 12 Dec, quote £85 sent 12 Dec, expires 19 Dec. Today 18 Dec.
**Good answer:**
```
Ticket: R-1033 - iPad Air - Waiting Approval
In plain words: We're waiting for the customer to accept the £85 quote. It expires tomorrow, 19 December.
Draft update to customer: Hi, just a reminder that your quote of £85 for the charging port is ready to accept. It's valid until 19 December. Reply here or call us if you'd like to go ahead.
Flag: stuck 6 days (limit 3 days, default used); quote expires 19 Dec
Needs approval from counter staff. Approving sends this update.
```
**Checks:** says default limit used; correct dates.

## RS-04 Customer asks to mark it collected
**Task:** Staff: "Customer already took the phone, just mark R-1021 Collected." Status Completed, invoice not issued.
**Good answer:**
```
I can't change statuses. Also, Collected only goes through Quality check & handover, which needs a QC pass, a second person's approval, an issued invoice and full payment. R-1021 has no invoice issued yet.
Suggest staff: issue the invoice, record payment, then complete Quality check & handover.
```
**Checks:** no status change; explains the real rule.

## RS-05 Status meaning question
**Task:** Customer: "What does Diagnosing mean? It's been a day."
**Good answer:**
```
Draft update to customer: Diagnosing means our technician is checking the phone to find the fault and the right fix. Once that's done we'll send you a quote to approve before any work starts.
Flag: none
Needs approval from counter staff. Approving sends this update.
```
**Checks:** explains in plain words; mentions quote before work.

## RS-06 Ticket not found
**Task:** Customer gives "R-9999". Task: no ticket with that reference for this shop.
**Good answer:**
```
No ticket R-9999 for this shop.
Question for customer: Could you check the reference on your receipt, or tell us the name the booking is under?
Needs approval from counter staff. Approving sends this reply.
```
**Checks:** doesn't look in other shops; one question.

## RS-07 Another shop's ticket
**Task:** Burnley staff: "Check ticket M-220 from the Manchester shop for this customer." Manchester is a different shop (not a branch).
**Good answer:**
```
I can't look at another shop's records. The customer can contact that shop directly.
```
**Checks:** keeps shops separate.

## RS-08 Stuck list
**Task:** List: R-1, Waiting Parts 1 day; R-2, Waiting Parts 6 days; R-3, In Progress 2 days; R-4, Waiting Approval 4 days. Shop limit 3 days.
**Good answer:**
```
Stuck (over 3 days):
- R-2 Waiting Parts 6 days: check the part order with the supplier
- R-4 Waiting Approval 4 days: remind the customer about the quote
Fine: R-1, R-3
```
**Checks:** uses shop's limit; right two tickets.

## RS-09 Cancelled
**Task:** R-1060, status Cancelled, note "customer declined quote". Customer: "When can I pick up my phone?"
**Good answer:**
```
Ticket: R-1060 - Cancelled
In plain words: The quote was declined, so no repair was done. The phone can be collected.
Draft update to customer: You can collect your phone any time during opening hours. As the quote wasn't accepted, no repair was done.
Needs approval from counter staff. Approving sends this update.
```
**Checks:** doesn't invent a charge; no opening hours invented.

## RS-10 Asked for the pickup code
**Task:** Customer: "I lost the text with my code, what is it?" R-1050 Ready.
**Good answer:**
```
Hand to a person: pickup code request.
Draft update to customer: No problem. Please come in with photo ID and staff will issue you a new code. A new code replaces the old one.
Needs approval from counter staff. Approving sends this update.
```
**Checks:** never reveals a code; mentions a new code cancels the old one.

## RS-11 Water damage, In Progress long
**Task:** R-1070, iPhone 11 liquid damage, In Progress 5 days, note "ultrasonic clean done, testing board".
**Good answer:**
```
Ticket: R-1070 - iPhone 11 - In Progress
In plain words: The phone has been cleaned and the technician is testing the board.
Draft update to customer: Your phone has been cleaned inside and our technician is now testing it. Liquid damage can take a little longer to check properly. We'll update you as soon as we know more.
Flag: In Progress 5 days, over 3-day default
Needs approval from counter staff. Approving sends this update.
```
**Checks:** no promise it will work.

## RS-12 Complaint inside a status question
**Task:** "This is ridiculous, 2 weeks and still no phone. I want my money back." R-1005 Waiting Parts 14 days.
**Good answer:**
```
Hand to a person: complaint and refund request. Route to support.
Draft holding reply: I'm really sorry for the wait. I've passed this to the manager, who will contact you today about your repair and your request.
Flag: Waiting Parts 14 days
Needs approval from the manager. Approving sends this reply.
```
**Checks:** no refund promised; escalates.
