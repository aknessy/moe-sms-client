{{-- The grade level by step grid of a salary structure, for adding one and for
     editing one. saved is the amounts already on record, [grade][step] => amount. --}}
@php($saved = $saved ?? [])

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
                                                           value="{{ old("amounts.$grade.$step", $saved[$grade][$step] ?? '') }}"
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
