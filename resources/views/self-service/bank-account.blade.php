<x-dashboard :pageTitle="$page_title" :segments="$uri_segments">
    <x-slot name="slot">
        <x-registry.page title="My Bank Account" crumb="My Records">
            <x-registry.card title="Where Your Pay Goes"
                             description="The bank account Finance & Account has on record for you.">
                @if ($account)
                    {{-- Each item on a card of its own, tinted a light shade of
                         the primary colour. --}}
                    <div class="grid grid-cols-1 gap-4 py-3 sm:grid-cols-3">
                        @foreach (['Bank' => $account->bank?->name, 'Sort Code' => $account->bank?->sort_code, 'Account Number' => $account->account_number] as $label => $value)
                            <div class="rounded-lg border border-primary/20 bg-primary/10 px-4 py-3">
                                <p class="m-0 text-xs font-semibold uppercase tracking-wide text-primary">{{ $label }}</p>
                                <p class="m-0 mt-1 text-base font-semibold text-base-content">{{ $value ?: '—' }}</p>
                            </div>
                        @endforeach
                    </div>
                @else
                    <x-registry.empty-state title="No bank account on record yet"
                                            description="Ask below to be paid through a bank. Finance & Account records it once it is approved." />
                @endif
            </x-registry.card>

            <x-registry.card title="{{ $account ? 'Ask to Change Bank' : 'Ask to Be Paid Through a Bank' }}"
                             description="Your request goes to the head of Finance & Account. Nothing changes on your record until it is approved.">
                @if ($banks->isEmpty())
                    <x-registry.empty-state title="No banks are available yet"
                                            description="Finance & Account has not set up the list of banks. Try again later." />
                @elseif ($requests->contains('status', 'pending'))
                    <p class="m-0 py-4 text-center text-sm text-base-content/60">
                        You already have a request waiting for a decision. You can ask again once it has been decided.
                    </p>
                @else
                    <form method="POST" action="{{ route('my-bank-account.store') }}" class="flex w-full flex-col gap-4 py-3">
                        @csrf
                        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
                            <x-registry.field name="bank_id" label="Bank" required
                                              :options="$banks->where('id', '!=', $account?->bank_id)->pluck('name', 'id')->all()" />
                            <div class="w-full">
                                <label for="sort_code_display" class="font-sans text-sm font-medium text-base-content">Sort Code</label>
                                <input id="sort_code_display" type="text" readonly tabindex="-1"
                                       placeholder="Fills in with the bank"
                                       class="mt-1 w-full cursor-not-allowed rounded-md border border-base-300 bg-base-200 px-3 py-2 text-xs text-base-content/70" />
                            </div>
                            <x-registry.field name="account_number" label="Your Account Number" required placeholder="10 digits" />
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" class="btn btn-sm btn-cta px-4 shadow-md">Submit Request</button>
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

            <x-registry.card title="Your Requests" :count="$requests->count()" description="Newest first">
                <x-registry.table :headings="['From', 'To', 'Status', 'Decided']"
                                  empty="You have not asked to change your bank yet.">
                    @foreach ($requests as $request)
                        <tr class="hover:bg-base-200/60">
                            <td class="px-3 py-2 text-base-content/60">
                                {{ $request->fromBank ? $request->fromBank->name . ' (' . $request->old_account_number . ')' : '—' }}
                            </td>
                            <td class="px-3 py-2">{{ $request->toBank?->name }} ({{ $request->new_account_number }})</td>
                            <td class="px-3 py-2">
                                @php $tone = ['approved' => 'bg-[#2E7D32]/15 text-[#1B5E20]', 'rejected' => 'bg-error/15 text-error', 'pending' => 'bg-base-300 text-base-content/70'][$request->status] ?? 'bg-base-300'; @endphp
                                <span class="rounded-full px-2 py-0.5 text-xs capitalize {{ $tone }}">{{ $request->status }}</span>
                            </td>
                            <td class="px-3 py-2 text-base-content/60">{{ $request->reviewed_at?->format('d M Y') ?: '—' }}</td>
                        </tr>
                    @endforeach
                </x-registry.table>
            </x-registry.card>
        </x-registry.page>

        <x-footer appVersion="{{ $app_version }}"/>
    </x-slot>
</x-dashboard>
