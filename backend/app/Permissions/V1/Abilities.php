<?php

namespace App\Permissions\V1;

use App\Models\User;

/**
 * Token abilities of API v1. Each ability is granted to a set of roles and is
 * written into the JWT at login, so routes can check "ability:..." without a DB lookup.
 */
final class Abilities
{
    public const VIEW_MEMBERS = 'members.view';

    public const ENROLL = 'members.enroll';

    public const FILE_CLAIMS = 'claims.file';

    public const MAKE_PAYMENTS = 'payments.make';

    public const VIEW_REPORTS = 'reports.view';

    public const DECIDE_CLAIMS = 'claims.decide';

    public const MANAGE_LIVECHAT = 'livechat.manage';

    public const VIEW_STAFF_OVERVIEW = 'staff.overview';

    public const VIEW_REMITTANCES = 'remittances.view';

    public const VIEW_STAFF_LISTS = 'staff.lists';

    public const SUBMIT_AGENT_REMITTANCE = 'remittances.agent.submit';

    public const DECIDE_AGENT_REMITTANCE = 'remittances.agent.decide';

    public const SUBMIT_MANAGER_REMITTANCE = 'remittances.manager.submit';

    public const VIEW_MEMBER_DASHBOARD = 'member.dashboard';

    public const VERIFY_PAYMENTS = 'payments.verify';

    public const DECIDE_MANAGER_REMITTANCE = 'remittances.manager.decide';

    public const REVIEW_AI_ACTIONS = 'ai.actions.review';

    public const MANAGE_KNOWLEDGE = 'knowledge.manage';

    public const KNOWLEDGE_CREATE = 'knowledge:create';

    public const KNOWLEDGE_ASSIGN = 'knowledge:assign';

    public const KNOWLEDGE_UPDATE = 'knowledge:update';

    public const KNOWLEDGE_OWN_UPDATE = 'knowledge:own:update';

    public const KNOWLEDGE_REPLACE = 'knowledge:replace';

    public const KNOWLEDGE_DELETE = 'knowledge:delete';

    public const USER_VIEW = 'user:view';

    public const USER_CREATE = 'user:create';

    public const USER_UPDATE = 'user:update';

    public const USER_REPLACE = 'user:replace';

    public const USER_DELETE = 'user:delete';

    public const ADMINISTRATION = 'administration:manage';

    public const PLAN_MANAGEMENT = 'plans:manage';

    public const SERVICE_VIEW = 'services:view';

    public const SERVICE_MANAGE = 'services:manage';

    public const SERVICE_OWN_UPDATE = 'services:own:update';

    public const TRANSFER_VIEW = 'transfers:view';

    public const TRANSFER_REQUEST = 'transfers:request';

    public const TRANSFER_DECIDE = 'transfers:decide';

    public const PLAN_UPGRADE_VIEW = 'plan-upgrades:view';

    public const PLAN_UPGRADE_REQUEST = 'plan-upgrades:request';

    public const PLAN_UPGRADE_REVIEW = 'plan-upgrades:review';

    public const BENEFICIARY_MANAGE = 'beneficiaries:manage';

    private const PORTAL = ['customer', 'agent', 'manager', 'admin', 'superadmin'];

    private const MANAGEMENT = ['manager', 'admin', 'superadmin'];

    private const STAFF = ['agent', 'manager', 'admin', 'superadmin'];

    private const ADMINS = ['admin', 'superadmin'];

    /** Ability => roles that hold it (deny by default). */
    public static function map(): array
    {
        return [
            self::ADMINISTRATION => ['superadmin'],
            self::PLAN_MANAGEMENT => self::ADMINS,
            self::SERVICE_VIEW => ['driver', 'manager', 'admin', 'superadmin'],
            self::SERVICE_MANAGE => self::MANAGEMENT,
            self::SERVICE_OWN_UPDATE => ['driver'],
            self::TRANSFER_VIEW => ['customer', 'admin', 'superadmin'],
            self::TRANSFER_REQUEST => ['customer'],
            self::TRANSFER_DECIDE => self::ADMINS,
            self::PLAN_UPGRADE_VIEW => ['customer', ...self::ADMINS],
            self::PLAN_UPGRADE_REQUEST => ['customer'],
            self::PLAN_UPGRADE_REVIEW => self::ADMINS,
            self::BENEFICIARY_MANAGE => ['customer'],
            self::KNOWLEDGE_CREATE => self::ADMINS,
            self::KNOWLEDGE_ASSIGN => self::ADMINS,
            self::KNOWLEDGE_UPDATE => self::ADMINS,
            self::KNOWLEDGE_OWN_UPDATE => self::ADMINS,
            self::KNOWLEDGE_REPLACE => self::ADMINS,
            self::KNOWLEDGE_DELETE => self::ADMINS,
            self::USER_VIEW => ['superadmin'],
            self::USER_CREATE => ['superadmin'],
            self::USER_UPDATE => ['superadmin'],
            self::USER_REPLACE => ['superadmin'],
            self::USER_DELETE => ['superadmin'],
            self::VIEW_MEMBERS => self::PORTAL,
            self::ENROLL => self::PORTAL,
            self::FILE_CLAIMS => self::PORTAL,
            self::MAKE_PAYMENTS => self::PORTAL,
            self::VIEW_REPORTS => self::MANAGEMENT,
            self::DECIDE_CLAIMS => self::MANAGEMENT,
            self::MANAGE_LIVECHAT => self::MANAGEMENT,
            self::VIEW_STAFF_OVERVIEW => self::MANAGEMENT,
            self::VIEW_REMITTANCES => self::MANAGEMENT,
            self::VIEW_STAFF_LISTS => self::STAFF,
            self::SUBMIT_AGENT_REMITTANCE => ['agent'],
            self::DECIDE_AGENT_REMITTANCE => ['manager'],
            self::SUBMIT_MANAGER_REMITTANCE => ['manager'],
            self::VIEW_MEMBER_DASHBOARD => ['customer'],
            self::VERIFY_PAYMENTS => self::ADMINS,
            self::DECIDE_MANAGER_REMITTANCE => self::ADMINS,
            self::REVIEW_AI_ACTIONS => self::ADMINS,
            self::MANAGE_KNOWLEDGE => self::ADMINS,
        ];
    }

    /** Abilities granted to a role code. */
    public static function forRole(string $role): array
    {
        return array_keys(array_filter(self::map(), fn (array $roles) => in_array($role, $roles, true)));
    }

    public static function for(User $user): array
    {
        return self::forRole($user->roleCode());
    }
}
