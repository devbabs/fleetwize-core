<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Company\Concerns\ResolvesCompany;
use App\Http\Controllers\Controller;
use App\Models\CompanyUser;
use App\Models\User;
use App\Models\VehicleAssignment;
use App\Services\SystemLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Obrainwave\AccessTree\Models\Role;

class DriverController extends Controller
{
    use ResolvesCompany;

    public function index(Request $request): Response
    {
        $company = $this->currentCompany($request);

        $search = trim($request->string('search')->toString());
        $roleFilter = $request->string('role')->toString();

        $roleOptions = Role::query()
            ->where('company_id', $company->id)
            ->where('status', true)
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'can_be_assigned_vehicle'])
            ->map(fn (Role $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'slug' => $r->slug,
                'canBeAssignedVehicle' => (bool) $r->can_be_assigned_vehicle,
            ]);

        $rolesBySlug = $roleOptions->keyBy('slug');

        $staff = $company->companyUsers()
            ->with([
                'user:id,first_name,last_name,email,phone',
                'assignedRole:id,name,slug,can_be_assigned_vehicle',
                'currentAssignment.vehicle:id,license_plate,make,model',
                'latestCheckIn',
            ])
            ->when($search !== '', fn ($query) => $query->whereHas('user', fn ($userQuery) => $userQuery
                ->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->when($roleFilter !== '', fn ($query) => $query->where('role', $roleFilter))
            ->withCount('checkIns')
            ->paginate(15)
            ->withQueryString()
            ->through(function (CompanyUser $companyUser) use ($rolesBySlug) {
                $matchedRole = $companyUser->assignedRole
                    ?? $rolesBySlug->get($companyUser->role);

                return [
                    'id' => $companyUser->id,
                    'name' => $companyUser->user->full_name,
                    'firstName' => $companyUser->user->first_name,
                    'lastName' => $companyUser->user->last_name,
                    'email' => $companyUser->user->email,
                    'phone' => $companyUser->user->phone,
                    'roleId' => $companyUser->role_id ?? ($matchedRole['id'] ?? null),
                    'role' => $companyUser->role,
                    'roleText' => $companyUser->assignedRole?->name ?? ($matchedRole['name'] ?? $companyUser->role_text),
                    'assignedVehicleId' => $companyUser->currentAssignment?->vehicle_id,
                    'assignedVehicle' => $companyUser->currentAssignment?->vehicle
                        ? [
                            'id' => $companyUser->currentAssignment->vehicle->id,
                            'label' => trim(
                                ($companyUser->currentAssignment->vehicle->license_plate ?? '').
                                ' '.
                                collect([$companyUser->currentAssignment->vehicle->make, $companyUser->currentAssignment->vehicle->model])
                                    ->filter()
                                    ->implode(' ')
                            ),
                        ]
                        : null,
                    'checkInsCount' => $companyUser->check_ins_count,
                    'lastCheckInAt' => $companyUser->latestCheckIn?->created_at?->diffForHumans(),
                ];
            });

        return Inertia::render('company/drivers/index', [
            'staff' => $staff,
            'filters' => [
                'search' => $search,
                'role' => $roleFilter,
            ],
            'roleOptions' => $roleOptions,
            'vehicleOptions' => $company->vehicles()
                ->orderBy('license_plate')
                ->get(['id', 'license_plate', 'make', 'model'])
                ->map(fn ($vehicle) => [
                    'id' => $vehicle->id,
                    'label' => trim(($vehicle->license_plate ?? '').' '.collect([$vehicle->make, $vehicle->model])->filter()->implode(' ')),
                ]),
        ]);
    }

    public function store(Request $request, SystemLogService $systemLog): RedirectResponse
    {
        $company = $this->currentCompany($request);

        $role = Role::query()
            ->where('company_id', $company->id)
            ->find($request->integer('role_id'));

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:50', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:8'],
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')->where('company_id', $company->id)],
            'vehicle_id' => [
                'nullable',
                'integer',
                Rule::exists('vehicles', 'id')->where('company_id', $company->id),
                Rule::prohibitedIf(fn () => ! $role?->can_be_assigned_vehicle),
            ],
        ]);

        [$user, $companyUser] = DB::transaction(function () use ($company, $role, $validated) {
            $user = new User;
            $user->first_name = $validated['first_name'];
            $user->last_name = $validated['last_name'];
            $user->email = $validated['email'];
            $user->phone = $validated['phone'] ?? null;
            $user->password = $validated['password'];
            $user->email_verified_at = now();
            $user->save();

            $companyUser = new CompanyUser;
            $companyUser->user_id = $user->id;
            $companyUser->company_id = $company->id;
            $companyUser->role_id = $role->id;
            $companyUser->role = $role->slug;
            $companyUser->save();

            $otherCompanyRoleIds = $user->roles()
                ->where('roles.company_id', '!=', $company->id)
                ->pluck('roles.id')
                ->all();

            $user->roles()->sync([...$otherCompanyRoleIds, $role->id]);

            if (! empty($validated['vehicle_id'])) {
                $this->assignVehicle(
                    $company->id,
                    $companyUser->id,
                    (int) $validated['vehicle_id']
                );
            }

            return [$user, $companyUser];
        });

        $systemLog->log(
            event: 'staff.created',
            description: "Added {$role->name}: {$user->first_name} {$user->last_name}.",
            subject: $user,
            company: $company,
            newValues: [
                'name' => "{$user->first_name} {$user->last_name}",
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $role->name,
                'vehicle_id' => $validated['vehicle_id'] ?? null,
            ],
            category: 'staff',
            severity: 'info',
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "{$role->name} added successfully.",
        ]);

        return back();
    }

    public function update(Request $request, SystemLogService $systemLog): RedirectResponse
    {
        $company = $this->currentCompany($request);
        $companyUser = $company->companyUsers()
            ->with(['user', 'assignedRole', 'currentAssignment'])
            ->findOrFail((string) $request->route('driver'));

        $role = Role::query()
            ->where('company_id', $company->id)
            ->find($request->integer('role_id'));

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($companyUser->user_id)],
            'phone' => ['nullable', 'string', 'max:50'],
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')->where('company_id', $company->id)],
            'vehicle_id' => [
                'nullable',
                'integer',
                Rule::exists('vehicles', 'id')->where('company_id', $company->id),
                Rule::prohibitedIf(fn () => ! $role?->can_be_assigned_vehicle),
            ],
        ]);

        $oldValues = [
            'first_name' => $companyUser->user->first_name,
            'last_name' => $companyUser->user->last_name,
            'email' => $companyUser->user->email,
            'phone' => $companyUser->user->phone,
            'role' => $companyUser->assignedRole?->name ?? $companyUser->role,
            'vehicle_id' => $companyUser->currentAssignment?->vehicle_id,
        ];

        $nextVehicleId = $role->can_be_assigned_vehicle
            ? (! empty($validated['vehicle_id']) ? (int) $validated['vehicle_id'] : null)
            : null;

        DB::transaction(function () use ($company, $companyUser, $role, $validated, $oldValues, $nextVehicleId) {
            $companyUser->user->first_name = $validated['first_name'];
            $companyUser->user->last_name = $validated['last_name'];
            $companyUser->user->email = $validated['email'];
            $companyUser->user->phone = $validated['phone'] ?? null;
            $companyUser->user->save();

            $companyUser->role_id = $role->id;
            $companyUser->role = $role->slug;
            $companyUser->save();

            $otherCompanyRoleIds = $companyUser->user->roles()
                ->where('roles.company_id', '!=', $company->id)
                ->pluck('roles.id')
                ->all();

            $companyUser->user->roles()->sync([...$otherCompanyRoleIds, $role->id]);

            if ($oldValues['vehicle_id'] !== $nextVehicleId) {
                $companyUser->currentAssignment?->update([
                    'end_date' => now(),
                ]);

                if ($nextVehicleId) {
                    $this->assignVehicle(
                        $company->id,
                        $companyUser->id,
                        $nextVehicleId
                    );
                }
            }
        });

        $systemLog->log(
            event: 'staff.updated',
            description: "Updated staff {$companyUser->user->first_name} {$companyUser->user->last_name} ({$role->name}).",
            subject: $companyUser->user,
            company: $company,
            oldValues: $oldValues,
            newValues: [
                'first_name' => $companyUser->user->first_name,
                'last_name' => $companyUser->user->last_name,
                'email' => $companyUser->user->email,
                'phone' => $companyUser->user->phone,
                'role' => $role->name,
                'vehicle_id' => $nextVehicleId,
            ],
            category: 'staff',
            severity: 'info',
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Staff member updated.']);

        return back();
    }

    public function destroy(Request $request, SystemLogService $systemLog): RedirectResponse
    {
        $company = $this->currentCompany($request);
        $companyUser = $company->companyUsers()
            ->with(['user', 'assignedRole', 'currentAssignment'])
            ->findOrFail((string) $request->route('driver'));

        $oldValues = [
            'name' => $companyUser->user?->full_name,
            'email' => $companyUser->user?->email,
            'role' => $companyUser->assignedRole?->name ?? $companyUser->role,
            'vehicle_id' => $companyUser->currentAssignment?->vehicle_id,
        ];

        $companyUser->currentAssignment?->update(['end_date' => now()]);

        if ($companyUser->user) {
            $companyRoleIds = Role::where('company_id', $company->id)->pluck('id')->all();
            $companyUser->user->roles()->detach($companyRoleIds);
        }

        $companyUser->delete();

        $systemLog->log(
            event: 'staff.deleted',
            description: "Removed staff {$oldValues['name']} from company.",
            subject: $companyUser->user,
            company: $company,
            oldValues: $oldValues,
            category: 'staff',
            severity: 'warning',
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Staff member removed.']);

        return back();
    }

    protected function assignVehicle(int $companyId, int $companyUserId, int $vehicleId): void
    {
        $assignment = new VehicleAssignment;
        $assignment->company_id = $companyId;
        $assignment->company_user_id = $companyUserId;
        $assignment->vehicle_id = $vehicleId;
        $assignment->start_date = now();
        $assignment->save();
    }
}