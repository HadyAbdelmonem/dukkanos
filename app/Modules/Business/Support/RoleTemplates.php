<?php

declare(strict_types=1);

namespace App\Modules\Business\Support;

/**
 * The permission catalog and the role templates (F2.4). The SINGLE
 * source of truth, used by the permissions seed (migration
 * 000012), the template seeder (SeedBusinessRoles), the data
 * migration (000015), and the tests.
 *
 * The catalog grows as features arrive: each later feature adds
 * its permissions here (and to the templates it belongs to) and
 * seeds them in its own migration.
 */
final class RoleTemplates
{
    public const TEMPLATE_OWNER = 'owner';

    public const TEMPLATE_MANAGER = 'manager';

    public const TEMPLATE_CASHIER = 'cashier';

    public const TEMPLATE_ACCOUNTANT = 'accountant';

    public const TEMPLATE_WAREHOUSE = 'warehouse';

    public const TEMPLATE_CUSTOM = 'custom';

    public const TEMPLATES = [
        self::TEMPLATE_OWNER,
        self::TEMPLATE_MANAGER,
        self::TEMPLATE_CASHIER,
        self::TEMPLATE_ACCOUNTANT,
        self::TEMPLATE_WAREHOUSE,
    ];

    /**
     * The global permission catalog: name => scope + description.
     *
     * @return array<string, array{scope: string, description: string}>
     */
    public static function catalog(): array
    {
        return [
            'business.view' => [
                'scope' => 'tenant',
                'description' => 'View the business and its branches.',
            ],
            'business.update' => [
                'scope' => 'tenant',
                'description' => 'Edit the business name and activity type.',
            ],
            'business.archive' => [
                'scope' => 'tenant',
                'description' => 'Archive the business and its branches.',
            ],
            'business.settings.view' => [
                'scope' => 'tenant',
                'description' => 'View business settings.',
            ],
            'business.settings.update' => [
                'scope' => 'tenant',
                'description' => 'Edit business settings.',
            ],
            'branch.view' => [
                'scope' => 'branch',
                'description' => 'View a branch.',
            ],
            'branch.create' => [
                'scope' => 'branch',
                'description' => 'Create branches.',
            ],
            'branch.update' => [
                'scope' => 'branch',
                'description' => 'Edit a branch.',
            ],
            'branch.archive' => [
                'scope' => 'branch',
                'description' => 'Archive a branch.',
            ],
            'branch.settings.set' => [
                'scope' => 'branch',
                'description' => 'Set branch settings.',
            ],
            'members.view' => [
                'scope' => 'tenant',
                'description' => 'View business members.',
            ],
            'members.invite' => [
                'scope' => 'tenant',
                'description' => 'Invite users into the business.',
            ],
            'members.manage' => [
                'scope' => 'tenant',
                'description' => 'Suspend, reactivate, or remove members.',
            ],
            'roles.view' => [
                'scope' => 'tenant',
                'description' => 'View roles and their permissions.',
            ],
            'roles.manage' => [
                'scope' => 'tenant',
                'description' => 'Create, edit, or delete custom roles.',
            ],
            'audit.view' => [
                'scope' => 'tenant',
                'description' => 'View the business audit log.',
            ],
            'attachments.view' => [
                'scope' => 'tenant',
                'description' => 'View and download business attachments.',
            ],
            'attachments.upload' => [
                'scope' => 'tenant',
                'description' => 'Upload business attachments.',
            ],
            'attachments.delete' => [
                'scope' => 'tenant',
                'description' => 'Delete business attachments.',
            ],
        ];
    }

    /**
     * Template name => permission names. The Owner template gets
     * every catalog permission; the others get a subset.
     *
     * @return array<string, array<int, string>>
     */
    public static function templates(): array
    {
        $all = array_keys(self::catalog());

        return [
            self::TEMPLATE_OWNER => $all,
            self::TEMPLATE_MANAGER => [
                'business.view',
                'business.settings.view',
                'branch.view',
                'branch.create',
                'branch.update',
                'branch.archive',
                'branch.settings.set',
                'members.view',
                'members.invite',
                'roles.view',
                'audit.view',
                'attachments.view',
                'attachments.upload',
            ],
            self::TEMPLATE_CASHIER => [
                'business.view',
                'branch.view',
            ],
            self::TEMPLATE_ACCOUNTANT => [
                'business.view',
                'business.settings.view',
                'branch.view',
                'audit.view',
                'attachments.view',
            ],
            self::TEMPLATE_WAREHOUSE => [
                'business.view',
                'branch.view',
            ],
        ];
    }

    /**
     * Display names for the five templates (used by seeders).
     *
     * @return array<string, string>
     */
    public static function templateNames(): array
    {
        return [
            self::TEMPLATE_OWNER => 'Owner',
            self::TEMPLATE_MANAGER => 'Manager',
            self::TEMPLATE_CASHIER => 'Cashier',
            self::TEMPLATE_ACCOUNTANT => 'Accountant',
            self::TEMPLATE_WAREHOUSE => 'Warehouse',
        ];
    }
}
