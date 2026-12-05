<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\DepositTransaction;
use App\Models\EmployeeLoan;
use App\Models\Expense;
use App\Models\Guide;
use App\Models\Order;
use App\Models\OrderComplaint;
use App\Models\OrderItem;
use App\Models\OrderProcessLog;
use App\Models\ServicePackage;
use App\Models\StaffSchedule;
use App\Models\SubscriptionInvoice;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Akun demo berpassword "password" tidak boleh masuk database produksi (termasuk superuser).
        if (app()->environment('production')) {
            $this->command?->error('DatabaseSeeder berisi akun demo berpassword lemah; tidak dijalankan di production.');

            return;
        }

        // Data demo jangan sampai memicu WA sungguhan ke nomor dummy.
        config(['services.fonnte.token' => null]);

        // 1. Akun Superuser (Platform Owner kapansaja.com)
        $superuser = User::create([
            'tenant_id' => null,
            'branch_id' => null,
            'name' => 'Founder Superuser',
            'email' => 'super@kapansaja.com',
            'phone' => '081100001111',
            'role' => 'superuser',
            'password' => 'password',
            'is_active' => true,
        ]);

        // 2. Panduan Bawaan (Kontekstual per Window Desktop)
        $guides = [
            [
                'slug' => 'panduan-kasir-cepat',
                'title' => 'Cara Input Kasir & Cetak Struk dalam 30 Detik',
                'category' => 'kasir',
                'window_key' => 'pos',
                'summary' => 'Panduan kasir baru menerima cucian kiloan, satuan, sepatu, hingga karpet meteran.',
                'sort_order' => 1,
                'steps_json' => [
                    'Tekan ikon Kasir Baru (atau tombol keyboard F2) di layar utama.',
                    'Pilih pelanggan lama atau ketik Nama & No. WA pelanggan baru. Perhatikan kotak kuning jika pelanggan punya catatan alergi parfum!',
                    'Wajib isi Jumlah Potong (Pcs) walaupun cucian kiloan agar tidak ada komplain baju hilang.',
                    'Untuk Karpet/Gorden, pilih paket Meteran lalu isi Panjang x Lebar (m2) otomatis terhitung.',
                    'Isi catatan kondisi awal (misal: noda luntur / kancing lepas) lalu klik Simpan & Cetak Struk.',
                ],
            ],
            [
                'slug' => 'panduan-proses-komisi',
                'title' => 'Monitoring Proses Produksi & Klaim Komisi Staf',
                'category' => 'produksi',
                'window_key' => 'process',
                'summary' => 'Cara staf cuci & setrika memindahkan tahap cucian, mengisi nomor rak, dan mengumpulkan komisi otomatis.',
                'sort_order' => 2,
                'steps_json' => [
                    'Buka ikon Proses & Rak. Cucian berlabel MERAH (Express / Hampir Telat) wajib dikerjakan lebih dulu.',
                    'Klik tombol Lanjut Tahap pada kartu cucian saat selesai mencuci atau menyetrika.',
                    'Komisi per Kg otomatis masuk ke tabungan gaji staf sesuai berat resmi nota kasir (anti selisih!).',
                    'Saat tahap Packing selesai, masukkan Kode Rak (contoh: Rak A-02) agar kasir mudah mencari barang.',
                ],
            ],
            [
                'slug' => 'panduan-tutup-kasir-buta',
                'title' => 'SOP Tutup Shift Kasir Anti-Selisih (Blind Cash Count)',
                'category' => 'keamanan',
                'window_key' => 'shift',
                'summary' => 'Mencegah kebocoran uang tunai di laci kasir saat pergantian shift.',
                'sort_order' => 3,
                'steps_json' => [
                    'Hitung uang tunai fisik yang ada di laci kasir saat akhir shift.',
                    'Masukkan angka hasil hitungan ke jendela Tutup Kasir & Pengeluaran.',
                    'Sistem akan mencocokkan otomatis dengan uang masuk tunai dikurangi pengeluaran toko hari itu.',
                    'Jika ada selisih minus, catatan otomatis terkirim ke layar Laporan Anti-Curang milik Owner.',
                ],
            ],
            [
                'slug' => 'panduan-gaji-cabang',
                'title' => 'Kelola Karyawan, Absensi, Slip Gaji & Multi-Cabang',
                'category' => 'owner',
                'window_key' => 'payroll',
                'summary' => 'Cara menghitung gaji pokok + uang makan + komisi kiloan otomatis dikurangi kasbon.',
                'sort_order' => 4,
                'steps_json' => [
                    'Staf melakukan Absen Masuk & Pulang setiap hari lewat ikon Absensi.',
                    'Buka ikon Karyawan & Gaji, lalu klik Hitung & Terbitkan Slip Gaji periode berjalan.',
                    'Sistem otomatis menjumlahkan Gaji Pokok + (Hadir x Uang Makan) + Komisi Cuci/Setrika/Kurir - Cicilan Kasbon.',
                    'Paket Rp 100.000 sudah gratis hingga 3 cabang! Untuk membuka cabang ke-4 s/d 15, aktifkan Paket Juragan Rp 500.000.',
                ],
            ],
        ];

        foreach ($guides as $g) {
            Guide::create($g);
        }

        Announcement::create([
            'title' => 'Selamat Datang di KapanSaja Laundry!',
            'message' => 'Kelola cabang, kasir, absensi GPS 300m, dan rekap gaji dari laundry.kapansaja.com. Gratis bulan pertama & gratis hingga 3 cabang!',
            'level' => 'promo',
            'is_active' => true,
            'created_by' => $superuser->id,
        ]);

        // 3. Tenant Contoh #1: Berkah Bersih Laundry (Trial Bulan Pertama -> Paket 100rb, 2 Cabang)
        $tenant1 = Tenant::create([
            'name' => 'Berkah Bersih Laundry',
            'slug' => 'berkah-bersih-laundry',
            'owner_name' => 'Budi Santoso',
            'phone_wa' => '6281288889999',
            'plan' => 'umkm_100k',
            'status' => 'active',
            'max_branches' => 3,
            'trial_ends_at' => now()->addDays(24),
            'subscription_ends_at' => now()->addDays(24),
            'wa_token_balance' => 40,
            'owner_pin_hash' => Hash::make('1234'),
        ]);

        $branchTebet = Branch::create([
            'tenant_id' => $tenant1->id,
            'code' => 'TBT-01',
            'name' => 'Cabang Utama Tebet',
            'address' => 'Jl. Tebet Raya No. 45, Jakarta Selatan',
            'phone_wa' => '6281288889999',
            'latitude' => -6.2261000,
            'longitude' => 106.8583000,
            'gps_radius_meters' => 300,
            'free_delivery_min_kg' => 5,
            'delivery_fee_flat' => 10000,
            'receipt_footer_terms' => 'Klaim maks 1x24 jam sejak diambil disertai nota. Ganti rugi kehilangan/kerusakan kelalaian toko maks 10x tarif cuci item terkait. Barang tidak diambil >30 hari di luar tanggung jawab kami.',
            'detergent_stock_ml' => 8500,
            'detergent_ml_per_kg' => 35,
            'is_main' => true,
            'is_active' => true,
        ]);

        $branchKemang = Branch::create([
            'tenant_id' => $tenant1->id,
            'code' => 'KMG-02',
            'name' => 'Cabang Kemang Timur',
            'address' => 'Jl. Kemang Timur No. 12, Jakarta Selatan',
            'phone_wa' => '6281277776666',
            'latitude' => -6.2607000,
            'longitude' => 106.8133000,
            'gps_radius_meters' => 300,
            'free_delivery_min_kg' => 5,
            'delivery_fee_flat' => 12000,
            'receipt_footer_terms' => 'Klaim maks 1x24 jam sejak diambil disertai nota. Ganti rugi maks 10x biaya cuci.',
            'detergent_stock_ml' => 6200,
            'detergent_ml_per_kg' => 35,
            'is_main' => false,
            'is_active' => true,
        ]);

        $owner1 = User::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'name' => 'Budi Santoso (Owner)',
            'email' => 'owner@berkahlaundry.id',
            'phone' => '081288889999',
            'role' => 'owner',
            'password' => 'password',
            'base_salary' => 0,
            'daily_meal_allowance' => 0,
            'overtime_rate_per_hour' => 0,
            'courier_commission_per_trip' => 0,
            'shift_start' => '08:00',
            'shift_end' => '17:00',
            'weekly_day_off' => 'Minggu',
        ]);

        $cashier1 = User::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'name' => 'Rina Kasir',
            'email' => 'kasir@berkahlaundry.id',
            'phone' => '081311112222',
            'role' => 'cashier',
            'password' => 'password',
            'base_salary' => 1800000,
            'daily_meal_allowance' => 25000,
            'overtime_rate_per_hour' => 12000,
            'late_penalty_per_occurrence' => 10000,
            'courier_commission_per_trip' => 0,
            'shift_start' => '08:00',
            'shift_end' => '17:00',
            'weekly_day_off' => 'Selasa',
            'join_date' => now()->subMonths(8)->toDateString(),
        ]);

        $ironStaff1 = User::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'name' => 'Bu Sari (Produksi/Setrika)',
            'email' => 'setrika@berkahlaundry.id',
            'phone' => '081333334444',
            'role' => 'production',
            'password' => 'password',
            'base_salary' => 1200000,
            'daily_meal_allowance' => 20000,
            'overtime_rate_per_hour' => 10000,
            'late_penalty_per_occurrence' => 10000,
            'courier_commission_per_trip' => 0,
            'shift_start' => '08:00',
            'shift_end' => '17:00',
            'weekly_day_off' => 'Kamis',
            'join_date' => now()->subMonths(14)->toDateString(),
        ]);

        $courier1 = User::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'name' => 'Dimas Kurir',
            'email' => 'kurir@berkahlaundry.id',
            'phone' => '081355556666',
            'role' => 'courier',
            'password' => 'password',
            'base_salary' => 1300000,
            'daily_meal_allowance' => 25000,
            'overtime_rate_per_hour' => 10000,
            'late_penalty_per_occurrence' => 0,
            'courier_commission_per_trip' => 4000,
            'shift_start' => '09:00',
            'shift_end' => '18:00',
            'weekly_day_off' => 'Rabu',
            'join_date' => now()->subMonths(4)->toDateString(),
        ]);

        // Paket Layanan Lengkap (Kg, Express, Satuan, Meteran m2 Karpet)
        $pkgKiloan = ServicePackage::create([
            'tenant_id' => $tenant1->id,
            'name' => 'Cuci Komplit Setrika (Reguler)',
            'category' => 'kiloan',
            'unit_type' => 'kg',
            'price' => 8000,
            'min_qty' => 3,
            'estimated_hours' => 48,
            'commission_wash_per_unit' => 400,
            'commission_iron_per_unit' => 1000,
            'commission_pack_per_unit' => 200,
        ]);

        $pkgExpress = ServicePackage::create([
            'tenant_id' => $tenant1->id,
            'name' => 'Kilat Express 6 Jam (Cuci Setrika)',
            'category' => 'express',
            'unit_type' => 'kg',
            'price' => 15000,
            'min_qty' => 2,
            'estimated_hours' => 6,
            'commission_wash_per_unit' => 600,
            'commission_iron_per_unit' => 1500,
            'commission_pack_per_unit' => 300,
        ]);

        $pkgSepatu = ServicePackage::create([
            'tenant_id' => $tenant1->id,
            'name' => 'Deep Clean Sepatu Sneakers',
            'category' => 'satuan',
            'unit_type' => 'pcs',
            'price' => 35000,
            'min_qty' => 1,
            'estimated_hours' => 72,
            'commission_wash_per_unit' => 5000,
            'commission_iron_per_unit' => 0,
            'commission_pack_per_unit' => 1000,
        ]);

        $pkgBedcover = ServicePackage::create([
            'tenant_id' => $tenant1->id,
            'name' => 'Bedcover King Size',
            'category' => 'satuan',
            'unit_type' => 'pcs',
            'price' => 40000,
            'min_qty' => 1,
            'estimated_hours' => 48,
            'commission_wash_per_unit' => 3000,
            'commission_iron_per_unit' => 2000,
            'commission_pack_per_unit' => 1000,
        ]);

        $pkgKarpet = ServicePackage::create([
            'tenant_id' => $tenant1->id,
            'name' => 'Cuci Karpet Turki / Permadani (Meteran)',
            'category' => 'meteran',
            'unit_type' => 'm2',
            'price' => 20000,
            'min_qty' => 1,
            'estimated_hours' => 96,
            'commission_wash_per_unit' => 2500,
            'commission_iron_per_unit' => 0,
            'commission_pack_per_unit' => 500,
        ]);

        $pkgSatuanBaju = ServicePackage::create([
            'tenant_id' => $tenant1->id,
            'name' => 'Cuci Satuan Jas / Kebaya / Gaun',
            'category' => 'satuan',
            'unit_type' => 'pcs',
            'price' => 25000,
            'min_qty' => 1,
            'estimated_hours' => 48,
            'commission_wash_per_unit' => 2500,
            'commission_iron_per_unit' => 2000,
            'commission_pack_per_unit' => 500,
        ]);

        // Pelanggan dengan Catatan Permanen & B2B
        $custRatna = Customer::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'name' => 'Ibu Ratna Wijaya',
            'phone_wa' => '6281290001111',
            'address' => 'Jl. Tebet Barat Dalam IV No. 19',
            'is_b2b' => false,
            'permanent_notes' => 'ALERGI parfum menyengat! Wajib pakai Sakura lembut & pisahkan baju bayi putih.',
            'deposit_balance_rp' => 50000,
            'deposit_balance_kg' => 12.5,
            'total_orders_count' => 8,
        ]);

        DepositTransaction::create([
            'tenant_id' => $tenant1->id,
            'customer_id' => $custRatna->id,
            'branch_id' => $branchTebet->id,
            'type' => 'opening_balance',
            'amount_rp' => 50000,
            'balance_after_rp' => 50000,
            'notes' => 'Saldo awal (data contoh)',
        ]);

        $custAndi = Customer::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'name' => 'Kak Andi Pratama',
            'phone_wa' => '6281290002222',
            'address' => 'Apartemen Lavande Tower B Lt. 12',
            'is_b2b' => false,
            'permanent_notes' => 'Suka parfum Akasia kuat, lipat kemeja jangan sampai kusut kerah.',
            'deposit_balance_rp' => 0,
            'deposit_balance_kg' => 0,
            'total_orders_count' => 3,
        ]);

        $custKosB2B = Customer::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'name' => 'Guest House & Kos Melati (B2B)',
            'phone_wa' => '6281290003333',
            'address' => 'Jl. Bukit Duri Tanjakan No. 8',
            'is_b2b' => true,
            'permanent_notes' => 'Klien rutin sprei & handuk. Tagihan rekap faktur bulanan setiap tanggal 28.',
            'deposit_balance_rp' => 0,
            'deposit_balance_kg' => 0,
            'total_orders_count' => 14,
        ]);

        // Contoh Order 1: Siap Ambil di Rak A-02 (Belum Lunas)
        $order1 = Order::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'customer_id' => $custRatna->id,
            'created_by_user_id' => $cashier1->id,
            'invoice_code' => 'INV-TBT-261101',
            'public_tracking_token' => Str::random(32),
            'order_type' => 'walkin',
            'total_pieces' => 18,
            'total_weight_kg' => 5.5,
            'parfum_choice' => 'Sakura Lembut',
            'rack_location' => 'Rak A-02',
            'process_status' => 'ready',
            'payment_status' => 'unpaid',
            'subtotal_amount' => 44000,
            'total_amount' => 44000,
            'due_at' => now()->addHours(5),
            'precheck_condition_notes' => '1 kaos anak ada noda coklat lama di lengan kiri.',
        ]);

        OrderItem::create([
            'order_id' => $order1->id,
            'service_package_id' => $pkgKiloan->id,
            'package_name' => $pkgKiloan->name,
            'unit_type' => 'kg',
            'qty' => 5.5,
            'unit_price' => 8000,
            'subtotal' => 44000,
        ]);

        OrderProcessLog::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'order_id' => $order1->id,
            'stage' => 'washing',
            'handled_by_user_id' => $ironStaff1->id,
            'handled_by_name' => $ironStaff1->name,
            'qty_processed' => 5.5,
            'commission_earned_rp' => 2200,
            'completed_at' => now()->subHours(10),
        ]);

        OrderProcessLog::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'order_id' => $order1->id,
            'stage' => 'ironing',
            'handled_by_user_id' => $ironStaff1->id,
            'handled_by_name' => $ironStaff1->name,
            'qty_processed' => 5.5,
            'commission_earned_rp' => 5500,
            'completed_at' => now()->subHours(4),
        ]);

        // Contoh Order 2: Express Hampir Deadline (Sedang Setrika) + Antar Jemput
        $order2 = Order::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'customer_id' => $custAndi->id,
            'created_by_user_id' => $cashier1->id,
            'invoice_code' => 'INV-TBT-261102',
            'public_tracking_token' => Str::random(32),
            'order_type' => 'pickup_delivery',
            'total_pieces' => 11,
            'total_weight_kg' => 3.2,
            'parfum_choice' => 'Akasia Strong',
            'process_status' => 'ironing',
            'payment_status' => 'paid',
            'payment_method' => 'cash',
            'subtotal_amount' => 83000,
            'delivery_fee_amount' => 10000,
            'total_amount' => 93000,
            'paid_at' => now()->subHours(3),
            'due_at' => now()->addHours(2),
            'precheck_condition_notes' => 'Sepatu putih bagian sol depan agak menguning dari awal.',
        ]);

        OrderItem::create([
            'order_id' => $order2->id,
            'service_package_id' => $pkgExpress->id,
            'package_name' => $pkgExpress->name,
            'unit_type' => 'kg',
            'qty' => 3.2,
            'unit_price' => 15000,
            'subtotal' => 48000,
        ]);

        OrderItem::create([
            'order_id' => $order2->id,
            'service_package_id' => $pkgSepatu->id,
            'package_name' => $pkgSepatu->name,
            'unit_type' => 'pcs',
            'qty' => 1,
            'unit_price' => 35000,
            'subtotal' => 35000,
            'item_notes' => 'Nike Air Force Putih Uk 42',
        ]);

        Delivery::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'order_id' => $order2->id,
            'direction' => 'dropoff',
            'courier_user_id' => $courier1->id,
            'customer_name' => $custAndi->name,
            'customer_phone' => $custAndi->phone_wa,
            'address' => $custAndi->address,
            'latitude' => -6.2315,
            'longitude' => 106.8524,
            'delivery_fee' => 10000,
            'cod_amount_to_collect' => 0,
            'courier_commission_rp' => 4000,
            'status' => 'assigned',
        ]);

        Delivery::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'order_id' => null,
            'direction' => 'pickup',
            'courier_user_id' => null,
            'customer_name' => 'Bu Sari Wijaya',
            'customer_phone' => '081288112233',
            'address' => 'Jl. Tebet Timur Dalam Raya No. 18, Jakarta Selatan',
            'latitude' => -6.2224,
            'longitude' => 106.8632,
            'delivery_fee' => 0,
            'cod_amount_to_collect' => 0,
            'courier_commission_rp' => 4000,
            'status' => 'pending',
        ]);

        // Contoh Order 3: Karpet Meteran (P x L) di Antrian Cuci
        $order3 = Order::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'customer_id' => $custKosB2B->id,
            'created_by_user_id' => $cashier1->id,
            'invoice_code' => 'INV-TBT-261103',
            'public_tracking_token' => Str::random(32),
            'order_type' => 'b2b',
            'total_pieces' => 2,
            'total_weight_kg' => 0,
            'parfum_choice' => 'Downy Mistik',
            'process_status' => 'queued',
            'payment_status' => 'b2b_billed',
            'b2b_batch_code' => 'B2B-MELATI-NOV26',
            'subtotal_amount' => 120000,
            'total_amount' => 120000,
            'due_at' => now()->addHours(48),
            'precheck_condition_notes' => 'Karpet ruang tamu ukuran 2m x 3m (6 m2).',
        ]);

        OrderItem::create([
            'order_id' => $order3->id,
            'service_package_id' => $pkgKarpet->id,
            'package_name' => $pkgKarpet->name,
            'unit_type' => 'm2',
            'qty' => 6,
            'length_m' => 3.0,
            'width_m' => 2.0,
            'unit_price' => 20000,
            'subtotal' => 120000,
        ]);

        // Contoh Order 4: Overdue (Melewati Estimasi Selesai) + Satuan & Catatan Khusus
        $order4 = Order::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'customer_id' => $custAndi->id,
            'created_by_user_id' => $cashier1->id,
            'invoice_code' => 'INV-TBT-261104',
            'public_tracking_token' => Str::random(32),
            'order_type' => 'walkin',
            'total_pieces' => 5,
            'total_weight_kg' => 3,
            'parfum_choice' => 'Akasia Strong',
            'process_status' => 'washing',
            'payment_status' => 'unpaid',
            'subtotal_amount' => 49000,
            'total_amount' => 49000,
            'due_at' => now()->subHours(5),
            'precheck_condition_notes' => 'Pisah baju putih, jangan disetrika terlalu panas!',
        ]);

        OrderItem::create([
            'order_id' => $order4->id,
            'service_package_id' => $pkgKiloan->id,
            'package_name' => $pkgKiloan->name,
            'unit_type' => 'kg',
            'qty' => 3,
            'unit_price' => 8000,
            'subtotal' => 24000,
            'item_notes' => 'Aktual 2.2 kg, ditagih min. 3 kg, Lipat kemeja kerja rapi',
        ]);

        OrderItem::create([
            'order_id' => $order4->id,
            'service_package_id' => $pkgSatuanBaju->id,
            'package_name' => $pkgSatuanBaju->name,
            'unit_type' => 'pcs',
            'qty' => 1,
            'unit_price' => 25000,
            'subtotal' => 25000,
            'item_notes' => '1 Jas hitam, pakai hanger dan cover plastik',
        ]);

        // Contoh Komplain Baju Hilang pada Order 1 (Menunggu Tindak Lanjut Owner/Kasir)
        OrderComplaint::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'order_id' => $order1->id,
            'reported_by_user_id' => $cashier1->id,
            'reported_by_name' => $cashier1->name,
            'type' => 'missing_item',
            'missing_item_desc' => '1 kemeja biru lengan panjang',
            'missing_qty' => 1,
            'description' => 'Pelanggan melapor 1 kemeja biru belum ditemukan saat serah terima dari rak.',
            'status' => 'open',
        ]);

        // Shift Kasir Terbuka, Pengeluaran, Absensi, Kasbon & Log Keamanan
        CashierShift::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'cashier_user_id' => $cashier1->id,
            'cashier_name' => $cashier1->name,
            'opening_cash' => 200000,
            'system_expected_cash' => 268000,
            'status' => 'open',
            'opened_at' => now()->subHours(5),
        ]);

        Expense::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'created_by_user_id' => $cashier1->id,
            'category' => 'gas_listrik',
            'title' => 'Isi Tabung Gas LPG 12kg Mesin Pengering',
            'amount' => 215000,
            'expense_date' => now()->toDateString(),
        ]);

        Expense::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'created_by_user_id' => $owner1->id,
            'category' => 'deterjen_parfum',
            'title' => 'Beli Jerigen Deterjen Cair 5L & Parfum Sakura 2L',
            'amount' => 145000,
            'detergent_added_ml' => 5000,
            'expense_date' => now()->toDateString(),
        ]);

        foreach ([$cashier1, $ironStaff1, $courier1] as $idx => $staff) {
            Attendance::create([
                'tenant_id' => $tenant1->id,
                'branch_id' => $branchTebet->id,
                'user_id' => $staff->id,
                'work_date' => now()->toDateString(),
                'clock_in_at' => now()->subHours(8),
                'clock_out_at' => $idx === 1 ? now() : null,
                'worked_hours' => $idx === 1 ? 9.5 : 8.0,
                'late_minutes' => $idx === 2 ? 15 : 0,
                'overtime_hours' => $idx === 1 ? 1.5 : 0,
                'gps_distance_meters' => 45 + ($idx * 30),
                'selfie_note' => 'Dalam Radius 300m Cabang',
                'status' => $idx === 2 ? 'late' : 'present',
            ]);
        }

        // Jadwal Kalender Kerja, Libur Gilir & Cuti
        StaffSchedule::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'user_id' => $cashier1->id,
            'schedule_date' => now()->addDays(1)->toDateString(),
            'type' => 'day_off',
            'shift_label' => 'Libur Mingguan',
            'notes' => 'Jatah libur rutin hari Selasa',
            'approval_status' => 'approved',
        ]);

        StaffSchedule::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'user_id' => $ironStaff1->id,
            'schedule_date' => now()->addDays(2)->toDateString(),
            'type' => 'leave',
            'shift_label' => 'Cuti Acara Keluarga',
            'notes' => 'Izin pulang kampung 1 hari',
            'approval_status' => 'approved',
        ]);

        StaffSchedule::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'user_id' => $courier1->id,
            'schedule_date' => now()->addDays(3)->toDateString(),
            'type' => 'permit',
            'shift_label' => 'Izin Urusan Keluarga',
            'notes' => 'Mengantar orang tua kontrol ke klinik',
            'approval_status' => 'pending',
            'requested_by_user_id' => $courier1->id,
        ]);

        EmployeeLoan::create([
            'tenant_id' => $tenant1->id,
            'user_id' => $ironStaff1->id,
            'amount' => 150000,
            'remaining_amount' => 150000,
            'monthly_installment' => 50000,
            'reason' => 'Kasbon bayar SPP sekolah anak',
            'loan_date' => now()->subDays(5)->toDateString(),
            'is_settled' => false,
        ]);

        AuditLog::create([
            'tenant_id' => $tenant1->id,
            'branch_id' => $branchTebet->id,
            'actor_user_id' => $cashier1->id,
            'actor_name' => $cashier1->name,
            'action' => 'PIN_OWNER_APPROVED',
            'severity' => 'info',
            'target_ref' => 'SHIFT-OPEN',
            'description' => 'Shift pagi dibuka dengan modal laci Rp 200.000.',
        ]);

        // 4. Tenant Contoh #2: Cemerlang Juragan Laundry (Paket 500rb Berbayar, 4 Cabang) untuk Demo Superuser MRR
        $tenant2 = Tenant::create([
            'name' => 'Cemerlang Juragan Laundry',
            'slug' => 'cemerlang-juragan-laundry',
            'owner_name' => 'Hendra Wijaya',
            'phone_wa' => '628119998887',
            'plan' => 'juragan_500k',
            'status' => 'active',
            'max_branches' => 15,
            'trial_ends_at' => now()->subDays(40),
            'subscription_ends_at' => now()->addDays(20),
            'wa_token_balance' => 320,
            'owner_pin_hash' => Hash::make('9999'),
        ]);

        foreach (['Cabang BSD', 'Cabang Bintaro', 'Cabang Alam Sutera', 'Cabang Gading Serpong'] as $idx => $bName) {
            Branch::create([
                'tenant_id' => $tenant2->id,
                'code' => 'CML-0'.($idx + 1),
                'name' => $bName,
                'address' => 'Tangerang Selatan',
                'phone_wa' => '628119998887',
                'is_main' => $idx === 0,
                'is_active' => true,
            ]);
        }

        SubscriptionInvoice::create([
            'tenant_id' => $tenant2->id,
            'invoice_number' => 'SUB-202611-0001',
            'type' => 'juragan_500k',
            'amount' => 500000,
            'months_added' => 1,
            'payment_method' => 'qris',
            'payment_reference' => 'QRIS-PAID-88291',
            'status' => 'paid',
            'paid_at' => now()->subDays(10),
        ]);
    }
}
