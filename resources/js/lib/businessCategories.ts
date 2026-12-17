export type BusinessCategoryCode =
    | 'GENERAL_RETAIL'
    | 'PHARMACY'
    | 'RESTAURANT_CAFE'
    | 'APPAREL_FOOTWEAR'
    | 'ELECTRONICS_MOBILE'
    | 'WHOLESALE_DISTRIBUTION';

export interface PosSettings {
    show_shift_totals_on_pos?: boolean;
    allow_pos_returns?: boolean;
    allow_item_discount?: boolean;
    allow_global_discount?: boolean;
    pos_mode?: 'SALE_ONLY' | 'SALE_AND_RECEIVE';
}

export interface BusinessCategoryInfo {
    code: BusinessCategoryCode | string;
    label: string;
    short_label: string;
    description: string;
    item_categories: string[];
    dashboard_focus: string;
}

export const DEFAULT_BUSINESS_CATEGORIES: Record<string, BusinessCategoryInfo> = {
    GENERAL_RETAIL: {
        code: 'GENERAL_RETAIL',
        label: 'Kirana & General Retail',
        short_label: 'Retail / Kirana',
        description: 'Fast barcode billing, MRP & weight items, walk-in checkout, and PO stock receiving.',
        item_categories: ['Groceries', 'Beverages', 'Personal Care', 'Household', 'Snacks'],
        dashboard_focus: 'Daily counter velocity, fast moving staples, and pending vendor stock orders.',
    },
    PHARMACY: {
        code: 'PHARMACY',
        label: 'Pharmacy & Medical Store',
        short_label: 'Pharmacy',
        description: 'Batch & expiry visibility on counter, doctor/Rx reference, and batch-tracked PO intake.',
        item_categories: ['Tablets & Capsules', 'Syrups', 'Injections', 'OTC & Wellness', 'Surgical'],
        dashboard_focus: 'Expiring batches, scheduled medicines, and supplier GRN intake.',
    },
    RESTAURANT_CAFE: {
        code: 'RESTAURANT_CAFE',
        label: 'Restaurant, Bakery & Cafe',
        short_label: 'Restaurant / Cafe',
        description: 'Dine-In / Takeaway mode, table & KOT token reference, category menu tabs, and kitchen supply POs.',
        item_categories: ['Beverages', 'Starters', 'Main Course', 'Bakery & Desserts', 'Combos'],
        dashboard_focus: 'Table/token throughput, kitchen ingredient POs, and menu category mix.',
    },
    APPAREL_FOOTWEAR: {
        code: 'APPAREL_FOOTWEAR',
        label: 'Apparel, Boutique & Footwear',
        short_label: 'Apparel / Footwear',
        description: 'Size/color variant tags, seasonal collections, quick exchange tagging, and supplier inward.',
        item_categories: ['Men Wear', 'Women Wear', 'Kids', 'Footwear', 'Accessories'],
        dashboard_focus: 'Collection stock availability, variant velocity, and pending shipment POs.',
    },
    ELECTRONICS_MOBILE: {
        code: 'ELECTRONICS_MOBILE',
        label: 'Electronics, Mobile & Appliances',
        short_label: 'Electronics / Mobile',
        description: 'Serial/IMEI number capture at PO receive & billing, warranty notes, and B2B GST invoicing.',
        item_categories: ['Smartphones', 'Laptops', 'Audio & Cables', 'Home Appliances', 'Spares'],
        dashboard_focus: 'High-value serial stock, warranty items, and distributor PO receipts.',
    },
    WHOLESALE_DISTRIBUTION: {
        code: 'WHOLESALE_DISTRIBUTION',
        label: 'Wholesale & Trade Distribution',
        short_label: 'Wholesale / Trade',
        description: 'Price tier billing (Retail/Wholesale/Dealer), bulk carton sales, and multi-line PO receiving.',
        item_categories: ['Bulk Packs', 'Dealer Supply', 'FMCG Cases', 'Hardware', 'Raw Material'],
        dashboard_focus: 'Pending purchase orders, dealer price tiers, and godown dispatch readiness.',
    },
};

