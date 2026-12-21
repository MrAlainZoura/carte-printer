<?php

namespace Tests\Feature;

use App\Models\Propietaire;
use App\Services\VehiculesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VehiculeYearValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_vehicle_store_rejects_circulation_year_before_manufacturing_year(): void
    {
        $owner = Propietaire::create([
            'type' => 'Personne Physique',
            'nom_complet' => 'Propriétaire test',
        ]);
        $request = Request::create('/vehicules', 'POST', [
            'marque' => 'Marque',
            'type' => 'Type',
            'couleur' => 'Bleu',
            'immatriculation' => 'TEST-2026',
            'usage' => 'Privé',
            'an_fabrication' => 2022,
            'an_circulation' => 2021,
            'creer_proprietaire' => '0',
            'propietaire_id' => $owner->id,
        ]);

        try {
            app(VehiculesService::class)->store($request);
            $this->fail('Une année de circulation antérieure à la fabrication doit être rejetée.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('an_circulation', $exception->errors());
            $this->assertSame(
                'L’année de mise en circulation doit être supérieure ou égale à l’année de fabrication.',
                $exception->errors()['an_circulation'][0]
            );
        }
    }
}
