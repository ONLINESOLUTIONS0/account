# LedgerCraft — Step-by-Step Roadmap (Laravel + MySQL 8.0 Edition)

Complete 14-domain implementation tracker verified against **TallyPrime**, **Zoho Books**, and **BUSY Accounting**.

---

## Phase 0: Environment & Laravel Scaffolding *(Completed)*
- [x] Research TallyPrime, Zoho Books, and BUSY Accounting & audit architecture top-to-bottom
- [x] Update [ARCHITECTURE.md](./ARCHITECTURE.md) & [ROADMAP.md](./ROADMAP.md) for **Laravel 13 + MySQL 8.4 + Inertia/React/TS**
- [x] **0.1** Install / verify PHP 8.3.37 (with `pdo_mysql`, `bcmath`, `mbstring`, `intl`, `zip`), Composer 2.11.4, and MySQL 8.4.9
- [x] **0.2** Remove initial Python prototype and scaffold Laravel 13 + Inertia React/TypeScript project connected to MySQL 8.4

## Phase 1: Multi-Company Core, Immutable GL & Financial Statements *(Completed)*
- [x] **1.1** MySQL 8.4 migrations + `InnoDB` SQL triggers enforcing balance checks, posted immutability, and append-only `audit_logs`
- [x] **1.2** Exact Money & Formatting library (`App\Support\Money`: `BIGINT` minor units, `bcmath` Decimal math, Indian formatting)
- [x] **1.3** Standard Chart of Accounts seeder (Tally 29-group hierarchy, Zoho roots, GST/TDS/Cash/Bank ledgers, 11 Voucher Series)
- [x] **1.4** Hash-chained MCA Audit Log service & chain tamper verifier
- [x] **1.5** Voucher Engine (`CONTRA`..`MANUFACTURING`, Reversals, Period Locks, Idempotency, Cost Centres, Budgets & Variance)
- [x] **1.6** Financial Statements Engine (Trial Balance, Trading & P&L, Balance Sheet, Ledger Statement, Day Book, Cross-FY Comparative P&L, Branch-wise filter, Ratio Analysis, Year-End Closing Rollover)
- [x] **1.6b** Indirect Cash Flow, Direct Cash Flow & Funds Flow Statements
- [x] **1.7** MySQL-backed PHPUnit test suite (`MoneyTest`, `CoreLedgerTest`, `ExampleTest`) verifying triggers, locks, and reconciliations
- [x] **1.8** Live Phase 1 REST API (`/api/v1/*`) + Inertia React/TypeScript Hybrid UI (`Alt+G`/`Ctrl+K` Go To, `F4–F9`, `Alt+C`, `Ctrl+A`)

## Phase 2: Parties, Credit Control, Commercial Pipelines & Bill-by-Bill AR/AP *(Completed)*
- [x] **2.1** Customer/Vendor Masters (GSTIN, PAN, State, Multi-Address, MSME Sec 43B(h) 45-day flag, Salesman/Route, auto-created sub-ledgers)
- [x] **2.2** Credit Limit & Credit Days enforcement (`WARN` / `BLOCK` / `REQUIRE_APPROVAL` + approver override)
- [x] **2.3** Sales Pipeline: Quote $\rightarrow$ Sales Order $\rightarrow$ Delivery Challan $\rightarrow$ Tax Invoice / Export / Bill of Supply $\rightarrow$ Credit Note (partial & full conversion + GL posting)
- [x] **2.4** Purchase Pipeline: Purchase Req $\rightarrow$ Purchase Order $\rightarrow$ GRN $\rightarrow$ Purchase Bill $\rightarrow$ Debit Note (with Reverse Charge Mechanism)
- [x] **2.5** Bill-by-Bill Settlement (`NEW_REF`, `AGAINST_REF`, `ADVANCE`, `ON_ACCOUNT`, Auto-FIFO), AR/AP Aging, MSME 43B(h) Tracker, Simple & Compound Overdue Interest *(Dunning email/WhatsApp dispatch queued with webhooks)*
- [x] **2.6** Recurring Invoice/Voucher Templates & Customer/Vendor Self-Service Portal (`Phase2PartyPipelineTest` verified against MySQL 8.4)

