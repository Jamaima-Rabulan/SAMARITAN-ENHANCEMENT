<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('payment_methods')->whereIn('code', ['paymongo_gcash', 'paymongo_card'])->delete();
        DB::table('payment_methods')->where('code', 'gcash')->update(['name' => 'GCash']);
        DB::table('payment_methods')->updateOrInsert(['code' => 'paymaya'], ['name' => 'PayMaya', 'requires_proof' => 1, 'requires_verification' => 1, 'is_active' => 1]);
        DB::table('system_settings')->where('setting_key', 'like', 'paymongo%')->delete();
        foreach (['paymaya_number' => '0975-192-3549', 'paymaya_name' => 'Samaritan Funeral Services'] as $k => $v) {
            DB::table('system_settings')->updateOrInsert(['setting_key' => $k], ['setting_value' => $v]);
        }
        DB::table('ai_knowledge_articles')->where('title', 'How to pay')->update(['body' => 'Members can pay (a) in cash to their field agent, who gives a receipt and remits to the branch; (b) in cash at the branch office; or (c) by GCash, PayMaya or bank transfer and upload the proof for verification. Payments made by GCash, PayMaya or bank transfer are marked "awaiting verification" until the administrator confirms them.', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('payment_methods')->where('code', 'paymaya')->delete();
        DB::table('system_settings')->whereIn('setting_key', ['paymaya_number', 'paymaya_name'])->delete();
    }
};
