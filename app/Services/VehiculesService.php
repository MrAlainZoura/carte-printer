<?php

namespace App\Services;

use App\Contracts\VehiculeServiceInterface;
use App\Models\CarteRose;
use App\Models\HistoriqueProprietaireVehicule;
use App\Models\Plaque;
use App\Models\Propietaire;
use App\Models\PostProduit;
use App\Models\PostTravail;
use App\Models\Vehicule;
use App\Support\CurrentPostTravail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\Builder;

class VehiculesService implements VehiculeServiceInterface
{
    private const NON_RENSEIGNE = 'Non renseigne';

    public function store(Request $request): array
    {
        $request->merge([
            'creer_proprietaire' => $request->boolean('creer_proprietaire') ? '1' : '0',
            'immatriculation' => trim((string) $request->input('immatriculation')),
        ]);

        $request->validate([
            'marque' => 'required|string|max:255',
            'type' => 'required|string|max:255',
            'couleur' => 'required|string|max:255',
            'immatriculation' => [
                'required',
                'string',
                'max:255',
                Rule::unique('plaques', 'code'),
            ],
            'usage' => 'required|string|max:255',
            'etat' => 'nullable|string|max:255',
            ...$this->vehicleYearRules(),
            'moteur' => 'nullable|string|max:255',
            'puissance' => 'nullable|string|max:255',
            'chassis' => 'nullable|string|max:255',
            'cartinspection' => 'nullable|string|max:255',
            'carte_numero' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('carte_roses', 'numero'),
            ],
            'creer_proprietaire' => 'required|in:0,1',
            'propietaire_id' => 'required_if:creer_proprietaire,0|nullable|exists:propietaires,id',
            'nouveau_proprietaire' => 'required_if:creer_proprietaire,1|nullable|array',
        ], [
            'immatriculation.unique' => 'Cette carte est déjà occupée.',
            'an_fabrication.required_with' => 'L’année de fabrication est obligatoire si l’année de mise en circulation est renseignée.',
            'an_circulation.gte' => 'L’année de mise en circulation doit être supérieure ou égale à l’année de fabrication.',
        ]);

        $proprietaireId = $request->input('propietaire_id');
        $nouveauProprietaire = null;

        if ($request->creer_proprietaire === '1') {
            $request->validate([
                'nouveau_proprietaire.type' => [
                    'required',
                    'string',
                    'max:255',
                    Rule::in([
                        'Entreprise',
                        'Personne Physique',
                        'Organisation',
                        'Autres',
                    ]),
                ],
                'nouveau_proprietaire.adresse_physique' => 'required|string|max:255',
                'nouveau_proprietaire.telephone' => 'required|string|max:255',
                'nouveau_proprietaire.impot' => [
                    Rule::requiredIf(
                        $request->input('nouveau_proprietaire.type') !== 'Personne Physique'
                    ),
                    'nullable',
                    'string',
                    'max:255',
                ],
                'nouveau_proprietaire.raison_sociale' => [
                    Rule::requiredIf(
                        $request->input('nouveau_proprietaire.type') !== 'Personne Physique'
                    ),
                    'nullable',
                    'string',
                    'max:255',
                ],
                'nouveau_proprietaire.nom_complet' => [
                    Rule::requiredIf(
                        $request->input('nouveau_proprietaire.type') === 'Personne Physique'
                    ),
                    'nullable',
                    'string',
                    'max:255',
                ],
            ]);

            $tel = $request->input('nouveau_proprietaire.telephone');
            $checkProprio = ProprietaireService::getByTel($tel);

            if ($checkProprio != null) {
                $proprietaireId = $checkProprio->id;
            } else {
                $nouveauProprietaire = $request->input('nouveau_proprietaire');
            }
        }

        $postId = CurrentPostTravail::id()
            ?? Auth::user()->defaultPostTravail()?->id;

        abort_unless($postId, 422, 'Aucun poste de travail sélectionné.');

        $post = PostTravail::query()->findOrFail($postId);

        $data = $request->only([
            'propietaire_id',
            'marque',
            'type',
            'couleur',
            'immatriculation',
            'usage',
            'etat',
            'an_fabrication',
            'an_circulation',
            'moteur',
            'puissance',
            'chassis',
            'cartinspection',
        ]);
        $data['propietaire_id'] = $proprietaireId;
        $data['post_travail_id'] = $post->id;

