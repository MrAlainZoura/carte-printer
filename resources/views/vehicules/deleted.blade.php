@extends('layouts.dashboard')

@section('title', 'Véhicules supprimés')
@section('breadcrumb', 'Véhicules supprimés')

@section('content')
<div class="mx-auto max-w-7xl">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Véhicules supprimés</h1>
            <p class="mt-1 text-sm text-gray-500">Restaurez un dossier ou supprimez-le définitivement avec ses documents.</p>
        </div>
        <a href="{{ route('vehicules.index') }}" class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">Retour aux véhicules</a>
    </div>

    @if(session('success'))
        <div class="mb-5 rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-800">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="mb-5 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $errors->first() }}</div>
    @endif

    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-gray-600">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-4">Immatriculation</th>
                        <th class="px-5 py-4">Poste</th>
                        <th class="px-5 py-4">Plaque</th>
                        <th class="px-5 py-4">Carte récupérable</th>
                        <th class="px-5 py-4">Archivé le</th>
                        <th class="px-5 py-4">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($vehicules as $vehicule)
                        <tr>
                            <td class="px-5 py-4 font-semibold text-gray-900">{{ $vehicule->immatriculation }}</td>
                            <td class="px-5 py-4">{{ $vehicule->postTravail?->libele ?? '—' }}</td>
                            <td class="px-5 py-4">{{ $vehicule->plaque?->code ?? '—' }}</td>
                            <td class="px-5 py-4">{{ $vehicule->deleted_card_recoverable ? 'Oui' : 'Non' }}</td>
                            <td class="px-5 py-4">{{ $vehicule->deleted_at?->format('d/m/Y H:i') }}</td>
                            <td class="whitespace-nowrap px-5 py-4">
                                @role('admin')
                                <form method="POST" action="{{ route('vehicules.restore', $vehicule->id) }}" class="inline" onsubmit="return confirm('Restaurer ce véhicule ? Les stocks de plaque et de carte seront ajustés selon l’état enregistré.')">
                                    @csrf
                                    <button class="font-medium text-green-700 hover:underline">Restaurer</button>
                                </form>
                                <form method="POST" action="{{ route('vehicules.force-delete', $vehicule->id) }}" class="ml-3 inline" onsubmit="return confirm('Supprimer définitivement le véhicule, sa plaque et toutes ses cartes roses ? Cette action est irréversible.')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="font-medium text-red-700 hover:underline">Supprimer définitivement</button>
                                </form>
                                @endrole
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-12 text-center text-gray-500">Aucun véhicule supprimé.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($vehicules->hasPages())
            <div class="border-t border-gray-200 p-4">{{ $vehicules->links() }}</div>
        @endif
    </div>
</div>
@endsection
