<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 24px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 7px; color: #222; }
        h1 { font-size: 14px; margin: 0 0 2px; color: #1B5E20; }
        p.meta { margin: 0 0 8px; font-size: 8px; color: #666; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #2E7D32; color: #fff; text-align: left; padding: 3px 4px; font-size: 7px; }
        td { padding: 3px 4px; border-bottom: 1px solid #ddd; }
        tr:nth-child(even) td { background: #f5f8f5; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <p class="meta">Generated {{ $generated }}</p>

    <table>
        <thead>
            <tr>@foreach ($headings as $heading)<th>{{ $heading }}</th>@endforeach</tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
