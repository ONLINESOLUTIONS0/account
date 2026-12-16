# LedgerCraft — Enterprise Accounting & ERP Architecture v2.0 (Laravel + MySQL Edition)

**Grounded in:** [RESEARCH.md](./RESEARCH.md)  
**Benchmark Synthesis ("Nichoḍ"):** Unifies **TallyPrime** (zero-mouse keyboard velocity, 29-group COA, bill-by-bill, cost centres, MCA Edit Log, Connected GST/IMS), **Zoho Books** (SaaS workflows, client/vendor portals, REST/webhooks, AI assistant), **BUSY & Marg ERP** (multi-branch/multi-GSTIN governance, rack/bin inventory, batch/expiry/serials, trade schemes & claims, POS counters, GSTR-2A/2B matching), **Vyapar / myBillBook / Khatabook** (offline-first retail POS continuity, OCR bill capture, WhatsApp-first invoicing & UPI collections), **QuickBooks / Xero / AI-Native Engines** (continuous close, smart bank matching, 3-way PO-GRN-Bill verification, anomaly detection, cohort cash-flow forecasting), and **NetSuite / Odoo / ERPNext / SAP B1** (intercompany consolidation, landed cost allocation, Ind AS 115 deferred revenue schedules, multi-level BOM & MRP netting).

---

## 1. Technology Stack & Architectural Paradigm

| Layer | Implemented Baseline (Phases 0–8) | Target v2 Production & Scale Extensions (Phases 9–12) |
| :--- | :--- | :--- |
| **Backend Core** | **Laravel 13 (`^13.17`) / PHP 8.3 (`8.3.37`)** Modular Monolith (`app/Domains/*`, 118 files across 9 domains) | Expanded to **11 Domains**: adding `Consolidation` and `Intelligence`, plus DPI/FinTech Adapters in `Integrations` |
| **Database Engine** | **MySQL 8.4 (`8.4.9`, InnoDB, `utf8mb4_unicode_ci`)**, strict SQL mode, `FOR UPDATE` locking, MySQL triggers (`20` migrations) | Hardened `ROW` binlog, IST (`+05:30`) NTP sync, at-rest volume/TDE encryption, optional **DB/Schema-per-Tenant** resolver |
| **Monetary Math** | `App\Support\Money` (`BIGINT` minor units, `bcmath` precision, deterministic `ROUND_HALF_UP`, Indian formatting) | Extended for multi-entity currency translation (BS closing rate, P&L average rate, CTA reserve) |
| **Frontend & UX** | **Inertia.js (`^3.8` / `@inertiajs/react ^3.11`) + React 19 (`^19.3.1`) + TypeScript (`^5.8`) + Tailwind CSS 4** (currently monolithic `Dashboard.tsx`, 3,183 lines) | **Dual-Mode Code-Split Inertia Pages** (`< 150ms`): **Simple Mode** (zero-jargon 4-action home, EN/HI/Hinglish, guided wizards, auto-accounting) $\leftrightarrow$ **Pro Mode** (`Alt+G`, `F4–F9`, `Alt+C`) + **Offline POS PWA** |
| **Auth & Security** | `laravel/sanctum` installed; domain `RbacAndApprovalService` present (not yet enforced on routes) | **Mandatory `auth:sanctum` / session auth**, `TenantScopeMiddleware`, `EnsureRbacPermission` HTTP guard, DPDP PII pseudonymization |
| **Async & Workers** | Laravel Queue (`database` default in `.env.example`), Scheduler | **Redis + Laravel Horizon** queues (AI OCR, 3-way matching, GSP/IMS sync, AA bank feeds, WhatsApp dispatch, webhooks, backups) |
| **Exports & Printing** | HTML `PrintTemplate` renderer, JSON/CSV/Tally XML services | **Browsershot / Playwright PDF microservice** (A4/A5 GST invoices, payslips) + ESC/POS 58mm/80mm thermal bridge |
| **Deployment** | None yet (`Dockerfile`, Compose, CI/CD absent) | **Docker Compose / Container Stack** (Nginx + PHP-FPM + MySQL 8.4 + Redis + Horizon + Scheduler) + GitHub Actions CI/CD |

