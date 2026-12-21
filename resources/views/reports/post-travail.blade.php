<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Rapport du poste {{ $post->libele }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #222; }
        h1, h2 { color: #17365d; }
        h1 { font-size: 20px; margin-bottom: 4px; }
        h2 { font-size: 14px; margin: 20px 0 8px; }
        p { margin: 4px 0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #bbb; padding: 5px; text-align: left; }
        th { background: #eaf0f6; }
        .muted { color: #666; }
    </style>
</head>
<body>
    <h1>Rapport du poste : {{ $post->libele }}</h1>
    <p>Période : {{ $dateDebut->format('d/m/Y') }} au {{ $dateFin->format('d/m/Y') }}</p>
    <p class="muted">
        {{ $post->ville }}{{ $post->province ? ', '.$post->province : '' }}
        — Généré le {{ now()->format('d/m/Y H:i') }}
    </p>

    <h2>Véhicules enregistrés ({{ $vehicules->count() }})</h2>
    <table>
        <thead>
            <tr><th>Date</th><th>Immatriculation</th><th>Marque / type</th><th>Propriétaire</th><th>Enregistré par</th></tr>
        </thead>
        <tbody>
            @forelse ($vehicules as $vehicule)
                <tr>
                    <td>{{ $vehicule->created_at?->format('d/m/Y') }}</td>
                    <td>{{ $vehicule->immatriculation }}</td>
                    <td>{{ $vehicule->marque }} / {{ $vehicule->type }}</td>
                    <td>{{ $vehicule->proprietaire?->nom_complet ?? $vehicule->proprietaire?->raison_sociale ?? '—' }}</td>
                    <td>{{ $vehicule->user?->name ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5">Aucun véhicule pour cette période.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Approvisionnements ({{ $approvisionnements->count() }})</h2>
    <table>
        <thead>
            <tr><th>Date</th><th>Produit</th><th>Quantité</th><th>État</th><th>Enregistré par</th></tr>
        </thead>
        <tbody>
            @forelse ($approvisionnements as $approvisionnement)
                <tr>
                    <td>{{ $approvisionnement->created_at?->format('d/m/Y') }}</td>
                    <td>{{ $approvisionnement->produit?->libele ?? '—' }}</td>
                    <td>{{ $approvisionnement->quantite }}</td>
                    <td>{{ $approvisionnement->confirm ? 'Confirmé' : 'En attente' }}</td>
                    <td>{{ $approvisionnement->user?->name ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5">Aucun approvisionnement pour cette période.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
