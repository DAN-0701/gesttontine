<x-mail::message>
# Confirmation de connexion

Une connexion au compte **{{ $accountName }} ({{ $accountEmail }})** vient d’être demandée.

- Adresse IP : {{ $ipAddress }}
- Navigateur / appareil : {{ $userAgent }}
- Date et heure : {{ $requestedAt }}

Est-ce vous qui avez demandé cette connexion ?

<x-mail::button :url="$approveUrl" color="success">
Oui, c’est moi
</x-mail::button>

<x-mail::button :url="$denyUrl" color="error">
Non, ce n’est pas moi
</x-mail::button>

Cette demande expire dans 10 minutes. Si vous ne l’avez pas initiée, choisissez « Non ».
</x-mail::message>
