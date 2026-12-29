<x-dashboard :pageTitle="$page_title" :segments="$uri_segments">
    <x-slot name="slot">
        <x-registry.page title="Allowances" crumb="Finance/Account">
            @if ($mayManage)
                <x-registry.card title="Add an Allowance"
                                 description="What a kind of allowance is worth a year at one grade level. Each type can have one amount per grade level; to change it, edit the one on record.">
                    <form method="POST" action="{{ route('allowances.store') }}" class="flex w-full flex-col gap-4 py-3">
                        @csrf
                        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
                            <x-registry.field name="type" label="Allowance Type" required
                                              placeholder="e.g. Housing, Transport, Hazard" />
                            <x-registry.field name="grade_level" label="Grade Level" required
                                              :options="collect($gradeLevels)->mapWithKeys(fn ($g) => [$g => 'GL ' . str_pad($g, 2, '0', STR_PAD_LEFT)])->all()" />
                            <x-registry.field name="amount" label="Amount a Year (₦)" type="number" step="0.01" min="0" required
                                              placeholder="0.00" />
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" class="btn btn-sm btn-cta px-4 shadow-md">Add Allowance</button>
                        </div>
                    </form>
                </x-registry.card>
            @endif

            <x-registry.card title="Allowances" :count="$allowances->count()"
                             description="By type, then grade level. Amounts are naira a year.">
                <x-registry.table :headings="$mayManage ? ['Allowance Type', 'Grade Level', 'Amount a Year', 'Action'] : ['Allowance Type', 'Grade Level', 'Amount a Year']"
                                  empty="No allowances have been added yet.">
                    @foreach ($allowances as $allowance)
                        <tr class="hover:bg-base-200/60">
                            <td class="px-3 py-2 font-medium text-base-content">{{ $allowance->type }}</td>
                            <td class="px-3 py-2">GL {{ str_pad($allowance->grade_level, 2, '0', STR_PAD_LEFT) }}</td>
                            <td class="px-3 py-2 tabular-nums">₦{{ number_format((float) $allowance->amount, 2) }}</td>
                            @if ($mayManage)
                                <td class="px-3 py-2">
                                    <div class="flex items-center gap-3">
                                        <a href="{{ route('allowances.edit', $allowance->id) }}"
                                           class="text-xs text-[#2E7D32] hover:underline">Edit</a>
                                        <form method="POST" action="{{ route('allowances.remove', $allowance->id) }}"
                                              onsubmit="return confirm('Remove the {{ $allowance->type }} allowance for GL {{ $allowance->grade_level }}?')">
                                            @csrf
                                            <button type="submit" class="text-xs text-error hover:underline">Remove</button>
                                        </form>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </x-registry.table>
            </x-registry.card>
        </x-registry.page>

        <x-footer appVersion="{{ $app_version }}"/>
    </x-slot>
</x-dashboard>
