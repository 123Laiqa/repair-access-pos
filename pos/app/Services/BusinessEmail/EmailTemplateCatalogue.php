<?php

namespace App\Services\BusinessEmail;

/**
 * Platform default email templates for Email Management. Defined in code so every shop sees the same starting point;
 * a shop edits its own copy (ra_email_templates). Bodies use limited markup (p, br, strong, em, ul, ol, li, a) and
 * {{placeholders}} from PLACEHOLDERS only. The catalogue is expanded in reviewable batches.
 */
final class EmailTemplateCatalogue
{
    public const CATEGORIES = [
        'repairs' => 'Repairs and bookings',
        'buyback' => 'Device buyback',
        'sales' => 'Device sales and orders',
        'suppliers' => 'Suppliers',
        'general' => 'General',
    ];

    /** Approved placeholders => description and a sample value used for previews. */
    public const PLACEHOLDERS = [
        'customer_name' => ['Customer\'s name', 'Sam Taylor'],
        'shop_name' => ['Shop name', 'Sample Phone Repairs'],
        'branch_name' => ['Branch name', 'High Street'],
        'branch_phone' => ['Public branch phone', '01234 567890'],
        'branch_email' => ['Public branch email', 'hello@sample-shop.example'],
        'branch_address' => ['Public branch address', '1 High Street, Sampletown'],
        'opening_hours' => ['Opening hours', 'Mon to Sat, 9am to 5:30pm'],
        'staff_name' => ['Your name', 'Alex'],
        'ticket_ref' => ['Repair ticket reference', 'R-10234'],
        'device' => ['Device', 'iPhone 15 Pro'],
        'repair' => ['Repair', 'Screen replacement'],
        'quote_total' => ['Quote total', '£129.00'],
        'booking_date' => ['Booking date', 'Friday 19 December'],
        'booking_time' => ['Booking time', '2:30pm'],
        'eta_date' => ['Expected date', 'Tuesday 23 December'],
        'warranty_end_date' => ['Warranty end date', '19 March 2027'],
        'valuation_amount' => ['Buyback valuation', '£220.00'],
        'order_ref' => ['Order reference', 'W-5521'],
        'tracking_ref' => ['Tracking reference', 'AB123456789GB'],
        'return_ref' => ['Return reference', 'RT-318'],
        'item_list' => ['List of items', '2 x iPhone 15 screen (OEM)'],
        'supplier_name' => ['Supplier name', 'Sample Parts Ltd'],
        'po_ref' => ['Purchase order reference', 'PO-2201'],
        'rfq_ref' => ['Quote request reference', 'RFQ-88'],
        'signature' => ['Your email signature', "Alex\nSample Phone Repairs"],
    ];

    /** Events a shop may set a default template for, and the only events an auto-reply may answer. */
    public const EVENTS = [
        'booking_enquiry' => 'Booking enquiry received',
        'repair_enquiry' => 'Repair enquiry received',
        'buyback_enquiry' => 'Buyback enquiry received',
        'booking_confirmed' => 'Booking confirmed',
        'ready_for_collection' => 'Repair ready for collection',
    ];

    /** Placeholders an automatic reply can fill without a member of staff. */
    public const AUTO_REPLY_PLACEHOLDERS = ['customer_name', 'shop_name', 'branch_name', 'branch_phone', 'branch_email', 'branch_address', 'opening_hours', 'signature'];

