<?php

namespace Tests\Feature;

use App\Models\MasterDataActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_data_crud_is_logged_with_actor_role_and_timestamp(): void
    {
        $user = User::factory()->create([
            'name' => 'Admin Audit',
            'username' => 'admin-audit',
            'role' => 'Admin Prolog',
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->post(route('categories.store'), [
                'name' => 'Bahan Awal',
                'description' => 'Deskripsi awal',
            ])
            ->assertRedirect(route('categories.index'));
        $category = \App\Models\Category::where('name', 'Bahan Awal')->firstOrFail();

        $this->put(route('categories.update', $category), [
            'name' => 'Bahan Update',
            'description' => 'Deskripsi update',
        ])->assertRedirect(route('categories.index'));

        $this->post(route('suppliers.store'), [
            'name' => 'Supplier Awal',
            'company_name' => 'Perusahaan Awal',
        ])->assertRedirect(route('suppliers.index'));
        $supplier = \App\Models\Supplier::where('name', 'Supplier Awal')->firstOrFail();

        $this->put(route('suppliers.update', $supplier), [
            'name' => 'Supplier Update',
            'company_name' => 'Perusahaan Update',
        ])->assertRedirect(route('suppliers.index'));

        $this->post(route('products.store'), [
            'code' => 'AUDIT-001',
            'name' => 'Produk Awal',
            'category_id' => $category->id,
            'supplier_id' => $supplier->id,
            'unit' => 'pcs',
            'stock' => 0,
            'minimum_stock' => 0,
            'description' => 'Produk untuk uji audit',
            'is_active' => true,
        ])->assertRedirect(route('products.index'));
        $product = \App\Models\Product::where('code', 'AUDIT-001')->firstOrFail();

        $this->put(route('products.update', $product), [
            'code' => 'AUDIT-001',
            'name' => 'Produk Update',
            'category_id' => $category->id,
            'supplier_id' => $supplier->id,
            'unit' => 'box',
            'minimum_stock' => 1,
            'description' => 'Deskripsi update',
            'is_active' => true,
        ])->assertRedirect(route('products.index'));

        $this->delete(route('products.destroy', $product))
            ->assertRedirect(route('products.index'));
        $this->delete(route('categories.destroy', $category))
            ->assertRedirect(route('categories.index'));
        $this->delete(route('suppliers.destroy', $supplier))
            ->assertRedirect(route('suppliers.index'));

        $this->assertSame(9, MasterDataActivity::count());
        $activity = MasterDataActivity::where('entity_type', 'category')
            ->where('action', 'updated')
            ->firstOrFail();
        $this->assertSame($user->id, $activity->actor_id);
        $this->assertSame('Admin Audit', $activity->actor_name);
        $this->assertSame('admin-audit', $activity->actor_username);
        $this->assertSame('Admin Prolog', $activity->actor_role);
        $this->assertNotNull($activity->created_at);
        $this->assertSame('Bahan Awal', $activity->changes['name']['old']);
        $this->assertSame('Bahan Update', $activity->changes['name']['new']);

        $this->get(route('master-data-activities.index'))
            ->assertOk()
            ->assertSee('Admin Audit')
            ->assertSee('@admin-audit')
            ->assertSee('Admin Prolog')
            ->assertSee('Bahan Update');
    }

    public function test_logistics_head_cannot_view_master_data_activity_history(): void
    {
        $head = User::factory()->create([
            'role' => 'Kepala Logistik',
            'is_active' => true,
        ]);

        $this->actingAs($head)
            ->get(route('master-data-activities.index'))
            ->assertForbidden();
    }
}
