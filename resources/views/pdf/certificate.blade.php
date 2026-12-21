<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Certificat {{ $data['number'] }}</title>
    @include('pdf.fonts')
    <style>
        @page { margin: 0; }

        .margin {
            position: absolute; top: 0; left: 0; width: 78mm; height: 210mm;
            background: #f5f6fd;
        }

        /* Réglure Séyès : une ligne forte tous les 8 mm, trois lignes fines entre les deux. */
        .rule { position: absolute; left: 0; width: 78mm; height: 0; border-top: 0.2pt solid #d3d8f2; }
        .rule.strong { border-top: 0.5pt solid #a9b2e4; }
        .column { position: absolute; top: 0; height: 210mm; width: 0; border-left: 0.5pt solid #b6bee9; }
        .red { position: absolute; top: 0; left: 78mm; height: 210mm; width: 0; border-left: 1.2pt solid #e0405a; }

        .seal {
            position: absolute; left: 16mm; bottom: 24mm; width: 46mm; padding: 3mm;
            background: #ffffff; border: 0.6pt solid #a9b2e4;
        }
        .seal img { width: 40mm; height: 40mm; display: block; }
        .seal p { margin: 2mm 0 0; font-size: 7.5pt; line-height: 1.3; text-align: center; color: #4a5287; }

        .brand { position: absolute; left: 16mm; top: 20mm; font-size: 17pt; font-weight: bold; color: #2438a8; }

        .sheet { position: absolute; top: 0; left: 92mm; width: 187mm; height: 210mm; }
        .title { position: absolute; top: 27mm; font-size: 28pt; font-weight: bold; line-height: 1.1; }
        .lead { position: absolute; top: 52mm; font-size: 12pt; color: #4a5287; }
        .holder { position: absolute; top: 58mm; font-family: 'Playwrite'; font-size: 27pt; line-height: 1.6; color: #2438a8; }
        .validated { position: absolute; top: 95mm; font-size: 12pt; color: #4a5287; }
        .course { position: absolute; top: 103mm; width: 180mm; font-size: 20pt; font-weight: bold; line-height: 1.2; }
        .facts { position: absolute; top: 134mm; width: 180mm; border-collapse: collapse; }
        .facts td { padding: 2.4mm 0; border-top: 0.5pt solid #b6bee9; vertical-align: top; }
        .facts td:first-child { width: 46mm; color: #4a5287; }
        .foot { position: absolute; bottom: 14mm; width: 180mm; font-size: 7pt; color: #4a5287; line-height: 1.4; }
    </style>
</head>
<body>
    <div class="margin">
        @for ($i = 1; $i < 105; $i++)
            <div class="rule {{ $i % 4 === 0 ? 'strong' : '' }}" style="top: {{ $i * 2 }}mm"></div>
        @endfor
        @for ($i = 1; $i < 10; $i++)
            <div class="column" style="left: {{ $i * 8 }}mm"></div>
        @endfor
    </div>
    <div class="red"></div>

    <div class="brand">EduFlow</div>

    <div class="seal">
        <img src="{{ $qrCode }}" alt="">
        <p>Scannez ce code pour vérifier l'authenticité du certificat</p>
    </div>

    <div class="sheet">
        <div class="title">Certificat de réussite</div>
        <div class="lead">{{ $data['institution'] }} certifie que</div>
        <div class="holder">{{ $data['holder'] }}</div>
        <div class="validated">a suivi et validé le cours</div>
        <div class="course">{{ $data['course'] }}</div>

        <table class="facts">
            <tr><td>Volume horaire</td><td>{{ $data['hours'] }} heures</td></tr>
            <tr><td>Délivré le</td><td>{{ $issuedAt->locale('fr')->isoFormat('D MMMM YYYY') }}</td></tr>
            <tr><td>Numéro</td><td>{{ $data['number'] }}</td></tr>
        </table>

        <div class="foot">
            Signé numériquement (Ed25519). Empreinte SHA-256 : {{ $fingerprint }}<br>
            Vérification : {{ $url }}
        </div>
    </div>
</body>
</html>
