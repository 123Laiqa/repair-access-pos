<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

final class RaPurchaseOrderSupplierMail extends Mailable
{
    public function __construct(public array $snapshot) {}

    public function build(): static
    {
        return $this->to($this->snapshot['supplier']['email'])
            ->subject('Purchase order '.$this->snapshot['reference'].' — '.$this->snapshot['shop_name'])
            ->view('ra.operations.purchase_order_email')->text('ra.operations.purchase_order_email_text');
    }
}
