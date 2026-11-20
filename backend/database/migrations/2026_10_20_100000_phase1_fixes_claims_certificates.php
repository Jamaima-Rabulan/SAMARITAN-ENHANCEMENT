<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE members ADD COLUMN inactive_since DATETIME NULL AFTER penalty_applied_at');
        DB::statement("UPDATE members m SET inactive_since = COALESCE((SELECT MIN(applied_at) FROM member_penalties p WHERE p.member_id = m.id), NOW()) WHERE m.status = 'inactive'");
        DB::statement('ALTER TABLE payments ADD COLUMN is_ledger_import TINYINT(1) NOT NULL DEFAULT 0 AFTER remittance_id');
        DB::statement("UPDATE payments SET is_ledger_import = 1, incentive_amount = 0 WHERE notes LIKE '[Ledger import]%' AND remittance_id IS NULL");
        DB::statement('ALTER TABLE claims ADD COLUMN deceased_name VARCHAR(200) NULL AFTER claim_type, ADD COLUMN date_of_death DATE NULL AFTER deceased_name,
            ADD COLUMN attachment_name VARCHAR(255) NULL AFTER attachment_path, ADD COLUMN attachment_mime VARCHAR(100) NULL AFTER attachment_name,
            ADD COLUMN filed_by INT NULL, ADD COLUMN reviewed_by INT NULL, ADD COLUMN reviewed_at DATETIME NULL, ADD COLUMN review_note VARCHAR(500) NULL, ADD COLUMN released_by INT NULL');
        DB::statement('CREATE TABLE certificates (
            id INT AUTO_INCREMENT PRIMARY KEY, member_id INT NOT NULL UNIQUE, certificate_no VARCHAR(40) NOT NULL UNIQUE, token VARCHAR(64) NOT NULL UNIQUE,
            issued_by INT NULL, issued_at DATETIME NOT NULL, INDEX (token)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS certificates');
        DB::statement('ALTER TABLE claims DROP COLUMN deceased_name, DROP COLUMN date_of_death, DROP COLUMN attachment_name, DROP COLUMN attachment_mime, DROP COLUMN filed_by, DROP COLUMN reviewed_by, DROP COLUMN reviewed_at, DROP COLUMN review_note, DROP COLUMN released_by');
        DB::statement('ALTER TABLE payments DROP COLUMN is_ledger_import');
        DB::statement('ALTER TABLE members DROP COLUMN inactive_since');
    }
};
