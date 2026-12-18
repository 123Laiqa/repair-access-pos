# Content for the 30 Repair Access POS customer emails.
# Text may hold Blade echoes like {{ $customer_first_name }}.
N = '{{ $customer_first_name }}'
DEV = '{{ $device_name }}'
SHOP = '{{ $shop_name }}'

def B(label, var, secondary=None):
    return ('button', label, var, secondary)

T = []
def t(key, name, group, tone, badge, subject, preheader, heading, intro, blocks, marketing=False, sample=None):
    T.append(dict(key=key, name=name, group=group, tone=tone, badge=badge, subject=subject,
                  preheader=preheader, heading=heading, intro=intro, blocks=blocks,
                  marketing=marketing, sample=sample or {}))

JOB = ('Job number', 'job_number')
DEVICE = ('Device', 'device_name')
REPAIR = ('Repair', 'repair_type')

# ---------------- Repairs ----------------
t('booking_confirmed', 'Booking confirmed', 'Repairs', 'info', 'Booking confirmed',
  'Your repair is booked in: {{ $booking_ref }}', 'We have booked your ' + DEV + ' in for ' + '{{ $repair_type }}.',
  'Thanks, ' + N + '. You\'re booked in.',
  'We\'ve booked your ' + DEV + ' in for {{ $repair_type }}. Here are your booking details.',
  [('rows', [('Booking reference', 'booking_ref'), DEVICE, REPAIR, ('Date and time', 'booking_datetime'), ('Estimated price', 'estimated_price')]),
   B('Manage my booking', 'booking_url'),
   ('hours',),
   ('note', 'Need to change the time? Use the button above or give us a call.')],
  sample=dict(booking_ref='BK-20931', booking_datetime='Sat 20 Dec, 11:30 AM', estimated_price='£89.00'))

t('device_checked_in', 'Device checked in', 'Repairs', 'info', 'Device checked in',
  'We have your ' + DEV + ': {{ $job_number }}', 'Your device is checked in and in the repair queue.',
  'We\'ve got your ' + DEV,
  'Your device is checked in and in our repair queue. We\'ll keep you updated at every step.',
  [('rows', [JOB, DEVICE, ('Fault reported', 'fault_description'), ('Estimated ready', 'estimated_ready'), ('Deposit paid', 'deposit_paid')]),
   B('Track my repair', 'tracking_url')],
  sample=dict(fault_description='Cracked screen, touch not working', estimated_ready='Today, 4 PM', deposit_paid='£20.00'))

t('quote_ready', 'Quote ready to approve', 'Repairs', 'warning', 'Quote ready to approve',
  'Your repair quote is ready: {{ $job_number }}', 'Please approve your quote so we can start the repair.',
  'Your quote is ready, ' + N,
  'We\'ve checked your ' + DEV + '. Please approve the quote so we can start the repair.',
  [('rows', [JOB, DEVICE, ('What we found', 'diagnosis'), REPAIR, ('Quote total', 'quote_total'), ('Quote valid until', 'quote_expires')]),
   B('Approve quote', 'quote_url', ('Questions? Call us', 'shop_phone_url')),
   ('note', 'Not sure? Reply to this email or call us and we\'ll talk you through it.')],
  sample=dict(diagnosis='Battery health 71%, swollen battery', quote_total='£69.00', quote_expires='Mon 22 Dec'))

t('repair_in_progress', 'Repair in progress', 'Repairs', 'info', 'Repair in progress',
  'Your repair has started: {{ $job_number }}', 'Our technician is working on your device now.',
  'We\'re working on your ' + DEV,
  'Good news: your repair has started. We\'ll let you know as soon as it\'s ready.',
  [('rows', [JOB, DEVICE, REPAIR, ('Technician', 'technician_name'), ('Estimated ready', 'estimated_ready')]),
   B('Track my repair', 'tracking_url')],
  sample=dict(technician_name='Adam', estimated_ready='Today, 4 PM'))

t('parts_delayed', 'Parts delayed', 'Repairs', 'warning', 'Parts delayed',
  'A short delay on your repair: {{ $job_number }}', 'The part for your device is taking longer than expected.',
  'A short delay on your repair',
  'The part for your ' + DEV + ' is taking longer to arrive than we expected. Sorry about the wait.',
  [('rows', [JOB, ('Part', 'part_name'), ('New estimated date', 'new_estimated_date')]),
   B('Track my repair', 'tracking_url'),
   ('note', 'If you\'d like your device back while you wait, just let us know.')],
  sample=dict(part_name='OLED screen assembly', new_estimated_date='Tue 23 Dec'))

