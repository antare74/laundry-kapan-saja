import React, { useEffect, useState } from 'react';
import {
    AlertTriangle,
    Camera,
    MessageCircle,
    Plus,
    Minus,
    Trash2,
    Search,
    Printer,
    ShieldAlert,
    ArrowRight,
    ArrowLeft,
    Truck,
    Check,
    CheckSquare,
    Square,
    QrCode,
    ChevronDown,
    Clock,
    MessageSquareWarning,
    Settings2,
    Edit3,
    X,
    MapPin,
    Navigation,
    Receipt,
    User,
    Shirt,
    Sparkles,
    Archive,
    StickyNote,
} from 'lucide-react';
import { buildWaUrl, compressImageToWebP, formatPieces, formatRp, getDueInfo } from '../services/dataAdapter';
import { CourierRouteMap, GojekPinPicker } from '../components/GojekStyleMap';

const CUSTOM_NOTE_PRESETS = [
    'Jangan setrika terlalu panas',
    'Pisah baju putih',
    'Ada noda / kancing lepas',
    'Lipat saja tanpa hanger',
];

const CUSTOMER_BOOTSTRAP_LIMIT = 200;

/**
 * Bootstrap hanya mengirim 200 pelanggan. Kalau daftarnya terpotong, pelanggan sisanya dicari ke server
 * lalu digabung ke daftar lokal; toko kecil & mode demo tetap murni pencarian lokal.
 */
function useCustomersWithRemoteSearch(service, customers, query) {
    const [remoteCustomers, setRemoteCustomers] = useState([]);
    const q = query.trim();
    const isTruncated = customers.length >= CUSTOMER_BOOTSTRAP_LIMIT;

    useEffect(() => {
        if (!isTruncated || q.length < 2) {
            // Kembalikan state yang sama bila sudah kosong agar tidak memicu render ulang tanpa henti.
            setRemoteCustomers((prev) => (prev.length ? [] : prev));
            return undefined;
        }
        let cancelled = false;
        const timer = setTimeout(async () => {
            try {
                const res = await service.searchCustomers(q);
                if (!cancelled) {
                    setRemoteCustomers(res.customers || []);
                }
            } catch {
                // Pencarian lokal tetap berjalan bila server gagal.
            }
        }, 300);
        return () => {
            cancelled = true;
            clearTimeout(timer);
        };
    }, [service, q, isTruncated, customers]);

    const localIds = new Set(customers.map((c) => Number(c.id)));
    return [...customers, ...remoteCustomers.filter((c) => !localIds.has(Number(c.id)))];
}