---

## 2. Non-Negotiable Accounting, Statutory & Security Invariants

1. **Append-Only Immutable Financial Ledger (Database-Enforced):**
   - Posted `vouchers` and `ledger_entries` are **never updated or deleted**; corrections use **Reversing Vouchers** (`reverses_voucher_id` / `reversed_by_voucher_id`) swapping Dr/Cr legs.
   - **Two-Phase Posting (`DB::transaction()`):**
     1. Insert `vouchers` row (`status = 'DRAFT'`) + insert all `ledger_entries` legs.
     2. `UPDATE vouchers SET status = 'POSTED', posted_at = NOW() WHERE id = ?`.
   - **MySQL 8.4 Triggers** (`2026_01_01_000040_create_ledger_immutability_triggers.php`):
     - `trg_vouchers_before_update` & `trg_vouchers_before_delete` enforce >= 2 legs, $\sum \text{Dr} = \sum \text{Cr} > 0$, allow `POSTED` $\rightarrow$ `REVERSED` only with immutable header fields preserved, and block deletes/edits on `REVERSED`/`CANCELLED`.
     - `trg_ledger_entries_before_insert`, `trg_ledger_entries_before_update`, `trg_ledger_entries_before_delete` block all mutations on finalized vouchers.
     - `trg_audit_logs_before_update` & `trg_audit_logs_before_delete` make `audit_logs` permanently append-only.
2. **Exact Monetary Precision (Zero Float):**
   - Ledger amounts stored as MySQL `BIGINT` minor units (`amount_minor`, `base_amount_minor`).
   - Quantities, tax rates, and FX rates stored as `DECIMAL(18, 6)` and processed via `bcmath` before deterministic `ROUND_HALF_UP`.
3. **Concurrency & Sequence Safety:**
   - `voucher_series` sequence increments, `stock_cost_lots` (FIFO consumption), and offline POS batch sequence blocks use `SELECT ... FOR UPDATE` inside `DB::transaction()` plus `idempotency_key` deduplication.
4. **MCA Rule 11(g) Tamper-Evident Audit Chain:**
   - `audit_logs` captures `actor`, `ip_address`, `action`, `entity_type`, `entity_id`, `before_json`, `after_json`, and SHA-256 hash chaining (`prev_hash` $\rightarrow$ `entry_hash`).
   - Application MySQL runtime user is denied `DROP`, `ALTER`, and `DELETE` privileges on `vouchers`, `ledger_entries`, and `audit_logs`.
5. **DPDP Act 2023 & CERT-In Compliance (Target Phase 9):**
   - **Erasure vs. 8-Year Books Retention:** Personal data (customer/employee PII) requested for erasure under DPDP is **pseudonymized / cryptographically shredded** in a separate PII vault or masked fields **without mutating posted voucher/ledger financial totals**, preserving MCA Rule 11(g) & hash-chain integrity.
   - **CERT-In Logging:** Host, PHP, MySQL, and SIEM log streams synchronize to **IST (`UTC+05:30`)** via NTP, retaining structured access/admin/export events.

---

## 3. Target System Architecture (End-to-End Blueprint)

