import Dexie from 'dexie';
import { formatRp, localDateStr } from './dataAdapter';

const VISITOR_KEY = 'kapansaja_laundry_demo_visitor';

export function getOrCreateVisitorCode() {
    let code = localStorage.getItem(VISITOR_KEY);
    if (!code) {
        code = 'V-' + Math.random().toString(36).substring(2, 6).toUpperCase();
        localStorage.setItem(VISITOR_KEY, code);
    }
    return code;
}

const db = new Dexie('KapanSajaLaundryDemo_v6');
db.version(1).stores({
    meta: 'key',
    branches: '++id, is_active',
    packages: '++id, category',
    customers: '++id, phone_wa',
    orders: '++id, branch_id, process_status, invoice_code',
    complaints: '++id, branch_id, order_id, status',
    deliveries: '++id, branch_id, status',
    staff: '++id, role',
    attendances: '++id, branch_id, user_id, work_date',
    schedules: '++id, branch_id, user_id, schedule_date',
    loans: '++id, user_id, is_settled',
    payrolls: '++id, user_id, period_label',
    shifts: '++id, branch_id, status',
    expenses: '++id, branch_id',
    audit_logs: '++id',
    invoices: '++id, status',
});
db.version(2).stores({ deposit_transactions: '++id, customer_id' });

// Cermin Customer::adjustDeposit di server: ubah saldo + catat riwayat dalam satu jalur.
async function adjustDemoDeposit(customerId, amountRp, type, extra = {}) {
    const cust = await db.customers.get(Number(customerId));
    const balanceAfter = Number(cust.deposit_balance_rp || 0) + amountRp;
    if (balanceAfter < 0) {
        throw new Error('Saldo Deposit Rupiah pelanggan tidak mencukupi.');
    }
    await db.customers.update(cust.id, { deposit_balance_rp: balanceAfter });
    await db.deposit_transactions.add({
        customer_id: cust.id,
        type,
        amount_rp: amountRp,
        balance_after_rp: balanceAfter,
        payment_method: null,
        notes: null,
        order: null,
        actor: { name: 'Kasir (Mode Demo)' },
        created_at: new Date().toISOString(),
        ...extra,
    });
}

const DEMO_GUIDES = [
    {
        id: 1,
        title: 'Cara Input Kasir & Cetak Struk dalam 30 Detik',
        category: 'kasir',
        window_key: 'pos',
        summary: 'Panduan kasir baru menerima cucian kiloan, satuan, sepatu, hingga karpet meteran.',
        steps_json: [
            'Klik ikon Kasir Baru (atau tombol keyboard F2) di layar Desktop.',
            'Pilih pelanggan lama atau tambah cepat. Perhatikan kotak kuning jika pelanggan punya catatan alergi parfum!',
            'Wajib isi Jumlah Potong (Pcs) walaupun cucian kiloan agar bebas komplain baju hilang.',
            'Untuk Karpet/Gorden, pilih paket Meteran lalu isi Panjang x Lebar (m2) otomatis dihitung.',
            'Klik Simpan & Lihat Struk untuk mencoba cetak thermal 58mm/80mm atau simulasi WA pelanggan.',
        ],
    },
    {
        id: 2,
        title: 'Monitoring Proses Produksi & Klaim Komisi Otomatis',
        category: 'produksi',
        window_key: 'process',
        summary: 'Cara staf cuci & setrika memindahkan tahap cucian, mengisi nomor rak, dan mengumpulkan komisi.',
        steps_json: [
            'Buka ikon Proses & Rak. Cucian berlabel MERAH (Express / Hampir Telat) diprioritaskan paling atas.',
            'Klik tombol Lanjut Tahap saat selesai mencuci atau menyetrika.',
            'Komisi Rp/Kg otomatis tercatat ke buku gaji staf sesuai berat resmi nota kasir (anti kecurangan!).',
            'Saat tahap Packing selesai, isi Lokasi Rak (misal: Rak A-03) agar kasir mudah menyerahkan cucian.',
        ],
    },
    {
        id: 3,
        title: 'Tutup Kasir Buta (Blind Cash Count) & PIN Owner',
        category: 'keamanan',
        window_key: 'shift',
        summary: 'Cara mencegah kebocoran uang laci kasir dan pembatalan nota diam-diam.',
        steps_json: [
            'Di Mode Demo, PIN Rahasia Owner diset ke angka: 1234.',
            'Coba batalkan nota di menu Ambil & Bayar dengan PIN salah (misal 0000) -> otomatis tercatat di Log Anti-Curang Owner!',
            'Saat Tutup Shift, kasir wajib mengetik uang fisik di laci tanpa melihat angka seharusnya di sistem.',
        ],
    },
    {
        id: 4,
        title: 'Aturan Gratis 3 Cabang & Mesin Hitung Slip Gaji',
        category: 'owner',
        window_key: 'payroll',
        summary: 'Simulasi kuota cabang Paket Rp 100rb vs Paket Juragan Rp 500rb serta penerbitan Slip Gaji.',
        steps_json: [
            'Paket UMKM Rp 100.000 gratis bulan pertama dan sudah gratis hingga 3 cabang pertama!',
            'Coba tambah cabang di ikon Cabang & Layanan: cabang ke-3 gratis, cabang ke-4 otomatis meminta upgrade Paket Juragan Rp 500rb.',
            'Buka ikon Karyawan & Gaji lalu klik Terbitkan Slip Gaji Otomatis untuk menggabungkan Gaji Pokok + Uang Makan + Komisi - Kasbon.',
        ],
    },
];

