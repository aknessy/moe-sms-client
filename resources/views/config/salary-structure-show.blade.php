<x-dashboard :pageTitle="$page_title" :segments="$uri_segments">
    <x-slot name="slot">
        <style>
            /* A4 landscape, one sheet: the dashboard's own furniture — the sidebar,
               the top bar, the controls and the app footer — stays off the paper. */
            @media print {
                @page { size: A4 landscape; margin: 12mm; }

                html, body { height: auto !important; overflow: visible !important; background: white !important; }

                div.w-64, div.h-16.bg-base-100, .no-print { display: none !important; }
                div.h-screen { height: auto !important; min-height: 0 !important; }
                div.flex-1.bg-base-200 { background: white !important; padding: 0 !important; }

                #scales-sheet { box-shadow: none !important; border: 0 !important; padding: 0 !important; }
                #scales-sheet table { font-size: 8.5px; }
                #scales-sheet th, #scales-sheet td { padding: 2px 4px !important; }
                #scales-sheet thead { display: table-header-group; }
                #scales-sheet tr, #scales-sheet .signature { break-inside: avoid; page-break-inside: avoid; }
            }
        </style>

        <div class="no-print mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="m-0 font-alkalami text-xl font-semibold text-base-content">Scales</h1>
                <p class="m-0 text-sm text-base-content/60">
                    <a href="{{ route('salary-structures') }}" class="text-[#2E7D32] hover:underline">Salary Structure Setup</a>
                    / {{ $structure->name }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('salary-structures') }}" class="btn btn-sm btn-cta-outline px-4">Back</a>
                <a href="{{ route('salary-structures.edit', $structure->id) }}" class="btn btn-sm btn-cta-outline px-4">Edit</a>
                <button type="button" onclick="window.print()" class="btn btn-sm btn-cta px-4 shadow-md">Print</button>
            </div>
        </div>

        <div id="scales-sheet" class="w-full rounded-lg border border-base-300 bg-white p-6">
            <div class="mb-4 flex flex-wrap items-start justify-between gap-4 border-b border-base-300 pb-3">
                <div>
                    <p class="m-0 text-xs font-semibold uppercase tracking-wide text-[#2E7D32]">Salary Structure</p>
                    <h2 class="m-0 font-alkalami text-2xl font-semibold text-base-content">{{ $structure->name }}</h2>
                    @if (filled($structure->description))
                        <p class="m-0 mt-1 max-w-3xl text-sm text-base-content/70">{{ $structure->description }}</p>
                    @endif
                </div>
                <dl class="m-0 text-right text-xs text-base-content/70">
                    <div><dt class="inline font-semibold">Effective from:</dt> <dd class="inline">{{ $structure->effective_from->format('d M Y') }}</dd></div>
                    <div><dt class="inline font-semibold">Status:</dt> <dd class="inline">{{ $structure->is_current ? 'Current' : 'Not in force' }}</dd></div>
                    <div><dt class="inline font-semibold">Amounts:</dt> <dd class="inline">annual basic salary, ₦</dd></div>
                </dl>
            </div>

            @if ($cells === 0)
                <x-registry.empty-state title="This salary structure has no scales yet"
                                        description="Edit it to fill in the annual basic salary for each grade level and step." />
            @else
                <div class="overflow-x-auto">
                    @include('config.partials.salary-scales-table', ['grid' => $grid, 'steps' => $steps])
                </div>
            @endif

            {{-- Signed off by the head of Finance & Account. --}}
            <div class="signature mt-12 flex flex-wrap items-end justify-between gap-8">
                <div class="min-w-[16rem]">
                    <div class="h-12 border-b border-base-content/60"></div>
                    <p class="m-0 mt-1 text-sm font-semibold text-base-content">{{ $headName ?: '………………………………………' }}</p>
                    <p class="m-0 text-xs text-base-content/70">HOD Finance &amp; Account</p>
                    <p class="m-0 text-[11px] text-base-content/50">Signature</p>
                </div>
                <div class="min-w-[10rem]">
                    <div class="h-12 border-b border-base-content/60"></div>
                    <p class="m-0 mt-1 text-[11px] text-base-content/50">Date</p>
                </div>
            </div>
        </div>

        <div class="no-print"><x-footer appVersion="{{ $app_version }}"/></div>
    </x-slot>
</x-dashboard>