t('ready_for_collection', 'Ready for collection', 'Repairs', 'success', 'Ready for collection',
  'Your ' + DEV + ' is ready to collect', 'Your repair is done and ready to collect from our shop.',
  'Good news, ' + N + '!',
  'Your ' + DEV + ' is repaired and ready to collect from our shop.',
  [('rows', [JOB, DEVICE, REPAIR, ('Warranty', 'warranty_period'), ('Balance to pay', 'balance_due')]),
   B('Get directions to the shop', 'directions_url'),
   ('hours',),
   ('note', 'Please bring this email or your job number. We keep devices for {{ $storage_days }} days.'),
   ('review',)],
  sample=dict(warranty_period='6 months', balance_due='£129.00', storage_days='30'))

t('collection_reminder', 'Collection reminder', 'Repairs', 'warning', 'Waiting for collection',
  'Reminder: your ' + DEV + ' is waiting for you', 'Your device has been ready since {{ $ready_date }}.',
  'Your ' + DEV + ' is waiting for you',
  'Your device has been ready to collect since {{ $ready_date }}. Pop in whenever suits you.',
  [('rows', [JOB, DEVICE, ('Balance to pay', 'balance_due'), ('Please collect by', 'collect_by_date')]),
   B('Get directions to the shop', 'directions_url'),
   ('hours',)],
  sample=dict(ready_date='Fri 12 Dec', balance_due='£129.00', collect_by_date='Sat 10 Jan'))

t('repair_completed', 'Repair completed', 'Repairs', 'success', 'Repair completed',
  'Your repair summary: {{ $job_number }}', 'Here is a summary of your repair and warranty.',
  'Thanks for choosing ' + SHOP,
  'Your repair is complete. Here\'s a summary for your records.',
  [('rows', [JOB, DEVICE, REPAIR, ('Collected on', 'collected_date'), ('Warranty until', 'warranty_expires'), ('Amount paid', 'amount_paid')]),
   B('View my receipt', 'receipt_url'),
   ('review',)],
  sample=dict(collected_date='Thu 18 Dec', warranty_expires='18 Jun 2027', amount_paid='£129.00'))

# ---------------- Sales ----------------
t('order_receipt', 'Order receipt', 'Sales', 'success', 'Order received',
  'Thanks for your order: {{ $order_number }}', 'Your order is confirmed. Here is your receipt.',
  'Thanks for your order, ' + N,
  'Your order is confirmed. Here\'s your receipt.',
  [('rows', [('Order number', 'order_number'), ('Order date', 'order_date'), ('Payment method', 'payment_method')]),
   ('items',),
   B('View my order', 'order_url')],
  sample=dict(order_date='18 Dec 2026', payment_method='Card ending 4242'))

t('order_shipped', 'Order shipped', 'Sales', 'info', 'On its way',
  'Your order is on its way: {{ $order_number }}', 'Your parcel has left us. Track it any time.',
  'Your order is on its way',
  'Your parcel has left us and is on its way to you.',
  [('rows', [('Order number', 'order_number'), ('Courier', 'courier_name'), ('Tracking number', 'parcel_tracking_number'), ('Estimated delivery', 'estimated_delivery'), ('Delivering to', 'delivery_address')]),
   B('Track my parcel', 'parcel_tracking_url'),
   ('items',)],
  sample=dict(courier_name='Royal Mail Tracked 24', parcel_tracking_number='RM123456785GB', estimated_delivery='Sat 20 Dec', delivery_address='4 Sample Close, Burnley BB10 2XX'))

t('click_collect_ready', 'Ready for click and collect', 'Sales', 'success', 'Ready to collect',
  'Your order is ready to collect: {{ $order_number }}', 'Your click and collect order is waiting at the shop.',
  'Your order is ready to collect',
  'Your click and collect order is packed and waiting for you at the shop.',
  [('rows', [('Order number', 'order_number'), ('Collection code', 'collection_code'), ('Please collect by', 'collect_by_date')]),
   ('items',),
   B('Get directions to the shop', 'directions_url'),
   ('hours',),
   ('note', 'Please bring your collection code or show this email.')],
  sample=dict(collection_code='C-4821', collect_by_date='Sat 27 Dec'))

