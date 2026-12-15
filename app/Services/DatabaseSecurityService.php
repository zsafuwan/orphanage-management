<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class DatabaseSecurityService
{
    public const PGSQL_OPERATIONAL_TABLES = [
        'Organization',
        'Child',
        'Education_Record',
        'Medical_Record',
        'Health_Appointment',
        'Welfare_FollowUp',
        'Subject',
        'Subject_Result',
    ];

    public const DEFAULT_MAX_FAILED_ATTEMPTS = 5;
    public const DEFAULT_LOCKOUT_MINUTES = 15;

    public function __construct(
        private readonly WelfareRequestRecords $welfare,
    ) {
    }

    /**
     * Provision all 5 database-level security controls across Local PostgreSQL and SQL Server.
     *
     * @return array<int, array<string, mixed>>
     */
    public function applyAll(): array
    {
        $results = [];

        $results[] = $this->applyPasswordPolicies();
        $results[] = $this->applyAccessRolesAndPrivileges();
        $results[] = $this->applyRowAndColumnSecurity();
        $results[] = $this->applyAuditTrail();
        $results[] = $this->applyAccountLockout();

        return $results;
    }

    /**
     * Verify all 5 database-level security controls with live assertions.
     *
     * @return array<int, array{control: string, passed: bool, details: string}>
     */
    public function verifyAll(): array
    {
        return [
            $this->verifyPasswordPolicies(),
            $this->verifyRowAndColumnSecurity(),
            $this->verifyAuditTrail(),
            $this->verifyAccessRolesAndPrivileges(),
            $this->verifyAccountLockout(),
        ];
    }

    /**
     * Control 1: Database-level Password Policies (PostgreSQL rules + validator function, SQL Server CHECK constraint).
     */
    private function applyPasswordPolicies(): array
    {
        $pg = DB::connection('pgsql');

        $pg->unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS password_policy_rules (
    policy_id INT PRIMARY KEY DEFAULT 1,
    min_length INT NOT NULL DEFAULT 8,
    require_uppercase BOOLEAN NOT NULL DEFAULT TRUE,
    require_lowercase BOOLEAN NOT NULL DEFAULT TRUE,
    require_number BOOLEAN NOT NULL DEFAULT TRUE,
    require_symbol BOOLEAN NOT NULL DEFAULT TRUE,
    max_failed_attempts INT NOT NULL DEFAULT 5,
    lockout_minutes INT NOT NULL DEFAULT 15,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

INSERT INTO password_policy_rules (
    policy_id, min_length, require_uppercase, require_lowercase,
    require_number, require_symbol, max_failed_attempts, lockout_minutes, updated_at
)
VALUES (1, 8, TRUE, TRUE, TRUE, TRUE, 5, 15, NOW())
ON CONFLICT (policy_id) DO UPDATE SET
    min_length = EXCLUDED.min_length,
    require_uppercase = EXCLUDED.require_uppercase,
    require_lowercase = EXCLUDED.require_lowercase,
    require_number = EXCLUDED.require_number,
    require_symbol = EXCLUDED.require_symbol,
    max_failed_attempts = EXCLUDED.max_failed_attempts,
    lockout_minutes = EXCLUDED.lockout_minutes,
    updated_at = NOW();

CREATE OR REPLACE FUNCTION fn_validate_password_strength(pw TEXT)
RETURNS BOOLEAN
LANGUAGE plpgsql
AS $$
DECLARE
    rule_rec RECORD;
BEGIN
    SELECT * INTO rule_rec FROM password_policy_rules WHERE policy_id = 1;
    IF NOT FOUND THEN
        RETURN pw IS NOT NULL AND LENGTH(pw) >= 8;
    END IF;

    IF pw IS NULL OR LENGTH(pw) < rule_rec.min_length THEN
        RETURN FALSE;
    END IF;
    IF rule_rec.require_uppercase AND pw !~ '[A-Z]' THEN
        RETURN FALSE;
    END IF;
    IF rule_rec.require_lowercase AND pw !~ '[a-z]' THEN
        RETURN FALSE;
    END IF;
    IF rule_rec.require_number AND pw !~ '[0-9]' THEN
        RETURN FALSE;
    END IF;
    IF rule_rec.require_symbol AND pw !~ '[^A-Za-z0-9]' THEN
        RETURN FALSE;
    END IF;

    RETURN TRUE;
END;
$$;
SQL);

        $sqlsrvNote = 'SQL Server offline (skipped)';
        try {
            $sqlsrvSql = <<<'SQL'
IF OBJECT_ID('dbo.[User]', 'U') IS NOT NULL
AND NOT EXISTS (
    SELECT 1 FROM sys.check_constraints
    WHERE name = 'CHK_User_Password_Hashed'
      AND parent_object_id = OBJECT_ID('dbo.[User]')
)
BEGIN
    ALTER TABLE dbo.[User] WITH NOCHECK
    ADD CONSTRAINT CHK_User_Password_Hashed
    CHECK (
        Password IS NULL OR (
            LEN(Password) >= 60 AND (
                Password LIKE '$2y$%' OR Password LIKE '$2a$%' OR Password LIKE '$2b$%'
            )
        )
    );
END
SQL;
            $this->welfare->statement($sqlsrvSql);
            $sqlsrvNote = 'SQL Server CHK_User_Password_Hashed active';
        } catch (Throwable $e) {
            $sqlsrvNote = 'SQL Server note: '.$e->getMessage();
        }

        return [
            'control' => '1. Password Policies',
            'status' => 'APPLIED',
            'details' => "PostgreSQL password_policy_rules + fn_validate_password_strength(); {$sqlsrvNote}",
        ];
    }

    /**
     * Control 2: Row & Column Level Security (Views + PostgreSQL RLS policies).
     */
    private function applyRowAndColumnSecurity(): array
    {
        $pg = DB::connection('pgsql');

        $pg->unprepared(<<<'SQL'
CREATE OR REPLACE VIEW vw_child_public_summary AS
SELECT
    "Child_Id",
    "Child_Name",
    "Child_Gender",
    "Orphanage_Id",
    DATE_PART('year', AGE(CURRENT_DATE, "Child_Date_Of_Birth"))::INT AS "Age_Years"
FROM "Child";

CREATE OR REPLACE VIEW vw_child_care_summary AS
SELECT
    c."Child_Id",
    c."Child_Name",
    c."Orphanage_Id",
    (SELECT COUNT(*) FROM "Medical_Record" m WHERE m."Child_Id" = c."Child_Id") AS "Medical_Record_Count",
    (SELECT MAX(e."Child_Result") FROM "Education_Record" e WHERE e."Child_Id" = c."Child_Id") AS "Best_Result"
FROM "Child" c;

CREATE OR REPLACE VIEW vw_organization_public AS
SELECT
    "Organization_Id",
    "Organization_Name",
    "Organization_Address",
    CASE
        WHEN LENGTH("Organization_ConNum") > 4
            THEN REPEAT('*', LENGTH("Organization_ConNum") - 4) || RIGHT("Organization_ConNum", 4)
        ELSE '****'
    END AS "Masked_Phone",
    CASE
        WHEN POSITION('@' IN "Organization_Email") > 1
            THEN LEFT("Organization_Email", 2) || '***' || SUBSTRING("Organization_Email" FROM POSITION('@' IN "Organization_Email"))
        ELSE '***'
    END AS "Masked_Email"
FROM "Organization";

GRANT SELECT ON vw_child_public_summary, vw_child_care_summary, vw_organization_public
    TO hh_admin_role, hh_director_role, hh_staff_role, hh_readonly_role;

ALTER TABLE "Child" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "Medical_Record" ENABLE ROW LEVEL SECURITY;

DROP POLICY IF EXISTS rls_child_admin_all ON "Child";
CREATE POLICY rls_child_admin_all ON "Child"
    FOR ALL TO hh_admin_role
    USING (TRUE)
    WITH CHECK (TRUE);

DROP POLICY IF EXISTS rls_child_orphanage_scope ON "Child";
CREATE POLICY rls_child_orphanage_scope ON "Child"
    FOR ALL TO hh_director_role, hh_staff_role
    USING (
        NULLIF(current_setting('app.current_orphanage_id', true), '') IS NOT NULL
        AND "Orphanage_Id" = NULLIF(current_setting('app.current_orphanage_id', true), '')::INT
    )
    WITH CHECK (
        NULLIF(current_setting('app.current_orphanage_id', true), '') IS NOT NULL
        AND "Orphanage_Id" = NULLIF(current_setting('app.current_orphanage_id', true), '')::INT
    );

DROP POLICY IF EXISTS rls_medical_admin_all ON "Medical_Record";
CREATE POLICY rls_medical_admin_all ON "Medical_Record"
    FOR ALL TO hh_admin_role
    USING (TRUE)
    WITH CHECK (TRUE);

DROP POLICY IF EXISTS rls_medical_orphanage_scope ON "Medical_Record";
CREATE POLICY rls_medical_orphanage_scope ON "Medical_Record"
    FOR ALL TO hh_director_role, hh_staff_role
    USING (
        EXISTS (
            SELECT 1 FROM "Child" c
            WHERE c."Child_Id" = "Medical_Record"."Child_Id"
              AND NULLIF(current_setting('app.current_orphanage_id', true), '') IS NOT NULL
              AND c."Orphanage_Id" = NULLIF(current_setting('app.current_orphanage_id', true), '')::INT
        )
    );
SQL);

        $sqlsrvNote = 'SQL Server offline (skipped)';
        try {
            $this->welfare->statement("IF OBJECT_ID('dbo.vw_User_Safe', 'V') IS NOT NULL DROP VIEW dbo.vw_User_Safe;");
            $this->welfare->statement(<<<'SQL'
CREATE VIEW dbo.vw_User_Safe AS
SELECT User_Id, Username, Role, Email, Phone
FROM dbo.[User];
SQL);
            $sqlsrvNote = 'SQL Server dbo.vw_User_Safe active';
        } catch (Throwable $e) {
            $sqlsrvNote = 'SQL Server note: '.$e->getMessage();
        }

        return [
            'control' => '2. Row & Column Level Security',
            'status' => 'APPLIED',
            'details' => "PostgreSQL 3 masked views + RLS on Child & Medical_Record; {$sqlsrvNote}",
        ];
    }

    /**
     * Control 3: Audit Trail (security_audit_log + triggers on all 8 operational PostgreSQL tables + SQL Server log table).
     */
    private function applyAuditTrail(): array
    {
        $pg = DB::connection('pgsql');

        $pg->unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS security_audit_log (
    audit_id BIGSERIAL PRIMARY KEY,
    event_time TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    db_user TEXT NOT NULL DEFAULT current_user,
    table_name TEXT NOT NULL,
    operation TEXT NOT NULL,
    record_id TEXT NULL,
    old_data JSONB NULL,
    new_data JSONB NULL,
    client_ip TEXT NULL
);

CREATE OR REPLACE FUNCTION fn_security_audit_trigger()
RETURNS TRIGGER
LANGUAGE plpgsql
SECURITY DEFINER
AS $$
DECLARE
    v_record_id TEXT := NULL;
    v_old JSONB := NULL;
    v_new JSONB := NULL;
BEGIN
    IF TG_OP = 'DELETE' THEN
        v_old := to_jsonb(OLD);
        v_record_id := COALESCE(
            v_old->>'Child_Id',
            v_old->>'Organization_Id',
            v_old->>'Education_Id',
            v_old->>'Medical_Id',
            v_old->>'Appointment_Id',
            v_old->>'Followup_Id',
            v_old->>'Subject_Id'
        );
        INSERT INTO security_audit_log (table_name, operation, record_id, old_data, new_data)
        VALUES (TG_TABLE_NAME, TG_OP, v_record_id, v_old, NULL);
        RETURN OLD;
    ELSIF TG_OP = 'UPDATE' THEN
        v_old := to_jsonb(OLD);
        v_new := to_jsonb(NEW);
        v_record_id := COALESCE(
            v_new->>'Child_Id',
            v_new->>'Organization_Id',
            v_new->>'Education_Id',
            v_new->>'Medical_Id',
            v_new->>'Appointment_Id',
            v_new->>'Followup_Id',
            v_new->>'Subject_Id'
        );
        INSERT INTO security_audit_log (table_name, operation, record_id, old_data, new_data)
        VALUES (TG_TABLE_NAME, TG_OP, v_record_id, v_old, v_new);
        RETURN NEW;
    ELSE
        v_new := to_jsonb(NEW);
        v_record_id := COALESCE(
            v_new->>'Child_Id',
            v_new->>'Organization_Id',
            v_new->>'Education_Id',
            v_new->>'Medical_Id',
            v_new->>'Appointment_Id',
            v_new->>'Followup_Id',
            v_new->>'Subject_Id'
        );
        INSERT INTO security_audit_log (table_name, operation, record_id, old_data, new_data)
        VALUES (TG_TABLE_NAME, TG_OP, v_record_id, NULL, v_new);
        RETURN NEW;
    END IF;
END;
$$;
SQL);

        foreach (self::PGSQL_OPERATIONAL_TABLES as $table) {
            $trgName = 'trg_audit_'.strtolower($table);
            $pg->unprepared(<<<SQL
DROP TRIGGER IF EXISTS {$trgName} ON "{$table}";
CREATE TRIGGER {$trgName}
    AFTER INSERT OR UPDATE OR DELETE ON "{$table}"
    FOR EACH ROW EXECUTE FUNCTION fn_security_audit_trigger();
SQL);
        }

        $pg->unprepared(<<<'SQL'
REVOKE ALL ON security_audit_log FROM PUBLIC;
REVOKE UPDATE, DELETE ON security_audit_log FROM hh_admin_role, hh_director_role, hh_staff_role, hh_readonly_role;
GRANT SELECT, INSERT ON security_audit_log TO hh_admin_role;
GRANT USAGE, SELECT ON SEQUENCE security_audit_log_audit_id_seq TO hh_admin_role;
SQL);

        $sqlsrvNote = 'SQL Server offline (skipped)';
        try {
            $this->welfare->statement(<<<'SQL'
IF OBJECT_ID('dbo.Security_Audit_Log', 'U') IS NULL
CREATE TABLE dbo.Security_Audit_Log (
    Audit_Id INT IDENTITY(1,1) PRIMARY KEY,
    Event_Time DATETIME2 NOT NULL DEFAULT SYSDATETIME(),
    Db_User NVARCHAR(128) NOT NULL DEFAULT SUSER_SNAME(),
    Table_Name NVARCHAR(128) NOT NULL,
    Operation NVARCHAR(30) NOT NULL,
    Record_Id NVARCHAR(64) NULL,
    Details NVARCHAR(MAX) NULL
);
SQL);
            $sqlsrvNote = 'SQL Server dbo.Security_Audit_Log active';
        } catch (Throwable $e) {
            $sqlsrvNote = 'SQL Server note: '.$e->getMessage();
        }

        return [
            'control' => '3. Audit Trail',
            'status' => 'APPLIED',
            'details' => "PostgreSQL security_audit_log + triggers on 8 tables; {$sqlsrvNote}",
        ];
    }

    /**
     * Control 4: Access Level / Database Roles & Least-Privilege Grants.
     */
    private function applyAccessRolesAndPrivileges(): array
    {
        $pg = DB::connection('pgsql');

        $pg->unprepared(<<<'SQL'
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'hh_admin_role') THEN
        CREATE ROLE hh_admin_role NOLOGIN;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'hh_director_role') THEN
        CREATE ROLE hh_director_role NOLOGIN;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'hh_staff_role') THEN
        CREATE ROLE hh_staff_role NOLOGIN;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'hh_readonly_role') THEN
        CREATE ROLE hh_readonly_role NOLOGIN;
    END IF;
