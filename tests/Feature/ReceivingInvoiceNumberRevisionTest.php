<?php

namespace Tests\Feature;

use App\Models\Creditor;
use App\Models\FinancePayment;
use App\Models\Medicines;
use App\Models\Order;
use App\Models\OrderItems;
use App\Models\PurchaseReturn;
use App\Models\Receiving;
use App\Models\ReceivingDetails;
use App\Models\ReceivingInvoiceRevision;
use App\Models\ReceivingItems;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReceivingInvoiceNumberRevisionTest extends TestCase
{
    private User $kasirUser;
    private User $financeUser;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        $this->createSchema();

        DB::table('pharmacies')->insert([
            ['id' => 1, 'name' => 'SAHABAT PMI', 'status' => 1],
        ]);

        $kasirRoleId = DB::table('roles')->insertGetId([
            'name' => 'Kasir',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $financeRoleId = DB::table('roles')->insertGetId([
            'name' => 'Finance',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->kasirUser = User::create([
            'name' => 'Kasir Penerimaan',
            'username' => 'kasir_penerimaan',
            'password' => bcrypt('secret'),
            'pharmacy_id' => 1,
        ]);
        DB::table('model_has_roles')->insert([
            'role_id' => $kasirRoleId,
            'model_type' => User::class,
            'model_id' => $this->kasirUser->id,
        ]);

        $this->financeUser = User::create([
            'name' => 'Finance Controller',
            'username' => 'finance_ctrl',
            'password' => bcrypt('secret'),
            'pharmacy_id' => 1,
        ]);
        DB::table('model_has_roles')->insert([
            'role_id' => $financeRoleId,
            'model_type' => User::class,
            'model_id' => $this->financeUser->id,
        ]);

        Creditor::create([
            'code' => 'KR0346',
            'name' => 'MARKETING',
            'ppn_type' => 'EXCLUDE',
        ]);

        $this->withoutMiddleware();
        $this->actingAs($this->kasirUser);
        session(['ho_pharmacy_id' => 1]);
    }

    private function seedOrderWithDetails(string $orderCode, string $recCode, string $detailCode, string $invoiceNumber): array
    {
        $rec = Receiving::create([
            'pharmacy_id' => 1,
            'code' => $recCode,
            'date' => '2026-11-30',
            'status' => 2,
        ]);

        $order = Order::create([
            'code' => $orderCode,
            'receiving_id' => $rec->id,
            'pharmacy_id' => 1,
            'user_id' => $this->kasirUser->id,
            'status' => 2,
        ]);

        $med = Medicines::create([
            'code' => 'MED-' . $rec->id,
            'name' => 'OBAT TEST ' . $rec->id,
            'unit' => 'PCS',
            'stock' => 10,
            'raw_price' => 5000,
        ]);

        $oi = OrderItems::create([
            'order_items_code' => $orderCode,
            'order_id' => $order->id,
            'medicine_id' => $med->id,
            'creditor_code' => 'KR0346',
            'pack' => 0,
            'price' => 5000,
            'quantity' => 10,
            'total' => 50000,
            'status' => 1,
        ]);

        $rd = ReceivingDetails::create([
            'receiving_id' => $rec->id,
            'sp_code' => $orderCode,
            'receiving_details_code' => $detailCode,
            'creditor_code' => 'KR0346',
            'invoice_number' => $invoiceNumber,
            'invoice_date' => '2026-11-30',
            'invoice_payment' => 'KREDIT',
            'invoice_ppn' => 'EXCLUDE',
        ]);

        ReceivingItems::create([
            'receiving_details_id' => $rd->id,
            'order_items_id' => $oi->id,
            'batch' => 'B001',
            'expired_date' => '2028-12-31',
            'qty_received' => 10,
            'qty' => 10,
            'raw_price' => 5000,
            'total' => 50000,
            'status' => 1,
        ]);

        return [$order, $rec, $rd];
    }

    public function test_check_invoice_number_detects_suspicious_and_cross_order_duplicates(): void
    {
        [$order1, $rec1] = $this->seedOrderWithDetails('SP-001', 'RE-001', 'NT-26-11/0001', 'INV-2026-0099');
        [$order2, $rec2] = $this->seedOrderWithDetails('SP-002', 'RE-002', 'NT-26-11/0002', '1234567');

        // Pola dummy/ngawur langsung memicu warning
        foreach (['1234567', '00000', '111111', 'AB', 'DUMMY', 'TEST-01'] as $bad) {
            $res = $this->getJson('/receiving/check-invoice-number?' . http_build_query([
                'invoice_number' => $bad,
                'creditor_code' => 'KR0346',
                'order_id' => $order2->id,
                'receiving_id' => $rec2->id,
            ]))->assertOk()->json();

            $this->assertTrue($res['is_suspicious'], "Expected '{$bad}' to be flagged suspicious");
            $this->assertTrue($res['has_warning']);
        }

        // Faktur valid INV-2026-0099 pada order yang SAMA tidak memicu duplikat antar penerimaan
        $sameOrderCheck = $this->getJson('/receiving/check-invoice-number?' . http_build_query([
            'invoice_number' => 'INV-2026-0099',
            'creditor_code' => 'KR0346',
            'order_id' => $order1->id,
            'receiving_id' => $rec1->id,
        ]))->assertOk()->json();
        $this->assertFalse($sameOrderCheck['has_warning']);
        $this->assertNull($sameOrderCheck['duplicate_match']);

        // Namun jika dipakai pada order BERBEDA di PBF & cabang yang sama, muncul warning duplikat
        $crossOrderCheck = $this->getJson('/receiving/check-invoice-number?' . http_build_query([
            'invoice_number' => 'INV-2026-0099',
            'creditor_code' => 'KR0346',
            'order_id' => $order2->id,
            'receiving_id' => $rec2->id,
        ]))->assertOk()->json();
        $this->assertTrue($crossOrderCheck['has_warning']);
        $this->assertSame('NT-26-11/0001', $crossOrderCheck['duplicate_match']['receiving_details_code']);
        $this->assertSame('RE-001', $crossOrderCheck['duplicate_match']['receiving_code']);
    }

    public function test_unpaid_invoice_number_can_be_updated_and_records_audit_history(): void
    {
        [$order, , $rd] = $this->seedOrderWithDetails('SP-010', 'RE-010', 'NT-26-11/0010', '1234567');

        $response = $this->postJson("/orders/{$order->id}/revision/details/{$rd->id}/invoice-number", [
            'invoice_number' => 'FKT-MKT-2611-088',
            'reason' => 'Salah input 1234567 saat terima barang',
        ]);

        $response->assertOk()->assertJson([
            'success' => true,
            'invoice_number' => 'FKT-MKT-2611-088',
        ]);

        $this->assertSame('FKT-MKT-2611-088', $rd->fresh()->invoice_number);

        $audit = ReceivingInvoiceRevision::where('receiving_details_id', $rd->id)->first();
        $this->assertNotNull($audit);
        $this->assertSame('1234567', $audit->old_invoice_number);
        $this->assertSame('FKT-MKT-2611-088', $audit->new_invoice_number);
        $this->assertSame('Salah input 1234567 saat terima barang', $audit->reason);
        $this->assertFalse($audit->had_finance_payment);
        $this->assertSame($this->kasirUser->id, (int) $audit->revised_by);
    }

    public function test_same_order_duplicate_is_rejected_and_suspicious_new_number_requires_confirmation(): void
    {
        [$order, $rec, $rd1] = $this->seedOrderWithDetails('SP-020', 'RE-020', 'NT-26-11/0020', 'INV-ASLI-01');
        $rd2 = ReceivingDetails::create([
            'receiving_id' => $rec->id,
            'sp_code' => 'SP-020',
            'receiving_details_code' => 'NT-26-11/0021',
            'creditor_code' => 'KR0346',
            'invoice_number' => '1234567',
            'invoice_date' => '2026-11-30',
            'invoice_payment' => 'KREDIT',
            'invoice_ppn' => 'EXCLUDE',
        ]);

        // Mengubah ke nomor yang sudah dipakai Nomor Terima lain dalam SP yang sama -> ditolak 422
        $this->postJson("/orders/{$order->id}/revision/details/{$rd2->id}/invoice-number", [
            'invoice_number' => 'INV-ASLI-01',
            'reason' => 'Coba samakan nomor faktur',
        ])->assertStatus(422)->assertJson(['success' => false]);

        // Mengubah ke pola mencurigakan tanpa konfirmasi -> 409 requires_confirmation
        $this->postJson("/orders/{$order->id}/revision/details/{$rd1->id}/invoice-number", [
            'invoice_number' => '999999',
            'reason' => 'Nomor dari PBF memang 999999',
        ])->assertStatus(409)->assertJson([
            'success' => false,
            'requires_confirmation' => true,
        ]);

        // Jika dikonfirmasi -> berhasil disimpan
        $this->postJson("/orders/{$order->id}/revision/details/{$rd1->id}/invoice-number", [
            'invoice_number' => '999999',
            'reason' => 'Nomor dari PBF memang 999999',
            'confirm_warning' => 1,
        ])->assertOk()->assertJson(['success' => true]);
    }

    public function test_paid_or_returned_invoice_blocks_kasir_but_allows_finance_and_syncs_purchase_returns(): void
    {
        [$order, , $rd] = $this->seedOrderWithDetails('SP-030', 'RE-030', 'NT-26-11/0030', '1234567');

        FinancePayment::create([
            'pharmacy_id' => 1,
            'receiving_id' => $rd->receiving_id,
            'receiving_detail_id' => $rd->id,
            'payment_type' => 'KREDIT',
            'payment_date' => '2026-11-30',
            'amount' => 55500,
            'created_by' => $this->financeUser->id,
        ]);

        $pr = PurchaseReturn::create([
            'return_no' => 'RB-2611-0001',
            'invoice_number' => '1234567',
            'creditor_code' => 'KR0346',
            'pharmacy_id' => 1,
            'user_id' => $this->kasirUser->id,
            'receiving_id' => $rd->id,
            'total_amount' => 10000,
            'status' => 'dikonfirmasi',
            'is_manual' => false,
        ]);

        // Kasir biasa ditolak (403) dan tombol Ubah No. Faktur tidak muncul di halaman Revisi Faktur untuk faktur terkunci
        $this->actingAs($this->kasirUser);
        $this->get("/orders/{$order->id}/revision")
            ->assertOk()
            ->assertDontSee('openEditInvoiceModal(this)');

        $this->postJson("/orders/{$order->id}/revision/details/{$rd->id}/invoice-number", [
            'invoice_number' => 'FKT-RESMI-030',
            'reason' => 'Koreksi nomor faktur',
        ])->assertStatus(403)->assertJson(['success' => false]);
        $this->assertSame('1234567', $rd->fresh()->invoice_number);

        // Finance (role dengan receiving.edit_paid_invoice_number) diizinkan & menyinkronkan Retur Pembelian
        $this->actingAs($this->financeUser);
        $this->postJson("/orders/{$order->id}/revision/details/{$rd->id}/invoice-number", [
            'invoice_number' => 'FKT-RESMI-030',
            'reason' => 'Audit Finance: ganti 1234567 ke nomor faktur fisik',
        ])->assertOk()->assertJson([
            'success' => true,
            'invoice_number' => 'FKT-RESMI-030',
            'synced_purchase_returns_count' => 1,
        ]);

        $this->assertSame('FKT-RESMI-030', $rd->fresh()->invoice_number);
        $this->assertSame('FKT-RESMI-030', $pr->fresh()->invoice_number);

        $audit = ReceivingInvoiceRevision::where('receiving_details_id', $rd->id)->first();
        $this->assertNotNull($audit);
        $this->assertTrue($audit->had_finance_payment);
        $this->assertSame(1, $audit->synced_purchase_returns_count);
        $this->assertSame($this->financeUser->id, (int) $audit->revised_by);

        // Halaman Revisi Faktur menampilkan tombol koreksi dan modal
        $this->withoutExceptionHandling();
        $this->get("/orders/{$order->id}/revision")
            ->assertOk()
            ->assertSee('Ubah No. Faktur')
            ->assertSee('editInvoiceNumberModal')
            ->assertSee('FKT-RESMI-030');
    }

    private function createSchema(): void
    {
        Schema::create('pharmacies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('shift', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('shift_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('password');
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->timestamps();
        });

        Schema::create('creditors', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->string('ppn_type')->nullable();
            $table->timestamps();
        });

        Schema::create('factories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('medicine_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('unit')->nullable();
            $table->string('packaging')->nullable();
            $table->integer('content')->default(1);
            $table->decimal('stock', 12, 2)->default(0);
            $table->decimal('raw_price', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('medicine_id');
            $table->string('name')->nullable();
            $table->date('expired_date')->nullable();
            $table->decimal('stock', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('etalases', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('receiving', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->string('code')->nullable();
            $table->string('date')->nullable();
            $table->integer('status')->default(2);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->boolean('is_consolidation')->default(false);
            $table->integer('status')->default(2);
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->string('order_items_code')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('medicine_id')->nullable();
            $table->string('creditor_code')->nullable();
            $table->boolean('pack')->default(false);
            $table->decimal('price', 15, 2)->default(0);
            $table->decimal('quantity', 12, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->text('note')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('receiving_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->string('sp_code')->nullable();
            $table->string('receiving_details_code')->nullable();
            $table->string('creditor_code')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('invoice_date')->nullable();
            $table->integer('invoice_times')->default(0);
            $table->string('invoice_due')->nullable();
            $table->string('invoice_payment')->nullable();
            $table->string('invoice_ppn')->nullable();
            $table->boolean('is_submitted')->default(false);
            $table->timestamps();
        });

        Schema::create('receiving_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_details_id')->nullable();
            $table->unsignedBigInteger('order_items_id')->nullable();
            $table->unsignedBigInteger('batches_id')->nullable();
            $table->unsignedBigInteger('locations_id')->nullable();
            $table->unsignedBigInteger('etalases_id')->nullable();
            $table->string('batch')->nullable();
            $table->date('expired_date')->nullable();
            $table->decimal('qty_received', 12, 2)->default(0);
            $table->decimal('qty', 12, 2)->default(0);
            $table->decimal('raw_price', 15, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('extra_discount', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->boolean('receipt_is_pack')->nullable();
            $table->integer('stock_unit_factor')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('finance_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_id')->nullable();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->unsignedBigInteger('receiving_detail_id')->nullable();
            $table->string('payment_type');
            $table->date('payment_date');
            $table->decimal('amount', 18, 2)->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_no');
            $table->string('invoice_number')->nullable();
            $table->date('invoice_date')->nullable();
            $table->date('received_date')->nullable();
            $table->string('creditor_code')->nullable();
            $table->unsignedBigInteger('pharmacy_id')->default(1);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('receiving_id')->nullable();
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->string('status')->default('dikonfirmasi');
            $table->boolean('is_manual')->default(false);
            $table->timestamps();
        });

        Schema::create('receiving_invoice_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiving_details_id')->index();
            $table->unsignedBigInteger('receiving_id')->nullable()->index();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->unsignedBigInteger('pharmacy_id')->nullable()->index();
            $table->string('creditor_code', 50)->nullable()->index();
            $table->string('old_invoice_number', 150)->nullable();
            $table->string('new_invoice_number', 150);
            $table->string('reason', 255);
            $table->boolean('had_finance_payment')->default(false);
            $table->unsignedInteger('synced_purchase_returns_count')->default(0);
            $table->unsignedBigInteger('revised_by')->nullable()->index();
            $table->timestamps();
        });
    }
}
