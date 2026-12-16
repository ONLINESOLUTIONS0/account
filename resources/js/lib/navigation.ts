import {
    Activity,
    ArrowDownLeft,
    ArrowUpRight,
    BookOpen,
    Boxes,
    Building2,
    Clock,
    Factory,
    FilePlus2,
    FileSpreadsheet,
    FileText,
    Home,
    Landmark,
    Layers,
    Lock,
    Network,
    Package,
    PieChart,
    Plus,
    Receipt,
    Repeat,
    Scale,
    ShieldCheck,
    ShoppingCart,
    Sparkles,
    Truck,
    Users,
    Wallet,
    type LucideIcon,
} from 'lucide-react';

export interface NavItem {
    key: string;
    label: string;
    href: string;
    icon: LucideIcon;
    shortcut?: string;
}

export interface NavGroup {
    id: string;
    label: string;
    items: NavItem[];
}

export const PRO_NAV_GROUPS: NavGroup[] = [
    {
        id: 'books',
        label: 'Core Books & Vouchers',
        items: [
            { key: 'overview', label: 'ERP Dashboard', href: '/pro/overview', icon: Activity },
            { key: 'voucher', label: 'Voucher Entry', href: '/pro/voucher', icon: Plus, shortcut: 'F4–F9' },
            { key: 'daybook', label: 'Day Book', href: '/pro/daybook', icon: BookOpen },
            { key: 'recurring', label: 'Recurring', href: '/pro/recurring', icon: Repeat },
        ],
    },
    {
        id: 'sales',
        label: 'Sales, Purchases & Parties',
        items: [
            { key: 'documents', label: 'Invoices & Bills', href: '/pro/documents', icon: FileText },
            { key: 'parties', label: 'Customers & Vendors', href: '/pro/parties', icon: Users },
            { key: 'aging', label: 'Aging & MSME 43B(h)', href: '/pro/aging', icon: Clock },
        ],
    },
    {
        id: 'inventory_mfg',
        label: 'Inventory, Mfg & Supply',
        items: [
            { key: 'inventory', label: 'Inventory & Godowns', href: '/pro/inventory', icon: Package },
            { key: 'manufacturing', label: 'Manufacturing & BOM', href: '/pro/manufacturing', icon: Factory },
            { key: 'distribution', label: 'Distribution & Routes', href: '/pro/distribution', icon: Truck },
        ],
    },
    {
        id: 'treasury_tax',
        label: 'Banking, GST & Payroll',
        items: [
            { key: 'banking', label: 'Banking, BRS & FX', href: '/pro/banking', icon: Landmark },
            { key: 'tax', label: 'GST, e-Invoice & TDS', href: '/pro/tax', icon: Receipt },
            { key: 'assets', label: 'Fixed Assets', href: '/pro/assets', icon: Boxes },
            { key: 'payroll', label: 'Payroll & Statutory', href: '/pro/payroll', icon: Wallet },
        ],
    },
    {
        id: 'reports_ctrl',
        label: 'CA Reports & Governance',
        items: [
            { key: 'trial', label: 'Trial Balance', href: '/pro/trial', icon: Scale },
            { key: 'pnl', label: 'P&L & Cash Flow', href: '/pro/pnl', icon: FileSpreadsheet },
            { key: 'bs', label: 'Balance Sheet', href: '/pro/bs', icon: Layers },
            { key: 'coa', label: 'Chart of Accounts', href: '/pro/coa', icon: Building2 },
            { key: 'budgets', label: 'Budgets & Cost Ctr', href: '/pro/budgets', icon: PieChart },
            { key: 'intelligence', label: 'AI Copilot & IMS', href: '/pro/intelligence', icon: Sparkles },
            { key: 'consolidation', label: 'Consolidation & ERP', href: '/pro/consolidation', icon: Network },
            { key: 'audit', label: 'MCA Audit Trail', href: '/pro/audit', icon: ShieldCheck },
            { key: 'enterprise', label: 'Branches & Backups', href: '/pro/enterprise', icon: Lock },
        ],
    },
];

