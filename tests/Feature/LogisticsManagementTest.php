<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\LogisticsRequest;
use App\Models\Outlet;
use App\Models\OutletOrder;
use App\Models\OutletStock;
use App\Models\OutletStockTransaction;
use App\Models\OutletStocktake;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogisticsManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_logistics_head_has_stock_access_but_no_master_data_access(): void
    {
        $head = User::factory()->create([
            'role' => 'Kepala Logistik',
            'is_active' => true,
        ]);

        $this->actingAs($head)
            ->get(route('categories.index'))->assertForbidden();
        $this->get(route('suppliers.index'))->assertForbidden();
        $this->get(route('products.index'))->assertForbidden();
        $this->get(route('stock-in.index'))->assertOk();
        $this->get(route('stock-out.index'))->assertOk();
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('categories.index'))
            ->assertDontSee(route('suppliers.index'))
            ->assertDontSee(route('products.index'));
        $this->get('/stock-adjustments')->assertNotFound();
        $this->get(route('reports.stock'))->assertOk();
        $this->get(route('reports.outlets'))->assertOk();
        $this->get(route('logistics-requests.create'))->assertOk();

        $this->get(route('reports.daily'))->assertForbidden();
        $this->get(route('warehouse.orders.index'))->assertOk();
        $this->get(route('warehouse.receipts.index'))
            ->assertForbidden();
        $this->get(route('orders.recap.index'))->assertForbidden();
    }

    public function test_logistics_request_is_scoped_and_never_changes_warehouse_stock(): void
    {
        $head = User::factory()->create(['role' => 'Kepala Logistik', 'is_active' => true]);
        $otherHead = User::factory()->create(['role' => 'Kepala Logistik', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'Admin Prolog', 'is_active' => true]);
        $manager = User::factory()->create(['role' => 'Manager', 'is_active' => true]);
        $supplier = Supplier::create(['name' => 'Supplier Tepung', 'whatsapp' => '08123456789']);
        $category = Category::create(['name' => 'Bahan uji']);
        $product = Product::create([
            'code' => 'REQ-001',
            'name' => 'Tepung',
            'category_id' => $category->id,
            'supplier_id' => $supplier->id,
            'unit' => 'kg',
            'stock' => 1,
            'minimum_stock' => 2,
            'is_active' => true,
        ]);

        $this->actingAs($head)
            ->post(route('logistics-requests.store'), [
                'product_id' => $product->id,
                'quantity' => 9,
                'reason' => 'Kebutuhan produksi.',
            ])
            ->assertRedirect(route('logistics-requests.index'));

        $request = LogisticsRequest::firstOrFail();
        $this->assertSame(1, $product->fresh()->stock);
        $this->assertDatabaseHas('logistics_requests', [
            'id' => $request->id,
            'requested_by' => $head->id,
            'product_id' => $product->id,
            'quantity' => 9,
            'unit' => 'kg',
            'status' => 'pending',
        ]);

        $this->actingAs($otherHead)
            ->get(route('logistics-requests.show', $request))
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('logistics-requests.index'))
            ->assertOk()
            ->assertSee($request->request_number)
            ->assertSee($head->name);

        $this->get(route('logistics-requests.show', $request))
            ->assertOk()
            ->assertSee('Hubungi Supplier via WhatsApp')
            ->assertSee('wa.me/628123456789')
            ->assertSee('text='.rawurlencode(
                "Halo Supplier Tepung,\n\n"
                ."Kami ingin mengajukan pemesanan Tepung sebanyak 9 kg untuk memenuhi kebutuhan persediaan gudang.\n\n"
                ."Adapun rincian pemesanan sebagai berikut:\n\n"
                ."- Nama Barang: Tepung\n"
                ."- Jumlah Pemesanan: 9 kg\n"
                ."- Nomor Permintaan: {$request->request_number}\n"
                .'- Alamat Pengiriman: '.config('app.warehouse_address')."\n\n"
                ."Kami mohon konfirmasi terkait ketersediaan barang dan estimasi waktu pengiriman ke alamat yang telah dicantumkan.\n\n"
                ."Apabila pesanan dapat dipenuhi, mohon diinformasikan agar proses pemesanan dapat segera ditindaklanjuti.\n\n"
                .'Terima kasih atas perhatian dan kerja samanya.'
            ));

        $this->actingAs($manager)
            ->get(route('logistics-requests.index'))
            ->assertForbidden();
        $this->get(route('logistics-requests.show', $request))
            ->assertForbidden();
        $this->patch(route('logistics-requests.status', $request), [
            'status' => 'processing',
        ])->assertForbidden();
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Permintaan Barang');

        $this->actingAs($admin);
        $this->patch(route('logistics-requests.status', $request), [
            'status' => 'processing',
            'admin_notes' => 'Sedang ditindaklanjuti.',
        ])->assertRedirect();
        $this->assertDatabaseHas('logistics_requests', [
            'id' => $request->id,
            'status' => 'processing',
            'processed_by' => $admin->id,
        ]);

        $this->actingAs($head)
            ->get(route('logistics-requests.show', $request))
            ->assertOk()
            ->assertSee('Sedang ditindaklanjuti.')
            ->assertDontSee('Hubungi Supplier via WhatsApp');
        $this->assertSame(1, $product->fresh()->stock);
    }

    public function test_logistics_request_only_accepts_products_at_or_below_warehouse_minimum(): void
    {
        $head = User::factory()->create(['role' => 'Kepala Logistik', 'is_active' => true]);
        $category = Category::create(['name' => 'Kategori stok minimum']);
        $lowStockProduct = Product::create([
            'code' => 'LOW-REQ-001',
            'name' => 'Barang menipis',
            'category_id' => $category->id,
            'unit' => 'pcs',
            'stock' => 2,
            'minimum_stock' => 5,
            'is_active' => true,
        ]);
        $safeProduct = Product::create([
            'code' => 'SAFE-REQ-001',
            'name' => 'Barang aman',
            'category_id' => $category->id,
            'unit' => 'pcs',
            'stock' => 8,
            'minimum_stock' => 5,
            'is_active' => true,
        ]);

        $this->actingAs($head)
            ->get(route('logistics-requests.create'))
            ->assertOk()
            ->assertSee('Barang menipis')
            ->assertDontSee('Barang aman');

        $this->post(route('logistics-requests.store'), [
            'product_id' => $safeProduct->id,
            'quantity' => 10,
            'reason' => 'Perlu pengisian ulang.',
        ])->assertSessionHasErrors('product_id');

        $this->assertDatabaseMissing('logistics_requests', ['product_id' => $safeProduct->id]);
        $this->assertSame(2, $lowStockProduct->fresh()->stock);
        $this->assertSame(8, $safeProduct->fresh()->stock);
    }

    public function test_logistics_request_can_submit_multiple_products_without_partial_creation(): void
    {
        $head = User::factory()->create(['role' => 'Kepala Logistik', 'is_active' => true]);
        $category = Category::create(['name' => 'Kategori permintaan banyak barang']);
        $firstProduct = Product::create([
            'code' => 'MULTI-REQ-001',
            'name' => 'Barang menipis pertama',
            'category_id' => $category->id,
            'unit' => 'pcs',
            'stock' => 1,
            'minimum_stock' => 5,
            'is_active' => true,
        ]);
        $secondProduct = Product::create([
            'code' => 'MULTI-REQ-002',
            'name' => 'Barang menipis kedua',
            'category_id' => $category->id,
            'unit' => 'dus',
            'stock' => 2,
            'minimum_stock' => 5,
            'is_active' => true,
        ]);
        $safeProduct = Product::create([
            'code' => 'MULTI-REQ-003',
            'name' => 'Barang dengan stok aman',
            'category_id' => $category->id,
            'unit' => 'pcs',
            'stock' => 8,
            'minimum_stock' => 5,
            'is_active' => true,
        ]);

        $this->actingAs($head)
            ->get(route('logistics-requests.create'))
            ->assertOk()
            ->assertSee('Tambah Barang')
            ->assertSee('items[0][product_id]', false);

        $this->post(route('logistics-requests.store'), [
            'items' => [
                ['product_id' => $firstProduct->id, 'quantity' => 10],
                ['product_id' => $secondProduct->id, 'quantity' => 20],
            ],
            'reason' => 'Kebutuhan persediaan gudang.',
        ])
            ->assertRedirect(route('logistics-requests.index'))
            ->assertSessionHas('success', '2 permintaan barang berhasil diajukan.');

        $requests = LogisticsRequest::orderBy('id')->get();
        $this->assertCount(2, $requests);
        $this->assertCount(2, $requests->pluck('request_number')->unique());
        $this->assertSame([$firstProduct->id, $secondProduct->id], $requests->pluck('product_id')->all());
        $this->assertSame([10, 20], $requests->pluck('quantity')->all());

        $this->post(route('logistics-requests.store'), [
            'items' => [
                ['product_id' => $firstProduct->id, 'quantity' => 10],
                ['product_id' => $safeProduct->id, 'quantity' => 20],
            ],
            'reason' => 'Permintaan tidak boleh dibuat sebagian.',
        ])->assertSessionHasErrors('items.1.product_id');

        $this->assertCount(2, LogisticsRequest::all());
        $this->assertSame(1, $firstProduct->fresh()->stock);
        $this->assertSame(2, $secondProduct->fresh()->stock);
        $this->assertSame(8, $safeProduct->fresh()->stock);
    }

    public function test_manager_recap_filters_and_shows_orders_from_all_outlets(): void
    {
        $manager = User::factory()->create(['role' => 'Manager', 'is_active' => true]);
        $category = Category::create(['name' => 'Bahan rekap']);
        $product = Product::create([
            'code' => 'RECAP-001',
            'name' => 'Mi kering',
            'category_id' => $category->id,
            'unit' => 'pak',
            'stock' => 10,
            'minimum_stock' => 1,
            'is_active' => true,
        ]);
        $firstOutlet = Outlet::create(['code' => 'REC-1', 'name' => 'MieTime Cikampek', 'is_active' => true]);
        $secondOutlet = Outlet::create(['code' => 'REC-2', 'name' => 'MieTime Karawang', 'is_active' => true]);
        $firstUser = User::factory()->create([
            'role' => 'User Outlet',
            'outlet_id' => $firstOutlet->id,
            'is_active' => true,
        ]);
        $secondUser = User::factory()->create([
            'role' => 'User Outlet',
            'outlet_id' => $secondOutlet->id,
            'is_active' => true,
        ]);
        $firstOrder = $this->makeOrder($firstOutlet, $firstUser, $product, 'ORD-REC-001');
        $this->makeOrder($secondOutlet, $secondUser, $product, 'ORD-REC-002');

        $response = $this->actingAs($manager)
            ->get(route('orders.recap.index', ['outlet_id' => $firstOutlet->id]))
            ->assertOk()
            ->assertSee('ORD-REC-001')
            ->assertSee('Mi kering')
            ->assertDontSee('ORD-REC-002');
        $this->assertSame(1, substr_count($response->getContent(), 'ORD-REC-001'));

        $this->get(route('orders.recap.show', $firstOrder))
            ->assertOk()
            ->assertSee('MieTime Cikampek')
            ->assertSee('Mi kering');

        $this->actingAs($firstUser)
            ->get(route('orders.recap.index'))
            ->assertForbidden();

        $this->get(route('outlet.orders.index'))
            ->assertOk()
            ->assertSee('ORD-REC-001')
            ->assertDontSee('ORD-REC-002');
    }

    public function test_outlet_stock_report_summarizes_and_filters_real_outlet_stocks(): void
    {
        $manager = User::factory()->create(['role' => 'Manager', 'is_active' => true]);
        $category = Category::create(['name' => 'Kategori stok outlet']);
        $product = Product::create([
            'code' => 'OUT-STOCK-001',
            'name' => 'Mi outlet',
            'category_id' => $category->id,
            'unit' => 'pak',
            'stock' => 20,
            'minimum_stock' => 3,
            'is_active' => true,
        ]);
        $lowOutlet = Outlet::create(['code' => 'OUT-LOW', 'name' => 'MieTime Cikampek', 'is_active' => true]);
        $safeOutlet = Outlet::create(['code' => 'OUT-SAFE', 'name' => 'MieTime Karawang', 'is_active' => true]);
        OutletStock::create(['outlet_id' => $lowOutlet->id, 'product_id' => $product->id, 'quantity' => 2]);
        OutletStock::create(['outlet_id' => $safeOutlet->id, 'product_id' => $product->id, 'quantity' => 5]);

        $this->actingAs($manager)
            ->get(route('reports.outlets'))
            ->assertOk()
            ->assertDontSee('Cetak Laporan')
            ->assertSee('Outlet Tercakup')
            ->assertSee('Baris Penerimaan')
            ->assertSee('MieTime Cikampek')
            ->assertSee('MieTime Karawang')
            ->assertSee('2 pak')
            ->assertSee('5 pak');

        $this->get(route('reports.outlets', ['search' => 'Cikampek']))
            ->assertOk()
            ->assertSee('MieTime Cikampek')
            ->assertDontSee('MieTime Karawang');

        $this->get(route('reports.outlets', ['status' => 'low']))
            ->assertOk()
            ->assertSee('MieTime Cikampek')
            ->assertDontSee('MieTime Karawang');

        $this->get(route('reports.outlets', ['status' => 'safe']))
            ->assertOk()
            ->assertSee('MieTime Karawang')
            ->assertDontSee('MieTime Cikampek');
    }

    public function test_outlet_stock_report_summarizes_period_movements_and_balance(): void
    {
        $manager = User::factory()->create(['role' => 'Manager', 'is_active' => true]);
        $user = User::factory()->create(['role' => 'User Outlet', 'is_active' => true]);
        $category = Category::create(['name' => 'Kategori laporan periode']);
        $product = Product::create([
            'code' => 'OUT-PERIOD-001',
            'name' => 'Produk laporan periode',
            'category_id' => $category->id,
            'unit' => 'pak',
            'stock' => 20,
            'minimum_stock' => 3,
            'is_active' => true,
        ]);
        $outlet = Outlet::create([
            'code' => 'OUT-PERIOD',
            'name' => 'MieTime Periode',
            'is_active' => true,
        ]);
        OutletStock::create([
            'outlet_id' => $outlet->id,
            'product_id' => $product->id,
            'quantity' => 6,
        ]);

        $startDate = today()->subDays(5)->toDateString();
        $endDate = today()->subDays(2)->toDateString();
        $transactions = [
            ['type' => 'receipt', 'quantity' => 10, 'stock_before' => 0, 'stock_after' => 10, 'day' => 1],
            ['type' => 'return', 'quantity' => 2, 'stock_before' => 10, 'stock_after' => 8, 'day' => 2],
            ['type' => 'stocktake', 'quantity' => 1, 'stock_before' => 8, 'stock_after' => 9, 'day' => 3],
            ['type' => 'return', 'quantity' => 3, 'stock_before' => 9, 'stock_after' => 6, 'day' => 4],
        ];
        foreach ($transactions as $index => $transaction) {
            OutletStockTransaction::create([
                'outlet_id' => $outlet->id,
                'product_id' => $product->id,
                'user_id' => $user->id,
                'type' => $transaction['type'],
                'quantity' => $transaction['quantity'],
                'stock_before' => $transaction['stock_before'],
                'stock_after' => $transaction['stock_after'],
                'source_type' => 'report_test',
                'source_id' => $index + 1,
                'transaction_date' => today()->subDays(5 - $transaction['day'])->setTime(10, 0),
            ]);
        }

        $stocktake = OutletStocktake::create([
            'outlet_id' => $outlet->id,
            'user_id' => $user->id,
            'stocktake_date' => $endDate,
        ]);
        $stocktake->items()->create([
            'product_id' => $product->id,
            'opening_stock' => 0,
            'received_quantity' => 10,
            'closing_stock' => 9,
            'used_quantity' => -1,
            'discrepancy' => 1,
        ]);

        $this->actingAs($manager)
            ->get(route('reports.outlets', [
                'search' => 'Periode',
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]))
            ->assertOk()
            ->assertSee('1</strong><small>Produk diterima', false)
            ->assertSee('1</strong><small>Produk dijemput logistik', false)
            ->assertSee('0 pak')
            ->assertSee('10 pak')
            ->assertSee('2 pak')
            ->assertSee('-1 pak')
            ->assertSee('9 pak')
            ->assertSee('1 pak');
    }

    private function makeOrder(Outlet $outlet, User $user, Product $product, string $number): OutletOrder
    {
        $order = OutletOrder::create([
            'order_number' => $number,
            'outlet_id' => $outlet->id,
            'user_id' => $user->id,
            'status' => 'requested',
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'requested_quantity' => 3,
        ]);

        return $order;
    }
}
