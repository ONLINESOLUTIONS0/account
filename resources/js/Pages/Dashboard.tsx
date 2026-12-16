import React, { useEffect, useMemo, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
    Activity,
    BookOpen,
    Boxes,
    Building2,
    CheckCircle2,
    Clock,
    Command,
    FileSpreadsheet,
    FileText,
    Landmark,
    Layers,
    Lock,
    Package,
    Plus,
    Receipt,
    RotateCcw,
    Scale,
    ShieldCheck,
    ShoppingCart,
    Trash2,
    Users,
    Wallet,
} from 'lucide-react';

type TabKey = 'overview' | 'parties' | 'documents' | 'aging' | 'inventory' | 'pos' | 'tax' | 'banking' | 'assets' | 'payroll' | 'enterprise' | 'voucher' | 'daybook' | 'trial' | 'pnl' | 'bs' | 'coa' | 'audit';

interface AccountGroup {
    id: number;
    code: string;
    name: string;
    root_type: string;
    nature: string;
}

interface Account {
    id: number;
    group_id: number;
    code: string;
    name: string;
    normal_balance: 'DR' | 'CR';
    account_subtype: string;
    group?: AccountGroup;
}

interface Party {
    id: number;
    account_id: number | null;
    party_type: string;
    code: string;
    name: string;
    gstin: string | null;
    place_of_supply_state: string;
    credit_limit_minor: number;
    credit_days: number;
    credit_control_mode: string;
    is_msme: boolean;
    msme_type: string;
    udyam_number: string | null;
}

interface CommercialDocument {
    id: number;
    party_id: number;
    doc_type: string;
    flow_direction: string;
    doc_no: string;
    doc_date: string;
    due_date: string | null;
    taxable_minor: number;
    cgst_minor: number;
    sgst_minor: number;
    igst_minor: number;
    grand_total_minor: number;
    settled_minor: number;
    status: string;
    party?: Party;
}

interface VoucherLineForm {
    account_id: string;
    entry_type: 'DR' | 'CR';
    amount: string;
}

interface AgingReport {
    as_of_date: string;
    summary: {
        not_due_minor: number;
        '0_30_minor': number;
        '31_60_minor': number;
        '61_90_minor': number;
        '90_plus_minor': number;
    };
    total_outstanding_minor: number;
    bills: Array<{
        document_id: number;
        doc_no: string;
        due_date: string;
        party_name: string;
        unpaid_minor: number;
        days_overdue: number;
    }>;
}

interface DashboardProps {
    company: {
        id: number;
        code: string;
        name: string;
        base_currency: string;
        gst_scheme: string;
    };
    activeBranch: { id: number; code: string; name: string; gstin?: string; state_code: string };
    activeFy: { id: number; code: string; start_date: string; end_date: string; is_closed: boolean };
    accounts: Account[];
    groups: AccountGroup[];
    parties: Party[];
    documents: CommercialDocument[];
    units: Array<{ id: number; code: string; name: string }>;
    godowns: Array<{ id: number; code: string; name: string; is_default: boolean }>;
    items: Array<{
        id: number;
        sku: string;
        name: string;
        barcode: string | null;
        valuation_method: string;
        selling_price_minor: number;
        gst_rate_bps: number;
        base_unit?: { code: string };
    }>;
    stockSummary: {
        total_valuation_minor: number;
        items: Array<{
            item_id: number;
            sku: string;
            name: string;
            valuation_method: string;
            unit_code: string;
            qty_on_hand: string;
            avg_unit_cost_minor: number;
            valuation_minor: number;
            below_reorder: boolean;
        }>;
    };
    stockAgeing: {
        summary: { '0_30_minor': number; '31_60_minor': number; '61_90_minor': number; '90_plus_minor': number };
    };
    reorderAlerts: Array<{ item_id: number; sku: string; name: string; qty_on_hand: string; reorder_level_qty: string }>;
    expiryAlerts: Array<{ id: number; sku: string; item_name: string; batch_no: string; expiry_date: string; alert_status: string }>;
    posSession: {
        id: number;
        counter_code: string;
        cashier_name: string;
        opening_cash_minor: number;
        cash_sales_minor: number;
        upi_sales_minor: number;
        card_sales_minor: number;
        expected_cash_minor: number;
    } | null;
    posInvoices: Array<{
        id: number;
        receipt_no: string;
        bill_date: string;
        grand_total_minor: number;
        payments_json: Array<{ method: string; amount_minor: number }>;
    }>;
    gstr1: {
        b2b: Array<{ ctin: string; inv: Array<{ inum: string; val: number }> }>;
        b2cs: Array<{ sply_ty: string; rt: number; txval: number }>;
        hsn: { data: Array<{ hsn_sc: string; uqc?: string; qty: number; txval: number }> };
    };
    gstr3b: {
        sup_details: {
            '3_1_a_outward_taxable': { txval_minor: number; igst_minor: number; cgst_minor: number; sgst_minor: number };
        };
        itc_elg: {
            '4_c_net_itc_available': { igst_minor: number; cgst_minor: number; sgst_minor: number };
        };
        net_tax_summary: { eligible_itc_total_minor: number; net_cash_payable_minor: number };
    };
    gstr2bEntries: Array<{
        id: number;
        supplier_gstin: string;
        invoice_no: string;
        invoice_date: string;
        taxable_minor: number;
        recon_status: string;
        ims_action: string;
    }>;
    einvoices: Array<{
        id: number;
        document_id: number;
        irn: string;
        ack_no: string;
        status: string;
    }>;
    form26q: {
        quarter: string;
        total_tds_deducted_minor: number;
        total_tds_deposited_minor: number;
        deductees: Array<{
            id: number;
            section_code: string;
            deductee_name: string;
            gross_amount_minor: number;
            tax_minor: number;
            status: string;
        }>;
    };
    clause44: {
        total_expenditure_minor: number;
        registered_other_minor: number;
        registered_composition_minor: number;
        unregistered_minor: number;
    };
    bankAccounts: Array<{
        id: number;
        account_id: number;
        bank_name: string;
        account_number: string;
        ifsc_code: string | null;
        currency: string;
        upi_vpa: string | null;
        book_balance_minor: number;
        latest_statement_balance_minor: number | null;
        unmatched_statement_lines: number;
    }>;
    bankMappers: Array<{ id: number; profile_code: string; bank_name: string; source_format: string }>;
    bankStatementLines: Array<{
        id: number;
        txn_date: string;
        reference_no: string | null;
        narration: string;
        direction: string;
        amount_minor: number;
        recon_status: string;
        match_confidence: number;
    }>;
    brsReport: {
        as_of_date: string;
        bank_name: string;
        balance_as_per_books_minor: number;
        add_unpresented_payments_minor: number;
        less_uncleared_deposits_minor: number;
        add_unbooked_bank_credits_minor: number;
        less_unbooked_bank_debits_minor: number;
        computed_bank_balance_minor: number;
        latest_statement_balance_minor: number | null;
        reconciliation_difference_minor: number;
    } | null;
    chequeBooks: Array<{ id: number; book_name: string; next_number: number; end_number: number }>;
    cheques: Array<{
        id: number;
        direction: string;
        cheque_no: string;
        cheque_date: string;
        payee_or_drawer_name: string;
        amount_minor: number;
        is_pdc: boolean;
        status: string;
    }>;
    upiRequests: Array<{
        id: number;
        txn_ref: string;
        payee_vpa: string;
        amount_minor: number;
        upi_uri: string;
        status: string;
        utr_no: string | null;
    }>;
    fxSummary: {
        base_currency: string;
        currencies: Array<{ code: string; name: string; symbol: string; is_base: boolean }>;
        latest_rates: Array<{ from_currency: string; to_currency: string; rate_date: string; rate: string; source: string }>;
        realized_fx_gain_loss_minor: number;
        unrealized_fx_gain_loss_minor: number;
        open_foreign_documents: Array<{ id: number; doc_no: string; currency: string; exchange_rate: string; grand_total_minor: number; settled_minor: number }>;
    };
    assetRegister: {
        summary: {
            total_assets_count: number;
            active_assets_count: number;
            gross_block_minor: number;
            accumulated_depreciation_minor: number;
            impairment_loss_minor: number;
            net_book_value_minor: number;
            it_act_closing_wdv_minor: number;
            disposal_gain_loss_net_minor: number;
        };
        categories: Array<{ id: number; code: string; name: string; default_book_method: string; default_it_act_rate_bps: number }>;
        assets: Array<{
            id: number;
            asset_code: string;
            name: string;
            book_method: string;
            put_to_use_date: string;
            gross_cost_minor: number;
            accumulated_dep_book_minor: number;
            net_book_value_minor: number;
            it_act_opening_wdv_minor: number;
            it_act_accumulated_dep_minor: number;
            status: string;
            category?: { name: string };
        }>;
    };
    itDepSchedule: {
        fy_code: string;
        total_it_act_depreciation_minor: number;
        blocks: Array<{
            block_name: string;
            rate_pct: number;
            opening_or_additions_minor: number;
            half_rate_additions_minor: number;
            tax_depreciation_minor: number;
            closing_wdv_minor: number;
        }>;
    };
    payrollSummary: {
        summary: {
            active_employees_count: number;
            monthly_ctc_total_minor: number;
            latest_period: string | null;
            latest_gross_minor: number;
            latest_net_pay_minor: number;
            latest_employer_stat_minor: number;
        };
        employees: Array<{
            id: number;
            employee_code: string;
            full_name: string;
            designation: string | null;
            pan: string | null;
            uan: string | null;
            tax_regime: string;
            annual_ctc_minor: number;
            status: string;
        }>;
        runs: Array<{
            id: number;
            run_no: string;
            pay_period: string;
            employee_count: number;
            total_gross_minor: number;
            total_net_pay_minor: number;
            status: string;
        }>;
        payslips: Array<{
            id: number;
            pay_period: string;
            payable_days: string;
            gross_earnings_minor: number;
            pf_employee_minor: number;
            esic_employee_minor: number;
            professional_tax_minor: number;
            tds_192_minor: number;
            net_pay_minor: number;
            payment_status: string;
            employee?: { employee_code: string; full_name: string };
        }>;
    };
    enterpriseSummary: {
        roles: Array<{ id: number; role_code: string; role_name: string; permissions_json: string[] }>;
        user_roles: Array<{ id: number; actor_identifier: string; role?: { role_code: string } }>;
        approval_requests: Array<{ id: number; entity_type: string; entity_id: number; amount_minor: number; requested_by: string; status: string }>;
        udfs: Array<{ id: number; target_entity: string; field_key: string; label: string; field_type: string }>;
        print_templates: Array<{ id: number; template_code: string; name: string; doc_type: string; paper_size: string }>;
        webhooks: Array<{ id: number; name: string; target_url: string; events_json: string[]; is_active: boolean }>;
        backup_providers: Array<{ code: string; name: string; auth_fields: string[]; description: string }>;
        backup_destinations: Array<{ id: number; name: string; provider_type: string; folder_or_bucket: string | null; schedule_cron: string; last_synced_at: string | null }>;
        backups: Array<{ id: number; backup_no: string; provider_type: string; format: string; size_bytes: number; sha256_checksum: string; status: string; sync_status: string; is_encrypted: boolean }>;
        cash_flow_direct: { total_cash_receipts_minor: number; total_cash_payments_minor: number; net_direct_cash_flow_minor: number };
        funds_flow: { sources_of_funds_minor: number; applications_of_funds_minor: number; net_working_capital_change_minor: number };
    };
    auditDiffs: Array<{
        id: number;
        entity_type: string;
        entity_id: string;
        action: string;
        actor: string;
        created_at: string;
        entry_hash: string;
        changes: Array<{ field: string; before: string | null; after: string | null }>;
    }>;
    arAging: AgingReport;
    apAging: AgingReport;
    msmeCompliance: {
        total_msme_overdue_minor: number;
        bills: Array<{
            document_id: number;
            doc_no: string;
            party_name: string;
            msme_type: string;
            udyam_number: string | null;
            statutory_deadline: string;
            days_remaining: number;
            unpaid_minor: number;
            compliance_status: string;
        }>;
    };
    trialBalance: {
        accounts: Array<{
            account_id: number;
            code: string;
            name: string;
            group_name: string;
            opening_dr_minor: number;
            opening_cr_minor: number;
            period_dr_minor: number;
            period_cr_minor: number;
            closing_dr_minor: number;
            closing_cr_minor: number;
        }>;
        totals: {
            opening_dr_minor: number;
            opening_cr_minor: number;
            period_dr_minor: number;
            period_cr_minor: number;
            closing_dr_minor: number;
            closing_cr_minor: number;
            closing_difference_minor: number;
        };
        is_balanced: boolean;
    };
    profitAndLoss: {
        trading: {
            direct_incomes: Array<{ code: string; name: string; amount_minor: number }>;
            direct_expenses: Array<{ code: string; name: string; amount_minor: number }>;
            gross_profit_minor: number;
            total_direct_income_minor: number;
        };
        indirect: {
            indirect_incomes: Array<{ code: string; name: string; amount_minor: number }>;
            indirect_expenses: Array<{ code: string; name: string; amount_minor: number }>;
        };
        net_profit_minor: number;
    };
    balanceSheet: {
        assets: Array<{ code: string; name: string; group_name: string; amount_minor: number }>;
        liabilities: Array<{ code: string; name: string; group_name: string; amount_minor: number }>;
        equity: Array<{ code: string; name: string; group_name: string; amount_minor: number }>;
        total_assets_minor: number;
        total_liabilities_and_equity_minor: number;
        difference_minor: number;
        is_balanced: boolean;
    };
    cashFlow: {
        operating_cash_flow_minor: number;
        investing_cash_flow_minor: number;
        financing_cash_flow_minor: number;
        closing_cash_and_bank_minor: number;
        reconciles: boolean;
    };
    ratios: {
        working_capital_minor: number;
        current_ratio: number | null;
        quick_ratio: number | null;
        gross_profit_margin_pct: number | null;
        net_profit_margin_pct: number | null;
    };
    dayBook: Array<{
        id: number;
        voucher_no: string;
        voucher_type: string;
        voucher_date: string;
        status: string;
        narration: string;
        total_dr_minor: number;
    }>;
    auditVerification: { valid: boolean; message: string; count: number };
    auditLogs: Array<{
        id: number;
        entity_type: string;
        entity_id: string;
        action: string;
        actor: string;
        entry_hash: string;
        created_at: string;
    }>;
}

const fmtINR = (minor: number): string => {
    const sign = minor < 0 ? '-' : '';
    const abs = (Math.abs(minor) / 100).toFixed(2);
    const [intPart, dec] = abs.split('.');
    const formatted =
        intPart.length > 3
            ? intPart.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',') + ',' + intPart.slice(-3)
            : intPart;
    return `${sign}₹${formatted}.${dec}`;
};

const parseMajorToMinor = (val: string): number => {
    const n = Number(val);
    if (!Number.isFinite(n) || n <= 0) return 0;
    return Math.round(n * 100);
};

