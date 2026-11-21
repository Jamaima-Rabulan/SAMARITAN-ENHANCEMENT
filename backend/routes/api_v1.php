<?php

use App\Http\Controllers\Api\V1\AdministrationController;
use App\Http\Controllers\Api\V1\AgentActionController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\AuthorsController;
use App\Http\Controllers\Api\V1\CertificateController;
use App\Http\Controllers\Api\V1\ChatController;
use App\Http\Controllers\Api\V1\ClaimController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\EnrollmentController;
use App\Http\Controllers\Api\V1\KnowledgeController;
use App\Http\Controllers\Api\V1\LiveChatController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PlanPhotoController;
use App\Http\Controllers\Api\V1\PlanTransferController;
use App\Http\Controllers\Api\V1\PlanUpgradeController;
use App\Http\Controllers\Api\V1\PromotionController;
use App\Http\Controllers\Api\V1\RemittanceController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ServiceScheduleController;
use App\Http\Controllers\Api\V1\StatsController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\UserKnowledgeController;
use App\Http\Middleware\RequireActiveAccount;
use App\Permissions\V1\Abilities;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 routes  (prefix /api/v1, see bootstrap/app.php)
|--------------------------------------------------------------------------
| Access is controlled by token abilities ("ability:...", see App\Permissions\V1\Abilities).
| "role:..." is only used where one single role must be enforced.
*/

// ---- Public -----------------------------------------------------------------
Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1')->name('auth.register');
Route::post('/auth/two-factor', [AuthController::class, 'twoFactor'])->middleware('throttle:10,1');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('auth.login');
Route::post('/internal/ai/tool', [AgentActionController::class, 'tool'])->name('ai.tool');

Route::prefix('public')->group(function () {
    Route::get('/promotions', [PromotionController::class, 'publicIndex']);
    Route::get('/plans/{plan}/photo', [PlanPhotoController::class, 'show'])->whereNumber('plan');
    Route::get('/plans', [EnrollmentController::class, 'plans']);
    Route::get('/branches', [EnrollmentController::class, 'branches']);
    Route::get('/membership-preview', [EnrollmentController::class, 'preview']);
    Route::post('/enroll', [EnrollmentController::class, 'publicEnroll'])->middleware('throttle:10,1');
    Route::get('/certificates/{token}', [CertificateController::class, 'verify'])->middleware('throttle:30,1');

    Route::middleware('throttle:20,1')->group(function () {
        Route::post('/chat/sessions', [ChatController::class, 'createPublic']);
        Route::get('/chat/sessions/{sid}/messages', [ChatController::class, 'messages']);
        Route::post('/chat/sessions/{sid}/message', [ChatController::class, 'sendPublic']);
    });
});

