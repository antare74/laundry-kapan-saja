import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
    ShoppingCart,
    PackageCheck,
    Sparkles,
    Truck,
    Users,
    Camera,
    Wallet,
    BadgeDollarSign,
    Store,
    BarChart3,
    CreditCard,
    BookOpen,
    Shield,
    Minus,
    Maximize2,
    X,
    HelpCircle,
    RotateCcw,
    LogOut,
    Building2,
    AlertTriangle,
    Clock,
    MessageSquareWarning,
    Globe,
    ExternalLink,
    ArrowLeft,
    EllipsisVertical,
    Home,
    LayoutGrid,
    ChevronRight,
    ChevronDown,
    RefreshCw,
} from 'lucide-react';
import { createDataService, formatRp, getDueInfo } from './services/dataAdapter';
import ReceiptAndWaModal from './components/ReceiptAndWaModal';
import { PosWindow, PickupPayWindow, ProcessBoardWindow, DeliveryWindow, CustomersWindow } from './windows/OperationalWindows';
import {
    AttendanceWindow,
    ShiftExpenseWindow,
    PayrollHrWindow,
    BranchesPackagesWindow,
    ReportsAuditWindow,
    BillingSubscriptionWindow,
    GuideWindow,
    SuperuserWindow,
} from './windows/ManagementWindows';

const APP_GROUPS = [
    { key: 'operasional', title: 'Operasional Harian', subtitle: 'Kasir, proses cuci, rak & antar-jemput' },
    { key: 'keuangan_sdm', title: 'Keuangan & Karyawan', subtitle: 'Absensi, kas laci, gaji & laporan' },
    { key: 'pengaturan', title: 'Pengaturan Toko & Bantuan', subtitle: 'Cabang, tarif, landing page & panduan' },
];

const DESKTOP_APPS = [
    {
        key: 'pos',
        group: 'operasional',
        title: 'Terima Cucian',
        desc: 'Buat nota pelanggan baru',
        icon: ShoppingCart,
        iconBg: 'bg-linear-to-br from-blue-500 to-blue-700 shadow-blue-600/30 text-white border-white/25 shadow-lg',
        roles: ['owner', 'admin_branch', 'cashier'],
        size: 'max-w-6xl min-h-[76vh]',
    },
    {
        key: 'pickup_pay',
        group: 'operasional',
        title: 'Ambil & Bayar',
        desc: 'Cek posisi rak & pelunasan',
        icon: PackageCheck,
        iconBg: 'bg-linear-to-br from-emerald-400 to-emerald-600 shadow-emerald-600/30 text-white border-white/25 shadow-lg',
        roles: ['owner', 'admin_branch', 'cashier'],
        badge: (s) => (s.orders || []).filter((o) => o.process_status === 'ready').length,
        size: 'max-w-6xl min-h-[76vh]',
    },
    {
        key: 'process',
        group: 'operasional',
        title: 'Proses Cucian',
        desc: 'Cuci, setrika & masuk rak',
        icon: Sparkles,
        iconBg: 'bg-linear-to-br from-violet-500 to-purple-700 shadow-violet-600/30 text-white border-white/25 shadow-lg',
        roles: ['owner', 'admin_branch', 'cashier', 'production'],
        badge: (s) => (s.orders || []).filter((o) => !['completed', 'voided', 'ready'].includes(o.process_status)).length,
        size: 'max-w-6xl min-h-[76vh]',
    },
    {
        key: 'delivery',
        group: 'operasional',
        title: 'Antar Jemput',
        desc: 'Tugas kurir jemput & antar',
        icon: Truck,
        iconBg: 'bg-linear-to-br from-orange-400 to-orange-600 shadow-orange-500/30 text-white border-white/25 shadow-lg',
        roles: ['owner', 'admin_branch', 'cashier', 'courier'],
        badge: (s) => (s.deliveries || []).filter((d) => d.status !== 'completed').length,
        size: 'max-w-6xl min-h-[76vh]',
    },
    {
        key: 'customers',
        group: 'operasional',
        title: 'Data Pelanggan',
        desc: 'Daftar pelanggan & deposit',
        icon: Users,
        iconBg: 'bg-linear-to-br from-sky-400 to-cyan-600 shadow-sky-500/30 text-white border-white/25 shadow-lg',
        roles: ['owner', 'admin_branch', 'cashier'],
        size: 'max-w-6xl min-h-[76vh]',
    },
    {
        key: 'attendance',
        group: 'keuangan_sdm',
        title: 'Absen & Kalender',
        desc: 'GPS 300m, kalender & ajukan izin',
        icon: Camera,
        iconBg: 'bg-linear-to-br from-teal-400 to-teal-600 shadow-teal-600/30 text-white border-white/25 shadow-lg',
        roles: ['owner', 'admin_branch', 'cashier', 'production', 'courier'],
        size: 'max-w-6xl min-h-[76vh]',
    },
    {
        key: 'shift',
        group: 'keuangan_sdm',
        title: 'Biaya & Kas Laci',
        desc: 'Gas, listrik, sabun & tutup shift',
        icon: Wallet,
        iconBg: 'bg-linear-to-br from-amber-400 to-amber-600 shadow-amber-500/30 text-white border-white/25 shadow-lg',
        roles: ['owner', 'admin_branch', 'cashier'],
        size: 'max-w-6xl min-h-[76vh]',
    },
    {
        key: 'payroll',
        group: 'keuangan_sdm',
        title: 'SDM & Karyawan',
        desc: 'Staf, persetujuan cuti, kasbon & slip gaji',
        icon: BadgeDollarSign,
        iconBg: 'bg-linear-to-br from-indigo-500 to-indigo-700 shadow-indigo-600/30 text-white border-white/25 shadow-lg',
        roles: ['owner'],
        badge: (s) => (s.schedules || []).filter((sc) => sc.approval_status === 'pending').length,
        size: 'max-w-6xl min-h-[76vh]',
    },
    {
        key: 'reports',
        group: 'keuangan_sdm',
        title: 'Laporan & Mutasi',
        desc: 'Laba rugi, mutasi kas, transaksi & shift',
        icon: BarChart3,
        iconBg: 'bg-linear-to-br from-rose-400 to-rose-600 shadow-rose-500/30 text-white border-white/25 shadow-lg',
        roles: ['owner'],
        badge: (s) => (s.audit_logs || []).filter((l) => l.severity === 'critical').length,
        size: 'max-w-6xl min-h-[76vh]',
    },
    {
        key: 'branches',
        group: 'pengaturan',
        title: 'Cabang, Harga & Web',
        desc: 'GPS, tarif paket, profil & landing page',
        icon: Store,
        iconBg: 'bg-linear-to-br from-slate-500 to-slate-700 shadow-slate-600/30 text-white border-white/25 shadow-lg',
        roles: ['owner'],
        size: 'max-w-6xl min-h-[76vh]',
    },
    {
        key: 'billing',
        group: 'pengaturan',
        title: 'Langganan',
        desc: 'Paket Rp 100rb / Rp 500rb',
        icon: CreditCard,
        iconBg: 'bg-linear-to-br from-fuchsia-500 to-pink-600 shadow-fuchsia-500/30 text-white border-white/25 shadow-lg',
        roles: ['owner'],
        size: 'max-w-6xl min-h-[76vh]',
    },
    {
        key: 'superuser',
        group: 'pengaturan',
        title: 'Panel Superuser',
        desc: 'Kelola seluruh mitra UMKM',
        icon: Shield,
        iconBg: 'bg-linear-to-br from-slate-700 to-slate-900 shadow-slate-800/30 text-white border-white/25 shadow-lg',
        roles: ['superuser'],
        size: 'max-w-6xl min-h-[76vh]',
    },
    {
        key: 'guide',
        group: 'pengaturan',
        title: 'Panduan Mudah',
        desc: 'Petunjuk singkat pemakaian',
        icon: BookOpen,
        iconBg: 'bg-linear-to-br from-yellow-400 to-amber-500 shadow-amber-400/30 text-white border-white/25 shadow-lg',
        roles: ['superuser', 'owner', 'admin_branch', 'cashier', 'production', 'courier'],
        size: 'max-w-5xl min-h-[68vh]',
    },
];

