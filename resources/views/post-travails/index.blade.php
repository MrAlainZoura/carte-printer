@extends('layouts.dashboard')
@section('title', 'Postes de travail')
@section('breadcrumb', 'Postes de travail')
@section('content')
<div class="mx-auto max-w-7xl">
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-center"><div><h1 class="text-2xl font-bold text-gray-900">Postes de travail</h1><p class="mt-1 text-sm text-gray-500">Gérez les bureaux et points de service de votre réseau.</p></div>@can('post_travail.create')<a href="{{ route('post-travails.create') }}" class="inline-flex items-center gap-2 rounded-lg bg-blue-700 px-5 py-3 text-sm font-semibold text-white hover:bg-blue-800"><svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>Nouveau poste</a>@endcan</div>
    @if(session('success'))<div class="mb-5 rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-800">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="mb-5 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ session('error') }}</div>@endif
    <section id="parametres" class="scroll-mt-6">
    <h2 class="mb-3 text-lg font-semibold text-gray-900">Paramètres des postes de travail</h2>
    <x-data-table :rows="$postTravails" placeholder="Nom du poste, ville, courriel ou contact…">
        <x-slot:filters><div class="sm:w-44"><label for="active-filter" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-gray-500">État du poste</label><select id="active-filter" name="actif" class="w-full rounded-lg border border-gray-300 bg-gray-50 px-3 py-2.5 text-sm"><option value="">Tous les états</option><option value="1" @selected(request('actif') === '1')>Actif</option><option value="0" @selected(request('actif') === '0')>Inactif</option></select></div></x-slot:filters>
        <table class="w-full text-left text-sm text-gray-600"><thead class="bg-gray-50 text-xs uppercase text-gray-500"><tr><th class="px-5 py-4">Poste</th><th class="px-5 py-4">Ville</th><th class="px-5 py-4">Contact</th><th class="px-5 py-4">Devise</th><th class="px-5 py-4">État</th><th class="px-5 py-4">Utilisateurs</th><th class="px-5 py-4">Actions</th></tr></thead><tbody class="divide-y divide-gray-100">
            @forelse($postTravails as $post)<tr class="hover:bg-gray-50"><td class="px-5 py-4 font-semibold text-gray-900">{{ $post->libele }}</td><td class="px-5 py-4">{{ $post->ville ?: '—' }}</td><td class="px-5 py-4">{{ $post->contact1 ?: $post->contact ?: '—' }}</td><td class="px-5 py-4">{{ $post->use_cdf ? 'CDF' : 'USD' }}</td><td class="px-5 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $post->actif ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}">{{ $post->actif ? 'Actif' : 'Inactif' }}</span></td><td class="px-5 py-4">{{ $post->users_count }}</td><td class="whitespace-nowrap px-5 py-4"><a href="{{ route('post-travails.show', $post) }}" class="font-medium text-blue-700 hover:underline">Détails</a>@can('post_travail.manage')<span class="px-2 text-gray-300">|</span><a href="{{ route('post-travails.edit', $post) }}" class="font-medium text-gray-700 hover:underline">Modifier</a>@role('admin')<form method="POST" action="{{ route('post-travails.destroy', $post) }}" class="ml-2 inline" onsubmit="return confirm('Supprimer ce poste de travail ?')">@csrf @method('DELETE')<button class="font-medium text-red-700 hover:underline">Supprimer</button></form>@endrole @endcan</td></tr>
            @empty<tr><td colspan="7" class="px-5 py-12 text-center text-gray-500">Aucun poste de travail ne correspond aux critères.</td></tr>@endforelse
        </tbody></table>
    </x-data-table>
    </section>

    {{-- 
    <section id="rapports" class="mt-10 scroll-mt-6">
        <h2 class="text-lg font-semibold text-gray-900">Rapports des postes</h2>
        <p class="mb-4 mt-1 text-sm text-gray-500">Choisissez une période pour télécharger le rapport PDF d’un poste.</p>
        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-gray-600">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                        <tr><th class="px-5 py-4">Poste de travail</th><th class="px-5 py-4">Période du rapport PDF</th><th class="px-5 py-4">Action</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($reportPosts as $post)
                            <tr>
                                <td class="px-5 py-4 font-medium text-gray-900">{{ $post->libele }}</td>
                                <td class="px-5 py-4">
                                    <form id="report-form-{{ $post->id }}" method="GET" action="{{ route('post-travails.report', $post) }}" class="flex flex-wrap gap-2">
                                        <label class="sr-only" for="report-start-{{ $post->id }}">Date de début</label>
                                        <input id="report-start-{{ $post->id }}" name="date_debut" type="date" value="{{ now()->startOfMonth()->toDateString() }}" required class="rounded-lg border border-gray-300 px-3 py-2">
                                        <label class="sr-only" for="report-end-{{ $post->id }}">Date de fin</label>
                                        <input id="report-end-{{ $post->id }}" name="date_fin" type="date" value="{{ now()->toDateString() }}" required class="rounded-lg border border-gray-300 px-3 py-2">
                                    </form>
                                </td>
                                <td class="px-5 py-4">
                                    <button type="submit" form="report-form-{{ $post->id }}" class="rounded-lg bg-blue-700 px-3 py-2 font-semibold text-white hover:bg-blue-800">Télécharger PDF</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-5 py-8 text-center text-gray-500">Aucun poste de travail disponible.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>
    --}}
</div>
@endsection
