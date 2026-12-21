<?php

namespace Tests\Feature;

use App\Models\Approvisionnement;
use App\Models\PostProduit;
use App\Models\PostTravail;
use App\Models\Produit;
use App\Models\User;
use App\Services\ApprovisionnementService;
use App\Support\CurrentPostTravail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ApprovisionnementDeletionStockTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_stock_is_removed_and_the_unmatched_quantity_remains_in_supply(): void
    {
        [$supply, $stock] = $this->createConfirmedSupply(8, 5);

        $result = app(ApprovisionnementService::class)->delete($supply->id);

        $this->assertFalse($result['deleted']);
        $this->assertStringContainsString('conservée dans l’approvisionnement', $result['message']);
        $this->assertSame(0.0, (float) $stock->fresh()->quantite);
        $this->assertSame(3.0, (float) $supply->fresh()->quantite);
        $this->assertNull($supply->fresh()->deleted_at);
    }

    public function test_supply_is_soft_deleted_when_stock_covers_the_full_quantity(): void
    {
        [$supply, $stock] = $this->createConfirmedSupply(5, 8);

        $result = app(ApprovisionnementService::class)->delete($supply->id);

        $this->assertTrue($result['deleted']);
        $this->assertSame(3.0, (float) $stock->fresh()->quantite);
        $this->assertNotNull($supply->fresh()->deleted_at);
    }

    private function createConfirmedSupply(int $supplyQuantity, int $stockQuantity): array
    {
        $post = PostTravail::create(['libele' => 'Poste test', 'actif' => true, 'use_cdf' => true]);
        $product = Produit::create(['libele' => 'Produit test']);
        $user = User::create([
            'name' => 'Agent test',
            'email' => 'agent@example.test',
            'password' => 'password',
        ]);
        Auth::login($user);
        CurrentPostTravail::set($post->id);

        $stock = PostProduit::create([
            'post_travail_id' => $post->id,
            'produit_id' => $product->id,
            'quantite' => $stockQuantity,
        ]);
        $supply = Approvisionnement::create([
            'user_id' => $user->id,
            'posttravail_id' => $post->id,
            'produit_id' => $product->id,
            'quantite' => $supplyQuantity,
            'confirm' => true,
            'receptionUser' => $user->id,
            'origine' => 'Test',
        ]);

        return [$supply, $stock];
    }
}
