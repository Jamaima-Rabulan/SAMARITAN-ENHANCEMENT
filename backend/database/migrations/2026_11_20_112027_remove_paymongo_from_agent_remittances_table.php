<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE agent_remittances
            MODIFY payment_method
            ENUM('cash', 'gcash', 'paymaya', 'bank_transfer')
            NOT NULL DEFAULT 'cash'
        ");

        Schema::table('agent_remittances', function ($table) {
            $table->dropColumn([
                'paymongo_session_id',
                'paymongo_checkout_url',
            ]);
        });
    }
    public function down(): void
{
    Schema::table('agent_remittances', function ($table) {
        $table->string('paymongo_session_id', 120)->nullable();
        $table->string('paymongo_checkout_url', 500)->nullable();
    });


    DB::statement("
    ALTER TABLE agent_remittances
    MODIFY payment_method
    ENUM('paymongo_gcash', 'paymongo_card', 'gcash', 'bank_transfer', 'cash')
    NOT NULL DEFAULT 'paymongo_gcash'
");
}




};