```mermaid
flowchart TB
    subgraph Clients["Hybrid Clients (Code-Split Inertia SPA + Offline PWA + Portals)"]
        WebApp["Dual-Mode Inertia React/TS UI<br/>(Simple Zero-Jargon Mode & Pro Alt+G/F4-F9)"]
        PosPwa["Offline-First POS PWA<br/>(IndexedDB + Barcode + Thermal)"]
        Portal["Customer / Vendor Portal & UPI Links"]
    end

    subgraph Security["HTTP Gateway & Tenant Security Layer (Phase 9)"]
        Auth["Sanctum Token / Session Auth + Rate Limiter"]
        Scope["TenantScopeMiddleware + EnsureRbacPermission"]
        Idemp["IdempotencyKeyMiddleware (POS / API / Webhooks)"]
    end

    subgraph Domains["Laravel 13 Modular Domains (app/Domains/*)"]
        Core["Organization + Accounting + Consolidation<br/>(COA, Vouchers, Intercompany, Ind AS 115, MIS)"]
        Trade["Parties + Inventory + Manufacturing<br/>(Pipelines, Bins, Schemes, Landed Cost, MRP, POS)"]
        Comp["Taxation + Banking/FX + Assets + Payroll<br/>(GST/IMS, TDS, AA/BRS, PDC, SLM/WDV, EPF/ESIC)"]
        Intel["Intelligence Domain (Phase 11)<br/>(AI OCR, 3-Way Match, Anomaly, Cohort Forecast, Copilot)"]
        Gov["Governance Domain<br/>(RBAC, Maker-Checker, Audit Diffs, UDFs, Print Studio)"]
    end

    subgraph Adapters["Pluggable DPI & Messaging Adapters (Phase 10)"]
        Gsp["GSP / NIC Adapter (e-Invoice, e-Way, GSTN IMS)"]
        Aa["RBI Account Aggregator (Sahamati) + UPI PG Webhooks"]
        Wa["WhatsApp Business Cloud API + Email/SMS"]
        Vault["7-Target Encrypted Backup Drivers (S3/GDrive/OneDrive/etc.)"]
    end

    subgraph Infra["Production Code-Deploy Runtime (Phase 12)"]
        MySQL["MySQL 8.4 InnoDB + SQL Triggers + ROW Binlog"]
        Redis["Redis + Horizon Workers + Scheduler"]
        Pdf["Playwright / Browsershot PDF + SIEM IST Logs"]
    end

    Clients --> Security --> Domains
    Domains --> Adapters
    Domains --> Infra
    Adapters --> Redis
```

---

## 4. Complete Domain Architecture (11 Domains / 18 Capabilities)

### 4.1 Implemented Domains (Phases 0–8 — Audited Baseline)
1. **`Organization`:** Multi-company, multi-branch, multi-GSTIN, financial years, period locks (`lock_date`), year-end closing & retained earnings rollover.
2. **`Accounting`:** 5 roots + Tally 29-group hierarchy (`ChartOfAccountsSeeder`), cost centres, budgets & variance, 11 voucher types (`CONTRA`..`MANUFACTURING`), reversals, Trial Balance, Trading & P&L, Balance Sheet, Direct/Indirect Cash Flow, Funds Flow, Cross-FY Comparative & Ratio Analysis.
3. **`Parties`:** Customer/vendor masters (GSTIN, PAN, MSME 43B(h) 45-day flag), credit controls (`WARN`/`BLOCK`/`REQUIRE_APPROVAL`), Sales & Purchase pipelines, FIFO bill-by-bill settlement (`NEW_REF`, `AGAINST_REF`, `ADVANCE`, `ON_ACCOUNT`), aging, simple/compound interest, recurring templates, tokenized portal.
4. **`Inventory`:** Goods/services, HSN/SAC, barcodes, composite bundles, multi-unit conversions, multi-godown transfers, physical verification, batch/expiry/serial tracking, FIFO (`FOR UPDATE` lots) / AVCO / LIFO valuation, BOM manufacturing, job-work challans, multi-tier price lists, POS sessions & split-tender checkout.
5. **`Taxation`:** HSN rate slab history, CGST/SGST/IGST/Cess, RCM, composition tax, GSTR-1/3B JSON, GSTR-2B/IMS reconciliation logic, NIC e-Invoice v1.1 & e-Way JSON payloads, TDS/TCS (194C/J/H/I/Q, 206C, lower deduction certs, Challan 281, Form 26Q, Clause 44).
6. **`Banking`:** Statement CSV/XLSX/OFX mapper profiles, scoring Auto-BRS (`AMOUNT_WINDOW` + ref/cheque/UPI matching), cheque books, CTS-2010 printing, PDC maturity & bounce reversal, dynamic UPI QR URI & payment links, multi-currency FX rates & realized/unrealized revaluation.
7. **`Assets`:** Fixed asset register, purchase-bill capitalization, SLM & WDV books depreciation, Income Tax Act block WDV + 180-day half-rate rule, transfers, impairment, disposal gain/loss.
8. **`Payroll`:** Employees (PAN, UAN, ESIC, bank), pay heads & salary structures, attendance/LOP/overtime, monthly payroll runs, EPF/ESIC/PT/Gratuity/TDS-192 statutory remittance & payslips.
9. **`Governance`:** Granular RBAC (6 roles scoped by branch & voucher type), maker-checker approval rules/queues, hash-chained `audit_logs` + diff viewer, no-code UDFs, checksummed attachments, Visual Print Template renderer, HMAC-SHA256 webhooks, 7-target backup drivers, Tally XML/CSV importers, OpenAPI 3.1 generator.

