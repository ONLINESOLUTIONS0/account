<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->down();

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_vouchers_before_update
BEFORE UPDATE ON vouchers
FOR EACH ROW
BEGIN
    DECLARE v_count INT DEFAULT 0;
    DECLARE v_dr BIGINT DEFAULT 0;
    DECLARE v_cr BIGINT DEFAULT 0;

    IF OLD.status = 'POSTED' THEN
        IF NOT (
            NEW.status = 'REVERSED'
            AND NEW.reversed_by_voucher_id IS NOT NULL
            AND NEW.company_id = OLD.company_id
            AND NEW.branch_id = OLD.branch_id
            AND NEW.financial_year_id = OLD.financial_year_id
            AND NEW.voucher_type = OLD.voucher_type
            AND NEW.voucher_no = OLD.voucher_no
            AND NEW.voucher_date = OLD.voucher_date
            AND COALESCE(NEW.reference_no, '') = COALESCE(OLD.reference_no, '')
            AND COALESCE(NEW.narration, '') = COALESCE(OLD.narration, '')
            AND NEW.is_non_posting = OLD.is_non_posting
            AND COALESCE(NEW.reverses_voucher_id, 0) = COALESCE(OLD.reverses_voucher_id, 0)
        ) THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Posted vouchers are immutable; only status transition to REVERSED is allowed.';
        END IF;
    ELSEIF OLD.status IN ('REVERSED', 'CANCELLED') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Reversed or cancelled vouchers are permanently immutable.';
    ELSEIF NEW.status = 'POSTED' AND OLD.status <> 'POSTED' AND NEW.is_non_posting = 0 THEN
        SELECT
            COUNT(*),
            COALESCE(SUM(CASE WHEN entry_type = 'DR' THEN base_amount_minor ELSE 0 END), 0),
            COALESCE(SUM(CASE WHEN entry_type = 'CR' THEN base_amount_minor ELSE 0 END), 0)
        INTO v_count, v_dr, v_cr
        FROM ledger_entries
        WHERE voucher_id = NEW.id;

        IF v_count < 2 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'A posted voucher requires at least 2 ledger entries.';
        END IF;

        IF v_dr <= 0 OR v_dr <> v_cr THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Unbalanced voucher: total debits must equal total credits and be > 0.';
        END IF;
    END IF;
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_vouchers_before_delete
BEFORE DELETE ON vouchers
FOR EACH ROW
BEGIN
    IF OLD.status IN ('POSTED', 'REVERSED', 'CANCELLED') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Finalized vouchers cannot be deleted.';
    END IF;
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_ledger_entries_before_insert
BEFORE INSERT ON ledger_entries
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(32);

    SELECT status INTO v_status FROM vouchers WHERE id = NEW.voucher_id;
    IF v_status IN ('POSTED', 'REVERSED', 'CANCELLED') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Cannot insert ledger entries into a finalized voucher.';
    END IF;
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_ledger_entries_before_update
BEFORE UPDATE ON ledger_entries
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(32);

    SELECT status INTO v_status FROM vouchers WHERE id = OLD.voucher_id;
    IF v_status IN ('POSTED', 'REVERSED', 'CANCELLED') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Ledger entries of a finalized voucher are immutable.';
    END IF;
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_ledger_entries_before_delete
BEFORE DELETE ON ledger_entries
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(32);

    SELECT status INTO v_status FROM vouchers WHERE id = OLD.voucher_id;
    IF v_status IN ('POSTED', 'REVERSED', 'CANCELLED') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Ledger entries of a finalized voucher cannot be deleted.';
    END IF;
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_audit_logs_before_update
BEFORE UPDATE ON audit_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Audit logs are strictly append-only and cannot be modified.';
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_audit_logs_before_delete
BEFORE DELETE ON audit_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Audit logs are strictly append-only and cannot be deleted.';
END
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_audit_logs_before_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_audit_logs_before_update');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_ledger_entries_before_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_ledger_entries_before_update');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_ledger_entries_before_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_vouchers_before_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_vouchers_before_update');
    }
};
