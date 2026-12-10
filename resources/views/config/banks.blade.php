<x-dashboard :pageTitle="$page_title" :segments="$uri_segments">
    <x-slot name="slot">
        <x-registry.page title="Banks">
            <x-registry.card title="Banks"
                             description="The banks officers' pay may go into, with their sort codes. Staff Accounts offers exactly these."
                             :count="$banks->count()">
                <form method="POST" action="{{ route('banks.store') }}"
                      class="flex flex-col gap-3 border-b border-base-200 pb-4 lg:flex-row lg:items-end">
                    @csrf
                    <x-registry.field name="name" label="Bank Name" required placeholder="e.g. First Bank of Nigeria" />
                    <x-registry.field name="sort_code" label="Sort Code" required placeholder="3 to 9 digits" />
                    <button type="submit" class="btn btn-sm btn-cta px-4 shadow-md">Add Bank</button>
                </form>

                @error('bank')
                    <p class="mt-3 mb-0 text-xs text-error">
                        {{ $message }} Move those staff to another bank under Staff Accounts, then remove it.
                    </p>
                @enderror

                @forelse ($banks as $bank)
                    <div class="mt-3 rounded-md border border-base-300 p-3">
                        <form method="POST" action="{{ route('banks.update', $bank->id) }}"
                              class="flex flex-col gap-3 lg:flex-row lg:items-end">
                            @csrf
                            {{-- Not the add form's field names, so an error on
                                 one does not show against every row. --}}
                            <div class="w-full">
                                <label class="font-sans text-sm font-medium text-base-content">Bank Name</label>
                                <input name="name" type="text" value="{{ $bank->name }}" required
                                       class="mt-1 w-full rounded-md border border-base-300 bg-white px-3 py-2 text-xs text-base-content/80 focus:border-primary focus:outline-none" />
                            </div>
                            <div class="w-full">
                                <label class="font-sans text-sm font-medium text-base-content">Sort Code</label>
                                <input name="sort_code" type="text" value="{{ $bank->sort_code }}" required
                                       class="mt-1 w-full rounded-md border border-base-300 bg-white px-3 py-2 text-xs text-base-content/80 focus:border-primary focus:outline-none" />
                            </div>
                            <button type="submit" class="btn btn-sm btn-cta-outline px-4">Save</button>
                        </form>
                        <form method="POST" action="{{ route('banks.remove', $bank->id) }}" class="mt-2 flex items-center justify-between">
                            @csrf
                            <span class="text-xs text-base-content/50">
                                {{ $bank->accounts_count }} staff account{{ $bank->accounts_count == 1 ? '' : 's' }}
                            </span>
                            @if ($bank->accounts_count === 0)
                                <button type="submit" class="text-xs text-error hover:underline">Remove</button>
                            @else
                                {{-- It cannot be removed while officers are paid
                                     through it: they are moved first. --}}
                                <a href="{{ route('staff-accounts', ['bank' => $bank->id]) }}"
                                   class="text-xs text-[#2E7D32] hover:underline">
                                    Move these staff to another bank
                                </a>
                            @endif
                        </form>
                    </div>
                @empty
                    <x-registry.empty-state title="No banks added yet"
                                            description="Add the banks officers are paid through. They will be offered on Staff Accounts." />
                @endforelse
            </x-registry.card>
        </x-registry.page>

        <x-footer appVersion="{{ $app_version }}"/>
    </x-slot>
</x-dashboard>