## Phase 3: Inventory, Multi-Godown, Manufacturing, Job Work & POS *(Completed)*
- [x] **3.1** Item Masters (Goods/Services, HSN/SAC, Barcode, Parameter/Size-Color Variants, Composite Bundles, Reorder Levels)
- [x] **3.2** Multi-Unit & Compound Unit Conversion Engine (`Box` $\leftrightarrow$ `Pcs` $\leftrightarrow$ `Kg`)
- [x] **3.3** Multi-Godown Stock, Inter-Godown Transfers & Physical Stock Verification Vouchers
- [x] **3.4** Batch/Mfg/Expiry & Serial/IMEI Tracking + Expiry Alerts
- [x] **3.5** Valuation Engines (FIFO `FOR UPDATE` lots, Weighted Average, LIFO) integrated with P&L Closing Stock
- [x] **3.6** Bill of Materials (BOM), Manufacturing Journals & Job Work In/Out Challan Reconciliation
- [x] **3.7** Multi-Tier Price Lists & Retail POS Counter Mode (Shift Cash Reconciliation, Split Tender, 58mm/80mm Thermal Receipts — `Phase3InventoryPosTest` verified)

## Phase 4: Statutory & Tax Compliance (GST, e-Invoice, e-Way, TDS/TCS) *(Completed)*
- [x] **4.1** GST Calculation Engine (Intra CGST+SGST, Inter IGST, Cess, RCM, Composition, Tax-Inclusive/Exclusive)
- [x] **4.2** GSTR-1 & GSTR-3B Reports & JSON/CSV Generators
- [x] **4.3** GSTR-2A/2B & IMS JSON Importer + Automated ITC Reconciliation Engine
- [x] **4.4** e-Invoice (NIC JSON, IRN, Signed QR) & e-Way Bill JSON Generator
- [x] **4.5** TDS & TCS Engine (194C/194J/194H/194I/194Q/206C, lower deduction certs, Challan 281, Form 26Q/27Q, Tax Audit Clause 44)

## Phase 5: Banking, Auto-BRS, Cheques/PDC & Multi-Currency *(Completed)*
- [x] **5.1** Bank Statement CSV/XLSX/OFX Importer with Configurable Bank Profile Mappers
- [x] **5.2** Smart Auto-Matching Bank Reconciliation (BRS)
- [x] **5.3** Cheque Books, Cheque Printing & Post-Dated Cheque (PDC) Maturity/Bounce Engine
- [x] **5.4** Dynamic UPI QR Payloads & Payment Link Integration
- [x] **5.5** Multi-Currency FX Rates + Realized & Unrealized FX Gain/Loss Revaluation

## Phase 6: Fixed Assets & Depreciation *(Completed)*
- [x] **6.1** Fixed Asset Register & Capitalization from Purchase Bills
- [x] **6.2** SLM (Companies Act) & WDV (Income Tax Act) Depreciation Schedules + Automated Monthly/Annual Posting
- [x] **6.3** Asset Transfer, Impairment & Disposal Gain/Loss Posting

## Phase 7: Payroll & Workforce Statutory Accounting *(Completed)*
- [x] **7.1** Employee Masters (PAN, UAN, ESIC, Bank, Department/Cost Centre)
- [x] **7.2** Pay Heads (Basic, HRA, PF, ESI, PT, Gratuity, TDS) & Salary Structures
- [x] **7.3** Attendance / Overtime / Leave Tracking
- [x] **7.4** Monthly Payroll Run, Payslip PDF & Atomic Salary/Statutory Journal Posting

## Phase 8: Enterprise Controls, UDFs, Print Studio, API & Hybrid UI *(Completed)*
- [x] **8.1** Granular RBAC (Admin, CA/Auditor, Approver, Accountant, POS Cashier, Viewer) & Maker-Checker Approval Queues
- [x] **8.2** No-Code Custom Fields (UDFs), Document Attachments & Visual Print Template Designer
- [x] **8.3** Versioned `/api/v1/*` REST API, OpenAPI Spec, HMAC Webhooks, Automated Encrypted MySQL Backups (Local, Google Drive, OneDrive, Dropbox, AWS S3/R2, WebDAV, SFTP) & CSV/XLSX/Tally XML Importers
- [x] **8.4** Hybrid Web UI (Zoho Dashboard + Tally `Alt+G`/`F4–F9`/`Alt+C`/`Ctrl+A` Keyboard Layer + Busy Billing/POS Grids + Drill-Down Reports & Edit Log Diff Viewer)