t('refund_issued', 'Refund issued', 'Sales', 'info', 'Refund issued',
  'Your refund of {{ $refund_amount }} is on its way', 'We have issued your refund.',
  'We\'ve issued your refund',
  'Your refund is on its way back to you.',
  [('rows', [('Refund reference', 'refund_reference'), ('For', 'original_reference'), ('Amount refunded', 'refund_amount'), ('Refunded to', 'refund_method'), ('Date', 'refund_date')]),
   ('note', 'Refunds usually show in your account within 3 to 5 working days, depending on your bank.'),
   B('View details', 'refund_url')],
  sample=dict(refund_reference='RF-3302', original_reference='Order RA-50211', refund_amount='£24.99', refund_method='Card ending 4242', refund_date='18 Dec 2026'))

# ---------------- Trade ----------------
t('trade_account_approved', 'Trade account approved', 'Trade', 'success', 'Trade account approved',
  'Your trade account is approved', 'You can now see trade prices and order online.',
  'You\'re approved, ' + N,
  'Your trade account with ' + SHOP + ' is approved. You can now see trade prices and order online.',
  [('rows', [('Business', 'business_name'), ('Account number', 'trade_account_number'), ('Price list', 'price_list_name'), ('Credit limit', 'credit_limit'), ('Payment terms', 'payment_terms')]),
   B('Sign in to trade', 'trade_login_url')],
  sample=dict(business_name='Fix It Fast Ltd', trade_account_number='TR-1044', price_list_name='Wholesale', credit_limit='£2,000.00', payment_terms='30 days'))

t('trade_order_confirmed', 'Trade order confirmed', 'Trade', 'info', 'Trade order confirmed',
  'Trade order confirmed: {{ $order_number }}', 'Your trade order is confirmed and being picked.',
  'Your trade order is confirmed',
  'Thanks for your order. We\'re picking it now.',
  [('rows', [('Order number', 'order_number'), ('Your PO number', 'po_number'), ('Business', 'business_name'), ('Delivery', 'delivery_method'), ('Expected dispatch', 'dispatch_date')]),
   ('items',),
   B('View order', 'order_url')],
  sample=dict(po_number='PO-7781', business_name='Fix It Fast Ltd', delivery_method='Next day delivery', dispatch_date='Today'))

t('trade_invoice', 'Trade invoice', 'Trade', 'neutral', 'Invoice {{ $invoice_number }}',
  'Invoice {{ $invoice_number }} from ' + SHOP, 'Your invoice is ready to view and pay.',
  'Your invoice from ' + SHOP,
  'Here\'s your invoice. Payment details are on the invoice.',
  [('rows', [('Invoice number', 'invoice_number'), ('Invoice date', 'invoice_date'), ('Due date', 'due_date'), ('Account number', 'trade_account_number')]),
   ('items',),
   B('View and pay invoice', 'invoice_url')],
  sample=dict(invoice_number='INV-2291', invoice_date='18 Dec 2026', due_date='17 Jan 2027', trade_account_number='TR-1044'))

t('payment_overdue', 'Payment overdue', 'Trade', 'danger', 'Payment overdue',
  'Payment overdue: invoice {{ $invoice_number }}', 'Invoice {{ $invoice_number }} was due on {{ $due_date }}.',
  'Your payment is overdue',
  'Invoice {{ $invoice_number }} was due on {{ $due_date }}. If you\'ve already paid, thank you, and please ignore this email.',
  [('rows', [('Invoice number', 'invoice_number'), ('Due date', 'due_date'), ('Days overdue', 'days_overdue'), ('Amount due', 'amount_due')]),
   B('Pay now', 'invoice_url'),
   ('note', 'Questions about this invoice? Reply to this email or call us.')],
  sample=dict(invoice_number='INV-2240', due_date='10 Dec 2026', days_overdue='8', amount_due='£486.00'))