async function ensureSeeded() {
    const seeded = await db.meta.get('seeded');
    if (seeded) return;

    const visitorCode = getOrCreateVisitorCode();
    const nowIso = new Date().toISOString();
    const today = nowIso.slice(0, 10);

    await db.meta.bulkPut([
        { key: 'seeded', value: true },
        { key: 'active_role', value: 'owner' },
        {
            key: 'tenant',
            value: {
                id: 999,
                name: `Berkah Laundry Demo (${visitorCode})`,
                owner_name: 'Pengunjung Demo',
                phone_wa: '6281200009999',
                plan: 'umkm_100k',
                status: 'active',
                max_branches: 3,
                days_remaining: 30,
                wa_token_balance: 25,
                owner_pin: '1234',
                parfum_options: ['Sakura Fresh', 'Sakura Lembut', 'Akasia Strong', 'Downy Mistik', 'Tanpa Parfum'],
            },
        },
    ]);

    const b1Id = await db.branches.add({
        code: 'DMO-01',
        name: 'Cabang Utama (Demo)',
        address: 'Jl. Sudirman No. 10 (Data Lokal Browser Anda)',
        phone_wa: '6281200009999',
        latitude: -6.2261,
        longitude: 106.8583,
        gps_radius_meters: 300,
        free_delivery_min_kg: 5,
        delivery_fee_flat: 10000,
        detergent_stock_ml: 9200,
        detergent_ml_per_kg: 35,
        receipt_footer_terms: 'Klaim maks 1x24 jam disertai nota. Ganti rugi kelalaian maks 10x tarif cuci item terkait.',
        is_main: true,
        is_active: true,
    });

    await db.branches.add({
        code: 'DMO-02',
        name: 'Cabang Kedua Gratis (Demo)',
        address: 'Jl. Melawai Raya No. 8',
        phone_wa: '6281200008888',
        latitude: -6.2607,
        longitude: 106.8133,
        gps_radius_meters: 300,
        free_delivery_min_kg: 5,
        delivery_fee_flat: 10000,
        detergent_stock_ml: 7500,
        detergent_ml_per_kg: 35,
        receipt_footer_terms: 'Klaim maks 1x24 jam disertai nota. Ganti rugi maks 10x tarif cuci.',
        is_main: false,
        is_active: true,
    });

    const staffIds = await db.staff.bulkAdd(
        [
            { name: 'Anda (Owner Demo)', email: 'owner@demo.local', phone: '08120001', role: 'owner', branch_id: b1Id, base_salary: 0, daily_meal_allowance: 0, overtime_rate_per_hour: 0, courier_commission_per_trip: 0, late_penalty_per_occurrence: 0, shift_start: '08:00', shift_end: '17:00', weekly_day_off: 'Minggu', join_date: '2025-01-01', is_active: true },
            { name: 'Mbak Dinda (Kasir)', email: 'kasir@demo.local', phone: '08120002', role: 'cashier', branch_id: b1Id, base_salary: 1800000, daily_meal_allowance: 25000, overtime_rate_per_hour: 12000, courier_commission_per_trip: 0, late_penalty_per_occurrence: 15000, shift_start: '08:00', shift_end: '17:00', weekly_day_off: 'Selasa', join_date: '2025-03-10', is_active: true },
            { name: 'Bu Yuni (Setrika & Cuci)', email: 'produksi@demo.local', phone: '08120003', role: 'production', branch_id: b1Id, base_salary: 1200000, daily_meal_allowance: 20000, overtime_rate_per_hour: 10000, courier_commission_per_trip: 0, late_penalty_per_occurrence: 10000, shift_start: '08:00', shift_end: '17:00', weekly_day_off: 'Kamis', join_date: '2025-05-01', is_active: true },
            { name: 'Rizky (Kurir Jemput)', email: 'kurir@demo.local', phone: '08120004', role: 'courier', branch_id: b1Id, base_salary: 1300000, daily_meal_allowance: 25000, overtime_rate_per_hour: 10000, courier_commission_per_trip: 4000, late_penalty_per_occurrence: 10000, shift_start: '09:00', shift_end: '18:00', weekly_day_off: 'Rabu', join_date: '2025-08-15', is_active: true },
        ],
        { allKeys: true }
    );

    const pkgIds = await db.packages.bulkAdd(
        [
            { name: 'Cuci Komplit Setrika (Reguler)', category: 'kiloan', unit_type: 'kg', price: 8000, min_qty: 3, estimated_hours: 48, commission_wash_per_unit: 400, commission_iron_per_unit: 1000, commission_pack_per_unit: 200, is_active: true },
            { name: 'Kilat Express 6 Jam', category: 'express', unit_type: 'kg', price: 15000, min_qty: 2, estimated_hours: 6, commission_wash_per_unit: 600, commission_iron_per_unit: 1500, commission_pack_per_unit: 300, is_active: true },
            { name: 'Cuci Satuan Jas / Kebaya / Gaun', category: 'satuan', unit_type: 'pcs', price: 25000, min_qty: 1, estimated_hours: 48, commission_wash_per_unit: 2500, commission_iron_per_unit: 2000, commission_pack_per_unit: 500, is_active: true },
            { name: 'Deep Clean Sepatu Sneakers', category: 'satuan', unit_type: 'pcs', price: 35000, min_qty: 1, estimated_hours: 72, commission_wash_per_unit: 5000, commission_iron_per_unit: 0, commission_pack_per_unit: 1000, is_active: true },
            { name: 'Cuci Karpet Meteran (P x L)', category: 'meteran', unit_type: 'm2', price: 20000, min_qty: 1, estimated_hours: 96, commission_wash_per_unit: 2500, commission_iron_per_unit: 0, commission_pack_per_unit: 500, is_active: true },
        ],
        { allKeys: true }
    );

    const custIds = await db.customers.bulkAdd(
        [
            { branch_id: b1Id, name: 'Ibu Siska Amelia', phone_wa: '6281288001122', address: 'Komplek Griya Asri Blok C4', is_b2b: false, permanent_notes: 'ALERGI parfum tajam! Wajib Sakura Lembut & pisah kerudung putih.', deposit_balance_rp: 75000, deposit_balance_kg: 0, total_orders_count: 5 },
            { branch_id: b1Id, name: 'Pak Reza Mahendra', phone_wa: '6281288003344', address: 'Kost Eksklusif Emerald Kamar 204', is_b2b: false, permanent_notes: 'Parfum Akasia Strong, kemeja kerja lipat rapi.', deposit_balance_rp: 0, deposit_balance_kg: 0, total_orders_count: 2 },
            { branch_id: b1Id, name: 'Penginapan Wisma Melati (B2B)', phone_wa: '6281288005566', address: 'Jl. Raya Pasar Minggu No. 21', is_b2b: true, permanent_notes: 'Pelanggan korporat sprei/handuk. Tagihan rekap bulanan.', deposit_balance_rp: 0, deposit_balance_kg: 0, total_orders_count: 9 },
        ],
        { allKeys: true }
    );

    await db.deposit_transactions.add({
        customer_id: custIds[0],
        type: 'opening_balance',
        amount_rp: 75000,
        balance_after_rp: 75000,
        payment_method: null,
        notes: 'Saldo awal (data contoh)',
        order: null,
        actor: null,
        created_at: nowIso,
    });

    const dueOverdue = new Date(Date.now() - 5 * 3600 * 1000).toISOString();
    const dueSoon = new Date(Date.now() + 2 * 3600 * 1000).toISOString();
    const dueNormal = new Date(Date.now() + 28 * 3600 * 1000).toISOString();

    const orderIds = await db.orders.bulkAdd(
        [
            {
                branch_id: b1Id,
                customer_id: custIds[0],
                invoice_code: `INV-DMO-001`,
                public_tracking_token: 'DEMO-TOKEN-001',
                order_type: 'walkin',
                total_pieces: 16,
                total_weight_kg: 5,
                parfum_choice: 'Sakura Lembut',
                rack_location: 'Rak A-01',
                process_status: 'ready',
                payment_status: 'unpaid',
                payment_method: null,
                subtotal_amount: 40000,
                delivery_fee_amount: 0,
                discount_amount: 0,
                total_amount: 40000,
                due_at: dueNormal,
                precheck_condition_notes: '1 blus putih ada noda tinta kecil di saku.',
                customer_complaint_text: '1 Kemeja putih lengan panjang. Pelanggan melapor 1 kemeja putih belum masuk kantong saat diambil.',
                created_at: nowIso,
                items: [{ service_package_id: pkgIds[0], package_name: 'Cuci Komplit Setrika (Reguler)', unit_type: 'kg', qty: 5, unit_price: 8000, subtotal: 40000 }],
                process_logs: [
                    { stage: 'washing', handled_by_user_id: staffIds[2], handled_by_name: 'Bu Yuni (Setrika & Cuci)', qty_processed: 5, commission_earned_rp: 2000, completed_at: nowIso },
                    { stage: 'ironing', handled_by_user_id: staffIds[2], handled_by_name: 'Bu Yuni (Setrika & Cuci)', qty_processed: 5, commission_earned_rp: 5000, completed_at: nowIso },
                ],
            },
            {
                branch_id: b1Id,
                customer_id: custIds[1],
                invoice_code: `INV-DMO-002`,
                public_tracking_token: 'DEMO-TOKEN-002',
                order_type: 'pickup_delivery',
                total_pieces: 9,
                total_weight_kg: 3,
                parfum_choice: 'Akasia Strong',
                rack_location: null,
                process_status: 'ironing',
                payment_status: 'paid',
                payment_method: 'cash',
                subtotal_amount: 45000,
                delivery_fee_amount: 10000,
                discount_amount: 0,
                total_amount: 55000,
                due_at: dueSoon,
                precheck_condition_notes: 'Express 6 Jam. Wajib selesai sore ini!',
                created_at: nowIso,
                items: [{ service_package_id: pkgIds[1], package_name: 'Kilat Express 6 Jam', unit_type: 'kg', qty: 3, unit_price: 15000, subtotal: 45000 }],
                process_logs: [
                    { stage: 'washing', handled_by_user_id: staffIds[2], handled_by_name: 'Bu Yuni (Setrika & Cuci)', qty_processed: 3, commission_earned_rp: 1800, completed_at: nowIso },
                ],
            },
            {
                branch_id: b1Id,
                customer_id: custIds[2],
                invoice_code: `INV-DMO-003`,
                public_tracking_token: 'DEMO-TOKEN-003',
                order_type: 'b2b',
                total_pieces: 2,
                total_weight_kg: 0,
                parfum_choice: 'Downy Mistik',
                rack_location: null,
                process_status: 'queued',
                payment_status: 'b2b_billed',
                payment_method: null,
                subtotal_amount: 120000,
                delivery_fee_amount: 0,
                discount_amount: 0,
                total_amount: 120000,
                due_at: dueNormal,
                precheck_condition_notes: 'Karpet ruang tamu ukuran 3m x 2m (6 m2).',
                created_at: nowIso,
                items: [{ service_package_id: pkgIds[4], package_name: 'Cuci Karpet Meteran (P x L)', unit_type: 'm2', qty: 6, length_m: 3, width_m: 2, unit_price: 20000, subtotal: 120000 }],
                process_logs: [],
            },
            {
                branch_id: b1Id,
                customer_id: custIds[1],
                invoice_code: `INV-DMO-004`,
                public_tracking_token: 'DEMO-TOKEN-004',
                order_type: 'walkin',
                total_pieces: 5,
                total_weight_kg: 3,
                parfum_choice: 'Akasia Strong',
                rack_location: null,
                process_status: 'washing',
                payment_status: 'unpaid',
                payment_method: null,
                subtotal_amount: 49000,
                delivery_fee_amount: 0,
                discount_amount: 0,
                total_amount: 49000,
                due_at: dueOverdue,
                precheck_condition_notes: 'Pisah baju putih, jangan disetrika terlalu panas!',
                created_at: nowIso,
                items: [
                    { service_package_id: pkgIds[0], package_name: 'Cuci Komplit Setrika (Reguler)', unit_type: 'kg', qty: 3, unit_price: 8000, subtotal: 24000, item_notes: 'Aktual 2.2 kg, ditagih min. 3 kg, Kemeja kerja lipat rapi' },
                    { service_package_id: pkgIds[2], package_name: 'Cuci Satuan Jas / Kebaya / Gaun', unit_type: 'pcs', qty: 1, unit_price: 25000, subtotal: 25000, item_notes: '1 Jas hitam, hanger dan cover plastik' },
                ],
                process_logs: [],
            },
        ],
        { allKeys: true }
    );

    await db.complaints.add({
        branch_id: b1Id,
        order_id: orderIds[0],
        reported_by_user_id: staffIds[1],
        reported_by_name: 'Mbak Dinda (Kasir)',
        type: 'missing_item',
        missing_item_desc: '1 Kemeja putih lengan panjang',
        missing_qty: 1,
        description: 'Pelanggan melapor 1 kemeja putih belum masuk kantong saat diambil.',
        status: 'open',
        compensation_amount: 0,
        resolution_notes: '',
        created_at: nowIso,
    });

    await db.deliveries.bulkAdd([
        {
            branch_id: b1Id,
            order_id: 2,
            direction: 'dropoff',
            courier_user_id: staffIds[3],
            customer_name: 'Pak Reza Mahendra',
            customer_phone: '6281288003344',
            address: 'Kost Eksklusif Emerald Kamar 204',
            latitude: -6.2315,
            longitude: 106.8524,
            delivery_fee: 10000,
            cod_amount_to_collect: 0,
            cod_collected_amount: 0,
            cod_settled_to_cashier: false,
            courier_commission_rp: 4000,
            status: 'assigned',
        },
        {
            branch_id: b1Id,
            order_id: null,
            direction: 'pickup',
            courier_user_id: null,
            customer_name: 'Bu Sari Wijaya',
            customer_phone: '081288112233',
            address: 'Jl. Tebet Timur Dalam Raya No. 18',
            latitude: -6.2224,
            longitude: 106.8632,
            delivery_fee: 0,
            cod_amount_to_collect: 0,
            cod_collected_amount: 0,
            cod_settled_to_cashier: false,
            courier_commission_rp: 4000,
            status: 'pending',
        },
    ]);

    await db.shifts.add({
        branch_id: b1Id,
        cashier_user_id: staffIds[1],
        cashier_name: 'Mbak Dinda (Kasir)',
        opening_cash: 200000,
        system_expected_cash: 255000,
        status: 'open',
        opened_at: nowIso,
    });

    await db.expenses.add({
        branch_id: b1Id,
        category: 'plastik_packing',
        title: 'Beli Plastik Packing & Lakban',
        amount: 15000,
        detergent_added_ml: 0,
        expense_date: today,
    });

    await db.attendances.bulkAdd([
        { branch_id: b1Id, user_id: staffIds[1], work_date: today, clock_in_at: nowIso, worked_hours: 8.5, late_minutes: 0, overtime_hours: 0.5, gps_distance_meters: 42, selfie_note: 'Dalam Radius 300m', status: 'present' },
        { branch_id: b1Id, user_id: staffIds[2], work_date: today, clock_in_at: nowIso, worked_hours: 10.0, late_minutes: 0, overtime_hours: 2.0, gps_distance_meters: 68, selfie_note: 'Dalam Radius 300m', status: 'present' },
        { branch_id: b1Id, user_id: staffIds[3], work_date: today, clock_in_at: nowIso, worked_hours: 8.0, late_minutes: 15, overtime_hours: 0, gps_distance_meters: 115, selfie_note: 'Dalam Radius 300m', status: 'late' },
    ]);

    const tomorrow = localDateStr(new Date(Date.now() + 86400000));
    await db.schedules.bulkAdd([
        { branch_id: b1Id, user_id: staffIds[1], schedule_date: today, type: 'work', shift_label: '08:00 - 17:00', notes: 'Shift Kasir Utama', approval_status: 'approved', requested_by_user_id: staffIds[0] },
        { branch_id: b1Id, user_id: staffIds[2], schedule_date: today, type: 'leave', shift_label: 'Cuti Keluarga', notes: 'Izin acara keluarga 1 hari', approval_status: 'approved', requested_by_user_id: staffIds[2] },
        { branch_id: b1Id, user_id: staffIds[3], schedule_date: tomorrow, type: 'permit', shift_label: 'Izin Servis Motor', notes: 'Pengajuan izin pagi 08:00 - 11:00 (Contoh Menunggu ACC)', approval_status: 'pending', requested_by_user_id: staffIds[3] },
    ]);

    await db.loans.add({
        user_id: staffIds[2],
        amount: 100000,
        remaining_amount: 100000,
        monthly_installment: 50000,
        reason: 'Kasbon beli beras (Contoh Demo)',
        loan_date: today,
        is_settled: false,
    });

    await db.audit_logs.add({
        actor_name: 'Sistem Demo Aman',
        action: 'SANDBOX_INITIALIZED',
        severity: 'info',
        target_ref: visitorCode,
        description: `Mode Demo aktif khusus pengunjung ${visitorCode}. Seluruh data tersimpan aman di IndexedDB browser Anda (0% menyentuh Database Server!). PIN Owner Demo: 1234.`,
        created_at: nowIso,
    });
}