### 4.2 Target v2 Domain Upgrades (Derived from `RESEARCH.md` Gaps)
10. **HTTP Security, Auth & Multi-Tenancy Middleware (Phase 9 — Critical):**
    - Wrap all `/api/v1/*` routes in `auth:sanctum` + `TenantScopeMiddleware` + `EnsureRbacPermission` (and `auth` + `verified` + `rbac` on Inertia web routes, keeping only signed/tokenized `/portal/{token}` and `/upi/links/{token}` & payment-gateway webhook signature endpoints public).
    - Remove anonymous `'api'` actor fallback in controllers (`CompanyController`, etc.) and require authenticated user identity.
    - Support **Dual-Tenancy Profile**: shared DB with mandatory company-branch scoping for SMB cloud tenants, and optional tenant connection routing (`TenantDatabaseManager`) for enterprise Schema/DB-per-tenant isolation.
11. **Dual-Mode Accessible UI, Modular Decomposition & Offline-First POS PWA (Phase 9):**
    - Refactor monolithic `DashboardController.php` (983 lines) & `Dashboard.tsx` (3,183 lines) into domain-focused Inertia controllers & code-split React page modules (`/dashboard`, `/simple/*`, `/vouchers`, `/parties`, `/pipelines`, `/inventory`, `/pos`, `/gst`, `/banking`, `/assets`, `/payroll`, `/reports`, `/governance`), reducing initial payload latency from ~3.5–3.8s to `< 150ms`.
    - **Progressive Disclosure ("Common-User-First" Dual Mode, `Ctrl+Shift+M` toggle):**
      - **Simple Mode (Default for Founders, Shopkeepers & Cashiers):** Zero-jargon home with 4 primary actions (*Create Bill / बिल बनाएं*, *Money In / पैसे आए*, *Money Out & Expense / खर्च*, *Stock / स्टॉक*), plain labels (*To Receive* / *To Pay* instead of *Sundry Debtors DR/CR*), 3-step guided workflows, EN/HI/Hinglish language switcher, 1-click WhatsApp + UPI QR sharing, safe *Cancel/Reverse Bill* actions, and **automatic background double-entry & GST voucher posting** (no manual Dr/Cr leg picking required).
      - **Pro / CA Mode (Default for Accountants & Auditors):** Full Tally keyboard engine (`Alt+G`/`Ctrl+K`, `F4–F9`, `Alt+C`, `Ctrl+A`), direct multi-leg `DR`/`CR` vouchers, cost centres, GSTR-2B/IMS tables, and Audit Diff Viewer — reading and writing the **exact same immutable ledger**.
    - Build **Offline POS Mode** using Service Worker + `IndexedDB` product/price/stock cache, pre-allocated offline invoice series blocks, barcode scanner hook, thermal print buffer, and background `idempotency_key` sync queue.
12. **Live India DPI, FinTech & Messaging Adapters (Phase 10):**
    - `TaxGatewayAdapter` (`SandboxTaxGateway` + `LiveGspTaxGateway`): Real NIC IRP e-Invoice IRN/QR generation & 24h cancellation, NIC e-Way Bill sync, GSTN IMS inward-supply sync (`Accept`/`Reject`/`Pending`) with pre-14th-of-month cutoff alerts.
    - `AccountAggregatorAdapter` (`SandboxAaClient` + `SahamatiAaClient`): Consent lifecycle (`PENDING` -> `ACTIVE` -> `REVOKED`), scheduled/on-demand FI fetch feeding directly into `BankAccountAndStatementService` & `BankReconciliationService`.
    - `PaymentGatewayAdapter`: Live Razorpay/Cashfree/NPCI UPI webhook verification triggering automatic `collectUpi` + bill settlement + receipt voucher posting.
    - `MessagingAdapter`: Queued **WhatsApp Business Cloud API** + SMTP/SMS dispatcher for invoices, payment reminders (with UPI QR/link), quote approvals, and approval escalations.
