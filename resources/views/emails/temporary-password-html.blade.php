@php
    $appLogo = null;
    $appLogoSrc = null;
    $appNom = config('app.name', 'GestTontine');
    try {
        $appLogo = \Modules\Association\Models\ParametrePlateforme::valeur('app_logo');
        $appNom = \Modules\Association\Models\ParametrePlateforme::valeur('app_nom', $appNom) ?: $appNom;
    } catch (\Throwable $e) {
    }
    if (strtolower((string) $appNom) === 'laravel') {
        $appNom = 'GestTontine';
    }
    if ($appLogo) {
        $cleanPath = ltrim((string) $appLogo, '/');
        try {
            if (\Illuminate\Support\Facades\Storage::disk('public')->exists($cleanPath)) {
                $fullPath = \Illuminate\Support\Facades\Storage::disk('public')->path($cleanPath);
                $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
                if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif'], true)) {
                    $appLogoSrc = 'cid:app-logo';
                }
            } else {
                $appLogoSrc = asset('storage/'.$cleanPath);
            }
        } catch (\Throwable $e) {
            $appLogoSrc = asset('storage/'.$cleanPath);
        }
    }
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Votre mot de passe temporaire</title>
</head>
<body style="margin:0;background:#f5f5f0;padding:24px;font-family:Arial,sans-serif;color:#1f2937;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#ffffff;border-radius:12px;padding:32px;">
                    <tr>
                        <td align="center" style="padding-bottom:20px;border-bottom:1px solid #e5e7eb;">
                            @if ($appLogoSrc)
                                <img src="{{ $appLogoSrc }}" alt="{{ $appNom }}" width="56" height="56" style="width:56px;height:56px;max-width:56px;max-height:56px;object-fit:contain;border-radius:10px;display:block;margin:0 auto 8px auto;">
                            @endif
                            <span style="font-size:18px;font-weight:bold;color:#1b6b4a;">{{ $appNom }}</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding-top:24px;">
                            <h1 style="font-size:22px;margin:0 0 20px;">Votre mot de passe temporaire</h1>
                            <p>Bonjour {{ $name }},</p>
                            <p>Un mot de passe temporaire a été généré pour votre compte. Il est valable pendant 24 heures et devra être remplacé après votre connexion.</p>
                            <div style="margin:24px 0;padding:16px;background:#f3f4f6;border-radius:8px;font-family:Consolas,monospace;font-size:18px;line-height:1.5;overflow-wrap:anywhere;">
                                {{ $temporaryPassword }}
                            </div>
                            <p style="text-align:center;margin:28px 0;">
                                <a href="{{ $loginUrl }}" style="display:inline-block;padding:12px 22px;background:#1b6b4a;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:bold;">Se connecter</a>
                            </p>
                            <p style="font-size:13px;color:#6b7280;">Si vous n’êtes pas à l’origine de cette demande, veuillez contacter votre administrateur.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
