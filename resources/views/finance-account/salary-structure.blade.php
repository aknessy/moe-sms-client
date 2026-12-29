<x-dashboard :pageTitle="$page_title" :segments="$uri_segments">
    <x-slot name="slot">
        <x-registry.page title="Salary Structure" crumb="Finance/Account">
            {{-- The sidebar's green, with a darker band for the header. --}}
            <x-registry.card title="Current Salary Structure"
                             description="The pay scale salaries are worked out against"
                             surfaceClass="bg-[#2E7D32] border-[#2E7D32]"
                             headerClass="bg-[#1B5E20]">
                @if ($current)
                    <div class="text-white">
                        <p class="m-0 text-2xl font-semibold">{{ $current->name }}</p>
                        <p class="m-0 mt-1 text-sm text-white/80">
                            Effective {{ $current->effective_from->format('d M Y') }}
                            @if ($current->made_current_at)
                                &middot; in force since {{ $current->made_current_at->format('d M Y') }}
                            @endif
                        </p>

                        @if (filled($current->description))
                            <p class="m-0 mt-3 max-w-3xl text-sm text-white/90">{{ $current->description }}</p>
                        @endif

                        <dl class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                            @foreach ([
                                'Grade Levels' => $summary['grade_from'] ? 'GL ' . str_pad($summary['grade_from'], 2, '0', STR_PAD_LEFT) . ' – GL ' . str_pad($summary['grade_to'], 2, '0', STR_PAD_LEFT) : '—',
                                'Steps' => $summary['steps'] ?: '—',
                                'Lowest Annual Basic' => $summary['lowest'] !== null ? '₦' . number_format((float) $summary['lowest'], 2) : '—',
                                'Highest Annual Basic' => $summary['highest'] !== null ? '₦' . number_format((float) $summary['highest'], 2) : '—',
                            ] as $label => $value)
                                <div class="rounded-md bg-[#1B5E20]/60 px-3 py-2">
                                    <dt class="text-[11px] font-semibold uppercase tracking-wide text-white/70">{{ $label }}</dt>
                                    <dd class="m-0 mt-0.5 text-sm font-semibold">{{ $value }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                @else
                    <div class="flex flex-col items-center gap-2 py-6 text-center text-white">
                        <span class="flex h-14 w-14 items-center justify-center rounded-full bg-white/15">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7" viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M14 3v4a1 1 0 0 0 1 1h4"></path>
                                <path d="M17 21h-10a2 2 0 0 1 -2 -2v-14a2 2 0 0 1 2 -2h7l5 5v11a2 2 0 0 1 -2 2z"></path>
                                <path d="M9 17h6"></path>
                                <path d="M9 13h6"></path>
                            </svg>
                        </span>
                        <p class="m-0 text-sm font-medium">No salary structure has been set up yet</p>
                        @if ($mayManage)
                            <a href="{{ route('salary-structures') }}" class="text-sm text-[#FFB300] underline">Add one in Salary Structure Setup</a>
                        @else
                            <p class="m-0 text-xs text-white/70">The Administrator or the head of Finance &amp; Account adds it.</p>
                        @endif
                    </div>
                @endif

                {{-- Switching to another is theirs to do; everyone else reads. --}}
                @if ($mayManage)
                    <div class="mt-5 border-t border-white/20 pt-4">
                        @if ($others->isNotEmpty())
                            <form method="POST" action="{{ route('salary-structure.switch') }}"
                                  class="flex flex-col gap-2 sm:flex-row sm:items-end">
                                @csrf
                                <div class="w-full sm:max-w-sm">
                                    <label for="salary_structure_id" class="font-sans text-sm font-medium text-white">Switch to another salary structure</label>
                                    <select id="salary_structure_id" name="salary_structure_id" required
                                            class="mt-1 w-full cursor-pointer rounded-md border border-white/30 bg-white px-3 py-2 text-xs text-base-content/80 focus:outline-none focus:ring-2 focus:ring-[#FFB300]">
                                        <option value="">Select Salary Structure</option>
                                        @foreach ($others as $other)
                                            <option value="{{ $other->id }}" @selected((string) old('salary_structure_id') === (string) $other->id)>
                                                {{ $other->name }} (effective {{ $other->effective_from->format('d M Y') }})
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <button type="submit"
                                        class="btn btn-sm px-4 shadow-md border-[#FFB300] bg-[#FFB300] text-[#212121] hover:border-[#E69500] hover:bg-[#E69500]">Switch</button>
                            </form>
                            @error('salary_structure_id')
                                <p class="mt-2 mb-0 text-xs text-[#FFCDD2]">{{ $message }}</p>
                            @enderror
                        @elseif ($current)
                            <p class="m-0 text-xs text-white/70">
                                There is no other salary structure to switch to.
                                <a href="{{ route('salary-structures') }}" class="text-[#FFB300] underline">Add one in Salary Structure Setup.</a>
                            </p>
                        @endif
                    </div>
                @endif
            </x-registry.card>

            {{-- The scales of the structure in force, for anyone who has this page. --}}
            @if ($current)
                <x-registry.card title="Salary Scales"
                                 description="Annual basic salary (₦) under {{ $current->name }}, by grade level and step">
                    @if (count($grid) === 0)
                        <x-registry.empty-state title="This salary structure has no scales yet"
                                                description="The Administrator or the head of Finance &amp; Account fills them in under Salary Structure Setup." />
                    @else
                        {{-- Scrolls inside its own box so the header row can hold at
                             the top and the grade levels at the left; `isolate` keeps
                             that stacking below the page's sticky navigation bar. --}}
                        <div class="isolate max-h-[75vh] overflow-auto rounded-md border border-base-300">
                            @include('config.partials.salary-scales-table', ['grid' => $grid, 'steps' => $steps, 'sticky' => true])
                        </div>
                    @endif
                </x-registry.card>
            @endif
        </x-registry.page>

        <x-footer appVersion="{{ $app_version }}"/>
    </x-slot>
</x-dashboard>
