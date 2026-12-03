<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyUser;
use Illuminate\Support\Facades\DB;
use Obrainwave\AccessTree\Models\Permission;
use Obrainwave\AccessTree\Models\Role;

class CompanyRoleProvisioner
{
    /**
     * Retired legacy role slugs mapped to their streamlined core equivalent.
     *
     * @var array<string, string>
     */
    public const LEGACY_ROLE_MIGRATIONS = [
        'dispatch-rider' => 'driver',
        'vehicle-operator' => 'driver',
        'branch-manager' => 'dispatcher',
        'control-room-officer' => 'dispatcher',
        'supervisor' => 'dispatcher',
        'staff' => 'fleet-manager',
        'mechanic' => 'maintenance-manager',
        'tracker-installer' => 'maintenance-manager',
        'workshop-admin' => 'maintenance-manager',
    ];

    /**
     * Core operational starter roles for each company.
     * Admins can customize permissions or create additional custom roles anytime.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function defaultTemplates(): array
    {
        return [
            'admin' => [
                'name' => 'Company Admin',
                'description' => 'Full control over fleet, staff, roles, financials, settings, and audit logs.',
                'is_system' => true,
                'can_be_assigned_vehicle' => false,
                'permissions' => ['*'],
            ],
            'fleet-manager' => [
                'name' => 'Fleet Manager',
                'description' => 'Day-to-day fleet operations: vehicles, driver assignments, maintenance, fuel, expenses, and reports.',
                'is_system' => false,
                'can_be_assigned_vehicle' => false,
                'permissions' => [
                    'overview.view', 'live_tracking.view', 'playback.view',
                    'vehicles.view', 'vehicles.create', 'vehicles.update', 'vehicles.import', 'vehicles.assign_driver', 'vehicles.send_command',
                    'documents.view', 'documents.create', 'documents.update', 'documents.delete',
                    'geofences.view', 'geofences.create', 'geofences.update', 'geofences.delete', 'geofences.assign',
                    'alarms.view', 'alarms.acknowledge', 'alarms.share',
                    'maintenance.view', 'maintenance.manage_schedules', 'maintenance.log_service', 'maintenance.acknowledge_alerts',
                    'fuel.view', 'fuel.create', 'fuel.update', 'fuel.delete',
                    'expenses.view', 'expenses.create', 'expenses.update', 'expenses.delete',
                    'drivers.view', 'drivers.manage', 'scorecards.view',
                    'reports.view', 'reports.export',
                    'staff.view',
                ],
            ],
            'dispatcher' => [
                'name' => 'Dispatcher',
                'description' => 'Monitors live tracking, route playback, geofences, alarms, and vehicle-to-driver assignments.',
                'is_system' => false,
                'can_be_assigned_vehicle' => false,
                'permissions' => [
                    'overview.view', 'live_tracking.view', 'playback.view',
                    'vehicles.view', 'vehicles.assign_driver',
                    'geofences.view', 'geofences.assign',
                    'alarms.view', 'alarms.acknowledge',
                    'drivers.view', 'scorecards.view',
                    'reports.view',
                ],
            ],
            'maintenance-manager' => [
                'name' => 'Maintenance Manager',
                'description' => 'Manages service schedules, completed repairs, compliance documents, diagnostic faults, and workshop portal.',
                'is_system' => false,
                'can_be_assigned_vehicle' => false,
                'permissions' => [
                    'overview.view', 'vehicles.view',
                    'documents.view', 'documents.create', 'documents.update',
                    'alarms.view', 'alarms.acknowledge',
                    'maintenance.view', 'maintenance.manage_schedules', 'maintenance.log_service', 'maintenance.acknowledge_alerts',
                    'expenses.view', 'expenses.create', 'expenses.update',
                    'workshop.view', 'workshop.log_diagnostics',
                    'reports.view',
                ],
            ],
            'driver' => [
                'name' => 'Driver',
                'description' => 'Operates assigned fleet vehicles, logs fuel receipts, and views own safety scorecard.',
                'is_system' => false,
                'can_be_assigned_vehicle' => true,
                'permissions' => [
                    'vehicles.view',
                    'fuel.view',
                    'fuel.create',
                    'scorecards.view',
                ],
            ],
            'auditor' => [
                'name' => 'Read-Only Auditor',
                'description' => 'View-only compliance and financial access across reports, fuel/expenses, and system audit logs.',
                'is_system' => false,
                'can_be_assigned_vehicle' => false,
                'permissions' => [
                    'overview.view', 'live_tracking.view', 'playback.view',
                    'vehicles.view', 'documents.view', 'geofences.view',
                    'alarms.view', 'maintenance.view',
                    'fuel.view', 'expenses.view',
                    'drivers.view', 'scorecards.view',
                    'reports.view', 'reports.export',
                    'staff.view', 'roles.view', 'system_logs.view',
                ],
            ],
        ];
    }

    public function provisionForCompany(Company $company): void
    {
        $allPermissions = Permission::query()->pluck('id', 'slug');

        DB::transaction(function () use ($company, $allPermissions) {
            $rolesBySlug = [];

            foreach (self::defaultTemplates() as $slug => $config) {
                $role = Role::query()->updateOrCreate(
                    [
                        'company_id' => $company->id,
                        'slug' => $slug,
                    ],
                    [
                        'name' => $config['name'],
                        'description' => $config['description'],
                        'is_system' => $config['is_system'],
                        'can_be_assigned_vehicle' => $config['can_be_assigned_vehicle'],
                        'status' => 1,
                    ]
                );

                $permissionIds = $config['permissions'] === ['*']
                    ? $allPermissions->values()->all()
                    : collect($config['permissions'])
                        ->map(fn (string $permSlug) => $allPermissions->get($permSlug))
                        ->filter()
                        ->values()
                        ->all();

                $role->permissions()->sync($permissionIds);
                $rolesBySlug[$slug] = $role;
            }

            // Migrate any staff still on retired legacy roles and prune unused legacy template roles
            foreach (self::LEGACY_ROLE_MIGRATIONS as $legacySlug => $targetSlug) {
                $targetRole = $rolesBySlug[$targetSlug] ?? null;
                if (! $targetRole) {
                    continue;
                }

                $legacyRole = Role::query()
                    ->where('company_id', $company->id)
                    ->where('slug', $legacySlug)
                    ->first();

                $affectedCompanyUsers = CompanyUser::query()
                    ->where('company_id', $company->id)
                    ->where(function ($q) use ($legacySlug, $legacyRole) {
                        $q->where('role', $legacySlug);
                        if ($legacyRole) {
                            $q->orWhere('role_id', $legacyRole->id);
                        }
                    })
                    ->with('user')
                    ->get();

                foreach ($affectedCompanyUsers as $cu) {
                    $cu->update([
                        'role_id' => $targetRole->id,
                        'role' => $targetRole->slug,
                    ]);

                    if ($cu->user) {
                        $otherCompanyRoleIds = $cu->user->roles()
                            ->where('roles.company_id', '!=', $company->id)
                            ->pluck('roles.id')
                            ->all();

                        $cu->user->roles()->sync([...$otherCompanyRoleIds, $targetRole->id]);
                    }
                }

                if ($legacyRole && ! $legacyRole->users()->exists()) {
                    $legacyRole->permissions()->detach();
                    $legacyRole->delete();
                }
            }
        });
    }
}