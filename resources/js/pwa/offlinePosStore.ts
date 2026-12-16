export interface OfflineCatalogItem {
    id: number;
    sku: string;
    barcode: string | null;
    name: string;
    unit: string;
    gst_rate_bps: number;
    selling_price_minor: number;
    stock_qty: string;
}

export interface QueuedOfflinePosBill {
    idempotency_key: string;
    offline_bill_no: string;
    pos_session_id: number;
    bill_date: string;
    party_id: number | null;
    items: Array<{ item_id: number; quantity: string; unit_price_minor: number; tax_inclusive: boolean }>;
    payments: Array<{ method: 'CASH' | 'UPI' | 'CARD'; amount_minor: number }>;
    grand_total_minor: number;
    created_at: string;
}

const DB_NAME = 'ledgercraft_offline_pos';
const DB_VERSION = 1;
const STORE_CATALOG = 'catalog';
const STORE_BILLS = 'pending_bills';

const openDb = (): Promise<IDBDatabase> =>
    new Promise((resolve, reject) => {
        if (typeof indexedDB === 'undefined') {
            reject(new Error('IndexedDB unavailable'));
            return;
        }
        const req = indexedDB.open(DB_NAME, DB_VERSION);
        req.onupgradeneeded = () => {
            const db = req.result;
            if (!db.objectStoreNames.contains(STORE_CATALOG)) {
                db.createObjectStore(STORE_CATALOG, { keyPath: 'id' });
            }
            if (!db.objectStoreNames.contains(STORE_BILLS)) {
                db.createObjectStore(STORE_BILLS, { keyPath: 'idempotency_key' });
            }
        };
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error ?? new Error('Failed to open IndexedDB'));
    });

export const generateIdempotencyKey = (): string => {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return `pos-${crypto.randomUUID()}`;
    }
    return `pos-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
};

export const saveOfflineCatalog = async (items: OfflineCatalogItem[]): Promise<void> => {
    const db = await openDb();
    await new Promise<void>((resolve, reject) => {
        const tx = db.transaction(STORE_CATALOG, 'readwrite');
        const store = tx.objectStore(STORE_CATALOG);
        store.clear();
        items.forEach((item) => store.put(item));
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
    });
    db.close();
};

export const loadOfflineCatalog = async (): Promise<OfflineCatalogItem[]> => {
    const db = await openDb();
    const rows = await new Promise<OfflineCatalogItem[]>((resolve, reject) => {
        const tx = db.transaction(STORE_CATALOG, 'readonly');
        const req = tx.objectStore(STORE_CATALOG).getAll();
        req.onsuccess = () => resolve((req.result as OfflineCatalogItem[]) ?? []);
        req.onerror = () => reject(req.error);
    });
    db.close();
    return rows;
};

export const enqueueOfflinePosBill = async (bill: QueuedOfflinePosBill): Promise<void> => {
    const db = await openDb();
    await new Promise<void>((resolve, reject) => {
        const tx = db.transaction(STORE_BILLS, 'readwrite');
        tx.objectStore(STORE_BILLS).put(bill);
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
    });
    db.close();
};

export const listPendingOfflinePosBills = async (): Promise<QueuedOfflinePosBill[]> => {
    const db = await openDb();
    const rows = await new Promise<QueuedOfflinePosBill[]>((resolve, reject) => {
        const tx = db.transaction(STORE_BILLS, 'readonly');
        const req = tx.objectStore(STORE_BILLS).getAll();
        req.onsuccess = () => resolve((req.result as QueuedOfflinePosBill[]) ?? []);
        req.onerror = () => reject(req.error);
    });
    db.close();
    return rows;
};

export const clearSyncedOfflinePosBills = async (keys: string[]): Promise<void> => {
    if (keys.length === 0) return;
    const db = await openDb();
    await new Promise<void>((resolve, reject) => {
        const tx = db.transaction(STORE_BILLS, 'readwrite');
        const store = tx.objectStore(STORE_BILLS);
        keys.forEach((k) => store.delete(k));
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
    });
    db.close();
};
