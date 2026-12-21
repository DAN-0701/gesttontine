@props(['url'])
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
<tr>
<td class="header" style="padding: 25px 0; text-align: center;">
<a href="{{ $url }}" style="display: inline-block; text-decoration: none;">
@if ($appLogoSrc)
<img src="{{ $appLogoSrc }}" alt="{{ $appNom }}" width="64" height="64" style="width: 64px; height: 64px; max-width: 64px; max-height: 64px; object-fit: contain; border-radius: 10px; display: block; margin: 0 auto 8px auto;">
<span style="font-size: 16px; font-weight: 800; color: #1B6B4A; letter-spacing: -0.02em; display: block;">{{ $appNom }}</span>
@elseif (trim($slot) === 'Laravel' || trim($slot) === '')
<span style="display: inline-block; padding: 10px 18px; border-radius: 10px; background-color: #1B6B4A; color: #ffffff; font-size: 18px; font-weight: 800; letter-spacing: -0.02em;">{{ $appNom }}</span>
@else
{!! $slot !!}
@endif
</a>
</td>
</tr>
