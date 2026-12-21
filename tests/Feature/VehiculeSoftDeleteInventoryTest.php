<?php

namespace Tests\Feature;

use App\Models\CarteRose;
use App\Models\Plaque;
use App\Models\PostProduit;
use App\Models\PostTravail;
use App\Models\Produit;
use App\Models\Propietaire;
use App\Models\User;
use App\Models\Vehicule;
use App\Services\VehiculesService;
use App\Support\CurrentPostTravail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class VehiculeSoftDeleteInventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_archiving_and_restoring_a_recoverable_card_adjusts_both_stocks(): void
    {
        [$vehicle, $plaqueStock, $cardStock] = $this->createVehicleWithStocks();
        $service = new VehiculesService();

        $service->delete($vehicle->id, true);

        $this->assertSame(6.0, (float) $plaqueStock->fresh()->quantite);
        $this->assertSame(4.0, (float) $cardStock->fresh()->quantite);
        $this->assertNotNull($vehicle->fresh()->deleted_at);
        $this->assertTrue($vehicle->fresh()->deleted_card_recoverable);
        $this->assertSoftDeleted('plaques', ['id' => $vehicle->plaque_id]);
        $this->assertSoftDeleted('carte_roses', ['vehicule_id' => $vehicle->id]);

        $service->restoreDeletedVehicle($vehicle->id);

        $this->assertSame(5.0, (float) $plaqueStock->fresh()->quantite);
        $this->assertSame(3.0, (float) $cardStock->fresh()->quantite);
        $this->assertNull($vehicle->fresh()->deleted_at);
        $this->assertNull($vehicle->fresh()->deleted_card_recoverable);
        $this->assertNull(Plaque::withTrashed()->findOrFail($vehicle->plaque_id)->deleted_at);
        $this->assertNull(CarteRose::withTrashed()->where('vehicule_id', $vehicle->id)->firstOrFail()->deleted_at);
    }

    public function test_restoring_a_nonrecoverable_card_does_not_change_card_stock(): void
    {
        [$vehicle, $plaqueStock, $cardStock] = $this->createVehicleWithStocks();
        $service = new VehiculesService();

        $service->delete($vehicle->id, false);

        $this->assertSame(6.0, (float) $plaqueStock->fresh()->quantite);
        $this->assertSame(3.0, (float) $cardStock->fresh()->quantite);
        $this->assertFalse($vehicle->fresh()->deleted_card_recoverable);

        $service->restoreDeletedVehicle($vehicle->id);

        $this->assertSame(5.0, (float) $plaqueStock->fresh()->quantite);
        $this->assertSame(3.0, (float) $cardStock->fresh()->quantite);
    }

    public function test_force_delete_removes_archived_vehicle_and_documents(): void
    {
        [$vehicle] = $this->createVehicleWithStocks();
        $service = new VehiculesService();
        $service->delete($vehicle->id, false);
        $plaqueId = $vehicle->plaque_id;

        $service->forceDeleteVehicle($vehicle->id);

        $this->assertDatabaseMissing('vehicules', ['id' => $vehicle->id]);
        $this->assertDatabaseMissing('plaques', ['id' => $plaqueId]);
        $this->assertDatabaseMissing('carte_roses', ['vehicule_id' => $vehicle->id]);
    }

    private function createVehicleWithStocks(): array
    {
        $post = PostTravail::create(['libele' => 'Poste test', 'actif' => true, 'use_cdf' => true]);
        $user = User::create(['name' => 'Agent test', 'email' => 'agent@example.test', 'password' => 'password']);
        Auth::login($user);
        CurrentPostTravail::set($post->id);

        $owner = Propietaire::create(['type' => 'Personne Physique', 'nom_complet' => 'Propriétaire test']);
        $vehicle = Vehicule::create([
            'propietaire_id' => $owner->id,
            'post_travail_id' => $post->id,
            'user_id' => $user->id,
            'marque' => 'Marque',
            'type' => 'Type',
            'couleur' => 'Bleu',
            'immatriculation' => 'TEST-001',
            'usage' => 'Privé',
        ]);
        $plaque = Plaque::create([
            'post_travail_id' => $post->id,
            'vehicule_id' => $vehicle->id,
            'code' => 'TEST-001',
            'statut' => 'attribuee',
        ]);
        $vehicle->update(['plaque_id' => $plaque->id]);
        CarteRose::create([
            'post_travail_id' => $post->id,
            'vehicule_id' => $vehicle->id,
            'libele' => 'Carte Rose',
            'numero' => 'CARD-001',
        ]);

        $plaqueProduct = Produit::create(['libele' => 'Plaque']);
        $cardProduct = Produit::create(['libele' => 'Carte rose']);
        $plaqueStock = PostProduit::create([
            'post_travail_id' => $post->id,
            'produit_id' => $plaqueProduct->id,
            'quantite' => 5,
        ]);
        $cardStock = PostProduit::create([
            'post_travail_id' => $post->id,
            'produit_id' => $cardProduct->id,
            'quantite' => 3,
        ]);

        return [$vehicle, $plaqueStock, $cardStock];
    }
}
