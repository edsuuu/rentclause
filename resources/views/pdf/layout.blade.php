<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>@yield('title')</title>
    <style>
        @page { margin: 22mm 20mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; line-height: 1.5; color: #1c1a14; }
        h1 { font-size: 16pt; margin: 0 0 6mm; }
        h2 { font-size: 13pt; margin: 6mm 0 3mm; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 2mm 0; border-bottom: 0.3mm solid #d9cba8; text-align: left; vertical-align: top; }
        .right { text-align: right; white-space: nowrap; }
        th { font-weight: normal; }
        thead th, tfoot th, tfoot td { font-weight: bold; }
        caption { text-align: left; font-weight: bold; padding: 4mm 0 2mm; }
        .notice, .simulated { border: 0.4mm dashed #7a5f1e; padding: 3mm; }
        .clauses { list-style: none; margin: 0; padding: 0; }
        .clauses li { margin-bottom: 3mm; }
        .hash { font-family: 'DejaVu Sans Mono', monospace; font-size: 8pt; }
        .trail { page-break-inside: avoid; margin-bottom: 4mm; font-size: 9pt; }
    </style>
</head>
<body>
    @yield('content')
</body>
</html>
