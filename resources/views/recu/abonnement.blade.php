@php
    $appNom = \Modules\Association\Models\ParametrePlateforme::valeur('app_nom', config('app.name', 'GestTontine'));
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Justificatif de paiement — {{ $souscription->reference_paiement }}</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f5f5f0; color: #1f2937; margin: 0; padding: 32px; }
        .card { max-width: 680px; margin: 0 auto; background: #fff; border-radius: 14px; padding: 32px; border: 1px solid #e5e7eb; }
        .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #1b6b4a; padding-bottom: 16px; margin-bottom: 24px; }
        .brand { font-size: 20px; font-weight: 800; color: #1b6b4a; }
        .badge { background: #e8f5ee; color: #1b6b4a; padding: 6px 12px; border-radius: 999px; font-size: 12px; font-weight: 700; }
        .grid { width: 100%; border-collapse: collapse; margin-top: 12px; }
        .grid td { padding: 10px 8px; border-bottom: 1px solid #f3f4f6; font-size: 13px; }
        .grid td.label { color: #6b7280; width: 42%; }
        .grid td.value { font-weight: 700; text-align: right; }
        .actions { margin-top: 24px; text-align: right; }
        .btn { background: #1b6b4a; color: #fff; border: 0; padding: 10px 18px; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer; }
        @media print { body { background: #fff; padding: 0; } .actions { display: none; } }
    </style>
</head>
<body>
    <div class="card">
        <div class="header">
            <div>
                <div class="brand">{{ $appNom }}</div>
                <div style="font-size:12px;color:#6b7280;margin-top:4px;">Justificatif de paiement d'abonnement</div>
            </div>
            <span class="badge">PAYÉ</span>
        </div>

        <table class="grid">
            <tr>
                <td class="label">Référence transaction</td>
                <td class="value">{{ $souscription->reference_paiement }}</td>
            </tr>
            <tr>
                <td class="label">Association</td>
                <td class="value">{{ $association?->nom ?? '—' }}</td>
            </tr>
            <tr>
                <td class="label">Formule</td>
                <td class="value">{{ $souscription->abonnement?->nom ?? '—' }}</td>
            </tr>
            <tr>
                <td class="label">Montant payé</td>
                <td class="value">{{ number_format((float) $souscription->montant_paye, 0, ',', ' ') }} FCFA</td>
            </tr>
            <tr>
                <td class="label">Moyen de paiement</td>
                <td class="value">{{ $souscription->moyenPaiement?->nom_paiement ?? 'En ligne' }}</td>
            </tr>
            <tr>
                <td class="label">Date du paiement</td>
                <td class="value">{{ optional($souscription->date_souscription ?? $souscription->created_at)->format('d/m/Y à H:i') }}</td>
            </tr>
            @if ($courant)
            <tr>
                <td class="label">Échéance actuelle</td>
                <td class="value">{{ optional($courant->date_fin)->format('d/m/Y') }}</td>
            </tr>
            @endif
        </table>

        <div class="actions">
            <button type="button" class="btn" onclick="window.print()">Imprimer / Enregistrer en PDF</button>
        </div>
    </div>
</body>
</html>
