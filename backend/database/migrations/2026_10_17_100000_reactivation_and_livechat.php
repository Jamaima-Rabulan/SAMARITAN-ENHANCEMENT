<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE members ADD COLUMN activation_fee_due DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER penalty_amount');
        DB::statement("ALTER TABLE chat_conversations ADD COLUMN mode ENUM('ai','waiting','human') NOT NULL DEFAULT 'ai' AFTER channel, ADD COLUMN branch_id INT UNSIGNED NULL AFTER mode, ADD COLUMN handoff_requested_at TIMESTAMP NULL");
        DB::statement("ALTER TABLE chat_messages MODIFY role ENUM('user','assistant','tool','staff','system') NOT NULL, ADD COLUMN sender_name VARCHAR(150) NULL AFTER role");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE members DROP COLUMN activation_fee_due');
        DB::statement('ALTER TABLE chat_conversations DROP COLUMN mode, DROP COLUMN branch_id, DROP COLUMN handoff_requested_at');
        DB::statement('ALTER TABLE chat_messages DROP COLUMN sender_name');
    }
};
