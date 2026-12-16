<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Services;

use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\AccountGroup;
use App\Domains\Accounting\Models\VoucherSeries;

/**
 * Seeds TallyPrime's 29-group hierarchy mapped onto Zoho Books' 5 accounting roots,
 * essential GST/TDS/Cash/Bank system ledgers, and branch/FY voucher series.
 */
final class ChartOfAccountsSeeder
{
    /**
     * @var list<array{code:string, name:string, root_type:string, nature:string, parent:string|null, gp:bool, order:int}>
     */
    public const STANDARD_GROUPS = [
        // Equity & Liabilities
        ['code' => 'CAP', 'name' => 'Capital Account', 'root_type' => 'EQUITY', 'nature' => 'BS', 'parent' => null, 'gp' => false, 'order' => 10],
        ['code' => 'RES', 'name' => 'Reserves & Surplus', 'root_type' => 'EQUITY', 'nature' => 'BS', 'parent' => 'CAP', 'gp' => false, 'order' => 11],
        ['code' => 'LOANS_LIAB', 'name' => 'Loans (Liability)', 'root_type' => 'LIABILITY', 'nature' => 'BS', 'parent' => null, 'gp' => false, 'order' => 20],
        ['code' => 'BANK_OD', 'name' => 'Bank OD A/c', 'root_type' => 'LIABILITY', 'nature' => 'BS', 'parent' => 'LOANS_LIAB', 'gp' => false, 'order' => 21],
        ['code' => 'SEC_LOAN', 'name' => 'Secured Loans', 'root_type' => 'LIABILITY', 'nature' => 'BS', 'parent' => 'LOANS_LIAB', 'gp' => false, 'order' => 22],
        ['code' => 'UNSEC_LOAN', 'name' => 'Unsecured Loans', 'root_type' => 'LIABILITY', 'nature' => 'BS', 'parent' => 'LOANS_LIAB', 'gp' => false, 'order' => 23],
        ['code' => 'CURR_LIAB', 'name' => 'Current Liabilities', 'root_type' => 'LIABILITY', 'nature' => 'BS', 'parent' => null, 'gp' => false, 'order' => 30],
        ['code' => 'DUTIES', 'name' => 'Duties & Taxes', 'root_type' => 'LIABILITY', 'nature' => 'BS', 'parent' => 'CURR_LIAB', 'gp' => false, 'order' => 31],
        ['code' => 'PROV', 'name' => 'Provisions', 'root_type' => 'LIABILITY', 'nature' => 'BS', 'parent' => 'CURR_LIAB', 'gp' => false, 'order' => 32],
        ['code' => 'SUNDRY_CR', 'name' => 'Sundry Creditors', 'root_type' => 'LIABILITY', 'nature' => 'BS', 'parent' => 'CURR_LIAB', 'gp' => false, 'order' => 33],
        ['code' => 'EMP_PAY', 'name' => 'Employee Payables', 'root_type' => 'LIABILITY', 'nature' => 'BS', 'parent' => 'CURR_LIAB', 'gp' => false, 'order' => 34],
        ['code' => 'SUSPENSE', 'name' => 'Suspense A/c', 'root_type' => 'LIABILITY', 'nature' => 'BS', 'parent' => null, 'gp' => false, 'order' => 39],
        // Assets
        ['code' => 'FIXED_ASSETS', 'name' => 'Fixed Assets', 'root_type' => 'ASSET', 'nature' => 'BS', 'parent' => null, 'gp' => false, 'order' => 40],
        ['code' => 'INVESTMENTS', 'name' => 'Investments', 'root_type' => 'ASSET', 'nature' => 'BS', 'parent' => null, 'gp' => false, 'order' => 50],
        ['code' => 'CURR_ASSETS', 'name' => 'Current Assets', 'root_type' => 'ASSET', 'nature' => 'BS', 'parent' => null, 'gp' => false, 'order' => 60],
        ['code' => 'STOCK', 'name' => 'Stock-in-Hand', 'root_type' => 'ASSET', 'nature' => 'BS', 'parent' => 'CURR_ASSETS', 'gp' => false, 'order' => 61],
        ['code' => 'DEPOSITS', 'name' => 'Deposits (Asset)', 'root_type' => 'ASSET', 'nature' => 'BS', 'parent' => 'CURR_ASSETS', 'gp' => false, 'order' => 62],
        ['code' => 'LOANS_ADV', 'name' => 'Loans & Advances (Asset)', 'root_type' => 'ASSET', 'nature' => 'BS', 'parent' => 'CURR_ASSETS', 'gp' => false, 'order' => 63],
        ['code' => 'SUNDRY_DR', 'name' => 'Sundry Debtors', 'root_type' => 'ASSET', 'nature' => 'BS', 'parent' => 'CURR_ASSETS', 'gp' => false, 'order' => 64],
        ['code' => 'CASH', 'name' => 'Cash-in-Hand', 'root_type' => 'ASSET', 'nature' => 'BS', 'parent' => 'CURR_ASSETS', 'gp' => false, 'order' => 65],
        ['code' => 'BANK', 'name' => 'Bank Accounts', 'root_type' => 'ASSET', 'nature' => 'BS', 'parent' => 'CURR_ASSETS', 'gp' => false, 'order' => 66],
        ['code' => 'GST_INPUT', 'name' => 'Input Tax Credit (GST)', 'root_type' => 'ASSET', 'nature' => 'BS', 'parent' => 'CURR_ASSETS', 'gp' => false, 'order' => 67],
        ['code' => 'MISC_EXP_ASSET', 'name' => 'Misc. Expenses (ASSET)', 'root_type' => 'ASSET', 'nature' => 'BS', 'parent' => null, 'gp' => false, 'order' => 70],
        // Trading & Profit & Loss
        ['code' => 'SALES', 'name' => 'Sales Accounts', 'root_type' => 'INCOME', 'nature' => 'PL', 'parent' => null, 'gp' => true, 'order' => 80],
        ['code' => 'DIRECT_INC', 'name' => 'Direct Incomes', 'root_type' => 'INCOME', 'nature' => 'PL', 'parent' => null, 'gp' => true, 'order' => 81],
        ['code' => 'PURCHASE', 'name' => 'Purchase Accounts', 'root_type' => 'EXPENSE', 'nature' => 'PL', 'parent' => null, 'gp' => true, 'order' => 90],
        ['code' => 'DIRECT_EXP', 'name' => 'Direct Expenses', 'root_type' => 'EXPENSE', 'nature' => 'PL', 'parent' => null, 'gp' => true, 'order' => 91],
        ['code' => 'INDIRECT_INC', 'name' => 'Indirect Incomes', 'root_type' => 'INCOME', 'nature' => 'PL', 'parent' => null, 'gp' => false, 'order' => 100],
        ['code' => 'INDIRECT_EXP', 'name' => 'Indirect Expenses', 'root_type' => 'EXPENSE', 'nature' => 'PL', 'parent' => null, 'gp' => false, 'order' => 110],
    ];