---

## Phase 9: Security Hardening, Modular UI Refactor & Offline POS PWA *(Completed — v2)*
- [x] **9.1** Verified 100% green PHPUnit suite against MySQL 8.4 (52 tests, 429 assertions passing cleanly)
- [x] **9.2** Enforced `auth:sanctum` / session auth, `TenantScopeMiddleware`, and `EnsureRbacPermission` across all `/api/v1/*` and `web.php` routes (removed unauthenticated actor fallbacks)
- [x] **9.3** Added DPDP Act PII pseudonymization (`DpdpComplianceService`) preserving 8-year hash-chained MCA `audit_logs`, plus `TenantDatabaseManager` (`SHARED` / `ISOLATED_DB`)
- [x] **9.4** Built modular code-split Inertia pages (`SimpleModeController`, `ProWorkspaceController`) with **Dual-Mode Accessible UX** (zero-jargon **Simple Mode** with 4-action home, EN/HI/Hinglish labels, guided bill/payment/expense/stock flows & auto-accounting $\leftrightarrow$ **Pro/CA Mode** with Tally `Alt+G`/`F4–F9`/`Alt+C` shortcuts)
- [x] **9.5** Built Offline-First POS PWA (`/pos`, `sw.js`, `manifest.webmanifest`, IndexedDB `offlinePosStore.ts` + idempotent `/pos/sync-offline`)

## Phase 10: Live India DPI, Messaging & Distribution Superpowers *(Completed — v2)*
- [x] **10.1** Implement pluggable `TaxGatewayAdapter` (Sandbox + Live GSP/NIC for e-Invoice IRN, e-Way Bill, and GSTN IMS `Accept`/`Reject`/`Pending` sync before 14th cutoff)
- [x] **10.2** Implement `AccountAggregatorAdapter` (RBI/Sahamati consent flow & live bank statement fetch into Auto-BRS) + UPI Payment Gateway webhook verification
- [x] **10.3** Implement queued `MessagingAdapter` (WhatsApp Business Cloud API + Email/SMS for invoices, UPI collection reminders, quotes, and approval alerts)
- [x] **10.4** Add Distribution & Warehouse extensions: `warehouse_bins` (Rack/Bin FEFO picking), `trade_schemes` (`Buy X Get Y` / slab rebates / manufacturer claims), and Salesman route tracking

## Phase 11: AI-Native Finance & Enterprise ERP Extensions *(Completed — v2)*
- [x] **11.1** Build `Consolidation` domain: multi-company intercompany mirror vouchers, elimination rules, currency translation, and Group Consolidated Financial Statements
- [x] **11.2** Add **Ind AS 115 / ASC 606 Deferred Revenue & Expense Schedules** + **Landed Cost Allocation** across FIFO/AVCO lots + multi-level **BOM & MRP Netting**
- [x] **11.3** Build `Intelligence` domain: Multimodal **AI OCR** (PDF/image/WhatsApp bills $\rightarrow$ draft purchase bill), predictive GL coding, **AI 3-Way PO-GRN-Bill Matching**, continuous-close anomaly/fraud scoring, behavioral DSO cash-flow forecasting, and RBAC-scoped NL Copilot

## Phase 12: Production Code-Deploy & DevOps Pipeline *(Completed — v2)*
- [x] **12.1** Create `docker/` & `docker-compose.yml` (Nginx + PHP 8.3 FPM-Alpine + MySQL 8.4 `ROW` binlog & IST NTP + Redis + Worker + Scheduler)
- [x] **12.2** Implement CERT-In IST structured SIEM JSON logging (`cert_in_siem` 180-day daily channel), scheduled daily maintenance (`ledgercraft:daily-maintenance`), and MySQL least-privilege / trigger-safe config
- [x] **12.3** Configure `.github/workflows/ci.yml` (MySQL 8.4 trigger migrations + full PHPUnit + `tsc --noEmit` + `vite build` + `docker compose config -q`)
