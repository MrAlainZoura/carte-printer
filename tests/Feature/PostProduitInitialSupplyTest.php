<?php

namespace Tests\Feature;

use App\Models\Approvisionnement;
use App\Models\PostProduit;
use App\Models\PostTravail;
use App\Models\Produit;
use App\Models\User;
use App\Services\PostProduitService;
use App\Support\CurrentPostTravail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class PostProduitInitialSupplyTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_product_assignment_with_positive_quantity_creates_confirmed_initial_supply(): void
    {
        [$post, $product, $user] = $this->setUpAssignment();

        $result = app(PostProduitService::class)->store($this->assignmentRequest($post, $product, $user, 12));

        $this->assertSame(12.0, (float) $result['data']->quantite);
        $this->assertDatabaseHas('approvisionnements', [
            'posttravail_id' => $post->id,
            'produit_id' => $product->id,
            'user_id' => $user->id,
            'receptionUser' => $user->id,
            'quantite' => 12,
            'confirm' => true,
            'origine' => 'Stock initial lors de l’affectation du produit',
            'deleted_at' => null,
        ]);
    }

    public function test_first_product_assignment_with_zero_quantity_does_not_create_supply(): void
    {
        [$post, $product, $user] = $this->setUpAssignment();

        app(PostProduitService::class)->store($this->assignmentRequest($post, $product, $user, 0));

        $this->assertDatabaseHas('post_produits', [
            'post_travail_id' => $post->id,
            'produit_id' => $product->id,
            'quantite' => 0,
        ]);
        $this->assertSame(0, Approvisionnement::query()->count());
    }

    private function setUpAssignment(): array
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

        return [$post, $product, $user];
    }

    private function assignmentRequest(PostTravail $post, Produit $product, User $user, int $quantity): Request
    {
        $request = Request::create('/post-produits', 'POST', [
            'post_travail_id' => $post->id,
            'produit_id' => $product->id,
            'quantite' => $quantity,
            'prix' => 0,
        ]);
        $request->setUserResolver(fn () => $user);

        return $request;
    }
}