export const CATEGORY_CODES: BusinessCategoryCode[] = [
    'GENERAL_RETAIL',
    'PHARMACY',
    'RESTAURANT_CAFE',
    'APPAREL_FOOTWEAR',
    'ELECTRONICS_MOBILE',
    'WHOLESALE_DISTRIBUTION',
];

export function resolveCategoryMeta(
    code?: string | null,
    serverCatalog?: Record<string, BusinessCategoryInfo> | null,
): BusinessCategoryInfo {
    const key = code && (serverCatalog?.[code] || DEFAULT_BUSINESS_CATEGORIES[code]) ? code : 'GENERAL_RETAIL';
    return serverCatalog?.[key] ?? DEFAULT_BUSINESS_CATEGORIES[key];
}

export interface CategoryTile {
    title: string;
    value: string;
    hint: string;
    tone: 'emerald' | 'indigo' | 'amber' | 'rose' | 'slate';
    href?: string;
}

export function buildCategoryDashboardTiles(
    categoryCode: string | null | undefined,
    metrics: {
        todayPosCount?: number;
        pendingPoCount?: number;
        lowStockCount?: number;
        expiryAlertsCount?: number;
        stockValueFormatted?: string;
    },
    mode: 'PRO' | 'SIMPLE',
): CategoryTile[] {
    const code = categoryCode && DEFAULT_BUSINESS_CATEGORIES[categoryCode] ? categoryCode : 'GENERAL_RETAIL';
    const posCount = String(metrics.todayPosCount ?? 0);
    const poCount = String(metrics.pendingPoCount ?? 0);
    const lowCount = String(metrics.lowStockCount ?? 0);
    const expCount = String(metrics.expiryAlertsCount ?? 0);
    const stockVal = metrics.stockValueFormatted ?? '₹0.00';

    const invHref = mode === 'PRO' ? '/pro/inventory' : '/simple/stock';
    const docsHref = mode === 'PRO' ? '/pro/documents' : '/simple/bill';

    switch (code) {
        case 'PHARMACY':
            return [
                {
                    title: 'Expiring Batches Alert',
                    value: `${expCount} Batches`,
                    hint: 'Monitor near-expiry medicine lots',
                    tone: Number(expCount) > 0 ? 'rose' : 'emerald',
                    href: invHref,
                },
                {
                    title: 'Pending Supplier POs',
                    value: `${poCount} Open POs`,
                    hint: 'Receive batch/expiry GRN on POS or Docs',
                    tone: Number(poCount) > 0 ? 'amber' : 'slate',
                    href: '/pos',
                },
                {
                    title: 'Reorder Medicines',
                    value: `${lowCount} SKUs Low`,
                    hint: 'Below reorder threshold',
                    tone: Number(lowCount) > 0 ? 'amber' : 'emerald',
                    href: invHref,
                },
                {
                    title: 'Counter Bills Today',
                    value: `${posCount} Rx Bills`,
                    hint: 'Patient / Doctor Ref checkout enabled',
                    tone: 'indigo',
                    href: '/pos',
                },
            ];
        case 'RESTAURANT_CAFE':
            return [
                {
                    title: 'Orders Served Today',
                    value: `${posCount} Orders`,
                    hint: 'Dine-In / Takeaway & Token counter active',
                    tone: 'emerald',
                    href: '/pos',
                },
                {
                    title: 'Kitchen Supply POs',
                    value: `${poCount} Pending`,
                    hint: 'Incoming vendor ingredient deliveries',
                    tone: Number(poCount) > 0 ? 'amber' : 'slate',
                    href: '/pos',
                },
                {
                    title: 'Pantry & Stock Value',
                    value: stockVal,
                    hint: `${lowCount} ingredients low on stock`,
                    tone: 'indigo',
                    href: invHref,
                },
                {
                    title: 'Menu GST Billing',
                    value: '5% / 18% Ready',
                    hint: 'Category menu tabs tuned on POS',
                    tone: 'slate',
                    href: docsHref,
                },
            ];
        case 'APPAREL_FOOTWEAR':
            return [
                {
                    title: 'Collection Inventory',
                    value: stockVal,
                    hint: 'Size & style catalog valuation',
                    tone: 'indigo',
                    href: invHref,
                },
                {
                    title: 'Incoming Shipments',
                    value: `${poCount} Open POs`,
                    hint: 'Check off arrived cartons at counter',
                    tone: Number(poCount) > 0 ? 'amber' : 'slate',
                    href: '/pos',
                },
                {
                    title: 'Fast Movers / Reorder',
                    value: `${lowCount} Low SKUs`,
                    hint: 'Sizes running out at store',
                    tone: Number(lowCount) > 0 ? 'amber' : 'emerald',
                    href: invHref,
                },
                {
                    title: 'Walk-in Counter Bills',
                    value: `${posCount} Today`,
                    hint: 'Category & variant quick search',
                    tone: 'emerald',
                    href: '/pos',
                },
            ];
        case 'ELECTRONICS_MOBILE':
            return [
                {
                    title: 'High-Value Stock',
                    value: stockVal,
                    hint: 'Serial / IMEI inventory on hand',
                    tone: 'indigo',
                    href: invHref,
                },
                {
                    title: 'Distributor POs Due',
                    value: `${poCount} Open POs`,
                    hint: 'Scan IMEI/Serial numbers on PO receive',
                    tone: Number(poCount) > 0 ? 'amber' : 'slate',
                    href: '/pos',
                },
                {
                    title: 'B2B & GST Invoices',
                    value: 'Serial + HSN',
                    hint: 'GSTIN input & warranty reference capture',
                    tone: 'emerald',
                    href: docsHref,
                },
                {
                    title: 'Counter Bills Today',
                    value: `${posCount} Units`,
                    hint: 'Serial/IMEI note stored on receipt',
                    tone: 'slate',
                    href: '/pos',
                },
            ];
        case 'WHOLESALE_DISTRIBUTION':
            return [
                {
                    title: 'Pending Purchase Orders',
                    value: `${poCount} Open POs`,
                    hint: 'Ready for counter/godown GRN check-in',
                    tone: Number(poCount) > 0 ? 'amber' : 'slate',
                    href: '/pos',
                },
                {
                    title: 'Godown Valuation',
                    value: stockVal,
                    hint: `${lowCount} items below reorder point`,
                    tone: 'indigo',
                    href: invHref,
                },
                {
                    title: 'Price Tiers Active',
                    value: 'Wholesale / Dealer',
                    hint: 'Multi-tier rate billing supported on POS',
                    tone: 'emerald',
                    href: '/pro/inventory',
                },
                {
                    title: 'Counter / Dispatch Bills',
                    value: `${posCount} Today`,
                    hint: 'Quick party selection & PO convert',
                    tone: 'slate',
                    href: docsHref,
                },
            ];
        case 'GENERAL_RETAIL':
        default:
            return [
                {
                    title: 'POS Sales Today',
                    value: `${posCount} Bills`,
                    hint: 'Fast barcode & category-tab checkout',
                    tone: 'emerald',
                    href: '/pos',
                },
                {
                    title: 'Pending Stock Orders',
                    value: `${poCount} Open POs`,
                    hint: 'Receive supplier deliveries on POS counter',
                    tone: Number(poCount) > 0 ? 'amber' : 'slate',
                    href: '/pos',
                },
                {
                    title: 'Low Stock Watch',
                    value: `${lowCount} Items`,
                    hint: 'Items needing reorder',
                    tone: Number(lowCount) > 0 ? 'rose' : 'emerald',
                    href: invHref,
                },
                {
                    title: 'Shelf Valuation',
                    value: stockVal,
                    hint: 'FIFO / AVCO live closing stock',
                    tone: 'indigo',
                    href: invHref,
                },
            ];
    }
}
