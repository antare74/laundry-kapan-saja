<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\EmployeeLoan;
use App\Models\Expense;
use App\Models\Order;
use App\Models\OrderComplaint;
use App\Models\ServicePackage;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LaundrySaasPlatformTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_mode_loads_without_touching_database(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();

        $response = $this->get('/demo');

        $response->assertStatus(200);
        $response->assertSee('data-mode="demo"', false);
        $this->assertCount(0, DB::getQueryLog(), 'Mode Demo wajib 0 query ke database server!');
    }

    public function test_registration_grants_free_first_month_and_enforces_3_branch_limit_until_500k_upgrade(): void
    {
        $reg = $this->post('/register', [
            'laundry_name' => 'Kilau UMKM Laundry',
            'owner_name' => 'Pak Joko',
            'phone_wa' => '081234567890',
            'email' => 'joko@kilaulaundry.id',
            'password' => 'rahasia123',
            'owner_pin' => '5566',
        ]);

        $reg->assertRedirect('/app');
        $owner = User::where('email', 'joko@kilaulaundry.id')->firstOrFail();
        $tenant = Tenant::findOrFail($owner->tenant_id);

        $this->assertEquals('umkm_100k', $tenant->plan);
        $this->assertEquals(3, $tenant->max_branches);
        $this->assertTrue($tenant->trial_ends_at->greaterThan(now()->addDays(28)));

        // Cabang ke-1 sudah dibuat otomatis saat daftar; tambah cabang ke-2 & ke-3 GRATIS!
        $this->actingAs($owner)->postJson('/api/workspace/branches', [
            'code' => 'CBG-02',
            'name' => 'Cabang Kedua',
            'address' => 'Jl. Mawar 2',
            'phone_wa' => '081234567891',
        ])->assertCreated();

        $this->actingAs($owner)->postJson('/api/workspace/branches', [
            'code' => 'CBG-03',
            'name' => 'Cabang Ketiga',
            'address' => 'Jl. Melati 3',
            'phone_wa' => '081234567892',
        ])->assertCreated();

        // Cabang ke-4 wajib ditolak (402) sampai upgrade Paket Juragan Rp 500rb!
        $fourthAttempt = $this->actingAs($owner)->postJson('/api/workspace/branches', [
            'code' => 'CBG-04',
            'name' => 'Cabang Keempat',
            'address' => 'Jl. Anggrek 4',
            'phone_wa' => '081234567893',
        ]);
        $fourthAttempt->assertStatus(402)->assertJson(['requires_upgrade' => true]);

        // Upgrade ke Paket Juragan Rp 500.000 via auto-payment invoice
        $invRes = $this->actingAs($owner)->postJson('/api/workspace/billing/invoices', [
            'package_code' => 'juragan_500k',
            'payment_method' => 'qris',
        ])->assertCreated();

        $invId = $invRes->json('invoice.id');
        $this->actingAs($owner)->postJson("/api/workspace/billing/invoices/{$invId}/confirm")->assertOk();

        // Sekarang cabang ke-4 berhasil dibuka!
        $this->actingAs($owner)->postJson('/api/workspace/branches', [
            'code' => 'CBG-04',
            'name' => 'Cabang Keempat Resmi',
            'address' => 'Jl. Anggrek 4',
            'phone_wa' => '081234567893',
        ])->assertCreated();
    }

    public function test_pos_m2_carpet_anti_fraud_pin_blind_shift_and_payroll_commission(): void
    {
        $this->seed();

        $owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();
        $cashier = User::where('email', 'kasir@berkahlaundry.id')->firstOrFail();
        $prodStaff = User::where('email', 'setrika@berkahlaundry.id')->firstOrFail();
        $superuser = User::where('email', 'super@kapansaja.com')->firstOrFail();

        $boot = $this->actingAs($cashier)->getJson('/api/workspace/bootstrap')->assertOk();
        // Pastikan kasir TIDAK bisa mengintip system_expected_cash (Blind Cash Count!)
        $this->assertArrayNotHasKey('system_expected_cash', $boot->json('open_shift'));

        $karpetPkg = collect($boot->json('packages'))->firstWhere('unit_type', 'm2');
        $branchId = $boot->json('active_branch_id');

        // Buat order karpet 2.5m x 2m = 5 m2 x Rp 20.000 = Rp 100.000
        $orderRes = $this->actingAs($cashier)->postJson('/api/workspace/orders', [
            'branch_id' => $branchId,
            'new_customer_name' => 'Pak Bambang Karpet',
            'new_customer_phone' => '081299887766',
            'order_type' => 'walkin',
            'total_pieces' => 1,
            'parfum_choice' => 'Sakura Fresh',
            'payment_status' => 'paid',
            'payment_method' => 'cash',
            'items' => [
                [
                    'service_package_id' => $karpetPkg['id'],
                    'qty' => 1,
                    'length_m' => 2.5,
                    'width_m' => 2.0,
                ],
            ],
        ])->assertCreated();

        $orderId = $orderRes->json('order.id');
        $this->assertEquals(100000, $orderRes->json('order.total_amount'));

        // Kasir coba batalkan nota dengan PIN Owner SALAH -> ditolak 403 & tercatat di AuditLog!
        $this->actingAs($cashier)->postJson("/api/workspace/orders/{$orderId}/void", [
            'owner_pin' => '0000',
            'reason' => 'Coba hapus diam-diam',
        ])->assertStatus(403);

        $this->assertTrue(
            AuditLog::withoutGlobalScopes()->where('action', 'PIN_VOID_FAILED')->exists()
        );

        // Staf produksi menyelesaikan cuci karpet -> komisi otomatis masuk!
        $this->actingAs($prodStaff)->postJson("/api/workspace/orders/{$orderId}/stage", [
            'next_status' => 'drying',
        ])->assertOk();

        // Owner menerbitkan Slip Gaji otomatis
        $payrollRes = $this->actingAs($owner)->postJson('/api/workspace/payrolls/generate')->assertOk();
        $this->assertNotEmpty($payrollRes->json('payrolls'));

        // Uji Absensi GPS Radius 300m: jarak 480m wajib ditolak (422), jarak 120m wajib diterima!
        // Jarak dihitung server dari koordinat perangkat (±490m dari titik cabang -> ditolak)
        $this->actingAs($cashier)->postJson('/api/workspace/attendance/clock', [
            'branch_id' => $branchId,
            'latitude' => -6.2305,
            'longitude' => 106.8583,
        ])->assertStatus(422);

        $this->actingAs($cashier)->postJson('/api/workspace/attendance/clock', [
            'branch_id' => $branchId,
            'latitude' => -6.2265,
            'longitude' => 106.8583,
        ])->assertOk();

        // Uji Kalender Kerja & Cuti Karyawan + Biaya Operasional Servis Mesin
        $this->actingAs($owner)->postJson('/api/workspace/schedules', [
            'branch_id' => $branchId,
            'user_id' => $cashier->id,
            'schedule_date' => now()->addDays(3)->toDateString(),
            'type' => 'leave',
            'shift_label' => 'Cuti Tahunan',
            'notes' => 'Cuti keluarga',
        ])->assertCreated();

        $this->actingAs($owner)->postJson('/api/workspace/expenses', [
            'branch_id' => $branchId,
            'category' => 'servis_mesin',
            'title' => 'Ganti Vanbelt Mesin Pengering',
            'amount' => 150000,
            'paid_from_drawer' => false,
        ])->assertOk();

        // Proteksi Superuser: Owner UMKM ditolak akses ke endpoint Superuser
        $this->actingAs($owner)->postJson('/api/superuser/announcements', [
            'title' => 'Hack',
            'message' => 'Test',
            'level' => 'info',
        ])->assertStatus(403);

        // Superuser asli berhasil broadcast pengumuman
        $this->actingAs($superuser)->postJson('/api/superuser/announcements', [
            'title' => 'Promo Akhir Tahun',
            'message' => 'Diskon bayar tahunan aktif!',
            'level' => 'promo',
        ])->assertCreated();
    }

    public function test_strict_multi_tenant_isolation(): void
    {
        $this->seed();

        // Buat tenant kedua yang terpisah lewat registrasi
        $this->post('/register', [
            'laundry_name' => 'Tenant Lain Terpisah',
            'owner_name' => 'Siti Mandiri',
            'phone_wa' => '081900009999',
            'email' => 'siti@mandirilaundry.id',
            'password' => 'password123',
            'owner_pin' => '4321',
        ]);

        $otherOwner = User::where('email', 'siti@mandirilaundry.id')->firstOrFail();
        $berkahOrder = Order::withoutGlobalScopes()->where('invoice_code', 'INV-TBT-261101')->firstOrFail();

        // Owner Tenant Lain tidak boleh melihat nota Berkah Laundry di bootstrap-nya
        $boot = $this->actingAs($otherOwner)->getJson('/api/workspace/bootstrap')->assertOk();
        $this->assertCount(0, $boot->json('orders'));

        // Dan otomatis 404 saat mencoba memodifikasi ID order milik Berkah Laundry karena Global Scope BelongsToTenant!
        $this->actingAs($otherOwner)->postJson("/api/workspace/orders/{$berkahOrder->id}/pay", [
            'payment_method' => 'cash',
        ])->assertStatus(404);
    }

    public function test_min_qty_billing_custom_notes_overdue_metrics_and_missing_item_complaint_workflow(): void
    {
        $this->seed();

        $owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();
        $cashier = User::where('email', 'kasir@berkahlaundry.id')->firstOrFail();

        // Owner membuat paket kiloan dengan minimal order 3 Kg
        $pkgRes = $this->actingAs($owner)->postJson('/api/workspace/packages', [
            'name' => 'Cuci Lipat Hemat Min 3Kg',
            'category' => 'kiloan',
            'unit_type' => 'kg',
            'price' => 7000,
            'min_qty' => 3,
            'estimated_hours' => 48,
            'commission_wash_per_unit' => 300,
            'commission_iron_per_unit' => 500,
        ])->assertCreated();

        $minPkgId = $pkgRes->json('package.id');
        $boot = $this->actingAs($cashier)->getJson('/api/workspace/bootstrap')->assertOk();
        $branchId = $boot->json('active_branch_id');

        // Pastikan order overdue & komplain terbuka dari seeder terdeteksi di metrics
        $this->assertGreaterThanOrEqual(1, $boot->json('metrics.overdue_orders_count'));
        $this->assertGreaterThanOrEqual(1, $boot->json('metrics.open_complaints_count'));

        // Buat order 1.5 Kg pada paket min 3 Kg -> wajib ditagih 3 Kg (Rp 21.000) + catatan aktual & custom note tersimpan
        $orderRes = $this->actingAs($cashier)->postJson('/api/workspace/orders', [
            'branch_id' => $branchId,
            'new_customer_name' => 'Mbak Tari MinQty',
            'new_customer_phone' => '081277778888',
            'order_type' => 'walkin',
            'total_pieces' => 6,
            'parfum_choice' => 'Sakura Lembut',
            'payment_status' => 'unpaid',
            'precheck_condition_notes' => 'Pisah baju putih dan jangan setrika panas',
            'items' => [
                [
                    'service_package_id' => $minPkgId,
                    'qty' => 1.5,
                    'item_notes' => 'Baju kerja warna pastel',
                ],
            ],
        ])->assertCreated();

        $this->assertEquals(21000, $orderRes->json('order.total_amount'));
        $this->assertEquals(3, $orderRes->json('order.items.0.qty'));
        $this->assertStringContainsString('Aktual 1.5 kg, ditagih min. 3 kg', $orderRes->json('order.items.0.item_notes'));
        $this->assertStringContainsString('Baju kerja warna pastel', $orderRes->json('order.items.0.item_notes'));
        $this->assertEquals('Pisah baju putih dan jangan setrika panas', $orderRes->json('order.precheck_condition_notes'));

        $orderId = $orderRes->json('order.id');
        $openBefore = $this->actingAs($owner)->getJson('/api/workspace/bootstrap')->json('metrics.open_complaints_count');

        // Laporkan komplain baju hilang
        $compRes = $this->actingAs($cashier)->postJson("/api/workspace/orders/{$orderId}/complaints", [
            'type' => 'missing_item',
            'missing_item_desc' => '1 Tunik Linen Cream',
            'missing_qty' => 1,
            'description' => 'Belum ketemu di keranjang pengering',
        ])->assertCreated();

        $compId = $compRes->json('complaint.id');
        $this->assertTrue(OrderComplaint::withoutGlobalScopes()->where('id', $compId)->where('status', 'open')->exists());
        $this->assertTrue(AuditLog::withoutGlobalScopes()->where('action', 'ORDER_COMPLAINT_OPENED')->exists());

        $openAfterReport = $this->actingAs($owner)->getJson('/api/workspace/bootstrap')->json('metrics.open_complaints_count');
        $this->assertEquals($openBefore + 1, $openAfterReport);

        // Selesaikan komplain dengan ganti rugi & catat sebagai biaya operasional
        $this->actingAs($owner)->postJson("/api/workspace/complaints/{$compId}/resolve", [
            'status' => 'compensated',
            'compensation_amount' => 50000,
            'resolution_notes' => 'Ganti rugi ditransfer ke rekening pelanggan',
            'record_as_expense' => true,
            'paid_from_drawer' => false,
        ])->assertOk();

        $this->assertTrue(
            OrderComplaint::withoutGlobalScopes()
                ->where('id', $compId)
                ->where('status', 'compensated')
                ->where('compensation_amount', 50000)
                ->exists()
        );
        $this->assertTrue(
            Expense::withoutGlobalScopes()
                ->where('category', 'ganti_rugi_klaim')
                ->where('amount', 50000)
                ->exists()
        );

        $openAfterResolve = $this->actingAs($owner)->getJson('/api/workspace/bootstrap')->json('metrics.open_complaints_count');
        $this->assertEquals($openBefore, $openAfterResolve);
    }

    public function test_talenta_lite_staff_management_approval_manual_attendance_and_payroll_slip_workflow(): void
    {
        $this->seed();

        $owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();
        $branchId = $owner->branch_id;
        $period = now()->format('Y-m');
        $today = now()->toDateString();

        // Owner menambah karyawan & memperbarui gaji serta denda keterlambatan
        $this->actingAs($owner)->postJson('/api/workspace/staff', [
            'branch_id' => $branchId,
            'name' => 'Rani Talenta Test',
            'email' => 'talenta-staff@berkahlaundry.id',
            'phone' => '081234567890',
            'role' => 'production',
            'password' => 'password',
            'base_salary' => 1500000,
            'daily_meal_allowance' => 25000,
            'overtime_rate_per_hour' => 15000,
            'late_penalty_per_occurrence' => 20000,
            'shift_start' => '08:00',
            'shift_end' => '17:00',
            'weekly_day_off' => 'Minggu',
            'join_date' => $today,
        ])->assertCreated();

        $staff = User::where('email', 'talenta-staff@berkahlaundry.id')->firstOrFail();

        $this->actingAs($owner)->postJson("/api/workspace/staff/{$staff->id}/update", [
            'branch_id' => $branchId,
            'name' => 'Rani Talenta Updated',
            'phone' => '081234567890',
            'role' => 'production',
            'base_salary' => 1600000,
            'daily_meal_allowance' => 25000,
            'overtime_rate_per_hour' => 15000,
            'late_penalty_per_occurrence' => 25000,
            'shift_start' => '08:00',
            'shift_end' => '17:00',
            'weekly_day_off' => 'Minggu',
            'is_active' => true,
        ])->assertOk();

        // Karyawan mengajukan cuti/izin mandiri -> status pending -> Owner ACC
        $pendingBefore = (int) $this->actingAs($owner)->getJson('/api/workspace/bootstrap')->json('metrics.pending_leave_requests_count');

        $leaveRes = $this->actingAs($staff)->postJson('/api/workspace/schedules', [
            'branch_id' => $branchId,
            'user_id' => $staff->id,
            'schedule_date' => now()->addDays(2)->toDateString(),
            'type' => 'permit',
            'shift_label' => 'Izin Keluarga',
            'notes' => 'Urus KTP pagi',
        ])->assertCreated();

        $this->assertEquals('pending', $leaveRes->json('schedule.approval_status'));
        $scheduleId = $leaveRes->json('schedule.id');

        $pendingAfter = (int) $this->actingAs($owner)->getJson('/api/workspace/bootstrap')->json('metrics.pending_leave_requests_count');
        $this->assertEquals($pendingBefore + 1, $pendingAfter);

        $this->actingAs($owner)->postJson("/api/workspace/schedules/{$scheduleId}/approval", [
            'approval_status' => 'approved',
        ])->assertOk()->assertJsonPath('schedule.approval_status', 'approved');

        // Owner mengoreksi absensi manual (terlambat 20 menit + lembur 2 jam)
        $this->actingAs($owner)->postJson('/api/workspace/attendance/manual', [
            'branch_id' => $branchId,
            'user_id' => $staff->id,
            'work_date' => $today,
            'status' => 'late',
            'worked_hours' => 8,
            'overtime_hours' => 2,
            'late_minutes' => 20,
            'selfie_note' => 'Koreksi absen manual test',
        ])->assertOk()->assertJsonPath('attendance.status', 'late');

        // Owner mencatat kasbon dengan cicilan bulanan 100rb
        $this->actingAs($owner)->postJson('/api/workspace/loans', [
            'user_id' => $staff->id,
            'amount' => 300000,
            'monthly_installment' => 100000,
            'reason' => 'Kasbon motor test',
        ])->assertOk();

        // Hitung rekap slip gaji bulan berjalan & tandai sudah dibayar
        $payrollGen = $this->actingAs($owner)->postJson('/api/workspace/payrolls/generate', [
            'period_label' => $period,
        ])->assertOk();

        $staffPayroll = collect($payrollGen->json('payrolls'))->firstWhere('user_id', $staff->id);
        $this->assertNotNull($staffPayroll);
        $this->assertEquals(1, $staffPayroll['days_present']);
        $this->assertEquals(30000, $staffPayroll['overtime_pay_total']);
        $this->assertEquals(25000, $staffPayroll['penalty_deduction']);
        $this->assertEquals(100000, $staffPayroll['loan_deduction']);
        $this->assertEquals(1530000, $staffPayroll['net_take_home_pay']);

        $this->actingAs($owner)->postJson("/api/workspace/payrolls/{$staffPayroll['id']}/mark-paid")
            ->assertOk()
            ->assertJsonPath('payroll.status', 'paid');

        $this->assertDatabaseHas('employee_loans', [
            'user_id' => $staff->id,
            'remaining_amount' => 200000,
            'is_settled' => 0,
        ]);
    }

    public function test_full_crud_for_service_packages_and_customers_with_safe_delete_guards(): void
    {
        $this->seed();

        $owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();
        $cashier = User::where('email', 'kasir@berkahlaundry.id')->firstOrFail();
        $branchId = $owner->branch_id;

        // 1. CRUD Paket Layanan: Create -> Update -> Nonaktifkan -> Delete (unused vs referenced)
        $pkgRes = $this->actingAs($owner)->postJson('/api/workspace/packages', [
            'name' => 'Paket CRUD Baru',
            'category' => 'kiloan',
            'unit_type' => 'kg',
            'price' => 9000,
            'min_qty' => 2,
            'estimated_hours' => 24,
            'commission_wash_per_unit' => 500,
            'commission_iron_per_unit' => 800,
            'commission_pack_per_unit' => 300,
        ])->assertCreated();

        $pkgId = $pkgRes->json('package.id');

        $this->actingAs($owner)->postJson("/api/workspace/packages/{$pkgId}/update", [
            'name' => 'Paket CRUD Express',
            'category' => 'express',
            'unit_type' => 'kg',
            'price' => 14000,
            'min_qty' => 3,
            'estimated_hours' => 6,
            'commission_wash_per_unit' => 600,
            'commission_iron_per_unit' => 1000,
            'commission_pack_per_unit' => 350,
            'is_active' => false,
        ])->assertOk()->assertJsonPath('package.category', 'express');

        $this->assertDatabaseHas('service_packages', [
            'id' => $pkgId,
            'name' => 'Paket CRUD Express',
            'price' => 14000,
            'commission_pack_per_unit' => 350,
            'is_active' => 0,
        ]);

        // Non-owner tidak melihat paket nonaktif, tetapi Owner masih melihatnya di panel manajemen
        $cashierPackageIds = collect($this->actingAs($cashier)->getJson('/api/workspace/bootstrap')->json('packages'))->pluck('id')->all();
        $ownerPackageIds = collect($this->actingAs($owner)->getJson('/api/workspace/bootstrap')->json('packages'))->pluck('id')->all();
        $this->assertNotContains($pkgId, $cashierPackageIds);
        $this->assertContains($pkgId, $ownerPackageIds);

        // Hapus paket yang belum pernah dipakai di nota -> terhapus permanen
        $this->actingAs($owner)->postJson("/api/workspace/packages/{$pkgId}/delete")
            ->assertOk()
            ->assertJsonPath('deleted', true);
        $this->assertDatabaseMissing('service_packages', ['id' => $pkgId]);

        // Hapus paket yang sudah pernah dipakai pada order -> otomatis diarsipkan (is_active = false)
        $usedPkgRes = $this->actingAs($owner)->postJson('/api/workspace/packages', [
            'name' => 'Paket Dipakai Nota',
            'category' => 'satuan',
            'unit_type' => 'pcs',
            'price' => 12000,
            'min_qty' => 1,
            'estimated_hours' => 48,
            'commission_wash_per_unit' => 400,
            'commission_iron_per_unit' => 700,
        ])->assertCreated();
        $usedPkgId = $usedPkgRes->json('package.id');

        $custTempRes = $this->actingAs($cashier)->postJson('/api/workspace/customers', [
            'branch_id' => $branchId,
            'name' => 'Pelanggan CRUD Test',
            'phone_wa' => '081900001111',
            'address' => 'Jl. Anggrek No. 1',
            'permanent_notes' => 'Alergi pewangi kuat',
            'is_b2b' => false,
        ])->assertCreated();
        $custId = $custTempRes->json('customer.id');

        $this->actingAs($cashier)->postJson('/api/workspace/orders', [
            'branch_id' => $branchId,
            'customer_id' => $custId,
            'order_type' => 'walkin',
            'total_pieces' => 2,
            'parfum_choice' => 'Sakura Fresh',
            'payment_status' => 'paid',
            'payment_method' => 'cash',
            'items' => [
                ['service_package_id' => $usedPkgId, 'qty' => 1],
            ],
        ])->assertCreated();

        $this->actingAs($owner)->postJson("/api/workspace/packages/{$usedPkgId}/delete")
            ->assertOk()
            ->assertJsonPath('archived', true);
        $this->assertDatabaseHas('service_packages', [
            'id' => $usedPkgId,
            'is_active' => 0,
        ]);

        // 2. CRUD Pelanggan: Update -> Guard Tolak Hapus Jika Ada Transaksi -> Hapus Aman Pelanggan Baru
        $this->actingAs($cashier)->postJson("/api/workspace/customers/{$custId}/update", [
            'name' => 'Pelanggan CRUD Updated B2B',
            'phone_wa' => '081900002222',
            'address' => 'Jl. Anggrek No. 99',
            'permanent_notes' => 'Jemput tiap Senin',
            'is_b2b' => true,
        ])->assertOk()->assertJsonPath('customer.is_b2b', true);

        $this->assertDatabaseHas('customers', [
            'id' => $custId,
            'name' => 'Pelanggan CRUD Updated B2B',
            'is_b2b' => 1,
        ]);

        // Gagal hapus karena sudah memiliki order
        $this->actingAs($cashier)->postJson("/api/workspace/customers/{$custId}/delete")
            ->assertStatus(422);
        $this->assertDatabaseHas('customers', ['id' => $custId]);

        // Pelanggan baru tanpa transaksi/deposit dapat dihapus bersih
        $cleanCustRes = $this->actingAs($cashier)->postJson('/api/workspace/customers', [
            'branch_id' => $branchId,
            'name' => 'Pelanggan Kosong Hapus',
            'phone_wa' => '081999998888',
        ])->assertCreated();
        $cleanCustId = $cleanCustRes->json('customer.id');

        $this->actingAs($cashier)->postJson("/api/workspace/customers/{$cleanCustId}/delete")
            ->assertOk();
        $this->assertDatabaseMissing('customers', ['id' => $cleanCustId]);
    }

    public function test_full_crud_for_branches_tenant_profile_expenses_schedules_loans_deliveries_and_superuser_cms(): void
    {
        $this->seed();

        $owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();
        $cashier = User::where('email', 'kasir@berkahlaundry.id')->firstOrFail();
        $courier = User::where('email', 'kurir@berkahlaundry.id')->firstOrFail();
        $superuser = User::where('role', 'superuser')->firstOrFail();
        $branchId = $owner->branch_id;

        // 1. Profil Toko & Custom Daftar Parfum (Tenant)
        $this->actingAs($owner)->postJson('/api/workspace/tenant/update', [
            'name' => 'Berkah Laundry Custom',
            'owner_name' => 'Pak H. Ahmad',
            'phone_wa' => '6281111222333',
            'owner_pin' => '9876',
            'parfum_options' => ['Lavender Segar', 'Ocean Mist', 'Tanpa Parfum'],
        ])->assertOk()->assertJsonPath('tenant.parfum_options.0', 'Lavender Segar');

        $boot = $this->actingAs($cashier)->getJson('/api/workspace/bootstrap')->assertOk();
        $this->assertEquals(['Lavender Segar', 'Ocean Mist', 'Tanpa Parfum'], $boot->json('tenant.parfum_options'));

        // 2. Cabang CRUD + Guard Cabang Utama
        $mainBranch = Branch::withoutGlobalScopes()->where('id', $branchId)->firstOrFail();
        $this->actingAs($owner)->postJson("/api/workspace/branches/{$mainBranch->id}/delete")->assertStatus(422);

        $emptyBranchRes = $this->actingAs($owner)->postJson('/api/workspace/branches', [
            'code' => 'CBG-NEW',
            'name' => 'Cabang Baru Test',
            'address' => 'Jl. Baru No. 5',
            'phone_wa' => '081255556666',
            'free_delivery_min_kg' => 4,
            'delivery_fee_flat' => 12000,
            'detergent_ml_per_kg' => 40,
            'receipt_footer_terms' => 'Klaim khusus 1x24 jam',
        ])->assertCreated();
        $newBranchId = $emptyBranchRes->json('branch.id');

        $this->actingAs($owner)->postJson("/api/workspace/branches/{$newBranchId}/update", [
            'code' => 'CBG-UPD',
            'name' => 'Cabang Updated',
            'address' => 'Jl. Updated No. 10',
            'phone_wa' => '081277770000',
            'delivery_fee_flat' => 15000,
            'detergent_ml_per_kg' => 45,
        ])->assertOk()->assertJsonPath('branch.code', 'CBG-UPD');

        $this->actingAs($owner)->postJson("/api/workspace/branches/{$newBranchId}/delete")
            ->assertOk()
            ->assertJsonPath('deleted', true);
        $this->assertDatabaseMissing('branches', ['id' => $newBranchId]);

        // 3. Pengeluaran Update & Delete (+ penyesuaian stok deterjen)
        $stockStart = (int) Branch::withoutGlobalScopes()->where('id', $branchId)->value('detergent_stock_ml');
        $this->actingAs($cashier)->postJson('/api/workspace/expenses', [
            'branch_id' => $branchId,
            'category' => 'deterjen_parfum',
            'title' => 'Beli Deterjen CRUD',
            'amount' => 100000,
            'detergent_added_ml' => 2000,
            'paid_from_drawer' => false,
        ])->assertOk();
        $exp = Expense::withoutGlobalScopes()->where('title', 'Beli Deterjen CRUD')->firstOrFail();

        $this->actingAs($owner)->postJson("/api/workspace/expenses/{$exp->id}/update", [
            'category' => 'deterjen_parfum',
            'title' => 'Beli Deterjen CRUD Revised',
            'amount' => 125000,
            'detergent_added_ml' => 3500,
        ])->assertOk();
        $this->assertEquals($stockStart + 3500, (int) Branch::withoutGlobalScopes()->where('id', $branchId)->value('detergent_stock_ml'));

        $this->actingAs($owner)->postJson("/api/workspace/expenses/{$exp->id}/delete")->assertOk();
        $this->assertDatabaseMissing('expenses', ['id' => $exp->id]);
        $this->assertEquals($stockStart, (int) Branch::withoutGlobalScopes()->where('id', $branchId)->value('detergent_stock_ml'));

        // 4. Jadwal Kalender Delete (Staff own pending OK, approved ditolak, Owner OK)
        $schedPending = $this->actingAs($cashier)->postJson('/api/workspace/schedules', [
            'branch_id' => $branchId,
            'user_id' => $cashier->id,
            'schedule_date' => now()->addDays(5)->toDateString(),
            'type' => 'permit',
            'shift_label' => 'Izin Test Hapus',
        ])->assertCreated();
        $schedId = $schedPending->json('schedule.id');
        $this->actingAs($cashier)->postJson("/api/workspace/schedules/{$schedId}/delete")->assertOk();
        $this->assertDatabaseMissing('staff_schedules', ['id' => $schedId]);

        $schedApproved = $this->actingAs($owner)->postJson('/api/workspace/schedules', [
            'branch_id' => $branchId,
            'user_id' => $cashier->id,
            'schedule_date' => now()->addDays(6)->toDateString(),
            'type' => 'work',
            'shift_label' => 'Shift Khusus Test',
        ])->assertCreated();
        $schedAppId = $schedApproved->json('schedule.id');
        $this->actingAs($cashier)->postJson("/api/workspace/schedules/{$schedAppId}/delete")->assertStatus(403);
        $this->actingAs($owner)->postJson("/api/workspace/schedules/{$schedAppId}/delete")->assertOk();

        // 5. Kasbon Update & Delete
        $this->actingAs($owner)->postJson('/api/workspace/loans', [
            'user_id' => $cashier->id,
            'amount' => 250000,
            'monthly_installment' => 50000,
            'reason' => 'Kasbon Awal CRUD',
        ])->assertOk();
        $loan = EmployeeLoan::withoutGlobalScopes()->where('reason', 'Kasbon Awal CRUD')->firstOrFail();

        $this->actingAs($owner)->postJson("/api/workspace/loans/{$loan->id}/update", [
            'amount' => 300000,
            'remaining_amount' => 150000,
            'monthly_installment' => 75000,
            'reason' => 'Kasbon Revisi CRUD',
        ])->assertOk()->assertJsonPath('loan.remaining_amount', 150000);

        $this->actingAs($owner)->postJson("/api/workspace/loans/{$loan->id}/delete")->assertOk();
        $this->assertDatabaseMissing('employee_loans', ['id' => $loan->id]);

        // 6. Delivery Edit & Safe Delete
        $delRes = $this->actingAs($cashier)->postJson('/api/workspace/deliveries/pickup', [
            'branch_id' => $branchId,
            'customer_name' => 'Pelanggan Jemput CRUD',
            'customer_phone' => '081344445555',
            'address' => 'Jl. Kenanga No. 1',
            'latitude' => -6.2241,
            'longitude' => 106.8592,
        ])->assertCreated();
        $delId = $delRes->json('delivery.id');
        $this->assertEquals(-6.2241, (float) $delRes->json('delivery.latitude'));

        $this->actingAs($cashier)->postJson("/api/workspace/deliveries/{$delId}/update", [
            'customer_name' => 'Pelanggan Jemput Edited',
            'address' => 'Jl. Kenanga No. 22',
            'latitude' => -6.2305,
            'longitude' => 106.8615,
            'courier_user_id' => $courier->id,
            'status' => 'assigned',
        ])->assertOk()->assertJsonPath('delivery.address', 'Jl. Kenanga No. 22');
        $this->assertEquals(106.8615, (float) Delivery::withoutGlobalScopes()->where('id', $delId)->value('longitude'));

        $this->actingAs($cashier)->postJson("/api/workspace/deliveries/{$delId}/delete")->assertOk();
        $this->assertDatabaseMissing('deliveries', ['id' => $delId]);

        // 7. Superuser Announcements & Guides CRUD
        $annRes = $this->actingAs($superuser)->postJson('/api/superuser/announcements', [
            'title' => 'Pengumuman Test CRUD',
            'message' => 'Isi pesan pengumuman test.',
            'level' => 'promo',
        ])->assertCreated();
        $annId = $annRes->json('announcement.id');

        $this->actingAs($superuser)->postJson("/api/superuser/announcements/{$annId}/update", [
            'title' => 'Pengumuman Test Updated',
            'message' => 'Isi pesan updated.',
            'level' => 'warning',
            'is_active' => false,
        ])->assertOk()->assertJsonPath('announcement.level', 'warning');

        $this->actingAs($superuser)->postJson("/api/superuser/announcements/{$annId}/delete")->assertOk();
        $this->assertDatabaseMissing('announcements', ['id' => $annId]);

        $guideRes = $this->actingAs($superuser)->postJson('/api/superuser/guides', [
            'title' => 'Panduan Test CRUD',
            'category' => 'owner',
            'summary' => 'Ringkasan test.',
            'steps' => ['Langkah 1', 'Langkah 2'],
        ])->assertCreated();
        $guideId = $guideRes->json('guide.id');

        $this->actingAs($superuser)->postJson("/api/superuser/guides/{$guideId}/update", [
            'title' => 'Panduan Test Updated',
            'category' => 'cashier',
            'summary' => 'Ringkasan updated.',
            'steps' => ['Langkah A'],
            'sort_order' => 9,
            'is_published' => false,
        ])->assertOk()->assertJsonPath('guide.category', 'cashier');

        $this->actingAs($superuser)->postJson("/api/superuser/guides/{$guideId}/delete")->assertOk();
        $this->assertDatabaseMissing('guides', ['id' => $guideId]);
    }

    public function test_owner_financial_ledger_mutations_transactions_and_shift_reconciliation_report(): void
    {
        $this->seed();

        $owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();
        $cashier = User::where('email', 'kasir@berkahlaundry.id')->firstOrFail();
        $branchId = $owner->branch_id;
        $pkgId = ServicePackage::withoutGlobalScopes()->where('tenant_id', $owner->tenant_id)->value('id');
        $custId = Customer::withoutGlobalScopes()->where('tenant_id', $owner->tenant_id)->value('id');
        $today = now()->toDateString();

        // Kasir tidak diizinkan mengakses buku mutasi & laba rugi Owner
        $this->actingAs($cashier)->getJson('/api/workspace/reports/ledger')->assertStatus(403);

        // Buat 1 order lunas QRIS & 1 order belum bayar
        $this->actingAs($cashier)->postJson('/api/workspace/orders', [
            'branch_id' => $branchId,
            'customer_id' => $custId,
            'order_type' => 'walkin',
            'total_pieces' => 5,
            'parfum_choice' => 'Sakura Fresh',
            'payment_status' => 'paid',
            'payment_method' => 'qris_toko',
            'items' => [
                ['service_package_id' => $pkgId, 'qty' => 4],
            ],
        ])->assertCreated();

        $this->actingAs($cashier)->postJson('/api/workspace/orders', [
            'branch_id' => $branchId,
            'customer_id' => $custId,
            'order_type' => 'walkin',
            'total_pieces' => 3,
            'parfum_choice' => 'Sakura Fresh',
            'payment_status' => 'unpaid',
            'payment_method' => 'cash',
            'items' => [
                ['service_package_id' => $pkgId, 'qty' => 2],
            ],
        ])->assertCreated();

        $res = $this->actingAs($owner)
            ->getJson("/api/workspace/reports/ledger?date_from={$today}&date_to={$today}&branch_id={$branchId}")
            ->assertOk();

        $data = $res->json();
        $this->assertGreaterThan(0, $data['summary']['paid_revenue']);
        $this->assertGreaterThan(0, $data['by_payment_method']['qris_toko']);
        $this->assertGreaterThanOrEqual(1, $data['summary']['unpaid_orders_count']);
        $this->assertNotEmpty($data['mutations']);
        $this->assertNotEmpty($data['transactions']);
        $this->assertEquals(
            $data['summary']['paid_revenue'] - $data['summary']['total_cash_out'],
            $data['summary']['net_cashflow']
        );

        // Saldo berjalan mutasi paling akhir (item index 0 karena descending) wajib sama dengan net_cashflow periode
        $this->assertEquals($data['summary']['net_cashflow'], $data['mutations'][0]['running_balance']);
    }

    public function test_superuser_can_inspect_repair_users_reset_pin_confirm_invoice_and_impersonate_safely(): void
    {
        $this->seed();

        $superuser = User::where('role', 'superuser')->firstOrFail();
        $owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();
        $cashier = User::where('email', 'kasir@berkahlaundry.id')->firstOrFail();
        $tenant = Tenant::findOrFail($owner->tenant_id);

        // Non-superuser wajib diblokir 403
        $this->actingAs($owner)->getJson("/api/superuser/tenants/{$tenant->id}/inspect")->assertStatus(403);
        $this->actingAs($owner)->postJson("/api/superuser/users/{$cashier->id}/update", [
            'name' => 'Hacker',
            'email' => $cashier->email,
            'role' => 'cashier',
        ])->assertStatus(403);
        $this->actingAs($owner)->postJson("/api/superuser/impersonate/{$cashier->id}")->assertStatus(403);

        // Superuser inspeksi detail tenant
        $inspect = $this->actingAs($superuser)->getJson("/api/superuser/tenants/{$tenant->id}/inspect")->assertOk();
        $this->assertGreaterThanOrEqual(4, count($inspect->json('users')));
        $this->assertNotEmpty($inspect->json('branches'));
        $this->assertTrue($inspect->json('tenant.has_owner_pin'));

        // Superuser perbaiki akun user mitra & reset password
        $this->actingAs($superuser)->postJson("/api/superuser/users/{$cashier->id}/update", [
            'name' => 'Siti Kasir Recovered',
            'email' => 'kasir-recovered@berkahlaundry.id',
            'phone' => '081200009999',
            'role' => 'admin_branch',
            'branch_id' => $cashier->branch_id,
            'is_active' => true,
            'new_password' => 'Recovered123',
        ])->assertOk()->assertJsonPath('user.role', 'admin_branch');

        $cashierFresh = $cashier->fresh();
        $this->assertEquals('kasir-recovered@berkahlaundry.id', $cashierFresh->email);
        $this->assertTrue(Hash::check('Recovered123', $cashierFresh->password));
        $this->assertTrue(AuditLog::withoutGlobalScopes()->where('action', 'SUPERUSER_USER_REPAIRED')->exists());

        // Superuser update tenant status, bonus WA, dan reset PIN Owner
        $this->actingAs($superuser)->postJson("/api/superuser/tenants/{$tenant->id}", [
            'status' => 'grace_period',
            'plan' => 'juragan_500k',
            'extend_days' => 15,
            'bonus_wa_tokens' => 50,
            'max_branches' => 20,
            'reset_owner_pin' => '5566',
        ])->assertOk();

        $tenantFresh = $tenant->fresh();
        $this->assertEquals('grace_period', $tenantFresh->status);
        $this->assertEquals(20, $tenantFresh->max_branches);
        $this->assertTrue(Hash::check('5566', $tenantFresh->owner_pin_hash));

        // Superuser konfirmasi lunas manual tagihan pending
        $invRes = $this->actingAs($owner)->postJson('/api/workspace/billing/invoices', [
            'package_code' => 'umkm_100k',
            'payment_method' => 'qris',
        ])->assertCreated();
        $invId = $invRes->json('invoice.id');

        $this->actingAs($superuser)->postJson("/api/superuser/invoices/{$invId}/mark-paid")
            ->assertOk()
            ->assertJsonPath('invoice.status', 'paid');

        // Mode Support Impersonation -> bootstrap() membaca flag impersonation -> keluar kembali ke Superuser
        $this->actingAs($superuser)->postJson("/api/superuser/impersonate/{$owner->id}")->assertOk();
        $this->assertEquals($owner->id, auth()->id());

        $bootAsOwner = $this->getJson('/api/workspace/bootstrap')->assertOk();
        $this->assertTrue($bootAsOwner->json('impersonation.active'));
        $this->assertEquals($owner->id, $bootAsOwner->json('user.id'));

        $this->postJson('/api/workspace/impersonate/leave')->assertOk();
        $this->assertEquals($superuser->id, auth()->id());

        $bootBackSuper = $this->getJson('/api/workspace/bootstrap')->assertOk();
        $this->assertNull($bootBackSuper->json('impersonation'));
        $this->assertEquals('superuser', $bootBackSuper->json('user.role'));
    }
}