    private const T = [
        // ---- repairs and bookings ----
        'repair_enquiry_ack' => ['repairs', 'Repair enquiry acknowledgement', 'Thanks for your repair enquiry',
            '<p>Hi {{customer_name}},</p><p>Thanks for getting in touch with {{shop_name}} about your device. We have your enquiry and a member of the team will reply as soon as we can, usually within one working day.</p><p>If it is urgent, call us on {{branch_phone}}. We are open {{opening_hours}}.</p><p>{{signature}}</p>'],
        'booking_confirmation' => ['repairs', 'Booking confirmation', 'Your repair booking for {{booking_date}}',
            '<p>Hi {{customer_name}},</p><p>Your booking is confirmed.</p><ul><li><strong>When:</strong> {{booking_date}} at {{booking_time}}</li><li><strong>Device:</strong> {{device}}</li><li><strong>Repair:</strong> {{repair}}</li><li><strong>Where:</strong> {{branch_address}}</li></ul><p>Please back up your device if you can and bring any passcode we may need to test it.</p><p>{{signature}}</p>'],
        'booking_reminder' => ['repairs', 'Booking reminder', 'Reminder: your repair booking on {{booking_date}}',
            '<p>Hi {{customer_name}},</p><p>Just a reminder that we will see you on {{booking_date}} at {{booking_time}} for your {{device}} ({{repair}}).</p><p>If you need to change the time, reply to this email or call {{branch_phone}}.</p><p>{{signature}}</p>'],
        'booking_reschedule' => ['repairs', 'Booking rescheduled', 'Your booking has moved to {{booking_date}}',
            '<p>Hi {{customer_name}},</p><p>Your repair booking has been moved to {{booking_date}} at {{booking_time}}.</p><p>If this time does not suit you, reply to this email and we will find another.</p><p>{{signature}}</p>'],
        'booking_cancellation' => ['repairs', 'Booking cancelled', 'Your booking on {{booking_date}} is cancelled',
            '<p>Hi {{customer_name}},</p><p>Your booking on {{booking_date}} at {{booking_time}} has been cancelled.</p><p>You are welcome to book again at any time, or reply to this email if you have any questions.</p><p>{{signature}}</p>'],
        'quote_approval' => ['repairs', 'Repair quote for approval', 'Your repair quote {{ticket_ref}}',
            '<p>Hi {{customer_name}},</p><p>We have checked your {{device}} and the repair needed is <strong>{{repair}}</strong>.</p><p><strong>Quote: {{quote_total}}</strong></p><p>Reply to this email or call {{branch_phone}} to approve the quote and we will start the repair. Nothing is charged until you approve.</p><p>{{signature}}</p>'],
        'parts_delay' => ['repairs', 'Parts delay', 'Update on your repair {{ticket_ref}}',
            '<p>Hi {{customer_name}},</p><p>We are sorry, the part for your {{device}} has been delayed. We now expect it by {{eta_date}} and will be in touch as soon as it arrives.</p><p>{{signature}}</p>'],
        'repair_underway' => ['repairs', 'Repair underway', 'Your repair {{ticket_ref}} is underway',
            '<p>Hi {{customer_name}},</p><p>Good news, work on your {{device}} ({{repair}}) has started. We will let you know as soon as it is ready.</p><p>{{signature}}</p>'],
        'ready_for_collection' => ['repairs', 'Ready for collection', 'Your {{device}} is ready to collect',
            '<p>Hi {{customer_name}},</p><p>Your {{device}} is repaired and ready to collect from {{branch_name}}, {{branch_address}}.</p><p>We are open {{opening_hours}}. Please bring your ticket reference {{ticket_ref}}.</p><p>{{signature}}</p>'],
        'repair_follow_up' => ['repairs', 'Repair follow-up and warranty', 'How is your {{device}}?',
            '<p>Hi {{customer_name}},</p><p>Thanks for choosing {{shop_name}}. We hope your {{device}} is working well.</p><p>Your repair is covered until {{warranty_end_date}}. If anything is not right, reply to this email or call {{branch_phone}}.</p><p>{{signature}}</p>'],
        'collection_reminder' => ['repairs', 'Collection reminder', 'Your {{device}} is still here, ready to collect',
            '<p>Hi {{customer_name}},</p><p>A friendly reminder that your {{device}} is ready and waiting for you at {{branch_name}}.</p><p>If you have already picked it up, please ignore this email.</p><p>{{signature}}</p>'],
        'repair_delay' => ['repairs', 'Repair running late', 'Update on your {{device}} repair',
            '<p>Hi {{customer_name}},</p><p>We are sorry, your {{device}} repair is taking longer than we told you. We are still working on it and will be in touch as soon as it is ready.</p><p>{{signature}}</p>'],
        'review_request' => ['repairs', 'Google review request', 'How was your repair at {{shop_name}}?',
            '<p>Hi {{customer_name}},</p><p>Thank you for choosing {{shop_name}} for your {{device}} repair. Would you leave us a Google review? It takes a minute and helps other people choose a repair shop.</p><p>{{signature}}</p>'],
        // ---- buyback ----
        'buyback_enquiry_ack' => ['buyback', 'Buyback enquiry acknowledgement', 'Thanks for offering us your {{device}}',
            '<p>Hi {{customer_name}},</p><p>Thanks for asking us about selling your {{device}}. We will look at the details and reply with a valuation shortly.</p><p>{{signature}}</p>'],
        'buyback_valuation' => ['buyback', 'Buyback valuation', 'Valuation for your {{device}}',
            '<p>Hi {{customer_name}},</p><p>Based on the details you gave us, we can offer <strong>{{valuation_amount}}</strong> for your {{device}}.</p><p>The final price is confirmed when we check the device in store. Reply to this email to arrange a time.</p><p>{{signature}}</p>'],
        'buyback_quote' => ['buyback', 'Buyback quote after inspection', 'Our offer for your {{device}}',
            '<p>Hi {{customer_name}},</p><p>We have checked your {{device}} and our offer is <strong>{{valuation_amount}}</strong>.</p><p>Reply to accept or decline. If you decline, your device is ready to collect from {{branch_name}}.</p><p>{{signature}}</p>'],
        'buyback_status' => ['buyback', 'Buyback status update', 'Update on your device sale',
            '<p>Hi {{customer_name}},</p><p>Here is an update on the sale of your {{device}}: we have received it and are completing our checks. We will be in touch with the next step soon.</p><p>{{signature}}</p>'],
        // ---- device sales and orders ----
        'order_confirmation' => ['sales', 'Order confirmation', 'Thanks for your order {{order_ref}}',
            '<p>Hi {{customer_name}},</p><p>Thanks for your order with {{shop_name}}.</p><p><strong>Order:</strong> {{order_ref}}<br><strong>Items:</strong> {{item_list}}</p><p>We will let you know when it is on its way or ready to collect.</p><p>{{signature}}</p>'],
        'order_dispatched' => ['sales', 'Order dispatched', 'Your order {{order_ref}} is on its way',
            '<p>Hi {{customer_name}},</p><p>Your order {{order_ref}} has been sent.</p><p><strong>Tracking:</strong> {{tracking_ref}}</p><p>{{signature}}</p>'],
        'order_collection' => ['sales', 'Order ready to collect', 'Your order {{order_ref}} is ready to collect',
            '<p>Hi {{customer_name}},</p><p>Your order {{order_ref}} is ready to collect from {{branch_name}}, {{branch_address}}. We are open {{opening_hours}}.</p><p>{{signature}}</p>'],
        'order_return' => ['sales', 'Order return', 'Your return {{return_ref}}',
            '<p>Hi {{customer_name}},</p><p>We have your return request {{return_ref}} for order {{order_ref}}. We will check the item when it reaches us and let you know the outcome.</p><p>{{signature}}</p>'],
        // ---- suppliers ----
        'supplier_rfq' => ['suppliers', 'Supplier quote request', 'Quote request {{rfq_ref}} from {{shop_name}}',
            '<p>Hello {{supplier_name}},</p><p>Please could you quote for the following:</p><p>{{item_list}}</p><p>Our reference is {{rfq_ref}}. Please include prices, stock and delivery time.</p><p>{{signature}}</p>'],
        'supplier_purchase_order' => ['suppliers', 'Purchase order', 'Purchase order {{po_ref}} from {{shop_name}}',
            '<p>Hello {{supplier_name}},</p><p>Please supply the items on purchase order {{po_ref}}:</p><p>{{item_list}}</p><p>Please confirm the order and expected delivery date.</p><p>{{signature}}</p>'],
        'supplier_eta_chaser' => ['suppliers', 'Delivery date chaser', 'Delivery date for {{po_ref}}',
            '<p>Hello {{supplier_name}},</p><p>Could you confirm when purchase order {{po_ref}} will arrive? We were expecting it by {{eta_date}}.</p><p>{{signature}}</p>'],
        'supplier_discrepancy' => ['suppliers', 'Delivery discrepancy', 'Problem with delivery for {{po_ref}}',
            '<p>Hello {{supplier_name}},</p><p>We have received the delivery for {{po_ref}} but it does not match the order:</p><p>{{item_list}}</p><p>Please let us know how you would like to resolve this.</p><p>{{signature}}</p>'],
        'supplier_return' => ['suppliers', 'Supplier return', 'Return {{return_ref}} for {{po_ref}}',
            '<p>Hello {{supplier_name}},</p><p>We would like to return the following items from {{po_ref}}:</p><p>{{item_list}}</p><p>Our return reference is {{return_ref}}. Please send a returns authorisation.</p><p>{{signature}}</p>'],
        // ---- general ----
        'general_reply' => ['general', 'General reply', 'Re: your message to {{shop_name}}',
            '<p>Hi {{customer_name}},</p><p>Thanks for your message.</p><p></p><p>{{signature}}</p>'],
        'thank_you' => ['general', 'Thank you', 'Thank you from {{shop_name}}',
            '<p>Hi {{customer_name}},</p><p>Thank you for choosing {{shop_name}}. We hope to see you again soon.</p><p>{{signature}}</p>'],
        'custom_blank' => ['general', 'Blank template', '',
            '<p></p><p>{{signature}}</p>'],
    ];

    /** @return array<string, array{key:string, category:string, name:string, subject:string, body_html:string}> */
    public static function all(): array
    {
        $out = [];
        foreach (self::T as $k => [$c, $n, $s, $b]) $out[$k] = ['key' => $k, 'category' => $c, 'name' => $n, 'subject' => $s, 'body_html' => $b];
        return $out;
    }

    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function samples(): array
    {
        return array_map(fn ($p) => $p[1], self::PLACEHOLDERS);
    }
}
