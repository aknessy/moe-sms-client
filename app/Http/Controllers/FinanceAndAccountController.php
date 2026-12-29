<?php

namespace App\Http\Controllers;

use App\Models\Allowance;
use App\Models\Bank;
use App\Models\BankAccountChange;
use App\Models\BasicInformation;
use App\Models\Notification;
use App\Models\SalaryStructure;
use App\Models\StaffBankAccount;
use App\Models\User;
use App\Support\Menu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FinanceAndAccountController extends Controller
{
    static string $page_title = 'MOE | Finance & Account';

    private string $uri;

    public function __construct(Request $request)
    {
        $this->uri = $request->getRequestUri();
    }

    private function page(string $view, string $title, string $active_page)
    {
        return view($view, [
            'page_title' => self::$page_title . ' - ' . $title,
            'active_page' => $active_page,
            'uri_segments' => explode('/', $this->uri),
            'app_version' => config('app.app_version')
        ]);
    }

    /** The salary structure in force, and a way to switch to another. */
    public function salaryStructure()
    {
        $current = SalaryStructure::current();
        $scales = $current?->scales()->get() ?? collect();

        return view('finance-account/salary-structure', [
            // The active structure's scales: [grade level][step] => annual basic,
            // and only the rows and columns that carry something.
            'grid' => $scales->groupBy('grade_level')
                ->map(fn ($row) => $row->pluck('annual_basic', 'step')->all())
                ->sortKeys()->all(),
            'steps' => $scales->pluck('step')->unique()->sort()->values()->all(),
            'page_title' => self::$page_title . ' - Salary Structure',
            'active_page' => 'salary-structure',
            'uri_segments' => explode('/', $this->uri),
            'app_version' => config('app.app_version'),
            'current' => $current,
            'summary' => $current?->summary(),
            // The ones it could be switched to.
            'others' => SalaryStructure::where('is_current', false)->orderByDesc('effective_from')->get(),
            // Switching is the Administrator's and the head of Finance &
            // Account's; everyone else with the page reads it.
            'mayManage' => Menu::mayKeepStaffAccounts(auth()->user()),
        ]);
    }

    public function switchSalaryStructure(Request $request)
    {
        abort_unless(Menu::mayKeepStaffAccounts(auth()->user()), 403,
            'Only the Administrator and the head of Finance & Account switch the salary structure.');

        $data = $request->validate([
            'salary_structure_id' => ['required', Rule::exists('salary_structures', 'id')],
        ], [
            'salary_structure_id.required' => 'Choose the salary structure to switch to.',
            'salary_structure_id.exists' => 'Choose one of the salary structures in the list.',
        ]);

        $structure = SalaryStructure::findOrFail($data['salary_structure_id']);

        if ($structure->is_current) {
            return back()->withErrors(['salary_structure_id' => "{$structure->name} is already the current salary structure."]);
        }

        $structure->makeCurrent();

        return redirect()->route('salary-structure')->with('status', "Switched to {$structure->name}.");
    }

    /**
     * Allowances: a type of extra pay and what it is worth a year at a grade
     * level. Everyone with the page reads the list; the Administrator and the
     * head of Finance & Account add to it and change it.
     */
    public function allowances()
    {
        return view('finance-account/allowances', [
            'page_title' => self::$page_title . ' - Allowances',
            'active_page' => 'allowances',
            'uri_segments' => explode('/', $this->uri),
            'app_version' => config('app.app_version'),
            'allowances' => Allowance::orderBy('type')->orderBy('grade_level')->get(),
            'gradeLevels' => SalaryStructure::gradeLevels(),
            'mayManage' => Menu::mayKeepStaffAccounts(auth()->user()),
        ]);
    }

    /** What the add and edit forms send, checked. */
    private function allowanceInput(Request $request, ?int $ignoring = null): array
    {
        $request->merge(['type' => trim((string) $request->input('type'))]);

        return $request->validate([
            'type' => ['required', 'string', 'max:80'],
            'grade_level' => ['required', 'integer', Rule::in(SalaryStructure::gradeLevels())],
            'amount' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ], [
            'type.required' => 'Say what kind of allowance this is.',
            'grade_level.required' => 'Choose the grade level it is for.',
            'grade_level.in' => 'Choose one of the grade levels in the list.',
            'amount.required' => 'Enter the amount.',
            'amount.numeric' => 'The amount must be a number.',
            'amount.min' => 'The amount cannot be negative.',
        ]);
    }

    /** Refuse a second amount for the same type at the same grade level. */
    private function guardAllowanceDuplicate(array $data, ?int $ignoring = null): void
    {
        $exists = Allowance::where('type', $data['type'])
            ->where('grade_level', $data['grade_level'])
            ->when($ignoring, fn ($q) => $q->where('id', '!=', $ignoring))
            ->exists();

        if ($exists) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'type' => "There is already a {$data['type']} allowance for grade level {$data['grade_level']}; edit that one instead.",
            ]);
        }
    }

    public function storeAllowance(Request $request)
    {
        $data = $this->allowanceInput($request);
        $this->guardAllowanceDuplicate($data);

        Allowance::create($data + ['created_by' => auth()->id()]);

        return redirect()->route('allowances')
            ->with('status', "{$data['type']} allowance added for grade level {$data['grade_level']}.");
    }

    public function editAllowance(Allowance $allowance)
    {
        return view('finance-account/allowance-edit', [
            'page_title' => self::$page_title . ' - Edit Allowance',
            'active_page' => 'allowances',
            'uri_segments' => explode('/', $this->uri),
            'app_version' => config('app.app_version'),
            'allowance' => $allowance,
            'gradeLevels' => SalaryStructure::gradeLevels(),
        ]);
    }

    public function updateAllowance(Request $request, Allowance $allowance)
    {
        $data = $this->allowanceInput($request);
        $this->guardAllowanceDuplicate($data, $allowance->id);

        $allowance->update($data);

        return redirect()->route('allowances')
            ->with('status', "{$data['type']} allowance for grade level {$data['grade_level']} updated.");
    }

    public function removeAllowance(Allowance $allowance)
    {
        $allowance->delete();

        return redirect()->route('allowances')
            ->with('status', "{$allowance->type} allowance for grade level {$allowance->grade_level} removed.");
    }

    public function loansAdvances()
    {
        return $this->page('finance-account/loans-advances', 'Loans & Advances', 'loans-advances');
    }

    public function arrearsVariations()
    {
        return $this->page('finance-account/arrears-variations', 'Arrears & Variations', 'arrears-variations');
    }

    public function remittances()
    {
        return $this->page('finance-account/remittances', 'Remittances', 'remittances');
    }

    public function deductions()
    {
        $uri_segment = explode('/', $this->uri);

        return view('finance-account/deductions', [
            'page_title' => self::$page_title . ' - Staff Deductions',
            'active_page' => 'deductions',
            'uri_segments' => $uri_segment,
            'app_version' => config('app.app_version')
        ]);
    }

    /** Where each officer's pay goes: the form to record it, and what is recorded. */
    public function staffAccounts(Request $request)
    {
        return view('finance-account/staff-accounts', [
            'page_title' => self::$page_title . ' - Staff Accounts',
            'active_page' => 'staff-accounts',
            'uri_segments' => explode('/', $this->uri),
            'app_version' => config('app.app_version'),
            'search' => $request->query('q'),
            // The banks the Administrator has set up in Settings.
            'banks' => Bank::orderBy('name')->get(),
            'filterBank' => filled($request->query('bank')) ? Bank::find($request->query('bank')) : null,
            // Staff asking to be paid through another bank, waiting on the
            // head of Finance & Account or the Administrator.
            'pendingChanges' => BankAccountChange::pending()
                ->with(['staff', 'fromBank', 'toBank', 'requester.staff'])
                ->oldest()->get(),
            'accounts' => StaffBankAccount::with(['staff', 'bank'])
                // The accounts held with one bank: how they are found to be moved.
                ->when(filled($request->query('bank')), fn ($q) => $q->where('bank_id', $request->query('bank')))
                ->when(filled($request->query('q')), function ($query) use ($request) {
                    $like = '%' . trim($request->query('q')) . '%';

                    $query->where(fn ($q) => $q->whereHas('bank', fn ($b) => $b->where('name', 'like', $like))
                        ->orWhere('account_number', 'like', $like)
                        ->orWhereHas('staff', fn ($s) => $s->where('surname', 'like', $like)
                            ->orWhere('firstname', 'like', $like)
                            ->orWhere('file_number', 'like', $like)
                            ->orWhere('computer_number', 'like', $like)));
                })
                ->latest('updated_at')
                ->paginate(15)
                ->withQueryString(),
            'staffOptions' => BasicInformation::query()
                ->inActiveService()
                ->orderBy('surname')
                ->get()
                ->mapWithKeys(fn ($s) => [
                    $s->ulid => trim("{$s->surname}, {$s->firstname} {$s->othernames}")
                        . " ({$s->staff_number})",
                ]),
        ]);
    }

    public function storeStaffAccount(Request $request)
    {
        $data = $request->validate([
            'basic_information_ulid' => ['required', 'exists:basic_informations,ulid'],
            // The sort code comes with the bank, so it is not asked for.
            'bank_id' => ['required', Rule::exists('banks', 'id')],
            'account_number' => ['required', 'digits:10'],
        ], [
            'basic_information_ulid.required' => 'Pick a staff.',
            'bank_id.required' => 'Choose the bank.',
            'bank_id.exists' => 'Choose one of the banks in the list.',
            'account_number.required' => 'Give the account number.',
            'account_number.digits' => 'An account number is 10 digits.',
        ]);

        // One account per officer: the Administrator and the head of Finance
        // & Account are the authority here, so recording it again corrects
        // it, with no approval to wait for.
        $account = StaffBankAccount::updateOrCreate(
            ['basic_information_ulid' => $data['basic_information_ulid']],
            collect($data)->except('basic_information_ulid')->all(),
        );

        if (! $account->wasRecentlyCreated) {
            $this->tellTheOfficer($account, 'Your bank account was updated');
        }

        return redirect()->route('staff-accounts')->with('status',
            $account->wasRecentlyCreated ? 'Account recorded.' : 'Account updated.');
    }

    /** Let the officer know what their pay is now going through. */
    private function tellTheOfficer(StaffBankAccount $account, string $title): void
    {
        $officer = User::where('basic_information_ulid', $account->basic_information_ulid)->first();

        if ($officer === null) {
            return;
        }

        $account->load('bank');

        Notification::send([$officer], $title,
            "Your pay now goes through {$account->bank?->name}, account {$account->account_number}.",
            route('my-bank-account'));
    }

    /**
     * Move an officer's pay to another bank. An account number belongs to its
     * bank, so the new one is given with it rather than carried over.
     *
     * Done at once: this is the Administrator's and the head of Finance &
     * Account's own desk. Other staff ask through My Bank Account, and that
     * is what is approved.
     */
    public function transferStaffAccount(Request $request, StaffBankAccount $account)
    {
        $data = $request->validate([
            'bank_id' => ['required', Rule::exists('banks', 'id'), Rule::notIn([$account->bank_id])],
            'account_number' => ['required', 'digits:10'],
        ], [
            'bank_id.required' => 'Choose the bank to move to.',
            'bank_id.exists' => 'Choose one of the banks in the list.',
            'bank_id.not_in' => 'They are already with that bank.',
            'account_number.required' => 'Give the account number at the new bank.',
            'account_number.digits' => 'An account number is 10 digits.',
        ]);

        $account->update($data);
        $account->load('staff');

        $this->tellTheOfficer($account, 'Your bank account was changed');

        $name = trim("{$account->staff?->surname} {$account->staff?->firstname}");

        return redirect()->route('staff-accounts', array_filter(['bank' => $request->input('filter_bank')]))
            ->with('status', "{$name} moved to {$account->bank->name}.");
    }

    /**
     * Approve or reject a staff member's request for another bank. Approving
     * writes it onto their account — or records their first one.
     */
    public function reviewStaffAccountChange(Request $request, BankAccountChange $change)
    {
        abort_unless($change->mayBeDecidedBy(auth()->user()), 403,
            'A bank request is decided by the Administrator or the head of Finance & Account, and not by the one who made it.');

        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected'])]]);

        if ($change->status !== 'pending') {
            return redirect()->route('staff-accounts')->withErrors(['decision' => 'That request has already been decided.']);
        }

        $change->load(['staff', 'toBank']);

        $account = DB::transaction(function () use ($change, $data) {
            $account = null;

            if ($data['decision'] === 'approved') {
                $account = StaffBankAccount::updateOrCreate(
                    ['basic_information_ulid' => $change->basic_information_ulid],
                    ['bank_id' => $change->to_bank_id, 'account_number' => $change->new_account_number],
                );
            }

            $change->update([
                'status' => $data['decision'],
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
            ]);

            return $account;
        });

        $name = trim("{$change->staff?->surname} {$change->staff?->firstname}");
        $applicant = User::find($change->requested_by);

        if ($applicant !== null) {
            Notification::send(
                [$applicant],
                "Your bank request was {$data['decision']}",
                $data['decision'] === 'approved'
                    ? "You are now paid through {$change->toBank->name}, account {$change->new_account_number}."
                    : "Your request to be paid through {$change->toBank->name} was not approved; nothing was changed.",
                route('my-bank-account'),
            );
        }

        return redirect()->route('staff-accounts')->with('status',
            "Request from {$name} " . ($data['decision'] === 'approved' ? 'approved and recorded.' : 'rejected.'));
    }

    public function payroll()
    {
        $uri_segment = explode('/', $this->uri);

        return view('finance-account/payroll', [
            'page_title' => self::$page_title . ' - Pay Roll',
            'active_page' => 'payroll',
            'uri_segments' => $uri_segment,
            'app_version' => config('app.app_version')
        ]);
    }

    public function payslip()
    {
        $uri_segment = explode('/', $this->uri);

        return view('finance-account/payslip', [
            'page_title' => self::$page_title . ' - Pay Slip',
            'active_page' => 'payslip',
            'uri_segments' => $uri_segment,
            'app_version' => config('app.app_version')
        ]);
    }
}
