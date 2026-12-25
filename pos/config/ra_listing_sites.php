<?php

/*
 * The places a phone shop can be listed (owner's list, 25 Dec 2026). National is the same for every shop; local is by town and only
 * for towns a person has checked. 'saved' keeps the name older entries were saved under. Costs and limits were read on each site on
 * 25-26 Dec 2026, so look at them again about every six months. The POS never opens, reads or fills in these sites itself.
 */
return [
    'national' => [
        'google' => ['name' => 'Google Maps', 'saved' => 'Google Business Profile', 'web' => 'https://www.google.com/maps', 'join' => 'https://www.google.com/intl/en_uk/business/', 'cost' => 'Free.', 'tip' => 'One profile for each shop customers can visit.'],
        'apple' => ['name' => 'Apple Maps', 'saved' => 'Apple Business Connect', 'web' => 'https://business.apple.com', 'join' => 'https://business.apple.com', 'cost' => 'Free.', 'tip' => 'Look for your shop in Maps on an iPhone first. Apple asks for proof of your address.'],
        'bing' => ['name' => 'Bing Places', 'web' => 'https://www.bing.com/maps', 'join' => 'https://www.bing.com/forbusiness', 'cost' => 'Free.', 'tip' => 'You can copy your details across from Google.'],
        'facebook' => ['name' => 'Facebook Page', 'saved' => 'Facebook page', 'web' => 'https://www.facebook.com', 'join' => 'https://www.facebook.com/pages/create', 'cost' => 'Free.', 'tip' => 'You need a Facebook account.'],
        'trustpilot' => ['name' => 'Trustpilot', 'web' => 'https://uk.trustpilot.com', 'join' => 'https://signup.business.trustpilot.com/create-account', 'cost' => 'Pick the free plan.', 'tip' => 'Your shop needs a website to join.'],
        'yell' => ['name' => 'Yell', 'web' => 'https://www.yell.com', 'join' => 'https://www.yell.com/free-listing/', 'cost' => 'Pick the free listing.', 'tip' => 'They may ring you to sell extras. You can say no.'],
        'threebestrated' => ['name' => 'ThreeBestRated', 'web' => 'https://threebestrated.co.uk', 'join' => 'https://threebestrated.co.uk/submit-business?reason=new', 'cost' => 'Free.', 'tip' => 'They pick three shops in each town. Have your prices, five facts and three photos ready.', 'button' => 'Apply'],
        'yelp' => ['name' => 'Yelp', 'web' => 'https://www.yelp.co.uk', 'join' => 'https://business.yelp.com', 'cost' => 'Pick the free listing.', 'tip' => 'Their staff look at new listings first.'],
        'nextdoor' => ['name' => 'Nextdoor', 'web' => 'https://nextdoor.co.uk', 'join' => 'https://nextdoor.co.uk/create-business', 'cost' => 'Free. Adverts cost extra.'],
        'phonerepair' => ['name' => 'PhoneRepair.co.uk', 'web' => 'https://www.phonerepair.co.uk', 'join' => 'https://www.phonerepair.co.uk/join', 'cost' => 'Pick the free listing.', 'tip' => 'They check each shop before it shows.'],
        'mobilephonesaround' => ['name' => 'Mobile Phones Around', 'web' => 'https://www.mobilephonesaround.co.uk', 'join' => 'https://www.mobilephonesaround.co.uk/pages/signup', 'cost' => 'Pick the free listing.', 'tip' => 'The free one has no link to your website.'],
        'phonerepaircompare' => ['name' => 'Phone Repair Compare', 'web' => 'https://www.phonerepaircompare.co.uk', 'join' => 'https://www.phonerepaircompare.co.uk/free-phone-repair-shop-signup', 'cost' => 'Free.'],
        'repairprice' => ['name' => 'RepairPrice', 'web' => 'https://www.repairprice.co.uk', 'join' => 'https://www.repairprice.co.uk/signup', 'cost' => 'No price is shown, so ask before you join.', 'tip' => 'They send you people asking for a repair price.'],
        'wepairs' => ['name' => 'Wepairs', 'web' => 'https://wepairs.co.uk', 'join' => 'https://wepairs.co.uk/portal/signup/', 'cost' => 'No price is shown, so ask before you join.', 'tip' => 'They look at each shop before it shows.'],
        'newphonerepairs' => ['name' => 'New Phone Repairs', 'web' => 'https://www.newphonerepairs.com', 'join' => 'https://www.newphonerepairs.com/submit-store', 'cost' => 'No price is shown, so check before you send it.'],
        'hotfrog' => ['name' => 'Hotfrog', 'web' => 'https://www.hotfrog.co.uk', 'join' => 'https://www.hotfrog.co.uk/admin/add', 'cost' => 'No price is shown, so check before you send it.'],
        'freeindex' => ['name' => 'FreeIndex', 'web' => 'https://www.freeindex.co.uk', 'join' => 'https://www.freeindex.co.uk/signup.htm', 'cost' => 'Pick the free listing.', 'tip' => 'Choose the group called Smartphone Repair.'],
        'cylex' => ['name' => 'Cylex UK', 'saved' => 'Cylex', 'web' => 'https://www.cylex-uk.co.uk', 'join' => 'https://www.cylex-uk.co.uk/register-company', 'cost' => 'Pick the free listing.', 'tip' => 'They may send a code to your phone.'],
        'foursquare' => ['name' => 'Foursquare', 'web' => 'https://foursquare.com', 'join' => 'https://foursquare.com/products/business-listings/', 'cost' => 'Free.', 'tip' => 'Many other apps show what is on Foursquare.'],
        'brownbook' => ['name' => 'Brownbook', 'web' => 'https://www.brownbook.net', 'join' => 'https://www.brownbook.net/add-business', 'cost' => 'Free.'],
        'cybo' => ['name' => 'Cybo', 'web' => 'https://www.cybo.com', 'join' => 'https://www.cybo.com/add-business', 'cost' => 'Free.', 'tip' => 'Search for your shop first. It may be there already.'],
        'fyple' => ['name' => 'Fyple', 'web' => 'https://www.fyple.co.uk', 'join' => 'https://www.fyple.co.uk/addcompany/addcompany/', 'cost' => 'Free.'],
        'misterwhat' => ['name' => 'MisterWhat', 'web' => 'https://www.misterwhat.co.uk', 'join' => 'https://www.misterwhat.co.uk', 'cost' => 'Free.', 'tip' => 'Press Sign up on their first page.'],
        'opendi' => ['name' => 'Opendi UK', 'web' => 'https://www.opendi.co.uk', 'join' => 'https://service.opendi.co.uk/listings', 'cost' => 'Free.', 'tip' => 'Write at least 140 letters about your shop.'],
        'uksbd' => ['name' => 'UK Small Business Directory', 'web' => 'https://www.uksmallbusinessdirectory.co.uk', 'join' => 'https://www.uksmallbusinessdirectory.co.uk/advertising/2019.php', 'cost' => 'Pick the free listing.'],
        'thebusinesslisting' => ['name' => 'The Business Listing', 'web' => 'https://www.thebusinesslisting.co.uk', 'join' => 'https://www.thebusinesslisting.co.uk/add-listing/', 'cost' => 'Pick the free listing.', 'tip' => 'It can take 30 days to show.'],
        'localpage' => ['name' => 'Local Page UK', 'web' => 'https://localpage.uk', 'join' => 'https://localpage.uk/vendor/listings/create', 'cost' => 'Pick the free listing.', 'tip' => 'There is no phone repair group. Choose Computer Repairs.'],
        'bizify' => ['name' => 'Bizify', 'web' => 'https://www.bizify.co.uk', 'join' => 'https://www.bizify.co.uk/add-new-company', 'cost' => 'Pick the free listing.'],
        'informationbritain' => ['name' => 'Information Britain', 'web' => 'https://www.information-britain.co.uk', 'join' => 'https://www.information-britain.co.uk/addfree.htm', 'cost' => 'Free.', 'tip' => 'Use "add a shop", not the main form. They may ask you to link back to them.'],
        'mylocalservices' => ['name' => 'My Local Services', 'web' => 'https://www.mylocalservices.co.uk', 'join' => 'https://www.mylocalservices.co.uk/list_your_business', 'cost' => 'Costs £1 plus VAT, once.', 'tip' => 'Confirm your details with them once a year.'],
        '2findlocal' => ['name' => '2FindLocal', 'web' => 'https://www.2findlocal.com', 'join' => 'https://www.2findlocal.com/Modules/Biz/bizPhoneLookup.php', 'cost' => 'A new listing can cost $2.50.', 'tip' => 'Check the price before you send it.'],
        'kompass' => ['name' => 'Kompass', 'web' => 'https://gb.kompass.com', 'join' => 'https://gb.kompass.com/register/checkcompany/', 'cost' => 'Pick the free account.', 'tip' => 'Only worth it if you sell to other businesses.'],
    ],
    // Town as it is typed on the branch, in small letters.
    'local' => [
        'halifax' => [
            'halifaxdirectory' => ['name' => 'The Halifax Directory', 'web' => 'https://halifaxdirectory.uk', 'join' => 'https://halifaxdirectory.uk/submit', 'cost' => 'Pick the free listing.', 'tip' => 'It can take 28 days to show. Choose Shops & Retail.'],
            'halifaxorguk' => ['name' => 'Halifax.org.uk', 'web' => 'https://www.halifax.org.uk', 'join' => 'https://www.halifax.org.uk/SearchMyBusiness.aspx', 'cost' => 'Free.'],
            'visitcalderdale' => ['name' => 'Visit Calderdale', 'web' => 'https://www.visitcalderdale.com', 'join' => 'https://www.visitcalderdale.com/business-listing', 'cost' => 'Free.', 'tip' => "It's for places visitors use, so they may say no. Have a good photo ready."],
            'discoverhalifax' => ['name' => 'Discover Halifax', 'web' => 'https://discoverhalifax.co.uk', 'join' => 'https://discoverhalifax.co.uk/contact/', 'cost' => 'No price is shown, so ask.', 'tip' => 'Only for town centre shops that pay its levy.', 'button' => 'Ask them'],
            'westyorkshirebusinessguide' => ['name' => 'West Yorkshire Business Guide', 'web' => 'https://westyorkshirebusinessguide.co.uk', 'join' => 'https://westyorkshirebusinessguide.co.uk/businesses/', 'cost' => 'No price is shown, so ask.', 'tip' => 'You join by email.', 'button' => 'Ask them'],
            'newsquest' => ['name' => 'Newsquest newspaper directory', 'web' => 'https://directory.eadt.co.uk/search/halifax/mobile-phone-repairs', 'join' => 'https://directory.eadt.co.uk/admin/add', 'cost' => 'No price is shown, so ask.', 'tip' => 'Ask if you would show in their Yorkshire papers too.', 'button' => 'Ask them'],
            'bradforddirectory' => ['name' => 'The Bradford Directory', 'web' => 'https://bradforddirectory.uk', 'join' => 'https://bradforddirectory.uk/submit', 'cost' => 'Free.', 'tip' => 'Only if you serve Bradford.'],
            'thebestofhuddersfield' => ['name' => 'thebestof Huddersfield', 'web' => 'https://www.thebestof.co.uk/local/huddersfield', 'join' => 'https://www.thebestof.co.uk/local/huddersfield', 'cost' => 'No price is shown, so ask.', 'tip' => 'Only if you serve Huddersfield.', 'button' => 'Apply'],
        ],
    ],
];
