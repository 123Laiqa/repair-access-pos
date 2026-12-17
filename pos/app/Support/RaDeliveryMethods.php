<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/**
 * The Delivery Methods hub: one card per way a shop gets goods or repairs to and from customers.
 * Optional features can be switched off from their card; core ones link to where they live and can't be switched off here.
 */
final class RaDeliveryMethods
{
    public const CARDS = [
        'collection-delivery' => [
            'icon' => '📦', 'title' => 'Website collection and UK delivery',
            'text' => 'Choose whether website customers collect in branch or get Royal Mail delivery, and who pays postage.',
            'route' => 'ra.website.fulfilment', 'feature' => null, 'needs' => 'retail-website', 'roles' => ['owner'],
            'guide' => [
                'What it does' => 'Sets how customers receive what they buy on your website. For each website section you choose collection, UK delivery or both.',
                'Collection' => 'Collection is offered only when the whole basket is in stock at one branch. The customer picks that branch at checkout.',
                'UK delivery' => 'Delivery orders go to the dispatch branch you choose. You set the Royal Mail service, how many items fit one parcel and any postcode areas you don\'t deliver to.',
                'Who pays' => 'If the customer pays, a postage line is added to their total. If the shop pays, no charge is added and the postage is recorded as a shop cost.',
                'Before you start' => 'Your shop website needs to be switched on in Manage Features.',
            ],
        ],
        'repair-options' => [
            'icon' => '🚚', 'title' => 'Repair options and charges',
            'text' => 'Postal, collection and at-home repair options, distance levels and postcode charges for website bookings.',
            'route' => 'ra.website.settings.services', 'feature' => null, 'needs' => 'retail-website', 'roles' => ['owner'],
            'guide' => [
                'What it does' => 'Controls which ways a customer can get a device to you when they book a repair on your website, and what each costs.',
                'Options' => 'Besides a shop visit, you can offer repair by post, collection from the customer, or a repair at their address.',
                'Charges' => 'Add named charges, distance levels, towns and postcode charges. Customers see the charge before they book.',
                'Before you start' => 'Your shop website needs to be switched on in Manage Features.',
            ],
        ],
        'royal-mail' => [
            'icon' => '✉️', 'title' => 'Royal Mail Click & Drop',
            'text' => 'Connect your Click & Drop account to see its postal services and create shipments from a sale.',
            'route' => 'ra.royal-mail.settings', 'feature' => 'royal-mail', 'needs' => null, 'roles' => ['owner', 'manager'],
            'guide' => [
                'What it does' => 'Links your Royal Mail Click & Drop account to the POS, so you can see which postal services your account offers and send a sale\'s parcel details to Click & Drop.',
                'How to connect' => 'In Click & Drop, open Settings, then Integrations, then Click & Drop API, and copy the authorisation key for this shop. Paste it on the Royal Mail page in the POS.',
                'Costs' => 'Connecting is free. Postage is charged by Royal Mail when you buy a label.',
                'Switching it off' => 'Pauses access to the Royal Mail pages. Your saved connection and parcel records are kept.',
            ],
        ],
        'repair-packaging' => [
            'icon' => '🗳️', 'title' => 'Postal repair packaging',
            'text' => 'Record customer requests for a box or envelope for a postal repair, and confirm when the branch posts it.',
            'route' => 'ra.packaging.index', 'feature' => 'repair-packaging', 'needs' => null, 'roles' => ['owner', 'manager'],
            'guide' => [
                'What it does' => 'Keeps a list of customers who asked you to send them packaging for a postal repair.',
                'Day to day' => 'Open Postal packaging to see who is waiting. When the branch posts the box or envelope, mark it as sent on the repair.',
                'Switching it off' => 'Pauses packaging work. Requests and their history are kept.',
            ],
        ],
        'pickup-codes' => [
            'icon' => '🔑', 'title' => 'Repair pickup codes',
            'text' => 'Give the customer a code when a repair is ready. Collection then needs the code and the named collector.',
            'route' => 'ra.repairs', 'feature' => 'repair-pickup-codes', 'needs' => null, 'roles' => ['owner', 'manager'],
            'guide' => [
                'What it does' => 'Adds a one-time code to collecting a finished repair, so the device goes only to the right person.',
                'How it works' => 'Issue a code from the repair when it is ready. At collection, staff enter the code and the collector\'s name.',
                'Safety' => 'Codes expire, work once and lock after five wrong tries. Issuing a new code cancels the old one.',
                'Switching it off' => 'Collection goes back to your usual handover. Past codes stay in the repair history.',
            ],
        ],
    ];

    public static function enabled(): bool
    {
        return (bool) config('ra_delivery_hub.enabled') && Route::has('ra.hub.delivery');
    }
}
