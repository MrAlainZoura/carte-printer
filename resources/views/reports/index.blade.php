@extends('layouts.dashboard')

@section('title', 'Rapports')
@section('breadcrumb', 'Rapports')

@section('content')
<div class="mx-auto max-w-7xl">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900">Rapports du poste de travail</h1>
        <p class="mt-1 text-sm text-gray-500">Activité enregistrée pour la période choisie.</p>
    </div>

    <form method="GET" action="{{ route('reports.index') }}" class="mb-6 flex flex-wrap items-end gap-3 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        @if($availablePosts->isNotEmpty())
            <label class="grid gap-1 text-sm font-medium text-gray-700">
                Poste de travail
                <select name="post_id" class="rounded-lg border border-gray-300 px-3 py-2">
                    @foreach($availablePosts as $availablePost)
                        <option value="{{ $availablePost->id }}" @selected($post?->id === $availablePost->id)>{{ $availablePost->libele }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        <label class="grid gap-1 text-sm font-medium text-gray-700">
            Du
            <input name="date_debut" type="date" value="{{ $dateDebut->toDateString() }}" required class="rounded-lg border border-gray-300 px-3 py-2">
        </label>
        <label class="grid gap-1 text-sm font-medium text-gray-700">
            Au
            <input name="date_fin" type="date" value="{{ $dateFin->toDateString() }}" min="{{ $dateDebut->toDateString() }}" required class="rounded-lg border border-gray-300 px-3 py-2">
        </label>
        <button type="submit" class="rounded-lg bg-blue-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-800">Actualiser</button>
    </form>

    @if($post)
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold text-gray-900">{{ $post->libele }}</h2>
            @can('post_travail.report.download')
                <a href="{{ route('post-travails.report', ['post_travail' => $post->id, 'date_debut' => $dateDebut->toDateString(), 'date_fin' => $dateFin->toDateString()]) }}"
                   class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Télécharger le rapport PDF</a>
            @endcan
        </div>

        @php
            $vehicleTotal = $chartData->sum('vehicules');
            $supplyTotal = $chartData->sum('approvisionnements');
        @endphp
        <div class="mb-6 grid gap-4 sm:grid-cols-2">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Véhicules enregistrés</p>
                <p class="mt-1 text-3xl font-bold text-blue-700">{{ $vehicleTotal }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Approvisionnements confirmés</p>
                <p class="mt-1 text-3xl font-bold text-emerald-700">{{ $supplyTotal }}</p>
            </div>
        </div>

        <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-gray-900">Évolution de l’activité</h2>
                    <p class="text-sm text-gray-500">{{ $monthly ? 'Agrégation mensuelle' : 'Agrégation journalière' }} · {{ $dateDebut->format('d/m/Y') }} – {{ $dateFin->format('d/m/Y') }}</p>
                </div>
                <div class="flex flex-wrap gap-4 text-sm">
                    <span class="flex items-center gap-2"><i class="h-3 w-3 rounded-sm bg-blue-600"></i>Véhicules</span>
                    <span class="flex items-center gap-2"><i class="h-3 w-3 rounded-sm bg-emerald-600"></i>Approvisionnements confirmés</span>
                </div>
            </div>
            <div class="overflow-x-auto">
                <div class="flex min-h-64 min-w-max items-end gap-2 border-b border-l border-gray-200 px-2 pt-4">
                    @foreach($chartData as $point)
                        <div class="flex w-12 flex-col items-center gap-1">
                            <div class="flex h-48 items-end gap-1">
                                <div title="Véhicules : {{ $point['vehicules'] }}" class="w-4 rounded-t bg-blue-600" style="height: {{ $point['vehicules_height'] }}px"></div>
                                <div title="Approvisionnements : {{ $point['approvisionnements'] }}" class="w-4 rounded-t bg-emerald-600" style="height: {{ $point['approvisionnements_height'] }}px"></div>
                            </div>
                            <span class="text-xs text-gray-500">{{ $point['label'] }}</span>
                            <span class="text-xs font-medium text-gray-700">{{ $point['vehicules'] }} / {{ $point['approvisionnements'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
            <p class="mt-3 text-xs text-gray-500">Les barres affichent véhicules / approvisionnements confirmés. Un intervalle supérieur à 31 jours est regroupé par mois.</p>
        </section>
    @else
        <div class="rounded-xl border border-gray-200 bg-white p-8 text-center text-gray-500">Aucun poste de travail actif n’est disponible pour afficher un rapport.</div>
    @endif
</div>
@endsection