# ---------------- Buyback ----------------
t('buyback_offer', 'Buyback offer', 'Buyback', 'info', 'Your offer',
  'We can offer you {{ $offer_amount }} for your ' + DEV, 'Here is our offer for your device.',
  'We can offer you {{ $offer_amount }}',
  'Thanks for asking us to value your ' + DEV + '.',
  [('rows', [DEVICE, ('Storage', 'device_storage'), ('Condition', 'device_condition'), ('Our offer', 'offer_amount'), ('Offer valid until', 'offer_expires')]),
   B('Accept offer', 'offer_url'),
   ('steps', ['Accept the offer', 'Send or bring in your device', 'We check it and pay you'])],
  sample=dict(device_name='iPhone 15', device_storage='128GB', device_condition='Good', offer_amount='£310.00', offer_expires='Sun 28 Dec'))

t('device_received', 'Device received', 'Buyback', 'info', 'Device received',
  'We have received your ' + DEV, 'We will check it and confirm your payment.',
  'We\'ve received your ' + DEV,
  'We\'ll check it within {{ $check_days }} working days and confirm your payment.',
  [('rows', [('Reference', 'buyback_reference'), DEVICE, ('Received on', 'received_date'), ('Offer', 'offer_amount')]),
   B('Track my sale', 'tracking_url')],
  sample=dict(device_name='iPhone 15', buyback_reference='BB-0912', received_date='18 Dec 2026', offer_amount='£310.00', check_days='2'))

t('buyback_payment_sent', 'Buyback payment sent', 'Buyback', 'success', 'Payment sent',
  'We have sent your {{ $payment_amount }}', 'Your payment for your device is on its way.',
  'We\'ve sent your payment',
  'Thanks for selling your ' + DEV + ' to us. Your money is on its way.',
  [('rows', [('Reference', 'buyback_reference'), DEVICE, ('Amount paid', 'payment_amount'), ('Paid to', 'payment_destination'), ('Date', 'payment_date')]),
   ('note', 'Bank transfers usually arrive within 2 hours, but can take up to 1 working day.'),
   ('review',)],
  sample=dict(device_name='iPhone 15', buyback_reference='BB-0912', payment_amount='£310.00', payment_destination='Bank account ending 1234', payment_date='18 Dec 2026'))

# ---------------- Appointments ----------------
t('appointment_reminder', 'Appointment reminder', 'Appointments', 'info', 'Appointment reminder',
  'Reminder: your appointment on {{ $appointment_datetime }}', 'See you soon. Here are your appointment details.',
  'See you soon, ' + N,
  'This is a reminder about your appointment with us.',
  [('rows', [('Date and time', 'appointment_datetime'), ('Service', 'service_name'), ('Where', 'appointment_location')]),
   B('Get directions', 'directions_url', ('Need to change it?', 'reschedule_url'))],
  sample=dict(appointment_datetime='Sat 20 Dec, 11:30 AM', service_name='Screen repair', appointment_location='Our Burnley shop'))

t('appointment_changed', 'Appointment moved or cancelled', 'Appointments', 'warning', 'Appointment {{ $appointment_status }}',
  'Your appointment has been {{ $appointment_status }}', 'Here are the latest details for your appointment.',
  'Your appointment has been {{ $appointment_status }}',
  'Here are the latest details. Sorry for any trouble this causes.',
  [('rows', [('Was', 'previous_datetime'), ('Now', 'appointment_datetime'), ('Service', 'service_name'), ('Reason', 'change_reason')]),
   B('Book a new time', 'booking_url')],
  sample=dict(appointment_status='moved', previous_datetime='Sat 20 Dec, 11:30 AM', appointment_datetime='Mon 22 Dec, 2:00 PM', service_name='Screen repair', change_reason='Part arriving Monday'))

# ---------------- Customer care / marketing ----------------
t('review_request', 'Review request', 'Customer care', 'neutral', 'How did we do?',
  'How was your repair, ' + N + '?', 'It only takes a minute and helps other people find us.',
  'How was your repair, ' + N + '?',
  'Your feedback helps other people find a repair shop they can trust. It only takes a minute.',
  [('stars',),
   B('Leave a review', 'review_url')], marketing=True)

t('thank_you', 'Thank you', 'Customer care', 'success', 'Thank you',
  'Thank you from ' + SHOP, 'We really appreciate your business.',
  'Thank you, ' + N,
  'Thanks for choosing ' + SHOP + '. We really appreciate your business.',
  [('note', 'If anything isn\'t right, just reply to this email and we\'ll sort it out.'),
   B('Visit our website', 'shop_website_url'),
   ('review',)])

