<x-dashboard :pageTitle="$page_title" :segments="$uri_segments">
    <x-slot name="slot">
        <x-registry.page title="Salary Structure Setup" crumb="Administration">
            @error('structure')
                <p class="mb-3 mt-0 rounded-md bg-error/10 px-3 py-2 text-xs text-error">{{ $message }}</p>
            @enderror

            <x-registry.card title="Add a Salary Structure"
                             description="A pay scale: the annual basic salary at each grade level and step. Leave a cell blank where there is no such step. The first one added becomes the current structure; later ones are switched to from the Salary Structure page.">
                <form method="POST" action="{{ route('salary-structures.store') }}" class="flex w-full flex-col gap-4 py-3">
                    @csrf

                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                        <x-registry.field name="name" label="Name" required placeholder="e.g. CONPSS 2026" />
                        <x-registry.field name="effective_from" label="Effective From" type="date" required />
                    </div>
                    <x-registry.field name="description" label="Description" rows="2"
                                      placeholder="What this scale is, or what changed from the last (optional)" />

                    @include('config.partials.salary-grid', ['gradeLevels' => $gradeLevels, 'steps' => $steps])

                    <div class="flex justify-end">
                        <button type="submit" class="btn btn-sm btn-cta px-4 shadow-md">Add Salary Structure</button>
                    </div>
                </form>
            </x-registry.card>

            <x-registry.card title="Salary Structures" :count="$structures->count()" description="Newest first. The current one is what the Salary Structure page shows.">
                <x-registry.table :headings="['Name', 'Effective From', 'Scales', 'Status', 'Action']"
                                  empty="No salary structures have been added yet.">
                    @foreach ($structures as $structure)
                        <tr class="hover:bg-base-200/60">
                            <td class="px-3 py-2 font-medium text-base-content">
                                {{ $structure->name }}
                                @if (filled($structure->description))
                                    <span class="block text-xs font-normal text-base-content/50">{{ \Illuminate\Support\Str::limit($structure->description, 90) }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-2">{{ $structure->effective_from->format('d M Y') }}</td>
                            <td class="px-3 py-2">{{ $structure->scales_count }}</td>
                            <td class="px-3 py-2">
                                @if ($structure->is_current)
                                    <span class="rounded-full bg-[#2E7D32]/10 px-2 py-1 text-xs text-[#1B5E20]">Current</span>
                                @else
                                    <span class="text-xs text-base-content/50">—</span>
                                @endif
                            </td>
                            <td class="px-3 py-2">
                                <div class="flex items-center gap-3">
                                    <a href="{{ route('salary-structures.show', $structure->id) }}"
                                       class="text-xs text-[#2E7D32] hover:underline">View Scales</a>
                                    <a href="{{ route('salary-structures.edit', $structure->id) }}"
                                       class="text-xs text-[#2E7D32] hover:underline">Edit</a>
                                    @unless ($structure->is_current)
                                        <form method="POST" action="{{ route('salary-structures.remove', $structure->id) }}"
                                              onsubmit="return confirm('Remove {{ $structure->name }}?')">
                                            @csrf
                                            <button type="submit" class="text-xs text-error hover:underline">Remove</button>
                                        </form>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </x-registry.table>
            </x-registry.card>
        </x-registry.page>

        <x-footer appVersion="{{ $app_version }}"/>
    </x-slot>
</x-dashboard>