export function PosWindow({ state, service, isDemo, notify, reload, onOpenReceipt, onOpenWindow }) {
    const packages = (state.packages || []).filter((p) => p.is_active !== false);
    const customers = state.customers || [];
    const isOwner = state.user?.role === 'owner';

    const [custMode, setCustMode] = useState('existing');
    const [customerId, setCustomerId] = useState('');
    const [custSearch, setCustSearch] = useState('');
    const [custDropdownOpen, setCustDropdownOpen] = useState(false);
    // Pelanggan hasil pencarian server hilang dari daftar begitu kotak cari dikosongkan, jadi simpan yang dipilih.
    const [pickedCustomer, setPickedCustomer] = useState(null);
    const searchableCustomers = useCustomersWithRemoteSearch(service, customers, custSearch);
    const [newCust, setNewCust] = useState({ name: '', phone: '', address: '', notes: '' });
    const [pkgFilter, setPkgFilter] = useState('all');
    const [orderType, setOrderType] = useState('walkin');
    const [totalPieces, setTotalPieces] = useState('');
    const [piecesNotCounted, setPiecesNotCounted] = useState(false);
    const [parfum, setParfum] = useState('Sakura Fresh');
    const [paymentStatus, setPaymentStatus] = useState('unpaid');
    const [paymentMethod, setPaymentMethod] = useState('cash');
    const [showExtra, setShowExtra] = useState(false);
    const [discount, setDiscount] = useState(0);
    const [precheckNotes, setPrecheckNotes] = useState('');
    const [photoInfo, setPhotoInfo] = useState(null);
    const [submitting, setSubmitting] = useState(false);
    const summaryRef = React.useRef(null);

    const [cart, setCart] = useState([]);

    // Nota baru selalu mulai kosong agar tidak tercatat ke pelanggan / isi nota sebelumnya.
    const resetForm = () => {
        setCustMode('existing');
        setCustomerId('');
        setCustSearch('');
        setNewCust({ name: '', phone: '', address: '', notes: '' });
        setOrderType('walkin');
        setTotalPieces('');
        setPiecesNotCounted(false);
        setPaymentStatus('unpaid');
        setPaymentMethod('cash');
        setDiscount(0);
        setPrecheckNotes('');
        setPhotoInfo(null);
        setCart([]);
    };

    const selectedCustomer = custMode === 'existing'
        ? customers.find((c) => Number(c.id) === Number(customerId))
            ?? (Number(pickedCustomer?.id) === Number(customerId) ? pickedCustomer : null)
        : null;

    const filteredCustomers = searchableCustomers.filter((c) => {
        const q = custSearch.trim().toLowerCase();
        if (!q) return true;
        return (
            String(c.name || '').toLowerCase().includes(q) ||
            String(c.phone_wa || '').toLowerCase().includes(q) ||
            String(c.address || '').toLowerCase().includes(q)
        );
    });

    const activeBranch = (state.branches || []).find((b) => b.id === state.active_branch_id);

    const filteredPackages = packages.filter((pkg) => {
        if (pkgFilter === 'all') return true;
        if (pkgFilter === 'kiloan') return pkg.unit_type === 'kg';
        if (pkgFilter === 'satuan') return pkg.unit_type === 'pcs';
        if (pkgFilter === 'meteran') return pkg.unit_type === 'm2';
        return true;
    });

    const addPackageToCart = (pkg) => {
        setCart((prev) => {
            const idx = prev.findIndex((i) => Number(i.service_package_id) === Number(pkg.id));
            if (idx > -1 && pkg.unit_type !== 'm2') {
                const copy = [...prev];
                const step = pkg.unit_type === 'pcs' ? 1 : 1;
                copy[idx] = { ...copy[idx], qty: Number((Number(copy[idx].qty) + step).toFixed(1)) };
                return copy;
            }
            return [
                ...prev,
                {
                    service_package_id: pkg.id,
                    qty: Number(pkg.min_qty || 1),
                    length_m: 2,
                    width_m: 3,
                    item_notes: '',
                },
            ];
        });
    };

    const appendCustomPreset = (preset) => {
        setPrecheckNotes((prev) => {
            const clean = prev.trim();
            if (!clean) return preset;
            if (clean.toLowerCase().includes(preset.toLowerCase())) return clean;
            return `${clean}; ${preset}`;
        });
    };

    const calcLines = cart.map((row) => {
        const pkg = packages.find((p) => Number(p.id) === Number(row.service_package_id));
        if (!pkg) return { ...row, pkg: null, rawQty: 0, minQty: 1, billableQty: 0, isBelowMin: false, lineTotal: 0 };
        const minQty = Math.max(0.1, Number(pkg.min_qty || 1));
        const rawQty =
            pkg.unit_type === 'm2'
                ? Number((Number(row.length_m || 1) * Number(row.width_m || 1)).toFixed(2))
                : Number(row.qty || 0);
        const isBelowMin = pkg.unit_type !== 'm2' && rawQty > 0 && rawQty < minQty;
        const billableQty = pkg.unit_type === 'm2' ? rawQty : Math.max(rawQty, minQty);
        return {
            ...row,
            pkg,
            rawQty,
            minQty,
            billableQty,
            isBelowMin,
            lineTotal: Math.round(billableQty * pkg.price),
        };
    });

    const totalKg = calcLines.filter((l) => l.pkg?.unit_type === 'kg').reduce((s, l) => s + l.billableQty, 0);
    const subtotal = calcLines.reduce((s, l) => s + l.lineTotal, 0);
    const deliveryFee =
        orderType === 'pickup_delivery'
            ? totalKg >= (activeBranch?.free_delivery_min_kg || 5) && totalKg > 0
                ? 0
                : Number(activeBranch?.delivery_fee_flat || 10000)
            : 0;
    const grandTotal = Math.max(0, subtotal + deliveryFee - Number(discount || 0));

    const handlePhotoChange = async (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        try {
            const compressed = await compressImageToWebP(file);
            setPhotoInfo(compressed);
            notify(`Foto cucian siap, ikut tersimpan saat nota disimpan (${compressed.sizeKb} KB)`);
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        if (custMode === 'existing' && !selectedCustomer) {
            notify('Pilih pelanggan lama terlebih dahulu atau tambah pelanggan baru.', 'error');
            return;
        }
        if (calcLines.length === 0) {
            notify('Pilih jenis cucian terlebih dahulu.', 'error');
            return;
        }
        if (!piecesNotCounted && !(Number(totalPieces) >= 1)) {
            notify('Hitung dan isi Jumlah Potong cucian, atau centang "Tidak dihitung" bila memang tidak sempat menghitung.', 'error');
            return;
        }
        setSubmitting(true);
        try {
            const res = await service.createOrder({
                branch_id: state.active_branch_id,
                customer_id: custMode === 'existing' ? customerId : null,
                new_customer_name: custMode === 'new' ? newCust.name : null,
                new_customer_phone: custMode === 'new' ? newCust.phone : null,
                new_customer_address: custMode === 'new' ? newCust.address : null,
                new_customer_notes: custMode === 'new' ? newCust.notes : null,
                order_type: orderType,
                total_pieces: piecesNotCounted ? null : Number(totalPieces),
                pieces_not_counted: piecesNotCounted,
                parfum_choice: parfum,
                payment_status: orderType === 'b2b' ? 'b2b_billed' : paymentStatus,
                payment_method: paymentMethod,
                discount_amount: Number(discount || 0),
                precheck_condition_notes: precheckNotes,
                checkin_photo: photoInfo?.dataUrl || null,
                items: calcLines.map((l) => ({
                    service_package_id: l.service_package_id,
                    qty: l.rawQty,
                    length_m: l.pkg?.unit_type === 'm2' ? l.length_m : null,
                    width_m: l.pkg?.unit_type === 'm2' ? l.width_m : null,
                    item_notes: l.item_notes || '',
                })),
            });
            notify(res.message);
            resetForm();
            await reload();
            onOpenReceipt(res.order);
        } catch (err) {
            notify(err.message, 'error');
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <form onSubmit={handleSubmit} className="grid md:grid-cols-12 gap-6 lg:gap-8 text-sm sm:text-base">
            {/* Kiri: Pelanggan & Jenis Layanan */}
            <div className="md:col-span-7 space-y-6">
                <div className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <label className="font-semibold text-slate-800 text-base lg:text-lg">1. Data Pelanggan</label>
                        <div className="flex max-w-full overflow-x-auto no-scrollbar rounded-xl bg-slate-100 p-1 border border-slate-200 text-xs sm:text-sm">
                            <button
                                type="button"
                                onClick={() => setCustMode('existing')}
                                className={`px-3.5 py-1.5 rounded-lg font-medium transition ${
                                    custMode === 'existing' ? 'bg-white text-blue-600 shadow-2xs' : 'text-slate-600'
                                }`}
                            >
                                Pelanggan Lama
                            </button>
                            <button
                                type="button"
                                onClick={() => setCustMode('new')}
                                className={`px-3.5 py-1.5 rounded-lg font-medium transition ${
                                    custMode === 'new' ? 'bg-white text-blue-600 shadow-2xs' : 'text-slate-600'
                                }`}
                            >
                                + Pelanggan Baru
                            </button>
                        </div>
                    </div>

                    {custMode === 'existing' ? (
                        <div className="space-y-2.5">
                            <div className="relative">
                                <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                                <input
                                    type="text"
                                    placeholder="Cari nama, nomor WA, atau alamat pelanggan..."
                                    value={custSearch}
                                    onFocus={() => setCustDropdownOpen(true)}
                                    onChange={(e) => {
                                        setCustSearch(e.target.value);
                                        setCustDropdownOpen(true);
                                    }}
                                    onBlur={() => setTimeout(() => setCustDropdownOpen(false), 150)}
                                    className="w-full pl-10 pr-10 py-3 rounded-xl border border-slate-300 bg-white font-medium text-slate-800 text-sm sm:text-base outline-none focus:border-blue-500"
                                />
                                {custSearch && (
                                    <button
                                        type="button"
                                        onMouseDown={(e) => {
                                            e.preventDefault();
                                            setCustSearch('');
                                            setCustDropdownOpen(true);
                                        }}
                                        aria-label="Hapus pencarian pelanggan"
                                        className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 p-1"
                                    >
                                        <X className="w-4 h-4" />
                                    </button>
                                )}

                                {custDropdownOpen && (
                                    <div className="absolute z-30 mt-1.5 w-full max-h-60 overflow-y-auto rounded-xl border border-slate-300 bg-white shadow-lg divide-y divide-slate-100">
                                        {filteredCustomers.length > 0 ? (
                                            filteredCustomers.map((c) => {
                                                const isSelected = Number(c.id) === Number(customerId);
                                                return (
                                                    <button
                                                        key={c.id}
                                                        type="button"
                                                        onMouseDown={(e) => {
                                                            e.preventDefault();
                                                            setCustomerId(c.id);
                                                            setPickedCustomer(c);
                                                            setCustSearch('');
                                                            setCustDropdownOpen(false);
                                                        }}
                                                        className={`w-full px-4 py-2.5 text-left hover:bg-blue-50/70 transition flex items-center justify-between gap-2 ${
                                                            isSelected ? 'bg-blue-50/70' : ''
                                                        }`}
                                                    >
                                                        <div className="min-w-0">
                                                            <div className="font-semibold text-slate-900 text-sm truncate">
                                                                {c.name}{' '}
                                                                <span className="font-normal text-slate-500">({c.phone_wa})</span>
                                                            </div>
                                                            {c.address && (
                                                                <div className="text-xs text-slate-500 truncate">{c.address}</div>
                                                            )}
                                                        </div>
                                                        <div className="flex items-center gap-2 shrink-0">
                                                            {Number(c.deposit_balance_rp || 0) > 0 && (
                                                                <span className="px-2 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-semibold">
                                                                    Saldo {formatRp(c.deposit_balance_rp)}
                                                                </span>
                                                            )}
                                                            {isSelected && <Check className="w-4 h-4 text-blue-700" />}
                                                        </div>
                                                    </button>
                                                );
                                            })
                                        ) : (
                                            <div className="p-4 text-center space-y-2">
                                                <div className="text-xs sm:text-sm text-slate-500">
                                                    Pelanggan tidak ditemukan.
                                                </div>
                                                <button
                                                    type="button"
                                                    onMouseDown={(e) => {
                                                        e.preventDefault();
                                                        const q = custSearch.trim();
                                                        const isPhone = /^[\d+\-\s]{5,}$/.test(q);
                                                        setCustMode('new');
                                                        setNewCust((prev) => ({
                                                            ...prev,
                                                            name: isPhone ? '' : q,
                                                            phone: isPhone ? q : '',
                                                        }));
                                                        setCustSearch('');
                                                        setCustDropdownOpen(false);
                                                    }}
                                                    className="px-3.5 py-1.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white text-xs font-semibold transition"
                                                >
                                                    + Daftarkan &ldquo;{custSearch.trim()}&rdquo; sebagai Pelanggan Baru
                                                </button>
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>

                            {selectedCustomer && (
                                <div className="bg-blue-50/60 border border-blue-200 rounded-xl px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs sm:text-sm">
                                    <div>
                                        <span className="text-slate-500 mr-1.5">Terpilih:</span>
                                        <span className="font-semibold text-slate-900">{selectedCustomer.name}</span>
                                        <span className="text-slate-600 ml-1.5">({selectedCustomer.phone_wa})</span>
                                        {selectedCustomer.address && (
                                            <span className="text-slate-500 block sm:inline sm:ml-2">
                                                • {selectedCustomer.address}
                                            </span>
                                        )}
                                    </div>
                                    {Number(selectedCustomer.deposit_balance_rp || 0) > 0 && (
                                        <span className="px-2.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-semibold text-xs">
                                            Saldo {formatRp(selectedCustomer.deposit_balance_rp)}
                                        </span>
                                    )}
                                </div>
                            )}

                            {selectedCustomer?.permanent_notes && (
                                <div className="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 flex items-center gap-2.5 text-xs sm:text-sm">
                                    <AlertTriangle className="w-5 h-5 text-amber-600 shrink-0" />
                                    <span>{selectedCustomer.permanent_notes}</span>
                                </div>
                            )}
                        </div>
                    ) : (
                        <div className="grid sm:grid-cols-2 gap-3">
                            <input
                                required
                                placeholder="Nama Pelanggan *"
                                value={newCust.name}
                                onChange={(e) => setNewCust({ ...newCust, name: e.target.value })}
                                className="px-4 py-3 rounded-xl border border-slate-300 outline-none focus:border-blue-500"
                            />
                            <input
                                required
                                placeholder="Nomor WhatsApp *"
                                value={newCust.phone}
                                onChange={(e) => setNewCust({ ...newCust, phone: e.target.value })}
                                className="px-4 py-3 rounded-xl border border-slate-300 outline-none focus:border-blue-500"
                            />
                            <input
                                placeholder="Alamat (opsional)"
                                value={newCust.address}
                                onChange={(e) => setNewCust({ ...newCust, address: e.target.value })}
                                className="px-4 py-3 rounded-xl border border-slate-300 outline-none focus:border-blue-500"
                            />
                            <input
                                placeholder="Catatan parfum / alergi"
                                value={newCust.notes}
                                onChange={(e) => setNewCust({ ...newCust, notes: e.target.value })}
                                className="px-4 py-3 rounded-xl border border-slate-300 outline-none focus:border-blue-500"
                            />
                        </div>
                    )}
                </div>

                <div className="space-y-3 pt-5 border-t border-slate-200">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="font-semibold text-slate-800 text-base lg:text-lg block">2. Pilih Paket Layanan</label>
                            {isOwner && onOpenWindow && (
                                <button
                                    type="button"
                                    onClick={() => onOpenWindow('branches', 'packages')}
                                    className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 text-xs font-semibold transition"
                                >
                                    <Settings2 className="w-3.5 h-3.5" />
                                    <span>Kelola Paket</span>
                                </button>
                            )}
                        </div>
                        <div className="flex max-w-full overflow-x-auto no-scrollbar rounded-xl bg-slate-100 p-1 border border-slate-200 text-xs sm:text-sm">
                            {[
                                { k: 'all', l: 'Semua' },
                                { k: 'kiloan', l: 'Kiloan (Kg)' },
                                { k: 'satuan', l: 'Satuan (Pcs)' },
                                { k: 'meteran', l: 'Meteran (m²)' },
                            ].map((f) => (
                                <button
                                    key={f.k}
                                    type="button"
                                    onClick={() => setPkgFilter(f.k)}
                                    className={`px-3 py-1 rounded-lg font-medium transition ${
                                        pkgFilter === f.k ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'
                                    }`}
                                >
                                    {f.l}
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="grid grid-cols-2 gap-2.5 sm:gap-3">
                        {filteredPackages.map((pkg) => {
                            const inCartItems = cart.filter((i) => Number(i.service_package_id) === Number(pkg.id));
                            const inCartQty = inCartItems.reduce((sum, i) => sum + Number(i.qty || 1), 0);
                            const isAdded = inCartItems.length > 0;
                            return (
                                <button
                                    key={pkg.id}
                                    type="button"
                                    onClick={() => addPackageToCart(pkg)}
                                    className={`relative p-3 sm:p-4 rounded-xl border text-left transition flex flex-col sm:flex-row sm:items-center justify-between gap-2 sm:gap-3 group active:scale-[0.98] ${
                                        isAdded
                                            ? 'border-blue-600 bg-blue-50/55 ring-1 ring-blue-600/20'
                                            : 'border-slate-200 hover:border-blue-400 bg-slate-50/70 hover:bg-blue-50/30'
                                    }`}
                                >
                                    <div className="min-w-0 flex-1">
                                        <div className="font-semibold text-slate-800 text-[13px] sm:text-base leading-snug line-clamp-2 pr-6 sm:pr-0">
                                            {pkg.name}
                                        </div>
                                        <div className="flex flex-wrap items-center gap-1.5 mt-1">
                                            <span className="text-blue-700 font-bold text-xs sm:text-sm tabular-nums">
                                                {formatRp(pkg.price)}/{pkg.unit_type.toUpperCase()}
                                            </span>
                                            {Number(pkg.min_qty) > 1 && (
                                                <span className="px-1.5 py-0.5 rounded bg-amber-50 border border-amber-200 text-amber-800 text-[10px] sm:text-xs font-semibold">
                                                    Min.{pkg.min_qty}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                    {isAdded ? (
                                        <span className="max-sm:absolute max-sm:top-2.5 max-sm:right-2.5 shrink-0 px-2 py-0.5 sm:px-2.5 sm:py-1 rounded-lg bg-blue-700 text-white text-[11px] sm:text-xs font-bold tabular-nums">
                                            {pkg.unit_type === 'm2' ? `${inCartItems.length}x` : `${inCartQty} ${pkg.unit_type}`}
                                        </span>
                                    ) : (
                                        <div className="max-sm:hidden w-10 h-10 rounded-xl bg-white border border-slate-200 group-hover:bg-blue-600 group-hover:text-white group-hover:border-blue-600 text-slate-600 flex items-center justify-center transition shrink-0">
                                            <Plus className="w-5 h-5" />
                                        </div>
                                    )}
                                </button>
                            );
                        })}
                    </div>

                    {filteredPackages.length === 0 && (
                        <div className="p-4 rounded-xl border border-dashed border-slate-300 bg-slate-50 flex flex-wrap items-center justify-between gap-3 text-xs sm:text-sm text-slate-600">
                            <span>Belum ada paket layanan untuk kategori ini.</span>
                            {isOwner && onOpenWindow && (
                                <button
                                    type="button"
                                    onClick={() => onOpenWindow('branches', 'packages')}
                                    className="px-3.5 py-1.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold transition"
                                >
                                    + Buat Paket Baru
                                </button>
                            )}
                        </div>
                    )}
                </div>

                {/* Opsi Tambahan Lipat */}
                <div>
                    <button
                        type="button"
                        onClick={() => setShowExtra(!showExtra)}
                        className="w-full py-2.5 px-3.5 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200 text-slate-600 font-medium text-xs sm:text-sm flex items-center justify-between transition"
                    >
                        <span>Pengaturan Tambahan (Antar-Jemput, Foto, Diskon)</span>
                        <ChevronDown className={`w-4 h-4 transition ${showExtra ? 'rotate-180' : ''}`} />
                    </button>

                    {showExtra && (
                        <div className="mt-2.5 p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3 text-xs sm:text-sm">
                            <div className="grid sm:grid-cols-2 gap-2.5">
                                <div>
                                    <label className="block font-medium text-slate-600 mb-1">Pengambilan</label>
                                    <select
                                        value={orderType}
                                        onChange={(e) => setOrderType(e.target.value)}
                                        className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white"
                                    >
                                        <option value="walkin">Diambil di Toko</option>
                                        <option value="pickup_delivery">Antar-Jemput Kurir</option>
                                        <option value="b2b">Tagihan Bulanan (Kos/Hotel)</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="block font-medium text-slate-600 mb-1">Potongan Diskon (Rp)</label>
                                    <input
                                        type="number"
                                        min="0"
                                        value={discount}
                                        onChange={(e) => setDiscount(e.target.value)}
                                        className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white"
                                    />
                                </div>
                            </div>
                            <div className="flex items-center justify-between">
                                <span className="text-slate-600">
                                    {photoInfo ? `Foto terlampir (${photoInfo.sizeKb} KB)` : 'Foto bukti pakaian masuk (opsional)'}
                                </span>
                                <label className="px-3 py-1.5 rounded-lg bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 font-medium cursor-pointer">
                                    Upload Foto
                                    <input type="file" accept="image/*" onChange={handlePhotoChange} className="hidden" />
                                </label>
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {/* Kanan: Ringkasan Nota */}
            <div ref={summaryRef} className="md:col-span-5 scroll-mt-4">
                <div className="bg-slate-50 border border-slate-200 rounded-2xl p-4 sm:p-6 space-y-4">
                    <div className="font-semibold text-slate-800 text-base lg:text-lg">3. Ringkasan Nota</div>

                    <div className="space-y-3">
                        {calcLines.map((row, idx) => (
                            <div key={idx} className="bg-white border border-slate-200 rounded-xl p-3.5 space-y-2.5">
                                <div className="flex items-center justify-between gap-2">
                                    <div>
                                        <span className="font-medium text-slate-800 text-sm sm:text-base">{row.pkg?.name}</span>
                                        {row.minQty > 1 && row.pkg?.unit_type !== 'm2' && (
                                            <span className="ml-2 text-xs text-slate-500">
                                                (Min. {row.minQty} {row.pkg?.unit_type})
                                            </span>
                                        )}
                                    </div>
                                    {calcLines.length > 1 && (
                                        <button
                                            type="button"
                                            onClick={() => setCart(cart.filter((_, i) => i !== idx))}
                                            className="text-slate-400 hover:text-red-600"
                                        >
                                            <Trash2 className="w-4 h-4" />
                                        </button>
                                    )}
                                </div>

                                {row.pkg?.unit_type === 'm2' ? (
                                    <div className="flex items-center justify-between text-sm">
                                        <div className="flex items-center gap-1.5">
                                            <input
                                                type="number"
                                                step="0.1"
                                                min="0.5"
                                                value={row.length_m}
                                                onChange={(e) => {
                                                    const copy = [...cart];
                                                    copy[idx].length_m = e.target.value;
                                                    setCart(copy);
                                                }}
                                                className="w-16 px-2.5 py-1.5 rounded-lg border border-slate-300 text-center font-semibold"
                                            />
                                            <span>m ×</span>
                                            <input
                                                type="number"
                                                step="0.1"
                                                min="0.5"
                                                value={row.width_m}
                                                onChange={(e) => {
                                                    const copy = [...cart];
                                                    copy[idx].width_m = e.target.value;
                                                    setCart(copy);
                                                }}
                                                className="w-16 px-2.5 py-1.5 rounded-lg border border-slate-300 text-center font-semibold"
                                            />
                                            <span>m</span>
                                        </div>
                                        <span className="font-semibold text-slate-800 text-base">{formatRp(row.lineTotal)}</span>
                                    </div>
                                ) : (
                                    <div className="flex items-center justify-between">
                                        <div className="flex items-center gap-2">
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    const step = row.pkg?.unit_type === 'pcs' ? 1 : 0.5;
                                                    const minInput = row.pkg?.unit_type === 'pcs' ? 1 : 0.5;
                                                    const copy = [...cart];
                                                    copy[idx].qty = Math.max(minInput, Number((Number(copy[idx].qty) - step).toFixed(1)));
                                                    setCart(copy);
                                                }}
                                                className="w-10 h-10 sm:w-8 sm:h-8 rounded-lg bg-slate-100 hover:bg-slate-200 flex items-center justify-center"
                                            >
                                                <Minus className="w-4 h-4" />
                                            </button>
                                            <input
                                                type="number"
                                                step={row.pkg?.unit_type === 'pcs' ? '1' : '0.1'}
                                                min={row.pkg?.unit_type === 'pcs' ? '1' : '0.1'}
                                                value={row.qty}
                                                onChange={(e) => {
                                                    const copy = [...cart];
                                                    copy[idx].qty = e.target.value;
                                                    setCart(copy);
                                                }}
                                                className="w-18 py-2 sm:py-1.5 rounded-lg border border-slate-300 text-center font-semibold text-base"
                                            />
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    const step = row.pkg?.unit_type === 'pcs' ? 1 : 0.5;
                                                    const copy = [...cart];
                                                    copy[idx].qty = Number((Number(copy[idx].qty) + step).toFixed(1));
                                                    setCart(copy);
                                                }}
                                                className="w-10 h-10 sm:w-8 sm:h-8 rounded-lg bg-slate-100 hover:bg-slate-200 flex items-center justify-center"
                                            >
                                                <Plus className="w-4 h-4" />
                                            </button>
                                            <span className="text-xs sm:text-sm text-slate-500 uppercase">{row.pkg?.unit_type}</span>
                                        </div>
                                        <span className="font-semibold text-slate-800 text-base">{formatRp(row.lineTotal)}</span>
                                    </div>
                                )}

                                {row.isBelowMin && (
                                    <div className="px-2.5 py-1.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-xs font-medium">
                                        Berat aktual {row.rawQty} {row.pkg?.unit_type} &lt; min. {row.minQty} {row.pkg?.unit_type}, ditagih{' '}
                                        <strong>
                                            {row.minQty} {row.pkg?.unit_type}
                                        </strong>
                                    </div>
                                )}

                                <input
                                    placeholder="Catatan item (opsional, mis: noda kerah / lipat rapi)"
                                    value={row.item_notes || ''}
                                    onChange={(e) => {
                                        const copy = [...cart];
                                        copy[idx] = { ...copy[idx], item_notes: e.target.value };
                                        setCart(copy);
                                    }}
                                    className="w-full px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50/70 text-xs text-slate-700 outline-none focus:border-blue-500"
                                />
                            </div>
                        ))}
                    </div>

                    <div className="grid grid-cols-2 gap-3 text-sm">
                        <div>
                            <label className="block font-medium text-slate-600 mb-1">Jumlah Potong (Pcs)</label>
                            <input
                                type="number"
                                min="1"
                                required={!piecesNotCounted}
                                disabled={piecesNotCounted}
                                value={piecesNotCounted ? '' : totalPieces}
                                onChange={(e) => setTotalPieces(e.target.value)}
                                placeholder={piecesNotCounted ? 'Tidak dihitung' : 'Hitung dulu'}
                                className="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white font-semibold disabled:bg-slate-100 disabled:text-slate-500"
                            />
                            <label className="mt-1.5 flex items-center gap-1.5 text-xs text-slate-600">
                                <input
                                    type="checkbox"
                                    checked={piecesNotCounted}
                                    onChange={(e) => setPiecesNotCounted(e.target.checked)}
                                />
                                Tidak dihitung
                            </label>
                            {piecesNotCounted && (
                                <p className="mt-1 text-xs text-amber-700">Di nota tertulis &ldquo;tidak dihitung&rdquo;, jadi laundry tidak menjamin jumlah potong.</p>
                            )}
                        </div>
                        <div>
                            <div className="flex items-center justify-between mb-1">
                                <label className="block font-medium text-slate-600">Parfum</label>
                                {isOwner && onOpenWindow && (
                                    <button
                                        type="button"
                                        onClick={() => onOpenWindow('branches', 'profile')}
                                        className="text-xs font-semibold text-blue-700 hover:underline"
                                    >
                                        Atur
                                    </button>
                                )}
                            </div>
                            {(() => {
                                const baseOptions = state.tenant?.parfum_options?.length
                                    ? state.tenant.parfum_options
                                    : ['Sakura Fresh', 'Sakura Lembut', 'Akasia Strong', 'Downy Mistik', 'Tanpa Parfum'];
                                const options = parfum && !baseOptions.includes(parfum) ? [...baseOptions, parfum] : baseOptions;
                                return (
                                    <select
                                        value={parfum}
                                        onChange={(e) => setParfum(e.target.value)}
                                        className="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white font-medium"
                                    >
                                        {options.map((opt) => (
                                            <option key={opt} value={opt}>{opt}</option>
                                        ))}
                                    </select>
                                );
                            })()}
                        </div>
                    </div>

                    {/* Custom Catatan Nota selalu terlihat + Preset Klik Cepat */}
                    <div className="space-y-2">
                        <label className="block text-sm font-medium text-slate-600">Catatan Khusus Nota (Custom)</label>
                        <textarea
                            rows="2"
                            placeholder="Misal: Pisah baju putih, kemeja jangan terlalu panas, ada noda tinta..."
                            value={precheckNotes}
                            onChange={(e) => setPrecheckNotes(e.target.value)}
                            className="w-full px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm outline-none focus:border-blue-500"
                        />
                        <div className="flex flex-wrap gap-1.5">
                            {CUSTOM_NOTE_PRESETS.map((pr) => (
                                <button
                                    key={pr}
                                    type="button"
                                    onClick={() => appendCustomPreset(pr)}
                                    className="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:border-blue-400 hover:bg-blue-50/50 text-xs font-medium text-slate-600 transition"
                                >
                                    + {pr}
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="pt-3 border-t border-slate-200 flex items-baseline justify-between">
                        <span className="font-medium text-slate-600 text-base">Total Tagihan</span>
                        <span className="text-2xl lg:text-3xl font-bold text-blue-600">{formatRp(grandTotal)}</span>
                    </div>

                    <div className="grid grid-cols-2 gap-2.5 text-sm">
                        <button
                            type="button"
                            onClick={() => setPaymentStatus('unpaid')}
                            className={`py-3 rounded-xl font-semibold border transition ${
                                paymentStatus === 'unpaid'
                                    ? 'bg-amber-50 text-amber-800 border-amber-300'
                                    : 'bg-white text-slate-600 border-slate-200'
                            }`}
                        >
                            Bayar Saat Ambil
                        </button>
                        <button
                            type="button"
                            onClick={() => setPaymentStatus('paid')}
                            className={`py-3 rounded-xl font-semibold border transition ${
                                paymentStatus === 'paid'
                                    ? 'bg-emerald-50 text-emerald-800 border-emerald-300'
                                    : 'bg-white text-slate-600 border-slate-200'
                            }`}
                        >
                            Bayar Sekarang
                        </button>
                    </div>

                    {paymentStatus === 'paid' && (
                        <select
                            value={paymentMethod}
                            onChange={(e) => setPaymentMethod(e.target.value)}
                            className="w-full px-4 py-3 rounded-xl border border-slate-300 bg-white font-medium text-sm sm:text-base"
                        >
                            <option value="cash">Tunai</option>
                            <option value="qris_toko">QRIS Toko</option>
                            <option value="transfer">Transfer Bank</option>
                            <option value="deposit_rp">Potong Saldo Member</option>
                        </select>
                    )}
                    {paymentStatus === 'paid' && <StorePaymentInfo branch={activeBranch} method={paymentMethod} amount={grandTotal} />}

                    <button
                        type="submit"
                        disabled={submitting}
                        className="hidden md:block w-full py-3.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-semibold text-base shadow-2xs transition"
                    >
                        {submitting ? 'Menyimpan...' : 'Simpan & Cetak Nota'}
                    </button>
                </div>
            </div>

            {/* STICKY CHECKOUT BAR HP: ketuk total untuk lompat ke ringkasan, atau langsung buat nota */}
            <div className="md:hidden sticky -bottom-3.5 sm:-bottom-6 -mx-3.5 sm:-mx-6 -mb-3.5 sm:-mb-6 z-20 bg-white/95 backdrop-blur-md border-t border-slate-200 px-3.5 py-2.5 flex items-center justify-between gap-2.5 shadow-[0_-4px_16px_rgba(15,23,42,0.08)]">
                <button
                    type="button"
                    onClick={() => summaryRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' })}
                    className="min-w-0 flex-1 text-left"
                >
                    <div className="text-[11px] font-semibold text-slate-500 leading-tight flex items-center gap-1">
                        <span>{cart.length} Layanan</span>
                        <span>·</span>
                        <span className={paymentStatus === 'paid' ? 'text-emerald-700' : 'text-amber-700'}>
                            {paymentStatus === 'paid' ? 'Lunas' : 'Bayar Nanti'}
                        </span>
                        <span className="text-blue-700">· Detail ↑</span>
                    </div>
                    <div className="text-lg font-extrabold text-blue-700 tabular-nums leading-tight truncate">
                        {formatRp(grandTotal)}
                    </div>
                </button>
                <button
                    type="submit"
                    disabled={submitting}
                    className="shrink-0 px-5 py-3 rounded-xl bg-blue-700 active:bg-blue-800 text-white font-bold text-sm shadow-md transition disabled:opacity-60"
                >
                    {submitting ? 'Menyimpan...' : 'Buat Nota'}
                </button>
            </div>
        </form>
    );
}

const COMPLAINT_STATUS_LABELS = {
    open: { label: 'Baru Dilaporkan', badge: 'bg-red-50 text-red-700 border-red-200' },
    investigating: { label: 'Sedang Dicari', badge: 'bg-amber-50 text-amber-800 border-amber-200' },
    found: { label: 'Barang Ketemu', badge: 'bg-emerald-50 text-emerald-700 border-emerald-200' },
    compensated: { label: 'Ganti Rugi Selesai', badge: 'bg-blue-50 text-blue-700 border-blue-200' },
    closed: { label: 'Ditutup', badge: 'bg-slate-100 text-slate-700 border-slate-300' },
};

const COMPLAINT_TYPE_LABELS = {
    missing_item: 'Baju / Barang Hilang',
    damaged: 'Rusak / Luntur',
    wrong_item: 'Tertukar Pelanggan Lain',
    late: 'Terlambat Selesai',
    other: 'Komplain Lainnya',
};

const DEFAULT_PARFUM_OPTIONS = ['Sakura Fresh', 'Sakura Lembut', 'Akasia Strong', 'Downy Mistik', 'Tanpa Parfum'];

// Catatan "Aktual x kg, ditagih min. y kg" ditambahkan server; dibuang agar tidak dobel saat nota disimpan ulang.
const stripAutoMinNote = (note) => String(note || '').replace(/(,\s*)?Aktual [\d.]+ \w+, ditagih min\. [\d.]+ \w+$/, '');

function OrderEditForm({ order, state, service, notify, reload, onClose }) {
    const packages = (state.packages || []).filter((p) => p.is_active !== false || (order.items || []).some((it) => it.service_package_id === p.id));
    const [rows, setRows] = useState(() =>
        (order.items || []).map((it) => ({
            service_package_id: it.service_package_id,
            qty: it.qty,
            length_m: it.length_m || '',
            width_m: it.width_m || '',
            item_notes: stripAutoMinNote(it.item_notes),
        }))
    );
    const [notCounted, setNotCounted] = useState(order.total_pieces == null);
    const [pieces, setPieces] = useState(order.total_pieces || '');
    const [parfum, setParfum] = useState(order.parfum_choice || '');
    const [notes, setNotes] = useState(order.precheck_condition_notes || '');
    const [discount, setDiscount] = useState(order.discount_amount || 0);
    const [saving, setSaving] = useState(false);
    const formRef = React.useRef(null);
    useEffect(() => {
        formRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, []);

    const baseParfum = state.tenant?.parfum_options?.length ? state.tenant.parfum_options : DEFAULT_PARFUM_OPTIONS;
    const parfumOptions = parfum && !baseParfum.includes(parfum) ? [...baseParfum, parfum] : baseParfum;
    const pkgOf = (id) => packages.find((p) => p.id === Number(id));
    const setRow = (i, patch) => setRows(rows.map((r, idx) => (idx === i ? { ...r, ...patch } : r)));

    // Perkiraan saja; total final dihitung ulang server (termasuk ongkir).
    const estimate =
        rows.reduce((sum, r) => {
            const pkg = pkgOf(r.service_package_id);
            if (!pkg) return sum;
            const qty = pkg.unit_type === 'm2' && r.length_m && r.width_m ? r.length_m * r.width_m : Number(r.qty || 0);
            const billable = pkg.unit_type === 'm2' ? qty : Math.max(qty, Number(pkg.min_qty || 1));
            return sum + Math.round(billable * pkg.price);
        }, 0) +
        Number(order.delivery_fee_amount || 0) -
        Number(discount || 0);

    const handleSave = async (e) => {
        e.preventDefault();
        if (!notCounted && !(Number(pieces) >= 1)) {
            notify('Isi Jumlah Potong, atau centang "Tidak dihitung".', 'error');
            return;
        }
        setSaving(true);
        try {
            const res = await service.updateOrder(order.id, {
                pieces_not_counted: notCounted,
                total_pieces: notCounted ? null : Number(pieces),
                parfum_choice: parfum,
                precheck_condition_notes: notes,
                discount_amount: Number(discount || 0),
                items: rows.map((r) => {
                    const isM2 = pkgOf(r.service_package_id)?.unit_type === 'm2';
                    return {
                        service_package_id: Number(r.service_package_id),
                        qty: isM2 && r.length_m && r.width_m ? Number(r.length_m) * Number(r.width_m) : Number(r.qty),
                        length_m: isM2 ? Number(r.length_m) || null : null,
                        width_m: isM2 ? Number(r.width_m) || null : null,
                        item_notes: r.item_notes,
                    };
                }),
            });
            notify(res.message);
            onClose();
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        } finally {
            setSaving(false);
        }
    };

    return (
        <form ref={formRef} onSubmit={handleSave} className="bg-blue-50/70 border border-blue-300 rounded-xl p-5 space-y-4 text-sm">
            <div className="flex items-center justify-between gap-3">
                <div className="flex items-center gap-2 text-blue-900 font-semibold text-sm sm:text-base">
                    <Edit3 className="w-5 h-5 text-blue-700" />
                    Koreksi Nota {order.invoice_code} ({order.customer?.name})
                </div>
                <button type="button" onClick={onClose} className="text-sm text-blue-700 font-medium">
                    Tutup
                </button>
            </div>

            <div className="space-y-2">
                {rows.map((r, i) => {
                    const pkg = pkgOf(r.service_package_id);
                    return (
                        <div key={i} className="grid sm:grid-cols-12 gap-2 items-center bg-white border border-slate-200 rounded-lg p-2.5">
                            <select
                                value={r.service_package_id}
                                onChange={(e) => setRow(i, { service_package_id: Number(e.target.value) })}
                                className="sm:col-span-5 px-3 py-2 rounded-lg border border-slate-300 bg-white font-medium"
                            >
                                {packages.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name} ({formatRp(p.price)}/{p.unit_type})
                                    </option>
                                ))}
                            </select>
                            {pkg?.unit_type === 'm2' ? (
                                <div className="sm:col-span-3 flex items-center gap-1">
                                    <input type="number" step="0.1" min="0.1" value={r.length_m} onChange={(e) => setRow(i, { length_m: e.target.value })} placeholder="P (m)" className="w-full px-2 py-2 rounded-lg border border-slate-300" />
                                    <span>×</span>
                                    <input type="number" step="0.1" min="0.1" value={r.width_m} onChange={(e) => setRow(i, { width_m: e.target.value })} placeholder="L (m)" className="w-full px-2 py-2 rounded-lg border border-slate-300" />
                                </div>
                            ) : (
                                <div className="sm:col-span-3 flex items-center gap-1.5">
                                    <input type="number" step="0.1" min="0.1" required value={r.qty} onChange={(e) => setRow(i, { qty: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 font-semibold" />
                                    <span className="text-slate-600">{pkg?.unit_type}</span>
                                </div>
                            )}
                            <input value={r.item_notes} onChange={(e) => setRow(i, { item_notes: e.target.value })} placeholder="Catatan item" className="sm:col-span-3 px-3 py-2 rounded-lg border border-slate-300" />
                            <button
                                type="button"
                                disabled={rows.length === 1}
                                onClick={() => setRows(rows.filter((_, idx) => idx !== i))}
                                className="sm:col-span-1 justify-self-end p-2 rounded-lg text-slate-500 hover:text-red-600 disabled:opacity-30"
                                title="Hapus baris"
                            >
                                <Trash2 className="w-4 h-4" />
                            </button>
                        </div>
                    );
                })}
                <button
                    type="button"
                    onClick={() => setRows([...rows, { service_package_id: packages[0]?.id, qty: 1, length_m: '', width_m: '', item_notes: '' }])}
                    className="px-3 py-1.5 rounded-lg bg-white border border-slate-300 font-semibold flex items-center gap-1"
                >
                    <Plus className="w-4 h-4" /> Tambah Layanan
                </button>
            </div>

            <div className="grid sm:grid-cols-3 gap-3">
                <div>
                    <label className="block font-medium text-slate-600 mb-1">Jumlah Potong</label>
                    <input type="number" min="1" disabled={notCounted} value={notCounted ? '' : pieces} onChange={(e) => setPieces(e.target.value)} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white disabled:bg-slate-100" />
                    <label className="mt-1 flex items-center gap-2 text-slate-700">
                        <input type="checkbox" checked={notCounted} onChange={(e) => setNotCounted(e.target.checked)} /> Tidak dihitung
                    </label>
                </div>
                <div>
                    <label className="block font-medium text-slate-600 mb-1">Parfum</label>
                    <select value={parfum} onChange={(e) => setParfum(e.target.value)} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white">
                        {parfumOptions.map((opt) => (
                            <option key={opt} value={opt}>{opt}</option>
                        ))}
                    </select>
                </div>
                <div>
                    <label className="block font-medium text-slate-600 mb-1">Potongan Diskon (Rp)</label>
                    <input type="number" min="0" value={discount} onChange={(e) => setDiscount(e.target.value)} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                </div>
            </div>
            <input value={notes} onChange={(e) => setNotes(e.target.value)} placeholder="Catatan kondisi awal" className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white" />

            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-blue-200 pt-3">
                <div className="text-slate-700">
                    Perkiraan total baru: <strong className="text-slate-900">{formatRp(Math.max(0, estimate))}</strong>{' '}
                    <span className="text-slate-500">(sebelumnya {formatRp(order.total_amount)})</span>
                    <div className="text-xs text-amber-800">Koreksi dicatat di Log Keamanan owner. Cetak ulang nota untuk pelanggan.</div>
                </div>
                <button type="submit" disabled={saving} className="px-5 py-2.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold disabled:opacity-60">
                    {saving ? 'Menyimpan…' : 'Simpan Koreksi'}
                </button>
            </div>
        </form>
    );
}

/**
 * QRIS / rekening milik toko yang ditunjukkan kasir ke pelanggan. Uang masuk langsung ke pemilik,
 * jadi kasir tetap menandai lunas sendiri setelah dana terlihat masuk.
 */
function StorePaymentInfo({ branch, method, amount = 0, className = '' }) {
    if (method !== 'qris_toko' && method !== 'transfer') return null;

    const isQris = method === 'qris_toko';
    const ready = isQris ? Boolean(branch?.qris_url) : Boolean(branch?.bank_account_number);
    if (!ready) {
        return (
            <div className={`rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-2.5 text-xs sm:text-sm text-amber-900 ${className}`}>
                {isQris ? 'QRIS toko belum diupload.' : 'Rekening bank toko belum diisi.'} Owner bisa mengaturnya di menu <strong>Cabang, Harga &amp; Web</strong> (edit cabang).
            </div>
        );
    }

    return (
        <div className={`rounded-xl border border-blue-200 bg-blue-50/60 p-3 flex items-center gap-3 ${className}`}>
            {isQris ? (
                <img src={branch.qris_url} alt="QRIS toko" className="w-28 h-28 sm:w-32 sm:h-32 rounded-lg bg-white border border-slate-200 p-1 object-contain shrink-0" />
            ) : (
                <div className="min-w-0 rounded-lg bg-white border border-slate-200 px-3 py-2">
                    <div className="text-[11px] font-semibold text-slate-500 uppercase">{branch.bank_name || 'Rekening'}</div>
                    <div className="font-mono text-base sm:text-lg font-bold text-slate-900 tracking-wide">{branch.bank_account_number}</div>
                    {branch.bank_account_holder && <div className="text-xs text-slate-600 truncate">a.n. {branch.bank_account_holder}</div>}
                </div>
            )}
            <div className="min-w-0 text-xs sm:text-sm text-slate-700 space-y-1">
                <div className="font-bold text-slate-900">{isQris ? 'Minta pelanggan scan QRIS ini' : 'Minta pelanggan transfer ke rekening ini'}</div>
                {Number(amount) > 0 && (
                    <div>
                        Nominal: <strong className="text-blue-700">{formatRp(amount)}</strong>
                    </div>
                )}
                <div className="text-slate-500">Tandai lunas setelah dana terlihat masuk di HP/rekening toko.</div>
            </div>
        </div>
    );
}

function readyWaText(order, tenant) {
    return [
        `Halo Kak *${order.customer?.name || 'Pelanggan'}* 👋`,
        `Cucian nota *${order.invoice_code}* di *${tenant?.name || 'laundry kami'}* sudah *SELESAI* dan siap diambil${order.branch?.name ? ` di ${order.branch.name}` : ''}.`,
        `💰 Total: ${formatRp(order.total_amount)} (${order.payment_status === 'paid' ? 'LUNAS' : order.payment_status === 'b2b_billed' ? 'TAGIHAN BULANAN' : 'BELUM BAYAR'})`,
        order.tracking_url
            ? order.payment_status === 'unpaid' && (order.branch?.qris_url || order.branch?.bank_account_number)
                ? `💳 Bayar QRIS/transfer & nota digital: ${order.tracking_url}`
                : `🧾 Nota digital: ${order.tracking_url}`
            : null,
        'Terima kasih 🙏',
    ]
        .filter(Boolean)
        .join('\n');
}

export function PickupPayWindow({ state, service, isDemo, notify, reload, onOpenReceipt, initialTab }) {
    const [viewTab, setViewTab] = useState(initialTab || 'orders');
    const [query, setQuery] = useState('');
    const [statusFilter, setStatusFilter] = useState('all');
    const [voidTarget, setVoidTarget] = useState(null);
    const [editTarget, setEditTarget] = useState(null);
    const [ownerPin, setOwnerPin] = useState('');
    const [voidReason, setVoidReason] = useState('');
    const [payMethod, setPayMethod] = useState('cash');
    const [displayLimit, setDisplayLimit] = useState(30);
    const [scannerOpen, setScannerOpen] = useState(false);
    const [scannerError, setScannerError] = useState('');
    const videoRef = React.useRef(null);

    const [complaintOrder, setComplaintOrder] = useState(null);
    const [complaintForm, setComplaintForm] = useState({
        type: 'missing_item',
        missing_item_desc: '',
        missing_qty: 1,
        description: '',
    });

    const [resolveTarget, setResolveTarget] = useState(null);
    const [resolveForm, setResolveForm] = useState({
        status: 'compensated',
        compensation_amount: 25000,
        resolution_notes: '',
        record_as_expense: true,
        paid_from_drawer: false,
    });

    React.useEffect(() => {
        if (initialTab) {
            setViewTab(initialTab);
        }
    }, [initialTab]);

    React.useEffect(() => {
        setDisplayLimit(30);
    }, [query, statusFilter]);

    React.useEffect(() => {
        if (!scannerOpen) return undefined;
        let stream = null;
        let rafId = null;
        let cancelled = false;

        const startScanner = async () => {
            setScannerError('');
            if (!('BarcodeDetector' in window)) {
                setScannerError('Browser perangkat ini belum mendukung scan QR langsung. Gunakan ketik/tempel kode nota.');
                return;
            }
            if (!navigator.mediaDevices?.getUserMedia) {
                setScannerError('Kamera tidak tersedia atau butuh koneksi HTTPS.');
                return;
            }
            try {
                stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
                if (cancelled) {
                    stream.getTracks().forEach((t) => t.stop());
                    return;
                }
                if (videoRef.current) {
                    videoRef.current.srcObject = stream;
                    await videoRef.current.play();
                }
                const detector = new window.BarcodeDetector({ formats: ['qr_code', 'code_128', 'code_39'] });
                const tick = async () => {
                    if (cancelled) return;
                    if (videoRef.current && videoRef.current.readyState >= 2) {
                        try {
                            const codes = await detector.detect(videoRef.current);
                            if (codes.length > 0 && codes[0].rawValue) {
                                const raw = codes[0].rawValue.trim();
                                const tokenMatch = raw.match(/\/nota\/([^/?#]+)/i);
                                setQuery(tokenMatch ? tokenMatch[1] : raw);
                                setScannerOpen(false);
                                return;
                            }
                        } catch {
                            // Abaikan frame yang gagal terbaca
                        }
                    }
                    rafId = requestAnimationFrame(tick);
                };
                rafId = requestAnimationFrame(tick);
            } catch {
                setScannerError('Izin kamera ditolak atau kamera tidak dapat diakses.');
            }
        };

        startScanner();

        return () => {
            cancelled = true;
            if (rafId) cancelAnimationFrame(rafId);
            if (stream) stream.getTracks().forEach((t) => t.stop());
        };
    }, [scannerOpen]);

    const activeOrders = (state.orders || []).filter((o) => o.process_status !== 'voided');
    const readyCount = activeOrders.filter((o) => o.process_status === 'ready').length;
    const unpaidCount = activeOrders.filter((o) => o.payment_status === 'unpaid').length;
    const complaints = state.complaints || [];
    const openComplaints = complaints.filter((c) => ['open', 'investigating'].includes(c.status));

    const orders = activeOrders.filter((o) => {
        if (statusFilter === 'ready' && o.process_status !== 'ready') return false;
        if (statusFilter === 'unpaid' && o.payment_status !== 'unpaid') return false;
        if (!query.trim()) return true;
        const q = query.trim().toLowerCase();
        return (
            o.invoice_code?.toLowerCase().includes(q) ||
            o.public_token?.toLowerCase().includes(q) ||
            o.customer?.name?.toLowerCase().includes(q) ||
            o.customer?.phone_wa?.toLowerCase().includes(q) ||
            o.rack_location?.toLowerCase().includes(q)
        );
    });
    const visibleOrders = orders.slice(0, displayLimit);

    const handlePayPickup = async (order, markPickedUp) => {
        const methodLabel = { cash: 'Tunai', qris_toko: 'QRIS Toko', transfer: 'Transfer Bank', deposit_rp: 'Potong Saldo Deposit' }[payMethod] || payMethod;
        const name = order.customer?.name || 'pelanggan';
        const willPay = order.payment_status === 'unpaid' || (order.payment_status === 'b2b_billed' && !markPickedUp);
        const question = [
            willPay ? `Terima pembayaran ${formatRp(order.total_amount)} via ${methodLabel} untuk nota ${order.invoice_code} (${name})?` : null,
            markPickedUp
                ? order.total_pieces
                    ? `Serahkan ${order.total_pieces} potong cucian nota ${order.invoice_code} ke ${name}?`
                    : `Serahkan cucian nota ${order.invoice_code} ke ${name}? (Jumlah potong tidak dihitung saat diterima.)`
                : null,
        ]
            .filter(Boolean)
            .join('\n');
        if (!window.confirm(question)) return;
        try {
            const res = await service.payOrder(order.id, {
                payment_method: payMethod,
                mark_picked_up: markPickedUp,
            });
            notify(res.message);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleVoid = async (e) => {
        e.preventDefault();
        try {
            const res = await service.voidOrder(voidTarget.id, {
                owner_pin: ownerPin,
                reason: voidReason,
            });
            notify(res.message);
            setVoidTarget(null);
            setOwnerPin('');
            setVoidReason('');
            await reload();
        } catch (err) {
            notify(err.message, 'error');
            await reload();
        }
    };

    const handleOpenComplaint = async (e) => {
        e.preventDefault();
        try {
            const res = await service.storeComplaint(complaintOrder.id, complaintForm);
            notify(res.message);
            setComplaintOrder(null);
            setComplaintForm({ type: 'missing_item', missing_item_desc: '', missing_qty: 1, description: '' });
            setViewTab('complaints');
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleQuickComplaintStatus = async (comp, status, notes = '') => {
        try {
            const res = await service.resolveComplaint(comp.id, {
                status,
                resolution_notes: notes,
                compensation_amount: 0,
                record_as_expense: false,
            });
            notify(res.message);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleSubmitResolve = async (e) => {
        e.preventDefault();
        try {
            const res = await service.resolveComplaint(resolveTarget.id, resolveForm);
            notify(res.message);
            setResolveTarget(null);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    return (
        <div className="space-y-5 text-sm sm:text-base">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3.5">
                <div className="flex w-full sm:w-auto overflow-x-auto no-scrollbar rounded-xl bg-slate-100 p-1.5 border border-slate-200 text-xs sm:text-sm">
                    <button
                        type="button"
                        onClick={() => setViewTab('orders')}
                        className={`flex-1 sm:flex-initial whitespace-nowrap px-3 sm:px-4 py-2 rounded-lg font-medium transition ${
                            viewTab === 'orders' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'
                        }`}
                    >
                        Nota & Ambil ({activeOrders.length})
                    </button>
                    <button
                        type="button"
                        onClick={() => setViewTab('complaints')}
                        className={`flex-1 sm:flex-initial whitespace-nowrap px-3 sm:px-4 py-2 rounded-lg font-medium transition flex items-center justify-center gap-2 ${
                            viewTab === 'complaints' ? 'bg-white text-rose-700 shadow-2xs font-semibold' : 'text-slate-600'
                        }`}
                    >
                        <span>Komplain & Hilang</span>
                        <span className={`px-2 py-0.5 rounded-full text-xs font-bold ${openComplaints.length > 0 ? 'bg-rose-600 text-white' : 'bg-slate-200 text-slate-700'}`}>
                            {openComplaints.length}
                        </span>
                    </button>
                </div>
            </div>

            {viewTab === 'orders' ? (
                <>
                    <div className="grid grid-cols-3 gap-2 sm:gap-3">
                        <button
                            type="button"
                            onClick={() => setStatusFilter('all')}
                            className={`p-2.5 sm:p-4 rounded-xl border text-left transition min-w-0 ${
                                statusFilter === 'all' ? 'bg-blue-50 border-blue-400' : 'bg-slate-50 border-slate-200 hover:bg-slate-100'
                            }`}
                        >
                            <div className="text-[11px] sm:text-xs text-slate-500 font-medium truncate">Nota Aktif</div>
                            <div className="text-base sm:text-xl lg:text-2xl font-bold text-slate-900 mt-0.5 sm:mt-1 tabular-nums">{activeOrders.length}</div>
                        </button>
                        <button
                            type="button"
                            onClick={() => setStatusFilter('ready')}
                            className={`p-2.5 sm:p-4 rounded-xl border text-left transition min-w-0 ${
                                statusFilter === 'ready' ? 'bg-blue-50 border-blue-400' : 'bg-slate-50 border-slate-200 hover:bg-slate-100'
                            }`}
                        >
                            <div className="text-[11px] sm:text-xs text-slate-500 font-medium truncate">Siap Diambil</div>
                            <div className="text-base sm:text-xl lg:text-2xl font-bold text-blue-700 mt-0.5 sm:mt-1 tabular-nums">{readyCount}</div>
                        </button>
                        <button
                            type="button"
                            onClick={() => setStatusFilter('unpaid')}
                            className={`p-2.5 sm:p-4 rounded-xl border text-left transition min-w-0 ${
                                statusFilter === 'unpaid' ? 'bg-amber-50 border-amber-400' : 'bg-slate-50 border-slate-200 hover:bg-slate-100'
                            }`}
                        >
                            <div className="text-[11px] sm:text-xs text-slate-500 font-medium truncate">Belum Lunas</div>
                            <div className="text-base sm:text-xl lg:text-2xl font-bold text-amber-700 mt-0.5 sm:mt-1 tabular-nums">{unpaidCount}</div>
                        </button>
                    </div>

                    <div className="flex flex-wrap gap-2 sm:gap-3 items-center justify-between max-sm:sticky max-sm:-top-3.5 max-sm:z-20 max-sm:-mx-3.5 max-sm:px-3.5 max-sm:py-2.5 max-sm:bg-white/95 max-sm:backdrop-blur-md max-sm:border-b max-sm:border-slate-200">
                        <div className="relative flex-1 min-w-[180px]">
                            <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-3.5" />
                            <input
                                placeholder="Cari nama, nota, atau rak..."
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                className="w-full pl-10 pr-9 py-2.5 sm:py-3 rounded-xl border border-slate-300 outline-none focus:border-blue-600 text-sm sm:text-base"
                            />
                            {query && (
                                <button
                                    type="button"
                                    onClick={() => setQuery('')}
                                    aria-label="Hapus pencarian"
                                    className="absolute right-2.5 top-2.5 p-1 rounded-full text-slate-400 hover:text-slate-700"
                                >
                                    <X className="w-4 h-4" />
                                </button>
                            )}
                        </div>
                        <button
                            type="button"
                            onClick={() => setScannerOpen(true)}
                            className="px-3.5 py-2.5 sm:py-3 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 font-semibold text-sm flex items-center gap-1.5 shrink-0"
                        >
                            <QrCode className="w-4 h-4 text-blue-700" />
                            <span>Scan QR</span>
                        </button>
                        <select
                            value={payMethod}
                            onChange={(e) => setPayMethod(e.target.value)}
                            className="max-sm:w-full px-4 py-2.5 sm:py-3 rounded-xl border border-slate-300 bg-white font-semibold text-sm sm:text-base"
                        >
                            <option value="cash">Bayar: Tunai</option>
                            <option value="qris_toko">Bayar: QRIS Toko</option>
                            <option value="transfer">Bayar: Transfer</option>
                            <option value="deposit_rp">Bayar: Saldo Member</option>
                        </select>
                    </div>
                    <StorePaymentInfo branch={(state.branches || []).find((b) => Number(b.id) === Number(state.active_branch_id))} method={payMethod} />

                    {scannerOpen && (
                        <div className="fixed inset-0 z-[90] bg-slate-950/80 flex items-center justify-center p-4">
                            <div className="bg-white rounded-2xl max-w-sm w-full p-4 space-y-3 shadow-2xl">
                                <div className="flex items-center justify-between">
                                    <div className="font-bold text-slate-900 flex items-center gap-2">
                                        <QrCode className="w-5 h-5 text-blue-700" /> Scan QR Nota
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => setScannerOpen(false)}
                                        className="w-8 h-8 rounded-full bg-slate-100 flex items-center justify-center text-slate-600"
                                    >
                                        <X className="w-4 h-4" />
                                    </button>
                                </div>
                                {scannerError ? (
                                    <div className="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900">{scannerError}</div>
                                ) : (
                                    <div className="relative rounded-xl overflow-hidden bg-slate-900 aspect-square">
                                        <video ref={videoRef} playsInline muted className="w-full h-full object-cover" />
                                        <div className="absolute inset-8 border-2 border-white/70 rounded-xl pointer-events-none" />
                                    </div>
                                )}
                                <p className="text-xs text-slate-500 text-center">Arahkan kamera ke QR code pada struk pelanggan.</p>
                            </div>
                        </div>
                    )}

                    {voidTarget && (
                        <form onSubmit={handleVoid} className="bg-red-50/70 border border-red-200 rounded-xl p-4 space-y-3">
                            <div className="flex items-center justify-between">
                                <div className="flex items-center gap-2 text-red-800 font-semibold text-sm">
                                    <ShieldAlert className="w-4 h-4" />
                                    Otorisasi PIN Pemilik untuk membatalkan {voidTarget.invoice_code}
                                </div>
                                <button type="button" onClick={() => setVoidTarget(null)} className="text-sm text-red-600 font-medium">
                                    Tutup
                                </button>
                            </div>
                            <div className="grid sm:grid-cols-3 gap-3 text-sm">
                                <input
                                    type="password"
                                    required
                                    placeholder="PIN Pemilik (1234)"
                                    value={ownerPin}
                                    onChange={(e) => setOwnerPin(e.target.value)}
                                    className="px-3.5 py-2.5 rounded-lg border border-red-300 bg-white"
                                />
                                <input
                                    required
                                    placeholder="Alasan pembatalan..."
                                    value={voidReason}
                                    onChange={(e) => setVoidReason(e.target.value)}
                                    className="sm:col-span-2 px-3.5 py-2.5 rounded-lg border border-red-300 bg-white"
                                />
                            </div>
                            <button type="submit" className="px-4 py-2.5 rounded-lg bg-red-600 text-white font-semibold text-sm">
                                Konfirmasi Batalkan
                            </button>
                        </form>
                    )}

                    {editTarget && (
                        <OrderEditForm
                            key={editTarget.id}
                            order={editTarget}
                            state={state}
                            service={service}
                            notify={notify}
                            reload={reload}
                            onClose={() => setEditTarget(null)}
                        />
                    )}

                    {complaintOrder && (
                        <form onSubmit={handleOpenComplaint} className="bg-rose-50/80 border border-rose-300 rounded-xl p-5 space-y-3.5">
                            <div className="flex items-center justify-between">
                                <div className="flex items-center gap-2 text-rose-900 font-semibold text-sm sm:text-base">
                                    <MessageSquareWarning className="w-5 h-5 text-rose-600" />
                                    Laporkan Komplain atau Baju Hilang, {complaintOrder.invoice_code} ({complaintOrder.customer?.name})
                                </div>
                                <button type="button" onClick={() => setComplaintOrder(null)} className="text-sm text-rose-700 font-medium">
                                    Tutup
                                </button>
                            </div>
                            <div className="grid sm:grid-cols-3 gap-3 text-sm">
                                <select
                                    value={complaintForm.type}
                                    onChange={(e) => setComplaintForm({ ...complaintForm, type: e.target.value })}
                                    className="px-3.5 py-2.5 rounded-lg border border-rose-300 bg-white font-medium"
                                >
                                    <option value="missing_item">Baju / Barang Hilang</option>
                                    <option value="damaged">Barang Rusak / Luntur</option>
                                    <option value="wrong_item">Tertukar Pelanggan Lain</option>
                                    <option value="late">Terlambat Selesai</option>
                                    <option value="other">Komplain Lainnya</option>
                                </select>
                                <input
                                    placeholder="Item hilang/rusak (mis: 1 kemeja biru)"
                                    value={complaintForm.missing_item_desc}
                                    onChange={(e) => setComplaintForm({ ...complaintForm, missing_item_desc: e.target.value })}
                                    className="px-3.5 py-2.5 rounded-lg border border-rose-300 bg-white"
                                />
                                <input
                                    type="number"
                                    min="1"
                                    max="100"
                                    placeholder="Qty item"
                                    value={complaintForm.missing_qty}
                                    onChange={(e) => setComplaintForm({ ...complaintForm, missing_qty: Number(e.target.value) })}
                                    className="px-3.5 py-2.5 rounded-lg border border-rose-300 bg-white"
                                />
                            </div>
                            <textarea
                                required
                                rows="2"
                                placeholder="Kronologi / detail komplain pelanggan..."
                                value={complaintForm.description}
                                onChange={(e) => setComplaintForm({ ...complaintForm, description: e.target.value })}
                                className="w-full px-3.5 py-2.5 rounded-lg border border-rose-300 bg-white text-sm"
                            />
                            <button type="submit" className="px-5 py-2.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-semibold text-sm">
                                Simpan Laporan Komplain
                            </button>
                        </form>
                    )}

                    <div className="space-y-3">
                        {visibleOrders.map((o) => {
                            const dueInfo = getDueInfo(o);
                            const openOrderComp = (o.complaints || []).find((c) => ['open', 'investigating'].includes(c.status));
                            return (
                                <div key={o.id} className="bg-slate-50/80 max-sm:bg-white border border-slate-200 rounded-xl p-3.5 sm:p-4 lg:p-5 flex flex-wrap items-center justify-between gap-3 max-sm:shadow-2xs">
                                    <div className="space-y-1.5 min-w-0 max-sm:w-full">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0 flex flex-wrap items-center gap-1.5 sm:gap-2">
                                                <span className="font-bold sm:font-semibold text-slate-900 text-base lg:text-lg truncate">{o.customer?.name}</span>
                                                <span className="text-xs sm:text-sm font-mono text-slate-500">({o.invoice_code})</span>
                                            </div>
                                            <span className="sm:hidden shrink-0 font-extrabold text-slate-900 text-sm tabular-nums">
                                                {formatRp(o.total_amount)}
                                            </span>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-1.5 sm:gap-2">
                                            {o.rack_location && (
                                                <span className="px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 border border-blue-200 font-semibold text-xs sm:text-sm">
                                                    {o.rack_location}
                                                </span>
                                            )}
                                            {dueInfo && (
                                                <span
                                                    className={`px-2 py-0.5 rounded-md font-semibold text-xs border ${
                                                        dueInfo.state === 'overdue'
                                                            ? 'bg-red-50 text-red-700 border-red-300'
                                                            : dueInfo.state === 'soon'
                                                              ? 'bg-amber-50 text-amber-800 border-amber-300'
                                                              : 'bg-slate-100 text-slate-600 border-slate-200'
                                                    }`}
                                                >
                                                    {dueInfo.badgeText}
                                                </span>
                                            )}
                                            {openOrderComp && (
                                                <span className="px-2 py-0.5 rounded-md bg-rose-50 text-rose-700 border border-rose-300 font-semibold text-xs">
                                                    Komplain: {openOrderComp.missing_item_desc || COMPLAINT_TYPE_LABELS[openOrderComp.type]}
                                                </span>
                                            )}
                                        </div>
                                        <div className="text-xs sm:text-sm text-slate-600 flex flex-wrap items-center gap-1.5">
                                            <span>{formatPieces(o, 'Potong')}</span>
                                            <span className="max-sm:hidden">· <strong className="text-slate-900">{formatRp(o.total_amount)}</strong></span>
                                            <span>·</span>
                                            <span className={`px-2 py-0.5 rounded-md text-[11px] sm:text-xs font-semibold ${
                                                o.payment_status === 'paid'
                                                    ? 'bg-emerald-50 text-emerald-700'
                                                    : 'bg-amber-50 text-amber-800'
                                            }`}>
                                                {o.payment_status === 'paid' ? 'Lunas' : o.payment_status === 'b2b_billed' ? 'Tagihan B2B' : 'Belum Bayar'}
                                            </span>
                                        </div>
                                        {(o.precheck_condition_notes || (o.items || []).some((it) => it.item_notes)) && (
                                            <div className="text-xs text-amber-900 bg-amber-50/80 border border-amber-200/80 rounded-lg px-2.5 py-1 inline-block">
                                                Catatan: {o.precheck_condition_notes}
                                                {(o.items || [])
                                                    .filter((it) => it.item_notes)
                                                    .map((it) => `, ${it.package_name}: ${it.item_notes}`)
                                                    .join('')}
                                            </div>
                                        )}
                                        {(o.photos || []).map((p, i) => (
                                            <a
                                                key={i}
                                                href={p.url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="inline-flex items-center gap-1 text-xs font-semibold text-blue-700 hover:underline"
                                            >
                                                <Camera className="w-3.5 h-3.5" /> Foto saat diterima
                                            </a>
                                        ))}
                                    </div>

                                    <div className="flex flex-wrap items-center gap-1.5 sm:gap-2 text-xs sm:text-sm max-sm:w-full max-sm:pt-2 max-sm:border-t max-sm:border-slate-100">
                                        <button
                                            onClick={() => onOpenReceipt(o)}
                                            className="px-3 sm:px-4 py-2 sm:py-2.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 font-semibold flex items-center gap-1.5"
                                        >
                                            <Printer className="w-4 h-4" /> Nota
                                        </button>
                                        {o.payment_status !== 'paid' && o.process_status !== 'completed' && (
                                            <button
                                                onClick={() => setEditTarget(o)}
                                                className="px-3 sm:px-3.5 py-2 sm:py-2.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 font-semibold flex items-center gap-1.5"
                                            >
                                                <Edit3 className="w-4 h-4" /> Edit
                                            </button>
                                        )}
                                        {o.process_status === 'ready' && o.customer?.phone_wa && (
                                            <a
                                                href={isDemo ? undefined : buildWaUrl(o.customer.phone_wa, readyWaText(o, state.tenant))}
                                                onClick={isDemo ? () => notify('Mode Demo: pesan WA tidak dikirim ke nomor asli.') : undefined}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="cursor-pointer px-3 sm:px-3.5 py-2 sm:py-2.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-300 font-semibold flex items-center gap-1.5"
                                            >
                                                <MessageCircle className="w-4 h-4" /> <span className="sm:hidden">WA</span><span className="hidden sm:inline">Kabari Siap Ambil</span>
                                            </a>
                                        )}
                                        <button
                                            onClick={() => {
                                                setComplaintOrder(o);
                                                setComplaintForm({ type: 'missing_item', missing_item_desc: '', missing_qty: 1, description: '' });
                                            }}
                                            className="px-3 sm:px-3.5 py-2 sm:py-2.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-semibold flex items-center gap-1.5"
                                        >
                                            <MessageSquareWarning className="w-4 h-4" /> <span className="sm:hidden">Komplain</span><span className="hidden sm:inline">Komplain / Hilang</span>
                                        </button>
                                        {o.payment_status === 'unpaid' && o.process_status !== 'ready' && (
                                            <button
                                                onClick={() => handlePayPickup(o, false)}
                                                className="max-sm:w-full px-4 py-2.5 rounded-xl bg-white border border-blue-300 text-blue-700 hover:bg-blue-50 font-semibold text-center"
                                            >
                                                Lunasi Dulu
                                            </button>
                                        )}
                                        {o.process_status === 'ready' ? (
                                            <button
                                                onClick={() => handlePayPickup(o, true)}
                                                className="max-sm:w-full px-4 py-2.5 rounded-xl bg-blue-700 hover:bg-blue-800 text-white font-semibold text-center"
                                            >
                                                {o.payment_status === 'unpaid' ? 'Bayar & Serahkan' : 'Serahkan'}
                                            </button>
                                        ) : (
                                            o.process_status !== 'completed' && (
                                                <span className="px-3 py-2 rounded-xl bg-slate-100 text-slate-500 font-medium">Belum siap diambil</span>
                                            )
                                        )}
                                        <button
                                            onClick={() => setVoidTarget(o)}
                                            className="px-3 py-2.5 rounded-xl text-slate-500 hover:text-red-600 font-semibold"
                                        >
                                            Batal
                                        </button>
                                    </div>
                                </div>
                            );
                        })}
                        {orders.length > displayLimit && (
                            <button
                                type="button"
                                onClick={() => setDisplayLimit((n) => n + 30)}
                                className="w-full py-3 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 font-semibold text-sm text-blue-700 transition"
                            >
                                Tampilkan 30 Nota Lagi ({orders.length - displayLimit} tersisa)
                            </button>
                        )}
                    </div>
                </>
            ) : (
                <div className="space-y-4">
                    {resolveTarget && (
                        <form onSubmit={handleSubmitResolve} className="bg-blue-50/70 border border-blue-200 rounded-xl p-5 space-y-3.5">
                            <div className="flex items-center justify-between">
                                <span className="font-semibold text-slate-900">
                                    Selesaikan Komplain, {resolveTarget.order?.invoice_code} ({resolveTarget.missing_item_desc || COMPLAINT_TYPE_LABELS[resolveTarget.type]})
                                </span>
                                <button type="button" onClick={() => setResolveTarget(null)} className="text-sm text-slate-600">
                                    Tutup
                                </button>
                            </div>
                            <div className="grid sm:grid-cols-2 gap-3 text-sm">
                                <div>
                                    <label className="block text-xs font-medium text-slate-600 mb-1">Status Akhir</label>
                                    <select
                                        value={resolveForm.status}
                                        onChange={(e) => setResolveForm({ ...resolveForm, status: e.target.value })}
                                        className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white font-medium"
                                    >
                                        <option value="compensated">Selesai dengan Ganti Rugi</option>
                                        <option value="found">Barang Ketemu</option>
                                        <option value="closed">Tutup Tanpa Ganti Rugi</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="block text-xs font-medium text-slate-600 mb-1">Nominal Ganti Rugi (Rp)</label>
                                    <input
                                        type="number"
                                        min="0"
                                        value={resolveForm.compensation_amount}
                                        onChange={(e) => setResolveForm({ ...resolveForm, compensation_amount: Number(e.target.value) })}
                                        className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white font-semibold"
                                    />
                                </div>
                            </div>
                            <input
                                placeholder="Catatan penyelesaian (mis: ganti rugi transfer / barang sudah dikirim ulang)"
                                value={resolveForm.resolution_notes}
                                onChange={(e) => setResolveForm({ ...resolveForm, resolution_notes: e.target.value })}
                                className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white text-sm"
                            />
                            <div className="flex flex-wrap gap-4 text-xs sm:text-sm text-slate-700">
                                <label className="flex items-center gap-2 font-medium">
                                    <input
                                        type="checkbox"
                                        checked={resolveForm.record_as_expense}
                                        onChange={(e) => setResolveForm({ ...resolveForm, record_as_expense: e.target.checked })}
                                    />
                                    Catat otomatis ke Biaya Operasional (Ganti Rugi)
                                </label>
                                {resolveForm.record_as_expense && (
                                    <label className="flex items-center gap-2 font-medium">
                                        <input
                                            type="checkbox"
                                            checked={resolveForm.paid_from_drawer}
                                            onChange={(e) => setResolveForm({ ...resolveForm, paid_from_drawer: e.target.checked })}
                                        />
                                        Uang diambil dari Laci Kasir
                                    </label>
                                )}
                            </div>
                            <button type="submit" className="px-5 py-2.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold text-sm">
                                Simpan Penyelesaian
                            </button>
                        </form>
                    )}

                    {complaints.length === 0 ? (
                        <div className="bg-slate-50 border border-slate-200 rounded-xl p-10 text-center text-slate-500">
                            Belum ada laporan komplain atau baju hilang pada cabang ini.
                        </div>
                    ) : (
                        <div className="space-y-3">
                            {complaints.map((c) => {
                                const stMeta = COMPLAINT_STATUS_LABELS[c.status] || COMPLAINT_STATUS_LABELS.open;
                                const isActiveComp = ['open', 'investigating'].includes(c.status);
                                return (
                                    <div key={c.id} className={`border rounded-xl p-4 lg:p-5 space-y-3 ${isActiveComp ? 'bg-rose-50/40 border-rose-200' : 'bg-slate-50 border-slate-200'}`}>
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div className="space-y-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className={`px-2.5 py-0.5 rounded-md text-xs font-semibold border ${stMeta.badge}`}>
                                                        {stMeta.label}
                                                    </span>
                                                    <span className="font-bold text-slate-900 text-base">
                                                        {c.order?.invoice_code}, {c.order?.customer?.name || 'Pelanggan'}
                                                    </span>
                                                    <span className="text-xs px-2 py-0.5 rounded bg-white border border-slate-200 font-medium text-slate-600">
                                                        {COMPLAINT_TYPE_LABELS[c.type] || c.type}
                                                    </span>
                                                </div>
                                                {c.missing_item_desc && (
                                                    <div className="text-sm font-semibold text-rose-800">
                                                        Item: {c.missing_item_desc} ({c.missing_qty} pcs)
                                                    </div>
                                                )}
                                                <div className="text-sm text-slate-700">{c.description}</div>
                                                <div className="text-xs text-slate-500">
                                                    Dilaporkan oleh {c.reported_by_name}
                                                    {c.compensation_amount > 0 ? `Ganti Rugi: ${formatRp(c.compensation_amount)}` : ''}
                                                    {c.resolution_notes ? `Penyelesaian: ${c.resolution_notes}` : ''}
                                                </div>
                                            </div>

                                            {isActiveComp && (
                                                <div className="flex flex-wrap gap-2 text-xs sm:text-sm">
                                                    {c.status === 'open' && (
                                                        <button
                                                            onClick={() => handleQuickComplaintStatus(c, 'investigating', 'Sedang ditelusuri tim rak & produksi')}
                                                            className="px-3.5 py-2 rounded-xl bg-amber-100 hover:bg-amber-200 text-amber-900 font-semibold"
                                                        >
                                                            Tandai Sedang Dicari
                                                        </button>
                                                    )}
                                                    <button
                                                        onClick={() => handleQuickComplaintStatus(c, 'found', 'Item berhasil ditemukan dan disiapkan')}
                                                        className="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-semibold"
                                                    >
                                                        Barang Ketemu!
                                                    </button>
                                                    <button
                                                        onClick={() => {
                                                            setResolveTarget(c);
                                                            setResolveForm({
                                                                status: 'compensated',
                                                                compensation_amount: 25000,
                                                                resolution_notes: '',
                                                                record_as_expense: true,
                                                                paid_from_drawer: false,
                                                            });
                                                        }}
                                                        className="px-3.5 py-2 rounded-xl bg-blue-700 hover:bg-blue-800 text-white font-semibold"
                                                    >
                                                        Selesaikan / Ganti Rugi
                                                    </button>
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}

const BOARD_COLUMNS = [
    {
        id: 'wash',
        title: 'Dicuci',
        statuses: ['queued', 'washing', 'drying'],
        backStatus: 'washing',
        nextStatus: 'ironing',
        dot: 'bg-blue-500',
    },
    {
        id: 'iron',
        title: 'Disetrika',
        statuses: ['ironing'],
        backStatus: 'ironing',
        nextStatus: 'packing',
        dot: 'bg-amber-500',
    },
    {
        id: 'pack',
        title: 'Masuk Rak',
        statuses: ['packing'],
        backStatus: 'packing',
        nextStatus: 'ready',
        needRack: true,
        dot: 'bg-slate-500',
    },
    {
        id: 'ready',
        title: 'Siap Ambil',
        statuses: ['ready'],
        backStatus: 'ready',
        nextStatus: 'completed',
        dot: 'bg-emerald-500',
    },
];

function getColumnIndex(status) {
    return BOARD_COLUMNS.findIndex((column) => column.statuses.includes(status));
}

export function ProcessBoardWindow({ state, service, notify, reload, initialTab }) {
    const [onlyOverdue, setOnlyOverdue] = useState(initialTab === 'overdue');
    const [searchQuery, setSearchQuery] = useState('');
    const [mobileStage, setMobileStage] = useState('wash');
    const [bulkMode, setBulkMode] = useState(false);
    const [selectedIds, setSelectedIds] = useState([]);
    const [bulkRack, setBulkRack] = useState('Rak A-01');
    const [bulkSubmitting, setBulkSubmitting] = useState(false);
    const [columnLimits, setColumnLimits] = useState({});
    const [rackInputs, setRackInputs] = useState({});
    const [draggingId, setDraggingId] = useState(null);
    const [dragOverColumn, setDragOverColumn] = useState(null);

    React.useEffect(() => {
        if (initialTab === 'overdue') {
            setOnlyOverdue(true);
        }
    }, [initialTab]);

    const updateStage = async (order, nextStatus, rackLocation) => {
        try {
            const res = await service.advanceOrderStage(order.id, {
                next_status: nextStatus,
                rack_location: rackLocation,
            });
            notify(res.message);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const sortedOrders = (orders) =>
        [...orders].sort((a, b) => {
            const rank = { overdue: 0, soon: 1, ok: 2 };
            const dueA = getDueInfo(a);
            const dueB = getDueInfo(b);
            const rankA = dueA ? rank[dueA.state] : 3;
            const rankB = dueB ? rank[dueB.state] : 3;
            if (rankA !== rankB) return rankA - rankB;
            return (dueA?.diffMs ?? 9e12) - (dueB?.diffMs ?? 9e12);
        });

    const activeOrders = (state.orders || []).filter((o) => getColumnIndex(o.process_status) >= 0);
    const overdueCount = activeOrders.filter((o) => getDueInfo(o)?.state === 'overdue').length;
    const q = searchQuery.trim().toLowerCase();
    const visibleOrders = activeOrders.filter((o) => {
        if (onlyOverdue && getDueInfo(o)?.state !== 'overdue') return false;
        if (!q) return true;
        return (
            o.invoice_code?.toLowerCase().includes(q) ||
            o.customer?.name?.toLowerCase().includes(q) ||
            o.customer?.phone_wa?.toLowerCase().includes(q) ||
            o.rack_location?.toLowerCase().includes(q)
        );
    });

    const handleAdvance = (order) => {
        const index = getColumnIndex(order.process_status);
        if (index < 0) return;
        const column = BOARD_COLUMNS[index];
        const nextStatus = column.nextStatus;
        const rack = column.needRack ? rackInputs[order.id] || 'Rak A-01' : order.rack_location || '';
        updateStage(order, nextStatus, rack);
    };

    const handleStepBack = (order) => {
        const index = getColumnIndex(order.process_status);
        if (index <= 0) return;
        const prevCol = BOARD_COLUMNS[index - 1];
        if (!window.confirm(`Kembalikan ${order.invoice_code} ke tahap ${prevCol.title}?`)) return;
        updateStage(order, prevCol.backStatus, order.rack_location || '');
    };

    const toggleSelectOrder = (id) => {
        setSelectedIds((prev) => (prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]));
    };

    const handleBulkAdvance = async () => {
        if (selectedIds.length === 0 || bulkSubmitting) return;
        setBulkSubmitting(true);
        let ok = 0;
        let fail = 0;
        for (const id of selectedIds) {
            const order = activeOrders.find((o) => Number(o.id) === Number(id));
            if (!order) continue;
            const index = getColumnIndex(order.process_status);
            if (index < 0) continue;
            const column = BOARD_COLUMNS[index];
            const rack = column.needRack ? rackInputs[order.id] || bulkRack : order.rack_location || '';
            try {
                await service.advanceOrderStage(order.id, {
                    next_status: column.nextStatus,
                    rack_location: rack,
                });
                ok += 1;
            } catch {
                fail += 1;
            }
        }
        setBulkSubmitting(false);
        setSelectedIds([]);
        setBulkMode(false);
        await reload();
        if (fail > 0) {
            notify(`${ok} nota dipindahkan, ${fail} gagal (pastikan sudah lunas untuk serah terima).`, 'error');
        } else {
            notify(`${ok} nota berhasil dipindahkan ke tahap berikutnya.`);
        }
    };

    const handleDrop = (event, column, columnIndex) => {
        event.preventDefault();
        setDragOverColumn(null);
        const orderId = Number(event.dataTransfer.getData('text/plain') || draggingId);
        const order = activeOrders.find((o) => Number(o.id) === orderId);
        setDraggingId(null);
        if (!order) return;

        const currentIndex = getColumnIndex(order.process_status);
        if (currentIndex < 0 || currentIndex === columnIndex) return;

        const isBackward = columnIndex < currentIndex;
        if (isBackward && !window.confirm(`Pindahkan ${order.invoice_code} kembali ke ${column.title}?`)) {
            return;
        }

        const rack = column.needRack ? rackInputs[order.id] || 'Rak A-01' : order.rack_location || '';
        updateStage(order, column.backStatus, rack);
    };

    const selectedNeedsRack = selectedIds.some((id) => {
        const ord = activeOrders.find((o) => Number(o.id) === Number(id));
        return ord && getColumnIndex(ord.process_status) === 2;
    });

    return (
        <div className="space-y-4 sm:space-y-5 text-sm sm:text-base">
            <div className="flex flex-wrap items-center justify-between gap-2.5">
                <div className="relative flex-1 min-w-[200px]">
                    <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-3" />
                    <input
                        type="text"
                        placeholder="Cari nota, nama pelanggan, atau rak..."
                        value={searchQuery}
                        onChange={(e) => setSearchQuery(e.target.value)}
                        className="w-full pl-10 pr-9 py-2.5 rounded-xl border border-slate-300 bg-white outline-none focus:border-blue-600 text-sm"
                    />
                    {searchQuery && (
                        <button
                            type="button"
                            onClick={() => setSearchQuery('')}
                            aria-label="Hapus pencarian"
                            className="absolute right-2.5 top-2 p-1 rounded-full text-slate-400 hover:text-slate-700"
                        >
                            <X className="w-4 h-4" />
                        </button>
                    )}
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        onClick={() => setOnlyOverdue(false)}
                        className={`rounded-xl px-3.5 py-2 text-xs font-semibold border transition ${
                            !onlyOverdue
                                ? 'bg-blue-700 text-white border-blue-700'
                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                        }`}
                    >
                        Semua ({activeOrders.length})
                    </button>
                    <button
                        type="button"
                        onClick={() => setOnlyOverdue(true)}
                        className={`rounded-xl px-3.5 py-2 text-xs font-semibold border transition ${
                            onlyOverdue
                                ? 'bg-red-600 text-white border-red-600'
                                : 'bg-white text-red-700 border-red-200 hover:bg-red-50'
                        }`}
                    >
                        Terlambat ({overdueCount})
                    </button>
                    <button
                        type="button"
                        onClick={() => {
                            setBulkMode((v) => !v);
                            setSelectedIds([]);
                        }}
                        className={`rounded-xl px-3.5 py-2 text-xs font-semibold border flex items-center gap-1.5 transition ${
                            bulkMode
                                ? 'bg-slate-900 text-white border-slate-900'
                                : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'
                        }`}
                    >
                        <CheckSquare className="w-3.5 h-3.5" />
                        {bulkMode ? 'Batal Pilih' : 'Pilih Banyak'}
                    </button>
                </div>
            </div>

            {bulkMode && (
                <div className="bg-blue-50 border border-blue-200 rounded-xl px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2.5">
                    <div className="flex items-center gap-2.5">
                        <span className="text-xs sm:text-sm font-semibold text-blue-900">
                            {selectedIds.length === 0 ? 'Ketuk kartu untuk memilih nota' : `${selectedIds.length} nota dipilih`}
                        </span>
                        <button
                            type="button"
                            onClick={() => {
                                const activeCol = BOARD_COLUMNS.find((c) => c.id === mobileStage) || BOARD_COLUMNS[0];
                                const stageIds = visibleOrders
                                    .filter((o) => activeCol.statuses.includes(o.process_status))
                                    .slice(0, columnLimits[activeCol.id] || 30)
                                    .map((o) => o.id);
                                setSelectedIds(stageIds);
                            }}
                            className="md:hidden px-2.5 py-1 rounded-lg bg-white border border-blue-300 text-blue-700 text-[11px] font-bold"
                        >
                            Pilih Semua
                        </button>
                    </div>
                    {selectedIds.length > 0 && (
                        <div className="flex flex-wrap items-center gap-2">
                            {selectedNeedsRack && (
                                <select
                                    value={bulkRack}
                                    onChange={(e) => setBulkRack(e.target.value)}
                                    className="rounded-lg border border-blue-300 bg-white px-2.5 py-1.5 text-xs font-semibold"
                                >
                                    <option>Rak A-01</option>
                                    <option>Rak A-02</option>
                                    <option>Rak A-03</option>
                                    <option>Rak B-01</option>
                                    <option>Rak B-02</option>
                                    <option>Rak Sepatu</option>
                                </select>
                            )}
                            <button
                                type="button"
                                disabled={bulkSubmitting}
                                onClick={handleBulkAdvance}
                                className="px-3.5 py-1.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white text-xs font-bold flex items-center gap-1.5 disabled:opacity-60"
                            >
                                {bulkSubmitting ? 'Memproses...' : 'Lanjutkan Semua'}
                                <ArrowRight className="w-3.5 h-3.5" />
                            </button>
                        </div>
                    )}
                </div>
            )}

            {/* TAB TAHAP KHUSUS HP (sticky di atas agar mudah pindah tahap kapan saja) */}
            <div className="md:hidden sticky -top-3.5 z-20 -mx-3.5 px-3.5 py-2 bg-white/95 backdrop-blur-md border-b border-slate-200">
                <div className="grid grid-cols-4 gap-1.5 bg-slate-100 p-1 rounded-xl border border-slate-200">
                    {BOARD_COLUMNS.map((col) => {
                        const count = visibleOrders.filter((o) => col.statuses.includes(o.process_status)).length;
                        const active = mobileStage === col.id;
                        return (
                            <button
                                key={col.id}
                                type="button"
                                onClick={() => setMobileStage(col.id)}
                                className={`py-2 px-1 rounded-lg text-center transition flex flex-col items-center gap-0.5 ${
                                    active ? 'bg-white text-blue-700 shadow-xs font-bold' : 'text-slate-600 font-medium'
                                }`}
                            >
                                <span className="text-[11px] leading-tight truncate max-w-full">{col.title}</span>
                                <span
                                    className={`text-[10px] px-1.5 py-0.2 rounded-full tabular-nums font-bold ${
                                        active ? 'bg-blue-100 text-blue-700' : 'bg-slate-200/80 text-slate-600'
                                    }`}
                                >
                                    {count}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 pb-3">
                {BOARD_COLUMNS.map((column, columnIndex) => {
                    const columnOrders = sortedOrders(visibleOrders.filter((o) => column.statuses.includes(o.process_status)));
                    const colLimit = columnLimits[column.id] || 30;
                    const shownOrders = columnOrders.slice(0, colLimit);
                    const isDropTarget = dragOverColumn === column.id;
                    const isMobileActive = mobileStage === column.id;

                    return (
                        <section
                            key={column.id}
                            onDragOver={(event) => {
                                event.preventDefault();
                                event.dataTransfer.dropEffect = 'move';
                                setDragOverColumn(column.id);
                            }}
                            onDragLeave={() => setDragOverColumn((current) => (current === column.id ? null : current))}
                            onDrop={(event) => handleDrop(event, column, columnIndex)}
                            className={`${isMobileActive ? 'flex' : 'hidden md:flex'} w-full min-w-0 flex-col rounded-2xl border p-3.5 transition ${
                                isDropTarget
                                    ? 'border-blue-500 bg-blue-50/70 ring-2 ring-blue-500/30'
                                    : 'border-slate-200 bg-slate-50/80'
                            }`}
                        >
                            <header className="hidden md:flex mb-3.5 items-center justify-between gap-2 px-1">
                                <div className="flex items-center gap-2.5 min-w-0">
                                    <span className={`size-3 shrink-0 rounded-full ${column.dot}`} aria-hidden="true" />
                                    <h3 className="truncate text-sm sm:text-base font-bold text-slate-900">{column.title}</h3>
                                </div>
                                <span className="shrink-0 rounded-full bg-white px-2.5 py-0.5 text-xs sm:text-sm font-bold text-slate-700 border border-slate-200">
                                    {columnOrders.length}
                                </span>
                            </header>

                            <div className="flex flex-1 flex-col space-y-3 min-h-[180px]">
                                {columnOrders.length === 0 && (
                                    <div className="flex flex-1 min-h-[180px] items-center justify-center rounded-xl border border-dashed border-slate-300 bg-white/50 p-5 text-center text-sm text-slate-500">
                                        Belum ada cucian
                                    </div>
                                )}

                                {shownOrders.map((o) => {
                                    const dueInfo = getDueInfo(o);
                                    const isOverdue = dueInfo?.state === 'overdue';
                                    const isSoon = dueInfo?.state === 'soon';
                                    const isSelected = selectedIds.includes(o.id);
                                    const itemNotes = (o.items || [])
                                        .filter((it) => it.item_notes)
                                        .map((it) => `${it.package_name}: ${it.item_notes}`);
                                    const notes = [
                                        o.customer?.permanent_notes && `Preferensi: ${o.customer.permanent_notes}`,
                                        o.precheck_condition_notes && `Nota: ${o.precheck_condition_notes}`,
                                        itemNotes.length > 0 && `Per item: ${itemNotes.join(' | ')}`,
                                    ].filter(Boolean);

                                    return (
                                        <article
                                            key={o.id}
                                            draggable={!bulkMode}
                                            onClick={bulkMode ? () => toggleSelectOrder(o.id) : undefined}
                                            onDragStart={(event) => {
                                                if (bulkMode) return;
                                                event.dataTransfer.effectAllowed = 'move';
                                                event.dataTransfer.setData('text/plain', String(o.id));
                                                setDraggingId(o.id);
                                            }}
                                            onDragEnd={() => {
                                                setDraggingId(null);
                                                setDragOverColumn(null);
                                            }}
                                            className={`min-w-0 overflow-hidden rounded-xl border bg-white p-4 shadow-2xs transition ${
                                                bulkMode ? 'cursor-pointer' : 'cursor-grab active:cursor-grabbing'
                                            } ${draggingId === o.id ? 'opacity-40' : ''} ${
                                                isSelected
                                                    ? 'border-blue-600 ring-2 ring-blue-600/20 bg-blue-50/30'
                                                    : isOverdue
                                                      ? 'border-red-300'
                                                      : isSoon
                                                        ? 'border-amber-300'
                                                        : 'border-slate-200'
                                            }`}
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
                                                <span className="inline-flex min-w-0 items-center gap-1.5 font-mono text-xs text-slate-600">
                                                    {bulkMode ? (
                                                        isSelected ? (
                                                            <CheckSquare className="size-4 shrink-0 text-blue-700" />
                                                        ) : (
                                                            <Square className="size-4 shrink-0 text-slate-400" />
                                                        )
                                                    ) : (
                                                        <Receipt className="size-3.5 shrink-0 text-slate-400" />
                                                    )}
                                                    <span className="truncate">{o.invoice_code}</span>
                                                </span>
                                                {dueInfo && (
                                                    <span
                                                        className={`inline-flex max-w-full items-center gap-1 rounded-md px-2 py-0.5 text-xs font-bold border ${
                                                            isOverdue
                                                                ? 'bg-red-600 text-white border-red-600'
                                                                : isSoon
                                                                  ? 'bg-amber-100 text-amber-900 border-amber-300'
                                                                  : 'bg-slate-50 text-slate-700 border-slate-200'
                                                        }`}
                                                    >
                                                        <Clock className="size-3.5 shrink-0" />
                                                        <span className="truncate">{dueInfo.badgeText}</span>
                                                    </span>
                                                )}
                                            </div>

                                            <h4 className="mt-2.5 flex items-center gap-2 font-bold text-base text-slate-900">
                                                <User className="size-4 shrink-0 text-slate-400" />
                                                <span className="truncate">{o.customer?.name}</span>
                                            </h4>
                                            <div className="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs sm:text-sm text-slate-600">
                                                <span className="inline-flex items-center gap-1.5">
                                                    <Shirt className="size-3.5 shrink-0 text-slate-400" />
                                                    {formatPieces(o, 'Potong')}
                                                </span>
                                                <span className="inline-flex items-center gap-1.5 min-w-0">
                                                    <Sparkles className="size-3.5 shrink-0 text-blue-500" />
                                                    <span className="truncate">{o.parfum_choice}</span>
                                                </span>
                                            </div>
                                            {o.rack_location && (
                                                <span className="mt-2 inline-flex items-center gap-1.5 rounded-md bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700 border border-blue-200">
                                                    <Archive className="size-3.5 shrink-0" />
                                                    {o.rack_location}
                                                </span>
                                            )}

                                            {notes.length > 0 && (
                                                <div className="mt-2.5 flex items-start gap-2 rounded-lg bg-amber-50 p-2.5 text-xs leading-relaxed text-amber-900">
                                                    <StickyNote className="size-3.5 shrink-0 mt-0.5 text-amber-700" />
                                                    <p className="line-clamp-2 min-w-0">{notes.join(' ')}</p>
                                                </div>
                                            )}

                                            {!bulkMode && (
                                                <div className="mt-3 border-t border-slate-100 pt-3 space-y-2.5">
                                                    {column.needRack && (
                                                        <select
                                                            draggable={false}
                                                            onDragStart={(event) => event.stopPropagation()}
                                                            value={rackInputs[o.id] || 'Rak A-01'}
                                                            onChange={(event) => setRackInputs({ ...rackInputs, [o.id]: event.target.value })}
                                                            className="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-xs sm:text-sm font-semibold"
                                                        >
                                                            <option>Rak A-01</option>
                                                            <option>Rak A-02</option>
                                                            <option>Rak A-03</option>
                                                            <option>Rak B-01</option>
                                                            <option>Rak B-02</option>
                                                            <option>Rak Sepatu</option>
                                                        </select>
                                                    )}

                                                    <div className="flex items-center gap-2">
                                                        {columnIndex > 0 && (
                                                            <button
                                                                type="button"
                                                                draggable={false}
                                                                onDragStart={(event) => event.stopPropagation()}
                                                                onClick={() => handleStepBack(o)}
                                                                title={`Kembalikan ke ${BOARD_COLUMNS[columnIndex - 1].title}`}
                                                                className="shrink-0 rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 flex items-center justify-center"
                                                            >
                                                                <ArrowLeft className="size-4" />
                                                            </button>
                                                        )}
                                                        <button
                                                            type="button"
                                                            draggable={false}
                                                            onDragStart={(event) => event.stopPropagation()}
                                                            onClick={() => handleAdvance(o)}
                                                            className="flex flex-1 items-center justify-center gap-2 rounded-xl bg-blue-700 px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-white transition hover:bg-blue-800"
                                                        >
                                                            {columnIndex === BOARD_COLUMNS.length - 1
                                                                ? 'Diserahkan'
                                                                : `Ke ${BOARD_COLUMNS[columnIndex + 1].title}`}
                                                            <ArrowRight className="size-4" />
                                                        </button>
                                                    </div>
                                                </div>
                                            )}
                                        </article>
                                    );
                                })}

                                {columnOrders.length > colLimit && (
                                    <button
                                        type="button"
                                        onClick={() => setColumnLimits((prev) => ({ ...prev, [column.id]: colLimit + 30 }))}
                                        className="w-full py-2.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-xs font-semibold text-blue-700 transition"
                                    >
                                        Tampilkan 30 Lagi ({columnOrders.length - colLimit} tersisa)
                                    </button>
                                )}
                            </div>
                        </section>
                    );
                })}
            </div>
        </div>
    );
}

export function DeliveryWindow({ state, service, notify, reload }) {
    const activeBranch = (state.branches || []).find((b) => Number(b.id) === Number(state.active_branch_id)) || state.branches?.[0];
    const defaultLat = activeBranch?.latitude ? Number(activeBranch.latitude) : -6.2261;
    const defaultLng = activeBranch?.longitude ? Number(activeBranch.longitude) : 106.8583;

    const deliveries = state.deliveries || [];
    const [selectedDelId, setSelectedDelId] = useState(
        () =>
            deliveries.find((d) => d.status !== 'completed' && d.latitude && d.longitude)?.id ||
            deliveries.find((d) => d.latitude && d.longitude)?.id ||
            deliveries[0]?.id ||
            null
    );
    const [showForm, setShowForm] = useState(false);
    const [editingDelId, setEditingDelId] = useState(null);
    const [form, setForm] = useState({
        customer_name: '',
        customer_phone: '',
        address: '',
        courier_user_id: '',
        status: 'pending',
        latitude: defaultLat,
        longitude: defaultLng,
    });
    const couriers = (state.staff || []).filter((s) => s.role === 'courier' || s.role === 'owner');
    const canDelete = ['owner', 'admin_branch', 'cashier'].includes(state.user?.role);

    const resetForm = () => {
        setEditingDelId(null);
        setForm({
            customer_name: '',
            customer_phone: '',
            address: '',
            courier_user_id: '',
            status: 'pending',
            latitude: defaultLat,
            longitude: defaultLng,
        });
        setShowForm(false);
    };

    const handleOpenNew = () => {
        if (showForm && !editingDelId) {
            resetForm();
            return;
        }
        setEditingDelId(null);
        setForm({
            customer_name: '',
            customer_phone: '',
            address: '',
            courier_user_id: '',
            status: 'pending',
            latitude: defaultLat,
            longitude: defaultLng,
        });
        setShowForm(true);
    };

    const handleOpenEdit = (del) => {
        setEditingDelId(del.id);
        setForm({
            customer_name: del.customer_name || '',
            customer_phone: del.customer_phone || '',
            address: del.address || '',
            courier_user_id: del.courier_user_id ? String(del.courier_user_id) : '',
            status: del.status || 'pending',
            latitude: del.latitude !== null && del.latitude !== undefined ? Number(del.latitude) : defaultLat,
            longitude: del.longitude !== null && del.longitude !== undefined ? Number(del.longitude) : defaultLng,
        });
        setShowForm(true);
    };

    const handleSavePickup = async (e) => {
        e.preventDefault();
        try {
            const payload = {
                customer_name: form.customer_name,
                customer_phone: form.customer_phone,
                address: form.address,
                courier_user_id: form.courier_user_id ? Number(form.courier_user_id) : null,
                latitude: form.latitude !== '' && form.latitude !== null ? Number(form.latitude) : null,
                longitude: form.longitude !== '' && form.longitude !== null ? Number(form.longitude) : null,
                branch_id: state.active_branch_id,
                ...(editingDelId ? { status: form.status } : {}),
            };
            const res = editingDelId
                ? await service.updateDelivery(editingDelId, payload)
                : await service.storePickupTask(payload);
            notify(res.message);
            if (res.delivery?.id) {
                setSelectedDelId(res.delivery.id);
            }
            resetForm();
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleUpdate = async (del, status) => {
        try {
            const res = await service.updateDelivery(del.id, { status });
            notify(res.message);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleDelete = async (del) => {
        if (!window.confirm(`Hapus jadwal kurir untuk "${del.customer_name}"?`)) return;
        try {
            const res = await service.deleteDelivery(del.id);
            notify(res.message);
            if (editingDelId === del.id) {
                resetForm();
            }
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const statusBadge = (status) => {
        if (status === 'completed') return { label: 'Selesai', cls: 'bg-emerald-100 text-emerald-800' };
        if (status === 'on_the_way') return { label: 'Sedang Jalan', cls: 'bg-blue-100 text-blue-800' };
        if (status === 'assigned') return { label: 'Ditugaskan', cls: 'bg-amber-100 text-amber-800' };
        return { label: 'Menunggu Kurir', cls: 'bg-slate-200 text-slate-700' };
    };

    return (
        <div className="space-y-4 text-sm sm:text-base">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <span className="font-semibold text-slate-900 text-base lg:text-lg">Peta & Daftar Tugas Kurir</span>
                    <div className="text-xs text-slate-500">Klik pin di peta atau tombol Rute untuk lihat jalur jalan & estimasi waktu</div>
                </div>
                <button
                    type="button"
                    onClick={handleOpenNew}
                    className="px-4 py-2.5 rounded-xl bg-blue-700 hover:bg-blue-800 text-white font-semibold text-xs sm:text-sm"
                >
                    {showForm && !editingDelId ? 'Tutup Form' : '+ Jadwal Jemput Baru'}
                </button>
            </div>

            <CourierRouteMap
                branch={activeBranch}
                deliveries={deliveries}
                selectedDeliveryId={selectedDelId}
                onSelectDelivery={setSelectedDelId}
            />

            {showForm && (
                <form onSubmit={handleSavePickup} className="bg-slate-50 border border-blue-200 rounded-xl p-4 lg:p-5 space-y-3.5">
                    <div className="flex items-center justify-between">
                        <span className="font-semibold text-slate-900">
                            {editingDelId ? `Edit Tugas Kurir: ${form.customer_name}` : 'Buat Jadwal Penjemputan Baru'}
                        </span>
                        <button type="button" onClick={resetForm} className="text-xs font-semibold text-slate-500 hover:text-slate-800">
                            Batal
                        </button>
                    </div>
                    <div className="grid sm:grid-cols-2 gap-3">
                        <input required placeholder="Nama Pelanggan *" value={form.customer_name} onChange={(e) => setForm({ ...form, customer_name: e.target.value })} className="px-4 py-2.5 rounded-xl border border-slate-300 bg-white" />
                        <input required placeholder="Nomor WhatsApp *" value={form.customer_phone} onChange={(e) => setForm({ ...form, customer_phone: e.target.value })} className="px-4 py-2.5 rounded-xl border border-slate-300 bg-white" />
                        <input required placeholder="Alamat Penjemputan / Antar *" value={form.address} onChange={(e) => setForm({ ...form, address: e.target.value })} className="px-4 py-2.5 rounded-xl border border-slate-300 bg-white sm:col-span-2" />
                        <select value={form.courier_user_id} onChange={(e) => setForm({ ...form, courier_user_id: e.target.value })} className="px-4 py-2.5 rounded-xl border border-slate-300 bg-white">
                            <option value="">-- Belum Pilih Kurir --</option>
                            {couriers.map((c) => (
                                <option key={c.id} value={c.id}>{c.name}</option>
                            ))}
                        </select>
                        {editingDelId && (
                            <select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })} className="px-4 py-2.5 rounded-xl border border-slate-300 bg-white font-medium">
                                <option value="pending">Status: Menunggu Kurir</option>
                                <option value="assigned">Status: Ditugaskan</option>
                                <option value="on_the_way">Status: Sedang Jalan</option>
                                <option value="completed">Status: Selesai</option>
                            </select>
                        )}
                    </div>

                    <div className="space-y-1.5 pt-1">
                        <div className="text-xs font-semibold text-slate-700 flex items-center gap-1.5">
                            <MapPin className="w-3.5 h-3.5 text-red-600" />
                            <span>Tentukan Titik Pin Rumah Pelanggan (Cari alamat atau geser pin di peta):</span>
                        </div>
                        <GojekPinPicker
                            latitude={form.latitude}
                            longitude={form.longitude}
                            pinLabel={form.customer_name || 'Lokasi Pelanggan'}
                            height="230px"
                            onChange={({ latitude, longitude }) =>
                                setForm((prev) => ({ ...prev, latitude, longitude }))
                            }
                            onAddressResolved={(addr) =>
                                setForm((prev) => ({ ...prev, address: addr }))
                            }
                        />
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <button type="submit" className="px-4 py-2.5 rounded-xl bg-blue-700 hover:bg-blue-800 text-white font-semibold text-sm">
                            {editingDelId ? 'Simpan Perubahan' : 'Simpan Jadwal'}
                        </button>
                        <button type="button" onClick={resetForm} className="px-4 py-2.5 rounded-xl border border-slate-300 bg-white text-slate-700 font-medium text-sm">
                            Batal
                        </button>
                    </div>
                </form>
            )}

            <div className="space-y-3">
                {deliveries.map((d) => {
                    const assignedCourier = (state.staff || []).find((s) => Number(s.id) === Number(d.courier_user_id));
                    const stInfo = statusBadge(d.status);
                    const hasCoords = d.latitude !== null && d.latitude !== undefined && d.longitude !== null && d.longitude !== undefined;
                    const isSelected = Number(selectedDelId) === Number(d.id);
                    const mapsHref = hasCoords
                        ? `https://www.google.com/maps/dir/?api=1&destination=${d.latitude},${d.longitude}`
                        : `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(d.address)}`;
                    return (
                        <div
                            key={d.id}
                            className={`border rounded-xl p-3.5 sm:p-4 lg:p-5 flex flex-wrap items-center justify-between gap-3 transition ${
                                isSelected ? 'bg-blue-50/40 border-blue-400 ring-1 ring-blue-300' : 'bg-slate-50/80 max-sm:bg-white border-slate-200'
                            }`}
                        >
                            <div className="space-y-1 min-w-0 max-sm:w-full">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className={`px-2.5 py-0.5 rounded-md font-semibold text-xs ${d.direction === 'pickup' ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-blue-50 text-blue-700 border border-blue-200'}`}>
                                        {d.direction === 'pickup' ? 'Jemput' : 'Antar'}
                                    </span>
                                    <span className="font-semibold text-slate-900 text-base">{d.customer_name}</span>
                                    <span className={`px-2 py-0.5 rounded text-xs font-semibold ${stInfo.cls}`}>{stInfo.label}</span>
                                    {hasCoords ? (
                                        <span className="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-semibold">
                                            Pin Tersedia
                                        </span>
                                    ) : (
                                        <span className="px-2 py-0.5 rounded bg-slate-100 text-slate-500 text-xs">
                                            Belum Ada Pin
                                        </span>
                                    )}
                                </div>
                                <div className="text-xs sm:text-sm text-slate-500">
                                    {d.address}, {d.customer_phone}
                                    {assignedCourier ? ` • Kurir: ${assignedCourier.name}` : ' • Belum ada kurir'}
                                </div>
                                {d.order && (
                                    <div className="text-xs sm:text-sm font-medium flex flex-wrap gap-x-3 gap-y-1">
                                        <span className="font-mono text-slate-700">{d.order.invoice_code}</span>
                                        {Number(d.cod_amount_to_collect) > 0 ? (
                                            <span className="text-amber-700">Tagih COD {formatRp(d.cod_amount_to_collect)}</span>
                                        ) : d.order.payment_status === 'paid' ? (
                                            <span className="text-emerald-700">Sudah lunas, tidak perlu tagih</span>
                                        ) : d.order.payment_status === 'b2b_billed' ? (
                                            <span className="text-indigo-700">Tagihan B2B bulanan</span>
                                        ) : (
                                            <span className="text-amber-700">Belum lunas {formatRp(d.order.total_amount)}</span>
                                        )}
                                        {d.direction !== 'pickup' && !['ready', 'completed'].includes(d.order.process_status) && (
                                            <span className="text-red-700">Cucian belum siap diantar</span>
                                        )}
                                    </div>
                                )}
                            </div>
                            <div className="flex flex-wrap gap-2 text-xs sm:text-sm">
                                {hasCoords && (
                                    <button
                                        type="button"
                                        onClick={() => setSelectedDelId(d.id)}
                                        className={`px-3 py-2 rounded-xl border font-semibold inline-flex items-center gap-1 ${
                                            isSelected
                                                ? 'bg-blue-700 border-blue-700 text-white'
                                                : 'bg-white border-blue-200 text-blue-700 hover:bg-blue-50'
                                        }`}
                                    >
                                        <Navigation className="w-3.5 h-3.5" /> Rute Peta
                                    </button>
                                )}
                                <a
                                    href={mapsHref}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="px-3 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 font-semibold"
                                >
                                    Google Maps
                                </a>
                                <button
                                    type="button"
                                    onClick={() => handleOpenEdit(d)}
                                    className="px-3 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 font-semibold inline-flex items-center gap-1"
                                >
                                    <Edit3 className="w-3.5 h-3.5" /> Edit
                                </button>
                                {d.status !== 'completed' && (
                                    <>
                                        <button
                                            type="button"
                                            onClick={() => handleUpdate(d, 'completed')}
                                            disabled={!assignedCourier && state.user?.role !== 'courier'}
                                            title={!assignedCourier && state.user?.role !== 'courier' ? 'Tugaskan kurir dulu lewat tombol Edit' : undefined}
                                            className="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:bg-slate-300 disabled:cursor-not-allowed text-white font-semibold flex items-center gap-1.5"
                                        >
                                            <Check className="w-4 h-4" /> Selesai
                                        </button>
                                        {canDelete && (
                                            <button
                                                type="button"
                                                onClick={() => handleDelete(d)}
                                                className="px-3 py-2 rounded-xl bg-white border border-red-200 hover:bg-red-50 text-red-700 font-semibold inline-flex items-center gap-1"
                                            >
                                                <Trash2 className="w-3.5 h-3.5" /> Hapus
                                            </button>
                                        )}
                                    </>
                                )}
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

export function CustomersWindow({ state, service, notify, reload }) {
    const [showForm, setShowForm] = useState(false);
    const [editingCustomerId, setEditingCustomerId] = useState(null);
    const [search, setSearch] = useState('');
    const [form, setForm] = useState({ name: '', phone_wa: '', address: '', permanent_notes: '', is_b2b: false });

    const customers = state.customers || [];
    const searchableCustomers = useCustomersWithRemoteSearch(service, customers, search);
    const filteredCustomers = searchableCustomers.filter((c) => {
        const q = search.trim().toLowerCase();
        if (!q) return true;
        return (
            String(c.name || '').toLowerCase().includes(q) ||
            String(c.phone_wa || '').toLowerCase().includes(q) ||
            String(c.address || '').toLowerCase().includes(q) ||
            String(c.permanent_notes || '').toLowerCase().includes(q)
        );
    });

    const resetForm = () => {
        setForm({ name: '', phone_wa: '', address: '', permanent_notes: '', is_b2b: false });
        setEditingCustomerId(null);
        setShowForm(false);
    };

    const handleOpenNew = () => {
        if (showForm && !editingCustomerId) {
            resetForm();
            return;
        }
        setEditingCustomerId(null);
        setForm({ name: '', phone_wa: '', address: '', permanent_notes: '', is_b2b: false });
        setShowForm(true);
    };

    const handleOpenEdit = (cust) => {
        setEditingCustomerId(cust.id);
        setForm({
            name: cust.name || '',
            phone_wa: cust.phone_wa || '',
            address: cust.address || '',
            permanent_notes: cust.permanent_notes || '',
            is_b2b: Boolean(cust.is_b2b),
        });
        setShowForm(true);
    };

    const handleSave = async (e) => {
        e.preventDefault();
        try {
            const res = editingCustomerId
                ? await service.updateCustomer(editingCustomerId, form)
                : await service.storeCustomer({ ...form, branch_id: state.active_branch_id });
            notify(res.message);
            resetForm();
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleDelete = async (cust) => {
        if (!window.confirm(`Hapus pelanggan "${cust.name}"?`)) {
            return;
        }
        try {
            const res = await service.deleteCustomer(cust.id);
            notify(res.message);
            if (editingCustomerId === cust.id) {
                resetForm();
            }
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const [topupFor, setTopupFor] = useState(null);
    const [topupForm, setTopupForm] = useState({ amount_rp: '', payment_method: 'cash' });

    const [historyFor, setHistoryFor] = useState(null);
    const [historyRows, setHistoryRows] = useState(null);

    const toggleHistory = async (cust) => {
        if (historyFor?.id === cust.id) {
            setHistoryFor(null);
            return;
        }
        setHistoryFor(cust);
        setHistoryRows(null);
        try {
            const res = await service.getDepositHistory(cust.id);
            setHistoryRows(res.transactions);
        } catch (err) {
            setHistoryFor(null);
            notify(err.message, 'error');
        }
    };

    const handleTopup = async (e) => {
        e.preventDefault();
        try {
            const res = await service.topupCustomerDeposit(topupFor.id, {
                amount_rp: Number(topupForm.amount_rp),
                payment_method: topupForm.payment_method,
                branch_id: state.active_branch_id,
            });
            notify(res.message);
            setTopupFor(null);
            setHistoryFor(null);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    return (
        <div className="space-y-4 text-sm sm:text-base">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <span className="font-semibold text-slate-900 text-base lg:text-lg">
                    Daftar Pelanggan ({search.trim() ? `${filteredCustomers.length} dari ${customers.length}` : customers.length})
                </span>
                <button
                    type="button"
                    onClick={handleOpenNew}
                    className="px-4 py-2.5 rounded-xl bg-blue-700 hover:bg-blue-800 text-white font-semibold text-xs sm:text-sm"
                >
                    {showForm && !editingCustomerId ? 'Tutup Form' : '+ Pelanggan Baru'}
                </button>
            </div>

            <div className="relative">
                <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input
                    type="text"
                    placeholder="Cari nama, nomor WA, alamat, atau catatan pelanggan..."
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    className="w-full pl-10 pr-10 py-2.5 rounded-xl border border-slate-300 bg-white text-slate-800 outline-none focus:border-blue-500"
                />
                {search && (
                    <button
                        type="button"
                        onClick={() => setSearch('')}
                        aria-label="Reset pencarian"
                        className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 p-1"
                    >
                        <X className="w-4 h-4" />
                    </button>
                )}
            </div>

            {showForm && (
                <form onSubmit={handleSave} className="bg-slate-50 border border-blue-200 rounded-xl p-4 lg:p-5 space-y-3">
                    <div className="flex items-center justify-between">
                        <span className="font-semibold text-slate-900">
                            {editingCustomerId ? `Edit Pelanggan: ${form.name}` : 'Tambah Pelanggan Baru'}
                        </span>
                        <button type="button" onClick={resetForm} className="text-xs font-semibold text-slate-500 hover:text-slate-800">
                            Batal
                        </button>
                    </div>
                    <div className="grid sm:grid-cols-2 gap-3">
                        <input required placeholder="Nama Pelanggan *" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className="px-4 py-2.5 rounded-xl border border-slate-300 bg-white" />
                        <input required placeholder="Nomor WhatsApp *" value={form.phone_wa} onChange={(e) => setForm({ ...form, phone_wa: e.target.value })} className="px-4 py-2.5 rounded-xl border border-slate-300 bg-white" />
                        <input placeholder="Alamat Rumah" value={form.address} onChange={(e) => setForm({ ...form, address: e.target.value })} className="px-4 py-2.5 rounded-xl border border-slate-300 bg-white" />
                        <input placeholder="Catatan parfum / alergi" value={form.permanent_notes} onChange={(e) => setForm({ ...form, permanent_notes: e.target.value })} className="px-4 py-2.5 rounded-xl border border-slate-300 bg-white" />
                    </div>
                    <label className="flex items-center gap-2 text-xs sm:text-sm text-slate-700 font-medium">
                        <input
                            type="checkbox"
                            checked={Boolean(form.is_b2b)}
                            onChange={(e) => setForm({ ...form, is_b2b: e.target.checked })}
                        />
                        Pelanggan Korporat / B2B (Hotel, Kos, Klinik)
                    </label>
                    <div className="flex flex-wrap items-center gap-2.5">
                        <button type="submit" className="px-4 py-2.5 rounded-xl bg-blue-700 hover:bg-blue-800 text-white font-semibold text-sm">
                            {editingCustomerId ? 'Simpan Perubahan' : 'Simpan Pelanggan'}
                        </button>
                        <button type="button" onClick={resetForm} className="px-4 py-2.5 rounded-xl border border-slate-300 bg-white text-slate-700 font-medium text-sm">
                            Batal
                        </button>
                    </div>
                </form>
            )}

            <div className="space-y-3">
                {filteredCustomers.length === 0 ? (
                    <div className="p-6 text-center rounded-xl border border-dashed border-slate-300 bg-slate-50 text-slate-500 text-sm">
                        Tidak ada pelanggan yang cocok dengan pencarian &ldquo;{search.trim()}&rdquo;.
                    </div>
                ) : (
                    filteredCustomers.map((c) => (
                        <div key={c.id} className="bg-slate-50/80 max-sm:bg-white border border-slate-200 rounded-xl p-3.5 sm:p-4 lg:p-5 flex flex-wrap items-center justify-between gap-3 max-sm:shadow-2xs">
                            <div className="space-y-0.5 min-w-0 max-sm:w-full">
                                <div className="flex items-center justify-between gap-2">
                                    <div className="flex flex-wrap items-center gap-2 min-w-0">
                                        <span className="font-bold sm:font-semibold text-slate-900 text-base truncate">{c.name}</span>
                                        {c.is_b2b && (
                                            <span className="px-2 py-0.5 rounded bg-indigo-100 text-indigo-800 text-xs font-semibold">
                                                B2B
                                            </span>
                                        )}
                                    </div>
                                    <span className="sm:hidden shrink-0 font-bold text-emerald-700 text-xs tabular-nums bg-emerald-50 px-2 py-0.5 rounded-md">
                                        {formatRp(c.deposit_balance_rp)}
                                    </span>
                                </div>
                                <div className="text-xs sm:text-sm text-slate-500">{c.phone_wa}, {c.address || 'Alamat belum diisi'}</div>
                                {c.permanent_notes && <div className="text-amber-800 text-xs sm:text-sm mt-1">Catatan: {c.permanent_notes}</div>}
                            </div>
                            <div className="flex flex-wrap items-center gap-1.5 sm:gap-2 text-xs sm:text-sm max-sm:w-full max-sm:pt-2 max-sm:border-t max-sm:border-slate-100">
                                <span className="hidden sm:inline font-semibold text-emerald-700 mr-1">Saldo: {formatRp(c.deposit_balance_rp)}</span>
                                <button
                                    type="button"
                                    onClick={() => {
                                        setTopupFor(c);
                                        setTopupForm({ amount_rp: '', payment_method: 'cash' });
                                    }}
                                    className="px-3 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 font-semibold"
                                >
                                    + Isi Saldo
                                </button>
                                <button
                                    type="button"
                                    onClick={() => toggleHistory(c)}
                                    aria-expanded={historyFor?.id === c.id}
                                    className="px-3 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 font-semibold"
                                >
                                    {historyFor?.id === c.id ? 'Tutup Riwayat' : 'Riwayat'}
                                </button>
                                <button
                                    type="button"
                                    onClick={() => handleOpenEdit(c)}
                                    className="px-3 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 font-semibold inline-flex items-center gap-1"
                                >
                                    <Edit3 className="w-3.5 h-3.5" /> Edit
                                </button>
                                <button
                                    type="button"
                                    onClick={() => handleDelete(c)}
                                    className="px-3 py-2 rounded-xl bg-white border border-red-200 hover:bg-red-50 text-red-700 font-semibold inline-flex items-center gap-1"
                                >
                                    <Trash2 className="w-3.5 h-3.5" /> Hapus
                                </button>
                            </div>
                            {topupFor?.id === c.id && (
                                <form onSubmit={handleTopup} className="basis-full flex flex-wrap items-end gap-2.5 pt-3 border-t border-slate-200 text-sm">
                                    <div>
                                        <label className="block text-xs font-medium text-slate-600 mb-1">Nominal isi saldo (Rp)</label>
                                        <input
                                            type="number"
                                            min="10000"
                                            step="1000"
                                            required
                                            autoFocus
                                            value={topupForm.amount_rp}
                                            onChange={(e) => setTopupForm({ ...topupForm, amount_rp: e.target.value })}
                                            placeholder="Min. 10.000"
                                            className="w-40 px-3 py-2 rounded-lg border border-slate-300 bg-white font-semibold"
                                        />
                                    </div>
                                    <div>
                                        <label className="block text-xs font-medium text-slate-600 mb-1">Diterima via</label>
                                        <select
                                            value={topupForm.payment_method}
                                            onChange={(e) => setTopupForm({ ...topupForm, payment_method: e.target.value })}
                                            className="px-3 py-2 rounded-lg border border-slate-300 bg-white font-medium"
                                        >
                                            <option value="cash">Tunai (masuk laci)</option>
                                            <option value="qris_toko">QRIS Toko</option>
                                            <option value="transfer">Transfer Bank</option>
                                        </select>
                                    </div>
                                    <button type="submit" className="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold">
                                        Simpan {topupForm.amount_rp ? formatRp(topupForm.amount_rp) : ''}
                                    </button>
                                    <button type="button" onClick={() => setTopupFor(null)} className="px-3 py-2 rounded-lg text-slate-600 font-medium">
                                        Batal
                                    </button>
                                    <StorePaymentInfo
                                        branch={(state.branches || []).find((b) => Number(b.id) === Number(state.active_branch_id))}
                                        method={topupForm.payment_method}
                                        amount={topupForm.amount_rp}
                                        className="basis-full"
                                    />
                                </form>
                            )}
                            {historyFor?.id === c.id && <DepositHistoryList rows={historyRows} />}
                        </div>
                    ))
                )}
            </div>
        </div>
    );
}

const DEPOSIT_TYPE_LABELS = {
    opening_balance: 'Saldo awal',
    topup: 'Isi saldo',
    payment: 'Bayar nota',
    refund: 'Pengembalian',
};

function DepositHistoryList({ rows }) {
    if (rows === null) {
        return <div className="basis-full pt-3 border-t border-slate-200 text-sm text-slate-500">Memuat riwayat deposit...</div>;
    }

    if (rows.length === 0) {
        return <div className="basis-full pt-3 border-t border-slate-200 text-sm text-slate-500">Belum ada mutasi saldo deposit.</div>;
    }

    return (
        <div className="basis-full pt-3 border-t border-slate-200">
            <div className="text-xs font-medium text-slate-600 mb-2">Mutasi saldo deposit (50 terakhir)</div>
            <ul className="divide-y divide-slate-200 text-xs sm:text-sm">
                {rows.map((row) => (
                    <li key={row.id} className="py-2 flex flex-wrap items-center justify-between gap-x-3 gap-y-0.5">
                        <div className="min-w-0">
                            <div className="font-semibold text-slate-800">
                                {DEPOSIT_TYPE_LABELS[row.type] || row.type}
                                {row.order?.invoice_code && <span className="font-normal text-slate-500"> · {row.order.invoice_code}</span>}
                            </div>
                            <div className="text-slate-500">
                                {new Date(row.created_at).toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })}
                                {row.actor?.name && ` · ${row.actor.name}`}
                                {row.notes && !row.order && ` · ${row.notes}`}
                            </div>
                        </div>
                        <div className="text-right">
                            <div className={`font-semibold ${row.amount_rp < 0 ? 'text-red-700' : 'text-emerald-700'}`}>
                                {row.amount_rp < 0 ? '−' : '+'}{formatRp(Math.abs(row.amount_rp))}
                            </div>
                            <div className="text-slate-500">Saldo {formatRp(row.balance_after_rp)}</div>
                        </div>
                    </li>
                ))}
            </ul>
        </div>
    );
}