END
$$;

REVOKE ALL ON "Organization", "Child", "Education_Record", "Medical_Record",
    "Health_Appointment", "Welfare_FollowUp", "Subject", "Subject_Result" FROM PUBLIC;
REVOKE ALL ON password_policy_rules FROM PUBLIC;

REVOKE ALL ON "Organization", "Child", "Education_Record", "Medical_Record",
    "Health_Appointment", "Welfare_FollowUp", "Subject", "Subject_Result"
    FROM hh_admin_role, hh_director_role, hh_staff_role, hh_readonly_role;

GRANT USAGE ON SCHEMA public TO hh_admin_role, hh_director_role, hh_staff_role, hh_readonly_role;

GRANT SELECT, INSERT, UPDATE, DELETE ON "Organization", "Child", "Education_Record",
    "Medical_Record", "Health_Appointment", "Welfare_FollowUp", "Subject", "Subject_Result"
    TO hh_admin_role;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO hh_admin_role;
GRANT SELECT ON password_policy_rules TO hh_admin_role;

GRANT SELECT, INSERT, UPDATE ON "Child", "Education_Record", "Medical_Record",
    "Health_Appointment", "Welfare_FollowUp", "Subject", "Subject_Result"
    TO hh_director_role;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO hh_director_role;

GRANT SELECT, INSERT, UPDATE ON "Child", "Education_Record", "Medical_Record",
    "Health_Appointment", "Welfare_FollowUp"
    TO hh_staff_role;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO hh_staff_role;
