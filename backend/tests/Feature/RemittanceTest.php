<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Remittance API tests using temporary SQLite fixtures only. */
class RemittanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Fail closed if PHPUnit has not selected an isolated in-memory database.
        if (DB::getDefaultConnection() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('RemittanceTest requires SQLite :memory:; refusing to run against another database.');
        }

        // Required by auth:sanctum,api middleware.
(require database_path(
    'migrations/2026_10_13_130242_create_personal_access_tokens_table.php'
))->up();

        // Required by RequireActiveAccount middleware.
Schema::create('two_factor_secrets', function (Blueprint $table) {
    $table->integer('user_id')->primary();
    $table->timestamp('confirmed_at')->nullable();
});

        config(['jwt.secret' => str_repeat('s', 64), 'cache.default' => 'array']);

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('code');
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('role_id');
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->string('email')->unique();
            $t->string('password_hash');
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('full_name')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('auth_version')->default(1);
            $t->timestamps();
        });
        Schema::create('agent_remittances', function (Blueprint $t) {
            $t->id();
            $t->string('reference_code');
            $t->unsignedBigInteger('agent_id');
            $t->unsignedBigInteger('branch_manager_id')->nullable();
            $t->unsignedBigInteger('manager_remittance_id')->nullable();
            $t->integer('payment_count')->default(0);
            $t->decimal('total_collected', 12, 2)->default(0);
            $t->decimal('total_incentive', 12, 2)->default(0);
            $t->decimal('net_to_remit', 12, 2)->default(0);
            $t->string('payment_method')->default('cash');
            $t->text('notes')->nullable();
            $t->string('status')->default('submitted');
            $t->unsignedBigInteger('verified_by')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->text('rejection_reason')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamps();
        });
        Schema::create('manager_remittances', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('manager_id');
            $t->string('reference_code');
            $t->string('payment_method');
            $t->text('notes')->nullable();
            $t->integer('remittance_count')->default(0);
            $t->decimal('total_collected', 12, 2)->default(0);
            $t->decimal('total_incentive', 12, 2)->default(0);
            $t->decimal('net_to_remit', 12, 2)->default(0);
            $t->string('status')->default('submitted');
            $t->unsignedBigInteger('verified_by')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->text('rejection_reason')->nullable();
            $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('member_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('payment_method_id')->nullable();
            $t->unsignedBigInteger('remittance_id')->nullable();
            $t->decimal('amount', 12, 2)->default(0);
            $t->decimal('incentive_amount', 12, 2)->default(0);
            $t->string('status')->default('paid');
            $t->boolean('is_ledger_import')->default(false);
            $t->date('payment_date')->nullable();
        });
        Schema::create('members', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('agent_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('plan_id');
        });
        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('name');
        });
        Schema::create('payment_methods', function (Blueprint $t) {
            $t->id();
            $t->string('code');
            $t->string('name');
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            foreach (['user_id', 'user_email', 'user_role', 'action', 'table_name', 'record_id', 'old_values', 'new_values', 'ip_address', 'user_agent'] as $column) {
                $t->text($column)->nullable();
            }
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->id();
            $t->string('type');
            $t->string('title');
            $t->text('message');
            $t->unsignedBigInteger('target_user_id')->nullable();
            $t->unsignedBigInteger('target_role_id')->nullable();
            $t->string('related_table')->nullable();
            $t->unsignedBigInteger('related_id')->nullable();
            $t->boolean('is_read')->default(false);
            $t->timestamp('created_at')->nullable();
        });

        DB::table('roles')->insert([
            ['id' => 1, 'code' => 'agent'],
            ['id' => 2, 'code' => 'manager'],
            ['id' => 3, 'code' => 'admin'],
            ['id' => 4, 'code' => 'superadmin'],
            ['id' => 5, 'code' => 'customer'],
        ]);
    }

    private function actor(int $roleId, int $branchId = 1): User
    {
        $id = DB::table('users')->insertGetId([
            'role_id' => $roleId,
            'branch_id' => $branchId,
            'email' => 'remit-test-'.bin2hex(random_bytes(6)).'@example.test',
            'password_hash' => bcrypt('test-only-password'),
            'full_name' => 'Remittance Test Actor',
            'is_active' => 1,
            'auth_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);


        DB::table('two_factor_secrets')->insert([
    'user_id' => $id,
    'confirmed_at' => now(),
]);

    if (! Schema::hasTable('sessions')) {
    Schema::create('sessions', function (Blueprint $table) {
        $table->string('token_hash', 64)->primary();
        $table->unsignedInteger('user_id');
        $table->timestamp('expires_at');
        $table->string('ip_address', 45)->nullable();
        $table->string('user_agent', 500)->nullable();
        $table->timestamp('last_active_at')->nullable();
    });
}

        return User::findOrFail($id);
    }

    private function headers(User $user): array
    {
        return ['Authorization' => 'Bearer '.auth('api')->login($user)];
    }

    private function agentRemittance(User $agent, string $status = 'submitted', ?int $managerRemittanceId = null): int
    {
        return DB::table('agent_remittances')->insertGetId([
            'reference_code' => 'TEST-'.bin2hex(random_bytes(4)),
            'agent_id' => $agent->id,
            'manager_remittance_id' => $managerRemittanceId,
            'payment_count' => 1,
            'total_collected' => 100,
            'total_incentive' => 10,
            'net_to_remit' => 90,
            'payment_method' => 'cash',
            'status' => $status,
            'submitted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_agent_submission_rejects_duplicate_payment_ids(): void
    {
        $agent = $this->actor(1);
        $this->postJson('/api/v1/agent/remittances', [
            'payment_ids' => [10, 10], 'payment_method' => 'cash',
        ], $this->headers($agent))->assertStatus(422);
        $this->assertDatabaseCount('agent_remittances', 0);
    }

    public function test_manager_submission_rejects_duplicate_remittance_ids(): void
    {
        $manager = $this->actor(2);
        $this->postJson('/api/v1/remittances/manager', [
            'remittance_ids' => [10, 10], 'payment_method' => 'cash',
        ], $this->headers($manager))->assertStatus(422);
        $this->assertDatabaseCount('manager_remittances', 0);
    }

    public function test_agent_submission_rejects_invalid_payment_method(): void
    {
        $agent = $this->actor(1);
        $this->postJson('/api/v1/agent/remittances', [
            'payment_ids' => [10], 'payment_method' => 'paymongo',
        ], $this->headers($agent))->assertStatus(422);
    }

    public function test_rejection_requires_a_reason(): void
    {
        $manager = $this->actor(2);
        $this->postJson('/api/v1/remittances/agent/1/reject', [], $this->headers($manager))
            ->assertStatus(422);
    }

    public function test_manager_cannot_decide_another_branch_agent_remittance(): void
    {
        $manager = $this->actor(2, 1);
        $otherBranchAgent = $this->actor(1, 2);
        $id = $this->agentRemittance($otherBranchAgent);

        $this->postJson("/api/v1/remittances/agent/{$id}/verify", [], $this->headers($manager))
            ->assertStatus(404);
        $this->assertDatabaseHas('agent_remittances', ['id' => $id, 'status' => 'submitted']);
    }

    public function test_agent_remittance_cannot_be_verified_twice(): void
    {
        $manager = $this->actor(2, 1);
        $agent = $this->actor(1, 1);
        $id = $this->agentRemittance($agent, 'verified');

        $this->postJson("/api/v1/remittances/agent/{$id}/verify", [], $this->headers($manager))
            ->assertStatus(409);
    }

    public function test_manager_cannot_forward_unverified_agent_remittance(): void
    {
        $manager = $this->actor(2, 1);
        $agent = $this->actor(1, 1);
        $id = $this->agentRemittance($agent, 'submitted');

        $this->postJson('/api/v1/remittances/manager', [
            'remittance_ids' => [$id], 'payment_method' => 'bank_transfer',
        ], $this->headers($manager))->assertStatus(422);
        $this->assertDatabaseCount('manager_remittances', 0);
    }

    public function test_manager_cannot_forward_already_linked_agent_remittance(): void
    {
        $manager = $this->actor(2, 1);
        $agent = $this->actor(1, 1);
        $id = $this->agentRemittance($agent, 'verified', 99);

        $this->postJson('/api/v1/remittances/manager', [
            'remittance_ids' => [$id], 'payment_method' => 'paymaya',
        ], $this->headers($manager))->assertStatus(422);
        $this->assertDatabaseCount('manager_remittances', 0);
    }
}
