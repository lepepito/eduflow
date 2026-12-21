{{-- Mise en page commune du relevé et de la facture : une feuille avec sa marge rouge. --}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>@yield('title')</title>
    @include('pdf.fonts')
    <style>
        @page { margin: 18mm 18mm 20mm 30mm; }
        .red { position: fixed; top: -18mm; bottom: -20mm; left: -8mm; width: 0; border-left: 1pt solid #e0405a; }
        h1 { font-size: 21pt; margin: 0; line-height: 1.15; }
        h2 { font-size: 12.5pt; margin: 8mm 0 2mm; }
        .head { width: 100%; margin-bottom: 9mm; }
        .head td { vertical-align: top; }
        .brand { font-weight: bold; font-size: 13pt; color: #2438a8; text-align: right; }
        .soft { color: #4a5287; }
        table.lines { width: 100%; border-collapse: collapse; }
        table.lines th { text-align: left; font-weight: normal; color: #4a5287; font-size: 9pt; padding: 1.5mm 0; border-bottom: 0.7pt solid #a9b2e4; }
        table.lines td { padding: 2.2mm 0; border-bottom: 0.4pt solid #d3d8f2; vertical-align: top; }
        table.lines .num { text-align: right; white-space: nowrap; }
        .hand { font-family: 'Playwrite'; color: #17734a; font-size: 12pt; line-height: 1.2; }
        .hand.low { color: #c0213f; }
        .foot { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 7.5pt; color: #4a5287; }
        .page:after { content: counter(page); }
    </style>
</head>
<body>
    <div class="red"></div>
    <div class="foot">@yield('foot') Page <span class="page"></span></div>
    @yield('content')
</body>
</html>