// ---- Authenticated (JWT) ----------------------------------------------------
Route::middleware(['auth:sanctum,api', RequireActiveAccount::class])->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/refresh', [AuthController::class, 'refresh']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/notifications/{id}/read', [DashboardController::class, 'markRead'])->whereNumber('id');
    Route::get('/notifications', [DashboardController::class, 'notifications']);
    Route::get('/dashboard/stats', [StatsController::class, 'show']);

    Route::post('/administration/plans/{plan}/photo', [PlanPhotoController::class, 'store'])->whereNumber('plan');
    Route::get('/administration/promotions', [PromotionController::class, 'index']);
    Route::post('/administration/promotions', [PromotionController::class, 'store']);
    Route::patch('/administration/promotions/{promotion}', [PromotionController::class, 'update']);
    Route::get('/notifications/unread-count', [DashboardController::class, 'unreadCount']);
    Route::get('/administration/lookups', [AdministrationController::class, 'lookups']);
    foreach (['users' => 'User', 'branches' => 'Branch', 'plans' => 'Plan'] as $path => $name) {
        Route::get('/administration/'.$path, [AdministrationController::class, $path]);
        Route::post('/administration/'.$path, [AdministrationController::class, 'save'.$name]);
        Route::patch('/administration/'.$path.'/{id}', [AdministrationController::class, 'save'.$name])->whereNumber('id');
    }
    Route::post('/administration/users/{id}/reset-2fa', [AdministrationController::class, 'resetTwoFactor'])->whereNumber('id')->middleware('throttle:5,1');
    Route::get('/administration/settings', [AdministrationController::class, 'settings']);
    Route::patch('/administration/settings', [AdministrationController::class, 'saveSettings']);
    Route::get('/administration/audit', [AdministrationController::class, 'audit']);
    Route::get('/services/lookups', [ServiceScheduleController::class, 'lookups']);
    Route::get('/services', [ServiceScheduleController::class, 'index']);
    Route::post('/services', [ServiceScheduleController::class, 'store']);
    Route::patch('/services/{id}', [ServiceScheduleController::class, 'update'])->whereNumber('id');
    Route::get('/plan-upgrades', [PlanUpgradeController::class, 'index'])->middleware('ability:'.Abilities::PLAN_UPGRADE_VIEW);
    Route::post('/plan-upgrades', [PlanUpgradeController::class, 'store'])->middleware('ability:'.Abilities::PLAN_UPGRADE_REQUEST);
    Route::patch('/plan-upgrades/{id}', [PlanUpgradeController::class, 'review'])->middleware('ability:'.Abilities::PLAN_UPGRADE_REVIEW)->whereNumber('id');
    Route::get('/transfers', [PlanTransferController::class, 'index']);
    Route::post('/beneficiaries', [PlanTransferController::class, 'beneficiary']);
    Route::post('/transfers', [PlanTransferController::class, 'store']);
    Route::patch('/transfers/{id}', [PlanTransferController::class, 'decide'])->whereNumber('id');
    Route::post('/auth/heartbeat', function (Request $request) {
        \App\Services\AuthSessions::touch(
            $request->user(),
            $request->bearerToken()
        );

        return ['ok' => true];
    });
    Route::get('/auth/sessions', fn (Request $r) => DB::table('sessions')->where('user_id', $r->user()->id)->where('expires_at', '>', now())->get(['id', 'ip_address', 'user_agent', 'last_active_at', 'expires_at']));
    Route::get('/members/{id}/certificate/pdf', [CertificateController::class, 'pdf'])->whereNumber('id');

    // Chat assistant
    Route::get('/chat/sessions', [ChatController::class, 'index']);
    Route::post('/chat/sessions', [ChatController::class, 'create']);
    Route::get('/chat/sessions/{sid}/messages', [ChatController::class, 'messages']);
    Route::delete('/chat/sessions/{sid}', [ChatController::class, 'destroy']);
    Route::get('/chat/sessions/{sid}/state', [ChatController::class, 'state']);
    Route::post('/chat/sessions/{sid}/handoff', [ChatController::class, 'handoff']);
    Route::post('/chat/sessions/{sid}/end-live', [ChatController::class, 'endLive']);
    Route::post('/chat/sessions/{sid}/message', [ChatController::class, 'send'])->middleware('throttle:30,1');

    // Members
    Route::middleware('ability:'.Abilities::VIEW_MEMBERS)->group(function () {
        Route::get('/members', [MemberController::class, 'index'])->name('members.index');
        Route::get('/members/{id}', [MemberController::class, 'show'])->whereNumber('id')->name('members.show');
        Route::get('/members/{id}/certificate', [CertificateController::class, 'show'])->whereNumber('id');
    });
    Route::post('/enroll', [EnrollmentController::class, 'enroll'])->middleware('ability:'.Abilities::ENROLL);

    // Claims
    Route::middleware('ability:'.Abilities::FILE_CLAIMS)->group(function () {
        Route::get('/claims', [ClaimController::class, 'index'])->name('claims.index');
        Route::get('/claims/types', [ClaimController::class, 'types']);
        Route::post('/claims', [ClaimController::class, 'store'])->name('claims.store');
        Route::get('/claims/{id}/document', [ClaimController::class, 'document'])->whereNumber('id');
    });
    Route::post('/claims/{id}/{action}', [ClaimController::class, 'decide'])
        ->middleware('ability:'.Abilities::DECIDE_CLAIMS)
        ->whereNumber('id')->whereIn('action', ['review', 'reject', 'approve', 'release'])->name('claims.decide');

    // Payments
    Route::get('/payments/channels', [PaymentController::class, 'channels'])->middleware('ability:'.Abilities::MAKE_PAYMENTS);
    Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::post('/payments', [PaymentController::class, 'store'])->middleware('ability:'.Abilities::MAKE_PAYMENTS)->name('payments.store');
    Route::get('/payments/{id}/proof', [PaymentController::class, 'proof']);
    Route::middleware('ability:'.Abilities::VERIFY_PAYMENTS)->group(function () {
        Route::post('/payments/{id}/verify', [PaymentController::class, 'verify']);
        Route::post('/payments/{id}/reject', [PaymentController::class, 'reject']);
    });

    // Staff lookups
    Route::middleware('ability:'.Abilities::VIEW_STAFF_LISTS)->group(function () {
        Route::get('/staff/agents', [EnrollmentController::class, 'agents']);
        Route::get('/staff/members', [PaymentController::class, 'members']);
    });
    Route::get('/staff/overview', [DashboardController::class, 'staff'])->middleware('ability:'.Abilities::VIEW_STAFF_OVERVIEW);
    Route::get('/member/dashboard', [DashboardController::class, 'member'])->middleware('ability:'.Abilities::VIEW_MEMBER_DASHBOARD);

    // Reports
    Route::middleware('ability:'.Abilities::VIEW_REPORTS)->prefix('reports')->group(function () {
        Route::get('/branches', [ReportController::class, 'branches']);
        Route::get('/{type}/pdf', [ReportController::class, 'pdf'])->whereIn('type', ['collections', 'remittances', 'claims', 'members', 'ai']);
        Route::get('/{type}', [ReportController::class, 'show'])->whereIn('type', ['collections', 'remittances', 'claims', 'members', 'ai']);
    });

    // Live chat (staff side)
    Route::middleware('ability:'.Abilities::MANAGE_LIVECHAT)->prefix('livechat')->group(function () {
        Route::get('/', [LiveChatController::class, 'index']);
        Route::get('/count', [LiveChatController::class, 'count']);
        Route::get('/{id}', [LiveChatController::class, 'messages']);
        Route::post('/{id}/reply', [LiveChatController::class, 'reply']);
        Route::post('/{id}/end', [LiveChatController::class, 'end']);
    });

    // Remittances
    Route::middleware('ability:'.Abilities::SUBMIT_AGENT_REMITTANCE)->group(function () {
        Route::get('/agent/remit', [RemittanceController::class, 'agentPreview']);
        Route::post('/agent/remittances', [RemittanceController::class, 'agentSubmit']);
    });
    Route::middleware('ability:'.Abilities::VIEW_REMITTANCES)->group(function () {
        Route::get('/remittances/agent', [RemittanceController::class, 'agentRemittances']);
        Route::get('/remittances/agent/{id}/items', [RemittanceController::class, 'agentRemittanceItems']);
        Route::get('/remittances/manager', [RemittanceController::class, 'managerRemittances']);
    });
    Route::post('/remittances/agent/{id}/{action}', [RemittanceController::class, 'decideAgent'])
        ->middleware('ability:'.Abilities::DECIDE_AGENT_REMITTANCE)->whereIn('action', ['verify', 'reject']);
    Route::post('/remittances/manager', [RemittanceController::class, 'managerSubmit'])->middleware('ability:'.Abilities::SUBMIT_MANAGER_REMITTANCE);
    Route::post('/remittances/manager/{id}/{action}', [RemittanceController::class, 'decideManager'])
        ->middleware('ability:'.Abilities::DECIDE_MANAGER_REMITTANCE)->whereIn('action', ['verify', 'reject']);

    // AI assistant drafts (all signed-in users see their own; admins decide)
    Route::get('/agent/actions', [AgentActionController::class, 'index']);
    Route::middleware('ability:'.Abilities::REVIEW_AI_ACTIONS)->prefix('agent/actions')->group(function () {
        Route::get('/counts', [AgentActionController::class, 'counts']);
        Route::post('/{id}/approve', [AgentActionController::class, 'approve']);
        Route::post('/{id}/reject', [AgentActionController::class, 'reject']);
    });

    // Course-style resources: noun URLs and separate PUT/PATCH methods.
    Route::apiResource('users', UserController::class)->except('update');
    Route::put('users/{user}', [UserController::class, 'replace'])->name('users.replace');
    Route::patch('users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::apiResource('authors', AuthorsController::class)->only(['index', 'show']);
    Route::prefix('users/{user}/knowledge')->name('users.knowledge.')->group(function () {
        $controller = UserKnowledgeController::class;
        Route::get('/', [$controller, 'listing'])->name('index');
        Route::post('/', [$controller, 'creating'])->name('store');
        Route::get('/{article}', [$controller, 'showing'])->whereNumber('article')->name('show');
        Route::put('/{article}', [$controller, 'replacing'])->whereNumber('article')->name('replace');
        Route::patch('/{article}', [$controller, 'updating'])->whereNumber('article')->name('update');
        Route::delete('/{article}', [$controller, 'deleting'])->whereNumber('article')->name('destroy');
    });
    Route::apiResource('knowledge', KnowledgeController::class)->except('update');
    Route::put('knowledge/{knowledge}', [KnowledgeController::class, 'replace'])->name('knowledge.replace');
    Route::patch('knowledge/{knowledge}', [KnowledgeController::class, 'update'])->name('knowledge.update');
});
