<?php

// Item 1 of the 17 Dec brief: one Customer Services entry. When on, Support, My Business Services, complaints,
// Support Access, Live help and Help guides leave the sidebar and open from the Customer Services page instead.
// Every page keeps its own address and access rules. Off until switched on.
return [
    'one_entry' => (bool) env('RA_CUSTOMER_SERVICES_ONE_ENTRY', false),
];
