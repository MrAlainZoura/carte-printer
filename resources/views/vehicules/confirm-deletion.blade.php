@extends('layouts.dashboard')

@section('title', 'Confirmer la suppression du véhicule')
@section('breadcrumb', 'Suppression du véhicule')

@section('content')
<div class="mx-auto max-w-3xl">
    <a href="{{ route('vehicules.index') }}" class="text-sm font-medium text-blue-700 hover:underline">← Retour aux véhicules</a>
    <div class="mt-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <h1 class="text-2xl font-bold text-gray-900">Archiver le véhicule</h1>
        <p class="mt-2 text-sm text-gray-600">
            Le véhicule, sa carte rose et sa plaque seront archivés. Une unité de plaque sera réintégrée au stock.
            Indiquez si la carte rose est récupérable pour ajuster aussi son stock.
        </p>

        <dl class="mt-6 grid gap-3 sm:grid-cols-2">
            <dt class="text-sm text-gray-500">Immatriculation</dt><dd class="font-medium">{{ $vehicule->immatriculation }}</dd>
            <dt class="text-sm text-gray-500">Véhicule</dt><dd class="font-medium">{{ $vehicule->marque }} {{ $vehicule->type }}</dd>
            <dt class="text-sm text-gray-500">Plaque</dt><dd class="font-medium">{{ $vehicule->plaque?->code ?? '—' }}</dd>
            <dt class="text-sm text-gray-500">Carte(s) rose(s)</dt><dd class="font-medium">{{ $vehicule->carteRoses->pluck('numero')->join(', ') ?: 'Aucune carte liée' }}</dd>
        </dl>

        <form method="POST" action="{{ route('vehicules.archive', $vehicule->id) }}" class="mt-7 space-y-4">
            @csrf
            <fieldset>
                <legend class="mb-2 text-sm font-semibold text-gray-900">La carte rose est-elle récupérable ?</legend>
                <label class="flex items-center gap-2 text-sm">
                    <input type="radio" name="recover_card" value="1" required>
                    Oui — ajouter la carte au stock
                </label>
                <label class="mt-2 flex items-center gap-2 text-sm">
                    <input type="radio" name="recover_card" value="0" required>
                    Non — ne pas modifier le stock de cartes
                </label>
            </fieldset>
            @error('recover_card')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
            <div class="flex flex-wrap gap-3">
                <button type="submit" class="rounded-lg bg-red-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-red-800">
                    Confirmer l’archivage
                </button>
                <a href="{{ route('vehicules.index') }}" class="rounded-lg border border-gray-300 px-5 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">Annuler</a>
            </div>
        </form>
    </div>
</div>
@endsection
