<?php

namespace Tests\Feature;

use App\Models\KnowledgeArticle;
use App\Models\Promotion;
use App\Models\User;
use App\Services\AiGateway;
use App\Services\Audit;
use App\Services\CertificateService;
use App\Services\EnrollmentService;
use App\Services\PaymentService;
use App\Services\PromptBuilder;
use App\Services\Totp;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class DocumentAlignmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['jwt.secret' => str_repeat('t', 64), 'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'cache.default' => 'array']);
        DB::unprepared(file_get_contents(__DIR__.'/../Fixtures/base-sqlite.sql'));
        (require database_path('migrations/2026_10_30_100000_document_alignment.php'))->up();
        (require database_path('migrations/2026_10_30_200000_public_promotions.php'))->up();
        (require database_path('migrations/2026_11_20_072008_add_applied_at_to_payments_table.php'))->up();
        foreach ([1 => 'superadmin', 2 => 'admin', 3 => 'agent', 4 => 'driver', 5 => 'customer', 6 => 'manager'] as $id => $code) {
            DB::table('roles')->insert(['id' => $id, 'code' => $code, 'name' => $code]);
        }
        DB::table('branches')->insert(['id' => 1, 'code' => 'main', 'name' => 'Main']);
        DB::table('plans')->insert(['id' => 1, 'name' => 'Standard', 'monthly_amount' => 100, 'duration_months' => 36]);
    }

    private function user(string $email, int $role = 5): User
    {
        return User::create(['first_name' => 'Test', 'last_name' => 'Person', 'full_name' => 'Test Person', 'email' => $email, 'password_hash' => Hash::make('TestPassword123!'), 'role_id' => $role, 'branch_id' => 1, 'is_active' => true]);
    }

    private function token(User $u): array
    {
        if ($u->roleCode() !== 'customer') {
            DB::table('two_factor_secrets')->insertOrIgnore(['user_id' => $u->id, 'secret' => 'test', 'confirmed_at' => now()]);
        }

        return ['Authorization' => 'Bearer '.auth('api')->login($u)];
    }

    private function member(User $u): int
    {
        return DB::table('members')->insertGetId(['user_id' => $u->id, 'branch_id' => 1, 'plan_id' => 1, 'membership_number' => 'SAM-'.$u->id, 'enrollment_date' => '2026-01-01', 'start_date' => '2026-01-01', 'duration_months' => 36, 'monthly_amount' => 100, 'total_amount' => 3600, 'balance' => 3600, 'status' => 'active']);
    }

    public function test_staff_cannot_get_token_until_authenticator_is_verified(): void
    {
        $u = $this->user('admin@test.com', 2);
        $d = $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'TestPassword123!'])->assertOk()->assertJsonMissingPath('token')->json();
        $this->assertTrue($d['requires_2fa']);
        $this->assertTrue($d['setup_required']);
        $this->postJson('/api/v1/auth/two-factor', ['challenge' => $d['challenge'], 'code' => 'wrong'])->assertUnprocessable();
        $result = $this->postJson('/api/v1/auth/two-factor', ['challenge' => $d['challenge'], 'code' => Totp::code($d['secret'], intdiv(time(), 30))])->assertOk()->assertJsonCount(8, 'recovery_codes')->json();
        $this->getJson('/api/v1/auth/me', ['Authorization' => 'Bearer '.$result['token']])->assertOk();
        $this->postJson('/api/v1/auth/two-factor', ['challenge' => $d['challenge'], 'code' => Totp::code($d['secret'], intdiv(time(), 30))])->assertUnprocessable();
        $this->assertDatabaseCount('sessions', 1);
        $d2 = $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'TestPassword123!'])->assertOk()->assertJsonMissingPath('secret')->json();
        $this->postJson('/api/v1/auth/two-factor', ['challenge' => $d2['challenge'], 'code' => $result['recovery_codes'][0]])->assertOk();
        $d3 = $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'TestPassword123!'])->assertOk()->json();
        $this->postJson('/api/v1/auth/two-factor', ['challenge' => $d3['challenge'], 'code' => $result['recovery_codes'][0]])->assertUnprocessable();
    }

    public function test_account_locks_after_five_wrong_passwords_and_unlocks_after_fifteen_minutes(): void
    {
        $u = $this->user('member@test.com');
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'bad'])->assertUnauthorized();
        }
        $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'bad'])->assertStatus(423);
        $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'TestPassword123!'])->assertStatus(423);
        $this->travel(16)->minutes();
        $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'TestPassword123!'])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_driver_sees_only_assigned_services_and_cannot_update_another_driver(): void
    {
        $one = $this->user('one@test.com', 4);
        $two = $this->user('two@test.com', 4);
        $m = $this->member($this->user('member@test.com'));
        $a = DB::table('schedules')->insertGetId(['member_id' => $m, 'driver_id' => $one->id, 'scheduled_date' => '2026-12-01 10:00:00', 'status' => 'scheduled']);
        $b = DB::table('schedules')->insertGetId(['member_id' => $m, 'driver_id' => $two->id, 'scheduled_date' => '2026-12-02 10:00:00', 'status' => 'scheduled']);
        $h = $this->token($one);
        $this->getJson('/api/v1/services', $h)->assertOk()->assertJsonCount(1);
        $this->patchJson('/api/v1/services/'.$b, ['status' => 'in_progress'], $h)->assertForbidden();
        $this->patchJson('/api/v1/services/'.$a, ['status' => 'completed'], $h)->assertUnprocessable();
        $this->patchJson('/api/v1/services/'.$a, ['status' => 'in_progress'], $h)->assertOk();
        $this->patchJson('/api/v1/services/'.$a, ['status' => 'completed'], $h)->assertOk();
    }

    public function test_service_requires_an_approved_claim_and_same_branch_driver(): void
    {
        $u = $this->user('admin@test.com', 2);
        $d = $this->user('driver@test.com', 4);
        $m = $this->member($this->user('member@test.com'));
        // This scenario requires a benefit-eligible member.
DB::table('members')->where('id', $m)->update([
    'months_paid' => 3,
]);
        $c = DB::table('claims')->insertGetId(['member_id' => $m, 'source_type' => 'claim', 'claim_type' => 'death_benefit', 'status' => 'pending']);
        $body = ['claim_id' => $c, 'driver_id' => $d->id, 'scheduled_date' => now()->addDays(5)->format('Y-m-d H:i:s'), 'pickup_venue' => 'Home', 'location' => 'Chapel'];
        $h = $this->token($u);
        $this->postJson('/api/v1/services', $body, $h)->assertUnprocessable();
        DB::table('claims')->where('id', $c)->update(['status' => 'approved']);
        $this->postJson('/api/v1/services', $body, $h)->assertCreated();
        $this->postJson('/api/v1/services', $body, $h)->assertUnprocessable();
    }

    public function test_transfer_waits_for_approval_and_preserves_financial_history(): void
    {
        $from = $this->user('from@test.com');
        $to = $this->user('to@test.com');
        $m = $this->member($from);
        $b = DB::table('beneficiaries')->insertGetId(['member_id' => $m, 'full_name' => 'Test Person', 'relationship' => 'Sibling']);
        $res = $this->postJson('/api/v1/transfers', ['member_id' => $m, 'beneficiary_id' => $b, 'recipient_email' => $to->email, 'reason' => 'Family transfer'], $this->token($from))->assertCreated();
        $this->assertDatabaseHas('members', ['id' => $m, 'user_id' => $from->id]);
        $this->patchJson('/api/v1/transfers/'.$res->json('id'), ['status' => 'approved', 'decision_reason' => 'Verified', 'identity_verified' => true], $this->token($from))->assertForbidden();
        $this->patchJson('/api/v1/transfers/'.$res->json('id'), ['status' => 'approved', 'decision_reason' => 'Verified identity and consent', 'identity_verified' => true], $this->token($this->user('admin@test.com', 2)))->assertOk();
        $this->assertDatabaseHas('members', ['id' => $m, 'user_id' => $to->id, 'balance' => 3600]);
    }

    public function test_plan_upgrade_checks_ownership_rate_and_pending_status_and_keeps_the_current_contract(): void
    {
        (require database_path('migrations/2026_11_11_100000_create_plan_upgrade_requests_table.php'))->up();
        DB::table('plans')->insert([
            ['id' => 2, 'name' => 'Premium', 'monthly_amount' => 200, 'duration_months' => 60, 'status' => 'active'],
            ['id' => 3, 'name' => 'Unavailable', 'monthly_amount' => 300, 'duration_months' => 60, 'status' => 'inactive'],
            ['id' => 4, 'name' => 'Budget', 'monthly_amount' => 90, 'duration_months' => 36, 'status' => 'active'],
        ]);
        $member = $this->user('upgrade@test.com');
        $membership = $this->member($member);
        $other = $this->user('other-upgrade@test.com');
        $otherMembership = $this->member($other);
        $admin = $this->user('review-upgrade@test.com', 2);
        $headers = $this->token($member);
        $url = '/api/v1/plan-upgrades';

        $this->postJson($url, ['member_id' => $otherMembership, 'target_plan_id' => 2], $headers)->assertNotFound();
        foreach ([1, 3, 4] as $invalidPlan) {
            $this->postJson($url, ['member_id' => $membership, 'target_plan_id' => $invalidPlan], $headers)->assertUnprocessable();
        }
        $body = ['member_id' => $membership, 'target_plan_id' => 2];
        $id = $this->postJson($url, $body, $headers)->assertCreated()->assertJsonPath('status', 'pending')->json('id');
        $this->postJson($url, $body, $headers)->assertUnprocessable();
        $this->getJson($url, $headers)->assertOk()->assertJsonCount(1, 'requests');
        $this->getJson($url, $this->token($other))->assertOk()->assertJsonCount(0, 'requests');

        $review = ['status' => 'reviewed', 'review_note' => 'Please visit the branch to discuss the revised terms.'];
        $this->patchJson($url.'/'.$id, $review, $headers)->assertForbidden();
        $this->patchJson($url.'/'.$id, $review, $this->token($admin))->assertOk();
        $this->getJson($url, $headers)->assertOk()->assertJsonPath('requests.0.review_note', $review['review_note']);
        $this->assertDatabaseHas('notifications', ['type' => 'plan_upgrade', 'target_user_id' => $member->id]);
        $this->assertDatabaseHas('members', ['id' => $membership, 'plan_id' => 1, 'monthly_amount' => 100, 'balance' => 3600]);
    }

    public function test_administration_is_restricted_and_account_changes_revoke_tokens(): void
    {
        $member = $this->user('member@test.com');
        $h = $this->token($member);
        $this->getJson('/api/v1/administration/settings', $h)->assertForbidden();
        $super = $this->user('super@test.com', 1);
        $sh = $this->token($super);
        $this->patchJson('/api/v1/administration/users/'.$member->id, ['first_name' => 'Test', 'last_name' => 'Person', 'email' => $member->email, 'role_id' => 5, 'branch_id' => 1, 'is_active' => false], $sh)->assertOk();
        $this->getJson('/api/v1/auth/me', $h)->assertForbidden();
        $this->getJson('/api/v1/administration/audit?action=user_update', $sh)->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_certificate_is_a_stored_pdf_and_public_verification_works(): void
    {
        $u = $this->user('member@test.com');
        $m = $this->member($u);
        DB::table('members')->where('id', $m)->update(['status' => 'fully_paid', 'balance' => 0]);
        $c = CertificateService::issue($m);
        $this->assertNotNull($c);
        $bytes = Storage::disk('local')->get($c->pdf_path);
        $this->assertStringStartsWith('%PDF-', $bytes);
        $this->assertGreaterThan(5000, strlen($bytes), 'The certificate must contain rendered text and QR graphics.');
        $this->assertSame(hash('sha256', $bytes), $c->document_hash);
        $this->getJson('/api/v1/public/certificates/'.$c->token)->assertOk()->assertJsonPath('data.attributes.valid', true);
        $other = $this->user('other@test.com');
        $this->getJson('/api/v1/members/'.$m.'/certificate/pdf', $this->token($other))->assertNotFound();
    }

    public function test_due_reminders_use_two_days_and_do_not_duplicate(): void
    {
        $u = $this->user('member@test.com');
        $m = $this->member($u);
        DB::table('members')->where('id', $m)->update(['next_due_date' => today()->addDays(2)->toDateString()]);
        $this->artisan('reminders:due')->assertSuccessful();
        $this->artisan('reminders:due')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_sanctum_login_refresh_and_logout_revoke_the_old_tokens(): void
    {
        $user = $this->user('sanctum@example.test');
        $login = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'TestPassword123!'])->assertOk()->json();
        $this->assertStringContainsString('|', $login['token']);
        $first = ['Authorization' => 'Bearer '.$login['token']];
        $this->getJson('/api/v1/auth/me', $first)->assertOk();
        $next = $this->postJson('/api/v1/auth/refresh', [], $first)->assertOk()->json('token');
        $this->getJson('/api/v1/auth/me', $first)->assertUnauthorized();
        $headers = ['Authorization' => 'Bearer '.$next];
        $this->postJson('/api/v1/auth/logout', [], $headers)->assertOk();
        $this->getJson('/api/v1/auth/me', $headers)->assertUnauthorized();
    }

    public function test_jwt_mode_remains_available_for_sirpj(): void
    {
        $u = $this->user('jwt@example.test');
        $login = $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'TestPassword123!'], ['X-Auth-Driver' => 'jwt'])->assertOk()->json();
        $this->assertCount(3, explode('.', $login['token']));
        $this->getJson('/api/v1/auth/me', ['Authorization' => 'Bearer '.$login['token']])->assertOk();
    }

    public function test_sanctum_token_with_no_abilities_cannot_access_management(): void
    {
        $u = $this->user('limited@example.test', 2);
        DB::table('two_factor_secrets')->insert(['user_id' => $u->id, 'secret' => 'test', 'confirmed_at' => now()]);
        $token = $u->createToken('samaritan-v1', [], now()->addMinutes(5))->plainTextToken;
        $this->getJson('/api/v1/knowledge', ['Authorization' => 'Bearer '.$token])->assertForbidden();
    }

    public function test_nested_knowledge_crud_keeps_parent_scope_for_every_verb(): void
    {
        $u = $this->user('writer@example.test', 2);
        $other = $this->user('other@example.test', 2);
        $headers = $this->token($u);
        $body = ['data' => ['attributes' => ['title' => 'Requirements', 'category' => 'faq', 'body' => 'Bring identification.', 'is_public' => true]]];
        $created = $this->postJson('/api/v1/users/'.$u->id.'/knowledge', $body, $headers)->assertCreated();
        $id = $created->json('data.id');
        $this->assertDatabaseHas('ai_knowledge_articles', ['id' => $id, 'updated_by' => $u->id]);
        $wrong = '/api/v1/users/'.$other->id.'/knowledge/'.$id;
        $this->putJson($wrong, $body, $headers)->assertNotFound();
        $this->patchJson($wrong, ['data' => ['attributes' => ['title' => 'Escape']]], $headers)->assertNotFound();
        $this->deleteJson($wrong, [], $headers)->assertNotFound();
        $right = '/api/v1/users/'.$u->id.'/knowledge/'.$id;
        $this->putJson($right, $body, $headers)->assertOk();
        $this->patchJson($right, ['data' => ['attributes' => ['title' => 'Updated']]], $headers)->assertOk();
        $this->getJson($right, $headers)->assertOk()->assertJsonPath('data.attributes.title', 'Updated');
        $this->deleteJson($right, [], $headers)->assertOk();
    }

    public function test_user_resource_crud_hashes_passwords_and_preserves_patch_fields(): void
    {
        $admin = $this->user('admin-crud@example.test', 1);
        $headers = $this->token($admin);
        $attrs = ['email' => 'new@example.test', 'password' => 'LongPassword123!', 'firstName' => 'Maria', 'lastName' => 'Santos', 'roleId' => 5, 'branchId' => 1, 'isActive' => true];
        $created = $this->postJson('/api/v1/users', ['data' => ['attributes' => $attrs]], $headers)->assertCreated();
        $id = $created->json('data.id');
        $target = User::findOrFail($id);
        $this->assertTrue(Hash::check($attrs['password'], $target->password_hash));
        $this->assertStringNotContainsString('password_hash', $created->getContent());
        $this->patchJson('/api/v1/users/'.$id, ['data' => ['attributes' => ['firstName' => 'Ana']]], $headers)->assertOk();
        $this->assertDatabaseHas('users', ['id' => $id, 'full_name' => 'Ana Santos', 'email' => 'new@example.test']);
        $this->putJson('/api/v1/users/'.$id, ['data' => ['attributes' => ['firstName' => 'Incomplete']]], $headers)->assertUnprocessable();
        $this->putJson('/api/v1/users/'.$id, ['data' => ['attributes' => $attrs]], $headers)->assertOk();
        $this->deleteJson('/api/v1/users/'.$id, [], $headers)->assertOk();
        $this->getJson('/api/v1/users/'.$id, $headers)->assertNotFound();
    }

    public function test_filter_dates_and_sort_whitelist_reject_or_ignore_unsafe_input(): void
    {
        $u = $this->user('filter@example.test', 2);
        $headers = $this->token($u);
        KnowledgeArticle::create(['title' => 'Alpha', 'category' => 'faq', 'body' => 'Text', 'is_public' => true, 'updated_by' => $u->id]);
        $this->getJson('/api/v1/knowledge?createdAt='.today()->format('Y-m-d').'&sort=-title', $headers)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/knowledge?createdAt=invalid', $headers)->assertUnprocessable();
        $this->getJson('/api/v1/knowledge?sort=password_hash%20DESC', $headers)->assertOk();
    }

    public function test_upgrade_chat_uses_the_selected_membership_status_without_a_model_request(): void
    {
        Http::fake();
        $member = $this->user('upgrade-chat@test.com');
        $membership = $this->member($member);
        $headers = $this->token($member) + ['X-Member-ID' => (string) $membership];
        $base = '/api/v1/chat/sessions';
        $session = $this->postJson($base, [], $headers)->assertSuccessful()->json('session_id');
        $body = ['text' => 'I want to upgrade my plan'];

        DB::table('members')->where('id', $membership)->update(['status' => 'inactive']);
        $inactive = $this->postJson("{$base}/{$session}/message", $body, $headers)->assertOk()->streamedContent();
        $this->assertStringContainsString('Your selected plan is inactive.', $inactive);
        $this->assertStringNotContainsString('Plan upgrades', $inactive);

        DB::table('members')->where('id', $membership)->update(['status' => 'active']);
        $active = $this->postJson("{$base}/{$session}/message", $body, $headers)->assertOk()->streamedContent();
        $this->assertStringContainsString('plan-upgrades?membership='.$membership, $active);
        Http::assertNothingSent();
    }

    public function test_penalty_chat_reports_the_selected_plan_penalty_and_reactivation_total(): void
    {
        Http::fake();
        $member = $this->user('penalty-chat@test.com');
        $selected = $this->member($member);
        DB::table('members')->where('id', $selected)->update(['status' => 'inactive', 'penalty_amount' => 100, 'activation_fee_due' => 50]);
        DB::table('members')->insert([
            'user_id' => $member->id, 'branch_id' => 1, 'plan_id' => 1, 'membership_number' => 'SAM-OTHER',
            'enrollment_date' => '2026-01-01', 'start_date' => '2026-01-01', 'duration_months' => 36,
            'monthly_amount' => 100, 'total_amount' => 3600, 'balance' => 3600, 'status' => 'active', 'penalty_amount' => 999,
        ]);
        $headers = $this->token($member) + ['X-Member-ID' => (string) $selected];
        $base = '/api/v1/chat/sessions';
        $session = $this->postJson($base, [], $headers)->assertSuccessful()->json('session_id');

        foreach (['Magkano na ang penalty ko?', 'How much is my penalty?'] as $question) {
            $response = $this->postJson("{$base}/{$session}/message", ['text' => $question], $headers)->assertOk()->streamedContent();
            $this->assertStringContainsString('**\u20b1100.00**', $response);
            $this->assertStringContainsString('**\u20b1150.00**', $response);
            $this->assertStringNotContainsString('999.00', $response);
        }
        Http::assertNothingSent();
    }

    public function test_ai_gateway_failure_is_reported_as_unavailable(): void
    {
        Http::fake(['*' => Http::response('Unavailable', 503)]);
        $result = AiGateway::stream(['text' => 'Hello'], function ($chunk) {
            $this->fail('Failure body must not be streamed as a reply.');
        });
        $this->assertFalse($result['ok']);
        $this->assertSame(503, $result['status']);
    }

    public function test_public_prompt_does_not_contain_member_private_records(): void
    {
        $u = $this->user('private@example.test');
        $m = $this->member($u);
        DB::table('members')->where('id', $m)->update(['membership_number' => 'PRIVATE-ONLY-123']);
        DB::table('plans')->where('id', 1)->update(['name' => 'Current public plan', 'status' => 'active']);
        $public = PromptBuilder::forUser(null);
        $this->assertStringContainsString('Current public plan', $public);
        DB::table('plans')->where('id', 1)->update(['status' => 'inactive']);
        $this->assertStringNotContainsString('Current public plan', PromptBuilder::forUser(null));
        $this->assertStringNotContainsString('PRIVATE-ONLY-123', $public);
        $this->assertStringNotContainsString('private@example.test', $public);
        $this->assertStringContainsString('PRIVATE-ONLY-123', PromptBuilder::forUser($u));
    }

    public function test_public_promotions_include_only_current_active_offers(): void
    {
        $create = fn ($title, $extra = []) => Promotion::create($extra + ['title' => $title, 'description' => 'Terms for this offer.', 'is_active' => true]);
        $create('Current', ['starts_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'plan_id' => 1]);
        $create('Expired', ['ends_at' => now()->subDay()]);
        $create('Upcoming', ['starts_at' => now()->addDay()]);
        $create('Archived', ['is_active' => false]);
        $this->getJson('/api/v1/public/promotions')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.attributes.title', 'Current');
        DB::table('plans')->where('id', 1)->update(['status' => 'inactive']);
        $this->getJson('/api/v1/public/promotions')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_only_authorized_staff_can_manage_promotions(): void
    {
        $body = ['title' => 'Client-approved offer', 'description' => 'Official terms.', 'is_active' => true, 'ends_at' => now()->addDay()->toIso8601String()];
        $this->postJson('/api/v1/administration/promotions', $body, $this->token($this->user('member-promo@example.test')))->assertForbidden();
        $headers = $this->token($this->user('admin-promo@example.test', 2));
        $id = $this->postJson('/api/v1/administration/promotions', $body, $headers)->assertCreated()->json('data.id');
        $this->patchJson('/api/v1/administration/promotions/'.$id, ['is_active' => false], $headers)->assertOk();
        $this->getJson('/api/v1/public/promotions')->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('audit_logs', ['action' => 'promotion_create', 'record_id' => (string) $id]);
    }

    public function test_notification_unread_count_is_scoped_and_individual_read_state_is_retained(): void
    {
        $one = $this->user('notices-one@example.test');
        $two = $this->user('notices-two@example.test');
        for ($i = 0; $i < 35; $i++) {
            Audit::notify('test', 'Member notice', 'Body', $one->id);
        }
        Audit::notify('test', 'Private to another member', 'Secret', $two->id);
        $headers = $this->token($one);
        $this->getJson('/api/v1/notifications/unread-count', $headers)->assertOk()->assertJsonPath('count', 35);
        $this->getJson('/api/v1/notifications', $headers)->assertOk()->assertJsonCount(30)->assertJsonMissing(['title' => 'Private to another member']);
        $id = DB::table('notifications')->where('target_user_id', $one->id)->value('id');
        $this->postJson('/api/v1/notifications/'.$id.'/read', [], $headers)->assertOk();
        $this->getJson('/api/v1/notifications/unread-count', $headers)->assertOk()->assertJsonPath('count', 34);
        $this->postJson('/api/v1/notifications/'.$id.'/read', [], $this->token($two))->assertNotFound();
    }

    public function test_member_can_choose_a_transferred_or_second_plan_without_seeing_another_users_plan(): void
    {
        $u = $this->user('multi-plan@example.test');
        $first = $this->member($u);
        DB::table('members')->where('id', $first)->update(['membership_number' => 'FIRST-PLAN']);
        $second = $this->member($u);
        $other = $this->member($this->user('other-plan@example.test'));
        $headers = $this->token($u) + ['X-Member-ID' => (string) $first];
        $this->getJson('/api/v1/member/dashboard', $headers)->assertOk()->assertJsonPath('account.member_id', $first)->assertJsonCount(2, 'memberships');
        $headers['X-Member-ID'] = (string) $other;
        $this->getJson('/api/v1/member/dashboard', $headers)->assertOk()->assertJsonPath('account.member_id', $second);
    }

    public function test_public_plan_photos_and_branch_contacts_use_active_records(): void
    {
        DB::table('plans')->where('id', 1)->update(['status' => 'active', 'image_url' => 'https://example.com/plan.jpg']);
        DB::table('branches')->where('id', 1)->update(['is_active' => 1, 'city' => 'Gloria', 'contact_phone' => '09123456789']);
        $this->getJson('/api/v1/public/plans')->assertOk()->assertJsonFragment(['image_url' => 'https://example.com/plan.jpg']);
        $this->getJson('/api/v1/public/branches')->assertOk()->assertJsonFragment(['contact_phone' => '09123456789']);
        DB::table('plans')->where('id', 1)->update(['status' => 'archived']);
        $this->getJson('/api/v1/public/plans')->assertOk()->assertJsonMissing(['image_url' => 'https://example.com/plan.jpg']);
    }

    public function test_plan_photo_update_requires_authority_and_safe_url(): void
    {
        $payload = ['name' => 'Standard', 'description' => 'Official plan guide', 'monthly_amount' => 100, 'duration_months' => 36, 'status' => 'active', 'image_url' => 'https://example.com/official.jpg'];
        $admin = $this->user('photos@test.com', 2);
        $headers = $this->token($admin);
        $this->patchJson('/api/v1/administration/plans/1', $payload, $headers)->assertOk();
        $this->assertDatabaseHas('plans', ['id' => 1, 'image_url' => $payload['image_url']]);
        $payload['image_url'] = 'javascript:alert(1)';
        $this->patchJson('/api/v1/administration/plans/1', $payload, $headers)->assertUnprocessable();
        $payload['image_url'] = null;
        $this->patchJson('/api/v1/administration/plans/1', $payload, $headers)->assertOk();
        $member = $this->user('no-photo-edit@test.com');
        $this->patchJson('/api/v1/administration/plans/1', $payload, $this->token($member))->assertForbidden();
    }

    public function test_uploaded_plan_photos_are_validated_and_published_only_for_active_plans(): void
    {
        Storage::fake('local');
        DB::table('plans')->where('id', 1)->update(['status' => 'active']);
        $admin = $this->user('upload@test.com', 2);
        $headers = $this->token($admin);
        $file = UploadedFile::fake()->createWithContent('plan.jpg', file_get_contents(base_path('../frontend/public/images/flowers.jpg')));
        $result = $this->postJson('/api/v1/administration/plans/1/photo', ['photo' => $file], $headers)->assertOk()->json();
        $path = DB::table('plans')->where('id', 1)->value('image_path');
        Storage::disk('local')->assertExists($path);
        $this->get($result['image_url'])->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->postJson('/api/v1/administration/plans/1/photo', ['photo' => UploadedFile::fake()->createWithContent('evil.jpg', '<?php echo 1;')], $headers)->assertUnprocessable();
        $member = $this->user('upload-denied@test.com');
        $this->postJson('/api/v1/administration/plans/1/photo', [], $this->token($member))->assertForbidden();
        DB::table('plans')->where('id', 1)->update(['status' => 'archived']);
        $this->get($result['image_url'])->assertNotFound();
    }

    public function test_enrollment_beneficiary_shares_require_exactly_one_hundred_percent(): void
    {
        foreach ([true, false] as $public) {
            $rules = array_filter(EnrollmentService::rules($public, ! $public), fn ($key) => str_starts_with($key, 'beneficiaries'), ARRAY_FILTER_USE_KEY);
            foreach ([[100, 50], [40, 50], [null, 100], [100.001, 0]] as $shares) {
                $validator = Validator::make(['beneficiaries' => [['full_name' => 'One', 'share_percentage' => $shares[0]], ['full_name' => 'Two', 'share_percentage' => $shares[1]]]], $rules);
                $this->assertTrue($validator->fails());
            }
            foreach ([[100], [50, 50], [33.33, 66.67]] as $shares) {
                $rows = array_map(fn ($share) => ['full_name' => 'Name', 'relationship' => 'Sister', 'contact_phone' => '09123456789', 'share_percentage' => $share], $shares);
                $this->assertFalse(Validator::make(['beneficiaries' => $rows], $rules)->fails());
            }
        }
        $this->postJson('/api/v1/public/enroll', ['beneficiaries' => [['full_name' => 'One', 'share_percentage' => 100], ['full_name' => 'Two', 'share_percentage' => 50]]])->assertUnprocessable()->assertJsonFragment(['source' => 'beneficiaries']);
    }

    public function test_registered_phone_and_email_sign_in_to_the_same_account(): void
    {
        $user = $this->user('phone+9777024617@samaritan.local');
        DB::table('user_phones')->insert(['user_id' => $user->id, 'phone' => '09777024617', 'is_primary' => 1]);
        foreach (['09777024617', '+639777024617', '639777024617', '9777024617', '0977 702-4617', $user->email] as $identity) {
            $result = $this->postJson('/api/v1/auth/login', ['email' => $identity, 'password' => 'TestPassword123!'])->assertOk()->json();
            $this->assertNotEmpty($result['token']);
            $this->getJson('/api/v1/auth/me', ['Authorization' => 'Bearer '.$result['token']])->assertOk()->assertJsonFragment(['id' => $user->id]);
        }
        $this->postJson('/api/v1/auth/login', ['email' => '09777024618', 'password' => 'TestPassword123!'])->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['email' => '123', 'password' => 'TestPassword123!'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['email' => ['bad'], 'password' => 'TestPassword123!'])->assertUnprocessable();
    }

    public function test_phone_formats_share_lockout_and_keep_staff_two_factor_required(): void
    {
        $user = $this->user('phone-staff@test.com', 2);
        DB::table('user_phones')->insert(['user_id' => $user->id, 'phone' => '+63 977 702 4617', 'is_primary' => 1]);
        $this->postJson('/api/v1/auth/login', ['email' => '09777024617', 'password' => 'TestPassword123!'])->assertOk()->assertJsonPath('requires_2fa', true)->assertJsonMissingPath('token');
        foreach (['09777024617', '+639777024617', $user->email, '639777024617'] as $identity) {
            $this->postJson('/api/v1/auth/login', ['email' => $identity, 'password' => 'wrong'])->assertUnauthorized();
        }
        $this->postJson('/api/v1/auth/login', ['email' => '09777024617', 'password' => 'wrong'])->assertStatus(423);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'TestPassword123!'])->assertStatus(423);
    }

    public function test_enrollment_dates_only_allow_staff_legacy_backdating(): void
    {
        $date = today()->toDateString();
        $past = today()->subDays(2)->toDateString();
        $future = today()->addDay()->toDateString();
        foreach ([false, true] as $staff) {
            $rules = array_intersect_key(EnrollmentService::rules(false, $staff), array_flip(['is_legacy', 'start_date', 'previous_payments']));
            $this->assertFalse(Validator::make(['start_date' => $date], $rules)->fails());
            $this->assertTrue(Validator::make(['start_date' => $past], $rules)->fails());
            $this->assertTrue(Validator::make(['start_date' => $future], $rules)->fails());
            $this->assertTrue(Validator::make(['is_legacy' => true, 'start_date' => $future], $rules)->fails());
            $this->assertSame(! $staff, Validator::make(['is_legacy' => true, 'start_date' => $past], $rules)->fails());
            $this->assertTrue(Validator::make(['is_legacy' => true], $rules)->fails());
        }
        $this->postJson('/api/v1/public/enroll', ['start_date' => $past])->assertUnprocessable()->assertJsonFragment(['source' => 'start_date']);
        $rules = array_intersect_key(EnrollmentService::rules(false, true), array_flip(['is_legacy', 'start_date', 'previous_payments']));
        $this->assertTrue(Validator::make(['previous_payments' => [['amount' => 50]]], $rules)->fails());
        $this->assertFalse(Validator::make(['is_legacy' => true, 'start_date' => $past, 'previous_payments' => [['amount' => 50]]], $rules)->fails());
    }

    public function test_enrollment_rejects_missing_personal_address_and_beneficiary_fields(): void
    {
        $this->postJson('/api/v1/public/enroll', ['first_name' => 'Test', 'last_name' => 'Person'])->assertUnprocessable()
            ->assertJsonFragment(['source' => 'date_of_birth'])->assertJsonFragment(['source' => 'gender'])
            ->assertJsonFragment(['source' => 'address.barangay'])->assertJsonFragment(['source' => 'occupation']);
        $all = EnrollmentService::rules(true, false);
        $fields = ['duration_months', 'date_of_birth', 'age', 'gender', 'civil_status', 'religion', 'educational_attainment', 'occupation', 'address', 'address.*', 'address.street', 'address.barangay', 'address.city', 'address.province', 'address.zip_code', 'beneficiaries', 'beneficiaries.*.full_name', 'beneficiaries.*.relationship', 'beneficiaries.*.contact_phone', 'beneficiaries.*.share_percentage'];
        $rules = array_intersect_key($all, array_flip($fields));
        $valid = ['duration_months' => 60, 'date_of_birth' => '2000-01-01', 'age' => 26, 'gender' => 'male', 'civil_status' => 'single', 'religion' => 'None', 'educational_attainment' => 'College', 'occupation' => 'Farmer', 'address' => ['street' => 'Purok 1', 'barangay' => 'Poblacion', 'city' => 'Gloria', 'province' => 'Oriental Mindoro', 'zip_code' => '5200'], 'beneficiaries' => [['full_name' => 'One', 'relationship' => 'Sister', 'contact_phone' => '09123456789', 'share_percentage' => 100]]];
        $this->assertFalse(Validator::make($valid, $rules)->fails());
        $valid['beneficiaries'][0]['contact_phone'] = '';
        $this->assertTrue(Validator::make($valid, $rules)->fails());
    }

    public function test_new_enrollment_cannot_override_the_official_monthly_rate(): void
    {
        foreach ([false, true] as $staff) {
            $rules = ['custom_monthly_amount' => EnrollmentService::rules(true, $staff)['custom_monthly_amount']];
            $this->assertTrue(Validator::make(['custom_monthly_amount' => 1], $rules)->fails());
            $this->assertFalse(Validator::make([], $rules)->fails());
        }
        $this->postJson('/api/v1/public/enroll', ['custom_monthly_amount' => 1])->assertUnprocessable()->assertJsonFragment(['source' => 'custom_monthly_amount']);
    }

    public function test_advance_payment_is_recorded_across_future_installments_without_changing_the_rate(): void
    {
        DB::connection()->getPdo()->sqliteCreateFunction('CURDATE', fn () => today()->toDateString(), 0);
        $user = $this->user('advance@test.com');
        $member = $this->member($user);
        DB::table('members')->where('id', $member)->update(['start_date' => today()->toDateString()]);
        DB::table('payment_methods')->insert(['id' => 1, 'code' => 'cash', 'name' => 'Cash']);
        PaymentService::generateSchedule($member);
        $payment = PaymentService::recordPaid($member, 350, 'cash', $user->id);
        $this->assertDatabaseHas('payments', ['id' => $payment, 'member_id' => $member, 'amount' => 350, 'status' => 'paid']);
        $this->assertSame(3, DB::table('payment_schedules')->where('member_id', $member)->where('status', 'paid')->count());
        $this->assertDatabaseHas('payment_schedules', ['member_id' => $member, 'month_number' => 4, 'paid_amount' => 50, 'status' => 'partial']);
        $this->assertDatabaseHas('members', ['id' => $member, 'monthly_amount' => 100, 'total_paid' => 350, 'balance' => 3250, 'months_paid' => 3]);
        PaymentService::apply($payment);
        $this->assertDatabaseHas('members', ['id' => $member, 'total_paid' => 350]);
    }

    public function test_member_payment_submission_notifies_admins_but_not_other_members(): void
    {
        Storage::fake('local');
        $memberUser = $this->user('notice-member@test.com');
        $this->member($memberUser);
        DB::table('payment_methods')->insert(['id' => 1, 'code' => 'gcash', 'name' => 'GCash']);
        $file = UploadedFile::fake()->createWithContent('proof.jpg', file_get_contents(base_path('../frontend/public/images/flowers.jpg')));
        $this->postJson('/api/v1/payments', ['amount' => 300, 'payment_method' => 'gcash', 'reference_number' => 'REF-NOTICE', 'proof' => $file], $this->token($memberUser))->assertCreated();
        foreach ([1, 2] as $role) {
            $admin = $this->user('notice-admin-'.$role.'@test.com', $role);
            $headers = $this->token($admin);
            $this->getJson('/api/v1/notifications', $headers)->assertOk()->assertJsonFragment(['type' => 'payment_pending', 'title' => 'Payment Pending Verification']);
            $this->getJson('/api/v1/notifications/unread-count', $headers)->assertOk()->assertJsonPath('count', 1);
        }
        $other = $this->user('notice-other@test.com');
        $this->getJson('/api/v1/notifications', $this->token($other))->assertOk()->assertJsonMissing(['type' => 'payment_pending']);
    }
    public function test_session_expires_after_ten_minutes_of_inactivity(): void
    {
        $user = $this->user('idle-timeout@example.test');

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'TestPassword123!',
        ])->assertOk()->json();

        $token = $login['token'];
        $headers = ['Authorization' => 'Bearer '.$token];

        // The session is valid immediately after login.
        $this->getJson('/api/v1/auth/me', $headers)->assertOk();

        // At 9 minutes and 59 seconds, the session is still valid.
        $this->travel(9)->minutes();
        $this->travel(59)->seconds();

        $this->getJson('/api/v1/auth/me', $headers)->assertOk();

        // At exactly 10 minutes, inactivity must expire the session.
        $this->travel(1)->seconds();

        $this->getJson('/api/v1/auth/me', $headers)
            ->assertUnauthorized();

        // The expired session record must be removed.
        $this->assertDatabaseMissing('sessions', [
            'token_hash' => hash('sha256', $token),
        ]);

        // The revoked token must not work again.
        $this->getJson('/api/v1/auth/me', $headers)
            ->assertUnauthorized();
    }
    public function test_heartbeat_renews_active_session(): void
{
    $user = $this->user('heartbeat-test@example.test');

    $login = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'TestPassword123!',
    ])->assertOk()->json();

    $token = $login['token'];
    $headers = ['Authorization' => 'Bearer '.$token];

    // Heartbeat after 8 minutes.
    $this->travel(8)->minutes();

    $this->postJson('/api/v1/auth/heartbeat', [], $headers)
        ->assertOk()
        ->assertJson(['ok' => true]);

    // 11 minutes since login, but only 3 since heartbeat.
    $this->travel(3)->minutes();

    $this->getJson('/api/v1/auth/me', $headers)->assertOk();

    // Exactly 10 minutes after heartbeat: expired.
    $this->travel(7)->minutes();

    $this->getJson('/api/v1/auth/me', $headers)
        ->assertUnauthorized();
}
public function test_jwt_session_expires_after_ten_minutes_of_inactivity(): void
{
    $user = $this->user('jwt-idle@example.test');

    $login = $this->postJson(
        '/api/v1/auth/login',
        [
            'email' => $user->email,
            'password' => 'TestPassword123!',
        ],
        ['X-Auth-Driver' => 'jwt']
    )->assertOk()->json();

    $token = $login['token'];
    $headers = ['Authorization' => 'Bearer '.$token];

    // Confirm that this is a JWT.
    $this->assertCount(3, explode('.', $token));

    // Session is initially valid.
    $this->getJson('/api/v1/auth/me', $headers)->assertOk();

    // Still valid at 9 minutes and 59 seconds.
    $this->travel(9)->minutes();
    $this->travel(59)->seconds();

    $this->getJson('/api/v1/auth/me', $headers)->assertOk();

    // Expired at exactly 10 minutes.
    $this->travel(1)->seconds();

    $this->getJson('/api/v1/auth/me', $headers)
        ->assertUnauthorized();

    // Expired session must be deleted.
    $this->assertDatabaseMissing('sessions', [
        'token_hash' => hash('sha256', $token),
    ]);

    // JWT must remain unusable after expiration.
    $this->getJson('/api/v1/auth/me', $headers)
        ->assertUnauthorized();
}
}