    /**
     * @var list<array{code:string, name:string, group:string, normal:string, subtype:string}>
     */
    public const STANDARD_ACCOUNTS = [
        ['code' => '1001', 'name' => 'Cash', 'group' => 'CASH', 'normal' => 'DR', 'subtype' => 'CASH'],
        ['code' => '1002', 'name' => 'Primary Bank Account', 'group' => 'BANK', 'normal' => 'DR', 'subtype' => 'BANK'],
        ['code' => '1101', 'name' => 'Inventory / Stock-in-Hand', 'group' => 'STOCK', 'normal' => 'DR', 'subtype' => 'INVENTORY'],
        ['code' => '1201', 'name' => 'CGST Input Credit', 'group' => 'GST_INPUT', 'normal' => 'DR', 'subtype' => 'GST_INPUT'],
        ['code' => '1202', 'name' => 'SGST Input Credit', 'group' => 'GST_INPUT', 'normal' => 'DR', 'subtype' => 'GST_INPUT'],
        ['code' => '1203', 'name' => 'IGST Input Credit', 'group' => 'GST_INPUT', 'normal' => 'DR', 'subtype' => 'GST_INPUT'],
        ['code' => '2001', 'name' => 'CGST Output Payable', 'group' => 'DUTIES', 'normal' => 'CR', 'subtype' => 'GST_OUTPUT'],
        ['code' => '2002', 'name' => 'SGST Output Payable', 'group' => 'DUTIES', 'normal' => 'CR', 'subtype' => 'GST_OUTPUT'],
        ['code' => '2003', 'name' => 'IGST Output Payable', 'group' => 'DUTIES', 'normal' => 'CR', 'subtype' => 'GST_OUTPUT'],
        ['code' => '2010', 'name' => 'TDS Payable', 'group' => 'DUTIES', 'normal' => 'CR', 'subtype' => 'TDS_PAYABLE'],
        ['code' => '3001', 'name' => "Owner's Capital", 'group' => 'CAP', 'normal' => 'CR', 'subtype' => 'CAPITAL'],
        ['code' => '3002', 'name' => 'Retained Earnings', 'group' => 'RES', 'normal' => 'CR', 'subtype' => 'RETAINED_EARNINGS'],
        ['code' => '4001', 'name' => 'Sales', 'group' => 'SALES', 'normal' => 'CR', 'subtype' => 'SALES'],
        ['code' => '4101', 'name' => 'Discount Received', 'group' => 'INDIRECT_INC', 'normal' => 'CR', 'subtype' => 'OTHER_INCOME'],
        ['code' => '5001', 'name' => 'Purchases', 'group' => 'PURCHASE', 'normal' => 'DR', 'subtype' => 'PURCHASE'],
        ['code' => '5101', 'name' => 'Freight & Cartage Inward', 'group' => 'DIRECT_EXP', 'normal' => 'DR', 'subtype' => 'DIRECT_EXPENSE'],
        ['code' => '5201', 'name' => 'Office Rent', 'group' => 'INDIRECT_EXP', 'normal' => 'DR', 'subtype' => 'INDIRECT_EXPENSE'],
        ['code' => '5202', 'name' => 'Salaries & Wages', 'group' => 'INDIRECT_EXP', 'normal' => 'DR', 'subtype' => 'PAYROLL_EXPENSE'],
        ['code' => '5203', 'name' => 'Bank Charges', 'group' => 'INDIRECT_EXP', 'normal' => 'DR', 'subtype' => 'INDIRECT_EXPENSE'],
        ['code' => '5299', 'name' => 'Round Off', 'group' => 'INDIRECT_EXP', 'normal' => 'DR', 'subtype' => 'ROUND_OFF'],
    ];

