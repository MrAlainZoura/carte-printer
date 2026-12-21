<?php

namespace Tests\Feature;

use App\Models\PostTravail;
use App\Models\Produit;
use App\Models\User;
use App\Support\CurrentPostTravail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminOnlyDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_with_manage_permission_but_without_admin_role_cannot_delete_a_product(): void
    {
        $post = PostTravail::create([
            'libele' => 'Poste test',
            'actif' => true,
            'use_cdf' => true,
        ]);
        $product = Produit::create(['libele' => 'Produit test']);
        $permission = Permission::findOrCreate('produit.manage', 'web');
        $role = Role::findOrCreate('chef_poste', 'web');
        $role->givePermissionTo($permission);
        $user = User::factory()->create();
        $user->assignRole($role);

        $response = $this->actingAs($user)
            ->withSession([CurrentPostTravail::SESSION_POST_ID => $post->id])
            ->delete(route('produits.destroy', $product));

        $response->assertRedirect(route('dashboard'));

        $this->assertNull($product->fresh()->deleted_at);
    }
}