// Sama dengan WorkspaceApiController::priceOrderItems.
async function priceDemoItems(rows, branch, orderType) {
    let subtotal = 0;
    let totalWeightKg = 0;
    let maxHours = 24;
    const items = [];

    for (const row of rows) {
        const pkg = await db.packages.get(Number(row.service_package_id));
        let rawQty = Number(row.qty);
        const length_m = row.length_m ? Number(row.length_m) : null;
        const width_m = row.width_m ? Number(row.width_m) : null;
        if (pkg.unit_type === 'm2' && length_m && width_m) {
            rawQty = Number((length_m * width_m).toFixed(2));
        }
        const minQty = Math.max(0.1, Number(pkg.min_qty || 1));
        const billableQty = pkg.unit_type === 'm2' ? rawQty : Math.max(rawQty, minQty);
        if (pkg.unit_type === 'kg') totalWeightKg += billableQty;
        maxHours = Math.max(maxHours, pkg.estimated_hours);
        const lineSubtotal = Math.round(billableQty * pkg.price);
        subtotal += lineSubtotal;

        const noteParts = [];
        if (row.item_notes && String(row.item_notes).trim()) {
            noteParts.push(String(row.item_notes).trim());
        }
        if (pkg.unit_type !== 'm2' && rawQty < minQty) {
            noteParts.push(`Aktual ${rawQty} ${pkg.unit_type}, ditagih min. ${minQty} ${pkg.unit_type}`);
        }

        items.push({
            service_package_id: pkg.id,
            package_name: pkg.name,
            unit_type: pkg.unit_type,
            qty: billableQty,
            length_m,
            width_m,
            unit_price: pkg.price,
            subtotal: lineSubtotal,
            item_notes: noteParts.join(', '),
        });
    }

    const deliveryFee = orderType === 'pickup_delivery'
        ? (totalWeightKg >= branch.free_delivery_min_kg && totalWeightKg > 0 ? 0 : branch.delivery_fee_flat)
        : 0;
    return { items, subtotal, totalWeightKg, maxHours, deliveryFee };
}

/** Rekening & QRIS toko di Mode Demo: field yang tidak dikirim dibiarkan, QRIS disimpan sebagai data URL. */
function demoStorePaymentFields(payload, current = {}) {
    const fields = {};
    for (const key of ['bank_name', 'bank_account_number', 'bank_account_holder']) {
        if (payload[key] !== undefined) {
            fields[key] = String(payload[key] || '').trim() || null;
        }
    }
    if (payload.qris_image) {
        fields.qris_url = payload.qris_image;
    } else if (payload.remove_qris) {
        fields.qris_url = null;
    }
    return { ...current, ...fields };
}

