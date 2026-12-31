<x-mail::message>
# Code de vérification

Bonjour **{{ $accountName }}**,

Voici votre code de double authentification pour vous connecter à votre compte **{{ $accountEmail }}** :

<x-mail::panel>
# {{ $code }}
</x-mail::panel>

Ce code est valable pendant **{{ $expiresInMinutes }} minutes**. Ne le partagez avec personne.

Si vous n’êtes pas à l’origine de cette connexion, ignorez cet e-mail et modifiez votre mot de passe.
</x-mail::message>
