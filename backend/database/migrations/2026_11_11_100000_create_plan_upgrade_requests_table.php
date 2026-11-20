<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_upgrade_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('member_id');
            $table->unsignedInteger('requested_by');
            $table->unsignedInteger('current_plan_id');
            $table->unsignedInteger('target_plan_id');
            $table->string('current_plan_name', 200);
            $table->string('target_plan_name', 200);
            $table->decimal('current_monthly_amount', 10, 2);
            $table->decimal('target_monthly_amount', 10, 2);
            $table->unsignedSmallInteger('target_duration_months');
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('pending');
            $table->text('review_note')->nullable();
            $table->unsignedInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['member_id', 'status']);
            $table->foreign('member_id')->references('id')->on('members');
            $table->foreign('requested_by')->references('id')->on('users');
            $table->foreign('current_plan_id')->references('id')->on('plans');
            $table->foreign('target_plan_id')->references('id')->on('plans');
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_upgrade_requests');
    }
};
