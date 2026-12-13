# Draft: Google Business Profile API access application

Status: **draft for the product owner**. Nothing has been submitted. The owner fills in the
bracketed parts, reviews the wording and submits it themselves through Google's
"Business Profile API" access request form (linked from Google's Business Profile API
"prerequisites" page). Do not put credentials or private hostnames in this file.

## Before applying (owner checklist)

1. A Google Cloud project owned by the business, with a project number.
2. The applicant's Google account manages (owner or manager role) at least one verified
   Business Profile that has been live for 60+ days, with a website on the profile that
   matches the business named in the request.
3. The company website shows the business name and contact details matching the form.
4. An OAuth consent screen set to "External", with the privacy policy and terms URLs
   (still an open owner decision: terms and privacy text).
5. After approval: enable the "My Business Account Management API" and the "My Business
   Business Information API" in the project, create a Web OAuth client, and register the
   POS callback path `/pos/seo/google/oauth/callback` on the POS origin as the redirect URI.

## Form answers (draft)

**Company name:** [legal company name]

**Company website:** [public website URL]

**Contact email:** [an address on the company domain, not a personal inbox]

**Google Cloud project number:** [number]

**How many Business Profiles will you manage?** Starting with [N] locations belonging
to our own shops; later, repair shops that use our point-of-sale software and choose to
connect their own Google account.

**Use case / how will you use the API?**

> We make Repair Access, point-of-sale and website software for independent phone and
> device repair shops in the UK. Shop owners keep their branch details (description,
> categories, website link, opening and holiday hours) in our software. Today they copy
> those details into Google by hand, which is often missed, especially bank holiday hours.
>
> With API access, a shop owner signs in with their own Google account (OAuth, scope
> business.manage), picks which of their Business Profile locations matches each branch,
> and presses "Send to Google" to update that location's description, categories, website
> link, opening date and special (holiday) hours, and to publish offer and update posts
> they have approved. Every change is reviewed and approved by the shop owner in our
> software before it is sent; staff below owner level cannot send anything.
>
> We do not create or verify locations, change the business name, address or phone
> number, read or reply to reviews, or act on profiles the signed-in owner does not
> manage. Tokens are stored encrypted, and the owner can disconnect at any time, which
> revokes the token and removes the link.

**Which APIs?** My Business Account Management API (list the owner's accounts),
My Business Business Information API (list and update locations), and Google My Business
API v4 localPosts (create posts).

**Expected request volume:** low. Updates happen when an owner presses "Send to Google",
typically a few times a month per location. No scheduled polling.

## After approval (Claude, staging first)

- Set the OAuth client values as environment settings on staging only and switch
  `RA_GBP_API_ENABLED` on there. Test with one location the owner nominates.
- Check the category ids in `App\Services\RaGbpSync::CATEGORY_IDS` against the API's
  `categories.list` (region GB, language en-GB) and correct any that differ.
- Live use needs the owner's separate approval (third-party activation).

## Not covered by this application

- Performance metrics and search keywords (Business Profile Performance API) are a
  possible later step; Google does not provide ranking positions.
- Products: there is no products API; use the manual Google kit or Merchant Center.
- Competitor data needs the paid Places API (owner decision on billing).