SQL);

        return [
            'control' => '4. Access Level / Roles & Privileges',
            'status' => 'APPLIED',
            'details' => 'PostgreSQL roles hh_admin_role, hh_director_role, hh_staff_role, hh_readonly_role with least-privilege grants',
        ];
    }

    /**
     * Control 5: Account Lockout (Database-backed failed-attempt tracking & lockout table).
     */
    private function applyAccountLockout(): array
    {
        $pg = DB::connection('pgsql');

        $pg->unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS account_lockouts (
    email VARCHAR(254) PRIMARY KEY,
    failed_attempts INT NOT NULL DEFAULT 0,
    last_failed_at TIMESTAMPTZ NULL,
    locked_until TIMESTAMPTZ NULL,
    last_ip VARCHAR(64) NULL,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

REVOKE ALL ON account_lockouts FROM PUBLIC;
GRANT SELECT, INSERT, UPDATE ON account_lockouts TO hh_admin_role;
SQL);

        return [
            'control' => '5. Account Lockout',
            'status' => 'APPLIED',
            'details' => 'PostgreSQL account_lockouts table + Fortify login lockout integration (5 attempts -> 15 min lock)',
        ];
    }

    /**
     * Return remaining lockout minutes if the email is currently locked, or null otherwise.
     */
    public function isAccountLocked(string $email): ?int
    {
        $normalized = strtolower(trim($email));
        if ($normalized === '') {
            return null;
        }

        try {
            $row = DB::connection('pgsql')->selectOne(
                'SELECT GREATEST(1, CEIL(EXTRACT(EPOCH FROM (locked_until - NOW())) / 60))::INT AS mins
                 FROM account_lockouts
                 WHERE email = ? AND locked_until IS NOT NULL AND locked_until > NOW()',
                [$normalized]
            );

            return $row ? (int) $row->mins : null;
        } catch (Throwable $e) {
            Log::warning('Account lockout check skipped: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Record a failed login attempt and lock the account when max attempts are reached.
     *
     * @return array{locked: bool, remaining_minutes: int, attempts: int}
     */
    public function recordFailedLogin(string $email, ?string $ip = null): array
    {
        $normalized = strtolower(trim($email));
        if ($normalized === '') {
            return ['locked' => false, 'remaining_minutes' => 0, 'attempts' => 0];
        }

        try {
            $pg = DB::connection('pgsql');
            $policy = $pg->selectOne('SELECT max_failed_attempts, lockout_minutes FROM password_policy_rules WHERE policy_id = 1');
            $maxAttempts = (int) ($policy->max_failed_attempts ?? self::DEFAULT_MAX_FAILED_ATTEMPTS);
            $lockMinutes = (int) ($policy->lockout_minutes ?? self::DEFAULT_LOCKOUT_MINUTES);

            $existing = $pg->selectOne('SELECT failed_attempts, locked_until FROM account_lockouts WHERE email = ?', [$normalized]);
            $attempts = $existing ? ((int) $existing->failed_attempts + 1) : 1;
            $locked = $attempts >= $maxAttempts;

            $pg->statement(
                "INSERT INTO account_lockouts (email, failed_attempts, last_failed_at, locked_until, last_ip, updated_at)
                 VALUES (?, ?, NOW(), CASE WHEN ? >= ? THEN NOW() + (? || ' minutes')::INTERVAL ELSE NULL END, ?, NOW())
                 ON CONFLICT (email) DO UPDATE SET
                    failed_attempts = account_lockouts.failed_attempts + 1,
                    last_failed_at = NOW(),
                    locked_until = CASE
                        WHEN account_lockouts.failed_attempts + 1 >= ? THEN NOW() + (? || ' minutes')::INTERVAL
                        ELSE account_lockouts.locked_until
                    END,
                    last_ip = EXCLUDED.last_ip,
                    updated_at = NOW()",
                [$normalized, 1, 1, $maxAttempts, (string) $lockMinutes, $ip, $maxAttempts, (string) $lockMinutes]
            );

            $this->logAuditEvent(
                'dbo.User',
                $locked ? 'ACCOUNT_LOCKED' : 'LOGIN_FAILED',
                $normalized,
                ['attempts' => $attempts, 'locked' => $locked, 'lockout_minutes' => $locked ? $lockMinutes : 0],
                $ip
            );

            return [
                'locked' => $locked,
                'remaining_minutes' => $locked ? $lockMinutes : 0,
                'attempts' => $attempts,
            ];
        } catch (Throwable $e) {
            Log::warning('Failed login tracking skipped: '.$e->getMessage());

            return ['locked' => false, 'remaining_minutes' => 0, 'attempts' => 0];
        }
    }

    /**
     * Clear failed-attempt counters and record a successful login audit event.
     */
    public function recordSuccessfulLogin(string $email, ?string $ip = null): void
    {
        $normalized = strtolower(trim($email));
        if ($normalized === '') {
            return;
        }

        try {
            DB::connection('pgsql')->statement(
                'INSERT INTO account_lockouts (email, failed_attempts, last_failed_at, locked_until, last_ip, updated_at)
                 VALUES (?, 0, NULL, NULL, ?, NOW())
                 ON CONFLICT (email) DO UPDATE SET
                    failed_attempts = 0,
                    locked_until = NULL,
                    last_ip = EXCLUDED.last_ip,
                    updated_at = NOW()',
                [$normalized, $ip]
            );

            $this->logAuditEvent('dbo.User', 'LOGIN_SUCCESS', $normalized, ['email' => $normalized], $ip);
        } catch (Throwable $e) {
            Log::warning('Successful login tracking skipped: '.$e->getMessage());
        }
    }

    /**
     * Append a security audit entry to PostgreSQL security_audit_log.
     */
    public function logAuditEvent(string $tableName, string $operation, ?string $recordId = null, ?array $newData = null, ?string $ip = null): void
    {
        try {
            DB::connection('pgsql')->statement(
                'INSERT INTO security_audit_log (table_name, operation, record_id, new_data, client_ip)
                 VALUES (?, ?, ?, ?::jsonb, ?)',
                [
                    $tableName,
                    $operation,
                    $recordId,
                    $newData !== null ? json_encode($newData, JSON_UNESCAPED_SLASHES) : null,
                    $ip,
                ]
            );
        } catch (Throwable) {
        }
    }

    private function verifyPasswordPolicies(): array
    {
        $pg = DB::connection('pgsql');
        $weak = (bool) ($pg->selectOne("SELECT fn_validate_password_strength('weak') AS ok")->ok ?? true);
        $strong = (bool) ($pg->selectOne("SELECT fn_validate_password_strength('StrongPass1!') AS ok")->ok ?? false);
        $sqlsrvChk = $this->welfare->query("SELECT name FROM sys.check_constraints WHERE name = 'CHK_User_Password_Hashed'");
        $hasChk = ! empty($sqlsrvChk);

        $passed = (! $weak) && $strong && $hasChk;

        return [
            'control' => '1. Password Policies',
            'passed' => $passed,
            'details' => sprintf(
                "fn_validate('weak')=%s, fn_validate('StrongPass1!')=%s, SQLSRV CHK_User_Password_Hashed=%s",
                $weak ? 'true' : 'false',
                $strong ? 'true' : 'false',
                $hasChk ? 'present' : 'missing'
            ),
        ];
    }

    private function verifyRowAndColumnSecurity(): array
    {
        $pg = DB::connection('pgsql');
        $pg->select('SELECT * FROM vw_child_public_summary LIMIT 1');
        $pg->select('SELECT * FROM vw_organization_public LIMIT 1');

        $rlsRows = $pg->select("SELECT relname, relrowsecurity FROM pg_class WHERE relname IN ('Child', 'Medical_Record') ORDER BY relname");
        $rlsEnabled = count($rlsRows) === 2 && collect($rlsRows)->every(fn ($r) => (bool) $r->relrowsecurity);

        $pg->beginTransaction();
        try {
            $pg->statement('SET LOCAL ROLE hh_staff_role');
            $pg->statement("SET LOCAL app.current_orphanage_id = '999999'");
            $scopedCount = (int) ($pg->selectOne('SELECT COUNT(*) AS c FROM "Child"')->c ?? -1);
        } finally {
            $pg->rollBack();
        }

        $safeCols = $this->welfare->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'vw_User_Safe'");
        $colNames = array_map(fn ($r) => strtolower((string) $r['COLUMN_NAME']), $safeCols);
        $hidesPassword = ! empty($colNames) && ! in_array('password', $colNames, true) && ! in_array('remember_token', $colNames, true);

        $passed = $rlsEnabled && $scopedCount === 0 && $hidesPassword;

        return [
            'control' => '2. Row & Column Level Security',
            'passed' => $passed,
            'details' => sprintf(
                'RLS enabled=%s, staff scoped count(orphanage=999999)=%d, vw_User_Safe hides Password=%s',
                $rlsEnabled ? 'yes' : 'no',
                $scopedCount,
                $hidesPassword ? 'yes' : 'no'
            ),
        ];
    }

    private function verifyAuditTrail(): array
    {
        $pg = DB::connection('pgsql');
        $marker = '__SEC_VERIFY_'.uniqid();
        $id = (int) $pg->table('Subject')->insertGetId(['Subject_Name' => $marker], 'Subject_Id');
        $pg->table('Subject')->where('Subject_Id', $id)->delete();

        $ops = $pg->select(
            "SELECT operation FROM security_audit_log WHERE table_name = 'Subject' AND record_id = ? ORDER BY audit_id ASC",
            [(string) $id]
        );
        $opNames = array_map(fn ($r) => $r->operation, $ops);
        $passed = in_array('INSERT', $opNames, true) && in_array('DELETE', $opNames, true);

        return [
            'control' => '3. Audit Trail',
            'passed' => $passed,
            'details' => 'Trigger captured operations on Subject('.$id.'): ['.implode(', ', $opNames).']',
        ];
    }

    private function verifyAccessRolesAndPrivileges(): array
    {
        $pg = DB::connection('pgsql');
        $viewOk = false;
        $medicalDenied = false;
        $deleteDenied = false;

        $pg->beginTransaction();
        try {
            $pg->statement('SET LOCAL ROLE hh_readonly_role');
            $pg->selectOne('SELECT COUNT(*) AS c FROM vw_child_public_summary');
            $viewOk = true;

            $pg->statement('SAVEPOINT sp_med');
            try {
                $pg->selectOne('SELECT COUNT(*) AS c FROM "Medical_Record"');
            } catch (Throwable) {
                $medicalDenied = true;
                $pg->statement('ROLLBACK TO SAVEPOINT sp_med');
            }

            $pg->statement('SAVEPOINT sp_del');
            try {
                $pg->statement('DELETE FROM "Child" WHERE 1 = 0');
            } catch (Throwable) {
                $deleteDenied = true;
                $pg->statement('ROLLBACK TO SAVEPOINT sp_del');
            }
        } finally {
            $pg->rollBack();
        }

        $passed = $viewOk && $medicalDenied && $deleteDenied;

        return [
            'control' => '4. Access Level / Roles & Privileges',
            'passed' => $passed,
            'details' => sprintf(
                'hh_readonly_role: view_select=%s, medical_table_denied=%s, child_delete_denied=%s',
                $viewOk ? 'yes' : 'no',
                $medicalDenied ? 'yes' : 'no',
                $deleteDenied ? 'yes' : 'no'
            ),
        ];
    }

    private function verifyAccountLockout(): array
    {
        $testEmail = 'lockout-verify@example.test';
        $pg = DB::connection('pgsql');
        $pg->table('account_lockouts')->where('email', $testEmail)->delete();

        for ($i = 0; $i < self::DEFAULT_MAX_FAILED_ATTEMPTS; $i++) {
            $this->recordFailedLogin($testEmail, '127.0.0.1');
        }

        $lockedMins = $this->isAccountLocked($testEmail);
        $pg->table('account_lockouts')->where('email', $testEmail)->delete();

        $passed = $lockedMins !== null && $lockedMins > 0;

        return [
            'control' => '5. Account Lockout',
            'passed' => $passed,
            'details' => $passed
                ? "5 failed logins triggered {$lockedMins}-minute lock in account_lockouts"
                : 'Failed to lock account after 5 failed attempts',
        ];
    }
}
