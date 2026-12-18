<?php

// 18 Dec: a crawlable page for every repair service of a model (repairs/{brand}/{model}/{service}), shop-uploaded
// photos on product and repair pages (with image schema), and Buy/Book buttons that open the item on the website.
// Off: the SEO pages stay exactly as before.
return [
    'enabled' => (bool) env('RA_SEO_SERVICE_PAGES_ENABLED', false),
    'photos_per_item' => 6,
    'photo_max_kb' => 3072,
];
