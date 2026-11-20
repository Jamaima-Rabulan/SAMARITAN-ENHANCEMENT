<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_conversations', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('user_id')->nullable()->index();
            $t->uuid('session_id')->unique();
            $t->enum('channel', ['member', 'staff', 'public']);
            $t->string('title', 150)->nullable();
            $t->unsignedInteger('handed_off_to')->nullable();
            $t->timestamp('started_at')->useCurrent();
            $t->timestamp('last_message_at')->nullable();
        });

        Schema::create('chat_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversation_id')->constrained('chat_conversations')->cascadeOnDelete();
            $t->enum('role', ['user', 'assistant', 'tool']);
            $t->mediumText('content');
            $t->boolean('flagged')->default(false);
            $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('ai_knowledge_articles', function (Blueprint $t) {
            $t->id();
            $t->string('title', 150);
            $t->enum('category', ['plan', 'policy', 'faq', 'service']);
            $t->text('body');
            $t->boolean('is_public')->default(true);
            $t->unsignedInteger('updated_by')->nullable();
            $t->timestamps();
        });

        Schema::create('ai_agent_tasks', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('user_id')->index();
            $t->foreignId('conversation_id')->nullable()->constrained('chat_conversations')->nullOnDelete();
            $t->unsignedBigInteger('message_id')->nullable()->index();
            $t->string('goal', 255);
            $t->enum('status', ['running', 'waiting', 'done', 'failed'])->default('running');
            $t->timestamps();
        });

        Schema::create('ai_agent_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('task_id')->constrained('ai_agent_tasks')->cascadeOnDelete();
            $t->unsignedInteger('requested_by')->index();
            $t->string('requested_role', 20);
            $t->string('tool_name', 60);
            $t->string('summary', 255);
            $t->json('input_json');
            $t->json('result_json')->nullable();
            $t->enum('status', ['proposed', 'approved', 'rejected', 'executed', 'failed'])->default('proposed')->index();
            $t->unsignedInteger('approved_by')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
        });

        Schema::create('payment_reminders', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('member_id')->index();
            $t->unsignedInteger('user_id');
            $t->date('remind_on');
            $t->string('note', 255)->nullable();
            $t->unsignedBigInteger('agent_action_id')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['payment_reminders', 'ai_agent_actions', 'ai_agent_tasks', 'ai_knowledge_articles', 'chat_messages', 'chat_conversations'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
