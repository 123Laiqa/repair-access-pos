# Draft words: who has a login at each shop (31 Dec 2026)

**Draft for the owner to read. Not live. A solicitor should check these words before they go live.**

Super Admin can read them in place, marked, at `/terms?draft=1` and `/privacy?draft=1` once the code is released.
Nobody else sees them until `RA_LEGAL_SUPPORT_ACCESS=true`.

## Terms

**Section 3, Your account (new line)**

> We record who has a login at your shop: their name, email address, branches and access level (owner, manager or staff). We use this to know who we are supporting, as section 13 explains. Please tell your staff that we hold it.

**Section 13, Availability and support (new paragraph)**

> When someone contacts us about your shop, we check our record of logins and access levels to see who they are. We discuss everything about a shop with its owner. We give other staff, including managers, limited help: with errors and with using the POS. We do not discuss payments, your plan or other people's logins with them, unless they are your shop's contact for payments, when we may discuss what is due. We do not discuss your account with anyone we do not recognise. Keep your staff's logins and access levels up to date, because we rely on them.

## Privacy policy

**What we collect (new line)**

> **Who has a login at each shop:** the name, email addresses, shop, branches and access level (owner, manager or staff) of everyone with a login, and whether the login is still in use. This is copied to the customer system our support team uses. Passwords, sign-in codes and authenticator details are never copied there.

**Why we use it (new line)**

> To know who we are supporting. When someone contacts us, we check which shops they have a login at and their access level, so that we discuss a shop's account only with the right people (our legitimate interests, and those of the shop).

**How long we keep it (new line)**

> Our support team's record of who has a login: while the login is in use, and for about 90 days after it is removed. We keep it for longer if that person is also one of our contacts for the shop, for example for payments.

## For the solicitor

1. Is "legitimate interests" the right basis for staff who never signed up with us themselves?
2. Is asking the shop to tell its staff enough, or must we tell them ourselves?
3. Is 90 days after a login is removed reasonable?
4. Terms section 17 promises 30 days' notice by email of changes. Does this change need it?

## Before going live

- If the owner decides managers get full help, change "including managers" in section 13 and set `CRM_SUPPORT_MANAGERS=full` in the CRM.
- Put the words live first, then start sending logins to the CRM.
