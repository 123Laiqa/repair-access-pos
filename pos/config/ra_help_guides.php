<?php

// Help guides (item 18 of the 17 Dec brief): one shared, searchable, versioned set of support articles.
// Super Admin edits them; shop staff read the approved customer guides in the POS. Off until switched on.
return [
    'enabled' => (bool) env('RA_HELP_GUIDES', false),
];