    /**
     * @var array<string, string>
     */
    public const DEFAULT_SERIES = [
        'CONTRA' => 'CTR',
        'PAYMENT' => 'PAY',
        'RECEIPT' => 'RCP',
        'JOURNAL' => 'JV',
        'SALES' => 'INV',
        'PURCHASE' => 'PUR',
        'CREDIT_NOTE' => 'CN',
        'DEBIT_NOTE' => 'DN',
        'MEMO' => 'MEMO',
        'STOCK_JOURNAL' => 'SJ',
        'MANUFACTURING' => 'MFG',
    ];

    /**
     * @return array{groups: array<string, int>, accounts: array<string, int>}
     */
    public function seedCompany(int $companyId, string $baseCurrency): array
    {
        $groupIds = [];
        foreach (self::STANDARD_GROUPS as $spec) {
            $group = AccountGroup::query()->create([
                'company_id' => $companyId,
                'code' => $spec['code'],
                'name' => $spec['name'],
                'root_type' => $spec['root_type'],
                'nature' => $spec['nature'],
                'parent_group_id' => $spec['parent'] ? $groupIds[$spec['parent']] : null,
                'affects_gross_profit' => $spec['gp'],
                'display_order' => $spec['order'],
                'is_system' => true,
            ]);
            $groupIds[$spec['code']] = $group->id;
        }

        $accountIds = [];
        foreach (self::STANDARD_ACCOUNTS as $acc) {
            $account = Account::query()->create([
                'company_id' => $companyId,
                'group_id' => $groupIds[$acc['group']],
                'code' => $acc['code'],
                'name' => $acc['name'],
                'normal_balance' => $acc['normal'],
                'account_subtype' => $acc['subtype'],
                'opening_balance_minor' => 0,
                'opening_balance_type' => $acc['normal'],
                'currency' => $baseCurrency,
                'is_system' => true,
                'is_active' => true,
            ]);
            $accountIds[$acc['code']] = $account->id;
        }

        return ['groups' => $groupIds, 'accounts' => $accountIds];
    }

    public function seedVoucherSeries(
        int $companyId,
        int $branchId,
        int $financialYearId,
        string $branchCode,
        string $fyCode,
    ): void {
        foreach (self::DEFAULT_SERIES as $type => $short) {
            VoucherSeries::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'financial_year_id' => $financialYearId,
                'voucher_type' => $type,
                'prefix' => "{$short}/{$branchCode}/{$fyCode}/",
                'next_number' => 1,
                'padding' => 4,
            ]);
        }
    }
}