/**
 * Pengingat langganan di dashboard: H-7 trial/masa aktif, masa tenggang H+3, lalu terkunci (suspended).
 */
function getSubscriptionNotice(tenant, role) {
    if (!tenant || role === 'superuser') return null;
    const isOwner = role === 'owner';
    const days = tenant.days_remaining ?? 30;
    const expired = tenant.status === 'grace_period' || days <= 0;

    if (tenant.status === 'suspended') {
        return isOwner
            ? { urgent: true, title: 'Langganan toko berhenti', text: 'Semua data Anda aman, tetapi nota baru dikunci sampai paket diperpanjang. Aktif kembali begitu pembayaran diterima.', cta: 'Perpanjang Sekarang' }
            : { urgent: true, title: 'Langganan toko berhenti', text: 'Nota baru belum bisa dibuat. Hubungi pemilik toko untuk memperpanjang langganan.' };
    }
    if (!isOwner) return null;

    if (expired) {
        const grace = tenant.grace_days_left > 0 ? `${tenant.grace_days_left} hari lagi kasir tidak bisa membuat nota baru.` : 'Segera perpanjang agar kasir tidak terhenti.';
        return { urgent: true, title: 'Masa aktif langganan sudah habis', text: grace, cta: 'Perpanjang Sekarang' };
    }
    if (days <= 7) {
        return tenant.is_trial
            ? {
                  urgent: false,
                  title: `Trial gratis tinggal ${days} hari`,
                  text:
                      tenant.orders_total > 0
                          ? `${tenant.orders_total} nota sudah tercatat di toko Anda. Lanjutkan mulai Rp 83rb/bulan dengan paket tahunan.`
                          : 'Coba buat nota pertama dari menu Terima Cucian, lalu lanjutkan mulai Rp 83rb/bulan dengan paket tahunan.',
                  cta: 'Pilih Paket',
              }
            : { urgent: false, title: `Langganan berakhir ${days} hari lagi`, text: 'Perpanjang sekarang agar operasional kasir tidak terhenti.', cta: 'Perpanjang' };
    }
    return null;
}

