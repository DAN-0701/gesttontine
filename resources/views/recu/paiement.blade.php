<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reçu {{ $paiement->reference ?: 'REC-'.str_pad((string) $paiement->id, 6, '0', STR_PAD_LEFT) }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px;
            background: #eef1f0;
            font-family: "Segoe UI", Arial, Helvetica, sans-serif;
            color: #1f2937;
            font-size: 13px;
        }
        .toolbar {
            max-width: 210mm;
            margin: 0 auto 14px;
            display: flex;
            justify-content: flex-end;
            gap: 8px;
        }
        .toolbar button {
            border: 1px solid #1B6B4A;
            background: #1B6B4A;
            color: #fff;
            padding: 9px 16px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
        }
        .toolbar button.secondary {
            background: #fff;
            color: #1B6B4A;
        }
        .sheet {
            position: relative;
            max-width: 210mm;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, .12);
            overflow: hidden;
        }
        .band {
            height: 7px;
            background: linear-gradient(90deg, #1B6B4A 0%, #2F9E6E 55%, #F2C14E 100%);
        }
        .inner { padding: 26px 30px 30px; }
        .header {
            display: flex;
            justify-content: space-between;
            gap: 20px;
            padding-bottom: 18px;
            border-bottom: 2px solid #e8ecea;
        }
        .brand { display: flex; gap: 14px; align-items: flex-start; }
        .logo {
            width: 64px;
            height: 64px;
            border-radius: 12px;
            background: #1B6B4A;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            font-weight: 800;
            overflow: hidden;
            flex: 0 0 auto;
        }
        .logo img { width: 100%; height: 100%; object-fit: contain; background: #fff; }
        .brand h1 { margin: 0 0 4px; font-size: 18px; line-height: 1.2; color: #0f172a; }
        .brand p { margin: 0; color: #64748b; font-size: 11px; line-height: 1.55; }
        .doc { text-align: right; }
        .doc .label {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 999px;
            background: #e9f5ef;
            color: #1B6B4A;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .08em;
            text-transform: uppercase;
        }
        .doc h2 { margin: 8px 0 2px; font-size: 22px; color: #0f172a; }
        .doc .num { font-size: 11px; color: #64748b; }
        .doc .num strong { color: #1f2937; }
        .meta-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
            margin: 20px 0;
        }
        .box {
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 13px 15px;
            background: #fbfcfb;
        }
        .box h3 {
            margin: 0 0 8px;
            font-size: 10px;
            letter-spacing: .08em;
            text-transform: uppercase;
            color: #1B6B4A;
        }
        .box p { margin: 0 0 5px; font-size: 12px; color: #334155; line-height: 1.5; }
        .box p:last-child { margin-bottom: 0; }
        .box span.k { color: #94a3b8; }
        table.detail { width: 100%; border-collapse: collapse; margin-top: 4px; }
        table.detail th {
            text-align: left;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: #64748b;
            padding: 8px 10px;
            background: #f3f5f4;
            border-bottom: 1px solid #e5e7eb;
        }
        table.detail td {
            padding: 10px;
            border-bottom: 1px solid #eef1f0;
            font-size: 12px;
            color: #334155;
        }
        table.detail td.amount { font-weight: 800; color: #0f172a; white-space: nowrap; }
        .total-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 16px;
            padding: 14px 16px;
            border-radius: 10px;
            background: #e9f5ef;
            border: 1px solid #cfe8dc;
        }
        .total-row .label { font-size: 12px; font-weight: 700; color: #1B6B4A; }
        .total-row .value { font-size: 20px; font-weight: 800; color: #145338; }
        .note {
            margin-top: 16px;
            font-size: 10.5px;
            color: #64748b;
            line-height: 1.6;
            border-top: 1px dashed #dbe2df;
            padding-top: 12px;
        }
        .signatures {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 40px;
            margin-top: 34px;
        }
        .signature { border-top: 1px solid #cbd5e1; padding-top: 7px; font-size: 10px; color: #94a3b8; text-align: center; }
        .footer {
            margin-top: 22px;
            display: flex;
            justify-content: space-between;
            gap: 16px;
            font-size: 9.5px;
            color: #94a3b8;
            border-top: 1px solid #eef1f0;
            padding-top: 10px;
        }
        .cancelled {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            pointer-events: none;
        }
        .cancelled span {
            transform: rotate(-22deg);
            font-size: 74px;
            font-weight: 900;
            letter-spacing: .1em;
            color: rgba(220, 38, 38, .12);
            border: 6px solid rgba(220, 38, 38, .12);
            padding: 10px 30px;
            border-radius: 16px;
        }
        @media (max-width: 720px) {
            body { padding: 10px; }
            .inner { padding: 18px; }
            .header { flex-direction: column; }
            .doc { text-align: left; }
            .meta-grid { grid-template-columns: 1fr; }
        }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .sheet { box-shadow: none; border-radius: 0; max-width: none; }
            .inner { padding: 0 4mm; }
            @page { size: A4 portrait; margin: 12mm; }
        }
    </style>
</head>
<body>
@php
    $numeroRecu = 'REC-' . str_pad((string) $paiement->id, 6, '0', STR_PAD_LEFT);
    $reference = $paiement->reference ?: $numeroRecu;
    $datePaiement = $paiement->date_paiement
        ? \Carbon\Carbon::parse($paiement->date_paiement)->format('d/m/Y')
        : '—';
    $montant = (float) $paiement->montant;
    $deviseSymbole = $cycle?->devise_symbole_affiche ?: ($cycle?->devise?->symbole ?: 'FCFA');
    $montantFormate = number_format($montant, 0, ',', ' ') . ' ' . $deviseSymbole;
    $nomMembre = $membre ? trim(($membre->prenom ?? '') . ' ' . ($membre->nom ?? '')) : '—';
    $mode = $paiement->mode ?: ($paiement->moyenPaiement?->nom_paiement ?? '—');
    $enregistrePar = $paiement->enregistrePar?->name ?? 'Paiement en ligne';
    $initiales = mb_substr($association?->nom ?? 'A', 0, 2);
    $logoUrl = $association?->logo_url;

    $montantAttendu = (float) ($montantAttendu ?? ($cotisation?->montant_attendu ?? 0));
    $totalPayeCotisation = (float) ($totalPayeCotisation ?? ($cotisation?->montant_paye ?? $montant));
    $resteDu = max(0, (float) ($resteDu ?? ($montantAttendu - $totalPayeCotisation)));
    $estSolde = $resteDu <= 0.00001;
    $libelleType = $estSolde ? 'Paiement de cotisation (total)' : 'Paiement de cotisation (partiel)';
    $statutPaiement = $statutPaiement ?? ($estSolde ? 'Soldé (total)' : 'Partiel');
    $paiementsCotisation = collect($paiementsCotisation ?? [])->sortBy([['date_paiement', 'asc'], ['id', 'asc']])->values();
@endphp

<div class="toolbar">
    <button type="button" onclick="window.print()">Imprimer / Enregistrer en PDF</button>
    <button type="button" class="secondary" onclick="window.close()">Fermer</button>
</div>

<div class="sheet">
    <div class="band"></div>

    @if($paiement->annule)
        <div class="cancelled"><span>ANNULÉ</span></div>
    @endif

    <div class="inner">
        <div class="header">
            <div class="brand">
                <div class="logo">
                    @if($logoUrl)
                        <img src="{{ $logoUrl }}" alt="Logo {{ $association?->nom }}">
                    @else
                        {{ mb_strtoupper($initiales) }}
                    @endif
                </div>
                <div>
                    <h1>{{ $association?->nom ?? 'Association' }}</h1>
                    <p>
                        @if($association?->adresse){{ $association->adresse }}<br>@endif
                        @if($association?->telephone)Tél. : {{ $association->telephone }}@endif
                        @if($association?->email) · {{ $association->email }}@endif
                        @if($association?->numero_depot)<br>Dépôt n° : {{ $association->numero_depot }}@endif
                    </p>
                </div>
            </div>
            <div class="doc">
                <span class="label">Reçu de paiement</span>
                <h2>{{ $numeroRecu }}</h2>
                <div class="num">Référence : <strong>{{ $reference }}</strong></div>
                <div class="num">Date : <strong>{{ $datePaiement }}</strong></div>
            </div>
        </div>

        <div class="meta-grid">
            <div class="box">
                <h3>Membre</h3>
                <p><strong>{{ $nomMembre ?: '—' }}</strong></p>
                <p><span class="k">Téléphone :</span> {{ $membre?->telephone ?: '—' }}</p>
                <p><span class="k">Code membre :</span> MBR-{{ str_pad((string) ($membre?->id ?? 0), 5, '0', STR_PAD_LEFT) }}</p>
            </div>
            <div class="box">
                <h3>Cycle & tour</h3>
                <p><span class="k">Cycle :</span> <strong>{{ $cycle?->libelle ?? '—' }}</strong></p>
                <p><span class="k">Périodicité :</span> {{ $cycle?->periodicite ?: '—' }}</p>
                <p><span class="k">Tour :</span> {{ $cotisation?->tour?->numero ? 'N° ' . $cotisation->tour->numero : '—' }}
                    @if($cotisation?->tour?->date_prevue)
                        · prévu le {{ \Carbon\Carbon::parse($cotisation->tour->date_prevue)->format('d/m/Y') }}
                    @endif
                </p>
            </div>
        </div>

        <table class="detail">
            <thead>
            <tr>
                <th>Désignation</th>
                <th>Mode de paiement</th>
                <th>Référence</th>
                <th style="text-align:right;">Montant</th>
            </tr>
            </thead>
            <tbody>
            <tr>
                <td>
                    <strong>{{ $libelleType }}</strong><br>
                    <span style="color:#64748b;font-size:11px;">{{ $cycle?->libelle ?? '' }}{{ $cotisation?->tour?->numero ? ' · Tour ' . $cotisation->tour->numero : '' }}</span>
                </td>
                <td>{{ $mode }}</td>
                <td>{{ $paiement->reference ?: '—' }}</td>
                <td class="amount" style="text-align:right;">{{ $montantFormate }}</td>
            </tr>
            </tbody>
        </table>

        <div class="total-row">
            <div class="label">Montant de ce paiement</div>
            <div class="value">{{ $montantFormate }}</div>
        </div>

        <div class="meta-grid" style="margin-top:14px;">
            <div class="box">
                <h3>Situation de la cotisation</h3>
                <p><span class="k">Montant attendu :</span> <strong>{{ number_format($montantAttendu, 0, ',', ' ') }} {{ $deviseSymbole }}</strong></p>
                <p><span class="k">Total payé :</span> <strong>{{ number_format($totalPayeCotisation, 0, ',', ' ') }} {{ $deviseSymbole }}</strong></p>
                <p><span class="k">Reste à payer :</span> <strong>{{ number_format($resteDu, 0, ',', ' ') }} {{ $deviseSymbole }}</strong></p>
            </div>
            <div class="box">
                <h3>Statut du paiement</h3>
                <p><span class="k">Type :</span> <strong>{{ $libelleType }}</strong></p>
                <p><span class="k">Statut cotisation :</span> <strong>{{ $statutPaiement }}</strong></p>
                <p><span class="k">Nombre de paiements :</span> <strong>{{ $paiementsCotisation->count() }}</strong></p>
            </div>
        </div>

        @if($paiementsCotisation->count() > 0)
        <div style="margin-top:10px;">
            <h3 style="margin:0 0 8px;font-size:10px;letter-spacing:.08em;text-transform:uppercase;color:#1B6B4A;">Historique des paiements de cette cotisation</h3>
            <table class="detail">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>Référence</th>
                        <th>Mode</th>
                        <th>Statut</th>
                        <th style="text-align:right;">Montant</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($paiementsCotisation as $idx => $p)
                        @php
                            $pRef = $p->reference ?: ('REC-' . str_pad((string) $p->id, 6, '0', STR_PAD_LEFT));
                            $pDate = $p->date_paiement ? \Carbon\Carbon::parse($p->date_paiement)->format('d/m/Y') : '-';
                            $pMode = $p->mode ?: ($p->moyenPaiement?->nom_paiement ?? '-');
                            $isCurrent = (int) $p->id === (int) $paiement->id;
                        @endphp
                        <tr style="{{ $isCurrent ? 'background:#f0fdf7;' : '' }}">
                            <td>{{ $idx + 1 }}</td>
                            <td>{{ $pDate }}</td>
                            <td>{{ $pRef }} @if($isCurrent)<span style="color:#1B6B4A;font-weight:700;">(ce reçu)</span>@endif</td>
                            <td>{{ $pMode }}</td>
                            <td>{{ $p->annule ? 'Annulé' : 'Validé' }}</td>
                            <td class="amount" style="text-align:right;">{{ number_format((float) $p->montant, 0, ',', ' ') }} {{ $deviseSymbole }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif

        @if($paiement->commentaire)
            <div class="note"><strong>Observation :</strong> {{ $paiement->commentaire }}</div>
        @endif

        @if($paiement->annule)
            <div class="note" style="color:#b91c1c;">
                <strong>Paiement annulé.</strong>
                @if($paiement->motif_annulation) Motif : {{ $paiement->motif_annulation }}@endif
            </div>
        @endif

        <div class="signatures">
            <div class="signature">Signature du membre</div>
            <div class="signature">Cachet / Signature de l'association</div>
        </div>

        <div class="footer">
            <div>
                Reçu généré par {{ $association?->nom ?? 'la plateforme' }} · Enregistré par : <strong>{{ $enregistrePar }}</strong>
            </div>
            <div>Émis le {{ now()->format('d/m/Y à H:i') }}</div>
        </div>
    </div>
</div>

@if($autoPrint)
    <script>
        window.addEventListener('load', function () {
            window.print();
        });
    </script>
@endif
</body>
</html>