        $vehicule = DB::transaction(function () use ($request, $data, $post, $nouveauProprietaire) {
            $this->assertPlaqueAvailable($request);
            $stocks = $this->lockRequiredStocks($post);

            if ($nouveauProprietaire !== null) {
                $requestProprietaire = new Request($nouveauProprietaire);
                $saveProprietaire = ProprietaireService::store($requestProprietaire);
                $data['propietaire_id'] = $saveProprietaire['data']->id;
            }

            $plaque = $this->createPlaqueForVehicule($request, $post);
            $vehicule = Vehicule::create([
                ...$data,
                'plaque_id' => $plaque->id,
                'user_id' => Auth::id(),
            ]);
            $plaque->update(['vehicule_id' => $vehicule->id]);
            $this->createCarteRoseForVehicule($vehicule, $request, $post);
            $this->recordOwnerHistory(
                $vehicule,
                null,
                $vehicule->proprietaire()->firstOrFail(),
                'Création du véhicule'
            );

            $stocks['plaque']->decrement('quantite');
            $stocks['carte rose']->decrement('quantite');

            return $vehicule->load(['proprietaire', 'plaque', 'carteRoses', 'postTravail']);
        });

        return [
            'message' => 'Véhicule, plaque et carte rose créés.',
            'data' => $vehicule,
        ];
    }

    /**
     * @return array<string, PostProduit>
     */
    private function lockRequiredStocks(PostTravail $post, array $requiredProducts = ['carte rose', 'plaque']): array
    {
        $stocks = [];
        $missing = [];

        foreach ($requiredProducts as $productName) {
            $stock = PostProduit::query()
                ->where('post_travail_id', $post->id)
                ->whereHas('produit', fn ($query) => $query
                    ->whereRaw('LOWER(TRIM(libele)) = ?', [$productName]))
                ->lockForUpdate()
                ->first();

            if (! $stock || (float) $stock->quantite < 1) {
                $missing[] = $productName;

                continue;
            }

            $stocks[$productName] = $stock;
        }

        if ($missing !== []) {
            throw ValidationException::withMessages([
                'stock' => 'Stock indisponible pour : '.implode(' et ', $missing)
                    .'. Veuillez approvisionner ces produits avant d’enregistrer le véhicule.',
            ]);
        }

        return $stocks;
    }

    private function vehicleYearRules(): array
    {
        $maxYear = now()->year + 1;

        return [
            'an_fabrication' => ['nullable', 'integer', 'min:1900', "max:{$maxYear}", 'required_with:an_circulation'],
            'an_circulation' => ['nullable', 'integer', 'min:1900', "max:{$maxYear}", 'gte:an_fabrication'],
        ];
    }

    private function assertPlaqueAvailable(Request $request): void
    {
        $code = $this->valueOrDefault(
            $request->input('immatriculation') ?: $request->input('plaque_code')
        );

        if (Plaque::query()->where('code', $code)->exists()) {
            throw ValidationException::withMessages([
                'immatriculation' => 'Cette carte est déjà occupée.',
            ]);
        }
    }

    private function createPlaqueForVehicule(Request $request, PostTravail $post): Plaque
    {
        $code = $this->valueOrDefault(
            $request->input('immatriculation') ?: $request->input('plaque_code')
        );

        return Plaque::create([
            'post_travail_id' => $post->id,
            'code' => $code,
            'ville' => $this->nullableFromRequestOrPost(
                $request->input('plaque_ville'),
                $post->ville
            ),
            'serie' => $this->nullableFromRequestOrPost($request->input('plaque_serie')),
            'statut' => $this->valueOrDefault($request->input('plaque_statut'), 'attribuee'),
            'vehicule_id' => null,
            'date_attribution' => now()->toDateString(),
        ]);
    }

    private function createCarteRoseForVehicule(Vehicule $vehicule, Request $request, PostTravail $post): CarteRose
    {
        $numero = trim((string) $request->input('carte_numero'));
        if ($numero === '') {
            $numero = $this->generateCarteNumero($vehicule);
        }

        return CarteRose::create([
            'post_travail_id' => $post->id,
            'vehicule_id' => $vehicule->id,
            'user_id' => Auth::id(),
            'libele' => $this->valueOrDefault($request->input('carte_libele'), 'Carte Rose'),
            'numero' => $numero,
            'date_octroi' => now()->toDateString(),
            'date_expiration' => null,
            'statut' => $this->valueOrDefault($request->input('carte_statut'), 'active'),
            'qr_token' => (string) Str::uuid(),
            'observations' => $this->nullableFromRequestOrPost($request->input('carte_observations')),
        ]);
    }

    private function recordOwnerHistory(
        Vehicule $vehicule,
        ?Propietaire $ancienProprietaire,
        Propietaire $nouveauProprietaire,
        ?string $ancienNom = null
    ): void {
        $nom = fn (Propietaire $proprietaire): string => $proprietaire->nom_complet
            ?: $proprietaire->raison_sociale
            ?: 'Propriétaire #'.$proprietaire->id;

        HistoriqueProprietaireVehicule::create([
            'vehicule_id' => $vehicule->id,
            'ancien_proprietaire_id' => $ancienProprietaire?->id,
            'nouveau_proprietaire_id' => $nouveauProprietaire->id,
            'ancien_proprietaire' => $ancienProprietaire ? $nom($ancienProprietaire) : ($ancienNom ?? 'Propriétaire inconnu'),
            'nouveau_proprietaire' => $nom($nouveauProprietaire),
            'user_id' => Auth::id(),
            'transfere_le' => now(),
        ]);
    }

    private function generateCarteNumero(Vehicule $vehicule): string
    {
        $ordre = CarteRose::query()->count() + 1;

        do {
            $numero = 'DGRK/'.str_pad((string) $ordre, 4, '0', STR_PAD_LEFT)
                .'/'.$vehicule->id
                .'/'.now()->format('dmY');
            $ordre++;
        } while (CarteRose::query()->where('numero', $numero)->exists());

        return $numero;
    }

    private function valueOrDefault(?string $value, ?string $fallback = null): string
    {
        $value = is_string($value) ? trim($value) : '';

        if ($value !== '') {
            return $value;
        }

        $fallback = is_string($fallback) ? trim($fallback) : '';

        return $fallback !== '' ? $fallback : self::NON_RENSEIGNE;
    }

    private function nullableFromRequestOrPost(?string $requestValue, ?string $postValue = null): ?string
    {
        $requestValue = is_string($requestValue) ? trim($requestValue) : '';
        if ($requestValue !== '') {
            return $requestValue;
        }

        $postValue = is_string($postValue) ? trim($postValue) : '';

        return $postValue !== '' ? $postValue : null;
    }

    public function create(): array
    {
        $proprietaires = ProprietaireService::index()['data'];

        return [
            'message' => 'Données du formulaire de création chargées.',
            'data' => ['proprietaires' => $proprietaires],
        ];
    }

    public static function show(int $id): array
    {
        $vehicule = Vehicule::with(['proprietaire', 'plaque', 'carteRoses', 'postTravail', 'user'])
            ->find($id);

        if (! $vehicule) {
            return [
                'message' => 'Véhicule non trouvé',
                'data' => null,
            ];
        }

        return [
            'message' => 'Véhicule trouvé',
            'data' => $vehicule,
        ];
    }

    public static function all(string $search = ''): array
    {
        $base = Vehicule::with(['proprietaire', 'user'])->latest();

        if ($postId = CurrentPostTravail::id()) {
            $base->where('post_travail_id', $postId);
        }

        $search = trim($search);
        if ($search !== '') {
            $base->where(function ($query) use ($search) {
                $term = '%'.$search.'%';
                $query->whereRaw('LOWER(immatriculation) LIKE LOWER(?)', [$term])
                    ->orWhereRaw('LOWER(marque) LIKE LOWER(?)', [$term])
                    ->orWhereRaw('LOWER(type) LIKE LOWER(?)', [$term])
                    ->orWhereRaw('LOWER(couleur) LIKE LOWER(?)', [$term])
                    ->orWhereRaw('LOWER(usage) LIKE LOWER(?)', [$term])
                    ->orWhereRaw('LOWER(chassis) LIKE LOWER(?)', [$term])
                    ->orWhereHas('proprietaire', function ($ownerQuery) use ($term) {
                        $ownerQuery->whereRaw('LOWER(nom_complet) LIKE LOWER(?)', [$term])
                            ->orWhereRaw('LOWER(raison_sociale) LIKE LOWER(?)', [$term]);
                    });
            });
        }

        return [
            'message' => 'Liste des véhicules chargée.',
            'data' => (clone $base)->paginate(10)->withQueryString(),
        ];
    }

    public function delete(int $id, bool $recoverCard = false): array
    {
        DB::transaction(function () use ($id, $recoverCard) {
            $vehicule = Vehicule::query()->lockForUpdate()->findOrFail($id);
            $cards = $vehicule->carteRoses()->lockForUpdate()->get();
            $plaque = $vehicule->plaque()->lockForUpdate()->first();
            if (! $plaque) {
                $vehicule->forceDelete();
                 return [
                    'message' =>"Vehicule supprimé définitivement",
                    'data' => null
                ];
                throw ValidationException::withMessages(['plaque' => 'La plaque associée à ce véhicule est introuvable.']);
            }
            if ($recoverCard) {
                if ($cards->isEmpty()) {
                    throw ValidationException::withMessages(['recover_card' => 'Aucune carte rose associée à ce véhicule ne peut être récupérée.']);
                }

                $cardStock = $this->lockStock($vehicule->post_travail_id, 'carte rose');
                $cardStock->increment('quantite', $cards->count());
            }
            $this->lockStock($vehicule->post_travail_id, 'plaque')->increment('quantite');
            $vehicule->forceFill(['deleted_card_recoverable' => $recoverCard])->save();
            $cards->each(fn (CarteRose $card) => $card->delete());
            $plaque->delete();
            $vehicule->delete();
        });

        return [
            'message' => $recoverCard
                ? 'Véhicule archivé, plaque et cartes roses archivées, stocks actualisés.'
                : 'Véhicule archivé, plaque et cartes roses archivées. La carte rose n’a pas été réintégrée au stock.',
            'data' => null,
        ];
    }

    public function vehicleForDeletion(int $id): Vehicule
    {
        return $this->visibleVehiclesQuery()
            ->with(['proprietaire', 'plaque', 'carteRoses'])
            ->findOrFail($id);
    }

    public function deletedVehicles(): array
    {
        abort_if(CurrentPostTravail::id() === null, 403);

        $query = $this->visibleVehiclesQuery()
            ->onlyTrashed()
            ->with([
                'proprietaire',
                'postTravail',
                'user',
                'plaque' => fn ($query) => $query->withTrashed(),
                'carteRoses' => fn ($query) => $query->withTrashed(),
            ])
            ->latest('deleted_at');

        return ['vehicules' => $query->paginate(15)->withQueryString()];
    }

    public function restoreDeletedVehicle(int $id): array
    {
        DB::transaction(function () use ($id) {
            $vehicule = $this->visibleVehiclesQuery()->onlyTrashed()->lockForUpdate()->findOrFail($id);
            $plaque = Plaque::withTrashed()->whereKey($vehicule->plaque_id)->lockForUpdate()->first();
            if (! $plaque) {
                throw ValidationException::withMessages(['plaque' => 'La plaque associée à ce véhicule est introuvable.']);
            }

            $plaqueStock = $this->lockStock($vehicule->post_travail_id, 'plaque');
            if ((float) $plaqueStock->quantite < 1) {
                throw ValidationException::withMessages(['stock' => 'Stock de plaques insuffisant pour restaurer ce véhicule.']);
            }

            if ($vehicule->deleted_card_recoverable) {
                $deletedCards = $vehicule->carteRoses()->withTrashed()->get();
                if ($deletedCards->isEmpty()) {
                    throw ValidationException::withMessages(['recover_card' => 'Les cartes roses archivées sont introuvables.']);
                }
                $cardStock = $this->lockStock($vehicule->post_travail_id, 'carte rose');
                if ((float) $cardStock->quantite < $deletedCards->count()) {
                    throw ValidationException::withMessages(['stock' => 'Stock de cartes roses insuffisant pour restaurer ce véhicule.']);
                }
                $cardStock->decrement('quantite', $deletedCards->count());
            }

            $plaqueStock->decrement('quantite');
            $vehicule->restore();
            $vehicule->forceFill(['deleted_card_recoverable' => null])->save();
            $vehicule->carteRoses()->withTrashed()->restore();
            $plaque->restore();
        });

        return ['message' => 'Véhicule, plaque et cartes roses restaurés. Les stocks ont été réajustés.', 'data' => null];
    }

    public function forceDeleteVehicle(int $id): array
    {
        DB::transaction(function () use ($id) {
            $vehicule = $this->visibleVehiclesQuery()
                ->onlyTrashed()
                ->lockForUpdate()
                ->findOrFail($id);
            //$vehicule->carteRoses()->withTrashed()->get()->each(fn (CarteRose $card) => $card->forceDelete());
            //Plaque::withTrashed()->whereKey($vehicule->plaque_id)->forceDelete();
            //$vehicule->forceDelete();
        });
        return ['message' => 'La suppression définitive est indisponible pour l\'instant.', 'data' => null];
        return ['message' => 'Le véhicule et ses documents ont été supprimés définitivement.', 'data' => null];
    }

    private function lockStock(?int $postId, string $productName): PostProduit
    {
        $stock = PostProduit::query()
            ->where('post_travail_id', $postId)
            ->whereHas('produit', fn ($query) => $query
                ->whereRaw('LOWER(TRIM(libele)) = ?', [$productName]))
            ->lockForUpdate()
            ->first();

        if (! $stock) {
            throw ValidationException::withMessages(['stock' => "Le stock de {$productName} de ce poste est introuvable."]);
        }

        return $stock;
    }

    private function visibleVehiclesQuery(): Builder
    {
        $query = Vehicule::query();
        if ($postId = CurrentPostTravail::id()) {
            return $query->where('post_travail_id', $postId);
        }

        abort_unless(CurrentPostTravail::isGlobal() && Auth::user()?->hasRole('admin'), 403);

        return $query;
    }

    public function edit(int $id): array
    {
        $vehicule = Vehicule::with(['proprietaire', 'plaque', 'carteRoses'])->findOrFail($id);

        return [
            'message' => 'Données du véhicule chargées.',
            'data' => $vehicule,
        ];
    }

    public function update(int $id, Request $request): array
    {
        $vehicule = Vehicule::with(['plaque', 'carteRoses'])->findOrFail($id);

        $validated = $request->validate([
            'marque' => 'required|string|max:255',
            'type' => 'required|string|max:255',
            'couleur' => 'required|string|max:255',
            'usage' => 'required|string|max:255',
            'etat' => 'nullable|string|max:255',
            ...$this->vehicleYearRules(),
            'moteur' => 'nullable|string|max:255',
            'puissance' => 'nullable|string|max:255',
            'chassis' => 'nullable|string|max:255',
            'cartinspection' => 'nullable|string|max:255',
        ], [
            'an_fabrication.required_with' => 'L’année de fabrication est obligatoire si l’année de mise en circulation est renseignée.',
            'an_circulation.gte' => 'L’année de mise en circulation doit être supérieure ou égale à l’année de fabrication.',
        ]);

        DB::transaction(function () use ($vehicule, $validated) {
            $vehicule->update($validated);
        });

        return [
            'message' => 'Véhicule mis à jour avec succès.',
            'data' => $vehicule->fresh(['proprietaire', 'plaque', 'carteRoses', 'postTravail']),
        ];
    }

    public function transferOwnerForm(int $id): array
    {
        $vehicule = Vehicule::with('proprietaire')->findOrFail($id);
        $proprietaires = Propietaire::query()->orderBy('nom_complet')->orderBy('raison_sociale')->get();

        return [
            'message' => 'Données du formulaire de transfert chargées.',
            'data' => compact('vehicule', 'proprietaires'),
        ];
    }

    public function transferOwner(int $id, Request $request): array
    {
        $mode = $request->input('mode', 'existing');
        $request->merge(['mode' => $mode]);
        $request->validate(['mode' => ['required', Rule::in(['existing', 'new', 'update_current'])]]);

        $validated = match ($mode) {
            'existing' => $request->validate([
                'propietaire_id' => [
                    'required',
                    'integer',
                    Rule::exists('propietaires', 'id')->whereNull('deleted_at'),
                ],
            ]),
            'new' => $request->validate($this->ownerDetailsRules('nouveau_proprietaire', $request)),
            'update_current' => $request->validate($this->ownerDetailsRules('proprietaire', $request)),
        };

        if ($mode === 'update_current') {
            DB::transaction(function () use ($id, $validated) {
                $vehicule = Vehicule::query()->lockForUpdate()->findOrFail($id);
                $proprietaire = Propietaire::query()->findOrFail($vehicule->propietaire_id);
                $proprietaire->update($validated['proprietaire']);
            });

            return [
                'message' => 'Les informations du propriétaire actuel ont été mises à jour.',
                'data' => Vehicule::with(['proprietaire', 'plaque', 'carteRoses', 'postTravail'])->findOrFail($id),
            ];
        }

        $vehicule = DB::transaction(function () use ($id, $validated, $mode) {
            $vehicule = Vehicule::query()->lockForUpdate()->findOrFail($id);
            $nouveauProprietaire = $mode === 'new'
                ? Propietaire::query()->create($validated['nouveau_proprietaire'])
                : Propietaire::query()->findOrFail($validated['propietaire_id']);

            if ((int) $vehicule->propietaire_id === (int) $nouveauProprietaire->id) {
                throw ValidationException::withMessages([
                    'propietaire_id' => 'Ce propriétaire est déjà associé au véhicule.',
                ]);
            }

            $ancienProprietaire = Propietaire::withTrashed()->find($vehicule->propietaire_id);
            $this->recordOwnerHistory($vehicule, $ancienProprietaire, $nouveauProprietaire);

            $vehicule->update(['propietaire_id' => $nouveauProprietaire->id]);

            return $vehicule->fresh(['proprietaire', 'plaque', 'carteRoses', 'postTravail']);
        });

        return [
            'message' => 'Propriétaire du véhicule modifié. Le transfert a été ajouté à l’historique.',
            'data' => $vehicule,
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function ownerDetailsRules(string $prefix, Request $request): array
    {
        $typeField = $prefix.'.type';
        $isPerson = fn (): bool => $request->input($typeField) === 'Personne Physique';

        return [
            $typeField => ['required', 'string', Rule::in(['Entreprise', 'Personne Physique', 'Organisation', 'Autres'])],
            $prefix.'.nom_complet' => [Rule::requiredIf($isPerson), 'nullable', 'string', 'max:255'],
            $prefix.'.raison_sociale' => [Rule::requiredIf(fn () => ! $isPerson()), 'nullable', 'string', 'max:255'],
            $prefix.'.adresse_physique' => ['required', 'string', 'max:255'],
            $prefix.'.telephone' => ['required', 'string', 'max:255'],
            $prefix.'.impot' => [Rule::requiredIf(fn () => ! $isPerson()), 'nullable', 'string', 'max:255'],
        ];
    }

    public function ownerHistory(int $id): array
    {
        $vehicule = Vehicule::query()->findOrFail($id);
        $historique = $vehicule->historiqueProprietaires()
            ->with(['ancienProprietaire', 'nouveauProprietaire', 'utilisateur'])
            ->latest('transfere_le')
            ->paginate(15);

        return [
            'message' => 'Historique des propriétaires chargé.',
            'data' => compact('vehicule', 'historique'),
        ];
    }

    public function changePlaqueForm(int $id): array
    {
        $vehicule = Vehicule::with('plaque')->findOrFail($id);

        return [
            'message' => 'Données du formulaire de changement de plaque chargées.',
            'data' => compact('vehicule'),
        ];
    }

    public function changePlaque(int $id, Request $request): array
    {
        $request->merge(['code' => trim((string) $request->input('code'))]);
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:255', Rule::unique('plaques', 'code')],
            'ville' => ['nullable', 'string', 'max:255'],
            'serie' => ['nullable', 'string', 'max:255'],
        ], [
            'code.unique' => 'Cette plaque est déjà attribuée à un véhicule.',
        ]);

        $vehicule = DB::transaction(function () use ($id, $validated) {
            $vehicule = Vehicule::query()->lockForUpdate()->with('plaque')->findOrFail($id);
            $anciennePlaque = $vehicule->plaque;
            $post = PostTravail::query()->findOrFail($vehicule->post_travail_id);
            $stock = $this->lockRequiredStocks($post, ['plaque'])['plaque'];

            if (Plaque::query()->where('code', $validated['code'])->exists()) {
                throw ValidationException::withMessages([
                    'code' => 'Cette plaque est déjà attribuée à un véhicule.',
                ]);
            }

            $nouvellePlaque = Plaque::create([
                'post_travail_id' => $post->id,
                'code' => $validated['code'],
                'ville' => $validated['ville'] ?? $post->ville,
                'serie' => $validated['serie'] ?? null,
                'statut' => 'attribuee',
                'vehicule_id' => null,
                'date_attribution' => now()->toDateString(),
            ]);

            $vehicule->update([
                'plaque_id' => $nouvellePlaque->id,
                'immatriculation' => $nouvellePlaque->code,
            ]);
            $nouvellePlaque->update(['vehicule_id' => $vehicule->id]);
            $anciennePlaque?->update(['statut' => 'annulee']);
            $stock->decrement('quantite');

            return $vehicule->fresh(['proprietaire', 'plaque', 'carteRoses', 'postTravail']);
        });

        return [
            'message' => 'La plaque du véhicule a été remplacée.',
            'data' => $vehicule,
        ];
    }
}
