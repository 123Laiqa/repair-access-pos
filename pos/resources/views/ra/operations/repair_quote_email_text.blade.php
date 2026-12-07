Hello {{ $snapshot['customer_name'] }},

Your repair quotation is ready.

Reference: {{ $snapshot['reference'] }}
Quote version: {{ $snapshot['version'] }}
Device: {{ $snapshot['device'] }}
Quoted total: £{{ number_format($snapshot['amount_pence'] / 100, 2) }}
Description: {{ $snapshot['description'] }}
Valid through (UK): {{ $snapshot['valid_until'] ?: 'Not specified' }}

Please contact the shop and confirm whether you accept or reject this quotation. The quote is not approved merely because this email was sent. No payment has been collected and no invoice has been issued by this email.
