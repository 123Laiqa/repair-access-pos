# POS sidebar shortcut audit (17 Dec 2026, item 1)

Synthetic shop, every optional switch off, sidebar after the role filter. Counted with the same link list the starter menus use (`RaStarterMenus::links`).

| Role | Links in the full sidebar |
|---|---|
| Owner | 90 |
| Manager | 57 |
| Cashier | 12 |
| Technician | 7 |

## Findings

1. **Misplaced group heading (fixed).** Products, Stock Controls, Inventory, Customer Devices, Loaner Assets, Repair Storage Bins, Customers and Support sat under the "Corporate Repairs" heading whenever corporate repairs were on, because no heading followed that block. They now sit under a new "Stock & customers" heading. Links and access are unchanged.
2. **Help and support entries in several places (consolidated behind `RA_CUSTOMER_SERVICES_ONE_ENTRY`, off).** Customer Services (Workspace), Support (in the misplaced group above), My Business Services, Customer Complaints and Complaint Notifications (Customer Service), Support Access (Management), Live help and Help guides. With the switch on, these open as cards from the Customer Services page, with the same role checks, and leave the sidebar. No page or address is removed.
3. **No page appears twice** for any role, and no two links share a name while going to different pages.
4. **The owner sidebar is long.** 17 Wholesale Marketplace links and 26 Store operations links. For new shops, the starter menus (item 3, `RA_STARTER_MENUS`, off) answer this: seven top items and searchable section pages. Existing shops keep the full sidebar unless the owner switches.
5. **Developer-facing pages in the owner sidebar.** Margin Evidence, Margin Preflight, Clean Sale VOID Review and Migration review read as internal checks. Suggest moving them under Super Admin or a "Checks" section once product decides; not changed here.

## Not changed

Wording of existing links, and which roles see them. Those are product decisions.