export default function DesktopOS({ mode }) {
    const isDemo = mode === 'demo';
    const service = useMemo(() => createDataService(mode), [mode]);

    const [state, setState] = useState(null);
    const [loading, setLoading] = useState(true);
    const [toast, setToast] = useState(null);
    const [windows, setWindows] = useState([]);
    const [activeWinKey, setActiveWinKey] = useState(null);
    const [guideFocusKey, setGuideFocusKey] = useState(null);
    const [windowTabHints, setWindowTabHints] = useState({ process: null, pickup_pay: null, payroll: null, branches: null });
    const [windowTabTick, setWindowTabTick] = useState(0);
    const [receiptOrder, setReceiptOrder] = useState(null);
    const [clock, setClock] = useState(() => new Date());
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const [pullDist, setPullDist] = useState(0);
    const [refreshing, setRefreshing] = useState(false);
    const [noticeDismissed, setNoticeDismissed] = useState(false);
    const pullStartYRef = useRef(null);

    const notify = (msg, type = 'success') => {
        setToast({ msg, type });
        setTimeout(() => setToast(null), 3800);
    };

    const loadWorkspace = async (branchId = null) => {
        try {
            const data = await service.bootstrap(branchId);
            setState(data);
        } catch (err) {
            notify(err.message, 'error');
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        loadWorkspace();
        const timer = setInterval(() => setClock(new Date()), 30000);
        return () => clearInterval(timer);
    }, []);

    const openWindow = (key, extraArg = null) => {
        if (key === 'guide' && extraArg) {
            setGuideFocusKey(extraArg);
        } else if (extraArg && typeof extraArg === 'string') {
            setWindowTabHints((prev) => ({ ...prev, [key]: extraArg }));
            setWindowTabTick((n) => n + 1);
        }
        setWindows((prev) => {
            const exists = prev.find((w) => w.key === key);
            if (exists) {
                return prev.map((w) => (w.key === key ? { ...w, minimized: false } : w));
            }
            return [...prev, { key, minimized: false, maximized: false }];
        });
        setActiveWinKey(key);
    };

    const closeWindow = (key) => {
        setWindows((prev) => prev.filter((w) => w.key !== key));
        if (activeWinKey === key) {
            const remaining = windows.filter((w) => w.key !== key && !w.minimized);
            setActiveWinKey(remaining[remaining.length - 1]?.key || null);
        }
    };

    const toggleMinimize = (key) => {
        setWindows((prev) => prev.map((w) => (w.key === key ? { ...w, minimized: !w.minimized } : w)));
    };

    const toggleMaximize = (key) => {
        setWindows((prev) => prev.map((w) => (w.key === key ? { ...w, maximized: !w.maximized } : w)));
    };

    /**
     * Tombol back HP/browser menutup jendela aktif, bukan keluar dari aplikasi: tiap jendela terbuka
     * punya satu entri history. Tutup lewat UI = history.back(), lalu popstate yang benar-benar menutup.
     */
    const closeFromHistoryRef = useRef(() => {});
    closeFromHistoryRef.current = () => {
        if (receiptOrder) {
            setReceiptOrder(null);
        } else if (mobileMenuOpen) {
            setMobileMenuOpen(false);
        } else if (activeWinKey) {
            closeWindow(activeWinKey);
        }
    };

    const requestCloseWindow = (key) => {
        if (window.history.state?.ksWindow && key === activeWinKey) {
            window.history.back();
        } else {
            closeWindow(key);
        }
    };

    useEffect(() => {
        const isVisible = windows.some((w) => w.key === activeWinKey && !w.minimized);
        if (isVisible && !window.history.state?.ksWindow) {
            window.history.pushState({ ksWindow: true }, '');
        }
    }, [activeWinKey, windows]);

    useEffect(() => {
        const onPopState = () => closeFromHistoryRef.current();
        window.addEventListener('popstate', onPopState);
        return () => window.removeEventListener('popstate', onPopState);
    }, []);

    useEffect(() => {
        const onKeyDown = (e) => {
            if (e.key !== 'Escape') return;
            if (receiptOrder) {
                setReceiptOrder(null);
            } else if (activeWinKey) {
                requestCloseWindow(activeWinKey);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [activeWinKey, receiptOrder]);

    if (loading || !state) {
        return (
            <div className="h-screen w-screen bg-[#EEF2F6] text-slate-700 flex flex-col items-center justify-center gap-3">
                <div className="w-12 h-12 rounded-xl bg-blue-700 text-white flex items-center justify-center font-bold text-base">KS</div>
                <div className="text-base font-medium text-slate-600">Memuat ruang kerja KapanSaja Laundry...</div>
            </div>
        );
    }

    const userRole = state.user?.role || 'owner';
    const visibleApps = DESKTOP_APPS.filter((app) => app.roles.includes(userRole));
    const activeBranch = (state.branches || []).find((b) => b.id === state.active_branch_id);
    const activeWindowObj = windows.find((w) => w.key === activeWinKey && !w.minimized);
    const activeMeta = activeWindowObj ? DESKTOP_APPS.find((a) => a.key === activeWindowObj.key) : null;

    const handleDemoRoleSwitch = async (role) => {
        await service.switchDemoRole(role);
        setWindows([]);
        await loadWorkspace();
        notify(`Beralih ke tampilan: ${role.toUpperCase()}`);
    };

    const handleResetDemo = async () => {
        await service.resetDemo();
        setWindows([]);
        await loadWorkspace();
        notify('Data simulasi berhasil direset.');
    };

    const handleLeaveImpersonation = async () => {
        try {
            const res = await service.leaveImpersonation();
            setWindows([]);
            setActiveWinKey(null);
            await loadWorkspace();
            notify(res.message);
            openWindow('superuser');
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const renderWindowBody = (key) => {
        const common = {
            state,
            service,
            isDemo,
            notify,
            reload: () => loadWorkspace(state.active_branch_id),
            onOpenReceipt: setReceiptOrder,
            onOpenWindow: openWindow,
        };
        switch (key) {
            case 'pos':
                return <PosWindow {...common} />;
            case 'pickup_pay':
                return <PickupPayWindow {...common} initialTab={windowTabHints.pickup_pay} />;
            case 'process':
                return <ProcessBoardWindow {...common} initialTab={windowTabHints.process} />;
            case 'delivery':
                return <DeliveryWindow {...common} />;
            case 'customers':
                return <CustomersWindow {...common} />;
            case 'attendance':
                return <AttendanceWindow {...common} />;
            case 'shift':
                return <ShiftExpenseWindow {...common} />;
            case 'payroll':
                return <PayrollHrWindow {...common} initialTab={windowTabHints.payroll} />;
            case 'branches':
                return <BranchesPackagesWindow {...common} initialTab={windowTabHints.branches} tabTrigger={windowTabTick} />;
            case 'reports':
                return <ReportsAuditWindow {...common} />;
            case 'billing':
                return <BillingSubscriptionWindow {...common} />;
            case 'guide':
                return <GuideWindow state={state} focusKey={guideFocusKey} />;
            case 'superuser':
                return (
                    <SuperuserWindow
                        {...common}
                        onImpersonated={() => {
                            setWindows([]);
                            setActiveWinKey(null);
                            loadWorkspace();
                        }}
                    />
                );
            default:
                return null;
        }
    };

    const readyCount = (state.orders || []).filter((o) => o.process_status === 'ready').length;
    const inProcessCount = (state.orders || []).filter((o) => !['completed', 'voided', 'ready'].includes(o.process_status)).length;
    const overdueCount = (state.orders || []).filter((o) => getDueInfo(o)?.state === 'overdue').length;
    const openComplaintsCount = (state.complaints || []).filter((c) => ['open', 'investigating'].includes(c.status)).length;
    const pendingLeaveCount = (state.schedules || []).filter((sc) => sc.approval_status === 'pending').length;
    const subscriptionNotice = getSubscriptionNotice(state.tenant, userRole);

    const mobileTabPriority = ['pos', 'process', 'pickup_pay', 'delivery', 'attendance', 'superuser', 'guide'];
    const mobileTabShortLabel = {
        pos: 'Kasir',
        process: 'Proses',
        pickup_pay: 'Ambil',
        delivery: 'Antar',
        attendance: 'Absen',
        superuser: 'Panel',
        guide: 'Panduan',
    };
    const mobileBottomApps = mobileTabPriority
        .map((key) => visibleApps.find((a) => a.key === key))
        .filter(Boolean)
        .slice(0, 3);

    const handleMobileHome = () => {
        setMobileMenuOpen(false);
        if (activeWindowObj) {
            requestCloseWindow(activeWindowObj.key);
        }
    };

    const pullHandlers = {
        onTouchStart: (e) => {
            if (refreshing || window.innerWidth >= 640) return;
            if (e.currentTarget.scrollTop <= 0) {
                pullStartYRef.current = e.touches[0].clientY;
            } else {
                pullStartYRef.current = null;
            }
        },
        onTouchMove: (e) => {
            if (pullStartYRef.current === null || refreshing) return;
            if (e.currentTarget.scrollTop > 0) {
                pullStartYRef.current = null;
                setPullDist(0);
                return;
            }
            const dy = e.touches[0].clientY - pullStartYRef.current;
            if (dy > 0) {
                setPullDist(Math.min(80, dy * 0.45));
            } else {
                setPullDist(0);
            }
        },
        onTouchEnd: async () => {
            if (pullStartYRef.current === null) return;
            pullStartYRef.current = null;
            if (pullDist >= 52 && !refreshing) {
                setRefreshing(true);
                setPullDist(48);
                await loadWorkspace(state?.active_branch_id);
                setRefreshing(false);
                setPullDist(0);
                notify('Data berhasil disegarkan');
            } else {
                setPullDist(0);
            }
        },
    };

    const renderPullIndicator = () => {
        if (pullDist <= 6 && !refreshing) return null;
        const ready = pullDist >= 52 || refreshing;
        return (
            <div
                className="sm:hidden flex items-center justify-center overflow-hidden transition-[height] duration-150 shrink-0"
                style={{ height: `${Math.max(36, pullDist)}px` }}
            >
                <div className="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-white border border-slate-200 shadow-sm text-xs font-semibold text-slate-700">
                    <RefreshCw
                        className={`w-3.5 h-3.5 text-blue-700 ${refreshing ? 'animate-spin' : ''}`}
                        style={!refreshing ? { transform: `rotate(${Math.round(pullDist * 4)}deg)` } : undefined}
                    />
                    <span>{refreshing ? 'Menyegarkan...' : ready ? 'Lepas untuk segarkan' : 'Tarik untuk segarkan'}</span>
                </div>
            </div>
        );
    };

    return (
        <div className="h-dvh w-screen relative overflow-hidden flex flex-col bg-[#E8EEF5] max-sm:bg-[#F1F5F9] text-slate-900 print:bg-white print:h-auto print:overflow-visible">
            {/* APP BAR HP: gaya header aplikasi mobile */}
            <header className="sm:hidden shrink-0 relative z-30 bg-linear-to-r from-blue-700 to-blue-600 text-white px-4 py-3 flex items-center gap-3 shadow-sm print:hidden">
                <span className="w-10 h-10 rounded-2xl bg-white text-blue-700 flex items-center justify-center font-extrabold text-sm shadow-xs shrink-0">KS</span>
                <div className="min-w-0 flex-1">
                    <div className="font-bold text-[15px] leading-tight truncate">
                        {userRole === 'superuser' ? 'Control Panel Superuser' : state.tenant?.name}
                    </div>
                    {userRole !== 'superuser' && (state.branches || []).length > 1 ? (
                        <label className="inline-flex items-center gap-1 mt-1 bg-white/15 active:bg-white/25 rounded-full px-2.5 py-0.5 max-w-full">
                            <select
                                value={state.active_branch_id}
                                onChange={(e) => loadWorkspace(Number(e.target.value))}
                                className="max-w-full truncate bg-transparent text-[11px] font-semibold text-white outline-none appearance-none pr-1"
                            >
                                {state.branches.map((b) => (
                                    <option key={b.id} value={b.id} className="text-slate-900">
                                        {b.name}
                                    </option>
                                ))}
                            </select>
                            <ChevronDown className="w-3 h-3 text-blue-100 shrink-0 pointer-events-none" />
                        </label>
                    ) : (
                        <div className="text-[11px] font-medium text-blue-100 truncate capitalize mt-0.5">
                            {userRole === 'superuser' ? 'laundry.kapansaja.com' : `${activeBranch?.name || 'Cabang Utama'} · ${userRole}`}
                        </div>
                    )}
                </div>
                <button
                    type="button"
                    onClick={() => setMobileMenuOpen((v) => !v)}
                    aria-label="Menu"
                    className="w-10 h-10 -mr-1.5 rounded-full flex items-center justify-center active:bg-white/15"
                >
                    <EllipsisVertical className="w-5 h-5" />
                </button>
            </header>

            {/* AREA DESKTOP UTAMA: Mengisi layar secara penuh & lega tanpa space kosong besar */}
            <main
                {...pullHandlers}
                className="flex-1 overflow-y-auto px-4 sm:px-6 lg:px-8 py-4 sm:py-5 flex flex-col print:hidden"
            >
                {!activeWindowObj && renderPullIndicator()}
                <div className="w-full max-w-7xl mx-auto flex flex-col gap-5">
                    {!isDemo && state.impersonation?.active && (
                        <div className="bg-amber-500 text-slate-950 rounded-2xl px-5 py-3 flex flex-wrap items-center justify-between gap-3 shadow-sm border border-amber-600">
                            <div className="flex items-center gap-2.5 text-sm sm:text-base font-semibold">
                                <Shield className="w-5 h-5 shrink-0" />
                                <span>
                                    Mode Support Superuser ({state.impersonation.superuser_name}) — Anda sedang masuk sebagai{' '}
                                    <strong>{state.user?.name}</strong> ({userRole.toUpperCase()}) di{' '}
                                    <strong>{state.tenant?.name}</strong>
                                </span>
                            </div>
                            <button
                                type="button"
                                onClick={handleLeaveImpersonation}
                                className="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs sm:text-sm font-semibold shrink-0 transition"
                            >
                                Kembali ke Superuser
                            </button>
                        </div>
                    )}

                    {/* Bar Identitas Toko, Ringkasan Inline & Shortcut Landing Page */}
                    <div className="bg-white border border-slate-300/90 rounded-2xl px-3 sm:px-5 py-3 sm:py-4 flex flex-col gap-3.5 shadow-2xs shrink-0">
                        <div className={`flex-wrap items-center justify-between gap-3.5 ${isDemo ? 'flex' : 'hidden sm:flex'}`}>
                            <div className="hidden sm:flex items-center gap-3 min-w-0">
                                <span className="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-blue-700 text-white flex items-center justify-center font-bold text-sm shrink-0">
                                    KS
                                </span>
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="w-2.5 h-2.5 rounded-full bg-emerald-600 shrink-0" />
                                        <h1 className="text-lg sm:text-xl lg:text-2xl font-bold text-slate-900 tracking-tight truncate">
                                            {userRole === 'superuser' ? 'Control Panel Superuser' : state.tenant?.name}
                                        </h1>
                                        <span className="text-[11px] px-2 py-0.5 rounded bg-slate-100 border border-slate-200 font-semibold text-slate-600 uppercase">
                                            {userRole}
                                        </span>
                                    </div>
                                    <p className="text-xs sm:text-sm text-slate-500 mt-0.5 truncate">
                                        {userRole === 'superuser'
                                            ? 'laundry.kapansaja.com · Manajemen mitra UMKM, cabang, dan langganan'
                                            : `${activeBranch?.name || 'Cabang Utama'} · Radius Absen GPS ${activeBranch?.gps_radius_meters || 300}m`}
                                    </p>
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                {userRole === 'owner' && (
                                    <div className="hidden sm:flex flex-wrap items-center gap-2">
                                        <button
                                            type="button"
                                            onClick={() => openWindow('branches', 'profile')}
                                            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 text-xs sm:text-sm font-semibold transition"
                                        >
                                            <Globe className="w-4 h-4" />
                                            <span>Atur Landing Page</span>
                                        </button>
                                        {state.tenant?.slug && (
                                            <a
                                                href={`/l/${state.tenant.slug}`}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 text-xs sm:text-sm font-semibold transition"
                                            >
                                                <ExternalLink className="w-3.5 h-3.5" />
                                                <span className="hidden sm:inline">Lihat Web Toko</span>
                                                <span className="sm:hidden">Web</span>
                                            </a>
                                        )}
                                    </div>
                                )}

                                {isDemo && (
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <span className="text-xs font-medium text-slate-500 mr-1">Uji peran:</span>
                                        {[
                                            { r: 'owner', l: 'Pemilik' },
                                            { r: 'cashier', l: 'Kasir' },
                                            { r: 'production', l: 'Produksi' },
                                            { r: 'courier', l: 'Kurir' },
                                        ].map((item) => (
                                            <button
                                                key={item.r}
                                                onClick={() => handleDemoRoleSwitch(item.r)}
                                                className={`px-3 py-1.5 rounded-xl text-xs font-semibold transition border ${
                                                    userRole === item.r
                                                        ? 'bg-blue-700 text-white border-blue-700'
                                                        : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'
                                                }`}
                                            >
                                                {item.l}
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </div>

                        {userRole !== 'superuser' && (
                            <div className={`grid grid-cols-2 sm:grid-cols-3 gap-2.5 sm:gap-3 sm:pt-2 sm:border-t border-slate-100 ${isDemo ? 'max-sm:pt-3 max-sm:border-t' : ''}`}>
                                <button
                                    type="button"
                                    onClick={() => userRole === 'owner' ? openWindow('reports') : openWindow('shift')}
                                    className="max-sm:col-span-2 flex items-center gap-3 text-left px-3.5 py-3 sm:px-4 sm:py-3 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200/80 transition min-w-0"
                                >
                                    <span className="w-10 h-10 rounded-xl bg-linear-to-br from-indigo-500 to-indigo-700 text-white shadow-md shadow-indigo-600/30 flex items-center justify-center shrink-0">
                                        <BadgeDollarSign className="w-5 h-5" />
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <span className="text-xs sm:text-sm text-slate-500 block">Omzet Lunas</span>
                                        <span className="text-base font-extrabold text-slate-900 tabular-nums truncate block mt-0.5">
                                            {formatRp(state.metrics?.branch_revenue)}
                                        </span>
                                    </div>
                                    <ChevronRight className="w-4 h-4 text-slate-400 sm:hidden shrink-0" />
                                </button>
                                <button
                                    type="button"
                                    onClick={() => openWindow('process')}
                                    className="flex items-center gap-2.5 sm:gap-3 text-left px-3 py-2.5 sm:px-4 sm:py-3 rounded-xl bg-violet-50/70 hover:bg-violet-50 border border-violet-200/70 transition min-w-0"
                                >
                                    <span className="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-linear-to-br from-violet-500 to-purple-700 text-white shadow-md shadow-violet-600/30 flex items-center justify-center shrink-0">
                                        <Sparkles className="w-4 h-4 sm:w-5 sm:h-5" />
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <span className="text-[11px] sm:text-sm text-slate-600 block truncate">Sedang Proses</span>
                                        <span className="text-sm sm:text-base font-extrabold text-violet-700 tabular-nums block mt-0.5">
                                            {inProcessCount} Nota
                                        </span>
                                    </div>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => openWindow('pickup_pay')}
                                    className="flex items-center gap-2.5 sm:gap-3 text-left px-3 py-2.5 sm:px-4 sm:py-3 rounded-xl bg-emerald-50/70 hover:bg-emerald-50 border border-emerald-200/70 transition min-w-0"
                                >
                                    <span className="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-linear-to-br from-emerald-400 to-emerald-600 text-white shadow-md shadow-emerald-600/30 flex items-center justify-center shrink-0">
                                        <PackageCheck className="w-4 h-4 sm:w-5 sm:h-5" />
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <span className="text-[11px] sm:text-sm text-slate-600 block truncate">Siap Diambil</span>
                                        <span className="text-sm sm:text-base font-extrabold text-emerald-700 tabular-nums block mt-0.5">
                                            {readyCount} Nota
                                        </span>
                                    </div>
                                </button>
                            </div>
                        )}
                    </div>

                    {/* Strip Peringatan Operasional: 1 baris pill ringkas di HP agar tidak menumpuk & mendorong menu ke bawah */}
                    {userRole !== 'superuser' && (overdueCount > 0 || openComplaintsCount > 0 || (userRole === 'owner' && pendingLeaveCount > 0)) && (
                        <div className="flex items-center gap-2 overflow-x-auto no-scrollbar sm:flex-wrap sm:px-1">
                            {overdueCount > 0 && (
                                <button
                                    type="button"
                                    onClick={() => openWindow('process', 'overdue')}
                                    className="shrink-0 px-3.5 py-2 rounded-full sm:rounded-xl bg-red-600 hover:bg-red-700 text-white font-semibold text-xs sm:text-sm flex items-center gap-1.5 sm:gap-2 shadow-2xs transition"
                                >
                                    <Clock className="w-3.5 h-3.5 sm:w-4 sm:h-4 shrink-0" />
                                    <span className="sm:hidden">{overdueCount} Telat</span>
                                    <span className="hidden sm:inline">{overdueCount} Cucian Terlambat (Overdue), Cek Sekarang</span>
                                </button>
                            )}
                            {openComplaintsCount > 0 && userRole !== 'courier' && userRole !== 'production' && (
                                <button
                                    type="button"
                                    onClick={() => openWindow('pickup_pay', 'complaints')}
                                    className="shrink-0 px-3.5 py-2 rounded-full sm:rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-800 border border-rose-300 font-semibold text-xs sm:text-sm flex items-center gap-1.5 sm:gap-2 shadow-2xs transition"
                                >
                                    <MessageSquareWarning className="w-3.5 h-3.5 sm:w-4 sm:h-4 text-rose-600 shrink-0" />
                                    <span className="sm:hidden">{openComplaintsCount} Komplain</span>
                                    <span className="hidden sm:inline">{openComplaintsCount} Komplain atau Baju Hilang Aktif, Tindak Lanjuti</span>
                                </button>
                            )}
                            {userRole === 'owner' && pendingLeaveCount > 0 && (
                                <button
                                    type="button"
                                    onClick={() => openWindow('payroll', 'overview')}
                                    className="shrink-0 px-3.5 py-2 rounded-full sm:rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-300 font-semibold text-xs sm:text-sm flex items-center gap-1.5 sm:gap-2 shadow-2xs transition"
                                >
                                    <Users className="w-3.5 h-3.5 sm:w-4 sm:h-4 text-amber-600 shrink-0" />
                                    <span className="sm:hidden">{pendingLeaveCount} Izin ACC</span>
                                    <span className="hidden sm:inline">{pendingLeaveCount} Pengajuan Izin / Cuti Menunggu ACC</span>
                                </button>
                            )}
                        </div>
                    )}

                    {subscriptionNotice && subscriptionNotice.urgent && (
                        <div className="rounded-2xl border border-red-300 bg-red-50 text-red-900 px-4 py-3 flex flex-wrap items-center justify-between gap-3 shadow-2xs">
                            <div className="flex items-start gap-2.5 min-w-0 flex-1">
                                <CreditCard className="w-5 h-5 mt-0.5 shrink-0 text-red-600" />
                                <div className="min-w-0">
                                    <div className="font-semibold text-sm sm:text-base">{subscriptionNotice.title}</div>
                                    <div className="text-xs sm:text-sm opacity-90">{subscriptionNotice.text}</div>
                                </div>
                            </div>
                            {subscriptionNotice.cta && (
                                <button
                                    type="button"
                                    onClick={() => openWindow('billing')}
                                    className="max-sm:w-full px-4 py-2 rounded-xl font-semibold text-xs sm:text-sm text-white bg-red-600 hover:bg-red-700 transition"
                                >
                                    {subscriptionNotice.cta}
                                </button>
                            )}
                        </div>
                    )}

                    {/* Menu Aplikasi Dikelompokkan Berdasarkan Fungsi Agar Mudah Dipahami */}
                    <div className="space-y-3.5 sm:space-y-6 pb-6">
                        {APP_GROUPS.map((grp, grpIdx) => {
                            const groupApps = visibleApps.filter((a) => a.group === grp.key);
                            if (groupApps.length === 0) return null;

                            return (
                                <section key={grp.key} className={`space-y-3.5 max-sm:bg-white max-sm:rounded-2xl max-sm:border max-sm:border-slate-200 max-sm:p-3.5 ${grpIdx > 0 ? 'sm:border-t sm:border-slate-300/70 sm:pt-5' : ''}`}>
                                    <div className="flex flex-wrap items-baseline justify-between gap-2 sm:border-b border-slate-200/80 sm:pb-2 px-1">
                                        <h2 className="text-sm sm:text-base font-bold text-slate-800">
                                            {grp.title}
                                        </h2>
                                        <span className="hidden sm:inline text-sm text-slate-500">{grp.subtitle}</span>
                                    </div>

                                    <div className="grid grid-cols-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-x-1.5 gap-y-4 sm:gap-4">
                                        {groupApps.map((app) => {
                                            const Icon = app.icon;
                                            const badgeCount = app.badge ? app.badge(state) : 0;
                                            const isOpen = windows.some((w) => w.key === app.key);
                                            const hasOverdueChip = app.key === 'process' && overdueCount > 0;
                                            const hasComplaintChip = app.key === 'pickup_pay' && openComplaintsCount > 0;

                                            return (
                                                <button
                                                    key={app.key}
                                                    onClick={() => openWindow(app.key)}
                                                    className={`group relative transition-all flex flex-col items-center gap-1.5 text-center active:scale-95 sm:active:scale-100 sm:text-left sm:items-start sm:gap-3.5 sm:bg-white sm:hover:bg-slate-50/90 sm:rounded-2xl sm:p-5 sm:border sm:shadow-2xs sm:hover:shadow-md ${
                                                        isOpen ? 'sm:border-blue-700 sm:ring-2 sm:ring-blue-700/15' : 'sm:border-slate-300/80 sm:hover:border-slate-400'
                                                    }`}
                                                >
                                                    <div className="flex items-start justify-between sm:w-full gap-2 shrink-0">
                                                        <div
                                                            className={`relative w-14 h-14 sm:w-16 sm:h-16 rounded-2xl border flex items-center justify-center transition duration-200 group-hover:-translate-y-0.5 group-hover:scale-105 group-active:scale-90 ${app.iconBg}`}
                                                        >
                                                            <Icon className="w-7 h-7 sm:w-8 sm:h-8 drop-shadow-sm" strokeWidth={2} />
                                                            {badgeCount > 0 && (
                                                                <span
                                                                    className={`sm:hidden absolute -top-1.5 -right-1.5 min-w-[20px] h-5 px-1.5 rounded-full text-white font-bold text-[11px] flex items-center justify-center tabular-nums ring-2 ring-white ${
                                                                        hasOverdueChip || hasComplaintChip ? 'bg-red-600' : 'bg-blue-700'
                                                                    }`}
                                                                >
                                                                    {badgeCount}
                                                                </span>
                                                            )}
                                                        </div>

                                                        <div className="hidden sm:flex flex-col items-end gap-1">
                                                            {badgeCount > 0 && (
                                                                <span
                                                                    className={`min-w-[28px] h-[28px] px-2.5 rounded-lg text-white font-bold text-xs sm:text-sm flex items-center justify-center tabular-nums ${
                                                                        hasOverdueChip ? 'bg-red-600' : 'bg-blue-700'
                                                                    }`}
                                                                >
                                                                    {badgeCount}
                                                                </span>
                                                            )}
                                                            {hasOverdueChip && (
                                                                <span className="px-2.5 py-0.5 rounded-md bg-red-50 text-red-700 border border-red-200 text-xs font-bold">
                                                                    {overdueCount} Telat
                                                                </span>
                                                            )}
                                                            {hasComplaintChip && (
                                                                <span className="px-2.5 py-0.5 rounded-md bg-rose-50 text-rose-700 border border-rose-200 text-xs font-bold">
                                                                    {openComplaintsCount} Komplain
                                                                </span>
                                                            )}
                                                        </div>
                                                    </div>

                                                    <div className="min-w-0 w-full sm:flex-1">
                                                        <div className="flex items-center justify-between gap-2">
                                                            <div className="w-full text-[11px] leading-tight font-semibold line-clamp-2 sm:w-auto sm:text-lg sm:leading-snug sm:font-bold text-slate-900 group-hover:text-blue-700 transition">
                                                                {app.title}
                                                            </div>
                                                        </div>
                                                        <div className="hidden sm:block text-sm text-slate-600 mt-1 leading-relaxed">{app.desc}</div>
                                                    </div>
                                                </button>
                                            );
                                        })}
                                    </div>
                                </section>
                            );
                        })}

                        {subscriptionNotice && !subscriptionNotice.urgent && !noticeDismissed && (
                            <div className="rounded-2xl border border-amber-200 bg-amber-50/90 text-amber-900 px-4 py-3 flex items-center justify-between gap-3 shadow-2xs">
                                <div className="flex items-center gap-2.5 min-w-0 flex-1">
                                    <CreditCard className="w-4 h-4 shrink-0 text-amber-600" />
                                    <div className="min-w-0">
                                        <div className="font-semibold text-xs sm:text-sm truncate">{subscriptionNotice.title}</div>
                                        <div className="hidden sm:block text-xs opacity-90">{subscriptionNotice.text}</div>
                                    </div>
                                </div>
                                <div className="flex items-center gap-1.5 shrink-0">
                                    {subscriptionNotice.cta && (
                                        <button
                                            type="button"
                                            onClick={() => openWindow('billing')}
                                            className="px-3 py-1.5 rounded-lg font-semibold text-xs text-white bg-blue-700 hover:bg-blue-800 transition"
                                        >
                                            {subscriptionNotice.cta}
                                        </button>
                                    )}
                                    <button
                                        type="button"
                                        onClick={() => setNoticeDismissed(true)}
                                        aria-label="Tutup pengingat"
                                        className="p-1.5 rounded-lg text-amber-700/70 hover:bg-amber-100"
                                    >
                                        <X className="w-4 h-4" />
                                    </button>
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            </main>

            {/* JENDELA MODAL WINDOWS 11 (Di HP: full di atas bottom bar; di Desktop: jendela mengambang) */}
            {activeWindowObj && activeMeta && (
                <div
                    onClick={() => {
                        if (window.innerWidth >= 640) requestCloseWindow(activeWindowObj.key);
                    }}
                    className="fixed inset-x-0 top-0 bottom-[calc(4rem+env(safe-area-inset-bottom))] sm:inset-0 sm:bottom-15 z-40 bg-slate-900/35 flex items-center justify-center p-0 sm:p-4 lg:p-6 print:hidden"
                >
                    <div
                        onClick={(e) => e.stopPropagation()}
                        className={`window-panel bg-white shadow-[0_24px_60px_rgba(15,23,42,0.24)] border border-slate-300 max-sm:border-0 flex flex-col overflow-hidden transition-all max-sm:animate-[mobile-page-in_180ms_cubic-bezier(0.16,1,0.3,1)] ${
                            activeWindowObj.maximized
                                ? 'w-full h-full max-w-none max-h-none rounded-none'
                                : `w-full h-full sm:h-auto sm:w-[96vw] ${activeMeta.size || 'sm:max-w-6xl sm:min-h-[76vh]'} sm:max-h-[88vh] rounded-none sm:rounded-xl`
                        }`}
                    >
                        {/* Titlebar Asli Gaya Windows Desktop */}
                        <div className="h-14 sm:h-13 bg-white sm:bg-[#F3F4F6] border-b border-slate-200 sm:border-slate-300 pl-1 sm:pl-5 pr-0 flex items-center justify-between shrink-0 max-sm:shadow-sm">
                            <div className="flex min-w-0 items-center gap-1 sm:gap-3">
                                <button
                                    type="button"
                                    onClick={() => requestCloseWindow(activeWindowObj.key)}
                                    aria-label="Kembali"
                                    className="sm:hidden w-11 h-11 rounded-full flex items-center justify-center text-slate-800 active:bg-slate-100"
                                >
                                    <ArrowLeft className="w-5 h-5" />
                                </button>
                                <div className={`hidden sm:flex w-9 h-9 rounded-lg border items-center justify-center ${activeMeta.iconBg}`}>
                                    <activeMeta.icon className="w-5 h-5" strokeWidth={2} />
                                </div>
                                <span className="font-bold text-slate-900 text-base lg:text-lg truncate">{activeMeta.title}</span>
                                <span className="hidden sm:inline text-xs sm:text-sm text-slate-500">{activeMeta.desc}</span>
                            </div>

                            <div className="flex items-center h-full">
                                {activeWindowObj.key !== 'guide' && (
                                    <button
                                        onClick={() => openWindow('guide', activeWindowObj.key)}
                                        aria-label="Panduan"
                                        className="h-full px-3.5 text-slate-700 hover:bg-slate-200 text-xs sm:text-sm font-medium flex items-center gap-1.5 transition"
                                    >
                                        <HelpCircle className="w-5 h-5 sm:w-4 sm:h-4 text-blue-700" /> <span className="hidden sm:inline">Panduan</span>
                                    </button>
                                )}
                                <button
                                    onClick={() => toggleMinimize(activeWindowObj.key)}
                                    title="Tunda ke Taskbar"
                                    className="hidden sm:flex h-full w-12 items-center justify-center text-slate-600 hover:bg-slate-200 transition"
                                >
                                    <Minus className="w-4 h-4" />
                                </button>
                                <button
                                    onClick={() => toggleMaximize(activeWindowObj.key)}
                                    title="Perbesar / Normal"
                                    className="hidden sm:flex h-full w-12 items-center justify-center text-slate-600 hover:bg-slate-200 transition"
                                >
                                    <Maximize2 className="w-4 h-4" />
                                </button>
                                <button
                                    onClick={() => requestCloseWindow(activeWindowObj.key)}
                                    title="Tutup Jendela"
                                    className="hidden sm:flex h-full w-13 items-center justify-center text-slate-600 hover:bg-red-600 hover:text-white transition"
                                >
                                    <X className="w-4 h-4" />
                                </button>
                            </div>
                        </div>

                        {/* Body Jendela */}
                        <div
                            {...pullHandlers}
                            className="flex-1 overflow-y-auto p-3.5 sm:p-6 lg:p-8 bg-white select-text text-sm sm:text-[15px] lg:text-base text-slate-800"
                        >
                            {renderPullIndicator()}
                            {renderWindowBody(activeWindowObj.key)}
                        </div>

                        {/* Status Bar Footer Modal */}
                        <div className="hidden sm:flex h-9 bg-[#F3F4F6] border-t border-slate-200 px-5 text-xs text-slate-500 items-center justify-between shrink-0">
                            <span className="font-medium">KapanSaja Laundry · laundry.kapansaja.com</span>
                            <span>
                                {activeBranch && userRole !== 'superuser' ? `${activeBranch.name} · ` : ''}
                                Tekan Esc untuk menutup
                            </span>
                        </div>
                    </div>
                </div>
            )}

            {/* TASKBAR BAWAH WINDOWS 11 */}
            <footer className="hidden sm:flex h-15 px-4 sm:px-6 bg-[#F3F4F6] border-t border-slate-300 text-slate-800 items-center justify-between z-50 text-sm print:hidden shrink-0">
                <div className="flex min-w-0 items-center gap-2 sm:gap-3">
                    <a href="/" className="flex shrink-0 items-center gap-2 pr-1" title="KapanSaja Laundry">
                        <span className="w-9 h-9 rounded-lg bg-blue-700 text-white flex items-center justify-center font-bold text-xs">
                            KS
                        </span>
                        <span className="hidden xl:inline font-mono text-xs font-semibold text-slate-600">
                            laundry.kapansaja.com
                        </span>
                    </a>

                    {userRole !== 'superuser' && (state.branches || []).length > 0 && (
                        <div className="flex min-w-0 items-center gap-2 bg-white border border-slate-300 rounded-lg px-2 sm:px-3 py-1.5">
                            <Building2 className="hidden sm:block w-4 h-4 shrink-0 text-blue-700" />
                            <select
                                value={state.active_branch_id}
                                onChange={(e) => loadWorkspace(Number(e.target.value))}
                                className="min-w-0 max-w-[7.5rem] sm:max-w-none truncate bg-transparent font-semibold text-slate-800 outline-none cursor-pointer"
                            >
                                {state.branches.map((b) => (
                                    <option key={b.id} value={b.id}>
                                        {b.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}
                </div>

                {/* Jendela yang Sedang Aktif / Ditunda */}
                <div className="flex flex-1 min-w-0 items-center gap-1.5 overflow-x-auto px-2">
                    {windows.map((w) => {
                        const meta = DESKTOP_APPS.find((a) => a.key === w.key);
                        if (!meta) return null;
                        const Icon = meta.icon;
                        const isCurrent = !w.minimized && activeWinKey === w.key;
                        return (
                            <button
                                key={w.key}
                                onClick={() => {
                                    if (w.minimized) {
                                        toggleMinimize(w.key);
                                        setActiveWinKey(w.key);
                                    } else if (activeWinKey === w.key) {
                                        toggleMinimize(w.key);
                                    } else {
                                        setActiveWinKey(w.key);
                                    }
                                }}
                                className={`relative px-3.5 py-1.5 rounded-lg font-medium flex items-center gap-2 border transition ${
                                    isCurrent
                                        ? 'bg-white border-slate-300 text-blue-700 font-semibold shadow-2xs'
                                        : 'bg-slate-200/70 border-slate-300/70 text-slate-700 hover:bg-white'
                                }`}
                            >
                                <Icon className="w-5 h-5 text-blue-700" />
                                <span>{meta.title}</span>
                                <span
                                    className={`absolute bottom-0.5 left-1/2 -translate-x-1/2 h-[3px] rounded-full ${
                                        isCurrent ? 'w-5 bg-blue-700' : 'w-2 bg-slate-400'
                                    }`}
                                />
                            </button>
                        );
                    })}
                </div>

                {/* System Tray Kanan */}
                <div className="flex items-center gap-1.5 sm:gap-3 shrink-0">
                    {isDemo ? (
                        <>
                            <button
                                onClick={handleResetDemo}
                                title="Reset Demo"
                                className="px-2 sm:px-3 py-1.5 rounded-lg text-slate-700 hover:bg-slate-200 font-medium flex items-center gap-1"
                            >
                                <RotateCcw className="w-3.5 h-3.5" /> <span className="hidden sm:inline">Reset</span>
                            </button>
                            <a
                                href="/register"
                                className="px-2.5 sm:px-3.5 py-1.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold whitespace-nowrap"
                            >
                                Daftar Gratis
                            </a>
                        </>
                    ) : (
                        <form method="POST" action="/logout">
                            <input type="hidden" name="_token" value={document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''} />
                            <button
                                type="submit"
                                className="px-3 py-1.5 rounded-lg text-slate-700 hover:bg-red-50 hover:text-red-700 font-medium flex items-center gap-1"
                            >
                                <LogOut className="w-3.5 h-3.5" /> Keluar
                            </button>
                        </form>
                    )}

                    <div className="hidden sm:block text-right pl-3 border-l border-slate-300 leading-tight tabular-nums">
                        <div className="font-semibold text-slate-800 text-xs">{clock.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}</div>
                        <div className="text-[11px] text-slate-500">{clock.toLocaleDateString('id-ID', { day: '2-digit', month: '2-digit', year: 'numeric' })}</div>
                    </div>
                </div>
            </footer>

            {/* BOTTOM NAVIGATION BAR HP: navigasi cepat 1-tap ala aplikasi mobile */}
            <nav
                aria-label="Navigasi utama"
                className="sm:hidden shrink-0 z-50 bg-white/95 backdrop-blur-md border-t border-slate-200/90 px-1.5 pt-1.5 pb-[max(0.4rem,env(safe-area-inset-bottom))] flex items-stretch justify-around gap-1 shadow-[0_-4px_16px_rgba(15,23,42,0.05)] print:hidden"
            >
                <button
                    type="button"
                    onClick={handleMobileHome}
                    className={`relative flex-1 min-w-0 py-1 rounded-xl flex flex-col items-center justify-center gap-0.5 transition ${
                        !activeWindowObj && !mobileMenuOpen ? 'text-blue-700' : 'text-slate-500 active:bg-slate-100'
                    }`}
                >
                    <span
                        className={`px-3 py-0.5 rounded-full transition ${
                            !activeWindowObj && !mobileMenuOpen ? 'bg-blue-50' : ''
                        }`}
                    >
                        <Home className="w-5 h-5" strokeWidth={!activeWindowObj && !mobileMenuOpen ? 2.4 : 2} />
                    </span>
                    <span className={`text-[10px] leading-tight truncate ${!activeWindowObj && !mobileMenuOpen ? 'font-bold' : 'font-medium'}`}>
                        Beranda
                    </span>
                </button>

                {mobileBottomApps.map((app) => {
                    const Icon = app.icon;
                    const badgeCount = app.badge ? app.badge(state) : 0;
                    const isActive = activeWinKey === app.key && !activeWindowObj?.minimized && !mobileMenuOpen;
                    return (
                        <button
                            key={app.key}
                            type="button"
                            onClick={() => {
                                setMobileMenuOpen(false);
                                openWindow(app.key);
                            }}
                            className={`relative flex-1 min-w-0 py-1 rounded-xl flex flex-col items-center justify-center gap-0.5 transition ${
                                isActive ? 'text-blue-700' : 'text-slate-500 active:bg-slate-100'
                            }`}
                        >
                            <span className={`relative px-3 py-0.5 rounded-full transition ${isActive ? 'bg-blue-50' : ''}`}>
                                <Icon className="w-5 h-5" strokeWidth={isActive ? 2.4 : 2} />
                                {badgeCount > 0 && (
                                    <span className="absolute -top-1 right-1 min-w-[16px] h-4 px-1 rounded-full bg-red-600 text-white font-bold text-[9px] flex items-center justify-center tabular-nums ring-2 ring-white">
                                        {badgeCount > 99 ? '99+' : badgeCount}
                                    </span>
                                )}
                            </span>
                            <span className={`text-[10px] leading-tight truncate ${isActive ? 'font-bold' : 'font-medium'}`}>
                                {mobileTabShortLabel[app.key] || app.title}
                            </span>
                        </button>
                    );
                })}

                <button
                    type="button"
                    onClick={() => setMobileMenuOpen((v) => !v)}
                    className={`relative flex-1 min-w-0 py-1 rounded-xl flex flex-col items-center justify-center gap-0.5 transition ${
                        mobileMenuOpen ? 'text-blue-700' : 'text-slate-500 active:bg-slate-100'
                    }`}
                >
                    <span className={`px-3 py-0.5 rounded-full transition ${mobileMenuOpen ? 'bg-blue-50' : ''}`}>
                        <LayoutGrid className="w-5 h-5" strokeWidth={mobileMenuOpen ? 2.4 : 2} />
                    </span>
                    <span className={`text-[10px] leading-tight truncate ${mobileMenuOpen ? 'font-bold' : 'font-medium'}`}>Menu</span>
                </button>
            </nav>

            {/* BOTTOM SHEET MENU HP: launcher cepat semua fitur + aksi akun */}
            {mobileMenuOpen && (
                <div className="sm:hidden fixed inset-0 z-[75] flex flex-col justify-end print:hidden">
                    <div
                        className="absolute inset-0 bg-slate-900/45 backdrop-blur-[1px]"
                        onClick={() => setMobileMenuOpen(false)}
                    />
                    <div className="relative bg-white rounded-t-3xl shadow-2xl max-h-[82dvh] flex flex-col overflow-hidden animate-[mobile-sheet-up_220ms_cubic-bezier(0.16,1,0.3,1)] pb-[env(safe-area-inset-bottom)]">
                        <div className="pt-2.5 pb-1 flex justify-center shrink-0">
                            <span className="w-10 h-1 rounded-full bg-slate-300" />
                        </div>
                        <div className="px-5 py-3 border-b border-slate-100 flex items-center justify-between gap-3 shrink-0">
                            <div className="min-w-0">
                                <div className="font-bold text-slate-900 text-base truncate">
                                    {userRole === 'superuser' ? 'Control Panel Superuser' : state.tenant?.name}
                                </div>
                                <div className="text-xs text-slate-500 truncate capitalize">
                                    {state.user?.name} · {userRole}
                                    {activeBranch && userRole !== 'superuser' ? ` · ${activeBranch.name}` : ''}
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setMobileMenuOpen(false)}
                                aria-label="Tutup menu"
                                className="w-9 h-9 rounded-full bg-slate-100 text-slate-600 flex items-center justify-center active:bg-slate-200 shrink-0"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        <div className="overflow-y-auto px-4 py-4 space-y-4">
                            <div>
                                <div className="text-[11px] font-bold uppercase tracking-wider text-slate-400 px-1 mb-2.5">
                                    Semua Fitur
                                </div>
                                <div className="grid grid-cols-4 gap-x-2 gap-y-3.5">
                                    {visibleApps.map((app) => {
                                        const Icon = app.icon;
                                        const badgeCount = app.badge ? app.badge(state) : 0;
                                        return (
                                            <button
                                                key={app.key}
                                                type="button"
                                                onClick={() => {
                                                    setMobileMenuOpen(false);
                                                    openWindow(app.key);
                                                }}
                                                className="flex flex-col items-center gap-1.5 text-center active:scale-95 transition"
                                            >
                                                <div className={`relative w-12 h-12 rounded-2xl border flex items-center justify-center ${app.iconBg}`}>
                                                    <Icon className="w-6 h-6" strokeWidth={2} />
                                                    {badgeCount > 0 && (
                                                        <span className="absolute -top-1.5 -right-1.5 min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white font-bold text-[10px] flex items-center justify-center tabular-nums ring-2 ring-white">
                                                            {badgeCount}
                                                        </span>
                                                    )}
                                                </div>
                                                <span className="text-[11px] leading-tight font-semibold text-slate-700 line-clamp-2">
                                                    {app.title}
                                                </span>
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>

                            <div className="border-t border-slate-100 pt-3 space-y-1.5">
                                {userRole === 'owner' && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setMobileMenuOpen(false);
                                            openWindow('branches', 'profile');
                                        }}
                                        className="w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl bg-slate-50 active:bg-slate-100 text-left font-semibold text-sm text-slate-800"
                                    >
                                        <Globe className="w-4 h-4 text-blue-700" />
                                        <span className="flex-1">Atur Landing Page</span>
                                        <ChevronRight className="w-4 h-4 text-slate-400" />
                                    </button>
                                )}
                                {userRole === 'owner' && state.tenant?.slug && (
                                    <a
                                        href={`/l/${state.tenant.slug}`}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl bg-slate-50 active:bg-slate-100 font-semibold text-sm text-slate-800"
                                    >
                                        <ExternalLink className="w-4 h-4 text-blue-700" />
                                        <span className="flex-1">Lihat Web Toko</span>
                                        <ChevronRight className="w-4 h-4 text-slate-400" />
                                    </a>
                                )}
                                {isDemo ? (
                                    <div className="grid grid-cols-2 gap-2 pt-1">
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setMobileMenuOpen(false);
                                                handleResetDemo();
                                            }}
                                            className="flex items-center justify-center gap-2 px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white active:bg-slate-100 font-semibold text-sm text-slate-800"
                                        >
                                            <RotateCcw className="w-4 h-4 text-blue-700" /> Reset Demo
                                        </button>
                                        <a
                                            href="/register"
                                            className="flex items-center justify-center gap-2 px-3.5 py-2.5 rounded-xl bg-blue-700 active:bg-blue-800 font-semibold text-sm text-white"
                                        >
                                            <Store className="w-4 h-4" /> Daftar Gratis
                                        </a>
                                    </div>
                                ) : (
                                    <form method="POST" action="/logout">
                                        <input type="hidden" name="_token" value={document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''} />
                                        <button
                                            type="submit"
                                            className="w-full flex items-center justify-center gap-2 px-3.5 py-2.5 rounded-xl bg-red-50 active:bg-red-100 text-red-700 font-semibold text-sm"
                                        >
                                            <LogOut className="w-4 h-4" /> Keluar dari Akun
                                        </button>
                                    </form>
                                )}
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {toast && (
                <div
                    className={`fixed bottom-18 right-5 max-sm:bottom-20 max-sm:left-4 max-sm:right-4 z-[95] max-w-md px-4 py-3 rounded-xl shadow-lg font-medium text-xs sm:text-sm border print:hidden ${
                        toast.type === 'error'
                            ? 'bg-red-50 text-red-900 border-red-300'
                            : 'bg-slate-900 text-white border-slate-800'
                    }`}
                >
                    {toast.msg}
                </div>
            )}

            <ReceiptAndWaModal
                order={receiptOrder}
                tenant={state.tenant}
                branch={activeBranch}
                isDemo={isDemo}
                onClose={() => setReceiptOrder(null)}
            />
        </div>
    );
}
