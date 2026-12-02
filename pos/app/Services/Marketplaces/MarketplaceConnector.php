<?php

namespace App\Services\Marketplaces;

/**
 * One online marketplace (Back Market, Shopify, eBay, Etsy, Amazon).
 * Each shop connects its own seller account; the POS pulls orders and messages and pushes stock and prices.
 */
interface MarketplaceConnector
{
    /** Throws a ValidationException when the credentials are not accepted. Returns a short account description. */
    public function verify(): string;

    /** All listings on the marketplace: [['id'=>, 'sku'=>, 'title'=>, 'quantity'=>, 'price_pence'=>], ...]. */
    public function listings(): array;

    /** Set quantity and/or price (pence) of one listing. */
    public function updateListing(string $listingId, ?int $quantity, ?int $pricePence): void;

    /** Create listings in bulk: [['sku'=>, 'product_id'=>, 'quantity'=>, 'price_pence'=>, 'grade'=>], ...]. Returns a task reference. */
    public function createListings(array $rows): string;

    /** Orders that need the seller's attention: [['id'=>, 'state'=>, 'customer_name'=>, 'customer_email'=>, 'total_pence'=>, 'currency'=>, 'ordered_at'=>, 'lines'=>[['line_id'=>, 'sku'=>, 'quantity'=>, 'price_pence'=>, 'title'=>]], 'raw'=>[]]]. */
    public function orders(): array;

    public function acceptOrder(array $order): void;

    public function shipOrder(array $order, string $trackingNumber, string $carrier): void;

    /** Customer messages: [['thread_id'=>, 'message_id'=>, 'order_id'=>, 'author'=>, 'body'=>, 'sent_at'=>, 'from_customer'=>bool]]. */
    public function messages(): array;

    public function reply(string $threadId, string $body): void;
}
