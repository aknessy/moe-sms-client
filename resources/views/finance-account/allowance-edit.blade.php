<x-dashboard :pageTitle="$page_title" :segments="$uri_segments">
    <x-slot name="slot">
        <x-registry.page :title="'Edit ' . $allowance->type . ' Allowance'" crumb="Allowances">
            <x-registry.card title="Edit Allowance" description="Change the type, the grade level or the amount.">
                <form method="POST" action="{{ route('allowances.update', $allowance->id) }}" class="flex w-full flex-col gap-4 py-3">
                    @csrf
                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
                        <x-registry.field name="type" label="Allowance Type" required :value="$allowance->type" />
                        <x-registry.field name="grade_level" label="Grade Level" required :value="$allowance->grade_level"
                                          :options="collect($gradeLevels)->mapWithKeys(fn ($g) => [$g => 'GL ' . str_pad($g, 2, '0', STR_PAD_LEFT)])->all()" />
                        <x-registry.field name="amount" label="Amount a Year (₦)" type="number" step="0.01" min="0" required
                                          :value="$allowance->amount" />
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-2">
                        <a href="{{ route('allowances') }}" class="btn btn-sm btn-cta-outline px-4">Cancel</a>
                        <button type="submit" class="btn btn-sm btn-cta px-4 shadow-md">Save Changes</button>
                    </div>
                </form>
            </x-registry.card>
        </x-registry.page>

        <x-footer appVersion="{{ $app_version }}"/>
    </x-slot>
</x-dashboard>