const NAV_ITEMS: Array<{ key: TabKey; label: string; shortcut?: string; icon: React.ReactNode }> = [
    { key: 'overview', label: 'Overview', icon: <Activity className="w-4 h-4" /> },
    { key: 'parties', label: 'Parties & Credit', icon: <Users className="w-4 h-4" /> },
    { key: 'documents', label: 'Invoices & Pipelines', icon: <FileText className="w-4 h-4" /> },
    { key: 'aging', label: 'Aging & MSME 43B(h)', icon: <Clock className="w-4 h-4" /> },
    { key: 'inventory', label: 'Inventory & Godowns', icon: <Package className="w-4 h-4" /> },
    { key: 'pos', label: 'Retail POS Counter', icon: <ShoppingCart className="w-4 h-4" /> },
    { key: 'tax', label: 'GST, e-Invoice & TDS', icon: <Receipt className="w-4 h-4" /> },
    { key: 'banking', label: 'Banking, BRS & FX', icon: <Landmark className="w-4 h-4" /> },
    { key: 'assets', label: 'Fixed Assets & Dep', icon: <Boxes className="w-4 h-4" /> },
    { key: 'payroll', label: 'Payroll & Statutory', icon: <Wallet className="w-4 h-4" /> },
    { key: 'enterprise', label: 'Enterprise & Print', icon: <Lock className="w-4 h-4" /> },
    { key: 'voucher', label: 'Voucher Entry', shortcut: 'F4–F9', icon: <Plus className="w-4 h-4" /> },
    { key: 'daybook', label: 'Day Book', icon: <BookOpen className="w-4 h-4" /> },
    { key: 'trial', label: 'Trial Balance', icon: <Scale className="w-4 h-4" /> },
    { key: 'pnl', label: 'Profit & Loss', icon: <FileSpreadsheet className="w-4 h-4" /> },
    { key: 'bs', label: 'Balance Sheet', icon: <Layers className="w-4 h-4" /> },
    { key: 'coa', label: 'Chart of Accounts', icon: <Building2 className="w-4 h-4" /> },
    { key: 'audit', label: 'MCA Audit Log', icon: <ShieldCheck className="w-4 h-4" /> },
];

