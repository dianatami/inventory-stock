<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Outlet;
use App\Models\OutletOrder;
use App\Models\OutletReceipt;
use App\Models\OutletReturn;
use App\Models\OutletStock;
use App\Models\OutletStockTransaction;
use App\Models\OutletStocktake;
use App\Models\Product;
use App\Models\SystemNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OutletWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_receipt_stocktake_and_return_update_stocks_once(): void
    {
        Storage::fake('local');
        [$manager, $outletUser, $outlet, $product] = $this->makeInventory();
        $admin = User::factory()->create([
            'username' => 'workflow-admin',
            'role' => 'Admin Prolog',
            'is_active' => true,
        ]);
        $logisticsHead = User::factory()->create([
            'username' => 'workflow-logistics-head',
            'role' => 'Kepala Logistik',
            'is_active' => true,
        ]);

        $this->actingAs($outletUser)
            ->get(route('outlet.dashboard'))
            ->assertOk()
            ->assertSee($outlet->name)
            ->assertSee('RINGKASAN OPERASIONAL OUTLET')
            ->assertSee('Kondisi Persediaan Outlet')
            ->assertSee('Status Pemesanan')
            ->assertSee('Aktivitas Terbaru Outlet');

        $this->actingAs($outletUser)
            ->post(route('outlet.orders.store'), [
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 6],
                ],
            ])
            ->assertRedirect(route('outlet.orders.index'));

        $order = OutletOrder::with('items')->firstOrFail();
        $orderItem = $order->items->firstOrFail();
        $this->assertDatabaseHas('system_notifications', [
            'event_key' => 'order-request:'.$order->id,
            'category' => 'purchase_order',
            'reference_number' => $order->order_number,
        ]);
        $this->assertSame(
            ['Admin Prolog'],
            SystemNotification::where('event_key', 'order-request:'.$order->id)->firstOrFail()->audience
        );

        $this->actingAs($manager)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('data-order-notification', false);
        $this->getJson(route('notifications.feed'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
        $this->get(route('warehouse.orders.index'))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertDontSee('Setujui Pesanan');
        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-order-notification', false)
            ->assertSee($outlet->name);

        $this->actingAs($manager)
            ->patch(route('warehouse.orders.review', $order), [
                'decision' => 'approve',
                'approved' => [$orderItem->id => 5],
            ])->assertForbidden();

        $this->actingAs($admin)
            ->patch(route('warehouse.orders.review', $order), [
                'decision' => 'approve',
                'approved' => [$orderItem->id => 5],
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame(
            ['Kepala Logistik'],
            SystemNotification::where('event_key', 'order-review:'.$order->id)->firstOrFail()->audience
        );
        $this->actingAs($admin)
            ->post(route('warehouse.orders.dispatch', $order), ['driver_name' => 'Budi Santoso'])
            ->assertForbidden();

        $this->actingAs($manager)
            ->post(route('warehouse.orders.dispatch', $order), ['driver_name' => 'Budi Santoso'])
            ->assertForbidden();
        $this->actingAs($logisticsHead)
            ->getJson(route('notifications.feed'))
            ->assertOk()
            ->assertJsonFragment(['category' => 'purchase_order', 'reference_number' => $order->order_number])
            ->assertJsonPath('items.0.approved_order', true)
            ->assertJsonPath('items.0.read', false);
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-approved-order-notification', false)
            ->assertSee('Pesanan outlet telah disetujui');
        $this->get(route('warehouse.orders.index'))
            ->assertOk()
            ->assertSee('Kirim Barang')
            ->assertSee('name="vehicle_name"', false);
        $this->post(route('warehouse.orders.dispatch', $order), [
            'driver_name' => 'Budi Santoso',
            'vehicle_name' => 'Truk B 1234 XYZ',
        ])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('outlet_orders', [
            'id' => $order->id,
            'driver_name' => 'Budi Santoso',
            'vehicle_name' => 'Truk B 1234 XYZ',
        ]);
        $this->assertDatabaseHas('system_notifications', [
            'event_key' => 'order-dispatch:'.$order->id,
            'category' => 'distribution',
        ]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 15]);
        $this->assertDatabaseHas('stock_mutations', [
            'product_id' => $product->id,
            'outlet_order_item_id' => $orderItem->id,
            'quantity' => 5,
            'from_location' => 'Gudang',
            'to_location' => $outlet->name,
        ]);
        $this->assertDatabaseHas('workflow_status_histories', [
            'subject_type' => OutletOrder::class,
            'subject_id' => $order->id,
            'from_status' => 'approved',
            'to_status' => 'dispatched',
            'user_id' => $logisticsHead->id,
            'quantity' => 5,
        ]);
        $this->assertDatabaseCount('stock_mutations', 1);
        $this->get(route('distributions.index'))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee('Distribusi Barang')
            ->assertSee('Dalam pengiriman')
            ->assertSee('Lihat detail');
        $this->get(route('warehouse.orders.index'))
            ->assertOk()
            ->assertSee('Cetak Surat Jalan');
        $this->get(route('stock-mutations.index'))
            ->assertOk()
            ->assertSee('Riwayat Distribusi')
            ->assertSee($order->order_number);
        $this->get(route('distributions.waybill', $order))
            ->assertOk()
            ->assertSee('SURAT JALAN')
            ->assertSee('Budi Santoso')
            ->assertSee('Truk B 1234 XYZ')
            ->assertSee('PENERIMA')
            ->assertSee($outlet->name)
            ->assertSee('size:A4')
            ->assertSee('ASAL GUDANG')
            ->assertSee('DISIAPKAN OLEH')
            ->assertSee('KENDARAAN')
            ->assertSee('PENERIMA')
            ->assertSee('KATEGORI')
            ->assertSee('ORDER')
            ->assertSee('KIRIM')
            ->assertSee('TERIMA')
            ->assertSee('Bahan uji');
        $this->assertDatabaseCount('outlet_stocks', 0);

        $this->post(route('warehouse.orders.dispatch', $order))
            ->assertSessionHasErrors('order');
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 15]);
        $this->assertDatabaseCount('stock_mutations', 1);

        $this->actingAs($outletUser)
            ->post(route('outlet.orders.receipt', $order), [
                'received' => [$orderItem->id => 4],
                'damaged' => [$orderItem->id => 1],
                'short' => [$orderItem->id => 1],
            ])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('system_notifications', [
            'event_key' => 'receipt-submitted:'.$order->id,
            'category' => 'distribution',
        ]);
        $this->assertSame(
            ['Admin Prolog'],
            SystemNotification::where('event_key', 'receipt-submitted:'.$order->id)->firstOrFail()->audience
        );

        $receipt = OutletReceipt::with('items')->firstOrFail();
        $receiptItem = $receipt->items->firstOrFail();
        $this->assertSame(1, $receiptItem->damaged_quantity);
        $this->assertSame(1, $receiptItem->short_quantity);
        $this->assertDatabaseCount('outlet_stocks', 0);
        $this->actingAs($manager)
            ->post(route('warehouse.receipts.validate', $receipt), [
                'validated' => [$receiptItem->id => 3],
            ])
            ->assertForbidden();
        $this->get(route('warehouse.receipts.index'))
            ->assertOk()
            ->assertSee('Penerimaan Outlet')
            ->assertDontSee('name="validated[', false);
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('warehouse.receipts.index'), false);
        $this->actingAs($admin)
            ->get(route('warehouse.receipts.index'))
            ->assertOk()
            ->assertSee('Konfirmasi Distribusi');
        $this->actingAs($logisticsHead)
            ->get(route('warehouse.receipts.index'))
            ->assertForbidden();
        $this->post(route('warehouse.receipts.validate', $receipt), [
            'validated' => [$receiptItem->id => 3],
        ])->assertForbidden();
        $this->actingAs($admin);
        $this->post(route('warehouse.receipts.validate', $receipt), [
            'validated' => [$receiptItem->id => 3],
        ])
            ->assertSessionHasNoErrors();
        $this->assertSame(
            ['Admin Prolog'],
            SystemNotification::where('event_key', 'receipt-validated:'.$receipt->id)->firstOrFail()->audience
        );
        $this->actingAs($admin)
            ->post(route('warehouse.receipts.validate', $receipt), [
                'validated' => [$receiptItem->id => 3],
            ])
            ->assertSessionHasErrors('receipt');
        $this->assertDatabaseHas('system_notifications', [
            'event_key' => 'receipt-validated:'.$receipt->id,
            'category' => 'distribution',
        ]);
        $this->assertDatabaseHas('outlet_stocks', [
            'outlet_id' => $outlet->id,
            'product_id' => $product->id,
            'quantity' => 3,
        ]);

        $this->post(route('warehouse.receipts.validate', $receipt), [
            'validated' => [$receiptItem->id => 3],
        ])->assertSessionHasErrors('receipt');
        $this->assertDatabaseHas('outlet_stocks', [
            'outlet_id' => $outlet->id,
            'product_id' => $product->id,
            'quantity' => 3,
        ]);

        $date = today()->toDateString();
        $this->actingAs($outletUser)
            ->post(route('outlet.stocktake.store'), [
                'stocktake_date' => $date,
                'items' => [$product->id => 2],
            ])
            ->assertRedirect(route('outlet.stocktake', ['date' => $date]));

        $this->assertDatabaseHas('outlet_stocktake_items', [
            'product_id' => $product->id,
            'opening_stock' => 0,
            'received_quantity' => 3,
            'closing_stock' => 2,
            'used_quantity' => 1,
            'discrepancy' => 0,
        ]);

        $this->actingAs($outletUser)
            ->get(route('outlet.returns.create'))
            ->assertOk()
            ->assertSee('Pilih kondisi')
            ->assertDontSee('Alasan retur')
            ->assertSee('data-searchable="false"', false)
            ->assertSee('name="evidence"', false);

        $this->post(route('outlet.returns.store'), [
            'receipt_id' => $receipt->id,
            'items' => [$receiptItem->id => 1],
            'conditions' => [$receiptItem->id => 'packaging'],
            'evidence' => UploadedFile::fake()->create('bukti.txt', 1, 'text/plain'),
        ])->assertSessionHasErrors('evidence');
        $this->assertDatabaseCount('outlet_returns', 0);

        $this->post(route('outlet.returns.store'), [
            'receipt_id' => $receipt->id,
            'items' => [$receiptItem->id => 1],
            'conditions' => [$receiptItem->id => 'packaging'],
            'evidence' => UploadedFile::fake()->image('bukti-besar.jpg')->size(5121),
        ])->assertSessionHasErrors('evidence');
        $this->assertDatabaseCount('outlet_returns', 0);

        $this->post(route('outlet.returns.store'), [
            'receipt_id' => $receipt->id,
            'items' => [$receiptItem->id => 1],
            'conditions' => [$receiptItem->id => 'packaging'],
            'evidence' => UploadedFile::fake()->image('bukti-retur.jpg'),
        ])->assertRedirect(route('outlet.returns.index'));

        $return = OutletReturn::with('items')->firstOrFail();
        Storage::disk('local')->assertExists($return->evidence_path);
        $this->actingAs($outletUser)
            ->get(route('outlet.returns.index'))
            ->assertSee(route('outlet.returns.evidence', $return), false)
            ->assertDontSee('Alasan:');
        $this->get(route('outlet.returns.evidence', $return))->assertOk();
        $this->assertDatabaseHas('system_notifications', [
            'event_key' => 'return-request:'.$return->id,
            'category' => 'return',
        ]);
        $this->assertDatabaseHas('outlet_returns', [
            'id' => $return->id,
            'reason' => null,
        ]);
        $returnItem = $return->items->firstOrFail();
        $this->actingAs($logisticsHead)
            ->get(route('warehouse.returns.index'))
            ->assertSee(route('warehouse.returns.evidence', $return), false);
        $this->get(route('warehouse.returns.evidence', $return))->assertOk();
        $this->actingAs($manager)
            ->patch(route('warehouse.returns.review', $return), [
                'decision' => 'approve',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 15]);
        $this->assertDatabaseHas('outlet_stocks', [
            'outlet_id' => $outlet->id,
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        $this->actingAs($outletUser)
            ->get(route('outlet.returns.index'))
            ->assertOk()
            ->assertSee('Disetujui, menunggu penjemputan logistik')
            ->assertDontSee('Kirim Barang Retur');
        $this->post('/outlet/returns/'.$return->id.'/dispatch')->assertNotFound();

        $this->actingAs($admin)
            ->post(route('warehouse.returns.pickup', $return))
            ->assertForbidden();
        $this->actingAs($logisticsHead)
            ->get(route('warehouse.returns.index'))
            ->assertOk()
            ->assertSee('Catat Penjemputan Retur');
        $this->post(route('warehouse.returns.pickup', $return))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('system_notifications', [
            'event_key' => 'return-pickup:'.$return->id,
            'category' => 'return',
        ]);
        $this->assertDatabaseHas('outlet_returns', [
            'id' => $return->id,
            'status' => 'dispatched',
            'dispatched_by' => $logisticsHead->id,
        ]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 15]);
        $this->assertDatabaseHas('outlet_stocks', [
            'outlet_id' => $outlet->id,
            'product_id' => $product->id,
            'quantity' => 1,
        ]);
        $this->post(route('warehouse.returns.pickup', $return))
            ->assertSessionHasErrors('return');

        $this->actingAs($admin)
            ->get(route('warehouse.returns.index'))
            ->assertSee(route('warehouse.returns.evidence', $return), false);
        $this->get(route('warehouse.returns.evidence', $return))->assertOk();
        $this->actingAs($manager);
        $this->post(route('warehouse.returns.verify', $return), [
            'verified' => [$returnItem->id => 1],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('system_notifications', [
            'event_key' => 'return-verified:'.$return->id,
            'category' => 'return',
        ]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 16]);
        $this->assertDatabaseHas('outlet_stocks', [
            'outlet_id' => $outlet->id,
            'product_id' => $product->id,
            'quantity' => 1,
        ]);
        $this->assertDatabaseHas('workflow_status_histories', [
            'subject_type' => OutletReturn::class,
            'subject_id' => $return->id,
            'from_status' => 'dispatched',
            'to_status' => 'verified',
            'user_id' => $manager->id,
            'quantity' => 1,
        ]);

        $this->post(route('warehouse.returns.verify', $return), [
            'verified' => [$returnItem->id => 1],
        ])->assertSessionHasErrors('verified');
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 16]);
        $this->assertDatabaseHas('outlet_stocks', [
            'outlet_id' => $outlet->id,
            'product_id' => $product->id,
            'quantity' => 1,
        ]);
    }

    public function test_stocktake_does_not_count_picked_up_returns_as_usage(): void
    {
        [, $outletUser, $outlet, $product] = $this->makeInventory();
        $previousDate = today()->subDay()->toDateString();
        $previousStocktake = OutletStocktake::create([
            'outlet_id' => $outlet->id,
            'user_id' => $outletUser->id,
            'stocktake_date' => $previousDate,
        ]);
        $previousStocktake->items()->create([
            'product_id' => $product->id,
            'opening_stock' => 0,
            'received_quantity' => 10,
            'closing_stock' => 8,
            'used_quantity' => 2,
            'discrepancy' => 0,
        ]);
        OutletStock::create([
            'outlet_id' => $outlet->id,
            'product_id' => $product->id,
            'quantity' => 6,
        ]);
        OutletStockTransaction::create([
            'outlet_id' => $outlet->id,
            'product_id' => $product->id,
            'user_id' => $outletUser->id,
            'type' => 'return',
            'quantity' => 2,
            'stock_before' => 8,
            'stock_after' => 6,
            'source_type' => 'return_dispatch_item',
            'source_id' => 1001,
            'transaction_date' => now(),
        ]);

        $date = today()->toDateString();
        $this->actingAs($outletUser)
            ->post(route('outlet.stocktake.store'), [
                'stocktake_date' => $date,
                'items' => [$product->id => 4],
            ])
            ->assertRedirect(route('outlet.stocktake', ['date' => $date]));

        $this->assertDatabaseHas('outlet_stocktake_items', [
            'product_id' => $product->id,
            'opening_stock' => 8,
            'received_quantity' => 0,
            'closing_stock' => 4,
            'used_quantity' => 2,
            'discrepancy' => 0,
        ]);
    }

    public function test_outlet_dashboard_only_summarizes_the_signed_in_outlet_stock(): void
    {
        [, $outletUser, $outlet, $product] = $this->makeInventory();
        OutletStock::create([
            'outlet_id' => $outlet->id,
            'product_id' => $product->id,
            'quantity' => 1,
        ]);

        $otherOutlet = Outlet::create([
            'code' => 'OTHER-OUTLET',
            'name' => 'Outlet Lain',
            'is_active' => true,
        ]);
        $otherProduct = Product::create([
            'code' => 'OTHER-PRODUCT',
            'name' => 'Produk Outlet Lain',
            'category_id' => $product->category_id,
            'unit' => 'pcs',
            'stock' => 20,
            'minimum_stock' => 5,
            'is_active' => true,
        ]);
        OutletStock::create([
            'outlet_id' => $otherOutlet->id,
            'product_id' => $otherProduct->id,
            'quantity' => 0,
        ]);

        $this->actingAs($outletUser)
            ->get(route('outlet.dashboard'))
            ->assertOk()
            ->assertSee('Produk Uji')
            ->assertDontSee('Produk Outlet Lain')
            ->assertSee('Total Stok Outlet')
            ->assertSee('Unit tersedia');
    }

    public function test_rejected_orders_and_overstock_requests_do_not_change_warehouse_stock(): void
    {
        [$manager, $outletUser, , $product] = $this->makeInventory();
        $admin = User::factory()->create([
            'username' => 'workflow-admin-reject',
            'role' => 'Admin Prolog',
            'is_active' => true,
        ]);

        $this->actingAs($outletUser)
            ->post(route('outlet.orders.store'), [
                'items' => [['product_id' => $product->id, 'quantity' => 21]],
            ])
            ->assertSessionHasErrors('items');
        $this->assertDatabaseCount('outlet_orders', 0);

        $this->post(route('outlet.orders.store'), [
            'items' => [['product_id' => $product->id, 'quantity' => 6]],
        ])->assertRedirect(route('outlet.orders.index'));
        $order = OutletOrder::firstOrFail();

        $this->actingAs($admin)
            ->patch(route('warehouse.orders.review', $order), [
                'decision' => 'reject',
                'decision_notes' => 'Stok dialokasikan untuk kebutuhan lain.',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 20]);
        $this->assertDatabaseCount('stock_transactions', 0);
        $this->assertDatabaseHas('outlet_orders', ['id' => $order->id, 'status' => 'rejected']);
    }

    public function test_outlet_login_redirects_to_its_own_portal_and_is_not_a_warehouse_user(): void
    {
        [, $outletUser] = $this->makeInventory();

        $this->post(route('login.process'), [
            'username' => $outletUser->username,
            'password' => 'OutletPass123!',
        ])->assertRedirect(route('outlet.dashboard'));

        $this->actingAs($outletUser)
            ->get(route('dashboard'))
            ->assertForbidden();

        $this->get(route('users.index'))->assertForbidden();

        $this->actingAs($outletUser);
        foreach ([
            'outlet.stocks.index',
            'outlet.orders.create',
            'outlet.returns.create',
            'outlet.stocktake',
            'outlet.usage.index',
        ] as $routeName) {
            $this->get(route($routeName))->assertOk();
        }
        $this->get(route('notifications.low-stock'))->assertForbidden();
        $this->getJson(route('notifications.feed'))->assertForbidden();
    }

    private function makeInventory(): array
    {
        $manager = User::factory()->create([
            'username' => 'workflow-manager',
            'role' => 'Manager',
            'is_active' => true,
        ]);
        $outlet = Outlet::create([
            'code' => 'TEST-OUTLET',
            'name' => 'Outlet Uji',
            'is_active' => true,
        ]);
        $outletUser = User::factory()->create([
            'username' => 'workflow-outlet',
            'role' => 'User Outlet',
            'outlet_id' => $outlet->id,
            'is_active' => true,
            'password' => bcrypt('OutletPass123!'),
        ]);
        $category = Category::create(['name' => 'Bahan uji']);
        $product = Product::create([
            'code' => 'WORKFLOW-001',
            'name' => 'Produk Uji',
            'category_id' => $category->id,
            'unit' => 'pcs',
            'stock' => 20,
            'minimum_stock' => 2,
            'is_active' => true,
        ]);

        return [$manager, $outletUser, $outlet, $product];
    }
}
