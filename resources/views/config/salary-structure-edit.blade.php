<x-dashboard :pageTitle="$page_title" :segments="$uri_segments">
    <x-slot name="slot">
        <x-registry.page :title="'Edit ' . $structure->name" crumb="Salary Structure Setup">
            <x-registry.card title="Edit Salary Structure"
                             description="Change its details or any amount. A cell left blank is removed from the scale.">
                @if ($structure->is_current)
                    <p class="mb-3 mt-0 rounded-md bg-base-200 px-3 py-2 text-xs text-base-content/70">
                        This is the current salary structure, so what you change here is what the Salary Structure page shows straight away.
                    </p>
                @endif

                <form method="POST" action="{{ route('salary-structures.update', $structure->id) }}" class="flex w-full flex-col gap-4 py-3">
                    @csrf

                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                        <x-registry.field name="name" label="Name" required :value="$structure->name" />
                        <x-registry.field name="effective_from" label="Effective From" type="date" required
                                          :value="$structure->effective_from->toDateString()" />
                    </div>
                    <x-registry.field name="description" label="Description" rows="2" :value="$structure->description"
                                      placeholder="What this scale is, or what changed from the last (optional)" />

                    @include('config.partials.salary-grid', ['gradeLevels' => $gradeLevels, 'steps' => $steps, 'saved' => $saved])

                    <div class="flex flex-wrap items-center justify-end gap-2">
                        <a href="{{ route('salary-structures') }}" class="btn btn-sm btn-cta-outline px-4">Cancel</a>
                        <button type="submit" class="btn btn-sm btn-cta px-4 shadow-md">Save Changes</button>
                    </div>
                </form>
            </x-registry.card>
        </x-registry.page>

        <x-footer appVersion="{{ $app_version }}"/>
    </x-slot>
</x-dashboard>
