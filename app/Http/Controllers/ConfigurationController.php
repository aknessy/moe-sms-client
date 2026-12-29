<?php

namespace App\Http\Controllers;

use App\Models\Bank;
use App\Models\BasicInformation;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Support\PromotionDue;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ConfigurationController extends Controller
{
    static string $page_title = 'MOE | Administration';

    private string $uri;

    public function __construct(Request $request)
    {
        $this->uri = $request->getRequestUri();
    }

    /** The permission vocabulary lives on the model that stores them. */
    public const PERMISSIONS = Permission::AVAILABLE;

    private function page(string $view, string $title, string $active_page, array $data = [])
    {
        return view($view, array_merge([
            'page_title' => self::$page_title . ' - ' . $title,
            'active_page' => $active_page,
            'uri_segments' => explode('/', $this->uri),
            'app_version' => config('app.app_version')
        ], $data));
    }

    public function index()
    {
        return $this->page('config/config', 'Settings', 'config', [
            'organisation' => Setting::organisation(),
            'lowestGradeLevel' => PromotionDue::lowestGradeLevel(),
            'topGradeLevel' => BasicInformation::GRADE_LEVELS[1],
            'printing' => Setting::printing(),
        ]);
    }

    /**
     * The banks officers' pay may go into, and their sort codes. Staff
     * Accounts offers exactly these. Kept by the Administrator and the head
     * of Finance & Account.
     */
    public function banks()
    {
        return $this->page('config/banks', 'Banks', 'banks', [
            'banks' => Bank::withCount('accounts')->orderBy('name')->get(),
        ]);
    }

    /**
     * The salary structures: pay scales giving the annual basic salary at each
     * grade level and step. The Salary Structure page works from whichever is
     * current. Kept by the Administrator and the head of Finance & Account.
     */
    public function salaryStructures()
    {
        return $this->page('config/salary-structures', 'Salary Structure Setup', 'salary-structures', [
            'structures' => \App\Models\SalaryStructure::withCount('scales')->orderByDesc('effective_from')->get(),
            'gradeLevels' => \App\Models\SalaryStructure::gradeLevels(),
            'steps' => range(1, \App\Models\SalaryStructure::STEPS),
        ]);
    }

    /**
     * What the add and edit forms send, checked: the details, and only the
     * cells of the grid that were filled in, at real grade levels and steps.
     *
     * @return array{0: array, 1: array<int, array{grade_level: int, step: int, annual_basic: mixed}>}
     */
    private function salaryStructureInput(Request $request, ?int $ignoring = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120',
                       Rule::unique('salary_structures', 'name')->ignore($ignoring)],
            'effective_from' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:1000'],
            'amounts' => ['required', 'array'],
            'amounts.*' => ['nullable', 'array'],
            'amounts.*.*' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ], [
            'name.required' => 'Give the salary structure a name.',
            'name.unique' => 'There is already a salary structure with that name.',
            'effective_from.required' => 'Say when it takes effect.',
            'amounts.required' => 'Enter the annual basic salary for at least one grade level and step.',
            'amounts.*.*.numeric' => 'Each amount must be a number.',
            'amounts.*.*.min' => 'An amount cannot be negative.',
        ]);

        $cells = [];

        foreach ($data['amounts'] as $grade => $steps) {
            foreach ((array) $steps as $step => $amount) {
                if ($amount === null || $amount === '') {
                    continue;
                }

                if (! in_array((int) $grade, \App\Models\SalaryStructure::gradeLevels(), true)
                    || (int) $step < 1 || (int) $step > \App\Models\SalaryStructure::STEPS) {
                    continue;
                }

                $cells[] = ['grade_level' => (int) $grade, 'step' => (int) $step, 'annual_basic' => $amount];
            }
        }

        if ($cells === []) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'amounts' => 'Enter the annual basic salary for at least one grade level and step.',
            ]);
        }

        return [$data, $cells];
    }

    public function storeSalaryStructure(Request $request)
    {
        [$data, $cells] = $this->salaryStructureInput($request);

        $structure = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $cells) {
            $structure = \App\Models\SalaryStructure::create([
                'name' => $data['name'],
                'effective_from' => $data['effective_from'],
                'description' => $data['description'] ?? null,
                'created_by' => auth()->id(),
            ]);

            $structure->scales()->createMany($cells);

            return $structure;
        });

        // The first one is the one in force until someone switches.
        if (\App\Models\SalaryStructure::where('is_current', true)->doesntExist()) {
            $structure->makeCurrent();
        }

        return redirect()->route('salary-structures')
            ->with('status', "{$structure->name} added with " . count($cells) . ' scale(s).');
    }

    /**
     * The scales of one structure, laid out as the sheet that is printed: A4
     * landscape, with the head of Finance & Account's name and a place to sign
     * at the foot.
     */
    public function showSalaryStructure(\App\Models\SalaryStructure $structure)
    {
        $scales = $structure->scales()->get();

        // [grade level][step] => amount, and only the rows and columns that
        // carry something, so the sheet is no wider than the scale is.
        $grid = $scales->groupBy('grade_level')
            ->map(fn ($row) => $row->pluck('annual_basic', 'step')->all())
            ->sortKeys()->all();

        $head = User::query()
            ->where('is_active', 1)
            ->whereHas('roleRecord', fn ($q) => $q->where('role', \App\Support\Menu::FINANCE_HEAD_ROLE))
            ->with('staff')
            ->first();

        return $this->page('config/salary-structure-show', "{$structure->name} - Scales", 'salary-structures', [
            'structure' => $structure,
            'grid' => $grid,
            'steps' => $scales->pluck('step')->unique()->sort()->values()->all(),
            'cells' => $scales->count(),
            'head' => $head,
            // Firstname first, the way a name is signed under.
            'headName' => $head?->staff
                ? trim(preg_replace('/\s+/', ' ', "{$head->staff->firstname} {$head->staff->othernames} {$head->staff->surname}"))
                : null,
        ]);
    }

    /** The same form as adding one, filled in with what is saved. */
    public function editSalaryStructure(\App\Models\SalaryStructure $structure)
    {
        return $this->page('config/salary-structure-edit', "Edit {$structure->name}", 'salary-structures', [
            'structure' => $structure,
            'gradeLevels' => \App\Models\SalaryStructure::gradeLevels(),
            'steps' => range(1, \App\Models\SalaryStructure::STEPS),
            // [grade level][step] => amount, to fill the grid.
            'saved' => $structure->scales()->get()
                ->groupBy('grade_level')
                ->map(fn ($row) => $row->pluck('annual_basic', 'step')->all())
                ->all(),
        ]);
    }

    /**
     * Save changes to a structure. The grid is the whole scale: a cell left
     * blank is a cell removed, so what the form sends replaces what was saved.
     * The structure keeps its place — current stays current.
     */
    public function updateSalaryStructure(Request $request, \App\Models\SalaryStructure $structure)
    {
        [$data, $cells] = $this->salaryStructureInput($request, $structure->id);

        \Illuminate\Support\Facades\DB::transaction(function () use ($structure, $data, $cells) {
            $structure->update([
                'name' => $data['name'],
                'effective_from' => $data['effective_from'],
                'description' => $data['description'] ?? null,
            ]);

            $structure->scales()->delete();
            $structure->scales()->createMany($cells);
        });

        return redirect()->route('salary-structures')
            ->with('status', "{$structure->name} updated with " . count($cells) . ' scale(s).');
    }

    public function removeSalaryStructure(\App\Models\SalaryStructure $structure)
    {
        // Pay is worked out against the current one, so it stays.
        if ($structure->is_current) {
            return redirect()->route('salary-structures')->withErrors([
                'structure' => "{$structure->name} is the current salary structure. Switch to another before removing it.",
            ]);
        }

        $structure->scales()->delete();
        $structure->delete();

        return redirect()->route('salary-structures')->with('status', "{$structure->name} removed.");
    }

    public function storeBank(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:banks,name'],
            'sort_code' => ['required', 'digits_between:3,9'],
        ], $this->bankMessages());

        Bank::create($data);

        return redirect()->route('banks')->with('status', "{$data['name']} added.");
    }

    public function updateBank(Request $request, Bank $bank)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('banks', 'name')->ignore($bank->id)],
            'sort_code' => ['required', 'digits_between:3,9'],
        ], $this->bankMessages());

        $bank->update($data);

        return redirect()->route('banks')->with('status', "{$bank->name} updated.");
    }

    public function removeBank(Bank $bank)
    {
        // An account held with it would be left without a bank.
        if ($bank->accounts()->exists()) {
            return redirect()->route('banks')->withErrors([
                'bank' => "{$bank->name} has staff accounts recorded against it, so it cannot be removed.",
            ]);
        }

        // Nor while a move to it is waiting to be approved.
        if (\App\Models\BankAccountChange::pending()->where('to_bank_id', $bank->id)->exists()) {
            return redirect()->route('banks')->withErrors([
                'bank' => "A move to {$bank->name} is waiting for approval, so it cannot be removed yet.",
            ]);
        }

        $bank->delete();

        return redirect()->route('banks')->with('status', "{$bank->name} removed.");
    }

    private function bankMessages(): array
    {
        return [
            'name.required' => 'Give the name of the bank.',
            'name.unique' => 'That bank is already on the list.',
            'sort_code.required' => 'Give the bank\'s sort code.',
            'sort_code.digits_between' => 'A sort code is 3 to 9 digits.',
        ];
    }

    /**
     * The directorates and the desks inside them.
     *
     * Both are reference lists rather than free text: a department nobody
     * heads is one an officer's applications reach nobody from, and a unit
     * written in by hand belongs to no department at all.
     */
    public function departments()
    {
        // A department that has appeared on a staff record since this was
        // last opened still needs a head naming.
        Department::syncWithStaffRecords();

        return $this->page('config/departments', 'Departments & Units', 'departments', [
            'departments' => Department::ordered(),
            // Only the roles that head something; the rest are not offered.
            'hodRoles' => Role::ordered()
                ->filter(fn ($role) => str_starts_with($role->role, 'HOD '))
                ->pluck('role', 'role')
                ->all(),
        ]);
    }

    /** Add a unit to a department. */
    public function storeUnit(Request $request)
    {
        $data = $request->validate([
            'department_id' => ['required', 'exists:departments,id'],
            'name' => ['required', 'string', 'max:120',
                       // The same name may serve two departments; within one
                       // it is named once.
                       Rule::unique('units', 'name')
                           ->where('department_id', $request->input('department_id'))],
        ], [
            'department_id.required' => 'Choose the department the unit belongs to.',
            'name.required' => 'Give the unit a name.',
            'name.unique' => 'That department already has a unit by that name.',
        ]);

        Unit::create($data);

        return redirect()->route('departments')
            ->with('status', "{$data['name']} added.");
    }

    /**
     * Take a unit off. Officers are recorded against the unit's name rather
     * than against the row, so removing it leaves their record as it was and
     * only stops the unit being chosen again.
     */
    public function removeUnit(Unit $unit)
    {
        $name = $unit->name;

        $unit->delete();

        return redirect()->route('departments')
            ->with('status', "{$name} removed. Officers already recorded in it are unchanged.");
    }

    /**
     * The command's own details, which head every letter the system raises.
     */
    public function storeSettings(Request $request)
    {
        $data = $request->validate([
            'organisation_name' => ['required', 'string', 'max:160'],
            'organisation_command' => ['nullable', 'string', 'max:160'],
            'organisation_address' => ['nullable', 'string', 'max:400'],
            'organisation_telephone' => ['nullable', 'string', 'max:60'],
            'organisation_email' => ['nullable', 'email', 'max:160'],
            'organisation_commissioner_title' => ['required', 'string', 'max:160'],
        ], [
            'organisation_name.required' => 'Give the name this command writes under.',
            'organisation_commissioner_title.required' =>
                'Give the title an application is finally addressed to.',
        ]);

        Setting::putMany([
            'organisation.name' => $data['organisation_name'],
            'organisation.command' => $data['organisation_command'] ?? null,
            'organisation.address' => $data['organisation_address'] ?? null,
            'organisation.telephone' => $data['organisation_telephone'] ?? null,
            'organisation.email' => $data['organisation_email'] ?? null,
            'organisation.commissioner_title' => $data['organisation_commissioner_title'],
        ]);

        return redirect()->route('config')->with('status', 'Organisation details saved.');
    }

    /**
     * Rules the command sets rather than the code. At present, how far down
     * the grade levels a promotion exercise reaches.
     */
    public function storeRules(Request $request)
    {
        $data = $request->validate([
            'promotion_lowest_grade_level' => [
                'required', 'integer',
                'between:1,' . BasicInformation::GRADE_LEVELS[1],
            ],
        ], [
            'promotion_lowest_grade_level.required' =>
                'Give the lowest grade level considered for promotion.',
            'promotion_lowest_grade_level.between' =>
                'That is not a grade level on the scale.',
        ]);

        Setting::put('promotion.lowest_grade_level', (string) $data['promotion_lowest_grade_level']);

        return redirect()->route('config')->with('status', 'Promotion rules saved.');
    }

    /**
     * How the printable bio-data goes to paper — the sheet it is laid out on
     * and whether it stands or lies. The bio-data page reads these when it
     * sets its own print rules.
     */
    public function storePrinting(Request $request)
    {
        $data = $request->validate([
            'print_size' => ['required', Rule::in(['A3', 'A4'])],
            'print_orientation' => ['required', Rule::in(['Landscape', 'Portrait'])],
        ], [
            'print_size.in' => 'Choose a paper size the sheet is set to.',
            'print_orientation.in' => 'Choose an orientation the sheet is set to.',
        ]);

        Setting::putMany([
            'bio_data.print_size' => $data['print_size'],
            'bio_data.print_orientation' => $data['print_orientation'],
        ]);

        return redirect()->route('config')
            ->with('status', "Bio-data now prints on {$data['print_size']} paper, {$data['print_orientation']}.");
    }

    /**
     * Add a directorate. The staff wizard offers what is here and nothing
     * else, so a new one has to be recorded before anyone can be put in it.
     */
    public function storeDepartment(Request $request)
    {
        $data = $request->validate([
            'department' => ['required', 'string', 'max:120', 'unique:departments,department'],
            'role' => ['nullable', Rule::in(Role::pluck('role')->all())],
        ], [
            'department.required' => 'Give the department a name.',
            'department.unique' => 'That department is already on the list.',
        ]);

        Department::create([
            'department' => $data['department'],
            'role' => $data['role'] ?: null,
        ]);

        return redirect()->route('departments')->with('status', "{$data['department']} added.");
    }

    /**
     * Which role heads which department. An application is routed by this, so
     * a department left unanswered simply goes to the administrators.
     */
    public function storeDepartmentHeads(Request $request)
    {
        $roles = Role::pluck('role')->all();

        $data = $request->validate([
            'heads' => ['nullable', 'array'],
            'heads.*' => ['nullable', Rule::in($roles)],
        ], [
            'heads.*.in' => 'That is not a role on the system.',
        ]);

        foreach ($data['heads'] ?? [] as $id => $role) {
            Department::where('id', $id)->update(['role' => $role ?: null]);
        }

        return redirect()->route('departments')->with('status', 'Department heads saved.');
    }

    public function usersRoles()
    {
        return $this->page('config/users-roles', 'Users, Roles & Permissions', 'users-roles', [
            'users' => User::with(['staff', 'roleRecord'])->orderBy('username')->paginate(15)->withQueryString(),
            // Only officers without an account: one account per officer.
            'staffOptions' => BasicInformation::query()
                ->whereNotIn('ulid', User::whereNotNull('basic_information_ulid')->pluck('basic_information_ulid'))
                ->orderBy('surname')
                ->get()
                ->mapWithKeys(fn ($s) => [$s->ulid => trim("{$s->surname} {$s->firstname}") . " ({$s->staff_number})"])
                ->all(),
            'roles' => Role::options(),
            'roleRecords' => $roles = Role::ordered()->load(['creator', 'permissions']),
            'availablePermissions' => self::PERMISSIONS,
            // What each role allows, so choosing one narrows the permissions
            // offered against the account without a round trip.
            'permissionsByRole' => $roles->mapWithKeys(
                fn ($role) => [$role->role => $role->permissionNames()]
            ),
        ]);
    }

    /**
     * Set what a role allows. The checkboxes carry the whole set, so what is
     * absent is withdrawn.
     */
    public function storeRolePermissions(Request $request, Role $role)
    {
        $data = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [Rule::in(array_keys(self::PERMISSIONS))],
        ]);

        $granted = $data['permissions'] ?? [];

        $role->grant($granted);
        $role->revoke(array_diff(array_keys(self::PERMISSIONS), $granted));

        // An account cannot keep a permission its role no longer allows.
        $withdrawn = $this->pruneAccountPermissions($role);

        return redirect()->route('users-roles')->with('status',
            trim("{$role->role} may now " . (($granted === []) ? 'do nothing.' : implode(', ', $granted) . '.')
                . ($withdrawn ? " Withdrew it from {$withdrawn} account(s) that no longer qualified." : '')));
    }

    /**
     * Strip from every account holding this role anything the role no longer
     * allows, and report how many were touched.
     */
    private function pruneAccountPermissions(Role $role): int
    {
        $allowed = $role->fresh()->permissionNames();
        $touched = 0;

        foreach ($role->users as $user) {
            $held = json_decode($user->permissions, true) ?: [];
            $kept = array_values(array_intersect($held, $allowed));

            if ($kept !== $held) {
                $user->update(['permissions' => json_encode($kept)]);
                $touched++;
            }
        }

        return $touched;
    }

    /**
     * A dashboard account is opened for an officer already on the staff
     * register; only the credentials and what they may do are recorded here.
     */
    public function storeUser(Request $request)
    {
        // An account may be given some of what its role allows, and nothing
        // beyond it.
        $allowed = Role::where('role', $request->input('role'))->first()?->permissionNames() ?? [];

        $data = $request->validate([
            'basic_information_ulid' => ['required', 'exists:basic_informations,ulid',
                                         'unique:users,basic_information_ulid'],
            'username' => ['required', 'string', 'max:60', 'unique:users,username'],
            'email' => ['required', 'email', 'max:160', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'exists:roles,role'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [Rule::in($allowed)],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'basic_information_ulid.unique' => 'That officer already has a dashboard account.',
            'basic_information_ulid.required' => 'Choose the officer this account belongs to.',
            'permissions.*.in' => 'That permission is not one the chosen role allows.',
        ]);

        User::create([
            'basic_information_ulid' => $data['basic_information_ulid'],
            'username' => $data['username'],
            'email' => $data['email'],
            // Hashed by the cast on the model.
            'password' => $data['password'],
            'role' => $data['role'],
            'permissions' => json_encode($data['permissions'] ?? []),
            'is_active' => $request->boolean('is_active') ? 1 : 0,
        ]);

        return redirect()->route('users-roles')->with('status', 'Dashboard account created.');
    }

    /**
     * Give an existing account another role. What it may be given of that
     * role's permissions is cut back to what the new role allows.
     */
    public function updateUserRole(Request $request, User $user)
    {
        $data = $request->validate([
            'role' => ['required', 'exists:roles,role'],
        ], ['role.required' => 'Choose the role to give them.']);

        if ($user->id === auth()->id()) {
            return back()->withErrors(['account' => 'You cannot change your own role.']);
        }

        if (\App\Models\GapDelegate::where('basic_information_ulid', $user->basic_information_ulid)->exists()) {
            return back()->withErrors([
                'account' => "{$user->username} is a delegate of a department head. Withdraw the delegation first, then change their role.",
            ]);
        }

        // Someone has to be able to run this page.
        if ($user->actual_role === User::ADMIN_ROLE && $data['role'] !== User::ADMIN_ROLE
            && User::where('is_active', 1)->whereHas('roleRecord', fn ($q) => $q->where('role', User::ADMIN_ROLE))->count() <= 1) {

            return back()->withErrors(['account' => 'That is the only active Administrator, so they cannot be moved off the role.']);
        }

        $user->role = $data['role'];
        $user->save();

        // Keep only the permissions the new role allows.
        $allowed = Role::where('role', $data['role'])->first()?->permissionNames() ?? [];
        $held = json_decode($user->permissions, true) ?: [];
        $user->update(['permissions' => json_encode(array_values(array_intersect($held, $allowed)))]);

        return redirect()->route('users-roles')->with('status', "{$user->username} is now {$data['role']}.");
    }

    /**
     * Issue a new random password for an account, shown once. Nothing is kept
     * but its hash, so it cannot be looked up again — only reissued.
     */
    public function resetUserPassword(User $user)
    {
        $password = \Illuminate\Support\Str::password(12, symbols: false);

        $user->update(['password' => $password]);

        return redirect()->route('users-roles')->with('issued_password', [
            'username' => $user->username,
            'name' => $user->full_name,
            'password' => $password,
        ]);
    }

    /**
     * Deactivating is the way an account is withdrawn: the staff record and
     * everything attached to it stays put.
     */
    public function toggleUser(Request $request, User $user)
    {
        $user->update(['is_active' => $user->is_active ? 0 : 1]);

        return redirect()->route('users-roles')
            ->with('status', "Account {$user->username} " . ($user->is_active ? 'reactivated' : 'deactivated') . '.');
    }

    public function auditTrail()
    {
        return $this->page('config/audit-trail', 'Audit Trail', 'audit-trail');
    }

    public function referenceData()
    {
        return $this->page('config/reference-data', 'Reference Data', 'reference-data');
    }

    public function notificationTemplates()
    {
        return $this->page('config/notification-templates', 'Notification Templates', 'notification-templates');
    }

    public function backupData()
    {
        return $this->page('config/backup-data', 'Backup & Data', 'backup-data');
    }

    public function create()
    {
    }

    public function update()
    {
    }
}