export default function Dashboard(props: DashboardProps) {
    const {
        company,
        activeBranch,
        activeFy,
        accounts,
        groups,
        parties,
        documents,
        units,
        godowns,
        items,
        stockSummary,
        stockAgeing,
        reorderAlerts,
        expiryAlerts,
        posSession,
        posInvoices,
        gstr1,
        gstr3b,
        gstr2bEntries,
        einvoices,
        form26q,
        clause44,
        bankAccounts,
        bankMappers,
        bankStatementLines,
        brsReport,
        chequeBooks,
        cheques,
        upiRequests,
        fxSummary,
        assetRegister,
        itDepSchedule,
        payrollSummary,
        enterpriseSummary,
        auditDiffs,
        arAging,
        apAging,
        msmeCompliance,
        trialBalance,
        profitAndLoss,
        balanceSheet,
        cashFlow,
        ratios,
        dayBook,
        auditVerification,
        auditLogs,
    } = props;
    const { errors } = usePage().props as { errors: Record<string, string> };

    const [activeTab, setActiveTab] = useState<TabKey>('overview');
    const [paletteOpen, setPaletteOpen] = useState(false);
    const [paletteQuery, setPaletteQuery] = useState('');
    const [quickLedgerOpen, setQuickLedgerOpen] = useState(false);

    // Voucher state
    const [voucherType, setVoucherType] = useState('JOURNAL');
    const [voucherDate, setVoucherDate] = useState(activeFy.start_date);
    const [narration, setNarration] = useState('');
    const [lines, setLines] = useState<VoucherLineForm[]>([
        { account_id: String(accounts[0]?.id ?? ''), entry_type: 'DR', amount: '' },
        { account_id: String(accounts[1]?.id ?? accounts[0]?.id ?? ''), entry_type: 'CR', amount: '' },
    ]);

    const [newLedger, setNewLedger] = useState({
        group_id: String(groups[0]?.id ?? ''),
        code: '',
        name: '',
    });

    // Party state
    const [partyForm, setPartyForm] = useState({
        party_type: 'CUSTOMER',
        code: '',
        name: '',
        gstin: '',
        credit_limit: '',
        credit_days: '30',
        credit_control_mode: 'WARN',
        is_msme: false,
        msme_type: 'MICRO',
        udyam_number: '',
    });

    // Commercial Document state
    const [docForm, setDocForm] = useState({
        party_id: String(parties[0]?.id ?? ''),
        doc_type: 'TAX_INVOICE',
        doc_date: activeFy.start_date,
        description: '',
        quantity: '1',
        unit_price: '',
        gst_rate_pct: '18',
    });

    // Settlement state
    const bankOrCashAccounts = accounts.filter((a) => a.account_subtype === 'BANK' || a.account_subtype === 'CASH');
    const [settleForm, setSettleForm] = useState({
        party_id: String(parties[0]?.id ?? ''),
        account_id: String(bankOrCashAccounts[0]?.id ?? accounts[0]?.id ?? ''),
        amount: '',
        settlement_date: activeFy.start_date,
        direction: 'RECEIPT',
    });

    const [itemForm, setItemForm] = useState({
        sku: '',
        name: '',
        base_unit_id: String(units[0]?.id ?? ''),
        valuation_method: 'FIFO',
        selling_price: '',
        gst_rate_pct: '18',
        reorder_level_qty: '5',
    });

    const [transferForm, setTransferForm] = useState({
        item_id: String(items[0]?.id ?? ''),
        from_godown_id: String(godowns[0]?.id ?? ''),
        to_godown_id: String(godowns[1]?.id ?? godowns[0]?.id ?? ''),
        qty: '1',
        transfer_date: activeFy.start_date,
    });

    const [posForm, setPosForm] = useState({
        item_id: String(items[0]?.id ?? ''),
        quantity: '1',
        bill_date: activeFy.start_date,
        cash_amount: '',
        upi_amount: '',
    });

    const [chequeForm, setChequeForm] = useState({
        bank_account_id: String(bankAccounts[0]?.id ?? ''),
        direction: 'ISSUED',
        party_id: String(parties[0]?.id ?? ''),
        payee_or_drawer_name: parties[0]?.name ?? '',
        amount: '',
        cheque_date: activeFy.start_date,
        issue_or_receive_date: activeFy.start_date,
        cheque_book_id: String(chequeBooks[0]?.id ?? ''),
        cheque_no: '',
        is_pdc: true,
    });

    const [upiForm, setUpiForm] = useState({
        bank_account_id: String(bankAccounts[0]?.id ?? ''),
        amount: '',
        purpose_note: 'Invoice Balance Collection',
    });

    const [fxRateForm, setFxRateForm] = useState({
        from_currency: 'USD',
        to_currency: company.base_currency || 'INR',
        rate_date: activeFy.start_date,
        rate: '84.250000',
    });

    const [assetForm, setAssetForm] = useState({
        category_id: String(assetRegister.categories[0]?.id ?? ''),
        asset_code: '',
        name: '',
        gross_cost: '',
        purchase_date: activeFy.start_date,
        put_to_use_date: activeFy.start_date,
        credit_account_id: String(bankOrCashAccounts[0]?.id ?? accounts[0]?.id ?? ''),
    });

    const [depPeriod, setDepPeriod] = useState({
        period_start: '2026-05-01',
        period_end: '2026-05-31',
    });

    const [empForm, setEmpForm] = useState({
        employee_code: '',
        full_name: '',
        designation: 'Accountant',
        date_of_joining: activeFy.start_date,
        basic_monthly: '',
        tax_regime: 'NEW',
    });

    const [payrollRunForm, setPayrollRunForm] = useState({
        pay_period: '2026-05',
        run_date: '2026-05-31',
    });

    const [udfForm, setUdfForm] = useState({
        target_entity: 'COMMERCIAL_DOCUMENT',
        field_key: '',
        label: '',
        field_type: 'TEXT',
    });
    const [destForm, setDestForm] = useState({
        name: '',
        provider_type: 'GOOGLE_DRIVE',
        folder_or_bucket: '',
        endpoint_url: '',
        access_token: '',
        access_key: '',
        secret_key: '',
        schedule_cron: 'DAILY_0200',
    });
    const [selectedDestIds, setSelectedDestIds] = useState<number[]>(() =>
        enterpriseSummary.backup_destinations.map((d) => d.id)
    );
    const [backupFormat, setBackupFormat] = useState<'JSON_BUNDLE' | 'SQL_DUMP'>('JSON_BUNDLE');
    const [backupPassphrase, setBackupPassphrase] = useState('');
    const [tallyXmlText, setTallyXmlText] = useState('');
    const [drillModal, setDrillModal] = useState<{
        title: string;
        entries: Array<{ voucher_date: string; voucher_no: string; narration: string; dr_minor: number; cr_minor: number; running_balance_minor: number; running_side: string }>;
    } | null>(null);
    const [printHtmlPreview, setPrintHtmlPreview] = useState<string | null>(null);

    const totals = useMemo(() => {
        let dr = 0;
        let cr = 0;
        for (const l of lines) {
            const minor = parseMajorToMinor(l.amount);
            if (l.entry_type === 'DR') dr += minor;
            else cr += minor;
        }
        return { dr, cr, diff: dr - cr };
    }, [lines]);

    const submitVoucher = () => {
        if (totals.dr <= 0 || totals.diff !== 0) return;
        router.post(
            '/vouchers',
            {
                company_id: company.id,
                branch_id: activeBranch.id,
                financial_year_id: activeFy.id,
                voucher_type: voucherType,
                voucher_date: voucherDate,
                narration,
                lines: lines.map((l) => ({
                    account_id: l.account_id,
                    entry_type: l.entry_type,
                    amount: l.amount,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNarration('');
                    setLines((prev) => prev.map((l) => ({ ...l, amount: '' })));
                    setActiveTab('daybook');
                },
            }
        );
    };

    const submitQuickLedger = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            '/accounts',
            { company_id: company.id, ...newLedger },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setQuickLedgerOpen(false);
                    setNewLedger((p) => ({ ...p, code: '', name: '' }));
                },
            }
        );
    };

    const submitParty = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            '/parties',
            { company_id: company.id, ...partyForm },
            {
                preserveScroll: true,
                onSuccess: () => setPartyForm((p) => ({ ...p, code: '', name: '', gstin: '', credit_limit: '', udyam_number: '' })),
            }
        );
    };

    const submitDocument = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            '/documents',
            {
                company_id: company.id,
                branch_id: activeBranch.id,
                financial_year_id: activeFy.id,
                ...docForm,
                post_immediately: docForm.doc_type !== 'QUOTE' && docForm.doc_type !== 'SALES_ORDER',
            },
            {
                preserveScroll: true,
                onSuccess: () => setDocForm((p) => ({ ...p, description: '', unit_price: '' })),
            }
        );
    };

    const submitSettlement = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            '/settlements',
            {
                company_id: company.id,
                branch_id: activeBranch.id,
                financial_year_id: activeFy.id,
                ...settleForm,
            },
            {
                preserveScroll: true,
                onSuccess: () => setSettleForm((p) => ({ ...p, amount: '' })),
            }
        );
    };

    const submitItem = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            '/items',
            { company_id: company.id, ...itemForm },
            {
                preserveScroll: true,
                onSuccess: () => setItemForm((p) => ({ ...p, sku: '', name: '', selling_price: '' })),
            }
        );
    };

    const submitTransfer = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            '/stock/transfer',
            { company_id: company.id, branch_id: activeBranch.id, ...transferForm },
            { preserveScroll: true }
        );
    };

    const submitPosBill = (e: React.FormEvent) => {
        e.preventDefault();
        if (!posSession) return;
        router.post(
            '/pos/bills',
            { company_id: company.id, pos_session_id: posSession.id, ...posForm },
            {
                preserveScroll: true,
                onSuccess: () => setPosForm((p) => ({ ...p, cash_amount: '', upi_amount: '' })),
            }
        );
    };

    const submitCheque = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            '/cheques',
            {
                company_id: company.id,
                branch_id: activeBranch.id,
                financial_year_id: activeFy.id,
                ...chequeForm,
            },
            {
                preserveScroll: true,
                onSuccess: () => setChequeForm((p) => ({ ...p, amount: '', cheque_no: '' })),
            }
        );
    };

    const submitUpiQr = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            '/upi/qr',
            {
                company_id: company.id,
                branch_id: activeBranch.id,
                financial_year_id: activeFy.id,
                ...upiForm,
            },
            {
                preserveScroll: true,
                onSuccess: () => setUpiForm((p) => ({ ...p, amount: '' })),
            }
        );
    };

    const submitFxRate = (e: React.FormEvent) => {
        e.preventDefault();
        router.post('/fx/rates', { company_id: company.id, ...fxRateForm }, { preserveScroll: true });
    };

    const submitAsset = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            '/fixed-assets',
            {
                company_id: company.id,
                branch_id: activeBranch.id,
                financial_year_id: activeFy.id,
                ...assetForm,
            },
            {
                preserveScroll: true,
                onSuccess: () => setAssetForm((p) => ({ ...p, asset_code: '', name: '', gross_cost: '' })),
            }
        );
    };

    const submitEmployee = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            '/payroll/employees',
            {
                company_id: company.id,
                branch_id: activeBranch.id,
                ...empForm,
            },
            {
                preserveScroll: true,
                onSuccess: () => setEmpForm((p) => ({ ...p, employee_code: '', full_name: '', basic_monthly: '' })),
            }
        );
    };

    const submitUdf = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            '/enterprise/udfs',
            { company_id: company.id, ...udfForm },
            {
                preserveScroll: true,
                onSuccess: () => setUdfForm((p) => ({ ...p, field_key: '', label: '' })),
            }
        );
    };

    const submitTallyXml = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            '/enterprise/imports/tally-xml',
            {
                company_id: company.id,
                branch_id: activeBranch.id,
                financial_year_id: activeFy.id,
                xml_content: tallyXmlText,
            },
            {
                preserveScroll: true,
                onSuccess: () => setTallyXmlText(''),
            }
        );
    };

    const submitBackupDestination = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            '/enterprise/backup-destinations',
            { company_id: company.id, ...destForm },
            {
                preserveScroll: true,
                onSuccess: () => setDestForm((p) => ({ ...p, name: '', folder_or_bucket: '', endpoint_url: '', access_token: '', access_key: '', secret_key: '' })),
            }
        );
    };

    const submitMultiBackup = () => {
        router.post(
            '/enterprise/backups/multi',
            {
                company_id: company.id,
                destination_ids: selectedDestIds,
                format: backupFormat,
                encryption_passphrase: backupPassphrase || null,
            },
            { preserveScroll: true }
        );
    };

    const toggleBackupDest = (id: number) => {
        setSelectedDestIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
    };

    const openLedgerDrillDown = async (accountId: number, name: string) => {
        const res = await fetch(`/api/v1/companies/${company.id}/reports/ledger/${accountId}?financial_year_id=${activeFy.id}`);
        if (res.ok) {
            const json = await res.json();
            setDrillModal({ title: name, entries: json.data?.entries ?? [] });
        }
    };

    const openDocumentPrintPreview = async (docId: number) => {
        const res = await fetch(`/api/v1/companies/${company.id}/documents/${docId}/print`);
        if (res.ok) {
            const json = await res.json();
            setPrintHtmlPreview(json.data?.html ?? null);
        }
    };

    // TallyPrime-style global keyboard shortcut engine
    useEffect(() => {
        const onKeyDown = (e: KeyboardEvent) => {
            if ((e.altKey && e.key.toLowerCase() === 'g') || ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k')) {
                e.preventDefault();
                setPaletteOpen((v) => !v);
                setPaletteQuery('');
                return;
            }
            if (e.altKey && e.key.toLowerCase() === 'c') {
                e.preventDefault();
                setQuickLedgerOpen(true);
                return;
            }
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'a' && activeTab === 'voucher') {
                e.preventDefault();
                submitVoucher();
                return;
            }
            if (e.key === 'Escape') {
                setPaletteOpen(false);
                setQuickLedgerOpen(false);
                return;
            }
            const fMap: Record<string, string> = {
                F4: 'CONTRA',
                F5: 'PAYMENT',
                F6: 'RECEIPT',
                F7: 'JOURNAL',
                F8: 'SALES',
                F9: 'PURCHASE',
            };
            if (fMap[e.key]) {
                e.preventDefault();
                setVoucherType(fMap[e.key]);
                setActiveTab('voucher');
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    });

    const filteredPalette = NAV_ITEMS.filter((i) => i.label.toLowerCase().includes(paletteQuery.toLowerCase()));

    return (
        <div className="min-h-screen bg-slate-950 text-slate-100 flex flex-col">
            {/* Top Enterprise Header */}
            <header className="border-b border-slate-800 bg-slate-900/80 backdrop-blur px-6 py-3 flex flex-wrap items-center justify-between gap-4">
                <div className="flex items-center gap-3">
                    <div className="h-9 w-9 rounded-lg bg-emerald-500/20 border border-emerald-500/40 flex items-center justify-center text-emerald-400 font-bold">
                        LC
                    </div>
                    <div>
                        <div className="font-semibold text-sm flex items-center gap-2">
                            <span>{company.name}</span>
                            <span className="text-xs px-2 py-0.5 rounded bg-slate-800 text-slate-300 border border-slate-700">
                                {activeBranch.code} · GSTIN {activeBranch.gstin ?? 'N/A'}
                            </span>
                        </div>
                        <div className="text-xs text-slate-400">
                            FY {activeFy.code} ({activeFy.start_date} to {activeFy.end_date}) · MySQL 8.4 Immutable Core
                        </div>
                    </div>
                </div>

                <div className="flex items-center gap-3">
                    <button
                        onClick={() => setPaletteOpen(true)}
                        className="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs text-slate-200 cursor-pointer"
                    >
                        <Command className="w-3.5 h-3.5 text-emerald-400" />
                        <span>Go To</span>
                        <kbd className="px-1.5 py-0.5 text-[10px] rounded bg-slate-900 border border-slate-700">Alt+G</kbd>
                    </button>

                    <button
                        onClick={() => setQuickLedgerOpen(true)}
                        className="flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-xs font-medium text-white cursor-pointer"
                    >
                        <Plus className="w-3.5 h-3.5" />
                        <span>Ledger (Alt+C)</span>
                    </button>

                    <div
                        className={`flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-xs border ${
                            auditVerification.valid
                                ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-300'
                                : 'bg-rose-500/10 border-rose-500/30 text-rose-300'
                        }`}
                    >
                        <CheckCircle2 className="w-3.5 h-3.5" />
                        <span>MCA Chain: {auditVerification.valid ? 'Verified' : 'Broken'} ({auditVerification.count})</span>
                    </div>
                </div>
            </header>

            <div className="flex-1 flex">
                {/* Sidebar */}
                <aside className="w-60 border-r border-slate-800 bg-slate-900/40 p-3 flex flex-col gap-1">
                    {NAV_ITEMS.map((item) => (
                        <button
                            key={item.key}
                            onClick={() => setActiveTab(item.key)}
                            className={`flex items-center justify-between px-3 py-2 rounded-lg text-sm transition cursor-pointer ${
                                activeTab === item.key
                                    ? 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 font-medium'
                                    : 'text-slate-300 hover:bg-slate-800/70'
                            }`}
                        >
                            <span className="flex items-center gap-2.5">
                                {item.icon}
                                {item.label}
                            </span>
                            {item.shortcut && <span className="text-[10px] text-slate-500">{item.shortcut}</span>}
                        </button>
                    ))}

                    <div className="mt-auto pt-4 border-t border-slate-800 text-[11px] text-slate-400 space-y-1 px-2">
                        <div className="font-semibold text-slate-300">Tally Shortcuts</div>
                        <div>F4–F9: Switch Voucher</div>
                        <div>Alt+G / Ctrl+K: Go To</div>
                        <div>Alt+C: Quick Ledger</div>
                        <div>Ctrl+A: Post Voucher</div>
                    </div>
                </aside>

                {/* Main Content Canvas */}
                <main className="flex-1 p-6 overflow-auto space-y-6">
                    {Object.keys(errors).length > 0 && (
                        <div className="p-3 rounded-lg bg-rose-500/15 border border-rose-500/40 text-rose-200 text-sm">
                            {Object.values(errors).join(' ')}
                        </div>
                    )}

                    {activeTab === 'overview' && (
                        <div className="space-y-6">
                            <div className="grid grid-cols-1 md:grid-cols-5 gap-4">
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Direct Revenue</div>
                                    <div className="text-xl font-semibold mt-1 text-emerald-400">
                                        {fmtINR(profitAndLoss.trading.total_direct_income_minor)}
                                    </div>
                                    <div className="text-xs text-slate-500 mt-1">GP: {ratios.gross_profit_margin_pct ?? 0}%</div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Net Profit</div>
                                    <div className="text-xl font-semibold mt-1 text-sky-400">
                                        {fmtINR(profitAndLoss.net_profit_minor)}
                                    </div>
                                    <div className="text-xs text-slate-500 mt-1">NP: {ratios.net_profit_margin_pct ?? 0}%</div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">AR / AP Open</div>
                                    <div className="text-xl font-semibold mt-1 text-amber-300">
                                        {fmtINR(arAging.total_outstanding_minor)}
                                    </div>
                                    <div className="text-xs text-slate-500 mt-1">Payable: {fmtINR(apAging.total_outstanding_minor)}</div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Cash & Bank</div>
                                    <div className="text-xl font-semibold mt-1 text-teal-300">
                                        {fmtINR(cashFlow.closing_cash_and_bank_minor)}
                                    </div>
                                    <div className="text-xs text-slate-500 mt-1">
                                        CF Reconciled: {cashFlow.reconciles ? 'Yes' : 'No'}
                                    </div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Total Assets</div>
                                    <div className="text-xl font-semibold mt-1 text-violet-300">
                                        {fmtINR(balanceSheet.total_assets_minor)}
                                    </div>
                                    <div className="text-xs text-slate-500 mt-1">
                                        BS Balanced: {balanceSheet.is_balanced ? '₹0.00 diff' : 'Mismatch'}
                                    </div>
                                </div>
                            </div>

                            <div className="rounded-xl bg-slate-900 border border-slate-800 p-4">
                                <div className="flex items-center justify-between mb-3">
                                    <h2 className="font-semibold text-sm">Recent Posted Vouchers</h2>
                                    <button
                                        onClick={() => setActiveTab('voucher')}
                                        className="text-xs text-emerald-400 hover:underline cursor-pointer"
                                    >
                                        + New Voucher (F4–F9)
                                    </button>
                                </div>
                                <table className="w-full text-sm text-left">
                                    <thead className="text-xs text-slate-400 border-b border-slate-800">
                                        <tr>
                                            <th className="py-2">Date</th>
                                            <th>Voucher No</th>
                                            <th>Type</th>
                                            <th>Narration</th>
                                            <th className="text-right">Amount</th>
                                            <th className="text-right">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-800/70">
                                        {dayBook.slice(0, 8).map((v) => (
                                            <tr key={v.id} className="hover:bg-slate-800/40">
                                                <td className="py-2 text-slate-300">{v.voucher_date}</td>
                                                <td className="font-mono text-xs text-emerald-300">{v.voucher_no}</td>
                                                <td>{v.voucher_type}</td>
                                                <td className="text-slate-400">{v.narration}</td>
                                                <td className="text-right font-mono">{fmtINR(v.total_dr_minor)}</td>
                                                <td className="text-right">
                                                    <span className="text-xs px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-300">
                                                        {v.status}
                                                    </span>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    {activeTab === 'parties' && (
                        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                            <form onSubmit={submitParty} className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                <h2 className="font-semibold text-sm">Add Customer / Vendor Master</h2>
                                <div className="grid grid-cols-2 gap-2">
                                    <select
                                        value={partyForm.party_type}
                                        onChange={(e) => setPartyForm((p) => ({ ...p, party_type: e.target.value }))}
                                        className="rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
                                    >
                                        <option value="CUSTOMER">Customer</option>
                                        <option value="VENDOR">Vendor</option>
                                        <option value="BOTH">Both</option>
                                    </select>
                                    <input
                                        required
                                        value={partyForm.code}
                                        onChange={(e) => setPartyForm((p) => ({ ...p, code: e.target.value }))}
                                        placeholder="Code (e.g. CUST-02)"
                                        className="rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
                                    />
                                </div>
                                <input
                                    required
                                    value={partyForm.name}
                                    onChange={(e) => setPartyForm((p) => ({ ...p, name: e.target.value }))}
                                    placeholder="Party Legal / Trade Name"
                                    className="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
                                />
                                <input
                                    value={partyForm.gstin}
                                    onChange={(e) => setPartyForm((p) => ({ ...p, gstin: e.target.value }))}
                                    placeholder="GSTIN (15 chars, optional)"
                                    className="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
                                />
                                <div className="grid grid-cols-3 gap-2">
                                    <input
                                        value={partyForm.credit_limit}
                                        onChange={(e) => setPartyForm((p) => ({ ...p, credit_limit: e.target.value }))}
                                        placeholder="Credit Limit ₹"
                                        className="rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-2 text-sm"
                                    />
                                    <input
                                        value={partyForm.credit_days}
                                        onChange={(e) => setPartyForm((p) => ({ ...p, credit_days: e.target.value }))}
                                        placeholder="Days"
                                        className="rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-2 text-sm"
                                    />
                                    <select
                                        value={partyForm.credit_control_mode}
                                        onChange={(e) => setPartyForm((p) => ({ ...p, credit_control_mode: e.target.value }))}
                                        className="rounded-lg bg-slate-950 border border-slate-700 px-2 py-2 text-xs"
                                    >
                                        <option value="WARN">Warn</option>
                                        <option value="BLOCK">Block</option>
                                        <option value="REQUIRE_APPROVAL">Approval</option>
                                        <option value="NONE">None</option>
                                    </select>
                                </div>
                                <label className="flex items-center gap-2 text-xs text-slate-300">
                                    <input
                                        type="checkbox"
                                        checked={partyForm.is_msme}
                                        onChange={(e) => setPartyForm((p) => ({ ...p, is_msme: e.target.checked }))}
                                    />
                                    <span>MSME Registered (Sec 43B(h) 45-Day Compliance)</span>
                                </label>
                                {partyForm.is_msme && (
                                    <div className="grid grid-cols-2 gap-2">
                                        <select
                                            value={partyForm.msme_type}
                                            onChange={(e) => setPartyForm((p) => ({ ...p, msme_type: e.target.value }))}
                                            className="rounded-lg bg-slate-950 border border-slate-700 px-2 py-2 text-xs"
                                        >
                                            <option value="MICRO">Micro</option>
                                            <option value="SMALL">Small</option>
                                            <option value="MEDIUM">Medium</option>
                                        </select>
                                        <input
                                            value={partyForm.udyam_number}
                                            onChange={(e) => setPartyForm((p) => ({ ...p, udyam_number: e.target.value }))}
                                            placeholder="UDYAM-..."
                                            className="rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-2 text-xs"
                                        />
                                    </div>
                                )}
                                <button type="submit" className="w-full py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-sm font-medium text-white cursor-pointer">
                                    Create Party & Sub-Ledger
                                </button>
                            </form>

                            <div className="lg:col-span-2 rounded-xl bg-slate-900 border border-slate-800 p-5">
                                <h2 className="font-semibold text-sm mb-3">Party Masters ({parties.length})</h2>
                                <table className="w-full text-sm text-left">
                                    <thead className="text-xs text-slate-400 border-b border-slate-800">
                                        <tr>
                                            <th className="py-2">Code</th>
                                            <th>Name</th>
                                            <th>Type</th>
                                            <th>GSTIN / State</th>
                                            <th className="text-right">Credit Limit</th>
                                            <th>Control / MSME</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-800">
                                        {parties.map((p) => (
                                            <tr key={p.id}>
                                                <td className="py-2 font-mono text-xs text-emerald-300">{p.code}</td>
                                                <td>{p.name}</td>
                                                <td className="text-xs">{p.party_type}</td>
                                                <td className="text-xs text-slate-400">{p.gstin ?? `State ${p.place_of_supply_state}`}</td>
                                                <td className="text-right font-mono text-xs">{p.credit_limit_minor > 0 ? fmtINR(p.credit_limit_minor) : 'Unlimited'}</td>
                                                <td className="text-xs">
                                                    <span className="px-2 py-0.5 rounded bg-slate-800">{p.credit_control_mode}</span>
                                                    {p.is_msme && (
                                                        <span className="ml-1 px-2 py-0.5 rounded bg-amber-500/20 text-amber-300">
                                                            MSME {p.msme_type}
                                                        </span>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    {activeTab === 'documents' && (
                        <div className="space-y-6">
                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <form onSubmit={submitDocument} className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <h2 className="font-semibold text-sm">Create Quote / Sales Invoice / Purchase Bill</h2>
                                    <div className="grid grid-cols-3 gap-2">
                                        <select
                                            value={docForm.doc_type}
                                            onChange={(e) => setDocForm((p) => ({ ...p, doc_type: e.target.value }))}
                                            className="rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-2 text-xs"
                                        >
                                            <option value="QUOTE">Quote</option>
                                            <option value="SALES_ORDER">Sales Order</option>
                                            <option value="TAX_INVOICE">Tax Invoice</option>
                                            <option value="PURCHASE_BILL">Purchase Bill</option>
                                        </select>
                                        <select
                                            value={docForm.party_id}
                                            onChange={(e) => setDocForm((p) => ({ ...p, party_id: e.target.value }))}
                                            className="rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-2 text-xs"
                                        >
                                            {parties.map((p) => (
                                                <option key={p.id} value={p.id}>{p.name}</option>
                                            ))}
                                        </select>
                                        <input
                                            type="date"
                                            value={docForm.doc_date}
                                            onChange={(e) => setDocForm((p) => ({ ...p, doc_date: e.target.value }))}
                                            className="rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-2 text-xs"
                                        />
                                    </div>
                                    <input
                                        required
                                        value={docForm.description}
                                        onChange={(e) => setDocForm((p) => ({ ...p, description: e.target.value }))}
                                        placeholder="Item / Service Description"
                                        className="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
                                    />
                                    <div className="grid grid-cols-3 gap-2">
                                        <input
                                            required
                                            value={docForm.quantity}
                                            onChange={(e) => setDocForm((p) => ({ ...p, quantity: e.target.value }))}
                                            placeholder="Qty"
                                            className="rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
                                        />
                                        <input
                                            required
                                            value={docForm.unit_price}
                                            onChange={(e) => setDocForm((p) => ({ ...p, unit_price: e.target.value }))}
                                            placeholder="Unit Price ₹"
                                            className="rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
                                        />
                                        <input
                                            required
                                            value={docForm.gst_rate_pct}
                                            onChange={(e) => setDocForm((p) => ({ ...p, gst_rate_pct: e.target.value }))}
                                            placeholder="GST %"
                                            className="rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
                                        />
                                    </div>
                                    <button type="submit" className="w-full py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-sm font-medium text-white cursor-pointer">
                                        Save & Auto-Post GST Document
                                    </button>
                                </form>

                                <form onSubmit={submitSettlement} className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <h2 className="font-semibold text-sm">Bill-by-Bill FIFO Settlement (Receipt / Payment)</h2>
                                    <div className="grid grid-cols-2 gap-2">
                                        <select
                                            value={settleForm.direction}
                                            onChange={(e) => setSettleForm((p) => ({ ...p, direction: e.target.value }))}
                                            className="rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
                                        >
                                            <option value="RECEIPT">Customer Receipt</option>
                                            <option value="PAYMENT">Vendor Payment</option>
                                        </select>
                                        <select
                                            value={settleForm.party_id}
                                            onChange={(e) => setSettleForm((p) => ({ ...p, party_id: e.target.value }))}
                                            className="rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
                                        >
                                            {parties.map((p) => (
                                                <option key={p.id} value={p.id}>{p.name}</option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="grid grid-cols-3 gap-2">
                                        <select
                                            value={settleForm.account_id}
                                            onChange={(e) => setSettleForm((p) => ({ ...p, account_id: e.target.value }))}
                                            className="rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-2 text-xs"
                                        >
                                            {bankOrCashAccounts.map((a) => (
                                                <option key={a.id} value={a.id}>{a.name}</option>
                                            ))}
                                        </select>
                                        <input
                                            required
                                            value={settleForm.amount}
                                            onChange={(e) => setSettleForm((p) => ({ ...p, amount: e.target.value }))}
                                            placeholder="Amount ₹"
                                            className="rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
                                        />
                                        <input
                                            type="date"
                                            value={settleForm.settlement_date}
                                            onChange={(e) => setSettleForm((p) => ({ ...p, settlement_date: e.target.value }))}
                                            className="rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-2 text-xs"
                                        />
                                    </div>
                                    <button type="submit" className="w-full py-2 rounded-lg bg-sky-600 hover:bg-sky-500 text-sm font-medium text-white cursor-pointer">
                                        Post & Auto-Settle Open Bills (FIFO)
                                    </button>
                                </form>
                            </div>

                            <div className="rounded-xl bg-slate-900 border border-slate-800 p-5">
                                <h2 className="font-semibold text-sm mb-3">Commercial Pipeline Documents</h2>
                                <table className="w-full text-sm text-left">
                                    <thead className="text-xs text-slate-400 border-b border-slate-800">
                                        <tr>
                                            <th className="py-2">Doc No</th>
                                            <th>Type</th>
                                            <th>Date</th>
                                            <th>Party</th>
                                            <th className="text-right">Taxable</th>
                                            <th className="text-right">GST</th>
                                            <th className="text-right">Total</th>
                                            <th className="text-right">Unpaid</th>
                                            <th className="text-right">Status / Convert</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-800">
                                        {documents.map((d) => (
                                            <tr key={d.id}>
                                                <td className="py-2 font-mono text-xs text-emerald-300">{d.doc_no}</td>
                                                <td className="text-xs">{d.doc_type}</td>
                                                <td className="text-xs">{d.doc_date}</td>
                                                <td>{d.party?.name}</td>
                                                <td className="text-right font-mono text-xs">{fmtINR(d.taxable_minor)}</td>
                                                <td className="text-right font-mono text-xs">{fmtINR(d.cgst_minor + d.sgst_minor + d.igst_minor)}</td>
                                                <td className="text-right font-mono text-xs">{fmtINR(d.grand_total_minor)}</td>
                                                <td className="text-right font-mono text-xs text-amber-300">
                                                    {fmtINR(Math.max(0, d.grand_total_minor - d.settled_minor))}
                                                </td>
                                                <td className="text-right text-xs">
                                                    <span className="px-2 py-0.5 rounded bg-slate-800">{d.status}</span>
                                                    {(d.doc_type === 'QUOTE' || d.doc_type === 'SALES_ORDER') && d.status === 'OPEN' && (
                                                        <button
                                                            onClick={() =>
                                                                router.post(`/documents/${d.id}/convert`, {
                                                                    company_id: company.id,
                                                                    target_doc_type: 'TAX_INVOICE',
                                                                    doc_date: activeFy.start_date,
                                                                })
                                                            }
                                                            className="ml-2 text-emerald-400 hover:underline cursor-pointer"
                                                        >
                                                            → Invoice
                                                        </button>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    {activeTab === 'aging' && (
                        <div className="space-y-6">
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <h2 className="font-semibold text-sm text-emerald-300">Receivables Aging (AR)</h2>
                                    <div className="grid grid-cols-5 gap-2 text-xs">
                                        <div className="p-2 rounded bg-slate-950"><div className="text-slate-400">Not Due</div><div className="font-mono mt-1">{fmtINR(arAging.summary.not_due_minor)}</div></div>
                                        <div className="p-2 rounded bg-slate-950"><div className="text-slate-400">0–30d</div><div className="font-mono mt-1">{fmtINR(arAging.summary['0_30_minor'])}</div></div>
                                        <div className="p-2 rounded bg-slate-950"><div className="text-slate-400">31–60d</div><div className="font-mono mt-1">{fmtINR(arAging.summary['31_60_minor'])}</div></div>
                                        <div className="p-2 rounded bg-slate-950"><div className="text-slate-400">61–90d</div><div className="font-mono mt-1">{fmtINR(arAging.summary['61_90_minor'])}</div></div>
                                        <div className="p-2 rounded bg-slate-950"><div className="text-slate-400">90+d</div><div className="font-mono mt-1">{fmtINR(arAging.summary['90_plus_minor'])}</div></div>
                                    </div>
                                </div>
                                <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <h2 className="font-semibold text-sm text-amber-300">Payables Aging (AP)</h2>
                                    <div className="grid grid-cols-5 gap-2 text-xs">
                                        <div className="p-2 rounded bg-slate-950"><div className="text-slate-400">Not Due</div><div className="font-mono mt-1">{fmtINR(apAging.summary.not_due_minor)}</div></div>
                                        <div className="p-2 rounded bg-slate-950"><div className="text-slate-400">0–30d</div><div className="font-mono mt-1">{fmtINR(apAging.summary['0_30_minor'])}</div></div>
                                        <div className="p-2 rounded bg-slate-950"><div className="text-slate-400">31–60d</div><div className="font-mono mt-1">{fmtINR(apAging.summary['31_60_minor'])}</div></div>
                                        <div className="p-2 rounded bg-slate-950"><div className="text-slate-400">61–90d</div><div className="font-mono mt-1">{fmtINR(apAging.summary['61_90_minor'])}</div></div>
                                        <div className="p-2 rounded bg-slate-950"><div className="text-slate-400">90+d</div><div className="font-mono mt-1">{fmtINR(apAging.summary['90_plus_minor'])}</div></div>
                                    </div>
                                </div>
                            </div>

                            <div className="rounded-xl bg-slate-900 border border-slate-800 p-5">
                                <div className="flex items-center justify-between mb-3">
                                    <h2 className="font-semibold text-sm">MSME Section 43B(h) 45-Day Payables Tracker</h2>
                                    <span className="text-xs px-2.5 py-1 rounded bg-amber-500/15 text-amber-300">
                                        Overdue Exposure: {fmtINR(msmeCompliance.total_msme_overdue_minor)}
                                    </span>
                                </div>
                                <table className="w-full text-sm text-left">
                                    <thead className="text-xs text-slate-400 border-b border-slate-800">
                                        <tr>
                                            <th className="py-2">Bill No</th>
                                            <th>Supplier</th>
                                            <th>MSME / Udyam</th>
                                            <th>45-Day Deadline</th>
                                            <th className="text-right">Unpaid</th>
                                            <th className="text-right">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-800">
                                        {msmeCompliance.bills.map((b) => (
                                            <tr key={b.document_id}>
                                                <td className="py-2 font-mono text-xs text-emerald-300">{b.doc_no}</td>
                                                <td>{b.party_name}</td>
                                                <td className="text-xs text-slate-400">{b.msme_type} · {b.udyam_number ?? 'N/A'}</td>
                                                <td className="text-xs">{b.statutory_deadline} ({b.days_remaining}d left)</td>
                                                <td className="text-right font-mono text-xs">{fmtINR(b.unpaid_minor)}</td>
                                                <td className="text-right text-xs">{b.compliance_status}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    {activeTab === 'inventory' && (
                        <div className="space-y-6">
                            <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Closing Stock Valuation</div>
                                    <div className="text-xl font-semibold mt-1 text-emerald-400">{fmtINR(stockSummary.total_valuation_minor)}</div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Active Godowns</div>
                                    <div className="text-xl font-semibold mt-1 text-sky-400">{godowns.length}</div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Low Stock / Reorder Alerts</div>
                                    <div className="text-xl font-semibold mt-1 text-amber-300">{reorderAlerts.length}</div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Batch Expiry Alerts</div>
                                    <div className="text-xl font-semibold mt-1 text-rose-300">{expiryAlerts.length}</div>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <form onSubmit={submitItem} className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <h2 className="font-semibold text-sm">Create Inventory Item Master</h2>
                                    <div className="grid grid-cols-3 gap-2">
                                        <input required value={itemForm.sku} onChange={(e) => setItemForm((p) => ({ ...p, sku: e.target.value }))} placeholder="SKU" className="rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-xs" />
                                        <input required value={itemForm.name} onChange={(e) => setItemForm((p) => ({ ...p, name: e.target.value }))} placeholder="Item Name" className="col-span-2 rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-xs" />
                                    </div>
                                    <div className="grid grid-cols-4 gap-2">
                                        <select value={itemForm.base_unit_id} onChange={(e) => setItemForm((p) => ({ ...p, base_unit_id: e.target.value }))} className="rounded-lg bg-slate-950 border border-slate-700 px-2 py-2 text-xs">
                                            {units.map((u) => <option key={u.id} value={u.id}>{u.code}</option>)}
                                        </select>
                                        <select value={itemForm.valuation_method} onChange={(e) => setItemForm((p) => ({ ...p, valuation_method: e.target.value }))} className="rounded-lg bg-slate-950 border border-slate-700 px-2 py-2 text-xs">
                                            <option value="FIFO">FIFO</option>
                                            <option value="AVCO">AVCO</option>
                                            <option value="LIFO">LIFO</option>
                                        </select>
                                        <input required value={itemForm.selling_price} onChange={(e) => setItemForm((p) => ({ ...p, selling_price: e.target.value }))} placeholder="Price ₹" className="rounded-lg bg-slate-950 border border-slate-700 px-2 py-2 text-xs" />
                                        <input required value={itemForm.gst_rate_pct} onChange={(e) => setItemForm((p) => ({ ...p, gst_rate_pct: e.target.value }))} placeholder="GST %" className="rounded-lg bg-slate-950 border border-slate-700 px-2 py-2 text-xs" />
                                    </div>
                                    <button type="submit" className="w-full py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-xs font-medium text-white cursor-pointer">
                                        Create Item
                                    </button>
                                </form>

                                <form onSubmit={submitTransfer} className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <h2 className="font-semibold text-sm">Inter-Godown Stock Transfer</h2>
                                    <div className="grid grid-cols-3 gap-2">
                                        <select value={transferForm.item_id} onChange={(e) => setTransferForm((p) => ({ ...p, item_id: e.target.value }))} className="rounded-lg bg-slate-950 border border-slate-700 px-2 py-2 text-xs">
                                            {items.map((i) => <option key={i.id} value={i.id}>{i.sku} — {i.name}</option>)}
                                        </select>
                                        <select value={transferForm.from_godown_id} onChange={(e) => setTransferForm((p) => ({ ...p, from_godown_id: e.target.value }))} className="rounded-lg bg-slate-950 border border-slate-700 px-2 py-2 text-xs">
                                            {godowns.map((g) => <option key={g.id} value={g.id}>From: {g.name}</option>)}
                                        </select>
                                        <select value={transferForm.to_godown_id} onChange={(e) => setTransferForm((p) => ({ ...p, to_godown_id: e.target.value }))} className="rounded-lg bg-slate-950 border border-slate-700 px-2 py-2 text-xs">
                                            {godowns.map((g) => <option key={g.id} value={g.id}>To: {g.name}</option>)}
                                        </select>
                                    </div>
                                    <div className="grid grid-cols-2 gap-2">
                                        <input required value={transferForm.qty} onChange={(e) => setTransferForm((p) => ({ ...p, qty: e.target.value }))} placeholder="Quantity" className="rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-xs" />
                                        <input type="date" value={transferForm.transfer_date} onChange={(e) => setTransferForm((p) => ({ ...p, transfer_date: e.target.value }))} className="rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-xs" />
                                    </div>
                                    <button type="submit" className="w-full py-2 rounded-lg bg-sky-600 hover:bg-sky-500 text-xs font-medium text-white cursor-pointer">
                                        Transfer Stock (Preserve FIFO/AVCO Cost)
                                    </button>
                                </form>
                            </div>

                            <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-4">
                                <div className="flex items-center justify-between">
                                    <h2 className="font-semibold text-sm">Live Stock Summary & FIFO Stock Ageing</h2>
                                    <div className="text-xs text-slate-400 font-mono">
                                        0–30d: {fmtINR(stockAgeing.summary['0_30_minor'])} · 31–60d: {fmtINR(stockAgeing.summary['31_60_minor'])} · 90+d: {fmtINR(stockAgeing.summary['90_plus_minor'])}
                                    </div>
                                </div>
                                <table className="w-full text-sm text-left">
                                    <thead className="text-xs text-slate-400 border-b border-slate-800">
                                        <tr>
                                            <th className="py-2">SKU</th>
                                            <th>Item</th>
                                            <th>Method</th>
                                            <th className="text-right">Qty On Hand</th>
                                            <th className="text-right">Avg Cost</th>
                                            <th className="text-right">Valuation</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-800">
                                        {stockSummary.items.map((s) => (
                                            <tr key={s.item_id}>
                                                <td className="py-2 font-mono text-xs text-emerald-300">{s.sku}</td>
                                                <td>{s.name}</td>
                                                <td className="text-xs">{s.valuation_method}</td>
                                                <td className="text-right font-mono text-xs">{Number(s.qty_on_hand)} {s.unit_code}</td>
                                                <td className="text-right font-mono text-xs">{fmtINR(s.avg_unit_cost_minor)}</td>
                                                <td className="text-right font-mono text-xs">{fmtINR(s.valuation_minor)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    {activeTab === 'pos' && (
                        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-4">
                                <div className="flex items-center justify-between">
                                    <h2 className="font-semibold text-sm">Retail POS Counter ({posSession?.counter_code ?? 'CLOSED'})</h2>
                                    {posSession && (
                                        <span className="text-xs text-emerald-300">
                                            Cashier: {posSession.cashier_name} · Drawer: {fmtINR(posSession.expected_cash_minor)}
                                        </span>
                                    )}
                                </div>
                                {posSession ? (
                                    <form onSubmit={submitPosBill} className="space-y-3">
                                        <select value={posForm.item_id} onChange={(e) => setPosForm((p) => ({ ...p, item_id: e.target.value }))} className="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm">
                                            {items.map((i) => (
                                                <option key={i.id} value={i.id}>
                                                    {i.sku} — {i.name} ({fmtINR(i.selling_price_minor)} incl. GST)
                                                </option>
                                            ))}
                                        </select>
                                        <div className="grid grid-cols-2 gap-2">
                                            <input required value={posForm.quantity} onChange={(e) => setPosForm((p) => ({ ...p, quantity: e.target.value }))} placeholder="Qty" className="rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm" />
                                            <input type="date" value={posForm.bill_date} onChange={(e) => setPosForm((p) => ({ ...p, bill_date: e.target.value }))} className="rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm" />
                                        </div>
                                        <div className="grid grid-cols-2 gap-2">
                                            <input value={posForm.cash_amount} onChange={(e) => setPosForm((p) => ({ ...p, cash_amount: e.target.value }))} placeholder="Cash Tender ₹" className="rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm" />
                                            <input value={posForm.upi_amount} onChange={(e) => setPosForm((p) => ({ ...p, upi_amount: e.target.value }))} placeholder="UPI Tender ₹" className="rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm" />
                                        </div>
                                        <button type="submit" className="w-full py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-sm font-medium text-white cursor-pointer">
                                            Checkout & Print 80mm Thermal Receipt
                                        </button>
                                    </form>
                                ) : (
                                    <div className="text-xs text-slate-400">No open POS counter session. Open a session via API.</div>
                                )}
                            </div>

                            <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                <h2 className="font-semibold text-sm">Recent POS Thermal Receipts</h2>
                                <table className="w-full text-sm text-left">
                                    <thead className="text-xs text-slate-400 border-b border-slate-800">
                                        <tr>
                                            <th className="py-2">Receipt No</th>
                                            <th>Date</th>
                                            <th>Tenders</th>
                                            <th className="text-right">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-800">
                                        {posInvoices.map((inv) => (
                                            <tr key={inv.id}>
                                                <td className="py-2 font-mono text-xs text-emerald-300">{inv.receipt_no}</td>
                                                <td className="text-xs">{inv.bill_date}</td>
                                                <td className="text-xs text-slate-400">
                                                    {inv.payments_json.map((p) => `${p.method} ${fmtINR(p.amount_minor)}`).join(' + ')}
                                                </td>
                                                <td className="text-right font-mono text-xs">{fmtINR(inv.grand_total_minor)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    {activeTab === 'tax' && (
                        <div className="space-y-6">
                            <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">GSTR-3B Outward Taxable</div>
                                    <div className="text-xl font-semibold mt-1 text-emerald-400">
                                        {fmtINR(gstr3b.sup_details['3_1_a_outward_taxable'].txval_minor)}
                                    </div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Eligible Net ITC (4C)</div>
                                    <div className="text-xl font-semibold mt-1 text-sky-400">
                                        {fmtINR(gstr3b.net_tax_summary.eligible_itc_total_minor)}
                                    </div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Net GST Cash Payable</div>
                                    <div className="text-xl font-semibold mt-1 text-amber-300">
                                        {fmtINR(gstr3b.net_tax_summary.net_cash_payable_minor)}
                                    </div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">TDS Deducted ({form26q.quarter})</div>
                                    <div className="text-xl font-semibold mt-1 text-violet-300">
                                        {fmtINR(form26q.total_tds_deducted_minor)}
                                    </div>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <h2 className="font-semibold text-sm">GSTR-1 Outward Summary & HSN</h2>
                                    <div className="text-xs text-slate-400">
                                        B2B Buyers: {gstr1.b2b.length} · B2CS Buckets: {gstr1.b2cs.length} · HSN Lines: {gstr1.hsn.data.length}
                                    </div>
                                    {gstr1.hsn.data.map((h, idx) => (
                                        <div key={idx} className="flex justify-between text-xs border-b border-slate-800 pb-1.5">
                                            <span>HSN {h.hsn_sc} ({h.qty} {h.uqc ?? ''})</span>
                                            <span className="font-mono">₹{h.txval.toFixed(2)}</span>
                                        </div>
                                    ))}
                                </div>

                                <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <h2 className="font-semibold text-sm">GSTR-2B Reconciliation & Tax Audit Clause 44</h2>
                                    {gstr2bEntries.map((g) => (
                                        <div key={g.id} className="flex justify-between text-xs border-b border-slate-800 pb-1.5">
                                            <span>{g.invoice_no} ({g.supplier_gstin})</span>
                                            <span className="text-emerald-300">{g.recon_status}</span>
                                        </div>
                                    ))}
                                    <div className="pt-2 text-xs text-slate-400 space-y-1">
                                        <div>Clause 44 Reg. Regular: <span className="font-mono text-slate-200">{fmtINR(clause44.registered_other_minor)}</span></div>
                                        <div>Clause 44 Unregistered: <span className="font-mono text-slate-200">{fmtINR(clause44.unregistered_minor)}</span></div>
                                    </div>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <h2 className="font-semibold text-sm">e-Invoice IRN Registry ({einvoices.length})</h2>
                                    {einvoices.map((e) => (
                                        <div key={e.id} className="text-xs border-b border-slate-800 pb-2">
                                            <div className="flex justify-between">
                                                <span className="font-mono text-emerald-300">Ack {e.ack_no}</span>
                                                <span>{e.status}</span>
                                            </div>
                                            <div className="font-mono text-[11px] text-slate-400 truncate">IRN: {e.irn}</div>
                                        </div>
                                    ))}
                                </div>

                                <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <h2 className="font-semibold text-sm">Form 26Q TDS Register ({form26q.quarter})</h2>
                                    {form26q.deductees.map((d) => (
                                        <div key={d.id} className="flex justify-between text-xs border-b border-slate-800 pb-1.5">
                                            <span>{d.section_code} · {d.deductee_name}</span>
                                            <span className="font-mono">{fmtINR(d.tax_minor)} ({d.status})</span>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        </div>
                    )}

                    {activeTab === 'banking' && (
                        <div className="space-y-6">
                            <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Bank Book Balance</div>
                                    <div className="text-xl font-semibold mt-1 text-emerald-400">
                                        {fmtINR(bankAccounts[0]?.book_balance_minor ?? 0)}
                                    </div>
                                    <div className="text-[11px] text-slate-500 mt-1">
                                        {bankAccounts[0]?.bank_name ?? 'No Bank Linked'}
                                    </div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Unmatched Bank Lines</div>
                                    <div className="text-xl font-semibold mt-1 text-amber-400">
                                        {bankAccounts[0]?.unmatched_statement_lines ?? 0}
                                    </div>
                                    <div className="text-[11px] text-slate-500 mt-1">
                                        Profiles: {bankMappers.map((m) => m.profile_code).slice(0, 3).join(', ')}
                                    </div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Realized FX Gain / Loss ({fxSummary.base_currency})</div>
                                    <div className={`text-xl font-semibold mt-1 ${fxSummary.realized_fx_gain_loss_minor >= 0 ? 'text-emerald-400' : 'text-rose-400'}`}>
                                        {fmtINR(fxSummary.realized_fx_gain_loss_minor)}
                                    </div>
                                    <div className="text-[11px] text-slate-500 mt-1">
                                        Unrealized: {fmtINR(fxSummary.unrealized_fx_gain_loss_minor)}
                                    </div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Active Currencies &amp; PDCs</div>
                                    <div className="text-xl font-semibold mt-1 text-sky-400">
                                        {fxSummary.currencies.length} Currencies · {cheques.filter((c) => c.status === 'PDC_HOLD').length} PDC
                                    </div>
                                    <div className="text-[11px] text-slate-500 mt-1">
                                        UPI VPA: {bankAccounts[0]?.upi_vpa ?? 'Unset'}
                                    </div>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <div className="flex items-center justify-between">
                                        <h2 className="font-semibold text-sm">Auto-BRS &amp; Bank Statement Feed</h2>
                                        {bankAccounts[0] && (
                                            <button
                                                onClick={() =>
                                                    router.post(
                                                        '/bank/auto-brs',
                                                        { company_id: company.id, bank_account_id: bankAccounts[0].id },
                                                        { preserveScroll: true }
                                                    )
                                                }
                                                className="px-3 py-1 rounded bg-emerald-600 hover:bg-emerald-500 text-xs font-medium text-white cursor-pointer"
                                            >
                                                Run Smart Auto-BRS
                                            </button>
                                        )}
                                    </div>
                                    {brsReport && (
                                        <div className="grid grid-cols-2 gap-2 text-xs bg-slate-950/60 p-3 rounded-lg border border-slate-800">
                                            <div>Books Balance: <span className="font-mono text-slate-200">{fmtINR(brsReport.balance_as_per_books_minor)}</span></div>
                                            <div>Computed Bank: <span className="font-mono text-emerald-300">{fmtINR(brsReport.computed_bank_balance_minor)}</span></div>
                                            <div>Unpresented Payments: <span className="font-mono">{fmtINR(brsReport.add_unpresented_payments_minor)}</span></div>
                                            <div>Uncleared Deposits: <span className="font-mono">{fmtINR(brsReport.less_uncleared_deposits_minor)}</span></div>
                                        </div>
                                    )}
                                    <div className="space-y-2 max-h-60 overflow-y-auto">
                                        {bankStatementLines.map((l) => (
                                            <div key={l.id} className="flex items-center justify-between text-xs border-b border-slate-800 pb-2">
                                                <div>
                                                    <div className="font-medium text-slate-200">{l.narration}</div>
                                                    <div className="text-[11px] text-slate-500">{l.txn_date} · {l.reference_no ?? 'No Ref'} · {l.direction}</div>
                                                </div>
                                                <div className="text-right">
                                                    <div className={`font-mono ${l.direction === 'DEPOSIT' ? 'text-emerald-400' : 'text-rose-400'}`}>
                                                        {fmtINR(l.amount_minor)}
                                                    </div>
                                                    <span className="text-[10px] px-1.5 py-0.5 rounded bg-slate-800 text-slate-300">
                                                        {l.recon_status} ({l.match_confidence}%)
                                                    </span>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>

                                <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-4">
                                    <h2 className="font-semibold text-sm">India Multi-Currency FX Rates &amp; AS-11 Revaluation</h2>
                                    <div className="flex flex-wrap gap-2 text-xs">
                                        {fxSummary.latest_rates.map((r) => (
                                            <span key={`${r.from_currency}-${r.rate_date}`} className="px-2.5 py-1 rounded bg-slate-950 border border-slate-800 font-mono">
                                                1 {r.from_currency} = ₹{Number(r.rate).toFixed(2)} ({r.source})
                                            </span>
                                        ))}
                                    </div>
                                    <form onSubmit={submitFxRate} className="grid grid-cols-4 gap-2 text-xs">
                                        <select
                                            value={fxRateForm.from_currency}
                                            onChange={(e) => setFxRateForm((p) => ({ ...p, from_currency: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        >
                                            {fxSummary.currencies.filter((c) => !c.is_base).map((c) => (
                                                <option key={c.code} value={c.code}>{c.code}</option>
                                            ))}
                                        </select>
                                        <input
                                            type="date"
                                            value={fxRateForm.rate_date}
                                            onChange={(e) => setFxRateForm((p) => ({ ...p, rate_date: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                        <input
                                            type="text"
                                            value={fxRateForm.rate}
                                            onChange={(e) => setFxRateForm((p) => ({ ...p, rate: e.target.value }))}
                                            placeholder="Rate to INR"
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5 font-mono"
                                        />
                                        <button type="submit" className="rounded bg-sky-600 hover:bg-sky-500 text-white font-medium cursor-pointer">
                                            Save Rate
                                        </button>
                                    </form>
                                    <div className="flex items-center justify-between pt-2 border-t border-slate-800 text-xs">
                                        <span className="text-slate-400">Open Foreign Bills: {fxSummary.open_foreign_documents.length}</span>
                                        <button
                                            onClick={() =>
                                                router.post(
                                                    '/fx/revalue',
                                                    {
                                                        company_id: company.id,
                                                        branch_id: activeBranch.id,
                                                        financial_year_id: activeFy.id,
                                                        as_of_date: activeFy.start_date,
                                                    },
                                                    { preserveScroll: true }
                                                )
                                            }
                                            className="px-3 py-1.5 rounded bg-indigo-600 hover:bg-indigo-500 text-white font-medium cursor-pointer"
                                        >
                                            Run AS-11 MTM Revaluation
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <h2 className="font-semibold text-sm">Cheques &amp; Post-Dated Cheques (PDC Register)</h2>
                                    <form onSubmit={submitCheque} className="grid grid-cols-3 gap-2 text-xs">
                                        <select
                                            value={chequeForm.direction}
                                            onChange={(e) => setChequeForm((p) => ({ ...p, direction: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        >
                                            <option value="ISSUED">Issued</option>
                                            <option value="RECEIVED">Received</option>
                                        </select>
                                        <input
                                            type="text"
                                            required
                                            placeholder="Payee / Drawer"
                                            value={chequeForm.payee_or_drawer_name}
                                            onChange={(e) => setChequeForm((p) => ({ ...p, payee_or_drawer_name: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                        <input
                                            type="text"
                                            required
                                            placeholder="Amount ₹"
                                            value={chequeForm.amount}
                                            onChange={(e) => setChequeForm((p) => ({ ...p, amount: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5 font-mono"
                                        />
                                        <input
                                            type="date"
                                            value={chequeForm.cheque_date}
                                            onChange={(e) => setChequeForm((p) => ({ ...p, cheque_date: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                        <label className="flex items-center gap-1.5 text-slate-300">
                                            <input
                                                type="checkbox"
                                                checked={chequeForm.is_pdc}
                                                onChange={(e) => setChequeForm((p) => ({ ...p, is_pdc: e.target.checked }))}
                                            />
                                            PDC Hold
                                        </label>
                                        <button type="submit" className="rounded bg-emerald-600 hover:bg-emerald-500 text-white font-medium cursor-pointer">
                                            Record Cheque
                                        </button>
                                    </form>
                                    <div className="space-y-2">
                                        {cheques.map((c) => (
                                            <div key={c.id} className="flex items-center justify-between text-xs border-b border-slate-800 pb-2">
                                                <div>
                                                    <span className="font-mono text-emerald-300">#{c.cheque_no}</span> · {c.payee_or_drawer_name}
                                                    <div className="text-[11px] text-slate-500">{c.direction} · {c.cheque_date} · {c.status}</div>
                                                </div>
                                                <div className="flex items-center gap-2">
                                                    <span className="font-mono">{fmtINR(c.amount_minor)}</span>
                                                    {c.status === 'PDC_HOLD' && (
                                                        <button
                                                            onClick={() =>
                                                                router.post(
                                                                    `/cheques/${c.id}/clear`,
                                                                    { company_id: company.id, clear_date: c.cheque_date },
                                                                    { preserveScroll: true }
                                                                )
                                                            }
                                                            className="px-2 py-0.5 rounded bg-sky-700 hover:bg-sky-600 text-[11px] text-white cursor-pointer"
                                                        >
                                                            Clear PDC
                                                        </button>
                                                    )}
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>

                                <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <h2 className="font-semibold text-sm">Dynamic UPI QR &amp; Payment Links</h2>
                                    <form onSubmit={submitUpiQr} className="grid grid-cols-3 gap-2 text-xs">
                                        <input
                                            type="text"
                                            required
                                            placeholder="Amount ₹"
                                            value={upiForm.amount}
                                            onChange={(e) => setUpiForm((p) => ({ ...p, amount: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5 font-mono"
                                        />
                                        <input
                                            type="text"
                                            placeholder="Purpose Note"
                                            value={upiForm.purpose_note}
                                            onChange={(e) => setUpiForm((p) => ({ ...p, purpose_note: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                        <button type="submit" className="rounded bg-emerald-600 hover:bg-emerald-500 text-white font-medium cursor-pointer">
                                            Generate UPI QR URI
                                        </button>
                                    </form>
                                    <div className="space-y-2 max-h-60 overflow-y-auto">
                                        {upiRequests.map((u) => (
                                            <div key={u.id} className="p-2.5 rounded-lg bg-slate-950 border border-slate-800 text-xs space-y-1">
                                                <div className="flex justify-between font-medium">
                                                    <span className="text-sky-300 font-mono">{u.txn_ref}</span>
                                                    <span className="font-mono text-emerald-400">{fmtINR(u.amount_minor)} · {u.status}</span>
                                                </div>
                                                <div className="text-[11px] text-slate-400 break-all font-mono">{u.upi_uri}</div>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            </div>
                        </div>
                    )}

                    {activeTab === 'assets' && (
                        <div className="space-y-6">
                            <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Gross Block (Active)</div>
                                    <div className="text-xl font-semibold mt-1 text-emerald-400">
                                        {fmtINR(assetRegister.summary.gross_block_minor)}
                                    </div>
                                    <div className="text-[11px] text-slate-500 mt-1">
                                        Active Assets: {assetRegister.summary.active_assets_count} / {assetRegister.summary.total_assets_count}
                                    </div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Accumulated Depreciation (Books)</div>
                                    <div className="text-xl font-semibold mt-1 text-amber-400">
                                        {fmtINR(assetRegister.summary.accumulated_depreciation_minor)}
                                    </div>
                                    <div className="text-[11px] text-slate-500 mt-1">
                                        Impairment: {fmtINR(assetRegister.summary.impairment_loss_minor)}
                                    </div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Net Book Value (Books)</div>
                                    <div className="text-xl font-semibold mt-1 text-sky-400">
                                        {fmtINR(assetRegister.summary.net_book_value_minor)}
                                    </div>
                                    <div className="text-[11px] text-slate-500 mt-1">
                                        Companies Act SLM / WDV
                                    </div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Income Tax Act Closing WDV</div>
                                    <div className="text-xl font-semibold mt-1 text-indigo-400">
                                        {fmtINR(assetRegister.summary.it_act_closing_wdv_minor)}
                                    </div>
                                    <div className="text-[11px] text-slate-500 mt-1">
                                        IT Dep ({itDepSchedule.fy_code}): {fmtINR(itDepSchedule.total_it_act_depreciation_minor)}
                                    </div>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <form onSubmit={submitAsset} className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <h2 className="font-semibold text-sm">Capitalize / Register Fixed Asset</h2>
                                    <div className="grid grid-cols-2 gap-2 text-xs">
                                        <select
                                            value={assetForm.category_id}
                                            onChange={(e) => setAssetForm((p) => ({ ...p, category_id: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        >
                                            {assetRegister.categories.map((c) => (
                                                <option key={c.id} value={c.id}>{c.name} ({c.default_book_method})</option>
                                            ))}
                                        </select>
                                        <input
                                            type="text"
                                            required
                                            placeholder="Asset Code (FA-002)"
                                            value={assetForm.asset_code}
                                            onChange={(e) => setAssetForm((p) => ({ ...p, asset_code: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                        <input
                                            type="text"
                                            required
                                            placeholder="Asset Description"
                                            value={assetForm.name}
                                            onChange={(e) => setAssetForm((p) => ({ ...p, name: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                        <input
                                            type="text"
                                            required
                                            placeholder="Gross Cost ₹"
                                            value={assetForm.gross_cost}
                                            onChange={(e) => setAssetForm((p) => ({ ...p, gross_cost: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5 font-mono"
                                        />
                                        <input
                                            type="date"
                                            value={assetForm.put_to_use_date}
                                            onChange={(e) => setAssetForm((p) => ({ ...p, put_to_use_date: e.target.value, purchase_date: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                        <button type="submit" className="rounded bg-emerald-600 hover:bg-emerald-500 text-white font-medium cursor-pointer">
                                            Capitalize Asset
                                        </button>
                                    </div>
                                </form>

                                <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <div className="flex items-center justify-between">
                                        <h2 className="font-semibold text-sm">Run Books Depreciation &amp; IT Block Schedule</h2>
                                        <button
                                            onClick={() =>
                                                router.post(
                                                    '/fixed-assets/depreciate',
                                                    {
                                                        company_id: company.id,
                                                        financial_year_id: activeFy.id,
                                                        ...depPeriod,
                                                    },
                                                    { preserveScroll: true }
                                                )
                                            }
                                            className="px-3 py-1.5 rounded bg-indigo-600 hover:bg-indigo-500 text-xs font-medium text-white cursor-pointer"
                                        >
                                            Post Period Depreciation JV
                                        </button>
                                    </div>
                                    <div className="grid grid-cols-2 gap-2 text-xs">
                                        <input
                                            type="date"
                                            value={depPeriod.period_start}
                                            onChange={(e) => setDepPeriod((p) => ({ ...p, period_start: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                        <input
                                            type="date"
                                            value={depPeriod.period_end}
                                            onChange={(e) => setDepPeriod((p) => ({ ...p, period_end: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                    </div>
                                    <div className="space-y-1.5 text-xs border-t border-slate-800 pt-2">
                                        {itDepSchedule.blocks.map((b) => (
                                            <div key={b.block_name} className="flex justify-between">
                                                <span className="text-slate-300">{b.block_name}</span>
                                                <span className="font-mono">Tax Dep: {fmtINR(b.tax_depreciation_minor)} · WDV: {fmtINR(b.closing_wdv_minor)}</span>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            </div>

                            <div className="rounded-xl bg-slate-900 border border-slate-800 p-5">
                                <h2 className="font-semibold text-sm mb-3">Fixed Asset Register</h2>
                                <table className="w-full text-xs text-left">
                                    <thead className="text-slate-400 border-b border-slate-800">
                                        <tr>
                                            <th className="py-2">Code</th>
                                            <th>Asset Name</th>
                                            <th>Method</th>
                                            <th>Put To Use</th>
                                            <th className="text-right">Gross Cost</th>
                                            <th className="text-right">Accum Dep</th>
                                            <th className="text-right">Net Book Value</th>
                                            <th className="text-right">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-800">
                                        {assetRegister.assets.map((a) => (
                                            <tr key={a.id}>
                                                <td className="py-2 font-mono text-emerald-300">{a.asset_code}</td>
                                                <td>{a.name}</td>
                                                <td>{a.book_method}</td>
                                                <td>{a.put_to_use_date}</td>
                                                <td className="text-right font-mono">{fmtINR(a.gross_cost_minor)}</td>
                                                <td className="text-right font-mono text-amber-300">{fmtINR(a.accumulated_dep_book_minor)}</td>
                                                <td className="text-right font-mono text-sky-300">{fmtINR(a.net_book_value_minor)}</td>
                                                <td className="text-right">{a.status}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    {activeTab === 'payroll' && (
                        <div className="space-y-6">
                            <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Active Employees</div>
                                    <div className="text-xl font-semibold mt-1 text-emerald-400">
                                        {payrollSummary.summary.active_employees_count}
                                    </div>
                                    <div className="text-[11px] text-slate-500 mt-1">
                                        Monthly CTC Base: {fmtINR(payrollSummary.summary.monthly_ctc_total_minor)}
                                    </div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Latest Gross Payroll ({payrollSummary.summary.latest_period ?? 'N/A'})</div>
                                    <div className="text-xl font-semibold mt-1 text-sky-400">
                                        {fmtINR(payrollSummary.summary.latest_gross_minor)}
                                    </div>
                                    <div className="text-[11px] text-slate-500 mt-1">
                                        Employer PF/ESIC/Gratuity: {fmtINR(payrollSummary.summary.latest_employer_stat_minor)}
                                    </div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Latest Net Pay</div>
                                    <div className="text-xl font-semibold mt-1 text-emerald-300">
                                        {fmtINR(payrollSummary.summary.latest_net_pay_minor)}
                                    </div>
                                    <div className="text-[11px] text-slate-500 mt-1">
                                        Post-PF, ESIC, PT &amp; Sec 192 TDS
                                    </div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Payroll Runs</div>
                                    <div className="text-xl font-semibold mt-1 text-indigo-400">
                                        {payrollSummary.runs.length} Runs
                                    </div>
                                    <div className="text-[11px] text-slate-500 mt-1">
                                        Latest Status: {payrollSummary.runs[0]?.status ?? 'NONE'}
                                    </div>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <form onSubmit={submitEmployee} className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <h2 className="font-semibold text-sm">Onboard Employee &amp; Assign CTC</h2>
                                    <div className="grid grid-cols-3 gap-2 text-xs">
                                        <input
                                            type="text"
                                            required
                                            placeholder="Emp Code (EMP-003)"
                                            value={empForm.employee_code}
                                            onChange={(e) => setEmpForm((p) => ({ ...p, employee_code: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                        <input
                                            type="text"
                                            required
                                            placeholder="Full Name"
                                            value={empForm.full_name}
                                            onChange={(e) => setEmpForm((p) => ({ ...p, full_name: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                        <input
                                            type="text"
                                            required
                                            placeholder="Monthly Basic ₹"
                                            value={empForm.basic_monthly}
                                            onChange={(e) => setEmpForm((p) => ({ ...p, basic_monthly: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5 font-mono"
                                        />
                                        <input
                                            type="date"
                                            value={empForm.date_of_joining}
                                            onChange={(e) => setEmpForm((p) => ({ ...p, date_of_joining: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                        <select
                                            value={empForm.tax_regime}
                                            onChange={(e) => setEmpForm((p) => ({ ...p, tax_regime: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        >
                                            <option value="NEW">New Regime (FY26)</option>
                                            <option value="OLD">Old Regime</option>
                                        </select>
                                        <button type="submit" className="rounded bg-emerald-600 hover:bg-emerald-500 text-white font-medium cursor-pointer">
                                            Add Employee
                                        </button>
                                    </div>
                                </form>

                                <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <div className="flex items-center justify-between">
                                        <h2 className="font-semibold text-sm">Monthly Payroll Execution &amp; Bank Payout</h2>
                                        <button
                                            onClick={() =>
                                                router.post(
                                                    '/payroll/runs',
                                                    { company_id: company.id, financial_year_id: activeFy.id, ...payrollRunForm },
                                                    { preserveScroll: true }
                                                )
                                            }
                                            className="px-3 py-1.5 rounded bg-indigo-600 hover:bg-indigo-500 text-xs font-medium text-white cursor-pointer"
                                        >
                                            Run Payroll &amp; Post JV
                                        </button>
                                    </div>
                                    <div className="grid grid-cols-2 gap-2 text-xs">
                                        <input
                                            type="text"
                                            value={payrollRunForm.pay_period}
                                            onChange={(e) => setPayrollRunForm((p) => ({ ...p, pay_period: e.target.value }))}
                                            placeholder="YYYY-MM"
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5 font-mono"
                                        />
                                        <input
                                            type="date"
                                            value={payrollRunForm.run_date}
                                            onChange={(e) => setPayrollRunForm((p) => ({ ...p, run_date: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                    </div>
                                    <div className="space-y-1.5 text-xs border-t border-slate-800 pt-2">
                                        {payrollSummary.runs.map((r) => (
                                            <div key={r.id} className="flex items-center justify-between">
                                                <span>{r.run_no} ({r.pay_period}) · {r.employee_count} staff</span>
                                                <div className="flex items-center gap-2">
                                                    <span className="font-mono">{fmtINR(r.total_net_pay_minor)} · {r.status}</span>
                                                    {r.status === 'POSTED' && bankAccounts[0] && (
                                                        <button
                                                            onClick={() =>
                                                                router.post(
                                                                    `/payroll/runs/${r.id}/pay`,
                                                                    {
                                                                        company_id: company.id,
                                                                        bank_ledger_account_id: bankAccounts[0].account_id,
                                                                        payment_date: activeFy.start_date,
                                                                    },
                                                                    { preserveScroll: true }
                                                                )
                                                            }
                                                            className="px-2 py-0.5 rounded bg-emerald-700 hover:bg-emerald-600 text-[11px] text-white cursor-pointer"
                                                        >
                                                            Pay via Bank
                                                        </button>
                                                    )}
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            </div>

                            <div className="rounded-xl bg-slate-900 border border-slate-800 p-5">
                                <h2 className="font-semibold text-sm mb-3">Payslip Register (EPF / ESIC / PT / Sec 192 TDS)</h2>
                                <table className="w-full text-xs text-left">
                                    <thead className="text-slate-400 border-b border-slate-800">
                                        <tr>
                                            <th className="py-2">Period</th>
                                            <th>Employee</th>
                                            <th>Payable Days</th>
                                            <th className="text-right">Gross</th>
                                            <th className="text-right">PF (EE)</th>
                                            <th className="text-right">ESIC (EE)</th>
                                            <th className="text-right">PT</th>
                                            <th className="text-right">TDS 192</th>
                                            <th className="text-right">Net Pay</th>
                                            <th className="text-right">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-800">
                                        {payrollSummary.payslips.map((p) => (
                                            <tr key={p.id}>
                                                <td className="py-2 font-mono">{p.pay_period}</td>
                                                <td>{p.employee?.employee_code} — {p.employee?.full_name}</td>
                                                <td>{p.payable_days}</td>
                                                <td className="text-right font-mono">{fmtINR(p.gross_earnings_minor)}</td>
                                                <td className="text-right font-mono text-amber-300">{fmtINR(p.pf_employee_minor)}</td>
                                                <td className="text-right font-mono">{fmtINR(p.esic_employee_minor)}</td>
                                                <td className="text-right font-mono">{fmtINR(p.professional_tax_minor)}</td>
                                                <td className="text-right font-mono text-rose-300">{fmtINR(p.tds_192_minor)}</td>
                                                <td className="text-right font-mono text-emerald-400">{fmtINR(p.net_pay_minor)}</td>
                                                <td className="text-right">{p.payment_status}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    {activeTab === 'enterprise' && (
                        <div className="space-y-6">
                            <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Direct Cash Inflow / Outflow</div>
                                    <div className="text-lg font-semibold mt-1 text-emerald-400 font-mono">
                                        {fmtINR(enterpriseSummary.cash_flow_direct.net_direct_cash_flow_minor)}
                                    </div>
                                    <div className="text-[11px] text-slate-500 mt-1">
                                        In: {fmtINR(enterpriseSummary.cash_flow_direct.total_cash_receipts_minor)} · Out: {fmtINR(enterpriseSummary.cash_flow_direct.total_cash_payments_minor)}
                                    </div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">Funds Flow Working Capital Delta</div>
                                    <div className="text-lg font-semibold mt-1 text-sky-400 font-mono">
                                        {fmtINR(enterpriseSummary.funds_flow.net_working_capital_change_minor)}
                                    </div>
                                    <div className="text-[11px] text-slate-500 mt-1">
                                        Sources: {fmtINR(enterpriseSummary.funds_flow.sources_of_funds_minor)}
                                    </div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">RBAC Roles &amp; Print Studio</div>
                                    <div className="text-lg font-semibold mt-1 text-indigo-400">
                                        {enterpriseSummary.roles.length} Roles · {enterpriseSummary.print_templates.length} Templates
                                    </div>
                                    <div className="text-[11px] text-slate-500 mt-1">
                                        {enterpriseSummary.udfs.length} Active Custom UDFs
                                    </div>
                                </div>
                                <div className="p-4 rounded-xl bg-slate-900 border border-slate-800">
                                    <div className="text-xs text-slate-400">MySQL Backups &amp; Webhooks</div>
                                    <div className="text-lg font-semibold mt-1 text-emerald-300">
                                        {enterpriseSummary.backups.length} Backups · {enterpriseSummary.webhooks.length} Hooks
                                    </div>
                                    <div className="text-[11px] text-slate-500 mt-1">
                                        Latest: {enterpriseSummary.backups[0]?.status ?? 'NONE'}
                                    </div>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                    <h2 className="font-semibold text-sm">RBAC Roles, Maker-Checker &amp; Print Studio</h2>
                                    <div className="flex flex-wrap gap-1.5 text-xs">
                                        {enterpriseSummary.roles.map((r) => (
                                            <span key={r.id} className="px-2 py-1 rounded bg-slate-950 border border-slate-800">
                                                {r.role_code} ({r.permissions_json.length} perms)
                                            </span>
                                        ))}
                                    </div>
                                    <div className="flex flex-wrap gap-2 pt-2 border-t border-slate-800 text-xs">
                                        {documents[0] && (
                                            <button
                                                onClick={() => openDocumentPrintPreview(documents[0].id)}
                                                className="px-3 py-1.5 rounded bg-sky-600 hover:bg-sky-500 text-white cursor-pointer"
                                            >
                                                Preview A4 Print ({documents[0].doc_no})
                                            </button>
                                        )}
                                        <a
                                            href="/api/v1/openapi.json"
                                            target="_blank"
                                            className="px-3 py-1.5 rounded bg-slate-800 hover:bg-slate-700 text-slate-200"
                                        >
                                            OpenAPI 3.1 JSON Spec
                                        </a>
                                    </div>
                                    <form onSubmit={submitUdf} className="grid grid-cols-3 gap-2 text-xs pt-2 border-t border-slate-800">
                                        <input
                                            type="text"
                                            required
                                            placeholder="UDF key (e.g. eway_ref)"
                                            value={udfForm.field_key}
                                            onChange={(e) => setUdfForm((p) => ({ ...p, field_key: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                        <input
                                            type="text"
                                            required
                                            placeholder="Display Label"
                                            value={udfForm.label}
                                            onChange={(e) => setUdfForm((p) => ({ ...p, label: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                        <button type="submit" className="rounded bg-emerald-600 hover:bg-emerald-500 text-white font-medium cursor-pointer">
                                            Add Custom UDF
                                        </button>
                                    </form>
                                </div>

                                <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <h2 className="font-semibold text-sm">Multi-Cloud Backup (Google Drive, OneDrive, Dropbox, S3, WebDAV &amp; Local)</h2>
                                            <p className="text-[11px] text-slate-400">Select destinations below and export JSON Bundle or MySQL SQL Dump with optional AES-256 encryption.</p>
                                        </div>
                                        <button
                                            onClick={submitMultiBackup}
                                            className="px-3 py-1.5 rounded bg-indigo-600 hover:bg-indigo-500 text-xs font-medium text-white cursor-pointer"
                                        >
                                            Backup Now ({selectedDestIds.length || 1} Targets)
                                        </button>
                                    </div>

                                    <div className="grid grid-cols-2 md:grid-cols-4 gap-2 text-xs">
                                        {enterpriseSummary.backup_destinations.map((d) => (
                                            <label
                                                key={d.id}
                                                className={`flex items-start gap-2 p-2 rounded-lg border cursor-pointer ${
                                                    selectedDestIds.includes(d.id)
                                                        ? 'bg-emerald-950/30 border-emerald-700 text-slate-100'
                                                        : 'bg-slate-950 border-slate-800 text-slate-400'
                                                }`}
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={selectedDestIds.includes(d.id)}
                                                    onChange={() => toggleBackupDest(d.id)}
                                                    className="mt-0.5"
                                                />
                                                <div>
                                                    <div className="font-medium text-[11px]">{d.name}</div>
                                                    <div className="text-[10px] text-slate-400">{d.provider_type} · {d.schedule_cron}</div>
                                                </div>
                                            </label>
                                        ))}
                                    </div>

                                    <div className="grid grid-cols-2 gap-2 text-xs">
                                        <select
                                            value={backupFormat}
                                            onChange={(e) => setBackupFormat(e.target.value as 'JSON_BUNDLE' | 'SQL_DUMP')}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        >
                                            <option value="JSON_BUNDLE">JSON Snapshot Bundle (.json)</option>
                                            <option value="SQL_DUMP">MySQL Dump Script (.sql)</option>
                                        </select>
                                        <input
                                            type="password"
                                            placeholder="Optional AES-256 Passphrase"
                                            value={backupPassphrase}
                                            onChange={(e) => setBackupPassphrase(e.target.value)}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                    </div>

                                    <form onSubmit={submitBackupDestination} className="grid grid-cols-3 gap-2 text-xs pt-2 border-t border-slate-800">
                                        <select
                                            value={destForm.provider_type}
                                            onChange={(e) => setDestForm((p) => ({ ...p, provider_type: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        >
                                            {enterpriseSummary.backup_providers.map((p) => (
                                                <option key={p.code} value={p.code}>{p.name}</option>
                                            ))}
                                        </select>
                                        <input
                                            type="text"
                                            required
                                            placeholder="Target Name (e.g. Corp Drive)"
                                            value={destForm.name}
                                            onChange={(e) => setDestForm((p) => ({ ...p, name: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                        <input
                                            type="text"
                                            placeholder="Folder ID / Bucket / Path"
                                            value={destForm.folder_or_bucket}
                                            onChange={(e) => setDestForm((p) => ({ ...p, folder_or_bucket: e.target.value }))}
                                            className="rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                        <input
                                            type="text"
                                            placeholder="OAuth Token / S3 Key / Endpoint"
                                            value={destForm.access_token}
                                            onChange={(e) => setDestForm((p) => ({ ...p, access_token: e.target.value }))}
                                            className="col-span-2 rounded bg-slate-950 border border-slate-700 px-2 py-1.5"
                                        />
                                        <button type="submit" className="rounded bg-sky-600 hover:bg-sky-500 text-white font-medium cursor-pointer">
                                            Add Cloud Target
                                        </button>
                                    </form>

                                    <div className="space-y-1 text-xs max-h-36 overflow-y-auto">
                                        {enterpriseSummary.backups.map((b) => (
                                            <div key={b.id} className="flex items-center justify-between font-mono border-b border-slate-800 pb-1">
                                                <span className="text-emerald-300">
                                                    {b.backup_no} <span className="text-sky-400">[{b.provider_type}]</span>
                                                </span>
                                                <div className="flex items-center gap-2 text-slate-400">
                                                    <span>{b.format}{b.is_encrypted ? '🔒' : ''} · {b.sync_status}</span>
                                                    <a
                                                        href={`/api/v1/companies/${company.id}/backups/${b.id}/download`}
                                                        className="text-emerald-400 hover:underline"
                                                    >
                                                        Download
                                                    </a>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                    <form onSubmit={submitTallyXml} className="space-y-2 pt-2 border-t border-slate-800 text-xs">
                                        <textarea
                                            rows={3}
                                            required
                                            placeholder="Paste TallyPrime XML (<ENVELOPE>...</ENVELOPE>) to migrate ledgers & vouchers"
                                            value={tallyXmlText}
                                            onChange={(e) => setTallyXmlText(e.target.value)}
                                            className="w-full rounded bg-slate-950 border border-slate-700 p-2 font-mono text-[11px]"
                                        />
                                        <button type="submit" className="px-3 py-1.5 rounded bg-emerald-600 hover:bg-emerald-500 text-white font-medium cursor-pointer">
                                            Import Tally XML
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    )}

                    {activeTab === 'voucher' && (
                        <div className="max-w-4xl rounded-xl bg-slate-900 border border-slate-800 p-6 space-y-5">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h2 className="text-lg font-semibold">Double-Entry Voucher Entry</h2>
                                    <p className="text-xs text-slate-400">
                                        F4 Contra · F5 Payment · F6 Receipt · F7 Journal · F8 Sales · F9 Purchase · Ctrl+A Post
                                    </p>
                                </div>
                                <div className="flex gap-1.5 flex-wrap">
                                    {['CONTRA', 'PAYMENT', 'RECEIPT', 'JOURNAL', 'SALES', 'PURCHASE'].map((t) => (
                                        <button
                                            key={t}
                                            onClick={() => setVoucherType(t)}
                                            className={`px-2.5 py-1 rounded text-xs font-medium cursor-pointer ${
                                                voucherType === t
                                                    ? 'bg-emerald-600 text-white'
                                                    : 'bg-slate-800 text-slate-300 hover:bg-slate-700'
                                            }`}
                                        >
                                            {t}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div>
                                    <label className="text-xs text-slate-400 block mb-1">Voucher Date</label>
                                    <input
                                        type="date"
                                        value={voucherDate}
                                        onChange={(e) => setVoucherDate(e.target.value)}
                                        className="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
                                    />
                                </div>
                                <div className="md:col-span-2">
                                    <label className="text-xs text-slate-400 block mb-1">Narration</label>
                                    <input
                                        type="text"
                                        value={narration}
                                        onChange={(e) => setNarration(e.target.value)}
                                        placeholder="Enter transaction narration..."
                                        className="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
                                    />
                                </div>
                            </div>

                            <div className="space-y-2">
                                {lines.map((line, idx) => (
                                    <div key={idx} className="grid grid-cols-12 gap-2 items-center">
                                        <select
                                            value={line.entry_type}
                                            onChange={(e) => {
                                                const val = e.target.value as 'DR' | 'CR';
                                                setLines((prev) => prev.map((r, i) => (i === idx ? { ...r, entry_type: val } : r)));
                                            }}
                                            className="col-span-2 rounded-lg bg-slate-950 border border-slate-700 px-2 py-2 text-sm font-medium"
                                        >
                                            <option value="DR">Dr</option>
                                            <option value="CR">Cr</option>
                                        </select>
                                        <select
                                            value={line.account_id}
                                            onChange={(e) => {
                                                const val = e.target.value;
                                                setLines((prev) => prev.map((r, i) => (i === idx ? { ...r, account_id: val } : r)));
                                            }}
                                            className="col-span-6 rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
                                        >
                                            {accounts.map((a) => (
                                                <option key={a.id} value={a.id}>
                                                    {a.code} — {a.name}
                                                </option>
                                            ))}
                                        </select>
                                        <input
                                            type="text"
                                            value={line.amount}
                                            onChange={(e) => {
                                                const val = e.target.value;
                                                setLines((prev) => prev.map((r, i) => (i === idx ? { ...r, amount: val } : r)));
                                            }}
                                            placeholder="0.00"
                                            className="col-span-3 rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm text-right font-mono"
                                        />
                                        <button
                                            onClick={() => lines.length > 2 && setLines((p) => p.filter((_, i) => i !== idx))}
                                            className="col-span-1 flex justify-center text-slate-500 hover:text-rose-400 cursor-pointer"
                                            title="Remove line"
                                        >
                                            <Trash2 className="w-4 h-4" />
                                        </button>
                                    </div>
                                ))}
                            </div>

                            <div className="flex flex-wrap items-center justify-between pt-3 border-t border-slate-800 gap-3">
                                <button
                                    onClick={() =>
                                        setLines((p) => [...p, { account_id: String(accounts[0]?.id ?? ''), entry_type: 'CR', amount: '' }])
                                    }
                                    className="text-xs px-3 py-1.5 rounded bg-slate-800 hover:bg-slate-700 cursor-pointer"
                                >
                                    + Add Line
                                </button>

                                <div className="flex items-center gap-4 text-sm font-mono">
                                    <span>Dr: {fmtINR(totals.dr)}</span>
                                    <span>Cr: {fmtINR(totals.cr)}</span>
                                    <span className={totals.diff === 0 && totals.dr > 0 ? 'text-emerald-400' : 'text-amber-400'}>
                                        Diff: {fmtINR(totals.diff)}
                                    </span>
                                    <button
                                        disabled={totals.dr <= 0 || totals.diff !== 0}
                                        onClick={submitVoucher}
                                        className="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 disabled:opacity-40 text-white font-sans text-sm font-medium cursor-pointer"
                                    >
                                        Post Voucher (Ctrl+A)
                                    </button>
                                </div>
                            </div>
                        </div>
                    )}

                    {activeTab === 'daybook' && (
                        <div className="rounded-xl bg-slate-900 border border-slate-800 p-5">
                            <h2 className="font-semibold mb-4">Day Book</h2>
                            <table className="w-full text-sm text-left">
                                <thead className="text-xs text-slate-400 border-b border-slate-800">
                                    <tr>
                                        <th className="py-2">Date</th>
                                        <th>Voucher No</th>
                                        <th>Type</th>
                                        <th>Narration</th>
                                        <th className="text-right">Debit Total</th>
                                        <th className="text-right">Status</th>
                                        <th className="text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-800">
                                    {dayBook.map((v) => (
                                        <tr key={v.id}>
                                            <td className="py-2.5">{v.voucher_date}</td>
                                            <td className="font-mono text-xs text-emerald-300">{v.voucher_no}</td>
                                            <td>{v.voucher_type}</td>
                                            <td className="text-slate-400">{v.narration}</td>
                                            <td className="text-right font-mono">{fmtINR(v.total_dr_minor)}</td>
                                            <td className="text-right">{v.status}</td>
                                            <td className="text-right">
                                                {v.status === 'POSTED' && (
                                                    <button
                                                        onClick={() => router.post(`/vouchers/${v.id}/reverse`, { company_id: company.id })}
                                                        className="inline-flex items-center gap-1 text-xs text-amber-300 hover:underline cursor-pointer"
                                                    >
                                                        <RotateCcw className="w-3 h-3" /> Reverse
                                                    </button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {activeTab === 'trial' && (
                        <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-4">
                            <div className="flex items-center justify-between">
                                <h2 className="font-semibold">Trial Balance</h2>
                                <span className="text-xs px-2.5 py-1 rounded bg-emerald-500/15 text-emerald-300">
                                    {trialBalance.is_balanced ? 'Balanced (Diff ₹0.00)' : 'Unbalanced'}
                                </span>
                            </div>
                            <table className="w-full text-sm text-left">
                                <thead className="text-xs text-slate-400 border-b border-slate-800">
                                    <tr>
                                        <th className="py-2">Code</th>
                                        <th>Ledger</th>
                                        <th>Group</th>
                                        <th className="text-right">Period Dr</th>
                                        <th className="text-right">Period Cr</th>
                                        <th className="text-right">Closing Dr</th>
                                        <th className="text-right">Closing Cr</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-800">
                                    {trialBalance.accounts.map((a) => (
                                        <tr key={a.account_id}>
                                            <td className="py-2 font-mono text-xs text-slate-400">{a.code}</td>
                                            <td>
                                                <button
                                                    onClick={() => openLedgerDrillDown(a.account_id, `${a.code} — ${a.name}`)}
                                                    className="text-left text-sky-300 hover:underline cursor-pointer"
                                                >
                                                    {a.name}
                                                </button>
                                            </td>
                                            <td className="text-slate-400">{a.group_name}</td>
                                            <td className="text-right font-mono">{fmtINR(a.period_dr_minor)}</td>
                                            <td className="text-right font-mono">{fmtINR(a.period_cr_minor)}</td>
                                            <td className="text-right font-mono">{fmtINR(a.closing_dr_minor)}</td>
                                            <td className="text-right font-mono">{fmtINR(a.closing_cr_minor)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot className="border-t-2 border-slate-700 font-semibold font-mono">
                                    <tr>
                                        <td colSpan={3} className="py-2 font-sans">Totals</td>
                                        <td className="text-right">{fmtINR(trialBalance.totals.period_dr_minor)}</td>
                                        <td className="text-right">{fmtINR(trialBalance.totals.period_cr_minor)}</td>
                                        <td className="text-right">{fmtINR(trialBalance.totals.closing_dr_minor)}</td>
                                        <td className="text-right">{fmtINR(trialBalance.totals.closing_cr_minor)}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    )}

                    {activeTab === 'pnl' && (
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                <h3 className="font-semibold text-rose-300">Expenses (Direct & Indirect)</h3>
                                {[...profitAndLoss.trading.direct_expenses, ...profitAndLoss.indirect.indirect_expenses].map((e) => (
                                    <div key={e.code} className="flex justify-between text-sm border-b border-slate-800/70 pb-1.5">
                                        <span>{e.name}</span>
                                        <span className="font-mono">{fmtINR(e.amount_minor)}</span>
                                    </div>
                                ))}
                                <div className="flex justify-between font-semibold pt-2 text-emerald-400">
                                    <span>Gross Profit</span>
                                    <span className="font-mono">{fmtINR(profitAndLoss.trading.gross_profit_minor)}</span>
                                </div>
                                <div className="flex justify-between font-semibold text-sky-400">
                                    <span>Net Profit</span>
                                    <span className="font-mono">{fmtINR(profitAndLoss.net_profit_minor)}</span>
                                </div>
                            </div>

                            <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                <h3 className="font-semibold text-emerald-300">Income (Direct & Indirect)</h3>
                                {[...profitAndLoss.trading.direct_incomes, ...profitAndLoss.indirect.indirect_incomes].map((inc) => (
                                    <div key={inc.code} className="flex justify-between text-sm border-b border-slate-800/70 pb-1.5">
                                        <span>{inc.name}</span>
                                        <span className="font-mono">{fmtINR(inc.amount_minor)}</span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    {activeTab === 'bs' && (
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                <h3 className="font-semibold text-amber-300">Liabilities & Equity</h3>
                                {[...balanceSheet.equity, ...balanceSheet.liabilities].map((item, idx) => (
                                    <div key={idx} className="flex justify-between text-sm border-b border-slate-800/70 pb-1.5">
                                        <span>{item.name}</span>
                                        <span className="font-mono">{fmtINR(item.amount_minor)}</span>
                                    </div>
                                ))}
                                <div className="flex justify-between font-semibold pt-2 border-t border-slate-700">
                                    <span>Total Liabilities & Equity</span>
                                    <span className="font-mono">{fmtINR(balanceSheet.total_liabilities_and_equity_minor)}</span>
                                </div>
                            </div>

                            <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                                <h3 className="font-semibold text-emerald-300">Assets</h3>
                                {balanceSheet.assets.map((item, idx) => (
                                    <div key={idx} className="flex justify-between text-sm border-b border-slate-800/70 pb-1.5">
                                        <span>{item.name}</span>
                                        <span className="font-mono">{fmtINR(item.amount_minor)}</span>
                                    </div>
                                ))}
                                <div className="flex justify-between font-semibold pt-2 border-t border-slate-700">
                                    <span>Total Assets (Diff: {fmtINR(balanceSheet.difference_minor)})</span>
                                    <span className="font-mono">{fmtINR(balanceSheet.total_assets_minor)}</span>
                                </div>
                            </div>
                        </div>
                    )}

                    {activeTab === 'coa' && (
                        <div className="rounded-xl bg-slate-900 border border-slate-800 p-5">
                            <h2 className="font-semibold mb-4">Chart of Accounts ({accounts.length} Ledgers · {groups.length} Tally Groups)</h2>
                            <table className="w-full text-sm text-left">
                                <thead className="text-xs text-slate-400 border-b border-slate-800">
                                    <tr>
                                        <th className="py-2">Code</th>
                                        <th>Name</th>
                                        <th>Group</th>
                                        <th>Root</th>
                                        <th>Normal</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-800">
                                    {accounts.map((a) => (
                                        <tr key={a.id}>
                                            <td className="py-2 font-mono text-xs text-emerald-300">{a.code}</td>
                                            <td>{a.name}</td>
                                            <td className="text-slate-400">{a.group?.name}</td>
                                            <td>{a.group?.root_type}</td>
                                            <td>{a.normal_balance}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {activeTab === 'audit' && (
                        <div className="rounded-xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                            <div className="flex items-center justify-between">
                                <h2 className="font-semibold">MCA Non-Deletable Edit Log</h2>
                                <span className="text-xs text-emerald-300">{auditVerification.message}</span>
                            </div>
                            <table className="w-full text-xs text-left">
                                <thead className="text-slate-400 border-b border-slate-800">
                                    <tr>
                                        <th className="py-2">Timestamp (UTC)</th>
                                        <th>Entity</th>
                                        <th>Action</th>
                                        <th>Actor</th>
                                        <th>Before → After Diff &amp; SHA-256 Chain</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-800">
                                    {auditDiffs.map((l) => (
                                        <tr key={l.id}>
                                            <td className="py-2 font-mono">{l.created_at}</td>
                                            <td>{l.entity_type} #{l.entity_id}</td>
                                            <td className="text-emerald-300">{l.action}</td>
                                            <td>{l.actor}</td>
                                            <td className="font-mono text-slate-400">
                                                <div>{l.entry_hash.slice(0, 18)}…</div>
                                                {l.changes.slice(0, 2).map((c) => (
                                                    <div key={c.field} className="text-[10px] text-slate-300">
                                                        {c.field}: {String(c.before ?? 'null')} → {String(c.after ?? 'null')}
                                                    </div>
                                                ))}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </main>
            </div>

            {/* Tally Alt+G / Ctrl+K Go To Command Palette */}
            {paletteOpen && (
                <div className="fixed inset-0 bg-black/70 flex items-start justify-center pt-24 z-50">
                    <div className="w-full max-w-md rounded-xl bg-slate-900 border border-slate-700 shadow-2xl overflow-hidden">
                        <input
                            autoFocus
                            value={paletteQuery}
                            onChange={(e) => setPaletteQuery(e.target.value)}
                            placeholder="Go To report, party, pipeline, or ledger..."
                            className="w-full px-4 py-3 bg-slate-950 border-b border-slate-800 text-sm outline-none"
                        />
                        <div className="p-2 max-h-72 overflow-auto">
                            {filteredPalette.map((item) => (
                                <button
                                    key={item.key}
                                    onClick={() => {
                                        setActiveTab(item.key);
                                        setPaletteOpen(false);
                                    }}
                                    className="w-full flex items-center justify-between px-3 py-2 rounded-lg text-sm hover:bg-slate-800 text-left cursor-pointer"
                                >
                                    <span className="flex items-center gap-2">
                                        {item.icon}
                                        {item.label}
                                    </span>
                                    {item.shortcut && <span className="text-xs text-slate-400">{item.shortcut}</span>}
                                </button>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {/* Tally Alt+C Quick Create Ledger Modal */}
            {quickLedgerOpen && (
                <div className="fixed inset-0 bg-black/70 flex items-center justify-center z-50">
                    <form
                        onSubmit={submitQuickLedger}
                        className="w-full max-w-md rounded-xl bg-slate-900 border border-slate-700 p-5 space-y-4"
                    >
                        <h3 className="font-semibold">Quick Create Ledger (Alt+C)</h3>
                        <div>
                            <label className="text-xs text-slate-400 block mb-1">Account Group</label>
                            <select
                                value={newLedger.group_id}
                                onChange={(e) => setNewLedger((p) => ({ ...p, group_id: e.target.value }))}
                                className="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
                            >
                                {groups.map((g) => (
                                    <option key={g.id} value={g.id}>
                                        {g.name} ({g.root_type})
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div>
                            <label className="text-xs text-slate-400 block mb-1">Ledger Code</label>
                            <input
                                required
                                value={newLedger.code}
                                onChange={(e) => setNewLedger((p) => ({ ...p, code: e.target.value }))}
                                placeholder="e.g. EXP-099"
                                className="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
                            />
                        </div>
                        <div>
                            <label className="text-xs text-slate-400 block mb-1">Ledger Name</label>
                            <input
                                required
                                value={newLedger.name}
                                onChange={(e) => setNewLedger((p) => ({ ...p, name: e.target.value }))}
                                placeholder="e.g. Cloud Hosting Charges"
                                className="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
                            />
                        </div>
                        <div className="flex justify-end gap-2">
                            <button
                                type="button"
                                onClick={() => setQuickLedgerOpen(false)}
                                className="px-3 py-1.5 rounded bg-slate-800 text-sm cursor-pointer"
                            >
                                Cancel
                            </button>
                            <button type="submit" className="px-4 py-1.5 rounded bg-emerald-600 text-sm text-white cursor-pointer">
                                Create Ledger
                            </button>
                        </div>
                    </form>
                </div>
            )}

            {drillModal && (
                <div className="fixed inset-0 bg-black/70 flex items-center justify-center z-50 p-4">
                    <div className="w-full max-w-3xl rounded-xl bg-slate-900 border border-slate-700 p-5 space-y-4 max-h-[80vh] overflow-y-auto">
                        <div className="flex justify-between items-center">
                            <h3 className="font-semibold text-sm">Ledger Drill-Down: {drillModal.title}</h3>
                            <button onClick={() => setDrillModal(null)} className="px-2 py-1 rounded bg-slate-800 text-xs cursor-pointer">
                                Close
                            </button>
                        </div>
                        <table className="w-full text-xs text-left">
                            <thead className="text-slate-400 border-b border-slate-800">
                                <tr>
                                    <th className="py-1.5">Date</th>
                                    <th>Voucher</th>
                                    <th>Narration</th>
                                    <th className="text-right">Dr</th>
                                    <th className="text-right">Cr</th>
                                    <th className="text-right">Balance</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-800">
                                {drillModal.entries.map((e, i) => (
                                    <tr key={i}>
                                        <td className="py-1.5">{e.voucher_date}</td>
                                        <td className="font-mono text-emerald-300">{e.voucher_no}</td>
                                        <td className="text-slate-300">{e.narration}</td>
                                        <td className="text-right font-mono">{fmtINR(e.dr_minor)}</td>
                                        <td className="text-right font-mono">{fmtINR(e.cr_minor)}</td>
                                        <td className="text-right font-mono">{fmtINR(e.running_balance_minor)} {e.running_side}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}

            {printHtmlPreview && (
                <div className="fixed inset-0 bg-black/70 flex items-center justify-center z-50 p-4">
                    <div className="w-full max-w-3xl rounded-xl bg-white text-slate-900 p-4 space-y-3">
                        <div className="flex justify-between items-center border-b pb-2">
                            <span className="font-semibold text-sm">Print Studio Preview</span>
                            <button onClick={() => setPrintHtmlPreview(null)} className="px-3 py-1 rounded bg-slate-200 text-xs cursor-pointer">
                                Close
                            </button>
                        </div>
                        <iframe srcDoc={printHtmlPreview} className="w-full h-96 border rounded" title="Print Preview" />
                    </div>
                </div>
            )}
        </div>
    );
}
