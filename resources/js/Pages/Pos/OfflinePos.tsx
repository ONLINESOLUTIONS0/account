import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Banknote,
    Barcode,
    CheckCircle2,
    ClipboardCheck,
    CreditCard,
    Lock,
    Minus,
    PackageCheck,
    PauseCircle,
    Plus,
    Printer,
    QrCode,
    Receipt,
    RefreshCw,
    RotateCcw,
    ShoppingBag,
    Smartphone,
    Tag,
    Trash2,
    Truck,
    UserCheck,
    Wifi,
    WifiOff,
    X,
} from 'lucide-react';
import { fmtINR } from '../../lib/format';
import {
    resolveCategoryMeta,
    type BusinessCategoryInfo,
    type PosSettings,
} from '../../lib/businessCategories';
import {
    clearSyncedOfflinePosBills,
    enqueueOfflinePosBill,
    generateIdempotencyKey,
    listPendingOfflinePosBills,
    loadOfflineCatalog,
    saveOfflineCatalog,
    type OfflineCatalogItem,
    type QueuedOfflinePosBill,
} from '../../pwa/offlinePosStore';

interface CartLine {
    item: OfflineCatalogItem;
    qty: number;
    unitPriceMinor: number;
    discountBps: number;
    priceSource: string;
}

interface ParkedBill {
    id: string;
    label: string;
    partyId: string;
    priceListId: string;
    serviceMode: string;
    orderReference: string;
    extraDiscountMinor: number;
    lines: Array<{ itemId: number; qty: number; discountBps: number }>;
    parkedAt: string;
}

interface PendingPurchaseOrderLine {
    id: number;
    line_no: number;
    item_id: number | null;
    item_code?: string | null;
    description: string;
    unit_name: string;
    ordered_qty: number;
    received_qty: number;
    remaining_qty: number;
    track_batches: boolean;
    track_expiry: boolean;
    track_serials: boolean;
}

interface PendingPurchaseOrder {
    id: number;
    doc_no: string;
    doc_date: string;
    status: string;
    party_id: number;
    party_name: string;
    notes?: string | null;
    lines: PendingPurchaseOrderLine[];
}

interface PriceListEntry {
    item_id: number;
    min_qty: string;
    unit_price_minor: number;
    discount_bps: number;
}

interface PriceList {
    id: number;
    code: string;
    name: string;
    tier: string;
    items?: PriceListEntry[];
}

interface PosProps {
    company: { id: number; name: string; base_currency: string };
    activeBranch: { id: number; code: string; name: string };
    activeFy: { id: number; code: string };
    businessCategory: string;
    businessCategories?: Record<string, BusinessCategoryInfo>;
    posSettings: PosSettings;
    posSession: {
        id: number;
        counter_code: string;
        cashier_name: string;
        godown_id?: number;
        opening_cash_minor?: number;
        cash_sales_minor?: number;
        upi_sales_minor?: number;
        card_sales_minor?: number;
        cash_in_minor?: number;
        cash_out_minor?: number;
        expected_cash_minor?: number;
    } | null;
    lastClosedSession?: {
        id: number;
        counter_code: string;
        cashier_name: string;
        closed_at: string | null;
        opening_cash_minor: number;
        cash_sales_minor: number;
        upi_sales_minor: number;
        card_sales_minor: number;
        expected_cash_minor: number;
        counted_cash_minor: number;
        cash_variance_minor: number;
    } | null;
    posInvoices?: Array<{
        id: number;
        receipt_no: string;
        bill_date: string;
        service_mode?: string | null;
        order_reference?: string | null;
        discount_minor?: number;
        grand_total_minor: number;
        status: string;
        returned_at?: string | null;
        payments_json?: Array<{ method: string; amount_minor: number }>;
        thermal_payload_json?: {
            receipt_no?: string;
            date?: string;
            counter?: string;
            cashier?: string;
            service_mode?: string | null;
            order_reference?: string | null;
            items?: Array<{ sku: string; name: string; qty: number | string; unit_price_minor: number; taxable_minor: number; cgst_minor: number; sgst_minor: number }>;
            discount_minor?: number;
            taxable_minor?: number;
            cgst_minor?: number;
            sgst_minor?: number;
            grand_total_minor?: number;
            payments?: Array<{ method: string; amount_minor: number }>;
        };
    }>;
    pendingPurchaseOrders?: PendingPurchaseOrder[];
    vendors?: Array<{ id: number; name: string; phone?: string | null }>;
    godowns: Array<{ id: number; code: string; name: string }>;
    priceLists?: PriceList[];
    bankAccounts?: Array<{
        id: number;
        bank_name: string;
        upi_vpa: string | null;
        upi_merchant_name: string | null;
        upi_merchant_code: string | null;
    }>;
    catalog: OfflineCatalogItem[];
    parties: Array<{ id: number; name: string; phone?: string | null; gstin?: string | null }>;
    defaultDate: string;
}

const PARKED_STORAGE_KEY = 'ledgercraft_pos_parked_v1';

function buildUpiUri(vpa: string, name: string, amountMinor: number, mc: string | null, tr: string): string {
    const params = new URLSearchParams({
        pa: vpa,
        pn: name,
        am: (amountMinor / 100).toFixed(2),
        cu: 'INR',
        tr,
    });
    if (mc) params.set('mc', mc);
    return `upi://pay?${params.toString()}`;
}

