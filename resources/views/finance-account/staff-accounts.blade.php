<x-dashboard :pageTitle="$page_title" :segments="$uri_segments">
    <x-slot name="slot">
        <x-registry.page title="Staff Accounts">
            {{-- Staff ask for another bank from My Bank Account. They are
                 decided here, by the head of Finance & Account or the
                 Administrator; the two of them change banks directly. --}}
            @if ($pendingChanges->isNotEmpty())
                <x-registry.card title="Requests from Staff"
                                 description="Officers asking to be paid through another bank. Nothing changes on their account until it is approved."
                                 surfaceClass="bg-[#FFB300] border-[#FFB300]"
                                 headerClass="bg-[#E69500]" :headerDark="true" :count="$pendingChanges->count()">
                    @foreach ($pendingChanges as $change)
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-md border border-black/10 bg-white/70 p-3">
                            <div class="text-sm">
                                <p class="m-0 font-medium text-base-content">
                                    {{ trim($change->staff?->surname . ', ' . trim($change->staff?->firstname . ' ' . $change->staff?->othernames)) }}
                                    <span class="text-base-content/50">({{ $change->staff?->staff_number }})</span>
                                </p>
                                <p class="m-0 text-xs text-base-content/70">
                                    @if ($change->fromBank)
                                        {{ $change->fromBank->name }} ({{ $change->old_account_number }}) &rarr;
                                    @else
                                        No account on record &rarr;
                                    @endif
                                    {{ $change->toBank?->name }} ({{ $change->new_account_number }})
                                </p>
                                <p class="m-0 text-xs text-base-content/50">
                                    Asked for on {{ $change->created_at->format('d M Y') }}
                                </p>
                            </div>

                            @if ($change->mayBeDecidedBy(auth()->user()))
                                <form method="POST" action="{{ route('staff-accounts.review', $change->id) }}" class="flex items-center gap-2">
                                    @csrf
                                    {{-- The sidebar's green, so they stand out on the amber. --}}
                                    <button type="submit" name="decision" value="approved"
                                            class="btn btn-sm px-4 shadow-md border-[#1B5E20] bg-[#1B5E20] text-white hover:border-[#2E7D32] hover:bg-[#2E7D32]">Approve</button>
                                    <button type="submit" name="decision" value="rejected"
                                            class="btn btn-sm px-4 border-[#1B5E20] bg-white/60 text-[#1B5E20] hover:bg-white">Reject</button>
                                </form>
                            @else
                                <span class="text-xs text-base-content/50">Waiting for someone else to decide.</span>
                            @endif
                        </div>
                    @endforeach
                </x-registry.card>
            @endif

            <x-registry.card title="Record a Staff Account"
                             description="The bank an officer's pay goes into. Recording one for an officer who already has an account updates it at once; staff ask for a change themselves from My Bank Account.">
                @if ($banks->isEmpty())
                    <x-registry.empty-state title="No banks have been set up yet"
                                            description="The Administrator or the head of Finance & Account adds the banks, with their sort codes, under Administration > Banks. They appear here once added." />
                @else
                    <form method="POST" action="{{ route('staff-accounts.store') }}" class="flex w-full flex-col gap-4 py-3">
                        @csrf
                        <x-registry.picker name="basic_information_ulid" label="Staff" :options="$staffOptions"
                                           :value="old('basic_information_ulid')" required />
                        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
                            <x-registry.field name="bank_id" label="Bank Name" required
                                              :options="$banks->pluck('name', 'id')->all()" />
                            {{-- Follows the bank chosen; it is the bank's, not typed in. --}}
                            <div class="w-full">
                                <label for="sort_code_display" class="font-sans text-sm font-medium text-base-content">Sort Code</label>
                                <input id="sort_code_display" type="text" readonly tabindex="-1"
                                       placeholder="Fills in with the bank"
                                       class="mt-1 w-full cursor-not-allowed rounded-md border border-base-300 bg-base-200 px-3 py-2 text-xs text-base-content/70" />
                            </div>
                            <x-registry.field name="account_number" label="Account Number" required placeholder="10 digits" />
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" class="btn btn-sm btn-cta px-4 shadow-md">Save Account</button>
                        </div>
                    </form>

                    <script>
                        (function () {
                            const sortCodes = @json($banks->pluck('sort_code', 'id'));
                            const bank = document.getElementById('bank_id');
                            const display = document.getElementById('sort_code_display');
                            const show = () => { display.value = sortCodes[bank.value] ?? ''; };

                            bank.addEventListener('change', show);
                            show();
                        })();
                    </script>
                @endif
            </x-registry.card>

            <x-registry.card title="Recorded Accounts" description="Most recently saved first" :count="$accounts->total()">
                <x-registry.search :action="route('staff-accounts')" :value="$search" :total="$accounts->total()"
                                   placeholder="Search by name, file or computer number, bank or account number">
                    @if ($filterBank)
                        <input type="hidden" name="bank" value="{{ $filterBank->id }}" />
                    @endif
                </x-registry.search>

                @if ($filterBank)
                    <p class="mb-3 mt-0 flex flex-wrap items-center gap-2 rounded-md bg-primary/5 px-3 py-2 text-xs text-base-content/70">
                        Showing the accounts held with <strong>{{ $filterBank->name }}</strong>. Use Change Bank to move an officer to another.
                        <a href="{{ route('staff-accounts') }}" class="text-[#2E7D32] hover:underline">Show all</a>
                    </p>
                @endif

                <x-registry.table :headings="['S/N', 'File / Computer No.', 'Staff Name', 'Bank Name', 'Sort Code', 'Account Number', 'Action']"
                                  empty="No staff accounts recorded yet.">
                    @foreach ($accounts as $index => $account)
                        <tr class="hover:bg-base-200/60">
                            <td class="px-3 py-2 text-base-content/60">{{ $accounts->firstItem() + $index }}</td>
                            <td class="px-3 py-2">{{ $account->staff?->staff_number }}</td>
                            <td class="px-3 py-2 font-medium text-base-content">
                                {{ trim($account->staff?->surname . ', ' . trim($account->staff?->firstname . ' ' . $account->staff?->othernames)) }}
                            </td>
                            <td class="px-3 py-2">{{ $account->bank?->name }}</td>
                            <td class="px-3 py-2">{{ $account->bank?->sort_code }}</td>
                            <td class="px-3 py-2">{{ $account->account_number }}</td>
                            <td class="px-3 py-2">
                                {{-- Opens the one Change Bank modal below, filled in
                                     for this officer. The form is not in the table. --}}
                                @if ($banks->count() > 1)
                                    <button type="button" data-change-bank
                                            data-action="{{ route('staff-accounts.transfer', $account->id) }}"
                                            data-account="{{ $account->id }}"
                                            data-bank="{{ $account->bank_id }}"
                                            data-name="{{ trim($account->staff?->surname . ', ' . trim($account->staff?->firstname . ' ' . $account->staff?->othernames)) }}"
                                            data-current="{{ $account->bank?->name }} ({{ $account->account_number }})"
                                            class="rounded-md border border-base-300 px-2 py-1 text-xs text-base-content/70 hover:border-primary hover:text-primary">
                                        Change Bank
                                    </button>
                                @else
                                    <span class="text-base-content/40">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-registry.table>

                <x-registry.paginator :items="$accounts" />
            </x-registry.card>

            {{-- Change Bank. One modal for the whole table, filled in for
                 whichever officer's button opened it. --}}
            @if ($banks->count() > 1)
                <dialog id="change-bank-modal"
                        class="m-auto w-full max-w-md rounded-lg border border-base-300 bg-white p-0 shadow-xl backdrop:bg-black/40">
                    <form method="POST" action="#" id="change-bank-form" class="flex flex-col gap-3 p-5">
                        @csrf
                        <input type="hidden" name="transfer_for" id="change-bank-for" value="{{ old('transfer_for') }}" />
                        @if ($filterBank)
                            <input type="hidden" name="filter_bank" value="{{ $filterBank->id }}" />
                        @endif

                        <div>
                            <h3 class="m-0 font-alkalami text-base font-semibold text-base-content/80">Change Bank</h3>
                            <p class="m-0 text-sm font-medium text-base-content" id="change-bank-name"></p>
                            <p class="m-0 text-xs text-base-content/50">Now: <span id="change-bank-current"></span></p>
                        </div>

                        <div class="w-full">
                            <label for="change-bank-select" class="font-sans text-sm font-medium text-base-content">Move to<span class="text-error">*</span></label>
                            <select id="change-bank-select" name="bank_id" required
                                    class="mt-1 w-full cursor-pointer rounded-md border border-base-300 bg-white px-3 py-2 text-xs text-base-content/80 focus:border-primary focus:outline-none">
                                <option value="">Select Bank</option>
                                @foreach ($banks as $bank)
                                    <option value="{{ $bank->id }}" data-sort="{{ $bank->sort_code }}" @selected((string) old('bank_id') === (string) $bank->id)>{{ $bank->name }}</option>
                                @endforeach
                            </select>
                            @if (old('transfer_for'))
                                @error('bank_id')<p class="mt-1 mb-0 text-xs text-error">{{ $message }}</p>@enderror
                            @endif
                        </div>

                        <div class="w-full">
                            <label class="font-sans text-sm font-medium text-base-content">Sort Code</label>
                            <input id="change-bank-sort" type="text" readonly tabindex="-1" placeholder="Fills in with the bank"
                                   class="mt-1 w-full cursor-not-allowed rounded-md border border-base-300 bg-base-200 px-3 py-2 text-xs text-base-content/70" />
                        </div>

                        <div class="w-full">
                            <label for="change-bank-number" class="font-sans text-sm font-medium text-base-content">New Account Number<span class="text-error">*</span></label>
                            <input id="change-bank-number" name="account_number" type="text" required inputmode="numeric"
                                   maxlength="10" placeholder="10 digits" value="{{ old('transfer_for') ? old('account_number') : '' }}"
                                   class="mt-1 w-full rounded-md border border-base-300 bg-white px-3 py-2 text-xs text-base-content/80 focus:border-primary focus:outline-none" />
                            @if (old('transfer_for'))
                                @error('account_number')<p class="mt-1 mb-0 text-xs text-error">{{ $message }}</p>@enderror
                            @endif
                        </div>

                        <div class="flex justify-end gap-2 border-t border-base-200 pt-3">
                            <button type="button" id="change-bank-cancel" class="btn btn-sm btn-cta-outline px-4">Cancel</button>
                            <button type="submit" class="btn btn-sm btn-cta px-4 shadow-md">Move</button>
                        </div>
                    </form>
                </dialog>

                <script>
                    (function () {
                        const modal = document.getElementById('change-bank-modal');
                        const form = document.getElementById('change-bank-form');
                        const select = document.getElementById('change-bank-select');
                        const sort = document.getElementById('change-bank-sort');
                        const number = document.getElementById('change-bank-number');
                        const showSort = () => { sort.value = select.selectedOptions[0]?.dataset.sort ?? ''; };

                        function open(button) {
                            form.action = button.dataset.action;
                            document.getElementById('change-bank-for').value = button.dataset.account;
                            document.getElementById('change-bank-name').textContent = button.dataset.name;
                            document.getElementById('change-bank-current').textContent = button.dataset.current;

                            // Not the bank they are already with.
                            select.querySelectorAll('option[value]').forEach(function (option) {
                                option.hidden = option.disabled = option.value !== '' && option.value === button.dataset.bank;
                            });

                            showSort();
                            modal.showModal();
                            number.focus();
                        }

                        document.querySelectorAll('[data-change-bank]').forEach(function (button) {
                            button.addEventListener('click', function () {
                                select.value = '';
                                number.value = '';
                                open(button);
                            });
                        });

                        select.addEventListener('change', showSort);
                        document.getElementById('change-bank-cancel').addEventListener('click', () => modal.close());

                        // A click on the dimmed backdrop closes it.
                        modal.addEventListener('click', function (event) {
                            if (event.target === modal) modal.close();
                        });

                        @if (old('transfer_for') && ($errors->has('bank_id') || $errors->has('account_number')))
                            // The request was refused: reopen it on the same officer, with the reason.
                            const again = document.querySelector('[data-change-bank][data-account="{{ old('transfer_for') }}"]');
                            if (again) open(again);
                        @endif
                    })();
                </script>
            @endif
        </x-registry.page>

        <x-footer appVersion="{{ $app_version }}"/>
    </x-slot>
</x-dashboard>
