<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demande d'accès à votre association</title>
</head>
<body style="margin:0;padding:0;background-color:#F8F9FA;font-family:Arial,Helvetica,sans-serif;color:#1F2937;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#F8F9FA;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background-color:#FFFFFF;border:1px solid #E5E7EB;border-radius:16px;overflow:hidden;">
                    <tr>
                        <td style="background-color:#1B6B4A;padding:20px 28px;">
                            <p style="margin:0;color:#FFFFFF;font-size:20px;font-weight:700;">GestTontine</p>
                            <p style="margin:4px 0 0;color:#D6EEE0;font-size:12px;">Demande d'assistance Super Administrateur</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;">
                            <p style="margin:0 0 14px;font-size:15px;">Bonjour,</p>
                            <p style="margin:0 0 18px;font-size:14px;line-height:1.6;">
                                <strong>{{ $demande->superAdmin?->name ?? 'Un Super Administrateur' }}</strong>
                                demande l'autorisation d'accéder à votre association
                                <strong>{{ $demande->association?->nom ?? '' }}</strong>.
                            </p>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#F5F5F0;border:1px solid #E5E7EB;border-radius:12px;margin-bottom:18px;">
                                <tr>
                                    <td style="padding:14px 16px;">
                                        <p style="margin:0 0 8px;font-size:12px;color:#6B7280;text-transform:uppercase;font-weight:700;">Type d'assistance demandé</p>
                                        <p style="margin:0 0 12px;font-size:14px;font-weight:700;color:#1B6B4A;">{{ $demande->libelleType() }}</p>
                                        <p style="margin:0 0 8px;font-size:12px;color:#6B7280;text-transform:uppercase;font-weight:700;">Motif communiqué</p>
                                        <p style="margin:0;font-size:14px;line-height:1.5;">{{ $demande->motif }}</p>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0 0 18px;font-size:13px;line-height:1.6;color:#4B5563;">
                                En acceptant, vous créez une autorisation temporaire de <strong>{{ $dureeHeures }} heure(s)</strong>.
                                Le Super Administrateur devra ensuite cliquer sur « Entrer en mode assistance ».
                                Toutes ses actions seront journalisées.
                            </p>

                            <table role="presentation" cellspacing="0" cellpadding="0" style="margin-bottom:18px;">
                                <tr>
                                    <td style="padding-right:12px;">
                                        <a href="{{ $acceptUrl }}" style="display:inline-block;background-color:#1B6B4A;color:#FFFFFF;text-decoration:none;font-size:14px;font-weight:700;padding:12px 22px;border-radius:10px;">
                                            Accepter
                                        </a>
                                    </td>
                                    <td>
                                        <a href="{{ $refuseUrl }}" style="display:inline-block;background-color:#DC2626;color:#FFFFFF;text-decoration:none;font-size:14px;font-weight:700;padding:12px 22px;border-radius:10px;">
                                            Refuser
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0;font-size:12px;line-height:1.5;color:#6B7280;">
                                Ces liens sont sécurisés et expirent dans 30 jours. Si vous n'êtes pas à l'origine de cette demande,
                                vous pouvez ignorer cet email : aucun accès ne sera accordé sans votre acceptation.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color:#F9FAFB;padding:16px 28px;border-top:1px solid #E5E7EB;">
                            <p style="margin:0;font-size:11px;color:#9CA3AF;">Cordialement, l'équipe GestTontine.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
