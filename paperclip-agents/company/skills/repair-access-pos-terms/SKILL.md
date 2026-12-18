---
name: repair-access-pos-terms
description: Use when a task mentions a Repair Access POS screen, menu, repair status, trade order, stock request, marketing screen or role, so you name things exactly as staff see them. Don't use for CRM-only or Super Admin-only tasks.
---

# Repair Access POS: screens and words staff see

Source: repair-access-pos repository, main branch 2823f88 (18 Dec 2026), plus Dot's training catalogue (17 Dec 2026). Many features exist in code but are switched off for a given shop. Treat this list as names to use, not proof that a screen is switched on. Always check the task's stated feature state.

## Roles
- **Owner**: runs the shop; only role that can use Manage Features, Website Management and Privacy Lock.
- **Manager**, **Cashier**, **Technician**: created by the owner in **Staff & Access** with **+ Add employee**.
- **Super Admin**: Repair Access platform staff (Taswar's side). Not a shop role.
- Owners, managers and Super Admin must use 2-step sign-in.

## Menus
- Retail starter menu: **Overview, Checkout, Repairs, Stock, Website Management, Marketing, Settings**.
- Trade starter menu: **Overview, Trade Orders, Stock, Website Management, Marketing, Settings**.
- Also: **Mailbox**, **Price grid**, **Manage features** (owner only).
- Overview shortcuts: **Stock In**, **Stock Out**, **Book Repair**. Top bar lookup finds product, SKU, barcode or IMEI.

## Repairs
- **Book a repair**: 3 steps (repairs, details, confirm).
- Statuses, in order: **Pending, Diagnosing, Waiting Approval, Waiting Parts, In Progress, Ready, Completed, Collected, Cancelled**.
- **Collected** only happens through **Quality check & handover**: QC pass, approval by a second person, and handover needs an issued invoice and full payment.
- **Repair pickup codes**: one-use code, expires, locks after 5 wrong tries; a new code cancels the old one.
- Repair quotations: accept, decline, expiry.

## Checkout and money
- **New sale**; payments: Cash, Card (recorded manually), Bank transfer, Split, Gift card, Loyalty points; **Complete & record sale**; receipts A4 or 80 mm.
- Till open/close and Z report.
- Returns: find receipt, return request, inspect, owner/manager approves, refund; item goes to Quarantine, Discard or Restock.
- **Device In / customer buyback** is held until an independent owner review.

## Stock and buying
- **Stock requests**: a branch asks the main branch (or a warehouse branch) for stock. Buttons: **New request, Approve, Send, Receive, Close without sending**, **Settle the delivery problem**. Stock in transit shows until the receiving branch confirms.
- **Supplier catalogue**: **Find a part**, **Price lists**.
- **Suppliers and purchase orders**: purchase orders, goods receiving, supplier returns. A saved draft is not an order sent.
- **Trade Orders** / "Your latest trade orders".
- Stock drafts: an agent hand-off can only create a draft that waits for staff review.

## Trade repairs
- Trade repair services: **Applications and accounts, Add trade repair service, Commission Settings, Case details, Case timeline, Evidence & attachments**.

## Website and chat
- **Live Chat Inbox**, **Chat settings**, **AI Chat Replies** (switch; off by default). Banner: "Repair Agent would like to reply to your website chats" asks the admin's permission.
- **Customer complaints & escalation**: register a complaint, assign to staff, Complaint SLA.

## Marketing
- **Marketing Studio**: **Connected accounts**, **Connect Google Ads**, **Save budget**, Marketing balance, social post previews and posts that wait for a decision (approve/reject).
- Marketing plans: **AI Plan, Human Plan, AI + Human Plan** (Business Growth Centre).
- Google Ads in staging can run on a fake (test) client. Never present test numbers as real results.

## Manage Features states
**On**, **Off**, **Outside your plan**, **Paused**. Switching a parent off can pause children (for example Loyalty points needs Checkout and Customer directory). Switching off keeps records.

## Plan
POS plan: £20 a month, 30 free days. Don't quote any other price unless the task gives it.
