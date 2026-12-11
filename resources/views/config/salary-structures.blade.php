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

                    <div>
                        <span class="font-sans text-sm font-medium text-base-content">Annual Basic Salary (₦)<span class="text-error">*</span></span>
                        @error('amounts')
                            <p class="mt-1 mb-0 text-xs text-error">{{ $message }}</p>
                        @enderror
                        @error('amounts.*.*')
                            <p class="mt-1 mb-0 text-xs text-error">{{ $message }}</p>
                        @enderror

                        {{-- Three quarters of the window tall, so it grows with the screen.
                             The table scrolls inside this box both ways, so the header row
                             can hold at the top of it (and the grade levels at the left)
                             while the rows move under them. --}}
                        {{-- `isolate` keeps the table's own stacking (the corner cell sits
                             above its headers) inside this box, so none of it can climb
                             above the page's sticky navigation bar. --}}
                        <div class="isolate mt-2 max-h-[75vh] overflow-auto rounded-md border border-base-300">
                            <table class="w-full border-collapse text-xs">
                                <thead>
                                    <tr class="text-white">
                                        {{-- The corner holds in both directions, so it sits above the rest. --}}
                                        <th class="sticky left-0 top-0 z-20 bg-[#1B5E20] px-2 py-2 text-left font-semibold">Grade Level</th>
                                        @foreach ($steps as $step)
                                            <th class="sticky top-0 z-10 bg-[#1B5E20] px-2 py-2 text-center font-semibold">Step {{ $step }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($gradeLevels as $grade)
                                        <tr class="border-t border-base-200 {{ $loop->even ? 'bg-base-200/40' : 'bg-white' }}">
                                            <th class="sticky left-0 z-10 whitespace-nowrap px-2 py-1 text-left font-semibold text-base-content {{ $loop->even ? 'bg-base-200' : 'bg-white' }}">
                                                GL {{ str_pad($grade, 2, '0', STR_PAD_LEFT) }}
                                            </th>
                                            @foreach ($steps as $step)
                                                <td class="px-1 py-1">
                                                    <input type="number" step="0.01" min="0"
                                                           name="amounts[{{ $grade }}][{{ $step }}]"
                                                           value="{{ old("amounts.$grade.$step") }}"
                                                           aria-label="GL {{ $grade }} step {{ $step }}"
                                                           class="w-28 rounded border border-base-300 bg-white px-2 py-1 text-right text-xs focus:border-primary focus:outline-none" />
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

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
                                @unless ($structure->is_current)
                                    <form method="POST" action="{{ route('salary-structures.remove', $structure->id) }}"
                                          onsubmit="return confirm('Remove {{ $structure->name }}?')">
                                        @csrf
                                        <button type="submit" class="text-xs text-error hover:underline">Remove</button>
                                    </form>
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                </x-registry.table>
            </x-registry.card>
        </x-registry.page>

        <x-footer appVersion="{{ $app_version }}"/>
    </x-slot>
</x-dashboard>