13. **Enterprise ERP & Distribution Extensions (Phase 10–11):**
    - **`Consolidation` Domain:** Multi-company group hierarchies, automated **intercompany mirror postings** (e.g., Intercompany Sale in Entity A auto-creates Intercompany Purchase Draft/Posted Bill in Entity B), intercompany receivable/payable & revenue/COGS **elimination rules**, multi-currency translation, and Consolidated Balance Sheet / P&L.
    - **Ind AS 115 / ASC 606 Deferred Revenue Engine:** Contract obligations & automated monthly/milestone amortization schedules shifting Liability (`Unearned Revenue`) $\rightarrow$ `Revenue` via scheduled `JOURNAL` vouchers.
    - **Trade & Distribution Depth (Marg + BUSY):**
      - `warehouse_bins` (Rack / Shelf / Bin stock locations & expiry-first FEFO picking hints).
      - `trade_schemes` (`BUY_X_GET_Y`, free-quantity separation, slab rebates, manufacturer claim notes).
      - `sales_routes` / beat tracking for field salesmen.
    - **Supply Chain & Manufacturing Depth (SAP B1 + Odoo):**
      - `landed_cost_vouchers` allocating freight, customs, insurance, and clearing bills across PO/GRN items by `VALUE`, `WEIGHT`, or `QUANTITY` directly into `stock_cost_lots` valuation.
      - Multi-level BOM explosion, `work_centres` / routings, and **MRP Netting Runs** generating Purchase Requisitions & Production Orders.
14. **`Intelligence` Domain — AI-Native Finance & Continuous Close (Phase 11):**
    - `OcrExtractionService`: Multimodal LLM/OCR ingestion of PDFs, images, and WhatsApp bills extracting supplier GSTIN, invoice no, HSN lines, and tax splits into draft purchase bills.
    - `GlPredictorService`: Historical party/item/narration coding suggestions for unmapped bank statement lines and vendor bills.
    - `ThreeWayMatchService`: Contextual line-level reconciliation across `PO -> GRN -> Supplier Bill -> GSTR-2B/IMS`, auto-holding mismatched bills for review.
    - `LedgerAnomalyService`: Continuous close background monitor flagging duplicate invoice numbers/amounts, split vouchers near approval rule thresholds, GST rate/HSN mismatches, and MoM flux variances.
    - `CashFlowForecastService`: Cohort-based DSO/DPO predictive 13-week treasury cash-flow simulation.
    - `CopilotQueryService`: Read-only RBAC-scoped natural-language financial Q&A grounded strictly in verified SQL/service outputs.

---

## 5. Production Code-Deploy & Operations Architecture (Phase 12)

To deliver a truly deployable product ("कोड डिप्लॉय"), `accounting/` requires a reproducible containerized runtime and automated verification gate:

1. **Container Topology (`docker/` + `docker-compose.yml`):**
   - **`app` (PHP 8.3 FPM-Alpine):** `pdo_mysql`, `bcmath`, `intl`, `zip`, `pcntl`, `redis`, `opcache` (preloading & JIT enabled), non-root `www-data`.
   - **`web` (Nginx Alpine):** TLS 1.3 termination, static Vite asset caching (`/build/*`), HTTP security headers (`CSP`, `HSTS`, `X-Frame-Options`), gzip/brotli.
   - **`db` (MySQL 8.4):** `STRICT_TRANS_TABLES`, `binlog_format=ROW`, `default-time-zone='+05:30'`, `log_bin_trust_function_creators=1` (for trigger migrations), persistent encrypted volume, restricted runtime app DB user vs migration admin user.
   - **`redis` (Redis 7 Alpine):** Sessions, cache, rate-limiting, Horizon queue backend.
   - **`worker` (Laravel Horizon):** Dedicated queues (`critical-ledger`, `dpi-sync`, `ai-ocr`, `messaging`, `backups`).
   - **`scheduler`:** `php artisan schedule:run` every minute (recurring invoices, PDC maturity checks, IMS cutoff reminders, AA sync, daily backups).
   - **`pdf` (Optional Node/Chromium sidecar):** Browsershot / Playwright rendering for pixel-perfect A4 GST invoices and payslips.
