<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('two_factor_secrets', function (Blueprint $t) {
            $t->unsignedInteger('user_id')->primary();
            $t->text('secret');
            $t->text('recovery_codes')->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->bigInteger('last_counter')->default(-1);
            $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::create('auth_challenges', function (Blueprint $t) {
            $t->string('token_hash', 64)->primary();
            $t->unsignedInteger('user_id');
            $t->timestamp('expires_at');
            $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::create('auth_failures', function (Blueprint $t) {
            $t->string('email', 255)->primary();
            $t->unsignedInteger('attempts')->default(0);
            $t->timestamp('locked_until')->nullable();
        });
        Schema::table('users', fn (Blueprint $t) => $t->unsignedInteger('auth_version')->default(1));
        Schema::table('sessions', fn (Blueprint $t) => $t->timestamp('last_active_at')->nullable());
        Schema::table('branches', function (Blueprint $t) {
            $t->unsignedInteger('manager_id')->nullable();
            $t->foreign('manager_id')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('schedules', function (Blueprint $t) {
            $t->unsignedInteger('claim_id')->nullable()->index();
            $t->foreign('claim_id')->references('id')->on('claims')->nullOnDelete();
            $t->string('pickup_venue', 500)->nullable();
        });
        Schema::table('beneficiaries', function (Blueprint $t) {
            $t->unsignedInteger('user_id')->nullable();
            $t->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('plan_transfers', function (Blueprint $t) {
            $t->unsignedInteger('beneficiary_id')->nullable();
            $t->string('decision_reason', 500)->nullable();
            $t->timestamp('requested_at')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->foreign('beneficiary_id')->references('id')->on('beneficiaries')->nullOnDelete();
        });
        Schema::table('certificates', function (Blueprint $t) {
            $t->string('pdf_path')->nullable();
            $t->string('document_hash', 64)->nullable();
        });
        Schema::create('notification_reads', function (Blueprint $t) {
            $t->unsignedInteger('notification_id');
            $t->unsignedInteger('user_id');
            $t->timestamp('read_at');
            $t->primary(['notification_id', 'user_id']);
        });
        Schema::create('scheduled_notice_deliveries', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 40);
            $t->unsignedInteger('member_id');
            $t->date('notice_date');
            $t->unique(['kind', 'member_id', 'notice_date']);
        });
        DB::table('system_settings')->updateOrInsert(['setting_key' => 'reminder_days_before'], ['setting_value' => '2', 'setting_type' => 'number']);
        DB::table('system_settings')->where('setting_key', 'company_address')->where('setting_value', 'Purok 4, Brgy. Hacienda Conchita, San Dionisio, Iloilo')->update(['setting_value' => 'Confirm the Samaritan client address in Administration settings']);
        foreach (['ai_enabled' => '1', 'ai_daily_message_limit' => '100'] as $k => $v) {
            DB::table('system_settings')->updateOrInsert(['setting_key' => $k], ['setting_value' => $v, 'setting_type' => 'number']);
        }
    }

    public function down(): void
    {
        // Do not automatically discard financial history or authentication state.
        throw new RuntimeException('Restore the pre-upgrade database backup to roll back this release.');
    }
};