export const demoSandboxService = {
    async switchDemoRole(role) {
        await ensureSeeded();
        await db.meta.put({ key: 'active_role', value: role });
    },

    async resetDemo() {
        await db.delete();
        await db.open();
        await ensureSeeded();
    },

    async bootstrap(branchId = null) {
        await ensureSeeded();
        const tenantRow = await db.meta.get('tenant');
        const roleRow = await db.meta.get('active_role');
        const activeRole = roleRow?.value || 'owner';

        const staff = await db.staff.toArray();
        const currentUser = staff.find((s) => s.role === activeRole) || staff[0];
        const branches = await db.branches.toArray();
        const activeBranchId = Number(branchId || currentUser.branch_id || branches[0]?.id);

        const customers = await db.customers.toArray();
        const packagesRaw = await db.packages.toArray();
        const packages = packagesRaw
            .filter((p) => activeRole === 'owner' || p.is_active !== false)
            .sort((a, b) => Number(b.is_active !== false) - Number(a.is_active !== false));
        const rawOrders = await db.orders.where('branch_id').equals(activeBranchId).reverse().toArray();
        const orders = rawOrders.map((o) => ({
            ...o,
            customer: customers.find((c) => c.id === o.customer_id),
            branch: branches.find((b) => b.id === o.branch_id),
            tracking_url: `${window.location.origin}/demo#simulasi-nota-${o.invoice_code}`,
        }));

        const allComplaintsRaw = await db.complaints.where('branch_id').equals(activeBranchId).reverse().toArray();
        const complaints = allComplaintsRaw.map((c) => {
            const ord = orders.find((o) => o.id === c.order_id);
            return {
                ...c,
                order: ord || null,
            };
        });
        const ordersWithComplaints = orders.map((o) => ({
            ...o,
            complaints: complaints.filter((c) => c.order_id === o.id),
        }));

        const deliveries = await db.deliveries.where('branch_id').equals(activeBranchId).reverse().toArray();
        const attendancesRaw = await db.attendances.where('branch_id').equals(activeBranchId).reverse().toArray();
        const attendances = attendancesRaw.map((a) => ({ ...a, user: staff.find((s) => s.id === a.user_id) }));
        const schedulesRaw = await db.schedules.where('branch_id').equals(activeBranchId).toArray();
        const schedules = schedulesRaw.map((sc) => ({ ...sc, user: staff.find((s) => s.id === sc.user_id) }));

        const loansRaw = await db.loans.reverse().toArray();
        const loans = loansRaw
            .sort((a, b) => Number(Boolean(a.is_settled)) - Number(Boolean(b.is_settled)) || b.id - a.id)
            .map((l) => ({ ...l, user: staff.find((s) => s.id === l.user_id) }));

        const payrollsRaw = await db.payrolls.reverse().toArray();
        const payrolls = payrollsRaw.map((p) => ({ ...p, user: staff.find((s) => s.id === p.user_id) }));

        const allShifts = await db.shifts.where('branch_id').equals(activeBranchId).toArray();
        const openShiftRaw = allShifts.find((s) => s.status === 'open') || null;
        const openShift = openShiftRaw
            ? activeRole === 'owner'
                ? openShiftRaw
                : { ...openShiftRaw, system_expected_cash: undefined }
            : null;
        const closedShifts = activeRole === 'owner' ? allShifts.filter((s) => s.status === 'closed').reverse() : [];

        const expenses = await db.expenses.where('branch_id').equals(activeBranchId).reverse().toArray();
        const auditLogs = activeRole === 'owner' ? await db.audit_logs.reverse().toArray() : [];
        const subscriptionInvoices = await db.invoices.reverse().toArray();

        const allOrders = await db.orders.toArray();
        const allBranchesRevenue = allOrders.filter((o) => o.payment_status === 'paid' && o.process_status !== 'voided').reduce((acc, o) => acc + o.total_amount, 0);
        const branchRevenue = orders.filter((o) => o.payment_status === 'paid' && o.process_status !== 'voided').reduce((acc, o) => acc + o.total_amount, 0);
        const branchUnpaid = orders.filter((o) => o.payment_status === 'unpaid' && o.process_status !== 'voided').reduce((acc, o) => acc + o.total_amount, 0);
        const branchExpenses = expenses.reduce((acc, e) => acc + e.amount, 0);
        const nowMs = Date.now();
        const overdueOrdersCount = orders.filter(
            (o) => !['completed', 'voided'].includes(o.process_status) && o.due_at && new Date(o.due_at).getTime() < nowMs
        ).length;
        const openComplaintsCount = complaints.filter((c) => ['open', 'investigating'].includes(c.status)).length;
        const pendingLeaveRequestsCount = schedules.filter((sc) => sc.approval_status === 'pending').length;

        return {
            user: currentUser,
            tenant: {
                ...tenantRow.value,
                parfum_options: tenantRow.value?.parfum_options?.length
                    ? tenantRow.value.parfum_options
                    : ['Sakura Fresh', 'Sakura Lembut', 'Akasia Strong', 'Downy Mistik', 'Tanpa Parfum'],
            },
            active_branch_id: activeBranchId,
            branches,
            packages,
            customers,
            orders: ordersWithComplaints,
            complaints,
            deliveries,
            staff,
            attendances,
            schedules,
            loans,
            payrolls,
            open_shift: openShift,
            closed_shifts: closedShifts,
            expenses,
            audit_logs: auditLogs,
            subscription_invoices: subscriptionInvoices,
            guides: DEMO_GUIDES,
            announcements: [
                {
                    id: 1,
                    title: `Mode Demo Unik (${getOrCreateVisitorCode()}). Aman Tanpa Login`,
                    message: 'Data yang Anda coba tersimpan di browser Anda sendiri (tidak masuk ke database server). Coba ganti jabatan di bar atas atau tekan F2 untuk Kasir!',
                    level: 'promo',
                },
            ],
            metrics: {
                branch_revenue: branchRevenue,
                branch_unpaid: branchUnpaid,
                branch_expenses: branchExpenses,
                branch_net_profit: branchRevenue - branchExpenses,
                all_branches_revenue: allBranchesRevenue,
                overdue_orders_count: overdueOrdersCount,
                open_complaints_count: openComplaintsCount,
                pending_leave_requests_count: pendingLeaveRequestsCount,
            },
        };
    },

    async createOrder(payload) {
        const count = await db.orders.count();
        if (count >= 25) {
            throw new Error('Batas simulasi Mode Demo (25 transaksi) tercapai. Klik Reset Demo di bar atas atau Daftar Gratis Bulan Pertama untuk pemakaian penuh!');
        }

        const branch = await db.branches.get(Number(payload.branch_id));
        let customerId = payload.customer_id ? Number(payload.customer_id) : null;
        if (!customerId) {
            if (!payload.new_customer_name || !payload.new_customer_phone) {
                throw new Error('Pilih pelanggan atau isi Nama & No. WA pelanggan baru.');
            }
            customerId = await db.customers.add({
                branch_id: branch.id,
                name: payload.new_customer_name,
                phone_wa: payload.new_customer_phone,
                address: payload.new_customer_address || '',
                permanent_notes: payload.new_customer_notes || '',
                is_b2b: payload.order_type === 'b2b',
                deposit_balance_rp: 0,
                deposit_balance_kg: 0,
                total_orders_count: 1,
            });
        }
        const customer = await db.customers.get(customerId);

        const { items, subtotal, totalWeightKg, maxHours, deliveryFee } = await priceDemoItems(payload.items, branch, payload.order_type);
        const discount = Number(payload.discount_amount || 0);
        const totalAmount = Math.max(0, subtotal + deliveryFee - discount);

        if (payload.payment_status === 'paid' && payload.payment_method === 'deposit_rp') {
            if (customer.deposit_balance_rp < totalAmount) {
                throw new Error('Saldo Deposit Rupiah pelanggan tidak mencukupi.');
            }
        }

        const invCode = `INV-DMO-${String(count + 1).padStart(3, '0')}`;
        const nowIso = new Date().toISOString();
        const dueAt = new Date(Date.now() + maxHours * 3600 * 1000).toISOString();

        const orderId = await db.orders.add({
            branch_id: branch.id,
            customer_id: customer.id,
            invoice_code: invCode,
            public_tracking_token: `DEMO-${invCode}`,
            order_type: payload.order_type,
            total_pieces: payload.pieces_not_counted ? null : Number(payload.total_pieces),
            total_weight_kg: totalWeightKg,
            parfum_choice: payload.parfum_choice,
            rack_location: null,
            process_status: 'queued',
            payment_status: payload.payment_status,
            payment_method: payload.payment_status === 'paid' ? (payload.payment_method || 'cash') : null,
            subtotal_amount: subtotal,
            delivery_fee_amount: deliveryFee,
            discount_amount: discount,
            total_amount: totalAmount,
            due_at: dueAt,
            precheck_condition_notes: payload.precheck_condition_notes || '',
            photos: payload.checkin_photo ? [{ stage: 'checkin', url: payload.checkin_photo }] : [],
            created_at: nowIso,
            items,
            process_logs: [],
        });

        if (payload.payment_status === 'paid' && payload.payment_method === 'deposit_rp') {
            await adjustDemoDeposit(customer.id, -totalAmount, 'payment', {
                order: { invoice_code: invCode },
                notes: `Bayar nota ${invCode}`,
            });
        }

        if (totalWeightKg > 0) {
            await db.branches.update(branch.id, {
                detergent_stock_ml: Math.max(0, branch.detergent_stock_ml - Math.round(totalWeightKg * branch.detergent_ml_per_kg)),
            });
        }

        if (payload.payment_status === 'paid' && (payload.payment_method || 'cash') === 'cash') {
            const openShift = await db.shifts.filter((s) => s.branch_id === branch.id && s.status === 'open').first();
            if (openShift) {
                await db.shifts.update(openShift.id, { system_expected_cash: openShift.system_expected_cash + totalAmount });
            }
        }

        if (payload.order_type === 'pickup_delivery') {
            await db.deliveries.add({
                branch_id: branch.id,
                order_id: orderId,
                direction: 'dropoff',
                customer_name: customer.name,
                customer_phone: customer.phone_wa,
                address: customer.address || 'Alamat Pelanggan Demo',
                delivery_fee: deliveryFee,
                cod_amount_to_collect: payload.payment_status === 'unpaid' ? totalAmount : 0,
                cod_collected_amount: 0,
                cod_settled_to_cashier: false,
                courier_commission_rp: 0,
                status: 'pending',
            });
        }

        const saved = await db.orders.get(orderId);
        return {
            message: 'Transaksi Demo berhasil dibuat di browser Anda!',
            order: {
                ...saved,
                customer,
                branch,
                tracking_url: `${window.location.origin}/demo#simulasi-nota-${invCode}`,
            },
        };
    },

    async updateOrder(orderId, payload) {
        const order = await db.orders.get(Number(orderId));
        if (['voided', 'completed'].includes(order.process_status)) {
            throw new Error('Nota yang sudah diserahkan atau dibatalkan tidak bisa diubah.');
        }
        if (order.payment_status === 'paid') {
            throw new Error('Nota sudah lunas. Batalkan nota (PIN owner) lalu buat ulang bila memang salah input.');
        }
        const branch = await db.branches.get(order.branch_id);
        const { items, subtotal, totalWeightKg, maxHours, deliveryFee } = await priceDemoItems(payload.items, branch, order.order_type);
        const discount = Number(payload.discount_amount || 0);
        const totalAmount = Math.max(0, subtotal + deliveryFee - discount);
        await db.orders.update(order.id, {
            items,
            total_pieces: payload.pieces_not_counted ? null : Number(payload.total_pieces),
            total_weight_kg: totalWeightKg,
            parfum_choice: payload.parfum_choice,
            precheck_condition_notes: payload.precheck_condition_notes || '',
            subtotal_amount: subtotal,
            delivery_fee_amount: deliveryFee,
            discount_amount: discount,
            total_amount: totalAmount,
            due_at: new Date(new Date(order.created_at).getTime() + maxHours * 3600 * 1000).toISOString(),
        });
        await db.audit_logs.add({
            actor_name: 'Kasir (Demo)',
            action: 'ORDER_EDITED',
            severity: 'warning',
            target_ref: order.invoice_code,
            description: `Nota ${order.invoice_code} dikoreksi: total ${formatRp(order.total_amount)} → ${formatRp(totalAmount)}.`,
            created_at: new Date().toISOString(),
        });
        return { message: 'Nota berhasil dikoreksi. Cetak ulang nota untuk pelanggan.', order: await db.orders.get(order.id) };
    },

    async advanceOrderStage(orderId, payload) {
        const order = await db.orders.get(Number(orderId));
        if (['voided', 'completed'].includes(order.process_status)) {
            throw new Error('Nota ini sudah selesai atau dibatalkan, statusnya tidak bisa diubah lagi.');
        }
        if (payload.next_status === 'completed' && (order.process_status !== 'ready' || order.payment_status === 'unpaid')) {
            throw new Error('Nota belum lunas atau belum Siap Ambil. Serahkan cucian lewat jendela Ambil & Bayar.');
        }
        const staff = await db.staff.toArray();
        const roleRow = await db.meta.get('active_role');
        const handler = payload.handler_user_id
            ? staff.find((s) => s.id === Number(payload.handler_user_id))
            : staff.find((s) => s.role === (roleRow?.value || 'production')) || staff[2];

        const logs = [...(order.process_logs || [])];
        let stageJustFinished = null;
        if (payload.next_status === 'drying') stageJustFinished = 'washing';
        else if (payload.next_status === 'packing') stageJustFinished = 'ironing';
        else if (payload.next_status === 'ready' && order.process_status === 'packing') stageJustFinished = 'packing';

        if (stageJustFinished && !logs.some((l) => l.stage === stageJustFinished)) {
            let comm = 0;
            let units = 0;
            for (const item of order.items || []) {
                const pkg = await db.packages.get(Number(item.service_package_id));
                units += Number(item.qty);
                if (pkg) {
                    const rate = stageJustFinished === 'washing'
                        ? pkg.commission_wash_per_unit
                        : stageJustFinished === 'ironing'
                            ? pkg.commission_iron_per_unit
                            : pkg.commission_pack_per_unit;
                    comm += Math.round(Number(item.qty) * rate);
                }
            }
            logs.push({
                stage: stageJustFinished,
                handled_by_user_id: handler.id,
                handled_by_name: handler.name,
                qty_processed: units,
                commission_earned_rp: comm,
                completed_at: new Date().toISOString(),
            });
        }

        await db.orders.update(order.id, {
            process_status: payload.next_status,
            rack_location: payload.rack_location || order.rack_location,
            process_logs: logs,
        });

        return { message: 'Tahap cucian & komisi otomatis diperbarui!' };
    },

    async payOrder(orderId, payload) {
        const order = await db.orders.get(Number(orderId));
        const markPickedUp = !!payload.mark_picked_up;
        if (order.process_status === 'voided') {
            throw new Error('Nota ini sudah dibatalkan.');
        }
        if (markPickedUp && order.process_status !== 'ready') {
            throw new Error('Cucian belum selesai diproses. Serahkan ke pelanggan setelah statusnya Siap Ambil.');
        }
        const shouldCollect = order.payment_status === 'unpaid' || (order.payment_status === 'b2b_billed' && !markPickedUp);
        const alreadySettled = !shouldCollect && !markPickedUp;
        if (shouldCollect) {
            if (payload.payment_method === 'deposit_rp') {
                await adjustDemoDeposit(order.customer_id, -order.total_amount, 'payment', {
                    order: { invoice_code: order.invoice_code },
                    notes: `Bayar nota ${order.invoice_code}`,
                });
            }
            if (payload.payment_method === 'cash') {
                const openShift = await db.shifts.filter((s) => s.branch_id === order.branch_id && s.status === 'open').first();
                if (openShift) {
                    await db.shifts.update(openShift.id, { system_expected_cash: openShift.system_expected_cash + order.total_amount });
                }
            }
            await db.orders.update(order.id, { payment_status: 'paid', payment_method: payload.payment_method });
        }
        if (markPickedUp) {
            await db.orders.update(order.id, { process_status: 'completed' });
        }

        if (alreadySettled) {
            return { message: 'Nota ini sudah lunas, tidak ada pembayaran baru yang dicatat.' };
        }
        return { message: markPickedUp ? 'Cucian berhasil diserahkan ke pelanggan!' : 'Pembayaran nota berhasil dicatat!' };
    },

    async voidOrder(orderId, payload) {
        const tenantRow = await db.meta.get('tenant');
        const order = await db.orders.get(Number(orderId));
        if (payload.owner_pin !== (tenantRow.value.owner_pin || '1234')) {
            await db.audit_logs.add({
                actor_name: 'Kasir (Mode Demo)',
                action: 'PIN_VOID_FAILED',
                severity: 'critical',
                target_ref: order.invoice_code,
                description: `Percobaan gagal membatalkan nota ${order.invoice_code} karena PIN Owner salah! (PIN benar di Demo: 1234)`,
                created_at: new Date().toISOString(),
            });
            throw new Error('PIN Owner salah! (Gunakan PIN 1234 di Mode Demo). Percobaan gagal ini otomatis dicatat ke Log Anti-Curang Owner!');
        }
        if (order.process_status === 'voided') {
            throw new Error('Nota ini sudah dibatalkan.');
        }
        if (order.payment_status === 'paid' && order.payment_method === 'deposit_rp') {
            await adjustDemoDeposit(order.customer_id, order.total_amount, 'refund', {
                order: { invoice_code: order.invoice_code },
                notes: `Pengembalian dari nota batal ${order.invoice_code}`,
            });
        }

        await db.orders.update(order.id, {
            process_status: 'voided',
            void_reason: payload.reason,
        });

        await db.audit_logs.add({
            actor_name: 'Otorisasi PIN Owner',
            action: 'ORDER_VOIDED',
            severity: 'warning',
            target_ref: order.invoice_code,
            description: `Nota ${order.invoice_code} dibatalkan dengan PIN Owner. Alasan: ${payload.reason}`,
            created_at: new Date().toISOString(),
        });

        return { message: 'Nota berhasil dibatalkan dengan PIN Owner.' };
    },

    async updateTenant(payload) {
        const tenantRow = await db.meta.get('tenant');
        const current = tenantRow?.value || {};
        const cleanParfums = Array.isArray(payload.parfum_options)
            ? [...new Set(payload.parfum_options.map((p) => String(p).trim()).filter(Boolean))]
            : current.parfum_options || ['Sakura Fresh', 'Sakura Lembut', 'Akasia Strong', 'Downy Mistik', 'Tanpa Parfum'];

        const updated = {
            ...current,
            name: payload.name || current.name,
            owner_name: payload.owner_name || current.owner_name,
            phone_wa: payload.phone_wa ?? current.phone_wa,
            slug: payload.slug || current.slug || 'simulasi-laundry',
            tagline: payload.tagline ?? current.tagline ?? '',
            about_text: payload.about_text ?? current.about_text ?? '',
            operating_hours: payload.operating_hours ?? current.operating_hours ?? '',
            instagram_handle: payload.instagram_handle ?? current.instagram_handle ?? '',
            accent_color: payload.accent_color || current.accent_color || 'blue',
            landing_enabled: payload.landing_enabled !== undefined ? Boolean(payload.landing_enabled) : (current.landing_enabled ?? true),
            wa_auto_notify: payload.wa_auto_notify !== undefined ? Boolean(payload.wa_auto_notify) : (current.wa_auto_notify ?? true),
            owner_pin: payload.owner_pin ? String(payload.owner_pin) : current.owner_pin,
            parfum_options: cleanParfums.length > 0 ? cleanParfums : ['Sakura Fresh', 'Sakura Lembut', 'Akasia Strong', 'Downy Mistik', 'Tanpa Parfum'],
        };
        await db.meta.put({ key: 'tenant', value: updated });
        return { message: 'Profil toko & pengaturan parfum berhasil diperbarui!', tenant: updated };
    },

    async storeBranch(payload) {
        const tenantRow = await db.meta.get('tenant');
        const tenant = tenantRow.value;
        const count = (await db.branches.toArray()).filter((b) => b.is_active !== false).length;

        if (count >= tenant.max_branches) {
            const err = new Error(
                `Kuota cabang Paket Rp 100.000 gratis untuk ${tenant.max_branches} cabang pertama. Untuk membuka cabang ke-${count + 1} dst, silakan aktifkan Paket Juragan (Rp 500.000/bulan) di jendela Langganan!`
            );
            err.requires_upgrade = true;
            throw err;
        }

        const id = await db.branches.add({
            code: payload.code.toUpperCase(),
            name: payload.name,
            address: payload.address,
            phone_wa: payload.phone_wa,
            latitude: -6.2261,
            longitude: 106.8583,
            gps_radius_meters: 300,
            free_delivery_min_kg: Number(payload.free_delivery_min_kg || 5),
            delivery_fee_flat: Number(payload.delivery_fee_flat || 10000),
            detergent_stock_ml: 10000,
            detergent_ml_per_kg: Number(payload.detergent_ml_per_kg || 35),
            receipt_footer_terms: payload.receipt_footer_terms || 'Klaim maks 1x24 jam disertai nota. Ganti rugi maks 10x biaya cuci.',
            is_main: false,
            is_active: true,
            ...demoStorePaymentFields(payload),
        });

        return { message: 'Cabang baru berhasil ditambahkan di Mode Demo!', branch: await db.branches.get(id) };
    },

    async updateBranch(branchId, payload) {
        const branch = await db.branches.get(Number(branchId));
        if (!branch) throw new Error('Cabang tidak ditemukan.');
        if (branch.is_main && payload.is_active === false) {
            throw new Error('Cabang utama tidak dapat dinonaktifkan.');
        }
        await db.branches.update(branch.id, {
            name: payload.name,
            code: String(payload.code || branch.code).toUpperCase(),
            address: payload.address,
            phone_wa: payload.phone_wa,
            free_delivery_min_kg: Number(payload.free_delivery_min_kg ?? branch.free_delivery_min_kg ?? 5),
            delivery_fee_flat: Number(payload.delivery_fee_flat ?? branch.delivery_fee_flat ?? 10000),
            detergent_ml_per_kg: Number(payload.detergent_ml_per_kg ?? branch.detergent_ml_per_kg ?? 35),
            receipt_footer_terms: payload.receipt_footer_terms ?? branch.receipt_footer_terms,
            is_active: payload.is_active !== undefined ? Boolean(payload.is_active) : branch.is_active !== false,
            ...demoStorePaymentFields(payload),
        });
        return { message: `Cabang ${payload.name} berhasil diperbarui!`, branch: await db.branches.get(branch.id) };
    },

    async deleteBranch(branchId) {
        const branch = await db.branches.get(Number(branchId));
        if (!branch) throw new Error('Cabang tidak ditemukan.');
        if (branch.is_main) throw new Error('Cabang utama tidak dapat dihapus.');
        const hasOrders = (await db.orders.toArray()).some((o) => Number(o.branch_id) === Number(branch.id));
        const hasExpenses = (await db.expenses.toArray()).some((e) => Number(e.branch_id) === Number(branch.id));
        const hasStaff = (await db.staff.toArray()).some((s) => Number(s.branch_id) === Number(branch.id));
        if (hasOrders || hasExpenses || hasStaff) {
            await db.branches.update(branch.id, { is_active: false });
            return { message: `Cabang ${branch.name} sudah memiliki data transaksi/staf sehingga dinonaktifkan.`, archived: true };
        }
        await db.branches.delete(branch.id);
        return { message: `Cabang ${branch.name} berhasil dihapus!`, deleted: true };
    },

    async updateBranchLocation(branchId, payload) {
        await db.branches.update(Number(branchId), {
            latitude: Number(payload.latitude),
            longitude: Number(payload.longitude),
            gps_radius_meters: Number(payload.gps_radius_meters || 300),
        });
        return { message: `Titik koordinat cabang & radius toleransi ${payload.gps_radius_meters}m tersimpan!` };
    },

    async storePackage(payload) {
        const id = await db.packages.add({
            ...payload,
            price: Number(payload.price),
            min_qty: Math.max(0.1, Number(payload.min_qty || 1)),
            estimated_hours: Number(payload.estimated_hours || 48),
            commission_wash_per_unit: Number(payload.commission_wash_per_unit || 0),
            commission_iron_per_unit: Number(payload.commission_iron_per_unit || 0),
            commission_pack_per_unit: Number(payload.commission_pack_per_unit ?? 200),
            is_active: true,
        });
        return { message: 'Paket layanan baru tersimpan!', package: await db.packages.get(id) };
    },

    async updatePackage(packageId, payload) {
        const current = await db.packages.get(Number(packageId));
        if (!current) throw new Error('Paket layanan tidak ditemukan.');
        await db.packages.update(current.id, {
            name: payload.name,
            category: payload.category,
            unit_type: payload.unit_type,
            price: Number(payload.price),
            min_qty: Math.max(0.1, Number(payload.min_qty || 1)),
            estimated_hours: Number(payload.estimated_hours || 48),
            commission_wash_per_unit: Number(payload.commission_wash_per_unit || 0),
            commission_iron_per_unit: Number(payload.commission_iron_per_unit || 0),
            commission_pack_per_unit: Number(payload.commission_pack_per_unit ?? current.commission_pack_per_unit ?? 200),
            is_active: payload.is_active !== undefined ? Boolean(payload.is_active) : current.is_active !== false,
        });
        return { message: `Paket ${payload.name} berhasil diperbarui!`, package: await db.packages.get(current.id) };
    },

    async deletePackage(packageId) {
        const current = await db.packages.get(Number(packageId));
        if (!current) throw new Error('Paket layanan tidak ditemukan.');
        const allOrders = await db.orders.toArray();
        const hasHistory = allOrders.some((o) => (o.items || []).some((it) => Number(it.service_package_id) === Number(current.id)));
        if (hasHistory) {
            await db.packages.update(current.id, { is_active: false });
            return {
                message: `Paket ${current.name} pernah dipakai pada riwayat nota sehingga dinonaktifkan (disembunyikan dari Kasir).`,
                archived: true,
                package: await db.packages.get(current.id),
            };
        }
        await db.packages.delete(current.id);
        return { message: `Paket ${current.name} berhasil dihapus!`, deleted: true };
    },

    async storeComplaint(orderId, payload) {
        const order = await db.orders.get(Number(orderId));
        if (!order) throw new Error('Nota tidak ditemukan.');
        const roleRow = await db.meta.get('active_role');
        const staff = await db.staff.toArray();
        const user = staff.find((s) => s.role === (roleRow?.value || 'owner')) || staff[0];
        const summary = `${payload.missing_item_desc ? `${payload.missing_item_desc}. ` : ''}${payload.description}`.trim();
        const id = await db.complaints.add({
            branch_id: order.branch_id,
            order_id: order.id,
            reported_by_user_id: user.id,
            reported_by_name: user.name,
            type: payload.type || 'missing_item',
            missing_item_desc: payload.missing_item_desc || '',
            missing_qty: Number(payload.missing_qty || 1),
            description: payload.description,
            status: 'open',
            compensation_amount: 0,
            resolution_notes: '',
            created_at: new Date().toISOString(),
        });
        await db.orders.update(order.id, { customer_complaint_text: summary });
        await db.audit_logs.add({
            actor_name: user.name,
            action: 'ORDER_COMPLAINT_OPENED',
            severity: 'critical',
            target_ref: order.invoice_code,
            description: `Komplain [${payload.type}] pada nota ${order.invoice_code}: ${summary}`,
            created_at: new Date().toISOString(),
        });
        return { message: 'Laporan komplain / baju hilang berhasil dicatat!', complaint: await db.complaints.get(id) };
    },

    async resolveComplaint(complaintId, payload) {
        const comp = await db.complaints.get(Number(complaintId));
        if (!comp) throw new Error('Data komplain tidak ditemukan.');
        const order = await db.orders.get(comp.order_id);
        const compAmount = Number(payload.compensation_amount || 0);
        const isResolved = ['found', 'compensated', 'closed'].includes(payload.status);

        await db.complaints.update(comp.id, {
            status: payload.status,
            resolution_notes: payload.resolution_notes ?? comp.resolution_notes,
            compensation_amount: compAmount > 0 ? compAmount : comp.compensation_amount,
            resolved_at: isResolved ? new Date().toISOString() : null,
        });

        if (payload.record_as_expense && compAmount > 0) {
            await db.expenses.add({
                branch_id: comp.branch_id,
                category: 'ganti_rugi_klaim',
                title: `Ganti Rugi Komplain ${order?.invoice_code || ''}${comp.missing_item_desc ? ` (${comp.missing_item_desc})` : ''}`.trim(),
                amount: compAmount,
                detergent_added_ml: 0,
                expense_date: localDateStr(),
            });
            if (payload.paid_from_drawer) {
                const openShift = await db.shifts.filter((s) => s.branch_id === comp.branch_id && s.status === 'open').first();
                if (openShift) {
                    await db.shifts.update(openShift.id, { system_expected_cash: openShift.system_expected_cash - compAmount });
                }
            }
        }

        await db.audit_logs.add({
            actor_name: 'Penyelesaian Komplain (Demo)',
            action: 'ORDER_COMPLAINT_UPDATED',
            severity: 'warning',
            target_ref: order?.invoice_code || 'Belum diisi',
            description: `Komplain nota ${order?.invoice_code || ''} diperbarui ke [${payload.status}]${compAmount > 0 ? ` (Ganti rugi Rp ${compAmount.toLocaleString('id-ID')})` : ''}`,
            created_at: new Date().toISOString(),
        });

        return { message: 'Status komplain pelanggan berhasil diperbarui!', complaint: await db.complaints.get(comp.id) };
    },

    async storeCustomer(payload) {
        const id = await db.customers.add({
            branch_id: Number(payload.branch_id || 1),
            name: payload.name,
            phone_wa: payload.phone_wa,
            address: payload.address || '',
            permanent_notes: payload.permanent_notes || '',
            is_b2b: Boolean(payload.is_b2b),
            deposit_balance_rp: 0,
            deposit_balance_kg: 0,
            total_orders_count: 0,
        });
        return { message: 'Pelanggan baru disimpan!', customer: await db.customers.get(id) };
    },

    async updateCustomer(customerId, payload) {
        const cust = await db.customers.get(Number(customerId));
        if (!cust) throw new Error('Data pelanggan tidak ditemukan.');
        await db.customers.update(cust.id, {
            name: payload.name,
            phone_wa: payload.phone_wa,
            address: payload.address || '',
            permanent_notes: payload.permanent_notes || '',
            is_b2b: payload.is_b2b !== undefined ? Boolean(payload.is_b2b) : Boolean(cust.is_b2b),
        });
        return { message: `Data pelanggan ${payload.name} berhasil diperbarui!`, customer: await db.customers.get(cust.id) };
    },

    async deleteCustomer(customerId) {
        const cust = await db.customers.get(Number(customerId));
        if (!cust) throw new Error('Data pelanggan tidak ditemukan.');
        const hasOrders = (await db.orders.toArray()).some((o) => Number(o.customer_id) === Number(cust.id));
        if (hasOrders || Number(cust.deposit_balance_rp || 0) > 0) {
            throw new Error('Pelanggan tidak dapat dihapus karena masih memiliki riwayat transaksi atau sisa saldo deposit. Silakan edit datanya saja.');
        }
        await db.customers.delete(cust.id);
        return { message: `Pelanggan ${cust.name} berhasil dihapus!` };
    },

    async topupCustomerDeposit(customerId, payload) {
        await adjustDemoDeposit(customerId, Number(payload.amount_rp), 'topup', {
            payment_method: payload.payment_method,
            branch_id: Number(payload.branch_id) || null,
        });
        return { message: 'Top-up deposit berhasil!' };
    },

    async searchCustomers(query) {
        const q = String(query).toLowerCase();
        const rows = (await db.customers.toArray()).filter((c) =>
            [c.name, c.phone_wa, c.address].some((v) => String(v || '').toLowerCase().includes(q))
        );
        return { customers: rows.slice(0, 30) };
    },

    async getDepositHistory(customerId) {
        // Index customer_id mengurutkan per primary key, jadi cukup dibalik untuk terbaru-dulu.
        const rows = (await db.deposit_transactions.where('customer_id').equals(Number(customerId)).toArray()).reverse();
        return { transactions: rows.slice(0, 50) };
    },

    async storePickupTask(payload) {
        await db.deliveries.add({
            branch_id: Number(payload.branch_id),
            direction: 'pickup',
            courier_user_id: payload.courier_user_id ? Number(payload.courier_user_id) : null,
            customer_name: payload.customer_name,
            customer_phone: payload.customer_phone,
            address: payload.address,
            latitude: payload.latitude !== undefined && payload.latitude !== null && payload.latitude !== '' ? Number(payload.latitude) : null,
            longitude: payload.longitude !== undefined && payload.longitude !== null && payload.longitude !== '' ? Number(payload.longitude) : null,
            delivery_fee: 0,
            cod_amount_to_collect: 0,
            cod_collected_amount: 0,
            cod_settled_to_cashier: false,
            courier_commission_rp: 0,
            status: payload.courier_user_id ? 'assigned' : 'pending',
        });
        return { message: 'Tugas jemputan kurir ditambahkan!' };
    },

    async updateDelivery(deliveryId, payload) {
        const del = await db.deliveries.get(Number(deliveryId));
        if (!del) throw new Error('Tugas kurir tidak ditemukan.');
        const targetStatus = payload.status || del.status;
        const isFinishingDropoff = targetStatus === 'completed' && !del.completed_at && del.direction === 'dropoff' && del.order_id;
        const delOrder = isFinishingDropoff ? await db.orders.get(Number(del.order_id)) : null;
        if (delOrder && !['ready', 'completed', 'voided'].includes(delOrder.process_status)) {
            throw new Error('Cucian nota ini belum Siap Ambil, jadi belum bisa diantar ke pelanggan.');
        }
        const updates = {
            status: targetStatus,
            customer_name: payload.customer_name ?? del.customer_name,
            customer_phone: payload.customer_phone ?? del.customer_phone,
            address: payload.address ?? del.address,
        };
        if (payload.latitude !== undefined) {
            updates.latitude = payload.latitude === '' || payload.latitude === null ? null : Number(payload.latitude);
        }
        if (payload.longitude !== undefined) {
            updates.longitude = payload.longitude === '' || payload.longitude === null ? null : Number(payload.longitude);
        }
        if (payload.courier_user_id !== undefined) {
            updates.courier_user_id = payload.courier_user_id ? Number(payload.courier_user_id) : null;
        }
        if (targetStatus === 'completed' && !del.completed_at) {
            updates.completed_at = new Date().toISOString();
            updates.courier_commission_rp = 4000;
            updates.cod_collected_amount = del.cod_amount_to_collect;
        }
        if (payload.settle_cod) updates.cod_settled_to_cashier = true;
        await db.deliveries.update(del.id, updates);
        // Sama dengan server: diantar kurir = diserahkan; COD yang menutup total ikut melunasi nota.
        if (delOrder && delOrder.process_status !== 'voided') {
            const orderUpdates = { process_status: 'completed', picked_up_at: delOrder.picked_up_at || new Date().toISOString() };
            if (delOrder.payment_status === 'unpaid' && Number(updates.cod_collected_amount || 0) >= Number(delOrder.total_amount)) {
                Object.assign(orderUpdates, { payment_status: 'paid', payment_method: 'cod', paid_at: new Date().toISOString() });
            }
            await db.orders.update(delOrder.id, orderUpdates);
        }
        return { message: 'Tugas kurir diperbarui!', delivery: await db.deliveries.get(del.id) };
    },

    async deleteDelivery(deliveryId) {
        const del = await db.deliveries.get(Number(deliveryId));
        if (!del) throw new Error('Tugas kurir tidak ditemukan.');
        if (del.status === 'completed') {
            throw new Error('Tugas kurir yang sudah selesai tidak dapat dihapus karena tercatat pada komisi.');
        }
        await db.deliveries.delete(del.id);
        return { message: 'Tugas kurir berhasil dihapus!' };
    },

    async clockAttendance(payload) {
        const branch = await db.branches.get(Number(payload.branch_id));
        const maxRadius = Number(branch?.gps_radius_meters || 300);
        const roleRow = await db.meta.get('active_role');
        const staff = await db.staff.toArray();
        const user = staff.find((s) => s.role === (roleRow?.value || 'owner')) || staff[0];

        // Sama seperti server: jarak dihitung dari koordinat perangkat (haversine).
        let distance = 0;
        if (branch?.latitude && branch?.longitude && payload.latitude != null) {
            const rad = (d) => (d * Math.PI) / 180;
            const dLat = rad(branch.latitude - payload.latitude);
            const dLng = rad(branch.longitude - payload.longitude);
            const a = Math.sin(dLat / 2) ** 2 + Math.cos(rad(payload.latitude)) * Math.cos(rad(branch.latitude)) * Math.sin(dLng / 2) ** 2;
            distance = Math.round(6371000 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a)));
        }
        // Pengunjung demo bisa berada di mana saja: di luar radius tetap dicatat, tapi diberi tahu.
        const outsideNote =
            distance > maxRadius && user.role !== 'courier' ? ` Mode demo: di aplikasi asli absen ini DITOLAK karena di luar radius ${maxRadius}m.` : '';

        const today = localDateStr();
        const existing = await db.attendances.filter((a) => a.user_id === user.id && a.work_date === today).first();

        if (!existing) {
            const [h, m] = String(user.shift_start || '08:00').split(':').map(Number);
            const shiftStart = new Date();
            shiftStart.setHours(h, m || 0, 0, 0);
            const lateMins = Math.max(0, Math.floor((Date.now() - shiftStart.getTime()) / 60000));
            await db.attendances.add({
                branch_id: Number(payload.branch_id),
                user_id: user.id,
                work_date: today,
                clock_in_at: new Date().toISOString(),
                worked_hours: 0,
                late_minutes: lateMins,
                overtime_hours: 0,
                gps_distance_meters: distance,
                selfie_note: `Terverifikasi GPS (${distance}m / maks ${maxRadius}m)`,
                status: lateMins > 0 ? 'late' : 'present',
            });
            return { message: `Absen MASUK tercatat (Jarak ${distance}m, batas ${maxRadius}m).${outsideNote}` };
        }
        if (existing.clock_out_at) {
            throw new Error('Absen pulang hari ini sudah tercatat. Hubungi Owner bila perlu koreksi.');
        }
        const worked = Math.round(Math.max(0, (Date.now() - new Date(existing.clock_in_at).getTime()) / 3600000) * 100) / 100;
        const overtime = Math.max(0, Math.round((worked - 8) * 10) / 10);
        await db.attendances.update(existing.id, {
            clock_out_at: new Date().toISOString(),
            worked_hours: worked,
            overtime_hours: overtime,
        });
        return { message: `Absen PULANG tercatat (Total kerja: ${worked} jam, Lembur: ${overtime} jam).${outsideNote}` };
    },

    async storeSchedule(payload) {
        const roleRow = await db.meta.get('active_role');
        const activeRole = roleRow?.value || 'owner';
        const isOwner = activeRole === 'owner';
        const staff = await db.staff.toArray();
        const actor = staff.find((s) => s.role === activeRole) || staff[0];
        const userId = isOwner ? Number(payload.user_id) : actor.id;
        const scheduleDate = String(payload.schedule_date).slice(0, 10);
        const approvalStatus = isOwner ? 'approved' : 'pending';

        const existing = await db.schedules
            .filter((sc) => Number(sc.user_id) === userId && String(sc.schedule_date).slice(0, 10) === scheduleDate)
            .first();

        if (existing) {
            await db.schedules.update(existing.id, {
                branch_id: Number(payload.branch_id),
                type: payload.type,
                shift_label: payload.shift_label,
                notes: payload.notes || '',
                approval_status: approvalStatus,
                requested_by_user_id: actor.id,
            });
            return {
                message: isOwner
                    ? 'Jadwal kalender berhasil diperbarui!'
                    : 'Pengajuan perubahan jadwal dikirim & menunggu persetujuan Owner.',
            };
        }

        await db.schedules.add({
            branch_id: Number(payload.branch_id),
            user_id: userId,
            schedule_date: scheduleDate,
            type: payload.type,
            shift_label: payload.shift_label,
            notes: payload.notes || '',
            approval_status: approvalStatus,
            requested_by_user_id: actor.id,
        });
        return {
            message: isOwner
                ? 'Jadwal kerja / cuti berhasil ditambahkan ke kalender!'
                : 'Pengajuan izin/cuti terkirim & menunggu persetujuan Owner.',
        };
    },

    async approveSchedule(scheduleId, payload) {
        await db.schedules.update(Number(scheduleId), {
            approval_status: payload.approval_status,
            ...(payload.notes !== undefined ? { notes: payload.notes } : {}),
        });
        return {
            message: payload.approval_status === 'approved'
                ? 'Pengajuan izin / cuti disetujui!'
                : 'Pengajuan izin / cuti ditolak.',
        };
    },

    async deleteSchedule(scheduleId) {
        const sc = await db.schedules.get(Number(scheduleId));
        if (!sc) throw new Error('Jadwal tidak ditemukan.');
        await db.schedules.delete(sc.id);
        return { message: 'Jadwal kalender / pengajuan berhasil dihapus!' };
    },

    async upsertManualAttendance(payload) {
        const userId = Number(payload.user_id);
        const workDate = String(payload.work_date).slice(0, 10);
        const st = await db.staff.get(userId);
        const existing = await db.attendances
            .filter((a) => Number(a.user_id) === userId && String(a.work_date).slice(0, 10) === workDate)
            .first();

        const data = {
            branch_id: Number(payload.branch_id),
            user_id: userId,
            work_date: workDate,
            clock_in_at: existing?.clock_in_at || (payload.status === 'absent' ? null : `${workDate}T${st?.shift_start || '08:00'}:00`),
            clock_out_at: existing?.clock_out_at || (payload.status === 'absent' ? null : `${workDate}T${st?.shift_end || '17:00'}:00`),
            worked_hours: Number(payload.worked_hours || 0),
            late_minutes: Number(payload.late_minutes || 0),
            overtime_hours: Number(payload.overtime_hours || 0),
            gps_distance_meters: existing?.gps_distance_meters ?? 0,
            selfie_note: payload.selfie_note || 'Koreksi manual Owner',
            status: payload.status || 'present',
        };

        if (existing) {
            await db.attendances.update(existing.id, data);
        } else {
            await db.attendances.add(data);
        }
        return { message: `Absensi ${st?.name || 'karyawan'} tanggal ${workDate} berhasil disimpan!` };
    },

    async storeExpense(payload) {
        await db.expenses.add({
            branch_id: Number(payload.branch_id),
            category: payload.category,
            title: payload.title,
            amount: Number(payload.amount),
            detergent_added_ml: Number(payload.detergent_added_ml || 0),
            expense_date: localDateStr(),
        });
        if (payload.paid_from_drawer) {
            const openShift = await db.shifts.filter((s) => s.branch_id === Number(payload.branch_id) && s.status === 'open').first();
            if (openShift) {
                await db.shifts.update(openShift.id, { system_expected_cash: openShift.system_expected_cash - Number(payload.amount) });
            }
        }
        return { message: 'Pengeluaran harian dicatat!' };
    },

    async updateExpense(expenseId, payload) {
        const exp = await db.expenses.get(Number(expenseId));
        if (!exp) throw new Error('Catatan pengeluaran tidak ditemukan.');
        const oldDet = Number(exp.detergent_added_ml || 0);
        const newDet = Number(payload.detergent_added_ml ?? oldDet);
        const delta = newDet - oldDet;
        if (delta !== 0 && exp.branch_id) {
            const branch = await db.branches.get(Number(exp.branch_id));
            if (branch) {
                await db.branches.update(branch.id, {
                    detergent_stock_ml: Math.max(0, Number(branch.detergent_stock_ml || 0) + delta),
                });
            }
        }
        await db.expenses.update(exp.id, {
            category: payload.category,
            title: payload.title,
            amount: Number(payload.amount),
            detergent_added_ml: newDet,
            expense_date: payload.expense_date || exp.expense_date,
        });
        return { message: 'Pengeluaran berhasil diperbarui!' };
    },

    async deleteExpense(expenseId) {
        const exp = await db.expenses.get(Number(expenseId));
        if (!exp) throw new Error('Catatan pengeluaran tidak ditemukan.');
        const oldDet = Number(exp.detergent_added_ml || 0);
        if (oldDet > 0 && exp.branch_id) {
            const branch = await db.branches.get(Number(exp.branch_id));
            if (branch) {
                await db.branches.update(branch.id, {
                    detergent_stock_ml: Math.max(0, Number(branch.detergent_stock_ml || 0) - oldDet),
                });
            }
        }
        await db.expenses.delete(exp.id);
        return { message: 'Catatan pengeluaran berhasil dihapus!' };
    },

    async closeBlindShift(payload) {
        const openShift = await db.shifts.filter((s) => s.branch_id === Number(payload.branch_id) && s.status === 'open').first();
        const actual = Number(payload.actual_counted_cash);
        const diff = actual - openShift.system_expected_cash;

        await db.shifts.update(openShift.id, {
            actual_counted_cash: actual,
            difference_amount: diff,
            status: 'closed',
            closed_at: new Date().toISOString(),
        });

        if (diff !== 0) {
            await db.audit_logs.add({
                actor_name: 'Kasir Shift Demo',
                action: 'BLIND_SHIFT_MISMATCH',
                severity: diff < 0 ? 'critical' : 'warning',
                target_ref: `SHIFT-${openShift.id}`,
                description: `Selisih Tutup Kasir Buta: Fisik Rp ${actual.toLocaleString('id-ID')} vs Sistem Rp ${openShift.system_expected_cash.toLocaleString('id-ID')} (Selisih Rp ${diff.toLocaleString('id-ID')})`,
                created_at: new Date().toISOString(),
            });
        }

        await db.shifts.add({
            branch_id: Number(payload.branch_id),
            cashier_user_id: openShift.cashier_user_id,
            cashier_name: openShift.cashier_name,
            opening_cash: Number(payload.next_opening_cash),
            system_expected_cash: Number(payload.next_opening_cash),
            status: 'open',
            opened_at: new Date().toISOString(),
        });

        return {
            message: diff === 0
                ? 'Uang laci COCOK 100% dengan sistem!'
                : `Shift ditutup! Terdapat selisih Rp ${diff.toLocaleString('id-ID')} yang langsung masuk ke Log Anti-Curang Owner.`,
        };
    },

    async storeStaff(payload) {
        const id = await db.staff.add({
            branch_id: Number(payload.branch_id),
            name: payload.name,
            email: payload.email,
            phone: payload.phone || '',
            role: payload.role,
            base_salary: Number(payload.base_salary),
            daily_meal_allowance: Number(payload.daily_meal_allowance),
            overtime_rate_per_hour: Number(payload.overtime_rate_per_hour || 10000),
            late_penalty_per_occurrence: Number(payload.late_penalty_per_occurrence || 0),
            courier_commission_per_trip: Number(payload.courier_commission_per_trip || 3000),
            shift_start: payload.shift_start || '08:00',
            shift_end: payload.shift_end || '17:00',
            weekly_day_off: payload.weekly_day_off || 'Minggu',
            join_date: payload.join_date || localDateStr(),
            is_active: true,
        });
        return { message: 'Karyawan baru ditambahkan!', staff: await db.staff.get(id) };
    },

    async updateStaff(staffId, payload) {
        const current = await db.staff.get(Number(staffId));
        if (!current) throw new Error('Data karyawan tidak ditemukan.');
        await db.staff.update(current.id, {
            branch_id: Number(payload.branch_id ?? current.branch_id),
            name: payload.name,
            phone: payload.phone ?? current.phone ?? '',
            role: payload.role,
            base_salary: Number(payload.base_salary),
            daily_meal_allowance: Number(payload.daily_meal_allowance),
            overtime_rate_per_hour: Number(payload.overtime_rate_per_hour ?? current.overtime_rate_per_hour ?? 10000),
            late_penalty_per_occurrence: Number(payload.late_penalty_per_occurrence ?? current.late_penalty_per_occurrence ?? 0),
            courier_commission_per_trip: Number(payload.courier_commission_per_trip ?? current.courier_commission_per_trip ?? 3000),
            shift_start: payload.shift_start || current.shift_start || '08:00',
            shift_end: payload.shift_end || current.shift_end || '17:00',
            weekly_day_off: payload.weekly_day_off || current.weekly_day_off || 'Minggu',
            join_date: payload.join_date || current.join_date || null,
            is_active: payload.is_active !== undefined ? Boolean(payload.is_active) : current.is_active,
        });
        return { message: `Data ${payload.name} berhasil diperbarui!`, staff: await db.staff.get(current.id) };
    },

    async storeLoan(payload) {
        await db.loans.add({
            user_id: Number(payload.user_id),
            amount: Number(payload.amount),
            remaining_amount: Number(payload.amount),
            monthly_installment: Number(payload.monthly_installment || 0),
            reason: payload.reason,
            loan_date: localDateStr(),
            is_settled: false,
        });
        return { message: 'Kasbon & cicilan tercatat!' };
    },

    async updateLoan(loanId, payload) {
        const loan = await db.loans.get(Number(loanId));
        if (!loan) throw new Error('Data kasbon tidak ditemukan.');
        const amount = Number(payload.amount);
        const remaining = Math.min(amount, Math.max(0, Number(payload.remaining_amount ?? loan.remaining_amount)));
        await db.loans.update(loan.id, {
            amount,
            remaining_amount: remaining,
            monthly_installment: Number(payload.monthly_installment || 0),
            reason: payload.reason,
            is_settled: remaining === 0,
        });
        return { message: 'Data kasbon karyawan berhasil diperbarui!' };
    },

    async deleteLoan(loanId) {
        const loan = await db.loans.get(Number(loanId));
        if (!loan) throw new Error('Data kasbon tidak ditemukan.');
        await db.loans.delete(loan.id);
        return { message: 'Catatan kasbon berhasil dihapus!' };
    },

    async payLoanInstallment(loanId, payload) {
        const loan = await db.loans.get(Number(loanId));
        if (!loan) throw new Error('Data kasbon tidak ditemukan.');
        const newRem = Math.max(0, Number(loan.remaining_amount) - Number(payload.amount_paid));
        await db.loans.update(loan.id, {
            remaining_amount: newRem,
            is_settled: newRem === 0,
        });
        return { message: newRem === 0 ? 'Kasbon telah dilunasi!' : 'Pembayaran cicilan kasbon berhasil dicatat.' };
    },

    async generatePayroll(payload = {}) {
        const period = payload.period_label || new Date().toISOString().slice(0, 7);
        const staffList = (await db.staff.toArray()).filter((s) => s.role !== 'owner' && s.is_active !== false);
        const allOrders = await db.orders.toArray();
        const allDeliveries = await db.deliveries.toArray();
        const allAttendances = await db.attendances.toArray();
        const activeLoans = (await db.loans.toArray()).filter((l) => !l.is_settled);

        const existingForPeriod = await db.payrolls.filter((p) => p.period_label === period).toArray();
        for (const oldRow of existingForPeriod) {
            await db.payrolls.delete(oldRow.id);
        }

        for (const st of staffList) {
            const attRows = allAttendances.filter((a) => a.user_id === st.id && String(a.work_date).slice(0, 7) === period);
            const days = attRows.filter((a) => a.status !== 'absent').length;
            const lateOccurrences = attRows.filter((a) => Number(a.late_minutes || 0) > 0).length;
            const overtimeHours = attRows.reduce((s, a) => s + Number(a.overtime_hours || 0), 0);
            const overtimePay = Math.round(overtimeHours * Number(st.overtime_rate_per_hour || 10000));
            const penaltyDeduct = lateOccurrences * Number(st.late_penalty_per_occurrence || 0);

            let prodComm = 0;
            for (const o of allOrders) {
                for (const lg of o.process_logs || []) {
                    if (lg.handled_by_user_id === st.id && String(lg.completed_at || '').slice(0, 7) === period) {
                        prodComm += Number(lg.commission_earned_rp || 0);
                    }
                }
            }
            const courComm = allDeliveries
                .filter((d) => d.courier_user_id === st.id && d.status === 'completed' && String(d.completed_at || '').slice(0, 7) === period)
                .reduce((s, d) => s + Number(d.courier_commission_rp || 0), 0);

            const plannedLoanDeduct = activeLoans
                .filter((l) => l.user_id === st.id)
                .reduce((s, l) => {
                    const inst = Number(l.monthly_installment || 0);
                    return s + (inst > 0 ? Math.min(Number(l.remaining_amount), inst) : Number(l.remaining_amount));
                }, 0);

            const meal = days * Number(st.daily_meal_allowance || 0);
            const gross = Number(st.base_salary || 0) + meal + overtimePay + prodComm + courComm;
            const deduct = Math.min(plannedLoanDeduct, Math.round(gross * 0.5));
            const net = Math.max(0, gross - penaltyDeduct - deduct);

            await db.payrolls.add({
                branch_id: st.branch_id,
                user_id: st.id,
                period_label: period,
                days_present: days,
                overtime_hours: overtimeHours,
                base_salary_amount: Number(st.base_salary || 0),
                meal_allowance_total: meal,
                overtime_pay_total: overtimePay,
                production_commission_total: prodComm,
                courier_commission_total: courComm,
                loan_deduction: deduct,
                penalty_deduction: penaltyDeduct,
                net_take_home_pay: net,
                status: 'rekap',
                paid_at: null,
            });
        }

        return { message: `Slip gaji otomatis untuk ${staffList.length} staf periode ${period} berhasil dihitung!` };
    },

    async markPayrollPaid(payrollId) {
        const row = await db.payrolls.get(Number(payrollId));
        if (!row) throw new Error('Data rekap gaji tidak ditemukan.');
        if (row.status !== 'paid') {
            await db.payrolls.update(row.id, { status: 'paid', paid_at: new Date().toISOString() });
            let toDeduct = Number(row.loan_deduction || 0);
            if (toDeduct > 0) {
                const loans = await db.loans.filter((l) => l.user_id === row.user_id && !l.is_settled).toArray();
                for (const loan of loans) {
                    if (toDeduct <= 0) break;
                    const cut = Math.min(Number(loan.remaining_amount), toDeduct);
                    const rem = Math.max(0, Number(loan.remaining_amount) - cut);
                    await db.loans.update(loan.id, { remaining_amount: rem, is_settled: rem === 0 });
                    toDeduct -= cut;
                }
            }
        }
        return { message: 'Slip gaji ditandai SUDAH DIBAYAR & potongan kasbon diperbarui.' };
    },

    async createSubscriptionInvoice(payload) {
        const catalog = {
            umkm_100k: { amount: 100000, months: 1, tokens: 0 },
            juragan_500k: { amount: 500000, months: 1, tokens: 100 },
            yearly_1000k: { amount: 1000000, months: 12, tokens: 100 },
            wa_topup_100: { amount: 50000, months: 0, tokens: 100 },
        };
        const chosen = catalog[payload.package_code];
        const id = await db.invoices.add({
            invoice_number: `SUB-DMO-${Math.floor(1000 + Math.random() * 9000)}`,
            type: payload.package_code,
            amount: chosen.amount,
            months_added: chosen.months,
            wa_tokens_added: chosen.tokens,
            payment_method: 'qris',
            status: 'pending',
        });
        return { message: 'Simulasi QRIS Tagihan dibuat! Klik tombol Simulasi Lunas untuk mengaktifkan paket.', invoice: await db.invoices.get(id) };
    },

    async confirmSubscriptionPayment(invoiceId) {
        const inv = await db.invoices.get(Number(invoiceId));
        const tenantRow = await db.meta.get('tenant');
        const tenant = { ...tenantRow.value };

        await db.invoices.update(inv.id, { status: 'paid', paid_at: new Date().toISOString() });
        if (inv.type === 'juragan_500k') {
            tenant.plan = 'juragan_500k';
            tenant.max_branches = 15;
        }
        tenant.days_remaining += inv.months_added * 30;
        tenant.wa_token_balance += inv.wa_tokens_added;
        await db.meta.put({ key: 'tenant', value: tenant });

        return { message: 'Simulasi Auto-Payment QRIS Berhasil! Kuota cabang & masa aktif langsung bertambah.' };
    },

    async getFinancialLedger(params = {}) {
        await ensureSeeded();
        const todayStr = localDateStr();
        const nowObj = new Date();
        const defaultFrom = `${nowObj.getFullYear()}-${String(nowObj.getMonth() + 1).padStart(2, '0')}-01`;

        let dateFrom = /^\d{4}-\d{2}-\d{2}$/.test(String(params.date_from || '')) ? params.date_from : defaultFrom;
        let dateTo = /^\d{4}-\d{2}-\d{2}$/.test(String(params.date_to || '')) ? params.date_to : todayStr;
        if (dateFrom > dateTo) {
            [dateFrom, dateTo] = [dateTo, dateFrom];
        }

        const branches = await db.branches.toArray();
        const customers = await db.customers.toArray();
        const staff = await db.staff.toArray();
        const allComplaints = await db.complaints.toArray();

        const branchFilter = params.branch_id && params.branch_id !== 'all' ? Number(params.branch_id) : null;
        const inDate = (isoOrDate) => {
            const d = String(isoOrDate || '').slice(0, 10);
            return d >= dateFrom && d <= dateTo;
        };

        const rawOrders = await db.orders.reverse().toArray();
        const enrichedOrders = rawOrders
            .filter((o) => !branchFilter || Number(o.branch_id) === branchFilter)
            .filter((o) => inDate(o.created_at) || (o.paid_at && inDate(o.paid_at)))
            .map((o) => {
                const br = branches.find((b) => Number(b.id) === Number(o.branch_id));
                return {
                    ...o,
                    customer: customers.find((c) => Number(c.id) === Number(o.customer_id)) || null,
                    branch: br || null,
                    branch_name: br?.name || 'Cabang Demo',
                    complaints: allComplaints.filter((c) => Number(c.order_id) === Number(o.id)),
                    tracking_url: `${window.location.origin}/demo#simulasi-nota-${o.invoice_code}`,
                };
            });

        const expenses = (await db.expenses.reverse().toArray())
            .filter((e) => !branchFilter || Number(e.branch_id) === branchFilter)
            .filter((e) => inDate(e.expense_date));

        const paidPayrolls = (await db.payrolls.reverse().toArray())
            .filter((p) => p.status === 'paid' && inDate(p.paid_at))
            .filter((p) => !branchFilter || Number(p.branch_id) === branchFilter)
            .map((p) => ({ ...p, user: staff.find((s) => Number(s.id) === Number(p.user_id)) || null }));

        const shifts = (await db.shifts.reverse().toArray())
            .filter((s) => s.status === 'closed' && inDate(s.closed_at || s.opened_at))
            .filter((s) => !branchFilter || Number(s.branch_id) === branchFilter)
            .map((s) => ({
                ...s,
                branch_name: branches.find((b) => Number(b.id) === Number(s.branch_id))?.name || 'Cabang Demo',
            }));

        const auditLogs = (await db.audit_logs.reverse().toArray()).filter((l) => inDate(l.created_at));

        const paidOrders = enrichedOrders.filter(
            (o) => o.payment_status === 'paid' && o.process_status !== 'voided' && inDate(o.paid_at || o.created_at)
        );
        // Sama seperti server: uang deposit dihitung masuk saat top-up, bukan lagi saat dipakai bayar nota.
        const cashPaidOrders = paidOrders.filter((o) => o.payment_method !== 'deposit_rp');
        const depositTopups = (await db.deposit_transactions.toArray())
            .filter((t) => t.type === 'topup' && inDate(t.created_at))
            .filter((t) => !branchFilter || Number(t.branch_id) === branchFilter);
        const unpaidOrders = enrichedOrders.filter(
            (o) => ['unpaid', 'b2b_billed'].includes(o.payment_status) && o.process_status !== 'voided' && inDate(o.created_at)
        );
        const voidedOrders = enrichedOrders.filter((o) => o.process_status === 'voided' && inDate(o.created_at));

        const byMethod = { cash: 0, qris_toko: 0, transfer: 0, deposit: 0, other: 0 };
        for (const o of paidOrders) {
            const m = o.payment_method === 'deposit_rp' ? 'deposit' : o.payment_method || 'cash';
            if (Object.prototype.hasOwnProperty.call(byMethod, m)) {
                byMethod[m] += Number(o.total_amount || 0);
            } else {
                byMethod.other += Number(o.total_amount || 0);
            }
        }

        const catMap = {};
        for (const e of expenses) {
            if (!catMap[e.category]) {
                catMap[e.category] = { category: e.category, count: 0, total: 0 };
            }
            catMap[e.category].count += 1;
            catMap[e.category].total += Number(e.amount || 0);
        }
        const expensesByCategory = Object.values(catMap).sort((a, b) => b.total - a.total);

        const targetBranches = branchFilter ? branches.filter((b) => Number(b.id) === branchFilter) : branches;
        const branchBreakdown = targetBranches.map((b) => {
            const bRev = paidOrders.filter((o) => Number(o.branch_id) === Number(b.id)).reduce((s, o) => s + Number(o.total_amount || 0), 0);
            const bExp = expenses.filter((e) => Number(e.branch_id) === Number(b.id)).reduce((s, e) => s + Number(e.amount || 0), 0);
            const bPay = paidPayrolls.filter((p) => Number(p.branch_id) === Number(b.id)).reduce((s, p) => s + Number(p.net_take_home_pay || 0), 0);
            const bCashIn =
                cashPaidOrders.filter((o) => Number(o.branch_id) === Number(b.id)).reduce((s, o) => s + Number(o.total_amount || 0), 0) +
                depositTopups.filter((t) => Number(t.branch_id) === Number(b.id)).reduce((s, t) => s + Number(t.amount_rp || 0), 0);
            return {
                branch_id: b.id,
                branch_name: b.name,
                paid_revenue: bRev,
                expenses_total: bExp,
                payroll_paid_total: bPay,
                net_cashflow: bCashIn - (bExp + bPay),
                orders_count: enrichedOrders.filter((o) => Number(o.branch_id) === Number(b.id) && o.process_status !== 'voided').length,
            };
        });

        const txMap = new Map(enrichedOrders.map((o) => [Number(o.id), o]));
        const rawMutations = [];
        for (const o of cashPaidOrders) {
            const effAt = o.paid_at || o.created_at || new Date().toISOString();
            rawMutations.push({
                id: `ord-${o.id}`,
                type: 'in',
                source: 'order',
                occurred_at: effAt,
                date: String(effAt).slice(0, 10),
                ref_code: o.invoice_code,
                description: `Pembayaran Nota: ${o.customer?.name || 'Pelanggan'}`,
                category_label: 'Pembayaran Laundry',
                payment_method: o.payment_method || 'cash',
                branch_id: o.branch_id,
                branch_name: branches.find((b) => Number(b.id) === Number(o.branch_id))?.name || 'Cabang Demo',
                amount: Number(o.total_amount || 0),
                order: txMap.get(Number(o.id)) || null,
            });
        }
        for (const t of depositTopups) {
            rawMutations.push({
                id: `dep-${t.id}`,
                type: 'in',
                source: 'deposit_topup',
                occurred_at: t.created_at,
                date: String(t.created_at).slice(0, 10),
                ref_code: `DEP-${t.id}`,
                description: `Isi Saldo Deposit: ${customers.find((c) => Number(c.id) === Number(t.customer_id))?.name || 'Pelanggan'}`,
                category_label: 'Isi Saldo Deposit',
                payment_method: t.payment_method || 'cash',
                branch_id: t.branch_id,
                branch_name: branches.find((b) => Number(b.id) === Number(t.branch_id))?.name || 'Cabang Demo',
                amount: Number(t.amount_rp || 0),
                order: null,
            });
        }
        for (const e of expenses) {
            const dStr = String(e.expense_date || todayStr).slice(0, 10);
            rawMutations.push({
                id: `exp-${e.id}`,
                type: 'out',
                source: 'expense',
                occurred_at: `${dStr}T12:00:00.000Z`,
                date: dStr,
                ref_code: `EXP-${e.id}`,
                description: e.title,
                category_label: e.category,
                payment_method: 'cash_or_owner',
                branch_id: e.branch_id,
                branch_name: branches.find((b) => Number(b.id) === Number(e.branch_id))?.name || 'Cabang Demo',
                amount: Number(e.amount || 0),
                order: null,
            });
        }
        for (const p of paidPayrolls) {
            const effAt = p.paid_at || new Date().toISOString();
            rawMutations.push({
                id: `pay-${p.id}`,
                type: 'out',
                source: 'payroll',
                occurred_at: effAt,
                date: String(effAt).slice(0, 10),
                ref_code: `GAJI-${p.period_label}`,
                description: `Gaji Karyawan: ${p.user?.name || 'Staf'}`,
                category_label: 'payroll',
                payment_method: 'payroll',
                branch_id: p.branch_id,
                branch_name: branches.find((b) => Number(b.id) === Number(p.branch_id))?.name || 'Cabang Demo',
                amount: Number(p.net_take_home_pay || 0),
                order: null,
            });
        }

        rawMutations.sort((a, b) => String(a.occurred_at).localeCompare(String(b.occurred_at)));
        let running = 0;
        const dailyMap = {};
        for (const row of rawMutations) {
            running = row.type === 'in' ? running + row.amount : running - row.amount;
            row.running_balance = running;
            if (!dailyMap[row.date]) {
                dailyMap[row.date] = { date: row.date, cash_in: 0, cash_out: 0, net: 0 };
            }
            if (row.type === 'in') {
                dailyMap[row.date].cash_in += row.amount;
            } else {
                dailyMap[row.date].cash_out += row.amount;
            }
            dailyMap[row.date].net = dailyMap[row.date].cash_in - dailyMap[row.date].cash_out;
        }

        const dailyTrend = Object.values(dailyMap).sort((a, b) => a.date.localeCompare(b.date));
        const mutationsDesc = [...rawMutations].reverse();

        const paidRevenue = paidOrders.reduce((s, o) => s + Number(o.total_amount || 0), 0);
        const depositTopupTotal = depositTopups.reduce((s, t) => s + Number(t.amount_rp || 0), 0);
        const depositPaidRevenue = paidRevenue - cashPaidOrders.reduce((s, o) => s + Number(o.total_amount || 0), 0);
        const expensesTotal = expenses.reduce((s, e) => s + Number(e.amount || 0), 0);
        const payrollPaidTotal = paidPayrolls.reduce((s, p) => s + Number(p.net_take_home_pay || 0), 0);
        const totalOut = expensesTotal + payrollPaidTotal;
        const activeOrders = enrichedOrders.filter((o) => o.process_status !== 'voided');

        return {
            filters: { date_from: dateFrom, date_to: dateTo, branch_id: branchFilter ?? 'all' },
            summary: {
                paid_revenue: paidRevenue,
                expenses_total: expensesTotal,
                payroll_paid_total: payrollPaidTotal,
                total_cash_out: totalOut,
                net_cashflow: paidRevenue - depositPaidRevenue + depositTopupTotal - totalOut,
                deposit_topup_total: depositTopupTotal,
                deposit_paid_revenue: depositPaidRevenue,
                unpaid_receivables: unpaidOrders.reduce((s, o) => s + Number(o.total_amount || 0), 0),
                voided_total: voidedOrders.reduce((s, o) => s + Number(o.total_amount || 0), 0),
                voided_count: voidedOrders.length,
                orders_count: activeOrders.length,
                paid_orders_count: paidOrders.length,
                unpaid_orders_count: unpaidOrders.length,
                total_weight_kg: Number(activeOrders.reduce((s, o) => s + Number(o.total_weight_kg || 0), 0).toFixed(2)),
                total_pieces: activeOrders.reduce((s, o) => s + Number(o.total_pieces || 0), 0),
                shifts_diff_total: shifts.reduce((s, sh) => s + Number(sh.difference_amount || 0), 0),
            },
            by_payment_method: byMethod,
            expenses_by_category: expensesByCategory,
            branch_breakdown: branchBreakdown,
            daily_trend: dailyTrend,
            mutations: mutationsDesc,
            transactions: enrichedOrders,
            shifts,
            audit_logs: auditLogs,
        };
    },
};