2. **CI/CD & Quality Gate (`.github/workflows/ci.yml`):**
   - Ephemeral **MySQL 8.4** service container running full `php artisan migrate --fresh` (validating SQL triggers) + **100% green PHPUnit suite** (`Unit` + `Feature` Phases 1–12).
   - `npm ci && npm run build` + `tsc --noEmit` verifying zero TypeScript or Vite bundle errors.
   - Laravel Pint formatting + PHPStan static analysis + container image build & `/up` health probe verification.

---

## 6. Target Repository Layout (v1 Baseline + v2 Additions)

```text
accounting/
├── app/
│   ├── Domains/
│   │   ├── Organization/     # Companies, Branches, FYs, Year-End Rollover, Dual-Tenant Resolver
│   │   ├── Accounting/       # COA, Vouchers, Reversals, Budgets, Reports, Ind AS 115 Schedules
│   │   ├── Consolidation/    # [v2] Intercompany Mirror Vouchers, Eliminations, Group Statements
│   │   ├── Parties/          # Contacts, Credit Control, Pipelines, Bill-by-Bill, Interest, Portal
│   │   ├── Inventory/        # Items, Units, Godowns/Bins, Schemes, FIFO/AVCO, Landed Cost, BOM/MRP, POS
│   │   ├── Taxation/         # GST, GSTR-1/2B/3B, IMS, e-Invoice/e-Way, TDS/TCS, GSP Adapter
│   │   ├── Banking/          # Statements, AA Feeds, Auto-BRS, Cheques/PDC, UPI Webhooks, FX
│   │   ├── Assets/           # Fixed Assets Register, SLM/WDV & IT Act Depreciation
│   │   ├── Payroll/          # Employees, Pay Heads, Attendance, Payroll Runs, Statutory Remittance
│   │   ├── Governance/       # RBAC, Approvals, MCA Audit Log, DPDP Vault, UDFs, Print Studio, Backups
│   │   └── Intelligence/     # [v2] AI OCR, GL Predictor, 3-Way Match, Anomaly Engine, Cash Forecast, Copilot
│   ├── Http/
│   │   ├── Controllers/      # Modular Inertia Web Controllers + /api/v1 Controllers
│   │   ├── Middleware/       # Sanctum Auth, TenantScope, EnsureRbacPermission, Idempotency
│   │   └── Requests/         # Strict FormRequest Validation
│   └── Support/              # Money (BIGINT <-> Decimal bcmath), IndianFormat, DateRange
├── database/
│   ├── migrations/           # MySQL 8.4 InnoDB tables, indexes & SQL triggers
│   └── seeders/              # Tally 29-group COA, GST/TDS sections, Voucher series
├── docker/                   # [v2] PHP-FPM, Nginx, MySQL 8.4 my.cnf, Supervisor/Horizon configs
├── docker-compose.yml        # [v2] Full local & production container stack
├── .github/workflows/        # [v2] Automated CI test + build + deploy pipeline
├── resources/js/
│   ├── Pages/                # [v2] Code-split domain pages (SimpleHome, QuickBill, Vouchers, POS, GST, Banking, etc.)
│   ├── Components/           # [v2] Mode Switcher, Guided Wizards, Tally Keyboard Engine, Go-To Palette, Copilot
│   ├── i18n/                 # [v2] English, Hindi & Hinglish plain-language dictionaries
│   └── pwa/                  # [v2] Offline POS Service Worker & IndexedDB Sync Queue
├── routes/
│   ├── web.php               # Authenticated Inertia routes + signed Portal/UPI links
│   └── api.php               # Sanctum + RBAC protected /api/v1 endpoints
├── docs/
│   ├── RESEARCH.md           # Deep 14-platform research & codebase gap audit
│   ├── ARCHITECTURE.md       # This v2 target architecture blueprint
│   └── ROADMAP.md            # Phases 0-8 (completed baseline) + Phases 9-12 (v2 roadmap)
└── tests/                    # Unit + MySQL 8.4 Feature Suites
```
