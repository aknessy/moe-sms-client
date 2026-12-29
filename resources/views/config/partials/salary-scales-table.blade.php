{{-- A salary structure's scales, read only: grade levels down the side, steps
     across the top, only the rows and columns that carry something.
     Expects `grid` ([grade][step] => amount) and `steps`. Pass `sticky` to hold
     the header row (and the grade levels) while it scrolls inside its box. --}}
@php
    $sticky = $sticky ?? false;

    // Whole naira where there are no kobo, so a column of round figures reads cleanly.
    $money = fn ($v) => number_format((float) $v, fmod((float) $v, 1) == 0 ? 0 : 2);
@endphp

<table class="w-full border-collapse text-xs">
    <thead>
        <tr class="bg-[#1B5E20] text-white">
            <th class="{{ $sticky ? 'sticky left-0 top-0 z-20' : '' }} bg-[#1B5E20] px-2 py-2 text-left font-semibold">Grade Level</th>
            @foreach ($steps as $step)
                <th class="{{ $sticky ? 'sticky top-0 z-10' : '' }} bg-[#1B5E20] px-2 py-2 text-right font-semibold">Step {{ $step }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($grid as $grade => $row)
            <tr class="border-t border-base-200 {{ $loop->even ? 'bg-base-200/40' : 'bg-white' }}">
                <th class="{{ $sticky ? 'sticky left-0 z-10' : '' }} whitespace-nowrap px-2 py-1.5 text-left font-semibold text-base-content {{ $loop->even ? 'bg-base-200' : 'bg-white' }}">
                    GL {{ str_pad($grade, 2, '0', STR_PAD_LEFT) }}
                </th>
                @foreach ($steps as $step)
                    <td class="whitespace-nowrap px-2 py-1.5 text-right tabular-nums text-base-content/80">
                        {{ isset($row[$step]) ? $money($row[$step]) : '—' }}
                    </td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>
