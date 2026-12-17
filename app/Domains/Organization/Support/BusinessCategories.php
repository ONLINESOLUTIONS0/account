<?php

declare(strict_types=1);

namespace App\Domains\Organization\Support;

final class BusinessCategories
{
    public const DEFAULT_CATEGORY = 'GENERAL_RETAIL';

    /** @var list<string> */
    public const CODES = [
        'GENERAL_RETAIL',
        'PHARMACY',
        'RESTAURANT_CAFE',
        'APPAREL_FOOTWEAR',
        'ELECTRONICS_MOBILE',
        'WHOLESALE_DISTRIBUTION',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function defaultPosSettings(): array
    {
        return [
            'show_shift_totals_on_pos' => false,
            'allow_pos_returns' => false,
            'allow_item_discount' => true,
            'allow_global_discount' => false,
            'pos_mode' => 'SALE_AND_RECEIVE',
        ];
    }

    /**
     * @param  array<string, mixed>|null  $raw
     * @return array<string, mixed>
     */
    public static function normalizeSettings(?array $raw): array
    {
        $defaults = self::defaultPosSettings();
        $raw = $raw ?? [];

        return [
            'show_shift_totals_on_pos' => (bool) ($raw['show_shift_totals_on_pos'] ?? $defaults['show_shift_totals_on_pos']),
            'allow_pos_returns' => (bool) ($raw['allow_pos_returns'] ?? $defaults['allow_pos_returns']),
            'allow_item_discount' => (bool) ($raw['allow_item_discount'] ?? $defaults['allow_item_discount']),
            'allow_global_discount' => (bool) ($raw['allow_global_discount'] ?? $defaults['allow_global_discount']),
            'pos_mode' => in_array((string) ($raw['pos_mode'] ?? ''), ['SALE_ONLY', 'SALE_AND_RECEIVE'], true)
                ? (string) $raw['pos_mode']
                : $defaults['pos_mode'],
        ];
    }

    public static function normalizeCategory(?string $category): string
    {
        return in_array($category, self::CODES, true) ? (string) $category : self::DEFAULT_CATEGORY;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function catalog(): array
    {
        return [
            'GENERAL_RETAIL' => [
                'code' => 'GENERAL_RETAIL',
                'label' => 'Kirana & General Retail',
                'short_label' => 'Retail / Kirana',
                'description' => 'Fast barcode billing, MRP & weight items, walk-in checkout, and PO stock receiving.',
                'item_categories' => ['Groceries', 'Beverages', 'Personal Care', 'Household', 'Snacks'],
                'dashboard_focus' => 'Daily counter velocity, fast moving staples, and pending vendor stock orders.',
            ],
            'PHARMACY' => [
                'code' => 'PHARMACY',
                'label' => 'Pharmacy & Medical Store',
                'short_label' => 'Pharmacy',
                'description' => 'Batch & expiry visibility on counter, doctor/Rx reference, and batch-tracked PO intake.',
                'item_categories' => ['Tablets & Capsules', 'Syrups', 'Injections', 'OTC & Wellness', 'Surgical'],
                'dashboard_focus' => 'Expiring batches, scheduled medicines, and supplier GRN intake.',
            ],
            'RESTAURANT_CAFE' => [
                'code' => 'RESTAURANT_CAFE',
                'label' => 'Restaurant, Bakery & Cafe',
                'short_label' => 'Restaurant / Cafe',
                'description' => 'Dine-In / Takeaway mode, table & KOT token reference, category menu tabs, and kitchen supply POs.',
                'item_categories' => ['Beverages', 'Starters', 'Main Course', 'Bakery & Desserts', 'Combos'],
                'dashboard_focus' => 'Table/token throughput, kitchen ingredient POs, and menu category mix.',
            ],
            'APPAREL_FOOTWEAR' => [
                'code' => 'APPAREL_FOOTWEAR',
                'label' => 'Apparel, Boutique & Footwear',
                'short_label' => 'Apparel / Footwear',
                'description' => 'Size/color variant tags, seasonal collections, quick exchange tagging, and supplier inward.',
                'item_categories' => ['Men Wear', 'Women Wear', 'Kids', 'Footwear', 'Accessories'],
                'dashboard_focus' => 'Collection stock availability, variant velocity, and pending shipment POs.',
            ],
            'ELECTRONICS_MOBILE' => [
                'code' => 'ELECTRONICS_MOBILE',
                'label' => 'Electronics, Mobile & Appliances',
                'short_label' => 'Electronics / Mobile',
                'description' => 'Serial/IMEI number capture at PO receive & billing, warranty notes, and B2B GST invoicing.',
                'item_categories' => ['Smartphones', 'Laptops', 'Audio & Cables', 'Home Appliances', 'Spares'],
                'dashboard_focus' => 'High-value serial stock, warranty items, and distributor PO receipts.',
            ],
            'WHOLESALE_DISTRIBUTION' => [
                'code' => 'WHOLESALE_DISTRIBUTION',
                'label' => 'Wholesale & Trade Distribution',
                'short_label' => 'Wholesale / Trade',
                'description' => 'Price tier billing (Retail/Wholesale/Dealer), bulk carton sales, and multi-line PO receiving.',
                'item_categories' => ['Bulk Packs', 'Dealer Supply', 'FMCG Cases', 'Hardware', 'Raw Material'],
                'dashboard_focus' => 'Pending purchase orders, dealer price tiers, and godown dispatch readiness.',
            ],
        ];
    }
}