export const SIMPLE_NAV_ITEMS: Array<{ key: string; labelKey: 'home' | 'createBill' | 'moneyIn' | 'moneyOut' | 'stockCheck' | 'posCounter'; href: string; icon: LucideIcon; exact?: boolean }> = [
    { key: 'home', labelKey: 'home', href: '/simple', icon: Home, exact: true },
    { key: 'bill', labelKey: 'createBill', href: '/simple/bill', icon: FilePlus2 },
    { key: 'money-in', labelKey: 'moneyIn', href: '/simple/money-in', icon: ArrowDownLeft },
    { key: 'money-out', labelKey: 'moneyOut', href: '/simple/money-out', icon: ArrowUpRight },
    { key: 'stock', labelKey: 'stockCheck', href: '/simple/stock', icon: Boxes },
    { key: 'pos', labelKey: 'posCounter', href: '/pos', icon: ShoppingCart },
];

export const GO_TO_COMMANDS = [
    { label: 'Simple Home (Business Overview)', href: '/simple', mode: 'SIMPLE' },
    { label: 'Create GST Bill / बिल बनाएं', href: '/simple/bill', mode: 'SIMPLE' },
    { label: 'Money In / पैसे आए', href: '/simple/money-in', mode: 'SIMPLE' },
    { label: 'Money Out & Expense / खर्च', href: '/simple/money-out', mode: 'SIMPLE' },
    { label: 'Stock Check / स्टॉक देखें', href: '/simple/stock', mode: 'SIMPLE' },
    { label: 'Retail POS Counter / रिटेल POS', href: '/pos', mode: 'ALL' },
    { label: 'Pro: ERP Dashboard & KPIs', href: '/pro/overview', mode: 'PRO' },
    { label: 'Pro: Voucher Entry (F4–F9)', href: '/pro/voucher', mode: 'PRO' },
    { label: 'Pro: Day Book Register', href: '/pro/daybook', mode: 'PRO' },
    { label: 'Pro: Invoices, Quotes & Purchase Bills', href: '/pro/documents', mode: 'PRO' },
    { label: 'Pro: Customers, Vendors & Credit Limits', href: '/pro/parties', mode: 'PRO' },
    { label: 'Pro: Aging & MSME 43B(h)', href: '/pro/aging', mode: 'PRO' },
    { label: 'Pro: Inventory & Godowns', href: '/pro/inventory', mode: 'PRO' },
    { label: 'Pro: Manufacturing, BOMs & Job Work', href: '/pro/manufacturing', mode: 'PRO' },
    { label: 'Pro: Distribution, FEFO Bins & Schemes', href: '/pro/distribution', mode: 'PRO' },
    { label: 'Pro: Recurring Schedules', href: '/pro/recurring', mode: 'PRO' },
    { label: 'Pro: AI Intelligence, OCR & 13-Wk Cash', href: '/pro/intelligence', mode: 'PRO' },
    { label: 'Pro: Budgets & Cost Centres', href: '/pro/budgets', mode: 'PRO' },
    { label: 'Pro: Consolidation, Ind AS 115 & MRP', href: '/pro/consolidation', mode: 'PRO' },
    { label: 'Pro: GST, e-Invoice & TDS', href: '/pro/tax', mode: 'PRO' },
    { label: 'Pro: Banking, BRS, Cheques & FX', href: '/pro/banking', mode: 'PRO' },
    { label: 'Pro: Fixed Assets & Depreciation', href: '/pro/assets', mode: 'PRO' },
    { label: 'Pro: Payroll & Statutory', href: '/pro/payroll', mode: 'PRO' },
    { label: 'Pro: Trial Balance', href: '/pro/trial', mode: 'PRO' },
    { label: 'Pro: Profit & Loss & Cash Flow', href: '/pro/pnl', mode: 'PRO' },
    { label: 'Pro: Balance Sheet', href: '/pro/bs', mode: 'PRO' },
    { label: 'Pro: Chart of Accounts', href: '/pro/coa', mode: 'PRO' },
    { label: 'Pro: MCA Audit Trail', href: '/pro/audit', mode: 'PRO' },
    { label: 'Pro: Governance, RBAC, DPDP & Backups', href: '/pro/enterprise', mode: 'PRO' },
];
