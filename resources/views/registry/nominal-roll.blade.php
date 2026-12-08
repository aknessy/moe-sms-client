<x-dashboard :pageTitle="$page_title" :segments="$uri_segments">
    <x-slot name="slot">
        <x-registry.page title="Nominall Roll">
            <x-registry.card title="Nominall Roll"
                             description="Officers in active service, senior grade levels first"
                             :count="$staff->total()">
                <x-registry.search :action="route('nominal-roll')" :value="$search" :total="$staff->total()"
                                  placeholder="Search by name, file or computer number, department or state">
                    <div class="flex items-center gap-2">
                        {{-- Everything the search matches, not just this page. --}}
                        <details class="relative">
                            <summary class="btn btn-sm px-4 shadow-md cursor-pointer list-none border-[#212121] bg-[#212121] text-white hover:border-[#000] hover:bg-[#000]">Download</summary>
                            <div class="absolute right-0 z-10 mt-1 w-40 overflow-hidden rounded-md border border-base-300 bg-white text-xs shadow-lg">
                                <a href="{{ route('nominal-roll.export', array_filter(['format' => 'xlsx', 'q' => $search])) }}"
                                   class="block px-3 py-2 text-base-content/80 hover:bg-base-200">Excel (.xlsx)</a>
                                <a href="{{ route('nominal-roll.export', array_filter(['format' => 'pdf', 'q' => $search])) }}"
                                   class="block px-3 py-2 text-base-content/80 hover:bg-base-200">PDF (.pdf)</a>
                            </div>
                        </details>
                        <button type="button" onclick="window.print()" class="btn btn-sm btn-cta-outline px-4">Print</button>
                    </div>
                </x-registry.search>

                {{-- More columns than fit, so the table scrolls sideways.
                     Rank and designation are the same thing; the roll calls it
                     rank. --}}
                <x-registry.table wide
                                  :headings="['S/N', 'File / Computer No.', 'Surname', 'First Name', 'Other Names', 'Gender',
                                              'Department', 'Rank', 'GL / Step', 'Educational/Professional Qualifications', 'Date of Birth', 'Date of Confirmation',
                                              'Phone Number', 'State of Origin', 'LGA of Origin', 'LGA of Posting',
                                              'PFA', 'RSA PIN', 'Bank & Account Number', 'Year of Retirement',
                                              'Mode of Retirement']"
                                  empty="No staff records captured yet.">
                    @foreach ($staff as $index => $person)
                        <tr class="hover:bg-base-200/60">
                            {{-- Serial continues across pages rather than restarting at 1. --}}
                            <td class="px-3 py-2 text-base-content/60">{{ $staff->firstItem() + $index }}</td>
                            <td class="px-3 py-2 font-medium text-base-content">{{ $person->staff_number }}</td>
                            <td class="px-3 py-2">{{ $person->surname }}</td>
                            <td class="px-3 py-2">{{ $person->firstname }}</td>
                            <td class="px-3 py-2">{{ $person->othernames }}</td>
                            <td class="px-3 py-2">{{ $person->gender ?: '—' }}</td>
                            <td class="px-3 py-2">{{ $person->department ?: '—' }}</td>
                            <td class="px-3 py-2">{{ $person->rank ?: '—' }}</td>
                            <td class="px-3 py-2">{{ $person->grade_step }}</td>
                            {{-- Every qualification on record, in the one cell. --}}
                            <td class="min-w-[16rem] px-3 py-2">{{ $person->qualifications_summary ?: '—' }}</td>
                            <td class="px-3 py-2">{{ $person->date_of_birth }}</td>
                            <td class="px-3 py-2">{{ $person->date_of_confirmation ?: '—' }}</td>
                            <td class="px-3 py-2">{{ $person->phone_number ?: '—' }}</td>
                            <td class="px-3 py-2">{{ $person->state?->name ?: '—' }}</td>
                            <td class="px-3 py-2">{{ $person->lga?->lga_name ?: '—' }}</td>
                            {{-- Where their postings have left them, not where
                                 they come from. --}}
                            <td class="px-3 py-2">{{ $postingContext[$person->ulid]['lga'] ?? '—' }}</td>
                            <td class="px-3 py-2">{{ $person->pfa ?: '—' }}</td>
                            <td class="px-3 py-2">{{ $person->rsa ?: '—' }}</td>
                            {{-- Blank until the Finance/Account section exists
                                 to hold it. --}}
                            <td class="px-3 py-2 text-base-content/30">—</td>
                            <td class="px-3 py-2">{{ $person->retiresOn()?->year ?: '—' }}</td>
                            <td class="px-3 py-2">{{ $person->mode_of_retirement_label ?: '—' }}</td>
                        </tr>
                    @endforeach
                </x-registry.table>

                <x-registry.paginator :items="$staff" />
            </x-registry.card>
        </x-registry.page>

        <x-footer appVersion="{{ $app_version }}"/>
    </x-slot>
</x-dashboard>