export default function OfflinePos(props: PosProps) {
    const {
        company,
        activeBranch,
        activeFy,
        businessCategory,
        businessCategories,
        posSettings,
        posSession,
        lastClosedSession,
        posInvoices = [],
        pendingPurchaseOrders = [],
        vendors = [],
        godowns,
        priceLists = [],
        bankAccounts = [],
        catalog: initialCatalog,
        parties,
        defaultDate,
    } = props;

    const { flash, errors: pageErrors } = usePage().props as {
        flash?: { success?: string | null; error?: string | null };
        errors?: Record<string, string>;
    };

    const showShiftTotals = Boolean(posSettings?.show_shift_totals_on_pos);
    const allowPoReceive = (posSettings?.pos_mode ?? 'SALE_AND_RECEIVE') === 'SALE_AND_RECEIVE';
    const allowReturns = Boolean(posSettings?.allow_pos_returns);
    const allowItemDiscount = posSettings?.allow_item_discount !== false;
    const allowGlobalDiscount = Boolean(posSettings?.allow_global_discount);

    const categoryMeta = resolveCategoryMeta(businessCategory, businessCategories);

    const [activeMode, setActiveMode] = useState<'SALE' | 'RECEIVE_PO'>('SALE');
    const [isOnline, setIsOnline] = useState<boolean>(typeof navigator !== 'undefined' ? navigator.onLine : true);
    const [catalog, setCatalog] = useState<OfflineCatalogItem[]>(initialCatalog);
    const [search, setSearch] = useState('');
    const [selectedItemCategory, setSelectedItemCategory] = useState<string>('ALL');
    const [cart, setCart] = useState<CartLine[]>([]);
    const [partyId, setPartyId] = useState<string>('');
    const [priceListId, setPriceListId] = useState<string>(() => {
        if (businessCategory === 'WHOLESALE_DISTRIBUTION') {
            const ws = priceLists.find((p) => p.tier === 'WHOLESALE' || p.tier === 'DEALER');
            return ws ? String(ws.id) : '';
        }
        return '';
    });
    const [serviceMode, setServiceMode] = useState<string>(() => (businessCategory === 'RESTAURANT_CAFE' ? 'DINE_IN' : 'COUNTER'));
    const [orderReference, setOrderReference] = useState<string>('');
    const [paymentMode, setPaymentMode] = useState<'CASH' | 'UPI' | 'CARD'>('CASH');
    const [extraDiscountRupees, setExtraDiscountRupees] = useState<string>('0');
    const [pendingCount, setPendingCount] = useState(0);
    const [statusMsg, setStatusMsg] = useState<string | null>(null);
    const [syncing, setSyncing] = useState(false);

    // Purchase Order Receive state (Tab 2)
    const [receiveSubMode, setReceiveSubMode] = useState<'PO' | 'DIRECT'>(() =>
        pendingPurchaseOrders.length > 0 ? 'PO' : 'DIRECT'
    );
    const [poSearch, setPoSearch] = useState('');
    const [selectedPoId, setSelectedPoId] = useState<number | null>(() => pendingPurchaseOrders[0]?.id ?? null);
    const [receiveGodownId, setReceiveGodownId] = useState<string>(() => String(posSession?.godown_id ?? godowns[0]?.id ?? ''));
    const [receiveDate, setReceiveDate] = useState<string>(defaultDate);
    const [challanNo, setChallanNo] = useState<string>('');
    const [directVendorId, setDirectVendorId] = useState<string>(String(vendors[0]?.id ?? ''));
    const [showBatchCols, setShowBatchCols] = useState<boolean>(
        () => businessCategory === 'PHARMACY' || businessCategory === 'ELECTRONICS_MOBILE'
    );
    const [poLineInputs, setPoLineInputs] = useState<
        Record<number, { qty: string; batch_no: string; expiry_date: string; serial_text: string }>
    >({});
    const [directLines, setDirectLines] = useState<
        Array<{ item_id: string; quantity: string; batch_no: string; expiry_date: string; serial_text: string }>
    >(() => [
        { item_id: String(initialCatalog[0]?.id ?? ''), quantity: '1', batch_no: '', expiry_date: '', serial_text: '' },
    ]);
    const [receivingBusy, setReceivingBusy] = useState(false);

    // Counter Open / Blind Close / Receipts / Receipt Print modals
    const [openForm, setOpenForm] = useState({
        counter_code: 'CTR-1',
        godown_id: String(godowns[0]?.id ?? ''),
        opening_cash: '2000',
    });
    const [closeModalOpen, setCloseModalOpen] = useState(false);
    const [countedCash, setCountedCash] = useState('0');
    const [drawerModalOpen, setDrawerModalOpen] = useState(false);
    const [drawerForm, setDrawerForm] = useState({ direction: 'IN' as 'IN' | 'OUT', amount: '500', reason: '' });
    const [xReportOpen, setXReportOpen] = useState(false);
    const [historyOpen, setHistoryOpen] = useState(false);
    const [upiQrModal, setUpiQrModal] = useState<{ vpa: string; merchant: string; mc: string | null; amountMinor: number; billNo: string } | null>(null);
    const [receiptPreview, setReceiptPreview] = useState<{
        receiptNo: string;
        date: string;
        counter: string;
        cashier: string;
        serviceMode?: string | null;
        orderReference?: string | null;
        items: Array<{ name: string; sku: string; qty: number; unitPriceMinor: number; discountMinor: number; taxableMinor: number; gstMinor: number }>;
        discountMinor: number;
        grandTotalMinor: number;
        paymentMode: string;
    } | null>(null);

    const [parkedBills, setParkedBills] = useState<ParkedBill[]>(() => {
        if (typeof window === 'undefined') return [];
        try {
            const raw = window.localStorage.getItem(PARKED_STORAGE_KEY);
            return raw ? JSON.parse(raw) : [];
        } catch {
            return [];
        }
    });
    const [showParkedModal, setShowParkedModal] = useState(false);
    const [showOfflineQueue, setShowOfflineQueue] = useState(false);
    const [queuedList, setQueuedList] = useState<QueuedOfflinePosBill[]>([]);

    const scanInputRef = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (initialCatalog.length > 0) {
            setCatalog(initialCatalog);
            saveOfflineCatalog(initialCatalog).catch(() => {});
        } else {
            loadOfflineCatalog()
                .then((cached: OfflineCatalogItem[]) => {
                    if (cached.length > 0) setCatalog(cached);
                })
                .catch(() => {});
        }
        listPendingOfflinePosBills()
            .then((rows) => setPendingCount(rows.length))
            .catch(() => {});
    }, [initialCatalog]);

    useEffect(() => {
        if (businessCategory === 'RESTAURANT_CAFE' && !['DINE_IN', 'TAKEAWAY', 'DELIVERY'].includes(serviceMode)) {
            setServiceMode('DINE_IN');
        } else if (businessCategory !== 'RESTAURANT_CAFE') {
            setServiceMode('COUNTER');
        }
    }, [businessCategory, serviceMode]);

    // Sync PO receive inputs whenever the selected PO changes
    const selectedPo = useMemo(
        () => pendingPurchaseOrders.find((p) => p.id === selectedPoId) ?? pendingPurchaseOrders[0] ?? null,
        [pendingPurchaseOrders, selectedPoId]
    );

    useEffect(() => {
        if (!selectedPo) return;
        const init: Record<number, { qty: string; batch_no: string; expiry_date: string; serial_text: string }> = {};
        for (const l of selectedPo.lines) {
            init[l.id] = {
                qty: String(l.remaining_qty),
                batch_no: '',
                expiry_date: '',
                serial_text: '',
            };
        }
        setPoLineInputs(init);
    }, [selectedPo?.id]);

    const itemCategoryTabs = useMemo(() => {
        const set = new Set<string>();
        let hasUncategorized = false;
        for (const item of catalog) {
            const c = item.category?.trim();
            if (c) set.add(c);
            else hasUncategorized = true;
        }
        const sorted = Array.from(set).sort((a, b) => a.localeCompare(b));
        return { named: sorted, hasUncategorized };
    }, [catalog]);

    const filteredCatalog = useMemo(() => {
        const q = search.trim().toLowerCase();
        return catalog.filter((it) => {
            if (selectedItemCategory !== 'ALL') {
                if (selectedItemCategory === '__UNCATEGORIZED__') {
                    if (it.category && it.category.trim() !== '') return false;
                } else if ((it.category?.trim() ?? '') !== selectedItemCategory) {
                    return false;
                }
            }
            if (!q) return true;
            return (
                it.name.toLowerCase().includes(q) ||
                it.sku.toLowerCase().includes(q) ||
                (it.barcode ?? '').toLowerCase().includes(q) ||
                (it.category ?? '').toLowerCase().includes(q)
            );
        });
    }, [catalog, search, selectedItemCategory]);

    const filteredPendingPos = useMemo(() => {
        const q = poSearch.trim().toLowerCase();
        if (!q) return pendingPurchaseOrders;
        return pendingPurchaseOrders.filter(
            (po) =>
                po.doc_no.toLowerCase().includes(q) ||
                po.party_name.toLowerCase().includes(q) ||
                po.lines.some((l) => l.description.toLowerCase().includes(q))
        );
    }, [pendingPurchaseOrders, poSearch]);

    const resolvePriceFor = useCallback(
        (item: OfflineCatalogItem, qty: number): { unitPriceMinor: number; discountBps: number; source: string } => {
            const plId = priceListId ? Number(priceListId) : 0;
            if (plId > 0) {
                const pl = priceLists.find((p) => p.id === plId);
                const matches = (pl?.items ?? [])
                    .filter((e) => e.item_id === item.id && qty >= Number(e.min_qty || 1))
                    .sort((a, b) => Number(b.min_qty) - Number(a.min_qty));
                if (matches[0]) {
                    return {
                        unitPriceMinor: matches[0].unit_price_minor,
                        discountBps: allowItemDiscount ? matches[0].discount_bps : 0,
                        source: pl?.code ?? 'TIER',
                    };
                }
            }
            return { unitPriceMinor: item.selling_price_minor, discountBps: 0, source: 'MRP' };
        },
        [priceListId, priceLists, allowItemDiscount]
    );

    useEffect(() => {
        setCart((prev) =>
            prev.map((l) => {
                const r = resolvePriceFor(l.item, l.qty);
                return { ...l, unitPriceMinor: r.unitPriceMinor, priceSource: r.source };
            })
        );
    }, [resolvePriceFor]);

    const refreshQueueList = async () => {
        const rows = await listPendingOfflinePosBills();
        setPendingCount(rows.length);
        setQueuedList(rows);
    };

    const handleSyncQueue = useCallback(async () => {
        if (!navigator.onLine) return;
        const pending = await listPendingOfflinePosBills();
        if (pending.length === 0) {
            setPendingCount(0);
            return;
        }
        setSyncing(true);
        router.post(
            '/pos/sync-offline',
            { company_id: company.id, bills: pending } as never,
            {
                preserveScroll: true,
                onSuccess: async () => {
                    await clearSyncedOfflinePosBills(pending.map((p: QueuedOfflinePosBill) => p.idempotency_key));
                    await refreshQueueList();
                    setStatusMsg(`Synced ${pending.length} bill(s) to ledger & stock.`);
                },
                onError: () => {
                    setStatusMsg('Sync paused — please inspect pending bills or stock availability.');
                },
                onFinish: () => setSyncing(false),
            }
        );
    }, [company.id]);

    useEffect(() => {
        const goOnline = () => {
            setIsOnline(true);
            void handleSyncQueue();
        };
        const goOffline = () => setIsOnline(false);
        window.addEventListener('online', goOnline);
        window.addEventListener('offline', goOffline);
        return () => {
            window.removeEventListener('online', goOnline);
            window.removeEventListener('offline', goOffline);
        };
    }, [handleSyncQueue]);

    const addToCart = (item: OfflineCatalogItem) => {
        setCart((prev) => {
            const idx = prev.findIndex((l) => l.item.id === item.id);
            const nextQty = idx >= 0 ? prev[idx].qty + 1 : 1;
            const resolved = resolvePriceFor(item, nextQty);
            if (idx >= 0) {
                return prev.map((l, i) =>
                    i === idx ? { ...l, qty: nextQty, unitPriceMinor: resolved.unitPriceMinor, priceSource: resolved.source } : l
                );
            }
            return [
                ...prev,
                {
                    item,
                    qty: 1,
                    unitPriceMinor: resolved.unitPriceMinor,
                    discountBps: resolved.discountBps,
                    priceSource: resolved.source,
                },
            ];
        });
    };

    const handleBarcodeEnter = (e: React.KeyboardEvent<HTMLInputElement>) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const q = search.trim().toLowerCase();
        if (!q) return;
        const exact = catalog.find(
            (it) => it.sku.toLowerCase() === q || (it.barcode ?? '').toLowerCase() === q
        );
        if (exact) {
            addToCart(exact);
            setSearch('');
        } else if (filteredCatalog.length === 1) {
            addToCart(filteredCatalog[0]);
            setSearch('');
        }
    };

    const updateQty = (itemId: number, delta: number) => {
        setCart((prev) =>
            prev
                .map((l) => {
                    if (l.item.id !== itemId) return l;
                    const nq = Math.max(0, l.qty + delta);
                    const r = resolvePriceFor(l.item, Math.max(1, nq));
                    return { ...l, qty: nq, unitPriceMinor: r.unitPriceMinor, priceSource: r.source };
                })
                .filter((l) => l.qty > 0)
        );
    };

    const updateLineDisc = (itemId: number, pctStr: string) => {
        if (!allowItemDiscount) return;
        const bps = Math.max(0, Math.min(5000, Math.round((Number(pctStr) || 0) * 100)));
        setCart((prev) => prev.map((l) => (l.item.id === itemId ? { ...l, discountBps: bps } : l)));
    };

    const totals = useMemo(() => {
        let subtotalGross = 0;
        let lineDiscountMinor = 0;
        let taxableSum = 0;
        let gstSum = 0;
        const linesDetail = cart.map((l) => {
            const gross = Math.round(l.qty * l.unitPriceMinor);
            const disc = allowItemDiscount ? Math.round((gross * l.discountBps) / 10000) : 0;
            const net = Math.max(0, gross - disc);
            const rate = l.item.gst_rate_bps;
            const taxable = rate > 0 ? Math.round((net * 10000) / (10000 + rate)) : net;
            const gst = net - taxable;
            subtotalGross += gross;
            lineDiscountMinor += disc;
            taxableSum += taxable;
            gstSum += gst;
            return { ...l, gross, disc, net, taxable, gst };
        });

        const rawExtra = allowGlobalDiscount ? Math.max(0, Math.round((Number(extraDiscountRupees) || 0) * 100)) : 0;
        const afterLine = Math.max(0, subtotalGross - lineDiscountMinor);
        const extraDisc = Math.min(afterLine, rawExtra);
        const grandTotal = Math.max(0, afterLine - extraDisc);
        const totalDiscount = lineDiscountMinor + extraDisc;

        return {
            linesDetail,
            taxableSum,
            gstSum,
            totalDiscount,
            extraDisc,
            grandTotal,
        };
    }, [cart, extraDiscountRupees, allowItemDiscount, allowGlobalDiscount]);

    const saveParkedBills = (next: ParkedBill[]) => {
        setParkedBills(next);
        try {
            window.localStorage.setItem(PARKED_STORAGE_KEY, JSON.stringify(next));
        } catch {
            // ignore quota errors
        }
    };

    const holdCurrentBill = () => {
        if (cart.length === 0) return;
        const label =
            parties.find((p) => String(p.id) === partyId)?.name ??
            (orderReference.trim() ? `${serviceMode} · ${orderReference.trim()}` : `Walk-in (${cart.length} items)`);
        const held: ParkedBill = {
            id: `HOLD-${Date.now()}`,
            label,
            partyId,
            priceListId,
            serviceMode,
            orderReference,
            extraDiscountMinor: totals.extraDisc,
            lines: cart.map((l) => ({ itemId: l.item.id, qty: l.qty, discountBps: l.discountBps })),
            parkedAt: new Date().toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' }),
        };
        saveParkedBills([held, ...parkedBills]);
        setCart([]);
        setExtraDiscountRupees('0');
        setOrderReference('');
        setStatusMsg(`Bill held (${label}).`);
    };

    const resumeParkedBill = (held: ParkedBill) => {
        const nextLines: CartLine[] = [];
        for (const hl of held.lines) {
            const it = catalog.find((c) => c.id === hl.itemId);
            if (it) {
                const r = resolvePriceFor(it, hl.qty);
                nextLines.push({
                    item: it,
                    qty: hl.qty,
                    unitPriceMinor: r.unitPriceMinor,
                    discountBps: allowItemDiscount ? hl.discountBps : 0,
                    priceSource: r.source,
                });
            }
        }
        setCart(nextLines);
        setPartyId(held.partyId);
        setPriceListId(held.priceListId);
        if (held.serviceMode) setServiceMode(held.serviceMode);
        setOrderReference(held.orderReference ?? '');
        setExtraDiscountRupees((held.extraDiscountMinor / 100).toFixed(2));
        saveParkedBills(parkedBills.filter((b) => b.id !== held.id));
        setShowParkedModal(false);
    };

    const distributeExtraDiscount = () => {
        const lineNets = cart.map((l) => Math.max(0, Math.round(l.qty * l.unitPriceMinor) - Math.round((l.qty * l.unitPriceMinor * (allowItemDiscount ? l.discountBps : 0)) / 10000)));
        const sumNets = lineNets.reduce((a, b) => a + b, 0);
        let remainingExtra = totals.extraDisc;

        return totals.linesDetail.map((l, idx) => {
            let addDisc = 0;
            if (remainingExtra > 0 && sumNets > 0) {
                addDisc = idx === totals.linesDetail.length - 1
                    ? remainingExtra
                    : Math.round((totals.extraDisc * lineNets[idx]) / sumNets);
                addDisc = Math.min(remainingExtra, Math.max(0, l.net));
                remainingExtra -= addDisc;
            }
            const totalLineDisc = l.disc + addDisc;
            return {
                item_id: l.item.id,
                quantity: String(l.qty),
                unit_price_minor: l.unitPriceMinor,
                discount_bps: allowItemDiscount ? l.discountBps : 0,
                discount_minor: totalLineDisc > 0 ? totalLineDisc : undefined,
                tax_inclusive: true,
            };
        });
    };

    const checkout = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!posSession || cart.length === 0) return;

        const key = generateIdempotencyKey();
        const offNo = `OFF/${posSession.counter_code}/${String(Date.now()).slice(-6)}`;

        const payloadBill: QueuedOfflinePosBill = {
            idempotency_key: key,
            offline_bill_no: offNo,
            pos_session_id: posSession.id,
            bill_date: defaultDate,
            party_id: partyId ? Number(partyId) : null,
            price_list_id: priceListId ? Number(priceListId) : null,
            service_mode: serviceMode || null,
            order_reference: orderReference.trim() || null,
            items: distributeExtraDiscount(),
            payments: [{ method: paymentMode, amount_minor: totals.grandTotal }],
            grand_total_minor: totals.grandTotal,
            created_at: new Date().toISOString(),
        };

        const preview = {
            receiptNo: offNo,
            date: defaultDate,
            counter: posSession.counter_code,
            cashier: posSession.cashier_name,
            serviceMode,
            orderReference: orderReference.trim() || null,
            items: totals.linesDetail.map((l) => ({
                name: l.item.name,
                sku: l.item.sku,
                qty: l.qty,
                unitPriceMinor: l.unitPriceMinor,
                discountMinor: l.disc,
                taxableMinor: l.taxable,
                gstMinor: l.gst,
            })),
            discountMinor: totals.totalDiscount,
            grandTotalMinor: totals.grandTotal,
            paymentMode,
        };

        if (!isOnline) {
            await enqueueOfflinePosBill(payloadBill);
            await refreshQueueList();
            setReceiptPreview(preview);
            setCart([]);
            setExtraDiscountRupees('0');
            setOrderReference('');
            setStatusMsg(`Saved OFFLINE (${offNo}). Queued for auto-sync.`);
            return;
        }

        router.post(
            '/pos/sync-offline',
            { company_id: company.id, bills: [payloadBill] } as never,
            {
                preserveScroll: true,
                onSuccess: () => {
                    setReceiptPreview(preview);
                    setCart([]);
                    setExtraDiscountRupees('0');
                    setOrderReference('');
                    setStatusMsg(`Sale completed via ${paymentMode}.`);
                },
                onError: async (errs) => {
                    if (!navigator.onLine) {
                        await enqueueOfflinePosBill(payloadBill);
                        await refreshQueueList();
                        setReceiptPreview(preview);
                        setCart([]);
                        setExtraDiscountRupees('0');
                        setOrderReference('');
                        setStatusMsg(`Connection dropped — bill queued offline (${offNo}).`);
                    } else {
                        const firstErr = Object.values(errs)[0];
                        setStatusMsg(firstErr || 'Could not post bill. Verify stock or quantities.');
                    }
                },
            }
        );
    };

    const showUpiCustomerQr = () => {
        if (totals.grandTotal <= 0) return;
        const primaryUpi = bankAccounts.find((b) => b.upi_vpa);
        if (!primaryUpi?.upi_vpa) {
            setStatusMsg('Configure a Bank UPI VPA in Banking before showing UPI QR.');
            return;
        }
        setUpiQrModal({
            vpa: primaryUpi.upi_vpa,
            merchant: primaryUpi.upi_merchant_name || company.name,
            mc: primaryUpi.upi_merchant_code,
            amountMinor: totals.grandTotal,
            billNo: `POS-${Date.now().toString().slice(-6)}`,
        });
    };

    const submitPoReceive = (e: React.FormEvent) => {
        e.preventDefault();
        if (!posSession) return;

        if (receiveSubMode === 'PO') {
            if (!selectedPo) return;
            const linesPayload = selectedPo.lines
                .map((l) => {
                    const inp = poLineInputs[l.id] ?? { qty: String(l.remaining_qty), batch_no: '', expiry_date: '', serial_text: '' };
                    const numQty = Number(inp.qty || 0);
                    if (numQty <= 0) return null;
                    return {
                        source_line_id: l.id,
                        item_id: l.item_id,
                        quantity: numQty,
                        batch_no: inp.batch_no.trim() || null,
                        expiry_date: inp.expiry_date || null,
                        serial_nos: inp.serial_text
                            .split(',')
                            .map((s) => s.trim())
                            .filter(Boolean),
                    };
                })
                .filter((x): x is NonNullable<typeof x> => x !== null);

            if (linesPayload.length === 0) {
                setStatusMsg('Enter a receive quantity greater than 0 for at least one PO line.');
                return;
            }

            setReceivingBusy(true);
            router.post(
                '/pos/receive-purchase-order',
                {
                    pos_session_id: posSession.id,
                    purchase_order_id: selectedPo.id,
                    godown_id: receiveGodownId ? Number(receiveGodownId) : null,
                    challan_no: challanNo.trim() || null,
                    receive_date: receiveDate,
                    lines: linesPayload,
                },
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        setChallanNo('');
                        setStatusMsg(`Purchase Order ${selectedPo.doc_no} received into stock.`);
                    },
                    onError: (errs) => {
                        setStatusMsg(Object.values(errs)[0] || 'Could not receive Purchase Order.');
                    },
                    onFinish: () => setReceivingBusy(false),
                }
            );
            return;
        }

        const directPayload = directLines
            .filter((l) => l.item_id && Number(l.quantity) > 0)
            .map((l) => ({
                item_id: Number(l.item_id),
                quantity: Number(l.quantity),
                batch_no: l.batch_no.trim() || null,
                expiry_date: l.expiry_date || null,
                serial_nos: l.serial_text
                    .split(',')
                    .map((s) => s.trim())
                    .filter(Boolean),
            }));

        if (directPayload.length === 0) {
            setStatusMsg('Select an item and enter quantity > 0 to receive stock.');
            return;
        }

        setReceivingBusy(true);
        router.post(
            '/pos/receive-purchase-order',
            {
                pos_session_id: posSession.id,
                purchase_order_id: null,
                supplier_id: directVendorId ? Number(directVendorId) : null,
                godown_id: receiveGodownId ? Number(receiveGodownId) : null,
                challan_no: challanNo.trim() || null,
                receive_date: receiveDate,
                lines: directPayload,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setChallanNo('');
                    setDirectLines([{ item_id: String(catalog[0]?.id ?? ''), quantity: '1', batch_no: '', expiry_date: '', serial_text: '' }]);
                    setStatusMsg('Direct stock receipt saved to inventory.');
                },
                onError: (errs) => {
                    setStatusMsg(Object.values(errs)[0] || 'Could not record stock inward.');
                },
                onFinish: () => setReceivingBusy(false),
            }
        );
    };

    const orderMetaFieldLabel =
        businessCategory === 'RESTAURANT_CAFE'
            ? 'Table / KOT Token #'
            : businessCategory === 'PHARMACY'
              ? 'Doctor / Rx Ref #'
              : businessCategory === 'ELECTRONICS_MOBILE'
                ? 'IMEI / Serial & Warranty'
                : businessCategory === 'APPAREL_FOOTWEAR'
                  ? 'Exchange / Tailoring Tag'
                  : 'Order / Slip Note';

    const orderMetaPlaceholder =
        businessCategory === 'RESTAURANT_CAFE'
            ? 'e.g. Table 4 / KOT-12'
            : businessCategory === 'PHARMACY'
              ? 'e.g. Dr. Verma / Rx-209'
              : businessCategory === 'ELECTRONICS_MOBILE'
                ? 'e.g. IMEI 3548... / 1Yr Wty'
                : 'Optional slip reference';

    return (
        <div className="min-h-screen bg-slate-100 text-slate-900">
            {/* Compact Role-Focused Header (NO sensitive cash/sales totals shown by default!) */}
            <header className="sticky top-0 z-20 flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-950 px-4 py-2.5 text-white shadow-sm">
                <div className="flex flex-wrap items-center gap-3">
                    <Link
                        href="/"
                        className="inline-flex items-center gap-1.5 rounded-xl bg-white/10 px-3 py-1.5 text-xs font-semibold hover:bg-white/20"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" />
                        <span>Home</span>
                    </Link>
                    <div>
                        <div className="flex items-center gap-2 text-sm font-extrabold tracking-tight">
                            <span>{company.name} · Counter POS</span>
                            <span className="rounded-md bg-indigo-500/25 px-2 py-0.5 text-[10px] font-bold text-indigo-200 ring-1 ring-indigo-400/30">
                                {categoryMeta.short_label}
                            </span>
                        </div>
                        <div className="text-[11px] text-slate-400">
                            {activeBranch.name} · {posSession ? `Shift: ${posSession.counter_code} (${posSession.cashier_name})` : 'Counter Closed'}
                        </div>
                    </div>

                    {/* Focused 2-Job Mode Switcher: Sale & Receive PO */}
                    <div className="ml-2 flex rounded-xl bg-slate-800/90 p-1 text-xs font-bold">
                        <button
                            type="button"
                            onClick={() => setActiveMode('SALE')}
                            className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 cursor-pointer transition ${
                                activeMode === 'SALE'
                                    ? 'bg-emerald-500 text-slate-950 shadow-xs'
                                    : 'text-slate-300 hover:text-white'
                            }`}
                        >
                            <ShoppingBag className="h-3.5 w-3.5" />
                            <span>Counter Sale</span>
                        </button>
                        {allowPoReceive && (
                            <button
                                type="button"
                                onClick={() => setActiveMode('RECEIVE_PO')}
                                className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 cursor-pointer transition ${
                                    activeMode === 'RECEIVE_PO'
                                        ? 'bg-amber-400 text-slate-950 shadow-xs'
                                        : 'text-slate-300 hover:text-white'
                                }`}
                            >
                                <Truck className="h-3.5 w-3.5" />
                                <span>Receive Purchase Order</span>
                                {pendingPurchaseOrders.length > 0 && (
                                    <span className="rounded-full bg-slate-950 px-1.5 py-0.5 text-[10px] text-amber-300">
                                        {pendingPurchaseOrders.length}
                                    </span>
                                )}
                            </button>
                        )}
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-2 text-xs">
                    {posSession && (
                        <>
                            {showShiftTotals && (
                                <>
                                    <button
                                        type="button"
                                        onClick={() => setDrawerModalOpen(true)}
                                        className="rounded-xl bg-white/10 px-2.5 py-1.5 font-semibold text-white hover:bg-white/20 cursor-pointer"
                                    >
                                        Cash In/Out
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setXReportOpen(true)}
                                        className="rounded-xl bg-indigo-500/20 px-2.5 py-1.5 font-semibold text-indigo-200 hover:bg-indigo-500/30 cursor-pointer"
                                    >
                                        X-Report
                                    </button>
                                </>
                            )}
                            <button
                                type="button"
                                onClick={() => {
                                    setCountedCash('0');
                                    setCloseModalOpen(true);
                                }}
                                className="inline-flex items-center gap-1 rounded-xl bg-rose-500/20 px-2.5 py-1.5 font-semibold text-rose-200 hover:bg-rose-500/30 cursor-pointer"
                            >
                                <Lock className="h-3.5 w-3.5" />
                                <span>Close Shift</span>
                            </button>
                        </>
                    )}

                    <button
                        type="button"
                        onClick={() => setHistoryOpen(true)}
                        className="inline-flex items-center gap-1 rounded-xl bg-white/10 px-2.5 py-1.5 font-semibold text-slate-200 hover:bg-white/20 cursor-pointer"
                    >
                        <Receipt className="h-3.5 w-3.5" />
                        <span>Receipts ({posInvoices.length})</span>
                    </button>

                    {activeMode === 'SALE' && (
                        <button
                            type="button"
                            onClick={() => setShowParkedModal(true)}
                            className="inline-flex items-center gap-1 rounded-xl bg-amber-500/20 px-2.5 py-1.5 font-semibold text-amber-200 hover:bg-amber-500/30 cursor-pointer"
                        >
                            <PauseCircle className="h-3.5 w-3.5" />
                            <span>Hold ({parkedBills.length})</span>
                        </button>
                    )}

                    <button
                        type="button"
                        onClick={() => {
                            void refreshQueueList();
                            setShowOfflineQueue(true);
                        }}
                        className="inline-flex items-center gap-1 rounded-xl bg-white/10 px-2.5 py-1.5 font-semibold text-slate-200 hover:bg-white/20 cursor-pointer"
                    >
                        {isOnline ? <Wifi className="h-3.5 w-3.5 text-emerald-400" /> : <WifiOff className="h-3.5 w-3.5 text-amber-400" />}
                        <span>{isOnline ? 'Online' : 'Offline'}{pendingCount > 0 ? ` · Q:${pendingCount}` : ''}</span>
                    </button>

                    {pendingCount > 0 && isOnline && (
                        <button
                            type="button"
                            disabled={syncing}
                            onClick={() => void handleSyncQueue()}
                            className="inline-flex items-center gap-1 rounded-xl bg-amber-400 px-3 py-1.5 font-bold text-slate-950 hover:bg-amber-300 cursor-pointer"
                        >
                            <RefreshCw className={`h-3.5 w-3.5 ${syncing ? 'animate-spin' : ''}`} />
                            <span>Sync Now</span>
                        </button>
                    )}
                </div>
            </header>

            {/* Optional Shift Totals Bar: ONLY rendered when Admin explicitly enables show_shift_totals_on_pos */}
            {showShiftTotals && posSession && (
                <div className="grid grid-cols-2 gap-2 border-b border-slate-200 bg-white px-4 py-2 text-xs sm:grid-cols-6">
                    <div>
                        <span className="text-slate-500">Opening Float: </span>
                        <strong className="font-mono">{fmtINR(posSession.opening_cash_minor ?? 0)}</strong>
                    </div>
                    <div>
                        <span className="text-slate-500">Cash Sales: </span>
                        <strong className="font-mono text-emerald-700">{fmtINR(posSession.cash_sales_minor ?? 0)}</strong>
                    </div>
                    <div>
                        <span className="text-slate-500">UPI Sales: </span>
                        <strong className="font-mono text-indigo-700">{fmtINR(posSession.upi_sales_minor ?? 0)}</strong>
                    </div>
                    <div>
                        <span className="text-slate-500">Card Sales: </span>
                        <strong className="font-mono text-violet-700">{fmtINR(posSession.card_sales_minor ?? 0)}</strong>
                    </div>
                    <div>
                        <span className="text-slate-500">Shift Total: </span>
                        <strong className="font-mono">
                            {fmtINR((posSession.cash_sales_minor ?? 0) + (posSession.upi_sales_minor ?? 0) + (posSession.card_sales_minor ?? 0))}
                        </strong>
                    </div>
                    <div>
                        <span className="text-slate-500">Expected Drawer Cash: </span>
                        <strong className="font-mono text-slate-950">{fmtINR(posSession.expected_cash_minor ?? 0)}</strong>
                    </div>
                </div>
            )}

            {(flash?.success || flash?.error || statusMsg || (pageErrors && Object.keys(pageErrors).length > 0)) && (
                <div className="mx-4 mt-3 space-y-2">
                    {(flash?.success || statusMsg) && (
                        <div className="flex items-center justify-between rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs font-semibold text-emerald-900">
                            <span>{flash?.success ?? statusMsg}</span>
                            <button type="button" onClick={() => setStatusMsg(null)} className="text-emerald-700 hover:text-emerald-950 cursor-pointer">
                                <X className="h-3.5 w-3.5" />
                            </button>
                        </div>
                    )}
                    {(flash?.error || (pageErrors && Object.keys(pageErrors).length > 0)) && (
                        <div className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs font-semibold text-rose-900">
                            {flash?.error ?? Object.values(pageErrors ?? {}).join(' | ')}
                        </div>
                    )}
                </div>
            )}

            {/* Main Counter Area */}
            {!posSession ? (
                <div className="mx-auto mt-10 max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h1 className="text-lg font-extrabold text-slate-900">Start Counter Shift</h1>
                    <p className="mt-1 text-xs text-slate-500">
                        Open your counter shift ({categoryMeta.label}) to start billing customers{allowPoReceive ? ' or receiving Purchase Orders' : ''}.
                    </p>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/pos/sessions/open', {
                                company_id: company.id,
                                branch_id: activeBranch.id,
                                financial_year_id: activeFy.id,
                                ...openForm,
                            });
                        }}
                        className="mt-4 space-y-3 text-xs"
                    >
                        <input
                            required
                            value={openForm.counter_code}
                            onChange={(e) => setOpenForm((p) => ({ ...p, counter_code: e.target.value.toUpperCase() }))}
                            placeholder="Counter Code (e.g. CTR-1)"
                            className="w-full rounded-xl border border-slate-300 px-3 py-2.5 font-semibold"
                        />
                        <select
                            value={openForm.godown_id}
                            onChange={(e) => setOpenForm((p) => ({ ...p, godown_id: e.target.value }))}
                            className="w-full rounded-xl border border-slate-300 px-3 py-2.5"
                        >
                            {godowns.map((g) => (
                                <option key={g.id} value={g.id}>Godown: {g.name}</option>
                            ))}
                        </select>
                        {showShiftTotals && (
                            <input
                                type="number"
                                step="0.01"
                                value={openForm.opening_cash}
                                onChange={(e) => setOpenForm((p) => ({ ...p, opening_cash: e.target.value }))}
                                placeholder="Opening Float Cash ₹"
                                className="w-full rounded-xl border border-slate-300 px-3 py-2.5"
                            />
                        )}
                        <button type="submit" className="w-full rounded-xl bg-emerald-600 py-3 text-sm font-bold text-white hover:bg-emerald-700 cursor-pointer">
                            Start Shift
                        </button>
                    </form>
                </div>
            ) : activeMode === 'SALE' ? (
                <div className="grid gap-4 p-4 lg:grid-cols-12">
                    {/* Left: Category-Wise Product Catalog */}
                    <div className="space-y-3 lg:col-span-7">
                        <div className="relative flex items-center">
                            <Barcode className="pointer-events-none absolute left-3.5 h-4 w-4 text-slate-400" />
                            <input
                                ref={scanInputRef}
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                onKeyDown={handleBarcodeEnter}
                                placeholder={`Scan barcode or search ${categoryMeta.short_label} items...`}
                                className="w-full rounded-2xl border border-slate-300 bg-white py-3 pr-4 pl-10 text-sm shadow-xs outline-none focus:border-emerald-600"
                            />
                        </div>

                        {/* Item Category Filter Tabs */}
                        {(itemCategoryTabs.named.length > 0 || itemCategoryTabs.hasUncategorized) && (
                            <div className="flex flex-wrap items-center gap-1.5 rounded-2xl border border-slate-200 bg-white p-2 text-xs">
                                <span className="inline-flex items-center gap-1 px-2 font-bold text-slate-500">
                                    <Tag className="h-3.5 w-3.5" />
                                    <span>Category:</span>
                                </span>
                                <button
                                    type="button"
                                    onClick={() => setSelectedItemCategory('ALL')}
                                    className={`rounded-xl px-3 py-1.5 font-semibold cursor-pointer transition ${
                                        selectedItemCategory === 'ALL'
                                            ? 'bg-slate-900 text-white'
                                            : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                                    }`}
                                >
                                    All ({catalog.length})
                                </button>
                                {itemCategoryTabs.named.map((cat) => (
                                    <button
                                        key={cat}
                                        type="button"
                                        onClick={() => setSelectedItemCategory(cat)}
                                        className={`rounded-xl px-3 py-1.5 font-semibold cursor-pointer transition ${
                                            selectedItemCategory === cat
                                                ? 'bg-indigo-600 text-white'
                                                : 'bg-indigo-50 text-indigo-800 hover:bg-indigo-100'
                                        }`}
                                    >
                                        {cat}
                                    </button>
                                ))}
                                {itemCategoryTabs.hasUncategorized && itemCategoryTabs.named.length > 0 && (
                                    <button
                                        type="button"
                                        onClick={() => setSelectedItemCategory('__UNCATEGORIZED__')}
                                        className={`rounded-xl px-3 py-1.5 font-semibold cursor-pointer transition ${
                                            selectedItemCategory === '__UNCATEGORIZED__'
                                                ? 'bg-slate-900 text-white'
                                                : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                                        }`}
                                    >
                                        Other
                                    </button>
                                )}
                            </div>
                        )}

                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            {filteredCatalog.map((item) => {
                                const resolved = resolvePriceFor(item, 1);
                                const stock = Number(item.stock_qty || 0);
                                const outOfStock = stock <= 0 && !item.allow_negative_stock;
                                const attrSize = item.attributes && typeof item.attributes.size === 'string' ? item.attributes.size : null;
                                const attrColor = item.attributes && typeof item.attributes.color === 'string' ? item.attributes.color : null;
                                return (
                                    <button
                                        key={item.id}
                                        type="button"
                                        disabled={outOfStock}
                                        onClick={() => addToCart(item)}
                                        className={`group flex flex-col justify-between rounded-2xl border p-3.5 text-left transition ${
                                            outOfStock
                                                ? 'cursor-not-allowed border-slate-200 bg-slate-50 opacity-50'
                                                : 'cursor-pointer border-slate-200 bg-white hover:border-emerald-500 hover:shadow-sm'
                                        }`}
                                    >
                                        <div>
                                            <div className="flex items-start justify-between gap-1 text-[10px] font-mono text-slate-400">
                                                <span>{item.sku}</span>
                                                <div className="flex flex-wrap justify-end gap-1">
                                                    {item.category && (
                                                        <span className="rounded bg-indigo-50 px-1.5 py-0.5 font-sans font-bold text-indigo-700">
                                                            {item.category}
                                                        </span>
                                                    )}
                                                    {(item.track_expiry || item.track_batches) && (
                                                        <span className="rounded bg-amber-50 px-1.5 py-0.5 font-sans font-bold text-amber-700">
                                                            Batch/Exp
                                                        </span>
                                                    )}
                                                    {item.track_serials && (
                                                        <span className="rounded bg-sky-50 px-1.5 py-0.5 font-sans font-bold text-sky-700">
                                                            IMEI/SN
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                            <div className="mt-1 line-clamp-2 text-sm font-bold text-slate-900">{item.name}</div>
                                            {(attrSize || attrColor) && (
                                                <div className="mt-1 text-[10px] font-semibold text-slate-500">
                                                    {[attrSize ? `Size: ${attrSize}` : null, attrColor ? `Color: ${attrColor}` : null].filter(Boolean).join(' · ')}
                                                </div>
                                            )}
                                        </div>
                                        <div className="mt-3 flex items-end justify-between">
                                            <div>
                                                <span className="text-base font-extrabold text-emerald-700">{fmtINR(resolved.unitPriceMinor)}</span>
                                                {resolved.source !== 'MRP' && (
                                                    <div className="text-[10px] font-bold text-indigo-600">{resolved.source} Rate</div>
                                                )}
                                            </div>
                                            <span className={`text-[11px] font-semibold ${stock > 0 ? 'text-slate-500' : 'text-rose-600'}`}>
                                                {stock} {item.unit}
                                            </span>
                                        </div>
                                    </button>
                                );
                            })}
                            {filteredCatalog.length === 0 && (
                                <div className="col-span-full rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-xs text-slate-500">
                                    No items match the current category or search query.
                                </div>
                            )}
                        </div>
                    </div>

                    {/* Right: Counter Billing Cart & Category Context */}
                    <form onSubmit={checkout} className="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-xs lg:col-span-5">
                        <div className="space-y-3">
                            <div className="grid gap-2 sm:grid-cols-2">
                                <div>
                                    <label className="mb-1 flex items-center gap-1 text-[11px] font-bold uppercase tracking-wide text-slate-500">
                                        <UserCheck className="h-3.5 w-3.5" /> Customer
                                    </label>
                                    <select
                                        value={partyId}
                                        onChange={(e) => setPartyId(e.target.value)}
                                        className="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold"
                                    >
                                        <option value="">Walk-in Customer</option>
                                        {parties.map((p) => (
                                            <option key={p.id} value={p.id}>
                                                {p.name}{p.phone ? ` (${p.phone})` : ''}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div>
                                    <label className="mb-1 block text-[11px] font-bold uppercase tracking-wide text-slate-500">
                                        Price Tier
                                    </label>
                                    <select
                                        value={priceListId}
                                        onChange={(e) => setPriceListId(e.target.value)}
                                        className="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold"
                                    >
                                        <option value="">Standard Item MRP</option>
                                        {priceLists.map((pl) => (
                                            <option key={pl.id} value={pl.id}>
                                                {pl.name} ({pl.tier})
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            </div>

                            {/* Category-Specific Checkout Strip */}
                            <div className="rounded-xl border border-indigo-100 bg-indigo-50/50 p-2.5 text-xs">
                                {businessCategory === 'RESTAURANT_CAFE' && (
                                    <div className="mb-2 grid grid-cols-3 gap-1.5">
                                        {[
                                            ['DINE_IN', 'Dine-In'],
                                            ['TAKEAWAY', 'Takeaway'],
                                            ['DELIVERY', 'Delivery'],
                                        ].map(([code, label]) => (
                                            <button
                                                key={code}
                                                type="button"
                                                onClick={() => setServiceMode(code)}
                                                className={`rounded-lg py-1.5 font-bold cursor-pointer ${
                                                    serviceMode === code ? 'bg-indigo-600 text-white' : 'bg-white text-slate-700'
                                                }`}
                                            >
                                                {label}
                                            </button>
                                        ))}
                                    </div>
                                )}
                                <label className="mb-1 block text-[11px] font-bold text-indigo-900">{orderMetaFieldLabel}</label>
                                <input
                                    value={orderReference}
                                    onChange={(e) => setOrderReference(e.target.value)}
                                    placeholder={orderMetaPlaceholder}
                                    className="w-full rounded-lg border border-indigo-200 bg-white px-2.5 py-1.5 text-xs"
                                />
                            </div>

                            <div className="max-h-72 divide-y divide-slate-100 overflow-y-auto">
                                {totals.linesDetail.map((line) => (
                                    <div key={line.item.id} className="space-y-1 py-2.5 text-xs">
                                        <div className="flex items-center justify-between gap-2">
                                            <div className="min-w-0 flex-1">
                                                <div className="truncate font-bold text-slate-900">{line.item.name}</div>
                                                <div className="text-[11px] text-slate-500">
                                                    {fmtINR(line.unitPriceMinor)} ({line.priceSource}) × {line.qty} = <strong>{fmtINR(line.net)}</strong>
                                                </div>
                                            </div>
                                            <div className="flex items-center gap-1.5">
                                                <button type="button" onClick={() => updateQty(line.item.id, -1)} className="rounded-lg bg-slate-100 p-1.5 hover:bg-slate-200 cursor-pointer">
                                                    <Minus className="h-3.5 w-3.5" />
                                                </button>
                                                <span className="w-6 text-center font-bold">{line.qty}</span>
                                                <button type="button" onClick={() => updateQty(line.item.id, 1)} className="rounded-lg bg-slate-100 p-1.5 hover:bg-slate-200 cursor-pointer">
                                                    <Plus className="h-3.5 w-3.5" />
                                                </button>
                                                <button type="button" onClick={() => updateQty(line.item.id, -999)} className="rounded-lg p-1.5 text-rose-600 hover:bg-rose-50 cursor-pointer">
                                                    <Trash2 className="h-3.5 w-3.5" />
                                                </button>
                                            </div>
                                        </div>
                                        {allowItemDiscount && (
                                            <div className="flex items-center justify-between text-[11px] text-slate-500">
                                                <label className="flex items-center gap-1">
                                                    <span>Disc %:</span>
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        max="50"
                                                        step="0.5"
                                                        value={line.discountBps > 0 ? String(line.discountBps / 100) : '0'}
                                                        onChange={(e) => updateLineDisc(line.item.id, e.target.value)}
                                                        className="w-14 rounded border border-slate-200 px-1.5 py-0.5 text-right font-mono"
                                                    />
                                                </label>
                                                {line.disc > 0 && <span className="text-emerald-700">- {fmtINR(line.disc)}</span>}
                                            </div>
                                        )}
                                    </div>
                                ))}
                                {cart.length === 0 && (
                                    <div className="py-10 text-center text-xs text-slate-400">
                                        Tap an item on the left or scan barcode to start billing.
                                    </div>
                                )}
                            </div>
                        </div>

                        <div className="mt-4 space-y-3 border-t border-slate-200 pt-4 text-xs">
                            {allowGlobalDiscount && (
                                <div className="flex items-center justify-between">
                                    <label className="font-semibold text-slate-600">Extra Bill Discount (₹)</label>
                                    <input
                                        type="number"
                                        min="0"
                                        step="1"
                                        value={extraDiscountRupees}
                                        onChange={(e) => setExtraDiscountRupees(e.target.value)}
                                        className="w-24 rounded-lg border border-slate-300 px-2.5 py-1 text-right font-mono font-bold"
                                    />
                                </div>
                            )}

                            <div className="grid grid-cols-3 gap-2">
                                {[
                                    { id: 'CASH' as const, label: 'Cash', Icon: Banknote },
                                    { id: 'UPI' as const, label: 'UPI', Icon: Smartphone },
                                    { id: 'CARD' as const, label: 'Card', Icon: CreditCard },
                                ].map(({ id, label, Icon }) => (
                                    <button
                                        key={id}
                                        type="button"
                                        onClick={() => setPaymentMode(id)}
                                        className={`flex items-center justify-center gap-1.5 rounded-xl border py-2.5 font-bold cursor-pointer ${
                                            paymentMode === id ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-700'
                                        }`}
                                    >
                                        <Icon className="h-3.5 w-3.5" />
                                        <span>{label}</span>
                                    </button>
                                ))}
                            </div>

                            {totals.totalDiscount > 0 && (
                                <div className="flex justify-between text-emerald-700">
                                    <span>Total Savings / Discount</span>
                                    <span className="font-mono font-bold">- {fmtINR(totals.totalDiscount)}</span>
                                </div>
                            )}

                            <div className="flex items-center justify-between rounded-xl bg-slate-900 px-4 py-3 text-white">
                                <span className="font-semibold text-slate-300">Payable Total</span>
                                <span className="text-xl font-extrabold">{fmtINR(totals.grandTotal)}</span>
                            </div>

                            <div className="grid grid-cols-3 gap-2">
                                <button
                                    type="button"
                                    disabled={cart.length === 0}
                                    onClick={holdCurrentBill}
                                    className="inline-flex items-center justify-center gap-1 rounded-xl border border-amber-300 bg-amber-50 py-2.5 font-bold text-amber-800 disabled:opacity-40 cursor-pointer"
                                >
                                    <PauseCircle className="h-4 w-4" />
                                    <span>Hold</span>
                                </button>
                                <button
                                    type="button"
                                    disabled={cart.length === 0}
                                    onClick={showUpiCustomerQr}
                                    className="inline-flex items-center justify-center gap-1 rounded-xl border border-indigo-300 bg-indigo-50 py-2.5 font-bold text-indigo-800 disabled:opacity-40 cursor-pointer"
                                >
                                    <QrCode className="h-4 w-4" />
                                    <span>UPI QR</span>
                                </button>
                                <button
                                    type="submit"
                                    disabled={cart.length === 0}
                                    className="inline-flex items-center justify-center gap-1.5 rounded-xl bg-emerald-600 py-2.5 text-sm font-bold text-white hover:bg-emerald-700 disabled:opacity-40 cursor-pointer"
                                >
                                    <CheckCircle2 className="h-4 w-4" />
                                    <span>{isOnline ? 'Bill Now' : 'Queue Offline'}</span>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            ) : (
                /* Tab 2: Receive Purchase Order & Direct Stock Inward */
                <div className="grid gap-4 p-4 lg:grid-cols-12">
                    {/* Left: Pending PO Queue & Sub-mode Toggle */}
                    <div className="space-y-3 lg:col-span-4">
                        <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs space-y-3">
                            <div className="flex rounded-xl bg-slate-100 p-1 text-xs font-bold">
                                <button
                                    type="button"
                                    onClick={() => setReceiveSubMode('PO')}
                                    className={`flex-1 rounded-lg py-2 cursor-pointer ${
                                        receiveSubMode === 'PO' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                                    }`}
                                >
                                    Purchase Orders ({pendingPurchaseOrders.length})
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setReceiveSubMode('DIRECT')}
                                    className={`flex-1 rounded-lg py-2 cursor-pointer ${
                                        receiveSubMode === 'DIRECT' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                                    }`}
                                >
                                    Direct Inward (No PO)
                                </button>
                            </div>

                            {receiveSubMode === 'PO' ? (
                                <>
                                    <input
                                        value={poSearch}
                                        onChange={(e) => setPoSearch(e.target.value)}
                                        placeholder="Search PO # or vendor name..."
                                        className="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs outline-none focus:border-amber-500"
                                    />
                                    <div className="max-h-[440px] space-y-2 overflow-y-auto">
                                        {filteredPendingPos.map((po) => {
                                            const active = selectedPo?.id === po.id;
                                            return (
                                                <button
                                                    key={po.id}
                                                    type="button"
                                                    onClick={() => setSelectedPoId(po.id)}
                                                    className={`w-full rounded-xl border p-3 text-left text-xs transition cursor-pointer ${
                                                        active
                                                            ? 'border-amber-500 bg-amber-50/70 ring-1 ring-amber-400'
                                                            : 'border-slate-200 bg-white hover:bg-slate-50'
                                                    }`}
                                                >
                                                    <div className="flex items-center justify-between gap-2">
                                                        <span className="font-mono font-bold text-slate-900">{po.doc_no}</span>
                                                        <span className="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">
                                                            {po.lines.length} line(s) due
                                                        </span>
                                                    </div>
                                                    <div className="mt-1 font-semibold text-slate-800">{po.party_name}</div>
                                                    <div className="mt-0.5 text-[11px] text-slate-500">PO Date: {po.doc_date}</div>
                                                </button>
                                            );
                                        })}
                                        {filteredPendingPos.length === 0 && (
                                            <div className="rounded-xl border border-dashed border-slate-300 p-6 text-center text-xs text-slate-500">
                                                No pending Purchase Orders found. Use &ldquo;Direct Inward (No PO)&rdquo; for unscheduled stock arrivals.
                                            </div>
                                        )}
                                    </div>
                                </>
                            ) : (
                                <div className="rounded-xl bg-slate-50 p-3 text-xs text-slate-600">
                                    Record goods delivered to the shop counter when no Purchase Order was raised in advance. Stock adds straight to your selected godown for immediate billing.
                                </div>
                            )}
                        </div>
                    </div>

                    {/* Right: Receiving Form */}
                    <form onSubmit={submitPoReceive} className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs lg:col-span-8 space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
                            <div>
                                <h2 className="flex items-center gap-2 text-base font-extrabold text-slate-900">
                                    <PackageCheck className="h-5 w-5 text-amber-600" />
                                    <span>
                                        {receiveSubMode === 'PO'
                                            ? selectedPo
                                                ? `Receive PO ${selectedPo.doc_no} · ${selectedPo.party_name}`
                                                : 'Select a Purchase Order'
                                            : 'Direct Counter Stock Inward'}
                                    </span>
                                </h2>
                                <p className="text-xs text-slate-500">
                                    Enter delivered quantities to generate GRN and update shelf stock instantly.
                                </p>
                            </div>
                            <label className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={showBatchCols}
                                    onChange={(e) => setShowBatchCols(e.target.checked)}
                                    className="rounded border-slate-300"
                                />
                                <span>Batch / Expiry / Serial Fields</span>
                            </label>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-3 text-xs">
                            <div>
                                <label className="mb-1 block font-semibold text-slate-600">Receiving Godown</label>
                                <select
                                    value={receiveGodownId}
                                    onChange={(e) => setReceiveGodownId(e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2"
                                >
                                    {godowns.map((g) => (
                                        <option key={g.id} value={g.id}>{g.code} · {g.name}</option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className="mb-1 block font-semibold text-slate-600">Receive Date</label>
                                <input
                                    type="date"
                                    required
                                    value={receiveDate}
                                    onChange={(e) => setReceiveDate(e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2"
                                />
                            </div>
                            <div>
                                <label className="mb-1 block font-semibold text-slate-600">Vendor Challan / Slip #</label>
                                <input
                                    value={challanNo}
                                    onChange={(e) => setChallanNo(e.target.value)}
                                    placeholder="e.g. CH-8842"
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2"
                                />
                            </div>
                        </div>

                        {receiveSubMode === 'PO' ? (
                            selectedPo ? (
                                <div className="space-y-3">
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-left text-xs">
                                            <thead className="border-b border-slate-200 text-[11px] font-bold uppercase text-slate-500">
                                                <tr>
                                                    <th className="py-2 pr-2">Item / Description</th>
                                                    <th className="py-2 pr-2 text-right">Ordered</th>
                                                    <th className="py-2 pr-2 text-right">Pending</th>
                                                    <th className="py-2 pr-2">Receive Now Qty</th>
                                                    {showBatchCols && (
                                                        <>
                                                            <th className="py-2 pr-2">Batch #</th>
                                                            <th className="py-2 pr-2">Expiry Date</th>
                                                            <th className="py-2">Serials (CSV)</th>
                                                        </>
                                                    )}
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100">
                                                {selectedPo.lines.map((l) => {
                                                    const inp = poLineInputs[l.id] ?? {
                                                        qty: String(l.remaining_qty),
                                                        batch_no: '',
                                                        expiry_date: '',
                                                        serial_text: '',
                                                    };
                                                    const needBatch = l.track_batches || l.track_expiry || showBatchCols;
                                                    return (
                                                        <tr key={l.id}>
                                                            <td className="py-2.5 pr-2">
                                                                <div className="font-bold text-slate-900">{l.description}</div>
                                                                <div className="text-[11px] text-slate-400">
                                                                    {l.item_code || 'Item'} · {l.unit_name}
                                                                </div>
                                                            </td>
                                                            <td className="py-2.5 pr-2 text-right font-mono">{l.ordered_qty}</td>
                                                            <td className="py-2.5 pr-2 text-right font-mono font-bold text-amber-700">{l.remaining_qty}</td>
                                                            <td className="py-2.5 pr-2">
                                                                <input
                                                                    type="number"
                                                                    step="0.01"
                                                                    min="0"
                                                                    max={l.remaining_qty}
                                                                    value={inp.qty}
                                                                    onChange={(e) =>
                                                                        setPoLineInputs((prev) => ({
                                                                            ...prev,
                                                                            [l.id]: { ...inp, qty: e.target.value },
                                                                        }))
                                                                    }
                                                                    className="w-24 rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono font-bold"
                                                                />
                                                            </td>
                                                            {needBatch && showBatchCols && (
                                                                <>
                                                                    <td className="py-2.5 pr-2">
                                                                        <input
                                                                            value={inp.batch_no}
                                                                            required={l.track_batches && Number(inp.qty) > 0}
                                                                            placeholder="B-001"
                                                                            onChange={(e) =>
                                                                                setPoLineInputs((prev) => ({
                                                                                    ...prev,
                                                                                    [l.id]: { ...inp, batch_no: e.target.value },
                                                                                }))
                                                                            }
                                                                            className="w-24 rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                                                                        />
                                                                    </td>
                                                                    <td className="py-2.5 pr-2">
                                                                        <input
                                                                            type="date"
                                                                            value={inp.expiry_date}
                                                                            required={l.track_expiry && Number(inp.qty) > 0}
                                                                            onChange={(e) =>
                                                                                setPoLineInputs((prev) => ({
                                                                                    ...prev,
                                                                                    [l.id]: { ...inp, expiry_date: e.target.value },
                                                                                }))
                                                                            }
                                                                            className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                                                                        />
                                                                    </td>
                                                                    <td className="py-2.5">
                                                                        <input
                                                                            value={inp.serial_text}
                                                                            required={l.track_serials && Number(inp.qty) > 0}
                                                                            placeholder="SN1, SN2"
                                                                            onChange={(e) =>
                                                                                setPoLineInputs((prev) => ({
                                                                                    ...prev,
                                                                                    [l.id]: { ...inp, serial_text: e.target.value },
                                                                                }))
                                                                            }
                                                                            className="w-28 rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                                                                        />
                                                                    </td>
                                                                </>
                                                            )}
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>

                                    <div className="flex justify-end border-t border-slate-100 pt-3">
                                        <button
                                            type="submit"
                                            disabled={receivingBusy}
                                            className="inline-flex items-center gap-2 rounded-xl bg-amber-500 px-5 py-2.5 text-sm font-bold text-slate-950 hover:bg-amber-400 disabled:opacity-50 cursor-pointer"
                                        >
                                            <ClipboardCheck className="h-4 w-4" />
                                            <span>{receivingBusy ? 'Receiving...' : 'Confirm & Receive Stock'}</span>
                                        </button>
                                    </div>
                                </div>
                            ) : (
                                <div className="py-12 text-center text-xs text-slate-500">
                                    Select a pending Purchase Order on the left or switch to Direct Inward.
                                </div>
                            )
                        ) : (
                            <div className="space-y-3 text-xs">
                                {vendors.length > 0 && (
                                    <div>
                                        <label className="mb-1 block font-semibold text-slate-600">Supplier / Vendor (Optional)</label>
                                        <select
                                            value={directVendorId}
                                            onChange={(e) => setDirectVendorId(e.target.value)}
                                            className="w-full max-w-xs rounded-xl border border-slate-300 px-3 py-2"
                                        >
                                            <option value="">General Vendor Delivery</option>
                                            {vendors.map((v) => (
                                                <option key={v.id} value={v.id}>{v.name}</option>
                                            ))}
                                        </select>
                                    </div>
                                )}

                                <div className="space-y-2">
                                    {directLines.map((row, idx) => (
                                        <div key={idx} className="grid gap-2 rounded-xl border border-slate-200 bg-slate-50/60 p-3 sm:grid-cols-12">
                                            <select
                                                value={row.item_id}
                                                onChange={(e) =>
                                                    setDirectLines((prev) =>
                                                        prev.map((r, i) => (i === idx ? { ...r, item_id: e.target.value } : r))
                                                    )
                                                }
                                                className="rounded-lg border border-slate-300 bg-white px-2.5 py-2 sm:col-span-5"
                                            >
                                                {catalog.map((c) => (
                                                    <option key={c.id} value={c.id}>
                                                        {c.sku} · {c.name}
                                                    </option>
                                                ))}
                                            </select>
                                            <input
                                                type="number"
                                                step="0.01"
                                                min="0.01"
                                                placeholder="Qty"
                                                value={row.quantity}
                                                onChange={(e) =>
                                                    setDirectLines((prev) =>
                                                        prev.map((r, i) => (i === idx ? { ...r, quantity: e.target.value } : r))
                                                    )
                                                }
                                                className="rounded-lg border border-slate-300 bg-white px-2.5 py-2 font-mono font-bold sm:col-span-2"
                                            />
                                            {showBatchCols && (
                                                <>
                                                    <input
                                                        placeholder="Batch #"
                                                        value={row.batch_no}
                                                        onChange={(e) =>
                                                            setDirectLines((prev) =>
                                                                prev.map((r, i) => (i === idx ? { ...r, batch_no: e.target.value } : r))
                                                            )
                                                        }
                                                        className="rounded-lg border border-slate-300 bg-white px-2.5 py-2 sm:col-span-2"
                                                    />
                                                    <input
                                                        type="date"
                                                        value={row.expiry_date}
                                                        onChange={(e) =>
                                                            setDirectLines((prev) =>
                                                                prev.map((r, i) => (i === idx ? { ...r, expiry_date: e.target.value } : r))
                                                            )
                                                        }
                                                        className="rounded-lg border border-slate-300 bg-white px-2 py-2 sm:col-span-2"
                                                    />
                                                </>
                                            )}
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setDirectLines((prev) => (prev.length > 1 ? prev.filter((_, i) => i !== idx) : prev))
                                                }
                                                className="inline-flex items-center justify-center rounded-lg text-rose-600 hover:bg-rose-50 sm:col-span-1 cursor-pointer"
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </button>
                                        </div>
                                    ))}
                                </div>

                                <div className="flex items-center justify-between pt-2">
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setDirectLines((prev) => [
                                                ...prev,
                                                { item_id: String(catalog[0]?.id ?? ''), quantity: '1', batch_no: '', expiry_date: '', serial_text: '' },
                                            ])
                                        }
                                        className="rounded-xl border border-slate-300 px-3 py-2 font-bold text-slate-700 hover:bg-slate-50 cursor-pointer"
                                    >
                                        + Add Line
                                    </button>
                                    <button
                                        type="submit"
                                        disabled={receivingBusy}
                                        className="inline-flex items-center gap-2 rounded-xl bg-amber-500 px-5 py-2.5 text-sm font-bold text-slate-950 hover:bg-amber-400 disabled:opacity-50 cursor-pointer"
                                    >
                                        <PackageCheck className="h-4 w-4" />
                                        <span>{receivingBusy ? 'Saving...' : 'Receive Into Stock'}</span>
                                    </button>
                                </div>
                            </div>
                        )}
                    </form>
                </div>
            )}

            {/* Blind Close Shift Modal (or full reconciliation when showShiftTotals is true) */}
            {closeModalOpen && posSession && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
                    <div className="w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl space-y-4">
                        <div className="flex items-center justify-between border-b border-slate-200 pb-3">
                            <h3 className="text-sm font-extrabold text-slate-900">Close Shift · {posSession.counter_code}</h3>
                            <button type="button" onClick={() => setCloseModalOpen(false)} className="cursor-pointer"><X className="h-4 w-4" /></button>
                        </div>
                        {showShiftTotals ? (
                            <div className="rounded-xl bg-slate-50 p-3 text-xs space-y-1">
                                <div className="flex justify-between"><span>Opening Float</span><strong>{fmtINR(posSession.opening_cash_minor ?? 0)}</strong></div>
                                <div className="flex justify-between"><span>Cash Sales</span><strong className="text-emerald-700">{fmtINR(posSession.cash_sales_minor ?? 0)}</strong></div>
                                <div className="flex justify-between"><span>UPI + Card</span><strong>{fmtINR((posSession.upi_sales_minor ?? 0) + (posSession.card_sales_minor ?? 0))}</strong></div>
                                <div className="flex justify-between border-t border-slate-200 pt-1">
                                    <span>Expected Drawer Cash</span><strong>{fmtINR(posSession.expected_cash_minor ?? 0)}</strong>
                                </div>
                            </div>
                        ) : (
                            <p className="text-xs text-slate-600">
                                Count the physical cash inside your drawer and submit to hand over the shift to Admin.
                            </p>
                        )}
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post(`/pos/sessions/${posSession.id}/close`, { counted_cash: countedCash }, {
                                    onSuccess: () => setCloseModalOpen(false),
                                });
                            }}
                            className="space-y-3 text-xs"
                        >
                            <div>
                                <label className="mb-1 block font-bold text-slate-700">Counted Cash in Drawer (₹)</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    required
                                    value={countedCash}
                                    onChange={(e) => setCountedCash(e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2.5 font-mono text-sm font-bold"
                                />
                            </div>
                            <button type="submit" className="w-full rounded-xl bg-rose-600 py-2.5 text-sm font-bold text-white hover:bg-rose-700 cursor-pointer">
                                Confirm Close Shift
                            </button>
                        </form>
                    </div>
                </div>
            )}

            {/* Cash In/Out Drawer Adjustment Modal (Only shown when showShiftTotals enabled) */}
            {showShiftTotals && drawerModalOpen && posSession && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
                    <div className="w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl space-y-3">
                        <div className="flex items-center justify-between border-b border-slate-200 pb-3">
                            <h3 className="text-sm font-extrabold">Drawer Cash Paid-In / Safe Drop</h3>
                            <button type="button" onClick={() => setDrawerModalOpen(false)} className="cursor-pointer"><X className="h-4 w-4" /></button>
                        </div>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post(`/pos/sessions/${posSession.id}/drawer`, drawerForm, {
                                    onSuccess: () => setDrawerModalOpen(false),
                                });
                            }}
                            className="space-y-3 text-xs"
                        >
                            <div className="grid grid-cols-2 gap-2">
                                {(['IN', 'OUT'] as const).map((dir) => (
                                    <button
                                        key={dir}
                                        type="button"
                                        onClick={() => setDrawerForm((p) => ({ ...p, direction: dir }))}
                                        className={`rounded-xl py-2 font-bold cursor-pointer ${drawerForm.direction === dir ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700'}`}
                                    >
                                        {dir === 'IN' ? '+ Cash Paid-In' : '- Cash Drop / Out'}
                                    </button>
                                ))}
                            </div>
                            <input
                                type="number"
                                step="0.01"
                                min="0.01"
                                required
                                placeholder="Amount ₹"
                                value={drawerForm.amount}
                                onChange={(e) => setDrawerForm((p) => ({ ...p, amount: e.target.value }))}
                                className="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono font-bold"
                            />
                            <input
                                placeholder="Reason (e.g. Change float top-up / Safe deposit)"
                                value={drawerForm.reason}
                                onChange={(e) => setDrawerForm((p) => ({ ...p, reason: e.target.value }))}
                                className="w-full rounded-xl border border-slate-300 px-3 py-2"
                            />
                            <button type="submit" className="w-full rounded-xl bg-slate-900 py-2.5 text-sm font-bold text-white cursor-pointer">
                                Record Drawer Entry
                            </button>
                        </form>
                    </div>
                </div>
            )}

            {/* Admin X-Report Modal */}
            {showShiftTotals && xReportOpen && posSession && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
                    <div className="w-full max-w-sm rounded-2xl bg-white p-5 font-mono text-xs shadow-2xl space-y-2">
                        <div className="flex items-center justify-between border-b border-dashed pb-2">
                            <span className="font-sans text-sm font-extrabold">Shift X-Report · {posSession.counter_code}</span>
                            <button type="button" onClick={() => setXReportOpen(false)} className="cursor-pointer"><X className="h-4 w-4" /></button>
                        </div>
                        <div className="flex justify-between"><span>Cashier</span><strong>{posSession.cashier_name}</strong></div>
                        <div className="flex justify-between"><span>Opening Float</span><span>{fmtINR(posSession.opening_cash_minor ?? 0)}</span></div>
                        <div className="flex justify-between"><span>Cash Sales</span><span>{fmtINR(posSession.cash_sales_minor ?? 0)}</span></div>
                        <div className="flex justify-between"><span>UPI Sales</span><span>{fmtINR(posSession.upi_sales_minor ?? 0)}</span></div>
                        <div className="flex justify-between"><span>Card Sales</span><span>{fmtINR(posSession.card_sales_minor ?? 0)}</span></div>
                        <div className="flex justify-between border-t border-dashed pt-2 font-bold">
                            <span>Expected Cash</span><span>{fmtINR(posSession.expected_cash_minor ?? 0)}</span>
                        </div>
                        {lastClosedSession && (
                            <div className="border-t border-dashed pt-2 text-[11px] text-slate-500">
                                Last Closed Shift ({lastClosedSession.counter_code}): Variance {fmtINR(lastClosedSession.cash_variance_minor)}
                            </div>
                        )}
                    </div>
                </div>
            )}

            {/* Recent POS Receipts Modal */}
            {historyOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
                    <div className="w-full max-w-2xl rounded-2xl bg-white p-5 shadow-2xl space-y-3">
                        <div className="flex items-center justify-between border-b border-slate-200 pb-3">
                            <h3 className="text-sm font-extrabold">Recent Counter Receipts</h3>
                            <button type="button" onClick={() => setHistoryOpen(false)} className="cursor-pointer"><X className="h-4 w-4" /></button>
                        </div>
                        <div className="max-h-96 divide-y divide-slate-100 overflow-y-auto text-xs">
                            {posInvoices.map((inv) => {
                                const payLabel = (inv.payments_json ?? []).map((p) => p.method).join('+') || 'CASH';
                                return (
                                    <div key={inv.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                                        <div>
                                            <div className="flex items-center gap-2 font-mono font-bold text-slate-900">
                                                <span>{inv.receipt_no}</span>
                                                <span className={`rounded px-1.5 py-0.5 font-sans text-[10px] ${
                                                    inv.status === 'RETURNED' ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700'
                                                }`}>{inv.status}</span>
                                                {inv.order_reference && (
                                                    <span className="rounded bg-indigo-50 px-1.5 py-0.5 font-sans text-[10px] text-indigo-700">
                                                        {inv.order_reference}
                                                    </span>
                                                )}
                                            </div>
                                            <div className="text-[11px] text-slate-500">
                                                {inv.bill_date} · {payLabel} · Total {fmtINR(inv.grand_total_minor)}
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-1.5">
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    const tp = inv.thermal_payload_json;
                                                    setReceiptPreview({
                                                        receiptNo: inv.receipt_no,
                                                        date: inv.bill_date,
                                                        counter: tp?.counter ?? posSession?.counter_code ?? 'POS',
                                                        cashier: tp?.cashier ?? posSession?.cashier_name ?? '',
                                                        serviceMode: tp?.service_mode ?? inv.service_mode ?? null,
                                                        orderReference: tp?.order_reference ?? inv.order_reference ?? null,
                                                        items: (tp?.items ?? []).map((it) => ({
                                                            name: it.name,
                                                            sku: it.sku,
                                                            qty: Number(it.qty),
                                                            unitPriceMinor: it.unit_price_minor,
                                                            discountMinor: 0,
                                                            taxableMinor: it.taxable_minor,
                                                            gstMinor: (it.cgst_minor ?? 0) + (it.sgst_minor ?? 0),
                                                        })),
                                                        discountMinor: inv.discount_minor ?? 0,
                                                        grandTotalMinor: inv.grand_total_minor,
                                                        paymentMode: payLabel,
                                                    });
                                                    setHistoryOpen(false);
                                                }}
                                                className="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-2.5 py-1.5 font-bold text-slate-800 hover:bg-slate-200 cursor-pointer"
                                            >
                                                <Printer className="h-3 w-3" /> Reprint
                                            </button>
                                            {allowReturns && inv.status !== 'RETURNED' && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        router.post(`/pos/bills/${inv.id}/return`, { return_date: defaultDate, reason: 'Counter Customer Return' }, {
                                                            onSuccess: () => setHistoryOpen(false),
                                                        })
                                                    }
                                                    className="inline-flex items-center gap-1 rounded-lg bg-rose-50 px-2.5 py-1.5 font-bold text-rose-700 hover:bg-rose-100 cursor-pointer"
                                                >
                                                    <RotateCcw className="h-3 w-3" /> Return
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                );
                            })}
                            {posInvoices.length === 0 && <div className="py-8 text-center text-slate-400">No POS bills recorded yet.</div>}
                        </div>
                    </div>
                </div>
            )}

            {/* Dynamic UPI QR Payment Modal */}
            {upiQrModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
                    <div className="w-full max-w-xs rounded-2xl bg-white p-5 text-center shadow-2xl space-y-3">
                        <div className="flex items-center justify-between">
                            <span className="text-sm font-extrabold text-slate-900">Scan &amp; Pay via UPI</span>
                            <button type="button" onClick={() => setUpiQrModal(null)} className="cursor-pointer"><X className="h-4 w-4" /></button>
                        </div>
                        <div className="rounded-xl bg-indigo-50 p-3">
                            <div className="text-xs text-slate-600">{upiQrModal.merchant}</div>
                            <div className="mt-1 text-2xl font-extrabold text-indigo-900">{fmtINR(upiQrModal.amountMinor)}</div>
                            <div className="mt-1 font-mono text-[11px] text-indigo-700">{upiQrModal.vpa}</div>
                        </div>
                        <a
                            href={buildUpiUri(upiQrModal.vpa, upiQrModal.merchant, upiQrModal.amountMinor, upiQrModal.mc, upiQrModal.billNo)}
                            className="block rounded-xl border border-indigo-200 bg-white px-3 py-2 font-mono text-[10px] break-all text-slate-500 hover:text-indigo-700"
                        >
                            {buildUpiUri(upiQrModal.vpa, upiQrModal.merchant, upiQrModal.amountMinor, upiQrModal.mc, upiQrModal.billNo)}
                        </a>
                        <button
                            type="button"
                            onClick={() => {
                                setPaymentMode('UPI');
                                setUpiQrModal(null);
                            }}
                            className="w-full rounded-xl bg-emerald-600 py-2.5 text-xs font-bold text-white cursor-pointer"
                        >
                            Customer Paid · Select UPI &amp; Bill
                        </button>
                    </div>
                </div>
            )}

            {/* Held Bills Modal */}
            {showParkedModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
                    <div className="w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl space-y-3">
                        <div className="flex items-center justify-between border-b border-slate-200 pb-3">
                            <h3 className="text-sm font-extrabold">Held Bills ({parkedBills.length})</h3>
                            <button type="button" onClick={() => setShowParkedModal(false)} className="cursor-pointer"><X className="h-4 w-4" /></button>
                        </div>
                        <div className="max-h-72 divide-y divide-slate-100 overflow-y-auto text-xs">
                            {parkedBills.map((hb) => (
                                <div key={hb.id} className="flex items-center justify-between py-2.5">
                                    <div>
                                        <div className="font-bold text-slate-900">{hb.label}</div>
                                        <div className="text-[11px] text-slate-500">{hb.lines.length} items · {hb.parkedAt}</div>
                                    </div>
                                    <div className="flex gap-1.5">
                                        <button type="button" onClick={() => resumeParkedBill(hb)} className="rounded-lg bg-emerald-600 px-3 py-1.5 font-bold text-white cursor-pointer">
                                            Resume
                                        </button>
                                        <button type="button" onClick={() => saveParkedBills(parkedBills.filter((b) => b.id !== hb.id))} className="rounded-lg p-1.5 text-rose-600 hover:bg-rose-50 cursor-pointer">
                                            <Trash2 className="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                </div>
                            ))}
                            {parkedBills.length === 0 && <div className="py-8 text-center text-slate-400">No held bills in queue.</div>}
                        </div>
                    </div>
                </div>
            )}

            {/* Offline Queue Viewer */}
            {showOfflineQueue && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
                    <div className="w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl space-y-3">
                        <div className="flex items-center justify-between border-b border-slate-200 pb-3">
                            <h3 className="text-sm font-extrabold">Offline Queue ({queuedList.length})</h3>
                            <button type="button" onClick={() => setShowOfflineQueue(false)} className="cursor-pointer"><X className="h-4 w-4" /></button>
                        </div>
                        <div className="max-h-72 divide-y divide-slate-100 overflow-y-auto text-xs">
                            {queuedList.map((qb) => (
                                <div key={qb.idempotency_key} className="flex items-center justify-between py-2.5">
                                    <div>
                                        <div className="font-mono font-bold text-slate-900">{qb.offline_bill_no}</div>
                                        <div className="text-[11px] text-slate-500">{qb.bill_date} · {fmtINR(qb.grand_total_minor)}</div>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={async () => {
                                            await clearSyncedOfflinePosBills([qb.idempotency_key]);
                                            await refreshQueueList();
                                        }}
                                        className="rounded-lg p-1.5 text-rose-600 hover:bg-rose-50 cursor-pointer"
                                    >
                                        <Trash2 className="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            ))}
                            {queuedList.length === 0 && <div className="py-8 text-center text-slate-400">Offline queue is empty.</div>}
                        </div>
                    </div>
                </div>
            )}

            {/* 80mm Thermal Receipt Preview */}
            {receiptPreview && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
                    <div className="w-full max-w-sm rounded-2xl bg-white p-5 font-mono text-xs shadow-2xl space-y-3">
                        <div className="border-b border-dashed border-slate-300 pb-3 text-center">
                            <div className="text-sm font-extrabold">{company.name}</div>
                            <div className="text-[11px] text-slate-500">{categoryMeta.short_label} · {activeBranch.name}</div>
                            <div className="mt-1 font-bold">{receiptPreview.receiptNo}</div>
                            <div>{receiptPreview.date} · {receiptPreview.counter}</div>
                            {receiptPreview.orderReference && (
                                <div className="mt-0.5 text-[11px] font-bold">
                                    {receiptPreview.serviceMode && receiptPreview.serviceMode !== 'COUNTER' ? `${receiptPreview.serviceMode} · ` : ''}
                                    {receiptPreview.orderReference}
                                </div>
                            )}
                        </div>
                        <div className="space-y-1.5">
                            {receiptPreview.items.map((it, idx) => (
                                <div key={idx} className="flex justify-between gap-2">
                                    <span className="truncate">{it.name} × {it.qty}</span>
                                    <span>{fmtINR(it.taxableMinor + it.gstMinor)}</span>
                                </div>
                            ))}
                        </div>
                        {receiptPreview.discountMinor > 0 && (
                            <div className="flex justify-between text-emerald-700">
                                <span>Discount</span>
                                <span>-{fmtINR(receiptPreview.discountMinor)}</span>
                            </div>
                        )}
                        <div className="flex justify-between border-t border-dashed border-slate-300 pt-2 text-sm font-extrabold">
                            <span>TOTAL ({receiptPreview.paymentMode})</span>
                            <span>{fmtINR(receiptPreview.grandTotalMinor)}</span>
                        </div>
                        <div className="grid grid-cols-2 gap-2 pt-2 font-sans">
                            <button type="button" onClick={() => window.print()} className="inline-flex items-center justify-center gap-1 rounded-xl bg-slate-900 py-2 font-bold text-white cursor-pointer">
                                <Printer className="h-3.5 w-3.5" /> Print 80mm
                            </button>
                            <button type="button" onClick={() => setReceiptPreview(null)} className="rounded-xl border border-slate-300 py-2 font-semibold text-slate-700 cursor-pointer">
                                Close
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