t('loyalty_offer', 'Birthday or loyalty offer', 'Marketing', 'success', '{{ $offer_label }}',
  '{{ $offer_label }}: a treat for you, ' + N, '{{ $offer_details }} on us.',
  'A little treat for you, ' + N,
  '{{ $offer_message }}',
  [('code',),
   B('Use my offer', 'offer_url')], marketing=True,
  sample=dict(offer_label='Happy birthday', offer_message='Happy birthday from all of us. Here\'s a gift to spend on your next repair or accessory.', offer_details='20% off any accessory', offer_code='BDAY20', offer_expires='31 Jan 2027'))

t('promotion_giveaway', 'Promotion or giveaway', 'Marketing', 'info', '{{ $promotion_label }}',
  '{{ $promotion_title }}', '{{ $promotion_message }}',
  '{{ $promotion_title }}',
  '{{ $promotion_message }}',
  [('image', 'promotion_image_url'),
   ('rows', [('Ends', 'promotion_ends')]),
   ('code',),
   B('{{ $promotion_button_text }}', 'promotion_url')], marketing=True,
  sample=dict(promotion_label='Giveaway', promotion_title='Win a free screen protector every month', promotion_message='Enter our December giveaway. One winner is picked every Friday.', promotion_ends='31 Dec 2026', promotion_button_text='Enter the giveaway', offer_code='', offer_details=''))

t('we_miss_you', 'We miss you', 'Marketing', 'neutral', 'We miss you',
  'It\'s been a while, ' + N, '{{ $offer_details }} on your next visit.',
  'It\'s been a while, ' + N,
  'We haven\'t seen you since {{ $last_visit_date }}. Here\'s {{ $offer_details }} on your next visit.',
  [('code',),
   B('Book a repair', 'booking_url')], marketing=True,
  sample=dict(last_visit_date='June', offer_details='10% off', offer_code='BACK10', offer_expires='28 Feb 2027'))

t('newsletter', 'Newsletter', 'Marketing', 'info', '{{ $newsletter_label }}',
  '{{ $newsletter_title }}', '{{ $newsletter_intro }}',
  '{{ $newsletter_title }}',
  '{{ $newsletter_intro }}',
  [('articles',),
   B('Visit our shop', 'shop_website_url')], marketing=True,
  sample=dict(newsletter_label='December news', newsletter_title='Christmas opening hours and gift ideas', newsletter_intro='Here\'s what\'s new at the shop this month.'))

# ---------------- Account ----------------
t('welcome', 'Welcome', 'Account', 'success', 'Welcome',
  'Welcome to ' + SHOP, 'Your account is ready.',
  'Welcome to ' + SHOP + ', ' + N,
  'Your account is ready. Book repairs, track jobs and see your receipts in one place.',
  [('steps', ['Book a repair online', 'Track every step of your repair', 'Find your receipts and warranty']),
   B('Go to my account', 'account_url')])

t('password_reset', 'Password reset', 'Account', 'neutral', 'Password reset',
  'Reset your ' + SHOP + ' password', 'Use the link inside to set a new password.',
  'Reset your password',
  'We got a request to reset the password for your ' + SHOP + ' account.',
  [B('Reset my password', 'reset_url'),
   ('note', 'This link expires in {{ $reset_expires_minutes }} minutes. If you didn\'t ask for this, you can ignore this email and your password won\'t change.')],
  sample=dict(reset_expires_minutes='60'))

t('invoice_statement', 'Invoice or statement', 'Account', 'neutral', 'Statement',
  'Your statement for {{ $statement_period }}', 'Your account statement is ready.',
  'Your statement for {{ $statement_period }}',
  'Here\'s a summary of your account.',
  [('rows', [('Account number', 'trade_account_number'), ('Statement date', 'statement_date'), ('Opening balance', 'opening_balance'), ('Payments received', 'payments_received'), ('New invoices', 'new_invoices'), ('Balance due', 'statement_balance')]),
   ('items',),
   B('View statement', 'statement_url')],
  sample=dict(statement_period='December 2026', trade_account_number='TR-1044', statement_date='31 Dec 2026', opening_balance='£320.00', payments_received='£320.00', new_invoices='£486.00', statement_balance='£486.00'))

assert len(T) == 30, len(T)
