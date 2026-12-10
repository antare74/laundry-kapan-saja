import React, { useState } from 'react';
import { createPortal } from 'react-dom';
import {
    Camera,
    Lock,
    ShieldCheck,
    MapPin,
    Calendar,
    Clock,
    ChevronLeft,
    ChevronRight,
    ChevronDown,
    Sparkles,
    Plus,
    Check,
    X,
    Printer,
    MessageCircle,
    Search,
    Users,
    Edit3,
    Trash2,
    Download,
    ArrowDownLeft,
    ArrowUpRight,
    Globe,
    Copy,
    ExternalLink,
    CreditCard,
} from 'lucide-react';
import { compressImageToWebP, formatPieces, formatRp, localDateStr } from '../services/dataAdapter';
import { GojekPinPicker } from '../components/GojekStyleMap';

const ID_WEEKDAYS_FULL = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const ID_WEEKDAYS_HEADER = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
const ID_MONTHS = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
];

const CALENDAR_EVENT_STYLES = {
    leave: { label: 'Cuti', pill: 'bg-amber-100 text-amber-900 border-l-4 border-amber-500' },
    permit: { label: 'Izin', pill: 'bg-orange-100 text-orange-900 border-l-4 border-orange-500' },
    sick: { label: 'Sakit', pill: 'bg-red-100 text-red-900 border-l-4 border-red-500' },
    day_off: { label: 'Tukar Libur', pill: 'bg-slate-200/80 text-slate-800 border-l-4 border-slate-500' },
    work: { label: 'Shift Khusus', pill: 'bg-blue-100 text-blue-900 border-l-4 border-blue-600' },
    routine_off: { label: 'Libur Rutin', pill: 'bg-slate-100 text-slate-600 border-l-4 border-slate-400' },
};

const ROLE_LABELS = {
    owner: 'Pemilik',
    admin_branch: 'Admin Cabang',
    cashier: 'Kasir',
    production: 'Produksi / Setrika',
    courier: 'Kurir Antar-Jemput',
};

function toYmd(dateObj) {
    const y = dateObj.getFullYear();
    const m = String(dateObj.getMonth() + 1).padStart(2, '0');
    const d = String(dateObj.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function parseYmd(ymd) {
    const [y, m, d] = String(ymd).slice(0, 10).split('-').map(Number);
    return new Date(y, (m || 1) - 1, d || 1);
}

function buildMonthGrid(year, month) {
    const firstOfMonth = new Date(year, month, 1);
    const monIndex = (firstOfMonth.getDay() + 6) % 7;
    const gridStart = new Date(year, month, 1 - monIndex);
    const totalDays = monIndex + new Date(year, month + 1, 0).getDate() > 35 ? 42 : 35;
    return Array.from({ length: totalDays }, (_, i) => new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + i));
}

function buildWeekGrid(anchorDate) {
    const monIndex = (anchorDate.getDay() + 6) % 7;
    const weekStart = new Date(anchorDate.getFullYear(), anchorDate.getMonth(), anchorDate.getDate() - monIndex);
    return Array.from({ length: 7 }, (_, i) => new Date(weekStart.getFullYear(), weekStart.getMonth(), weekStart.getDate() + i));
}

export function StaffCalendarView({ state, service, notify, reload, lockStaffToSelf = false }) {
    const [calView, setCalView] = useState('month');
    const [cursorDate, setCursorDate] = useState(() => new Date());
    const [selectedDate, setSelectedDate] = useState(() => toYmd(new Date()));
    const [staffFilter, setStaffFilter] = useState('all');
    const [schedForm, setSchedForm] = useState({
        user_id: lockStaffToSelf ? state.user?.id || '' : state.staff?.[1]?.id || state.user?.id || '',
        schedule_date: toYmd(new Date()),
        type: 'leave',
        shift_label: 'Cuti Tahunan',
        notes: '',
    });

    const todayYmd = toYmd(new Date());
    const isOwner = state.user?.role === 'owner';

    const handleSelectDate = (ymd) => {
        setSelectedDate(ymd);
        setSchedForm((prev) => ({ ...prev, schedule_date: ymd }));
    };

    const handleNavCalendar = (step) => {
        setCursorDate((prev) => {
            if (calView === 'week') {
                return new Date(prev.getFullYear(), prev.getMonth(), prev.getDate() + step * 7);
            }
            return new Date(prev.getFullYear(), prev.getMonth() + step, 1);
        });
    };

    const handleGoToday = () => {
        const now = new Date();
        const ymd = toYmd(now);
        setCursorDate(now);
        setSelectedDate(ymd);
        setSchedForm((prev) => ({ ...prev, schedule_date: ymd }));
    };

    const getEventsForDate = (dateObj) => {
        const ymd = toYmd(dateObj);
        const weekdayName = ID_WEEKDAYS_FULL[dateObj.getDay()];
        const staffList = (state.staff || []).filter((st) =>
            staffFilter === 'all' ? st.is_active !== false : Number(st.id) === Number(staffFilter)
        );

        const explicitEvents = (state.schedules || [])
            .filter((sc) => sc.approval_status !== 'rejected')
            .filter((sc) => String(sc.schedule_date).slice(0, 10) === ymd)
            .filter((sc) => (staffFilter === 'all' ? true : Number(sc.user_id) === Number(staffFilter)))
            .map((sc) => ({
                id: `sched-${sc.id}`,
                scheduleId: sc.id,
                userId: sc.user_id,
                staffName: sc.user?.name || (state.staff || []).find((s) => Number(s.id) === Number(sc.user_id))?.name || 'Karyawan',
                type: sc.type,
                label: sc.shift_label,
                notes: sc.notes,
                approvalStatus: sc.approval_status || 'approved',
                isRoutine: false,
            }));

        const coveredUserIds = new Set(explicitEvents.map((ev) => Number(ev.userId)));
        const routineOffEvents = staffList
            .filter((st) => st.role !== 'owner' && !coveredUserIds.has(Number(st.id)) && (st.weekly_day_off || 'Minggu') === weekdayName)
            .map((st) => ({
                id: `routine-${st.id}-${ymd}`,
                userId: st.id,
                staffName: st.name,
                type: 'routine_off',
                label: 'Libur Rutin',
                notes: `Jatah libur mingguan setiap ${weekdayName}`,
                approvalStatus: 'approved',
                isRoutine: true,
            }));

        return [...explicitEvents, ...routineOffEvents];
    };

    const handleAddSchedule = async (e) => {
        e.preventDefault();
        try {
            const payload = {
                ...schedForm,
                user_id: lockStaffToSelf && !isOwner ? state.user?.id : schedForm.user_id,
                branch_id: state.active_branch_id,
            };
            const res = await service.storeSchedule(payload);
            notify(res.message);
            setSchedForm({ ...schedForm, notes: '' });
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleDeleteSchedule = async (ev) => {
        if (!ev?.scheduleId) return;
        if (!window.confirm(`Hapus jadwal "${ev.label}" milik ${ev.staffName}?`)) return;
        try {
            const res = await service.deleteSchedule(ev.scheduleId);
            notify(res.message);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const selObj = parseYmd(selectedDate);
    const selEvents = getEventsForDate(selObj);
    const selAttendances = (state.attendances || []).filter((a) => String(a.work_date).slice(0, 10) === selectedDate);
    const formattedSel = `${ID_WEEKDAYS_FULL[selObj.getDay()]}, ${selObj.getDate()} ${ID_MONTHS[selObj.getMonth()]} ${selObj.getFullYear()}`;

    return (
        <div className="space-y-4">
            {/* Toolbar Kalender ala Google Calendar */}
            <div className="flex flex-wrap items-center justify-between gap-3 bg-slate-50 border border-slate-200 rounded-xl px-4 py-3">
                <div className="flex flex-wrap items-center gap-2.5">
                    <button
                        type="button"
                        onClick={handleGoToday}
                        className="px-3.5 py-1.5 rounded-lg bg-white border border-slate-300 hover:bg-slate-100 text-slate-800 font-semibold text-sm transition"
                    >
                        Hari Ini
                    </button>
                    <div className="inline-flex items-center rounded-lg border border-slate-300 bg-white overflow-hidden">
                        <button
                            type="button"
                            onClick={() => handleNavCalendar(-1)}
                            aria-label="Sebelumnya"
                            className="p-2 hover:bg-slate-100 text-slate-700 transition"
                        >
                            <ChevronLeft className="w-4 h-4" />
                        </button>
                        <button
                            type="button"
                            onClick={() => handleNavCalendar(1)}
                            aria-label="Berikutnya"
                            className="p-2 hover:bg-slate-100 text-slate-700 border-l border-slate-200 transition"
                        >
                            <ChevronRight className="w-4 h-4" />
                        </button>
                    </div>
                    <h3 className="text-lg sm:text-xl font-bold text-slate-900 ml-1">
                        {ID_MONTHS[cursorDate.getMonth()]} {cursorDate.getFullYear()}
                    </h3>
                </div>

                <div className="flex flex-wrap items-center gap-2.5">
                    <select
                        value={staffFilter}
                        onChange={(e) => setStaffFilter(e.target.value)}
                        className="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-sm font-medium text-slate-700"
                    >
                        <option value="all">Semua Karyawan</option>
                        {(state.staff || [])
                            .filter((s) => s.role !== 'owner')
                            .map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name}
                                </option>
                            ))}
                    </select>

                    <div className="inline-flex rounded-lg bg-white p-1 border border-slate-300 text-xs sm:text-sm">
                        <button
                            type="button"
                            onClick={() => setCalView('month')}
                            className={`px-3 py-1 rounded-md font-semibold transition ${
                                calView === 'month' ? 'bg-blue-700 text-white' : 'text-slate-600 hover:bg-slate-100'
                            }`}
                        >
                            Bulan
                        </button>
                        <button
                            type="button"
                            onClick={() => setCalView('week')}
                            className={`px-3 py-1 rounded-md font-semibold transition ${
                                calView === 'week' ? 'bg-blue-700 text-white' : 'text-slate-600 hover:bg-slate-100'
                            }`}
                        >
                            Minggu
                        </button>
                    </div>
                </div>
            </div>

            <div className="grid lg:grid-cols-12 gap-4 items-start">
                {/* Grid Kalender Utama */}
                <div className="lg:col-span-8 space-y-2.5">
                    {calView === 'month' ? (
                        <div className="border border-slate-200 rounded-xl overflow-hidden bg-white">
                            <div className="grid grid-cols-7 bg-slate-50 border-b border-slate-200">
                                {ID_WEEKDAYS_HEADER.map((day) => (
                                    <div key={day} className="py-2.5 text-center text-xs font-bold uppercase tracking-wider text-slate-500 border-r last:border-r-0 border-slate-200">
                                        {day}
                                    </div>
                                ))}
                            </div>
                            <div className="grid grid-cols-7">
                                {buildMonthGrid(cursorDate.getFullYear(), cursorDate.getMonth()).map((dayObj) => {
                                    const ymd = toYmd(dayObj);
                                    const isCurrentMonth = dayObj.getMonth() === cursorDate.getMonth();
                                    const isToday = ymd === todayYmd;
                                    const isSelected = ymd === selectedDate;
                                    const events = getEventsForDate(dayObj);

                                    return (
                                        <div
                                            key={ymd}
                                            role="button"
                                            tabIndex={0}
                                            onClick={() => handleSelectDate(ymd)}
                                            onKeyDown={(e) => {
                                                if (e.key === 'Enter' || e.key === ' ') {
                                                    e.preventDefault();
                                                    handleSelectDate(ymd);
                                                }
                                            }}
                                            className={`group min-h-[92px] sm:min-h-[112px] p-1.5 border-r border-b border-slate-200 text-left flex flex-col gap-1 cursor-pointer transition ${
                                                isSelected
                                                    ? 'bg-blue-50/70 ring-2 ring-inset ring-blue-600'
                                                    : isCurrentMonth
                                                      ? 'bg-white hover:bg-slate-50'
                                                      : 'bg-slate-50/70 text-slate-400 hover:bg-slate-100/70'
                                            }`}
                                        >
                                            <div className="flex items-center justify-between px-0.5">
                                                <span
                                                    className={`w-7 h-7 rounded-full flex items-center justify-center text-xs sm:text-sm font-semibold tabular-nums ${
                                                        isToday
                                                            ? 'bg-blue-700 text-white'
                                                            : isSelected
                                                              ? 'text-blue-700 font-bold'
                                                              : isCurrentMonth
                                                                ? 'text-slate-800'
                                                                : 'text-slate-400'
                                                    }`}
                                                >
                                                    {dayObj.getDate()}
                                                </span>
                                                <span className="opacity-0 group-hover:opacity-100 text-blue-600 transition" title="Tambah jadwal pada tanggal ini">
                                                    <Plus className="w-3.5 h-3.5" />
                                                </span>
                                            </div>

                                            <div className="space-y-1 overflow-hidden">
                                                {events.slice(0, 3).map((ev) => {
                                                    const st = CALENDAR_EVENT_STYLES[ev.type] || CALENDAR_EVENT_STYLES.work;
                                                    return (
                                                        <div
                                                            key={ev.id}
                                                            className={`px-1.5 py-0.5 rounded text-xs font-medium truncate ${st.pill} ${ev.approvalStatus === 'pending' ? 'opacity-80 border-dashed' : ''}`}
                                                            title={`${ev.staffName}, ${ev.label}${ev.approvalStatus === 'pending' ? ' (Menunggu Persetujuan)' : ''}`}
                                                        >
                                                            <span className="font-semibold">{ev.staffName.split(' ')[0]}</span>
                                                            {' · '}
                                                            {ev.approvalStatus === 'pending' ? `[Menunggu] ${ev.label}` : ev.label}
                                                        </div>
                                                    );
                                                })}
                                                {events.length > 3 && (
                                                    <div className="text-xs font-semibold text-blue-700 px-1">
                                                        +{events.length - 3} lainnya
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    ) : (
                        <div className="border border-slate-200 rounded-xl overflow-hidden bg-white">
                            <div className="grid grid-cols-7 divide-x divide-slate-200">
                                {buildWeekGrid(cursorDate).map((dayObj) => {
                                    const ymd = toYmd(dayObj);
                                    const isToday = ymd === todayYmd;
                                    const isSelected = ymd === selectedDate;
                                    const events = getEventsForDate(dayObj);
                                    const dayAtt = (state.attendances || []).filter((a) => String(a.work_date).slice(0, 10) === ymd);

                                    return (
                                        <div
                                            key={ymd}
                                            onClick={() => handleSelectDate(ymd)}
                                            className={`min-h-[260px] flex flex-col cursor-pointer transition ${
                                                isSelected ? 'bg-blue-50/50' : 'bg-white hover:bg-slate-50/70'
                                            }`}
                                        >
                                            <div className={`p-2.5 text-center border-b border-slate-200 ${isSelected ? 'bg-blue-50' : 'bg-slate-50'}`}>
                                                <div className="text-xs font-bold uppercase text-slate-500">
                                                    {ID_WEEKDAYS_FULL[dayObj.getDay()].slice(0, 3)}
                                                </div>
                                                <div
                                                    className={`mt-1 mx-auto w-8 h-8 rounded-full flex items-center justify-center text-sm font-bold ${
                                                        isToday ? 'bg-blue-700 text-white' : isSelected ? 'text-blue-700 ring-2 ring-blue-600' : 'text-slate-900'
                                                    }`}
                                                >
                                                    {dayObj.getDate()}
                                                </div>
                                            </div>

                                            <div className="p-2 space-y-1.5 flex-1">
                                                {events.map((ev) => {
                                                    const st = CALENDAR_EVENT_STYLES[ev.type] || CALENDAR_EVENT_STYLES.work;
                                                    return (
                                                        <div key={ev.id} className={`p-1.5 rounded-md text-xs ${st.pill}`}>
                                                            <div className="font-bold truncate">{ev.staffName.split(' ')[0]}</div>
                                                            <div className="text-xs truncate">
                                                                {ev.approvalStatus === 'pending' ? `⏳ ${ev.label}` : ev.label}
                                                            </div>
                                                        </div>
                                                    );
                                                })}
                                                {dayAtt.map((a) => (
                                                    <div
                                                        key={`att-${a.id}`}
                                                        className="p-1.5 rounded-md bg-emerald-50 border-l-4 border-emerald-500 text-emerald-900 text-xs"
                                                    >
                                                        <div className="font-semibold truncate">{(a.user?.name || 'Staf').split(' ')[0]}</div>
                                                        <div>{a.clock_out_at || Number(a.worked_hours) > 0 ? `Hadir ${a.worked_hours}j` : 'Belum pulang'}</div>
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    )}

                    {/* Legenda Warna Event Kalender */}
                    <div className="flex flex-wrap items-center gap-3 px-1 text-xs text-slate-600">
                        {[
                            { label: 'Shift Khusus', cls: 'bg-blue-500' },
                            { label: 'Cuti', cls: 'bg-amber-500' },
                            { label: 'Izin', cls: 'bg-orange-500' },
                            { label: 'Sakit', cls: 'bg-red-500' },
                            { label: 'Tukar / Libur Rutin', cls: 'bg-slate-400' },
                            { label: 'Rekam Hadir', cls: 'bg-emerald-500' },
                        ].map((lg) => (
                            <span key={lg.label} className="inline-flex items-center gap-1.5">
                                <span className={`w-2.5 h-2.5 rounded-xs ${lg.cls}`} />
                                {lg.label}
                            </span>
                        ))}
                    </div>
                </div>

                {/* Sidebar Kanan: Detail Tanggal Terpilih & Form Quick Add / Ajukan Izin */}
                <div className="lg:col-span-4 space-y-4">
                    <div className="bg-white border border-slate-200 rounded-xl p-4 space-y-3">
                        <div>
                            <div className="text-xs font-semibold uppercase tracking-wider text-blue-700">Detail Tanggal</div>
                            <div className="text-base font-bold text-slate-900 mt-0.5">{formattedSel}</div>
                        </div>

                        {selEvents.length === 0 && selAttendances.length === 0 ? (
                            <div className="p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs sm:text-sm text-slate-500">
                                Semua karyawan masuk sesuai jadwal shift reguler cabang.
                            </div>
                        ) : (
                            <div className="space-y-2">
                                {selEvents.map((ev) => {
                                    const st = CALENDAR_EVENT_STYLES[ev.type] || CALENDAR_EVENT_STYLES.work;
                                    const canDeleteSched = !ev.isRoutine && ev.scheduleId && (isOwner || (Number(ev.userId) === Number(state.user?.id) && ev.approvalStatus === 'pending'));
                                    return (
                                        <div key={ev.id} className={`p-2.5 rounded-lg text-xs sm:text-sm ${st.pill}`}>
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="font-bold">{ev.staffName}</span>
                                                <div className="flex items-center gap-1.5">
                                                    {ev.approvalStatus === 'pending' && (
                                                        <span className="px-1.5 py-0.5 rounded bg-white text-amber-800 border border-amber-300 text-xs font-bold">
                                                            Menunggu ACC
                                                        </span>
                                                    )}
                                                    {canDeleteSched && (
                                                        <button
                                                            type="button"
                                                            onClick={() => handleDeleteSchedule(ev)}
                                                            title="Hapus jadwal ini"
                                                            className="p-1 rounded hover:bg-red-100 text-red-700 transition"
                                                        >
                                                            <Trash2 className="w-3.5 h-3.5" />
                                                        </button>
                                                    )}
                                                </div>
                                            </div>
                                            <div className="font-medium">{ev.label}</div>
                                            {ev.notes && <div className="text-xs opacity-80 mt-0.5">{ev.notes}</div>}
                                        </div>
                                    );
                                })}
                                {selAttendances.map((a) => (
                                    <div key={`sel-att-${a.id}`} className="p-2.5 rounded-lg bg-emerald-50 border-l-4 border-emerald-500 text-emerald-900 text-xs sm:text-sm">
                                        <div className="font-bold">{a.user?.name || 'Pegawai'}, Absen GPS ({a.gps_distance_meters}m)</div>
                                        <div className="text-xs">
                                            {a.clock_out_at || Number(a.worked_hours) > 0 ? `Kerja ${a.worked_hours} jam` : 'Belum pulang'}
                                            {Number(a.overtime_hours) > 0 ? ` (+${a.overtime_hours} jam lembur)` : ''}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    <form onSubmit={handleAddSchedule} className="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-3 text-sm">
                        <div className="font-semibold text-slate-800 flex items-center gap-2">
                            <Calendar className="w-4 h-4 text-blue-700" />
                            {isOwner ? 'Atur Cuti / Shift Tanggal Ini' : 'Ajukan Cuti / Izin / Sakit ke Owner'}
                        </div>
                        <div className="space-y-2.5">
                            {isOwner && !lockStaffToSelf ? (
                                <select
                                    required
                                    value={schedForm.user_id}
                                    onChange={(e) => setSchedForm({ ...schedForm, user_id: e.target.value })}
                                    className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-medium"
                                >
                                    {(state.staff || []).map((s) => (
                                        <option key={s.id} value={s.id}>{s.name}</option>
                                    ))}
                                </select>
                            ) : (
                                <div className="px-3 py-2 rounded-lg border border-slate-200 bg-white text-slate-700 font-semibold text-xs sm:text-sm">
                                    Pemohon: {state.user?.name}
                                </div>
                            )}

                            <input
                                type="date"
                                required
                                value={schedForm.schedule_date}
                                onChange={(e) => {
                                    setSchedForm({ ...schedForm, schedule_date: e.target.value });
                                    if (e.target.value) setSelectedDate(e.target.value);
                                }}
                                className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-medium"
                            />

                            <select
                                value={schedForm.type}
                                onChange={(e) => {
                                    const labels = {
                                        leave: 'Cuti Tahunan',
                                        permit: 'Izin Tidak Masuk',
                                        sick: 'Sakit',
                                        day_off: 'Tukar Libur Mingguan',
                                        work: 'Shift Masuk (08:00-17:00)',
                                    };
                                    setSchedForm({
                                        ...schedForm,
                                        type: e.target.value,
                                        shift_label: labels[e.target.value] || 'Shift Kerja',
                                    });
                                }}
                                className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-medium"
                            >
                                <option value="leave">Cuti</option>
                                <option value="permit">Izin Tidak Masuk</option>
                                <option value="sick">Sakit</option>
                                <option value="day_off">Tukar Libur Mingguan</option>
                                <option value="work">Jadwal Shift Masuk</option>
                            </select>

                            <input
                                placeholder="Alasan / Keterangan (opsional)"
                                value={schedForm.notes}
                                onChange={(e) => setSchedForm({ ...schedForm, notes: e.target.value })}
                                className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white"
                            />
                        </div>
                        <button type="submit" className="w-full py-2.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold">
                            {isOwner ? 'Simpan ke Kalender' : 'Ajukan ke Owner (Perlu ACC)'}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    );
}

export function AttendanceWindow({ state, service, notify, reload }) {
    const [tab, setTab] = useState('gps');
    const [locating, setLocating] = useState(false);

    const activeBranch = (state.branches || []).find((b) => b.id === state.active_branch_id);
    const maxRadius = activeBranch?.gps_radius_meters || 300;
    const isOwner = state.user?.role === 'owner';

    const getDevicePosition = () =>
        new Promise((resolve, reject) => {
            if (!navigator.geolocation) {
                reject(new Error('Perangkat ini tidak mendukung GPS. Gunakan HP atau browser lain.'));
                return;
            }
            navigator.geolocation.getCurrentPosition(
                (pos) => resolve(pos.coords),
                () => reject(new Error('Lokasi tidak terbaca. Izinkan akses lokasi di browser, lalu coba lagi.')),
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
            );
        });

    const handleClock = async () => {
        setLocating(true);
        try {
            const coords = await getDevicePosition();
            const res = await service.clockAttendance({
                branch_id: state.active_branch_id,
                latitude: coords.latitude,
                longitude: coords.longitude,
            });
            notify(res.message);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        } finally {
            setLocating(false);
        }
    };

    const myRequests = (state.schedules || []).filter((sc) =>
        isOwner ? sc.approval_status === 'pending' : Number(sc.user_id) === Number(state.user?.id)
    );

    return (
        <div className="space-y-5">
            {/* Sub-Tab Navigation */}
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3.5">
                <div className="flex w-full sm:w-auto overflow-x-auto no-scrollbar rounded-xl bg-slate-100 p-1.5 border border-slate-200 text-xs sm:text-base gap-1">
                    <button
                        onClick={() => setTab('gps')}
                        className={`whitespace-nowrap shrink-0 px-3.5 sm:px-4 py-2 rounded-lg font-medium transition ${
                            tab === 'gps' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'
                        }`}
                    >
                        Absensi GPS ({maxRadius}m)
                    </button>
                    <button
                        onClick={() => setTab('calendar')}
                        className={`whitespace-nowrap shrink-0 px-3.5 sm:px-4 py-2 rounded-lg font-medium transition ${
                            tab === 'calendar' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'
                        }`}
                    >
                        Kalender & Cuti/Izin
                    </button>
                </div>

                <span className="hidden sm:inline-flex items-center gap-1.5 text-xs text-slate-500">
                    <MapPin className="w-3.5 h-3.5 text-blue-700" />
                    Radius GPS maks. {maxRadius}m
                </span>
            </div>

            {tab === 'gps' ? (
                <div className="space-y-4">
                    {/* Kartu Absen Cepat */}
                    <div className="bg-white sm:bg-slate-50 border border-slate-200 rounded-2xl p-4 sm:p-5 space-y-3.5 shadow-2xs">
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div className="space-y-1">
                                <div className="font-bold text-slate-900 text-base sm:text-lg">
                                    {state.user?.name}
                                </div>
                                <div className="flex flex-wrap items-center gap-1.5 text-xs text-slate-600">
                                    <span className="px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 font-semibold">
                                        Shift {state.user?.shift_start || '08:00'} – {state.user?.shift_end || '17:00'}
                                    </span>
                                    <span className="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-medium">
                                        Libur: {state.user?.weekly_day_off || 'Minggu'}
                                    </span>
                                    <span className="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-medium">
                                        Radius {maxRadius}m
                                    </span>
                                </div>
                            </div>

                            <button
                                onClick={handleClock}
                                disabled={locating}
                                className="w-full sm:w-auto px-5 py-3.5 sm:py-3 rounded-xl bg-blue-700 hover:bg-blue-800 disabled:bg-slate-400 text-white font-bold text-sm sm:text-base flex items-center justify-center gap-2 shadow-md transition"
                            >
                                <Camera className="w-4 h-4" /> {locating ? 'Membaca GPS...' : 'Absen Masuk / Pulang'}
                            </button>
                        </div>

                        {!activeBranch?.latitude && (
                            <div className="rounded-xl bg-amber-50 border border-amber-200 px-3 py-2 text-xs font-medium text-amber-800">
                                Titik GPS cabang belum diatur. Owner dapat mengaturnya di menu Cabang &amp; Harga → Set GPS.
                            </div>
                        )}
                    </div>

                    {/* Riwayat Kehadiran Ringkas */}
                    <div className="space-y-2.5">
                        <div className="flex items-center justify-between px-1">
                            <span className="font-bold text-slate-800 text-sm sm:text-base">Riwayat Absensi</span>
                            <span className="text-xs text-slate-500">{(state.attendances || []).length} catatan</span>
                        </div>
                        <div className="space-y-2">
                            {(state.attendances || []).length === 0 ? (
                                <div className="p-6 text-center rounded-xl border border-dashed border-slate-300 bg-slate-50 text-xs sm:text-sm text-slate-500">
                                    Belum ada catatan absensi.
                                </div>
                            ) : (
                                (state.attendances || []).map((a) => (
                                    <div key={a.id} className="p-3.5 sm:p-4 rounded-xl border border-slate-200 bg-white space-y-2 shadow-2xs">
                                        <div className="flex items-center justify-between gap-2">
                                            <div className="min-w-0">
                                                <div className="font-bold text-slate-900 text-sm sm:text-base truncate">{a.user?.name || 'Pegawai'}</div>
                                                <div className="text-xs text-slate-500 font-mono">{String(a.work_date).slice(0, 10)}</div>
                                            </div>
                                            <span
                                                className={`shrink-0 px-2.5 py-1 rounded-lg text-[11px] sm:text-xs font-bold border ${
                                                    a.status === 'late'
                                                        ? 'bg-amber-50 text-amber-800 border-amber-200'
                                                        : a.status === 'absent'
                                                          ? 'bg-red-50 text-red-700 border-red-200'
                                                          : 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                                }`}
                                            >
                                                {a.status === 'late'
                                                    ? `Telat ${a.late_minutes || 0}m`
                                                    : a.status === 'absent'
                                                      ? 'Tidak Hadir'
                                                      : 'Tepat Waktu'}
                                            </span>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-1.5 text-xs text-slate-600">
                                            <span className="px-2 py-0.5 rounded-md bg-slate-100 font-medium">
                                                Masuk: {a.clock_in_at ? new Date(a.clock_in_at).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : '-'}
                                            </span>
                                            <span className="px-2 py-0.5 rounded-md bg-slate-100 font-medium">
                                                Pulang: {a.clock_out_at ? new Date(a.clock_out_at).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : 'Belum'}
                                            </span>
                                            <span className="px-2 py-0.5 rounded-md bg-slate-100 font-medium">
                                                {a.clock_out_at || Number(a.worked_hours) > 0 ? `${a.worked_hours} jam` : 'Aktif'}
                                                {Number(a.overtime_hours) > 0 ? ` (+${a.overtime_hours}j lembur)` : ''}
                                            </span>
                                            <span className="px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 font-medium">
                                                {a.gps_distance_meters}m
                                            </span>
                                        </div>
                                    </div>
                                ))
                            )}
                        </div>
                    </div>
                </div>
            ) : (
                <div className="space-y-5">
                    <StaffCalendarView state={state} service={service} notify={notify} reload={reload} lockStaffToSelf={!isOwner} />

                    {myRequests.length > 0 && (
                        <div className="border border-slate-200 rounded-xl overflow-hidden bg-white">
                            <div className="px-4 py-3 bg-slate-50 border-b border-slate-200 font-semibold text-slate-800 text-sm">
                                {isOwner ? 'Pengajuan Cuti / Izin Menunggu ACC Owner' : 'Riwayat Pengajuan Cuti / Izin Saya'}
                            </div>
                            <div className="divide-y divide-slate-100 text-sm">
                                {myRequests.map((sc) => (
                                    <div key={sc.id} className="p-3.5 flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <span className="font-mono font-semibold text-slate-900 mr-2">{String(sc.schedule_date).slice(0, 10)}</span>
                                            <span className="font-semibold text-slate-800">{sc.shift_label}</span>
                                            {sc.notes && <span className="text-slate-500 ml-2">{sc.notes}</span>}
                                        </div>
                                        <span
                                            className={`px-2.5 py-0.5 rounded-full text-xs font-bold border ${
                                                sc.approval_status === 'approved'
                                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                    : sc.approval_status === 'rejected'
                                                      ? 'bg-red-50 text-red-700 border-red-200'
                                                      : 'bg-amber-50 text-amber-800 border-amber-200'
                                            }`}
                                        >
                                            {sc.approval_status === 'approved' ? 'Disetujui' : sc.approval_status === 'rejected' ? 'Ditolak' : 'Menunggu ACC'}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}

const EXPENSE_CATEGORY_LABELS = {
    gas_listrik: 'Energi',
    deterjen_parfum: 'Bahan Cuci',
    plastik_packing: 'Packing',
    servis_mesin: 'Servis Mesin',
    operasional: 'Operasional',
    ganti_rugi_klaim: 'Ganti Rugi Klaim',
};

const EXPENSE_PRESETS = [
    { category: 'gas_listrik', title: 'Isi Tabung Gas LPG 12 Kg Pengering', amount: 215000, detergent_added_ml: 0 },
    { category: 'gas_listrik', title: 'Isi Tabung Gas LPG 3 Kg', amount: 22000, detergent_added_ml: 0 },
    { category: 'gas_listrik', title: 'Beli Token Listrik PLN / Tagihan Air', amount: 200000, detergent_added_ml: 0 },
    { category: 'deterjen_parfum', title: 'Beli Deterjen Cair Laundry 5 Liter', amount: 75000, detergent_added_ml: 5000 },
    { category: 'deterjen_parfum', title: 'Beli Parfum Laundry 5 Liter', amount: 135000, detergent_added_ml: 0 },
    { category: 'plastik_packing', title: 'Beli Plastik Packing, Hanger & Lakban', amount: 55000, detergent_added_ml: 0 },
    { category: 'operasional', title: 'Bensin Motor Kurir Antar-Jemput', amount: 30000, detergent_added_ml: 0 },
    { category: 'servis_mesin', title: 'Servis & Perawatan Mesin Cuci / Dryer', amount: 150000, detergent_added_ml: 0 },
];

export function ShiftExpenseWindow({ state, service, notify, reload }) {
    const canManageExpenses = ['owner', 'admin_branch'].includes(state.user?.role);
    const [tab, setTab] = useState('expense');
    const [editingExpId, setEditingExpId] = useState(null);
    const [exp, setExp] = useState({
        category: 'gas_listrik',
        title: '',
        amount: '',
        detergent_added_ml: 0,
        expense_date: localDateStr(),
        paid_from_drawer: true,
    });
    const [blindCash, setBlindCash] = useState('');
    const [nextOpening, setNextOpening] = useState(200000);

    const resetExpForm = () => {
        setEditingExpId(null);
        setExp({
            category: 'gas_listrik',
            title: '',
            amount: '',
            detergent_added_ml: 0,
            expense_date: localDateStr(),
            paid_from_drawer: true,
        });
    };

    const handleExpense = async (e) => {
        e.preventDefault();
        try {
            const payload = {
                category: exp.category,
                title: exp.title,
                amount: Number(exp.amount),
                detergent_added_ml: Number(exp.detergent_added_ml || 0),
                expense_date: exp.expense_date,
                paid_from_drawer: Boolean(exp.paid_from_drawer),
                branch_id: state.active_branch_id,
            };
            const res = editingExpId
                ? await service.updateExpense(editingExpId, payload)
                : await service.storeExpense(payload);
            notify(res.message);
            resetExpForm();
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleEditExpense = (item) => {
        setEditingExpId(item.id);
        setExp({
            category: item.category || 'operasional',
            title: item.title || '',
            amount: Number(item.amount || 0),
            detergent_added_ml: Number(item.detergent_added_ml || 0),
            expense_date: item.expense_date ? String(item.expense_date).slice(0, 10) : localDateStr(),
            paid_from_drawer: false,
        });
    };

    const handleDeleteExpense = async (item) => {
        if (!window.confirm(`Hapus pengeluaran "${item.title}" sebesar ${formatRp(item.amount)}?`)) return;
        try {
            const res = await service.deleteExpense(item.id);
            notify(res.message);
            if (editingExpId === item.id) {
                resetExpForm();
            }
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleBlindClose = async (e) => {
        e.preventDefault();
        try {
            const res = await service.closeBlindShift({
                branch_id: state.active_branch_id,
                actual_counted_cash: Number(blindCash),
                next_opening_cash: Number(nextOpening),
            });
            notify(res.message);
            setBlindCash('');
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    return (
        <div className="space-y-5">
            <div className="flex w-full sm:w-auto overflow-x-auto no-scrollbar rounded-xl bg-slate-100 p-1.5 border border-slate-200 text-xs sm:text-base gap-1">
                <button
                    onClick={() => setTab('expense')}
                    className={`whitespace-nowrap shrink-0 px-3.5 sm:px-4 py-2 rounded-lg font-medium transition ${
                        tab === 'expense' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'
                    }`}
                >
                    Biaya Operasional
                </button>
                <button
                    onClick={() => setTab('shift')}
                    className={`whitespace-nowrap shrink-0 px-3.5 sm:px-4 py-2 rounded-lg font-medium transition ${
                        tab === 'shift' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'
                    }`}
                >
                    Tutup Laci Kasir (Shift)
                </button>
            </div>

            {tab === 'expense' ? (
                <div className="space-y-5">
                    {/* Preset Klik Cepat Biaya Operasional Laundry */}
                    <div className="space-y-2.5">
                        <div className="text-sm font-semibold text-slate-600 uppercase tracking-wider">
                            Pilih Cepat Pengeluaran Rutin Laundry (Klik untuk isi form):
                        </div>
                        <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
                            {EXPENSE_PRESETS.map((pr, idx) => (
                                <button
                                    key={idx}
                                    type="button"
                                    onClick={() =>
                                        setExp({
                                            ...exp,
                                            category: pr.category,
                                            title: pr.title,
                                            amount: pr.amount,
                                            detergent_added_ml: pr.detergent_added_ml,
                                        })
                                    }
                                    className="p-3.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-blue-50/50 hover:border-blue-400 text-left transition"
                                >
                                    <div className="font-semibold text-slate-800 line-clamp-1">{pr.title}</div>
                                    <div className="text-blue-700 font-mono font-semibold mt-1">{formatRp(pr.amount)}</div>
                                </button>
                            ))}
                        </div>
                    </div>

                    <form onSubmit={handleExpense} className="bg-slate-50 border border-slate-200 rounded-xl p-5 space-y-4 text-sm sm:text-base">
                        <div className="flex items-center justify-between">
                            <span className="font-bold text-slate-900">
                                {editingExpId ? `Edit Pengeluaran: ${exp.title}` : 'Catat Pengeluaran Operasional Baru'}
                            </span>
                            {editingExpId && (
                                <button type="button" onClick={resetExpForm} className="text-xs sm:text-sm font-semibold text-slate-500 hover:text-slate-800">
                                    Batal Edit
                                </button>
                            )}
                        </div>
                        <div className="grid sm:grid-cols-3 gap-3.5">
                            <select
                                value={exp.category}
                                onChange={(e) => setExp({ ...exp, category: e.target.value })}
                                className="px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white font-medium"
                            >
                                <option value="gas_listrik">Energi: Gas LPG, Listrik & Air</option>
                                <option value="deterjen_parfum">Bahan Cuci: Sabun, Parfum & Kimia</option>
                                <option value="plastik_packing">Packing: Plastik, Hanger & Nota</option>
                                <option value="servis_mesin">Perawatan & Servis Mesin</option>
                                <option value="operasional">Operasional Ruko & Bensin Kurir</option>
                                <option value="ganti_rugi_klaim">Komplain & Ganti Rugi Pelanggan</option>
                            </select>

                            <input
                                required
                                placeholder="Nama pengeluaran (beli apa?)"
                                value={exp.title}
                                onChange={(e) => setExp({ ...exp, title: e.target.value })}
                                className="px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white"
                            />

                            <input
                                type="number"
                                required
                                min="500"
                                placeholder="Nominal Biaya (Rp)"
                                value={exp.amount}
                                onChange={(e) => setExp({ ...exp, amount: e.target.value })}
                                className="px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white font-semibold"
                            />
                            {editingExpId && (
                                <>
                                    <div>
                                        <label className="block text-xs text-slate-500 mb-1">Tanggal Pengeluaran</label>
                                        <input
                                            type="date"
                                            value={exp.expense_date}
                                            onChange={(e) => setExp({ ...exp, expense_date: e.target.value })}
                                            className="w-full px-3.5 py-2 rounded-lg border border-slate-300 bg-white"
                                        />
                                    </div>
                                    <div>
                                        <label className="block text-xs text-slate-500 mb-1">Penambahan Stok Deterjen (ml)</label>
                                        <input
                                            type="number"
                                            min="0"
                                            value={exp.detergent_added_ml}
                                            onChange={(e) => setExp({ ...exp, detergent_added_ml: e.target.value })}
                                            className="w-full px-3.5 py-2 rounded-lg border border-slate-300 bg-white"
                                        />
                                    </div>
                                </>
                            )}
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                            {!editingExpId ? (
                                <label className="flex items-center gap-2 text-sm text-slate-700 font-medium">
                                    <input
                                        type="checkbox"
                                        checked={exp.paid_from_drawer}
                                        onChange={(e) => setExp({ ...exp, paid_from_drawer: e.target.checked })}
                                    />
                                    Uang diambil dari Laci Kasir (Jika tidak dicentang = dibayar dari Rekening Owner)
                                </label>
                            ) : (
                                <span className="text-xs text-slate-500">Perubahan nominal di sini memperbarui laporan biaya cabang.</span>
                            )}

                            <div className="flex items-center gap-2">
                                {editingExpId && (
                                    <button type="button" onClick={resetExpForm} className="px-4 py-2.5 rounded-lg border border-slate-300 bg-white text-slate-700 font-medium text-sm">
                                        Batal
                                    </button>
                                )}
                                <button type="submit" className="px-5 py-2.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold text-sm sm:text-base">
                                    {editingExpId ? 'Simpan Perubahan' : 'Catat Biaya Operasional'}
                                </button>
                            </div>
                        </div>
                    </form>

                    {/* Daftar Riwayat Biaya Operasional */}
                    <div className="border border-slate-200 rounded-xl overflow-hidden">
                        <div className="px-5 py-3.5 bg-slate-50 border-b border-slate-200 font-semibold text-slate-800 text-base">
                            Riwayat Pengeluaran Operasional Cabang
                        </div>
                        <div className="divide-y divide-slate-200 text-sm sm:text-base">
                            {(state.expenses || []).map((e) => (
                                <div key={e.id} className="p-4 flex flex-wrap justify-between items-center gap-3 bg-white">
                                    <div>
                                        <div className="font-semibold text-slate-800">{e.title}</div>
                                        <div className="text-sm text-slate-500">
                                            Kategori: {EXPENSE_CATEGORY_LABELS[e.category] || e.category}, Tanggal: {String(e.expense_date || '').slice(0, 10)}
                                            {Number(e.detergent_added_ml || 0) > 0 ? ` (+${e.detergent_added_ml}ml deterjen)` : ''}
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-2.5">
                                        <span className="font-semibold text-red-600 tabular-nums mr-1">- {formatRp(e.amount)}</span>
                                        {canManageExpenses && (
                                        <>
                                        <button
                                            type="button"
                                            onClick={() => handleEditExpense(e)}
                                            className="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold inline-flex items-center gap-1"
                                        >
                                            <Edit3 className="w-3.5 h-3.5" /> Edit
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => handleDeleteExpense(e)}
                                            className="px-2.5 py-1.5 rounded-lg border border-red-200 bg-white hover:bg-red-50 text-red-700 text-xs font-semibold inline-flex items-center gap-1"
                                        >
                                            <Trash2 className="w-3.5 h-3.5" /> Hapus
                                        </button>
                                        </>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            ) : (
                <form onSubmit={handleBlindClose} className="bg-slate-50 border border-slate-200 rounded-xl p-6 space-y-4 text-sm sm:text-base">
                    <div className="flex items-center gap-2 text-slate-800 font-semibold text-lg">
                        <Lock className="w-5 h-5 text-blue-700" /> Tutup Shift & Hitung Uang Tunai Laci
                    </div>
                    <p className="text-sm text-slate-500">
                        Hitung seluruh uang tunai yang ada di laci saat ini lalu ketik nominalnya. Sistem akan mencocokkan otomatis dengan uang masuk tunai dikurangi belanja dari laci.
                    </p>
                    <div className="grid sm:grid-cols-2 gap-4">
                        <div>
                            <label className="block text-sm font-medium text-slate-600 mb-1.5">Uang Tunai Fisik di Laci (Rp) *</label>
                            <input type="number" required min="0" placeholder="Contoh: 268000" value={blindCash} onChange={(e) => setBlindCash(e.target.value)} className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white font-semibold" />
                        </div>
                        <div>
                            <label className="block text-sm font-medium text-slate-600 mb-1.5">Modal Laci Shift Berikutnya (Rp)</label>
                            <input type="number" required min="0" value={nextOpening} onChange={(e) => setNextOpening(e.target.value)} className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white" />
                        </div>
                    </div>
                    <button type="submit" className="px-5 py-2.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold text-sm sm:text-base">
                        Simpan & Tutup Shift
                    </button>
                </form>
            )}
        </div>
    );
}

/**
 * TALENTA-LITE HR & MANAJEMEN KARYAWAN (Direktori Staf, Approval Cuti, Kalender/Koreksi Absen, Kasbon, Rekap & Slip Gaji)
 */
const HR_ROLE_LABELS = {
    owner: 'Pemilik',
    admin_branch: 'Admin Cabang',
    cashier: 'Kasir',
    production: 'Cuci & Setrika',
    courier: 'Kurir Antar-Jemput',
};

function makeEmptyStaffForm(branchId) {
    return {
        name: '',
        email: '',
        password: 'password',
        phone: '',
        role: 'cashier',
        branch_id: branchId || '',
        base_salary: 1500000,
        daily_meal_allowance: 25000,
        overtime_rate_per_hour: 10000,
        courier_commission_per_trip: 3000,
        late_penalty_per_occurrence: 0,
        shift_start: '08:00',
        shift_end: '17:00',
        weekly_day_off: 'Minggu',
        join_date: localDateStr(),
        is_active: true,
    };
}

function normalizeWaPhone(rawPhone) {
    const digits = String(rawPhone || '').replace(/\D/g, '');
    if (!digits) {
        return '';
    }
    if (digits.startsWith('0')) {
        return `62${digits.slice(1)}`;
    }
    if (digits.startsWith('8')) {
        return `62${digits}`;
    }
    return digits;
}

export function PayrollHrWindow({ state, service, notify, reload, initialTab }) {
    const todayStr = localDateStr();
    const [tab, setTab] = useState(initialTab || 'overview');
    const [period, setPeriod] = useState(todayStr.slice(0, 7));

    // Filter & Form Direktori Karyawan
    const [staffSearch, setStaffSearch] = useState('');
    const [staffStatusFilter, setStaffStatusFilter] = useState('active');
    const [showStaffForm, setShowStaffForm] = useState(false);
    const [editingStaffId, setEditingStaffId] = useState(null);
    const [staffForm, setStaffForm] = useState(() => makeEmptyStaffForm(state.active_branch_id));

    // Form Koreksi Absensi Manual (Owner)
    const [attForm, setAttForm] = useState({
        user_id: '',
        work_date: todayStr,
        status: 'present',
        worked_hours: 8,
        overtime_hours: 0,
        late_minutes: 0,
        selfie_note: '',
    });

    // Form Kasbon & Cicilan
    const [editingLoanId, setEditingLoanId] = useState(null);
    const [loanForm, setLoanForm] = useState({ user_id: '', amount: 100000, remaining_amount: 100000, monthly_installment: 50000, reason: '' });
    const [installmentInputs, setInstallmentInputs] = useState({});

    // Modal Slip Gaji Printable
    const [slipPayroll, setSlipPayroll] = useState(null);

    React.useEffect(() => {
        if (initialTab) {
            setTab(initialTab);
        }
    }, [initialTab]);

    const allStaff = (state.staff || []).filter((s) => s.role !== 'owner');
    const activeStaff = allStaff.filter((s) => s.is_active !== false);
    const pendingSchedules = (state.schedules || []).filter((sc) => sc.approval_status === 'pending');
    const activeLoans = (state.loans || []).filter((l) => !l.is_settled);
    const totalActiveLoanDebt = activeLoans.reduce((acc, l) => acc + Number(l.remaining_amount || 0), 0);
    const todayAttendances = (state.attendances || []).filter((a) => String(a.work_date).slice(0, 10) === todayStr);
    const presentTodayCount = todayAttendances.filter((a) => a.status !== 'absent').length;
    const lateTodayCount = todayAttendances.filter((a) => Number(a.late_minutes || 0) > 0 || a.status === 'late').length;

    const getBranchName = (branchId) => {
        const b = (state.branches || []).find((br) => Number(br.id) === Number(branchId));
        return b ? b.name : 'Cabang Utama';
    };

    const filteredStaff = allStaff.filter((st) => {
        const isAct = st.is_active !== false;
        if (staffStatusFilter === 'active' && !isAct) return false;
        if (staffStatusFilter === 'inactive' && isAct) return false;
        const q = staffSearch.trim().toLowerCase();
        if (!q) return true;
        return (
            String(st.name || '').toLowerCase().includes(q) ||
            String(st.phone || '').toLowerCase().includes(q) ||
            String(HR_ROLE_LABELS[st.role] || st.role || '').toLowerCase().includes(q)
        );
    });

    const handleApproval = async (scheduleId, approvalStatus) => {
        try {
            const res = await service.approveSchedule(scheduleId, { approval_status: approvalStatus });
            notify(res.message);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleOpenNewStaffForm = () => {
        setEditingStaffId(null);
        setStaffForm(makeEmptyStaffForm(state.active_branch_id));
        setShowStaffForm(true);
    };

    const handleOpenEditStaffForm = (st) => {
        setEditingStaffId(st.id);
        setStaffForm({
            name: st.name || '',
            email: st.email || '',
            password: '',
            phone: st.phone || '',
            role: st.role || 'cashier',
            branch_id: st.branch_id || state.active_branch_id || '',
            base_salary: Number(st.base_salary ?? 1500000),
            daily_meal_allowance: Number(st.daily_meal_allowance ?? 25000),
            overtime_rate_per_hour: Number(st.overtime_rate_per_hour ?? 10000),
            courier_commission_per_trip: Number(st.courier_commission_per_trip ?? 3000),
            late_penalty_per_occurrence: Number(st.late_penalty_per_occurrence ?? 0),
            shift_start: st.shift_start || '08:00',
            shift_end: st.shift_end || '17:00',
            weekly_day_off: st.weekly_day_off || 'Minggu',
            join_date: st.join_date ? String(st.join_date).slice(0, 10) : todayStr,
            is_active: st.is_active !== false,
        });
        setShowStaffForm(true);
    };

    const handleSaveStaff = async (e) => {
        e.preventDefault();
        try {
            const payload = {
                ...staffForm,
                branch_id: Number(staffForm.branch_id || state.active_branch_id),
                base_salary: Number(staffForm.base_salary || 0),
                daily_meal_allowance: Number(staffForm.daily_meal_allowance || 0),
                overtime_rate_per_hour: Number(staffForm.overtime_rate_per_hour || 0),
                courier_commission_per_trip: Number(staffForm.courier_commission_per_trip || 0),
                late_penalty_per_occurrence: Number(staffForm.late_penalty_per_occurrence || 0),
            };
            const res = editingStaffId
                ? await service.updateStaff(editingStaffId, payload)
                : await service.storeStaff(payload);
            notify(res.message);
            setShowStaffForm(false);
            setEditingStaffId(null);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleToggleStaffActive = async (st) => {
        const nextActive = !(st.is_active !== false);
        try {
            const res = await service.updateStaff(st.id, {
                branch_id: st.branch_id || state.active_branch_id,
                name: st.name,
                phone: st.phone || '',
                role: st.role,
                base_salary: Number(st.base_salary ?? 0),
                daily_meal_allowance: Number(st.daily_meal_allowance ?? 0),
                overtime_rate_per_hour: Number(st.overtime_rate_per_hour ?? 10000),
                courier_commission_per_trip: Number(st.courier_commission_per_trip ?? 3000),
                late_penalty_per_occurrence: Number(st.late_penalty_per_occurrence ?? 0),
                shift_start: st.shift_start || '08:00',
                shift_end: st.shift_end || '17:00',
                weekly_day_off: st.weekly_day_off || 'Minggu',
                join_date: st.join_date ? String(st.join_date).slice(0, 10) : null,
                is_active: nextActive,
            });
            notify(res.message);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleJumpToManualCorrection = (st, existingAtt = null) => {
        setAttForm({
            user_id: String(st.id),
            work_date: existingAtt ? String(existingAtt.work_date).slice(0, 10) : todayStr,
            status: existingAtt?.status || 'present',
            worked_hours: Number(existingAtt?.worked_hours ?? 8),
            overtime_hours: Number(existingAtt?.overtime_hours ?? 0),
            late_minutes: Number(existingAtt?.late_minutes ?? 0),
            selfie_note: existingAtt?.selfie_note || 'Koreksi manual Owner',
        });
        setTab('calendar');
    };

    const handleSaveManualAttendance = async (e) => {
        e.preventDefault();
        try {
            const targetStaff = allStaff.find((s) => Number(s.id) === Number(attForm.user_id));
            const res = await service.upsertManualAttendance({
                branch_id: Number(targetStaff?.branch_id || state.active_branch_id),
                user_id: Number(attForm.user_id),
                work_date: attForm.work_date,
                status: attForm.status,
                worked_hours: attForm.status === 'absent' ? 0 : Number(attForm.worked_hours || 0),
                overtime_hours: attForm.status === 'absent' ? 0 : Number(attForm.overtime_hours || 0),
                late_minutes: attForm.status === 'late' ? Math.max(1, Number(attForm.late_minutes || 15)) : Number(attForm.late_minutes || 0),
                selfie_note: attForm.selfie_note || 'Koreksi manual Owner',
            });
            notify(res.message);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const resetLoanForm = () => {
        setEditingLoanId(null);
        setLoanForm({ user_id: '', amount: 100000, remaining_amount: 100000, monthly_installment: 50000, reason: '' });
    };

    const handleSaveLoan = async (e) => {
        e.preventDefault();
        try {
            const res = editingLoanId
                ? await service.updateLoan(editingLoanId, {
                    amount: Number(loanForm.amount),
                    remaining_amount: Number(loanForm.remaining_amount),
                    monthly_installment: Number(loanForm.monthly_installment || 0),
                    reason: loanForm.reason,
                })
                : await service.storeLoan({
                    user_id: Number(loanForm.user_id),
                    amount: Number(loanForm.amount),
                    monthly_installment: Number(loanForm.monthly_installment || 0),
                    reason: loanForm.reason,
                });
            notify(res.message);
            resetLoanForm();
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleStartEditLoan = (loan) => {
        setEditingLoanId(loan.id);
        setLoanForm({
            user_id: String(loan.user_id),
            amount: Number(loan.amount || 0),
            remaining_amount: Number(loan.remaining_amount || 0),
            monthly_installment: Number(loan.monthly_installment || 0),
            reason: loan.reason || '',
        });
    };

    const handleDeleteLoan = async (loan) => {
        if (!window.confirm(`Hapus catatan kasbon "${loan.reason}" (${formatRp(loan.amount)})?`)) return;
        try {
            const res = await service.deleteLoan(loan.id);
            notify(res.message);
            if (editingLoanId === loan.id) {
                resetLoanForm();
            }
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handlePayInstallment = async (loan, amountPaid) => {
        try {
            const res = await service.payLoanInstallment(loan.id, { amount_paid: Number(amountPaid) });
            notify(res.message);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleGeneratePayroll = async () => {
        try {
            const res = await service.generatePayroll({ period_label: period });
            notify(res.message);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleMarkPayrollPaid = async (payroll) => {
        try {
            const res = await service.markPayrollPaid(payroll.id);
            notify(res.message);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleSendPayrollWa = (p) => {
        const st = p.user || allStaff.find((s) => Number(s.id) === Number(p.user_id));
        const commTotal = Number(p.production_commission_total || 0) + Number(p.courier_commission_total || 0);
        const text = [
            `*SLIP GAJI, ${state.tenant?.name || 'KapanSaja Laundry'}*`,
            `Periode: ${p.period_label}`,
            `Karyawan: ${st?.name || 'Karyawan'} (${HR_ROLE_LABELS[st?.role] || st?.role || 'Belum diisi'})`,
            `Hadir: ${p.days_present} hari | Lembur: ${p.overtime_hours || 0} jam`,
            `--------------------------------`,
            `Gaji Pokok: ${formatRp(p.base_salary_amount)}`,
            `Uang Makan: ${formatRp(p.meal_allowance_total)}`,
            `Upah Lembur: ${formatRp(p.overtime_pay_total)}`,
            `Komisi Kerja: ${formatRp(commTotal)}`,
            `Pot. Telat: -${formatRp(p.penalty_deduction)}`,
            `Pot. Kasbon: -${formatRp(p.loan_deduction)}`,
            `--------------------------------`,
            `*TOTAL DITERIMA: ${formatRp(p.net_take_home_pay)}*`,
            `Status: ${p.status === 'paid' ? 'SUDAH DIBAYAR' : 'REKAP / MENUNGGU PEMBAYARAN'}`,
        ].join('\n');

        const waPhone = normalizeWaPhone(st?.phone);
        if (!waPhone) {
            notify('Nomor WA karyawan belum diisi. Silakan lengkapi di tab Direktori Karyawan.', 'error');
            return;
        }
        window.open(`https://api.whatsapp.com/send?phone=${waPhone}&text=${encodeURIComponent(text)}`, '_blank', 'noopener,noreferrer');
    };

    const periodPayrolls = (state.payrolls || []).filter((p) => p.period_label === period);
    const availablePeriods = [...new Set((state.payrolls || []).map((p) => p.period_label))].filter((pr) => pr !== period);

    return (
        <div className="space-y-5">
            {/* Sub-Navigasi 5 Tab Talenta-Lite HR */}
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3.5 print:hidden">
                <div className="flex w-full sm:w-auto overflow-x-auto no-scrollbar rounded-xl bg-slate-100 p-1.5 border border-slate-200 text-xs sm:text-sm gap-1">
                    <button onClick={() => setTab('overview')} className={`whitespace-nowrap shrink-0 px-3.5 py-2 rounded-lg font-medium flex items-center gap-1.5 ${tab === 'overview' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600 hover:text-slate-900'}`}>
                        Ringkasan & ACC
                        {pendingSchedules.length > 0 && (
                            <span className="px-1.5 py-0.5 rounded-full bg-amber-500 text-white text-xs font-bold leading-none">
                                {pendingSchedules.length}
                            </span>
                        )}
                    </button>
                    <button onClick={() => setTab('staff')} className={`whitespace-nowrap shrink-0 px-3.5 py-2 rounded-lg font-medium ${tab === 'staff' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600 hover:text-slate-900'}`}>
                        Karyawan ({activeStaff.length})
                    </button>
                    <button onClick={() => setTab('calendar')} className={`whitespace-nowrap shrink-0 px-3.5 py-2 rounded-lg font-medium ${tab === 'calendar' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600 hover:text-slate-900'}`}>
                        Kalender & Absen
                    </button>
                    <button onClick={() => setTab('loans')} className={`whitespace-nowrap shrink-0 px-3.5 py-2 rounded-lg font-medium ${tab === 'loans' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600 hover:text-slate-900'}`}>
                        Kasbon
                    </button>
                    <button onClick={() => setTab('payroll')} className={`whitespace-nowrap shrink-0 px-3.5 py-2 rounded-lg font-medium ${tab === 'payroll' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600 hover:text-slate-900'}`}>
                        Slip Gaji
                    </button>
                </div>
            </div>

            {/* TAB 1: RINGKASAN & KOTAK PERSETUJUAN (APPROVAL INBOX) */}
            {tab === 'overview' && (
                <div className="space-y-5">
                    <div className="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
                        <div className="bg-slate-50 border border-slate-200 rounded-xl p-4">
                            <div className="text-xs sm:text-sm text-slate-500">Karyawan Aktif</div>
                            <div className="text-2xl font-bold text-slate-900 mt-1">{activeStaff.length} Orang</div>
                            <div className="text-xs text-slate-500 mt-0.5">Total terdaftar: {allStaff.length}</div>
                        </div>
                        <div className="bg-emerald-50/70 border border-emerald-200 rounded-xl p-4">
                            <div className="text-xs sm:text-sm text-emerald-800">Hadir Hari Ini</div>
                            <div className="text-2xl font-bold text-emerald-900 mt-1">{presentTodayCount} / {activeStaff.length}</div>
                            <div className="text-xs text-emerald-700 mt-0.5">Terlambat hari ini: {lateTodayCount}</div>
                        </div>
                        <div className={`rounded-xl p-4 border ${pendingSchedules.length > 0 ? 'bg-amber-50 border-amber-300' : 'bg-slate-50 border-slate-200'}`}>
                            <div className={`text-xs sm:text-sm ${pendingSchedules.length > 0 ? 'text-amber-800 font-semibold' : 'text-slate-500'}`}>Pengajuan Menunggu ACC</div>
                            <div className={`text-2xl font-bold mt-1 ${pendingSchedules.length > 0 ? 'text-amber-900' : 'text-slate-900'}`}>{pendingSchedules.length} Pengajuan</div>
                            <div className="text-xs text-slate-500 mt-0.5">Cuti, izin & sakit staf</div>
                        </div>
                        <div className="bg-rose-50/70 border border-rose-200 rounded-xl p-4">
                            <div className="text-xs sm:text-sm text-rose-800">Sisa Kasbon Aktif</div>
                            <div className="text-2xl font-bold text-rose-900 mt-1 tabular-nums">{formatRp(totalActiveLoanDebt)}</div>
                            <div className="text-xs text-rose-700 mt-0.5">{activeLoans.length} pinjaman berjalan</div>
                        </div>
                    </div>

                    {/* Kotak Persetujuan Cuti / Izin / Sakit */}
                    <div className="border border-slate-200 rounded-xl overflow-hidden bg-white">
                        <div className="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                            <span className="font-bold text-slate-800 text-base">Kotak Persetujuan Cuti / Izin / Sakit</span>
                            <span className="text-xs px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 font-semibold">
                                {pendingSchedules.length} Menunggu
                            </span>
                        </div>
                        {pendingSchedules.length === 0 ? (
                            <div className="p-5 text-sm text-slate-500">
                                Semua pengajuan cuti & izin karyawan sudah ditinjau.
                            </div>
                        ) : (
                            <div className="divide-y divide-slate-200">
                                {pendingSchedules.map((sc) => {
                                    const st = sc.user || allStaff.find((s) => Number(s.id) === Number(sc.user_id));
                                    const typeText = sc.type === 'leave' ? 'Cuti' : sc.type === 'permit' ? 'Izin' : sc.type === 'sick' ? 'Sakit' : 'Jadwal Kerja';
                                    return (
                                        <div key={sc.id} className="p-4 flex flex-wrap items-center justify-between gap-3">
                                            <div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-bold text-slate-900">{st?.name || 'Karyawan'}</span>
                                                    <span className="text-xs px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-semibold">{typeText}</span>
                                                    <span className="text-xs font-semibold text-slate-600">{String(sc.schedule_date).slice(0, 10)}</span>
                                                </div>
                                                <div className="text-sm text-slate-600 mt-1">
                                                    <strong>{sc.shift_label}</strong> {sc.notes ? `${sc.notes}` : ''}
                                                </div>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    onClick={() => handleApproval(sc.id, 'approved')}
                                                    className="px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs sm:text-sm font-semibold flex items-center gap-1.5"
                                                >
                                                    <Check className="w-4 h-4" /> Setujui
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => handleApproval(sc.id, 'rejected')}
                                                    className="px-3.5 py-2 rounded-lg bg-white hover:bg-red-50 text-red-700 border border-red-200 text-xs sm:text-sm font-semibold flex items-center gap-1.5"
                                                >
                                                    <X className="w-4 h-4" /> Tolak
                                                </button>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </div>

                    {/* Ringkasan Kehadiran Hari Ini */}
                    <div className="border border-slate-200 rounded-xl overflow-hidden bg-white">
                        <div className="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                            <span className="font-bold text-slate-800 text-base">Pantauan Kehadiran Hari Ini ({todayStr})</span>
                            <button
                                type="button"
                                onClick={() => setTab('calendar')}
                                className="text-xs sm:text-sm text-blue-700 hover:underline font-semibold"
                            >
                                Buka Kalender & Koreksi Absen
                            </button>
                        </div>
                        <div className="divide-y divide-slate-200 text-sm">
                            {activeStaff.map((st) => {
                                const att = todayAttendances.find((a) => Number(a.user_id) === Number(st.id));
                                const todaySched = (state.schedules || []).find(
                                    (sc) => Number(sc.user_id) === Number(st.id) && String(sc.schedule_date).slice(0, 10) === todayStr && sc.approval_status !== 'rejected'
                                );
                                return (
                                    <div key={st.id} className="p-4 flex flex-wrap items-center justify-between gap-3">
                                        <div>
                                            <div className="font-semibold text-slate-900">
                                                {st.name}{' '}
                                                <span className="ml-1.5 text-xs px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-medium">
                                                    {HR_ROLE_LABELS[st.role] || st.role}
                                                </span>
                                            </div>
                                            <div className="text-xs text-slate-500 mt-0.5">
                                                Shift: {st.shift_start} sampai {st.shift_end}. Libur rutin: {st.weekly_day_off}
                                                {todaySched && ['leave', 'permit', 'sick'].includes(todaySched.type) && (
                                                    <span className="ml-2 text-amber-700 font-semibold">
                                                       , Jadwal: {todaySched.shift_label} ({todaySched.approval_status})
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-2.5">
                                            {att ? (
                                                <span className={`px-2.5 py-1 rounded-lg text-xs font-semibold ${
                                                    att.status === 'absent'
                                                        ? 'bg-red-100 text-red-700'
                                                        : att.status === 'late' || Number(att.late_minutes || 0) > 0
                                                          ? 'bg-amber-100 text-amber-800'
                                                          : 'bg-emerald-100 text-emerald-800'
                                                }`}>
                                                    {att.status === 'absent'
                                                        ? 'Alfa / Tidak Hadir'
                                                        : att.status === 'late' || Number(att.late_minutes || 0) > 0
                                                          ? `Hadir (Telat ${att.late_minutes} mnt)`
                                                          : `Hadir (${att.worked_hours} jam${Number(att.overtime_hours || 0) > 0 ? `, +${att.overtime_hours}j lembur` : ''})`}
                                                </span>
                                            ) : (
                                                <span className="px-2.5 py-1 rounded-lg text-xs font-semibold bg-slate-100 text-slate-600">
                                                    Belum Absen
                                                </span>
                                            )}
                                            <button
                                                type="button"
                                                onClick={() => handleJumpToManualCorrection(st, att || null)}
                                                className="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold"
                                            >
                                                Koreksi / Catat Absen
                                            </button>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 2: DIREKTORI & MANAJEMEN KARYAWAN */}
            {tab === 'staff' && (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex flex-wrap items-center gap-2.5 flex-1">
                            <div className="relative flex-1 min-w-[220px] max-w-sm">
                                <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                <input
                                    type="text"
                                    placeholder="Cari nama, no HP, atau posisi..."
                                    value={staffSearch}
                                    onChange={(e) => setStaffSearch(e.target.value)}
                                    className="w-full pl-9 pr-3.5 py-2 rounded-lg border border-slate-300 bg-white text-sm"
                                />
                            </div>
                            <div className="inline-flex rounded-lg bg-slate-100 p-1 border border-slate-200 text-xs font-semibold">
                                {[
                                    { id: 'active', label: 'Aktif' },
                                    { id: 'inactive', label: 'Nonaktif' },
                                    { id: 'all', label: 'Semua' },
                                ].map((f) => (
                                    <button
                                        key={f.id}
                                        type="button"
                                        onClick={() => setStaffStatusFilter(f.id)}
                                        className={`px-3 py-1.5 rounded-md ${staffStatusFilter === f.id ? 'bg-white text-blue-700 shadow-2xs' : 'text-slate-600'}`}
                                    >
                                        {f.label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <button
                            type="button"
                            onClick={handleOpenNewStaffForm}
                            className="px-4 py-2 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold text-sm flex items-center gap-1.5"
                        >
                            <Plus className="w-4 h-4" /> Tambah Karyawan
                        </button>
                    </div>

                    {showStaffForm && (
                        <form onSubmit={handleSaveStaff} className="bg-slate-50 border border-blue-200 rounded-xl p-5 space-y-4 text-sm">
                            <div className="flex items-center justify-between border-b border-slate-200 pb-3">
                                <h3 className="font-bold text-slate-900 text-base">
                                    {editingStaffId ? `Edit Data & Aturan Gaji: ${staffForm.name}` : 'Tambah Karyawan Baru'}
                                </h3>
                                <button type="button" onClick={() => setShowStaffForm(false)} className="text-xs font-semibold text-slate-500 hover:text-slate-800">
                                    Tutup
                                </button>
                            </div>

                            <div className="grid sm:grid-cols-3 gap-3.5">
                                <div>
                                    <label className="block text-xs text-slate-500 mb-1">Nama Lengkap *</label>
                                    <input required value={staffForm.name} onChange={(e) => setStaffForm({ ...staffForm, name: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                                </div>
                                <div>
                                    <label className="block text-xs text-slate-500 mb-1">No. WhatsApp</label>
                                    <input placeholder="0812..." value={staffForm.phone} onChange={(e) => setStaffForm({ ...staffForm, phone: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                                </div>
                                <div>
                                    <label className="block text-xs text-slate-500 mb-1">Posisi / Jabatan *</label>
                                    <select value={staffForm.role} onChange={(e) => setStaffForm({ ...staffForm, role: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-medium">
                                        <option value="cashier">Kasir</option>
                                        <option value="production">Cuci & Setrika (Produksi)</option>
                                        <option value="courier">Kurir Antar-Jemput</option>
                                        <option value="admin_branch">Admin Cabang</option>
                                    </select>
                                </div>

                                <div>
                                    <label className="block text-xs text-slate-500 mb-1">Cabang Penugasan</label>
                                    <select value={staffForm.branch_id} onChange={(e) => setStaffForm({ ...staffForm, branch_id: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white">
                                        {(state.branches || []).map((b) => (
                                            <option key={b.id} value={b.id}>{b.name}</option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="block text-xs text-slate-500 mb-1">Email Login {editingStaffId ? '(Tetap)' : '*'}</label>
                                    <input type="email" required={!editingStaffId} disabled={Boolean(editingStaffId)} value={staffForm.email} onChange={(e) => setStaffForm({ ...staffForm, email: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white disabled:bg-slate-100" />
                                </div>
                                <div>
                                    <label className="block text-xs text-slate-500 mb-1">{editingStaffId ? 'Kata Sandi Baru (Opsional)' : 'Kata Sandi *'}</label>
                                    <input type="password" required={!editingStaffId} placeholder={editingStaffId ? 'Kosongkan jika tetap' : 'Min 6 karakter'} value={staffForm.password} onChange={(e) => setStaffForm({ ...staffForm, password: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                                </div>

                                <div>
                                    <label className="block text-xs text-slate-500 mb-1">Tanggal Bergabung</label>
                                    <input type="date" value={staffForm.join_date} onChange={(e) => setStaffForm({ ...staffForm, join_date: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                                </div>
                                <div>
                                    <label className="block text-xs text-slate-500 mb-1">Libur Mingguan</label>
                                    <select value={staffForm.weekly_day_off} onChange={(e) => setStaffForm({ ...staffForm, weekly_day_off: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white">
                                        {['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'].map((d) => (
                                            <option key={d} value={d}>Hari {d}</option>
                                        ))}
                                    </select>
                                </div>
                                <div className="grid grid-cols-2 gap-2">
                                    <div>
                                        <label className="block text-xs text-slate-500 mb-1">Jam Masuk</label>
                                        <input value={staffForm.shift_start} onChange={(e) => setStaffForm({ ...staffForm, shift_start: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                                    </div>
                                    <div>
                                        <label className="block text-xs text-slate-500 mb-1">Jam Pulang</label>
                                        <input value={staffForm.shift_end} onChange={(e) => setStaffForm({ ...staffForm, shift_end: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                                    </div>
                                </div>

                                <div>
                                    <label className="block text-xs text-slate-500 mb-1">Gaji Pokok Bulanan (Rp)</label>
                                    <input type="number" min="0" required value={staffForm.base_salary} onChange={(e) => setStaffForm({ ...staffForm, base_salary: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                                </div>
                                <div>
                                    <label className="block text-xs text-slate-500 mb-1">Uang Makan / Hadir (Rp)</label>
                                    <input type="number" min="0" required value={staffForm.daily_meal_allowance} onChange={(e) => setStaffForm({ ...staffForm, daily_meal_allowance: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                                </div>
                                <div>
                                    <label className="block text-xs text-slate-500 mb-1">Tarif Lembur / Jam (Rp)</label>
                                    <input type="number" min="0" value={staffForm.overtime_rate_per_hour} onChange={(e) => setStaffForm({ ...staffForm, overtime_rate_per_hour: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                                </div>
                                <div>
                                    <label className="block text-xs text-slate-500 mb-1">Komisi Kurir / Trip (Rp)</label>
                                    <input type="number" min="0" value={staffForm.courier_commission_per_trip} onChange={(e) => setStaffForm({ ...staffForm, courier_commission_per_trip: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                                </div>
                                <div>
                                    <label className="block text-xs text-slate-500 mb-1">Denda Telat / Kejadian (Rp, 0 = bebas)</label>
                                    <input type="number" min="0" value={staffForm.late_penalty_per_occurrence} onChange={(e) => setStaffForm({ ...staffForm, late_penalty_per_occurrence: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                                </div>
                            </div>

                            <div className="flex items-center gap-3 pt-1">
                                <button type="submit" className="px-5 py-2.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold">
                                    {editingStaffId ? 'Simpan Perubahan Karyawan' : 'Simpan Karyawan Baru'}
                                </button>
                                <button type="button" onClick={() => setShowStaffForm(false)} className="px-4 py-2.5 rounded-lg border border-slate-300 bg-white text-slate-700 font-medium">
                                    Batal
                                </button>
                            </div>
                        </form>
                    )}

                    <div className="space-y-3">
                        {filteredStaff.length === 0 ? (
                            <div className="p-6 text-center text-sm text-slate-500 border border-slate-200 rounded-xl bg-slate-50">
                                Tidak ada data karyawan yang sesuai filter.
                            </div>
                        ) : (
                            filteredStaff.map((st) => {
                                const isAct = st.is_active !== false;
                                return (
                                    <div key={st.id} className={`border rounded-xl p-4 sm:p-5 flex flex-wrap items-center justify-between gap-4 ${isAct ? 'bg-white border-slate-200' : 'bg-slate-50 border-slate-200 opacity-80'}`}>
                                        <div className="space-y-1.5">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-bold text-slate-900 text-base">{st.name}</span>
                                                <span className="text-xs px-2 py-0.5 rounded bg-blue-50 text-blue-800 border border-blue-200 font-semibold">
                                                    {HR_ROLE_LABELS[st.role] || st.role}
                                                </span>
                                                <span className={`text-xs px-2 py-0.5 rounded font-semibold ${isAct ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600'}`}>
                                                    {isAct ? 'Aktif' : 'Nonaktif'}
                                                </span>
                                            </div>
                                            <div className="text-xs sm:text-sm text-slate-600">
                                                {getBranchName(st.branch_id)}, WA: {st.phone || 'Belum diisi'}, Gabung: {st.join_date ? String(st.join_date).slice(0, 10) : 'Belum diisi'}
                                            </div>
                                            <div className="text-xs text-slate-500">
                                                Shift: <strong>{st.shift_start} sampai {st.shift_end}</strong> (Libur {st.weekly_day_off}). Pokok: <strong>{formatRp(st.base_salary)}</strong>. Makan: <strong>{formatRp(st.daily_meal_allowance)}/hr</strong>. Lembur: <strong>{formatRp(st.overtime_rate_per_hour || 10000)}/jam</strong>. Denda Telat: <strong>{formatRp(st.late_penalty_per_occurrence || 0)}</strong>
                                            </div>
                                        </div>

                                        <div className="flex flex-wrap items-center gap-2">
                                            <button
                                                type="button"
                                                onClick={() => handleOpenEditStaffForm(st)}
                                                className="px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs sm:text-sm font-semibold flex items-center gap-1.5"
                                            >
                                                <Edit3 className="w-3.5 h-3.5" /> Edit Data
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => handleToggleStaffActive(st)}
                                                className={`px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold border ${
                                                    isAct
                                                        ? 'border-red-200 text-red-700 hover:bg-red-50 bg-white'
                                                        : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50 bg-white'
                                                }`}
                                            >
                                                {isAct ? 'Nonaktifkan' : 'Aktifkan'}
                                            </button>
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>
                </div>
            )}

            {/* TAB 3: KALENDER TIM & KOREKSI ABSEN MANUAL */}
            {tab === 'calendar' && (
                <div className="space-y-5">
                    <StaffCalendarView state={state} service={service} notify={notify} reload={reload} />

                    <form onSubmit={handleSaveManualAttendance} className="bg-slate-50 border border-slate-200 rounded-xl p-5 space-y-4 text-sm">
                        <div>
                            <h3 className="font-bold text-slate-900 text-base">Koreksi / Catat Absensi Manual (Owner)</h3>
                            <p className="text-xs sm:text-sm text-slate-500 mt-0.5">
                                Gunakan jika karyawan lupa absen, perlu penyesuaian jam lembur, atau ingin menandai Alfa. Data langsung masuk ke hitungan gaji periode tersebut.
                            </p>
                        </div>

                        <div className="grid sm:grid-cols-3 gap-3.5">
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Karyawan *</label>
                                <select required value={attForm.user_id} onChange={(e) => setAttForm({ ...attForm, user_id: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-medium">
                                    <option value="">-- Pilih Karyawan --</option>
                                    {allStaff.map((st) => (
                                        <option key={st.id} value={st.id}>{st.name}</option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Tanggal *</label>
                                <input type="date" required value={attForm.work_date} onChange={(e) => setAttForm({ ...attForm, work_date: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Status Kehadiran *</label>
                                <select value={attForm.status} onChange={(e) => setAttForm({ ...attForm, status: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-medium">
                                    <option value="present">Hadir Tepat Waktu</option>
                                    <option value="late">Hadir Terlambat</option>
                                    <option value="absent">Tidak Hadir / Alfa</option>
                                </select>
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Jam Kerja</label>
                                <input type="number" step="0.5" min="0" max="24" value={attForm.worked_hours} onChange={(e) => setAttForm({ ...attForm, worked_hours: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Jam Lembur</label>
                                <input type="number" step="0.5" min="0" max="12" value={attForm.overtime_hours} onChange={(e) => setAttForm({ ...attForm, overtime_hours: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Menit Terlambat</label>
                                <input type="number" min="0" max="480" value={attForm.late_minutes} onChange={(e) => setAttForm({ ...attForm, late_minutes: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-3">
                            <input
                                placeholder="Catatan koreksi (contoh: Lembur selesai orderan ekspres / Lupa klik absen)"
                                value={attForm.selfie_note}
                                onChange={(e) => setAttForm({ ...attForm, selfie_note: e.target.value })}
                                className="flex-1 min-w-[240px] px-3 py-2 rounded-lg border border-slate-300 bg-white"
                            />
                            <button type="submit" className="px-5 py-2 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold">
                                Simpan Koreksi Absen
                            </button>
                        </div>
                    </form>

                    {/* Log Kehadiran Terbaru */}
                    <div className="border border-slate-200 rounded-xl overflow-hidden bg-white">
                        <div className="px-5 py-3 bg-slate-50 border-b border-slate-200 font-semibold text-slate-800 text-sm sm:text-base">
                            Log Absensi Terbaru (Klik Edit untuk koreksi cepat)
                        </div>
                        <div className="divide-y divide-slate-200 text-xs sm:text-sm">
                            {(state.attendances || []).slice(0, 15).map((a) => {
                                const st = a.user || allStaff.find((s) => Number(s.id) === Number(a.user_id));
                                return (
                                    <div key={a.id} className="px-4 py-3 flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <span className="font-semibold text-slate-900">{st?.name || 'Karyawan'}</span>
                                            <span className="ml-2 font-medium text-slate-700">{String(a.work_date).slice(0, 10)}</span>
                                            <span className="ml-2 text-slate-500">
                                                ({a.worked_hours} jam, lembur {a.overtime_hours || 0} jam, telat {a.late_minutes || 0} mnt)
                                            </span>
                                            {a.selfie_note && <div className="text-xs text-slate-500 mt-0.5">{a.selfie_note}</div>}
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <span className={`px-2 py-0.5 rounded font-semibold ${
                                                a.status === 'absent' ? 'bg-red-100 text-red-700' : a.status === 'late' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'
                                            }`}>
                                                {a.status === 'absent' ? 'Alfa' : a.status === 'late' ? 'Telat' : 'Hadir'}
                                            </span>
                                            {st && (
                                                <button
                                                    type="button"
                                                    onClick={() => handleJumpToManualCorrection(st, a)}
                                                    className="px-2.5 py-1 rounded border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold"
                                                >
                                                    Edit
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 4: KASBON & CICILAN */}
            {tab === 'loans' && (
                <div className="space-y-5">
                    <form onSubmit={handleSaveLoan} className="bg-slate-50 border border-slate-200 rounded-xl p-5 space-y-4 text-sm">
                        <div className="flex items-center justify-between">
                            <h3 className="font-bold text-slate-900 text-base">
                                {editingLoanId ? 'Edit Catatan Kasbon Karyawan' : 'Catat Kasbon Karyawan Baru'}
                            </h3>
                            {editingLoanId && (
                                <button type="button" onClick={resetLoanForm} className="text-xs font-semibold text-slate-500 hover:text-slate-800">
                                    Batal Edit
                                </button>
                            )}
                        </div>
                        <div className="grid sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Karyawan *</label>
                                <select required disabled={Boolean(editingLoanId)} value={loanForm.user_id} onChange={(e) => setLoanForm({ ...loanForm, user_id: e.target.value })} className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white disabled:bg-slate-100">
                                    <option value="">-- Pilih Karyawan --</option>
                                    {allStaff.map((s) => (
                                        <option key={s.id} value={s.id}>{s.name}</option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Nominal Pinjaman (Rp) *</label>
                                <input type="number" required min="10000" value={loanForm.amount} onChange={(e) => setLoanForm({ ...loanForm, amount: e.target.value })} className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white" />
                            </div>
                            {editingLoanId && (
                                <div>
                                    <label className="block text-xs text-slate-500 mb-1">Sisa Kasbon Saat Ini (Rp)</label>
                                    <input type="number" required min="0" value={loanForm.remaining_amount} onChange={(e) => setLoanForm({ ...loanForm, remaining_amount: e.target.value })} className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white font-semibold" />
                                </div>
                            )}
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Cicilan / Bulan (Rp, 0 = potong maks)</label>
                                <input type="number" min="0" value={loanForm.monthly_installment} onChange={(e) => setLoanForm({ ...loanForm, monthly_installment: e.target.value })} className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white" />
                            </div>
                        </div>
                        <div className="flex flex-wrap items-center gap-3">
                            <input required placeholder="Catatan keperluan kasbon (contoh: Servis motor / Keperluan keluarga)" value={loanForm.reason} onChange={(e) => setLoanForm({ ...loanForm, reason: e.target.value })} className="flex-1 min-w-[240px] px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white" />
                            <button type="submit" className="px-5 py-2.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold">
                                {editingLoanId ? 'Simpan Perubahan Kasbon' : 'Simpan Catatan Kasbon'}
                            </button>
                            {editingLoanId && (
                                <button type="button" onClick={resetLoanForm} className="px-4 py-2.5 rounded-lg border border-slate-300 bg-white text-slate-700 font-medium">
                                    Batal
                                </button>
                            )}
                        </div>
                    </form>

                    <div className="border border-slate-200 rounded-xl overflow-hidden bg-white">
                        <div className="px-5 py-3.5 bg-slate-50 border-b border-slate-200 font-bold text-slate-800 text-base">
                            Daftar Kasbon & Riwayat Pelunasan
                        </div>
                        <div className="divide-y divide-slate-200 text-sm">
                            {(state.loans || []).length === 0 ? (
                                <div className="p-5 text-slate-500">Belum ada catatan kasbon karyawan.</div>
                            ) : (
                                (state.loans || []).map((loan) => {
                                    const st = loan.user || allStaff.find((s) => Number(s.id) === Number(loan.user_id));
                                    const defaultInstallment = Math.min(
                                        Number(loan.remaining_amount || 0),
                                        Number(loan.monthly_installment || 0) > 0 ? Number(loan.monthly_installment) : Number(loan.remaining_amount || 0)
                                    );
                                    const inputVal = installmentInputs[loan.id] ?? defaultInstallment;
                                    return (
                                        <div key={loan.id} className="p-4 flex flex-wrap items-center justify-between gap-3">
                                            <div>
                                                <div className="flex items-center gap-2">
                                                    <span className="font-bold text-slate-900">{st?.name || 'Karyawan'}</span>
                                                    <span className={`text-xs px-2 py-0.5 rounded font-semibold ${loan.is_settled ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'}`}>
                                                        {loan.is_settled ? 'Lunas' : `Sisa ${formatRp(loan.remaining_amount)}`}
                                                    </span>
                                                </div>
                                                <div className="text-xs sm:text-sm text-slate-600 mt-1">
                                                    {loan.reason}, Pinjaman awal: {formatRp(loan.amount)}, Cicilan rutin: {Number(loan.monthly_installment || 0) > 0 ? `${formatRp(loan.monthly_installment)}/bln` : 'Fleksibel (maks 50% gaji)'}
                                                </div>
                                            </div>

                                            <div className="flex flex-wrap items-center gap-2">
                                                {!loan.is_settled && (
                                                    <>
                                                        <input
                                                            type="number"
                                                            min="1000"
                                                            max={loan.remaining_amount}
                                                            value={inputVal}
                                                            onChange={(e) => setInstallmentInputs({ ...installmentInputs, [loan.id]: e.target.value })}
                                                            className="w-28 px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-sm font-semibold"
                                                        />
                                                        <button
                                                            type="button"
                                                            onClick={() => handlePayInstallment(loan, inputVal)}
                                                            className="px-3 py-1.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white text-xs sm:text-sm font-semibold"
                                                        >
                                                            Bayar Cicilan
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => handlePayInstallment(loan, loan.remaining_amount)}
                                                            className="px-3 py-1.5 rounded-lg border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs sm:text-sm font-semibold"
                                                        >
                                                            Lunasi
                                                        </button>
                                                    </>
                                                )}
                                                <button
                                                    type="button"
                                                    onClick={() => handleStartEditLoan(loan)}
                                                    className="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold inline-flex items-center gap-1"
                                                >
                                                    <Edit3 className="w-3.5 h-3.5" /> Edit
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => handleDeleteLoan(loan)}
                                                    className="px-3 py-1.5 rounded-lg border border-red-200 bg-white hover:bg-red-50 text-red-700 text-xs font-semibold inline-flex items-center gap-1"
                                                >
                                                    <Trash2 className="w-3.5 h-3.5" /> Hapus
                                                </button>
                                            </div>
                                        </div>
                                    );
                                })
                            )}
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 5: REKAP & SLIP GAJI */}
            {tab === 'payroll' && (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3 bg-slate-50 border border-slate-200 rounded-xl p-4">
                        <div className="flex flex-wrap items-center gap-3">
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Pilih Periode Bulan</label>
                                <input
                                    type="month"
                                    value={period}
                                    onChange={(e) => setPeriod(e.target.value)}
                                    className="px-3.5 py-2 rounded-lg border border-slate-300 bg-white font-semibold text-sm"
                                />
                            </div>
                            {availablePeriods.length > 0 && (
                                <div className="text-xs text-slate-500">
                                    Periode tersimpan lain:{' '}
                                    {availablePeriods.slice(0, 4).map((pr) => (
                                        <button
                                            key={pr}
                                            type="button"
                                            onClick={() => setPeriod(pr)}
                                            className="ml-1.5 px-2 py-0.5 rounded bg-white border border-slate-300 hover:border-blue-400 text-slate-700 font-semibold"
                                        >
                                            {pr}
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>

                        <button
                            type="button"
                            onClick={handleGeneratePayroll}
                            className="px-5 py-2.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold text-sm sm:text-base"
                        >
                            Hitung & Segarkan Rekap Periode
                        </button>
                    </div>

                    <div className="p-3.5 rounded-xl bg-blue-50/70 border border-blue-200 text-xs sm:text-sm text-slate-700">
                        <strong>Payroll Otomatis:</strong> Menghitung otomatis Gaji Pokok + Uang Makan + Upah Lembur + Komisi Kerja - Denda Telat - Cicilan Kasbon (maksimal potongan kasbon 50% gaji kotor). Klik <strong>Tandai Sudah Dibayar</strong> setelah Owner mentransfer/memberi uang tunai untuk melunasi potongan kasbon periode tersebut.
                    </div>

                    {periodPayrolls.length === 0 ? (
                        <div className="p-8 text-center border border-dashed border-slate-300 rounded-xl bg-slate-50 space-y-2">
                            <p className="font-semibold text-slate-700">Belum ada rekap slip gaji untuk periode {period}.</p>
                            <p className="text-xs sm:text-sm text-slate-500">
                                Klik tombol <strong>Hitung & Segarkan Rekap Periode</strong> di kanan atas untuk menghitung otomatis dari absensi, komisi, dan kasbon bulan ini.
                            </p>
                        </div>
                    ) : (
                        <div className="space-y-3.5">
                            {periodPayrolls.map((p) => {
                                const st = p.user || allStaff.find((s) => Number(s.id) === Number(p.user_id));
                                const commTotal = Number(p.production_commission_total || 0) + Number(p.courier_commission_total || 0);
                                const isPaid = p.status === 'paid';
                                return (
                                    <div key={p.id} className="bg-white border border-slate-200 rounded-xl p-5 space-y-4">
                                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
                                            <div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-bold text-slate-900 text-lg">{st?.name || 'Karyawan'}</span>
                                                    <span className="px-2.5 py-0.5 rounded bg-slate-100 text-slate-700 text-xs font-semibold">
                                                        {HR_ROLE_LABELS[st?.role] || st?.role || 'Belum diisi'}
                                                    </span>
                                                    <span className={`px-2.5 py-0.5 rounded text-xs font-semibold ${isPaid ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}`}>
                                                        {isPaid ? 'Sudah Dibayar' : 'Draft Rekap'}
                                                    </span>
                                                </div>
                                                <div className="text-xs sm:text-sm text-slate-500 mt-0.5">
                                                    {getBranchName(p.branch_id)}, Periode {p.period_label}, Hadir {p.days_present} hr, Lembur {p.overtime_hours || 0} jam
                                                </div>
                                            </div>

                                            <div className="flex flex-wrap items-center gap-2">
                                                <button
                                                    type="button"
                                                    onClick={() => setSlipPayroll(p)}
                                                    className="px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-xs sm:text-sm font-semibold flex items-center gap-1.5"
                                                >
                                                    <Printer className="w-4 h-4" /> Lihat / Cetak Slip
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => handleSendPayrollWa(p)}
                                                    className="px-3.5 py-2 rounded-lg border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs sm:text-sm font-semibold flex items-center gap-1.5"
                                                >
                                                    <MessageCircle className="w-4 h-4" /> Kirim WA
                                                </button>
                                                {!isPaid && (
                                                    <button
                                                        type="button"
                                                        onClick={() => handleMarkPayrollPaid(p)}
                                                        className="px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs sm:text-sm font-semibold flex items-center gap-1.5"
                                                    >
                                                        <Check className="w-4 h-4" /> Tandai Sudah Dibayar
                                                    </button>
                                                )}
                                            </div>
                                        </div>

                                        <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
                                            <div className="bg-slate-50 p-3.5 rounded-lg border border-slate-200/80">
                                                <div className="text-slate-500 text-xs">Pokok + Makan</div>
                                                <div className="font-bold text-slate-900 mt-1 tabular-nums">{formatRp(p.base_salary_amount)}</div>
                                                <div className="text-xs text-slate-500 mt-0.5">+ Makan: {formatRp(p.meal_allowance_total)}</div>
                                            </div>
                                            <div className="bg-slate-50 p-3.5 rounded-lg border border-slate-200/80">
                                                <div className="text-slate-500 text-xs">Lembur & Komisi</div>
                                                <div className="font-bold text-blue-700 mt-1 tabular-nums">+{formatRp(Number(p.overtime_pay_total || 0) + commTotal)}</div>
                                                <div className="text-xs text-slate-500 mt-0.5">Lembur {formatRp(p.overtime_pay_total)}, Komisi {formatRp(commTotal)}</div>
                                            </div>
                                            <div className="bg-slate-50 p-3.5 rounded-lg border border-slate-200/80">
                                                <div className="text-slate-500 text-xs">Total Potongan</div>
                                                <div className="font-bold text-red-600 mt-1 tabular-nums">-{formatRp(Number(p.penalty_deduction || 0) + Number(p.loan_deduction || 0))}</div>
                                                <div className="text-xs text-slate-500 mt-0.5">Telat {formatRp(p.penalty_deduction)}, Kasbon {formatRp(p.loan_deduction)}</div>
                                            </div>
                                            <div className="bg-emerald-50/70 p-3.5 rounded-lg border border-emerald-200">
                                                <div className="text-emerald-800 text-xs font-medium">Gaji Bersih (Take Home)</div>
                                                <div className="font-bold text-emerald-900 text-lg mt-1 tabular-nums">{formatRp(p.net_take_home_pay)}</div>
                                                {isPaid && p.paid_at && (
                                                    <div className="text-xs text-emerald-700 mt-0.5">Dibayar: {String(p.paid_at).slice(0, 10)}</div>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </div>
            )}

            {/* MODAL CETAK SLIP GAJI 1 HALAMAN */}
            {slipPayroll && (() => {
                const st = slipPayroll.user || allStaff.find((s) => Number(s.id) === Number(slipPayroll.user_id));
                const commTotal = Number(slipPayroll.production_commission_total || 0) + Number(slipPayroll.courier_commission_total || 0);
                // Portal ke body: kalau dirender di dalam jendela, taskbar bawah menutupi bagian bawah popup.
                return createPortal(
                    <div className="fixed inset-0 z-[90] bg-slate-900/60 flex items-center justify-center p-0 sm:p-4 print:static print:bg-white print:p-0">
                        <div className="bg-white rounded-none sm:rounded-2xl max-w-lg w-full h-full sm:h-auto sm:max-h-[90vh] overflow-y-auto border-0 sm:border border-slate-200 shadow-2xl p-4 sm:p-6 space-y-4 print:h-auto print:max-h-none print:overflow-visible print:shadow-none print:border-slate-300 print:max-w-none">
                            <div className="flex items-start justify-between border-b border-slate-200 pb-3">
                                <div>
                                    <div className="text-xs uppercase font-bold tracking-wider text-blue-700">{state.tenant?.name || 'KapanSaja Laundry'}</div>
                                    <h3 className="text-xl font-bold text-slate-900">SLIP GAJI KARYAWAN</h3>
                                    <div className="text-xs text-slate-500 mt-0.5">
                                        {getBranchName(slipPayroll.branch_id)}, Periode {slipPayroll.period_label}
                                    </div>
                                </div>
                                <span className={`px-2.5 py-1 rounded text-xs font-bold ${slipPayroll.status === 'paid' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}`}>
                                    {slipPayroll.status === 'paid' ? 'LUNAS / DIBAYAR' : 'DRAFT REKAP'}
                                </span>
                            </div>

                            <div className="grid grid-cols-2 gap-2 text-sm bg-slate-50 p-3.5 rounded-xl border border-slate-200">
                                <div><span className="text-slate-500">Nama:</span> <strong>{st?.name || 'Karyawan'}</strong></div>
                                <div><span className="text-slate-500">Posisi:</span> <strong>{HR_ROLE_LABELS[st?.role] || st?.role || 'Belum diisi'}</strong></div>
                                <div><span className="text-slate-500">Kehadiran:</span> <strong>{slipPayroll.days_present} hari</strong></div>
                                <div><span className="text-slate-500">Lembur:</span> <strong>{slipPayroll.overtime_hours || 0} jam</strong></div>
                            </div>

                            <div className="space-y-2 text-sm">
                                <div className="font-bold text-slate-700 text-xs uppercase tracking-wide">Penerimaan</div>
                                <div className="flex justify-between"><span>Gaji Pokok</span><span className="font-semibold tabular-nums">{formatRp(slipPayroll.base_salary_amount)}</span></div>
                                <div className="flex justify-between"><span>Uang Makan ({slipPayroll.days_present} hari)</span><span className="font-semibold tabular-nums">{formatRp(slipPayroll.meal_allowance_total)}</span></div>
                                <div className="flex justify-between"><span>Upah Lembur ({slipPayroll.overtime_hours || 0} jam)</span><span className="font-semibold tabular-nums">{formatRp(slipPayroll.overtime_pay_total)}</span></div>
                                <div className="flex justify-between"><span>Komisi Produksi & Kurir</span><span className="font-semibold tabular-nums">{formatRp(commTotal)}</span></div>

                                <div className="font-bold text-slate-700 text-xs uppercase tracking-wide pt-2 border-t border-slate-200">Potongan</div>
                                <div className="flex justify-between text-red-700"><span>Denda Keterlambatan</span><span className="font-semibold tabular-nums">-{formatRp(slipPayroll.penalty_deduction)}</span></div>
                                <div className="flex justify-between text-red-700"><span>Cicilan / Potongan Kasbon</span><span className="font-semibold tabular-nums">-{formatRp(slipPayroll.loan_deduction)}</span></div>

                                <div className="flex justify-between items-center pt-3 border-t-2 border-slate-900 text-base font-bold text-slate-900">
                                    <span>TOTAL GAJI DITERIMA</span>
                                    <span className="text-lg text-emerald-700 tabular-nums">{formatRp(slipPayroll.net_take_home_pay)}</span>
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center justify-end gap-2 pt-3 border-t border-slate-200 print:hidden">
                                <button
                                    type="button"
                                    onClick={() => window.print()}
                                    className="px-4 py-2 rounded-lg bg-blue-700 hover:bg-blue-800 text-white text-sm font-semibold flex items-center gap-1.5"
                                >
                                    <Printer className="w-4 h-4" /> Cetak / Simpan PDF
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setSlipPayroll(null)}
                                    className="px-4 py-2 rounded-lg border border-slate-300 bg-white text-slate-700 text-sm font-semibold"
                                >
                                    Tutup
                                </button>
                            </div>
                        </div>
                    </div>,
                    document.body,
                );
            })()}
        </div>
    );
}

function makeEmptyPackageForm() {
    return {
        name: '',
        category: 'kiloan',
        unit_type: 'kg',
        price: 8000,
        min_qty: 1,
        estimated_hours: 48,
        commission_wash_per_unit: 400,
        commission_iron_per_unit: 1000,
        commission_pack_per_unit: 200,
        is_active: true,
    };
}

function makeEmptyBranchForm() {
    return {
        name: '',
        code: '',
        address: '',
        phone_wa: '',
        free_delivery_min_kg: 5,
        delivery_fee_flat: 10000,
        detergent_ml_per_kg: 35,
        receipt_footer_terms: 'Klaim maks 1x24 jam sejak diambil disertai nota. Ganti rugi maks 10x tarif cuci item terkait.',
        bank_name: '',
        bank_account_number: '',
        bank_account_holder: '',
        qris_image: null,
        qris_preview: null,
        remove_qris: false,
    };
}

export function BranchesPackagesWindow({ state, service, notify, reload, onOpenWindow, initialTab, tabTrigger }) {
    const [tab, setTab] = useState(initialTab || 'branches');
    const [editingBranchId, setEditingBranchId] = useState(null);
    const [bForm, setBForm] = useState(() => makeEmptyBranchForm());
    const [editingPkgId, setEditingPkgId] = useState(null);
    const [pkgSearch, setPkgSearch] = useState('');
    const [pkgStatusFilter, setPkgStatusFilter] = useState('all');
    const [pForm, setPForm] = useState(() => makeEmptyPackageForm());
    const [locBranch, setLocBranch] = useState(null);
    const [locForm, setLocForm] = useState({ latitude: -6.2261, longitude: 106.8583, gps_radius_meters: 300 });
    const [upgradePrompt, setUpgradePrompt] = useState(null);
    const [newParfumText, setNewParfumText] = useState('');
    const defaultLandingCfg = (raw) => ({
        hero_badge: raw?.hero_badge || '',
        promo_banner: raw?.promo_banner || '',
        layout_style: raw?.layout_style || 'modern',
        highlights: Array.isArray(raw?.highlights) && raw.highlights.length > 0
            ? [...raw.highlights]
            : ['Cuci 1 Mesin 1 Pelanggan', 'Setrika Uap Rapi & Higienis', 'Antar-Jemput Tepat Waktu', 'Garansi Cuci Ulang 100%'],
        show_order_calculator: raw?.show_order_calculator !== false,
        show_testimonials: raw?.show_testimonials !== false,
    });
    const [newHighlightText, setNewHighlightText] = useState('');
    const [tForm, setTForm] = useState(() => ({
        name: state.tenant?.name || '',
        owner_name: state.tenant?.owner_name || '',
        phone_wa: state.tenant?.phone_wa || '',
        slug: state.tenant?.slug || '',
        tagline: state.tenant?.tagline || '',
        about_text: state.tenant?.about_text || '',
        operating_hours: state.tenant?.operating_hours || '',
        instagram_handle: state.tenant?.instagram_handle || '',
        accent_color: state.tenant?.accent_color || 'blue',
        landing_enabled: state.tenant?.landing_enabled !== false,
        wa_auto_notify: state.tenant?.wa_auto_notify !== false,
        owner_pin: '',
        parfum_options: state.tenant?.parfum_options?.length
            ? [...state.tenant.parfum_options]
            : ['Sakura Fresh', 'Sakura Lembut', 'Akasia Strong', 'Downy Mistik', 'Tanpa Parfum'],
        landing_config: defaultLandingCfg(state.tenant?.landing_config_json),
    }));
    const pkgFormRef = React.useRef(null);
    const branchFormRef = React.useRef(null);

    React.useEffect(() => {
        if (initialTab) {
            setTab(initialTab);
        }
    }, [initialTab, tabTrigger]);

    React.useEffect(() => {
        if (state.tenant) {
            setTForm({
                name: state.tenant.name || '',
                owner_name: state.tenant.owner_name || '',
                phone_wa: state.tenant.phone_wa || '',
                slug: state.tenant.slug || '',
                tagline: state.tenant.tagline || '',
                about_text: state.tenant.about_text || '',
                operating_hours: state.tenant.operating_hours || '',
                instagram_handle: state.tenant.instagram_handle || '',
                accent_color: state.tenant.accent_color || 'blue',
                landing_enabled: state.tenant.landing_enabled !== false,
                wa_auto_notify: state.tenant.wa_auto_notify !== false,
                owner_pin: '',
                parfum_options: state.tenant.parfum_options?.length
                    ? [...state.tenant.parfum_options]
                    : ['Sakura Fresh', 'Sakura Lembut', 'Akasia Strong', 'Downy Mistik', 'Tanpa Parfum'],
                landing_config: defaultLandingCfg(state.tenant.landing_config_json),
            });
        }
    }, [
        state.tenant?.name,
        state.tenant?.owner_name,
        state.tenant?.phone_wa,
        state.tenant?.slug,
        state.tenant?.tagline,
        state.tenant?.about_text,
        state.tenant?.operating_hours,
        state.tenant?.instagram_handle,
        state.tenant?.accent_color,
        state.tenant?.landing_enabled,
        state.tenant?.wa_auto_notify,
        JSON.stringify(state.tenant?.parfum_options || []),
        JSON.stringify(state.tenant?.landing_config_json || {}),
    ]);

    const branches = state.branches || [];
    const activeBranchesCount = branches.filter((b) => b.is_active !== false).length;
    const maxBranches = state.tenant?.max_branches || 3;

    const handleSaveBranch = async (e) => {
        e.preventDefault();
        try {
            const { qris_preview: _preview, qris_image: qrisImage, ...rest } = bForm;
            const payload = {
                ...rest,
                ...(qrisImage ? { qris_image: qrisImage } : {}),
                free_delivery_min_kg: Number(bForm.free_delivery_min_kg || 0),
                delivery_fee_flat: Number(bForm.delivery_fee_flat || 0),
                detergent_ml_per_kg: Number(bForm.detergent_ml_per_kg || 35),
            };
            const res = editingBranchId
                ? await service.updateBranch(editingBranchId, payload)
                : await service.storeBranch(payload);
            notify(res.message);
            setEditingBranchId(null);
            setBForm(makeEmptyBranchForm());
            setUpgradePrompt(null);
            await reload();
        } catch (err) {
            if (err.requires_upgrade || err.status === 402) {
                setUpgradePrompt(err.message);
            }
            notify(err.message, 'error');
        }
    };

    const handleStartEditBranch = (b) => {
        setEditingBranchId(b.id);
        setBForm({
            name: b.name || '',
            code: b.code || '',
            address: b.address || '',
            phone_wa: b.phone_wa || '',
            free_delivery_min_kg: Number(b.free_delivery_min_kg ?? 5),
            delivery_fee_flat: Number(b.delivery_fee_flat ?? 10000),
            detergent_ml_per_kg: Number(b.detergent_ml_per_kg ?? 35),
            receipt_footer_terms: b.receipt_footer_terms || '',
            bank_name: b.bank_name || '',
            bank_account_number: b.bank_account_number || '',
            bank_account_holder: b.bank_account_holder || '',
            qris_image: null,
            qris_preview: b.qris_url || null,
            remove_qris: false,
        });
        branchFormRef.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    };

    const handleToggleBranchActive = async (b) => {
        try {
            const res = await service.updateBranch(b.id, {
                name: b.name,
                code: b.code,
                address: b.address || '-',
                phone_wa: b.phone_wa || '-',
                is_active: !(b.is_active !== false),
            });
            notify(res.message);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleDeleteBranch = async (b) => {
        if (!window.confirm(`Hapus cabang "${b.name}"? Jika cabang sudah memiliki riwayat nota atau staf, statusnya akan dinonaktifkan.`)) return;
        try {
            const res = await service.deleteBranch(b.id);
            notify(res.message);
            if (editingBranchId === b.id) {
                setEditingBranchId(null);
                setBForm(makeEmptyBranchForm());
            }
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleSaveTenant = async (e) => {
        e.preventDefault();
        try {
            const res = await service.updateTenant({
                name: tForm.name,
                owner_name: tForm.owner_name,
                phone_wa: tForm.phone_wa,
                slug: tForm.slug,
                tagline: tForm.tagline,
                about_text: tForm.about_text,
                operating_hours: tForm.operating_hours,
                instagram_handle: tForm.instagram_handle,
                accent_color: tForm.accent_color,
                landing_enabled: Boolean(tForm.landing_enabled),
                wa_auto_notify: Boolean(tForm.wa_auto_notify),
                owner_pin: tForm.owner_pin ? tForm.owner_pin : null,
                parfum_options: tForm.parfum_options,
            });
            notify(res.message);
            setTForm((prev) => ({ ...prev, owner_pin: '' }));
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleAddParfumOption = () => {
        const val = newParfumText.trim();
        if (!val) return;
        if (tForm.parfum_options.some((p) => p.toLowerCase() === val.toLowerCase())) {
            setNewParfumText('');
            return;
        }
        setTForm((prev) => ({ ...prev, parfum_options: [...prev.parfum_options, val] }));
        setNewParfumText('');
    };

    const handleSaveLocation = async (e) => {
        e.preventDefault();
        try {
            const res = await service.updateBranchLocation(locBranch.id, locForm);
            notify(res.message);
            setLocBranch(null);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleUseBrowserGps = () => {
        if (!navigator.geolocation) {
            notify('Browser tidak mendukung GPS otomatis, silakan isi koordinat manual.', 'error');
            return;
        }
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                setLocForm({
                    ...locForm,
                    latitude: Number(pos.coords.latitude.toFixed(6)),
                    longitude: Number(pos.coords.longitude.toFixed(6)),
                });
                notify('Titik koordinat GPS ruko saat ini berhasil diambil!');
            },
            () => notify('Gagal mengambil GPS perangkat, gunakan angka koordinat.', 'error')
        );
    };

    const handleSavePkg = async (e) => {
        e.preventDefault();
        try {
            const payload = {
                ...pForm,
                price: Number(pForm.price || 0),
                min_qty: Number(pForm.min_qty || 1),
                estimated_hours: Number(pForm.estimated_hours || 48),
                commission_wash_per_unit: Number(pForm.commission_wash_per_unit || 0),
                commission_iron_per_unit: Number(pForm.commission_iron_per_unit || 0),
                commission_pack_per_unit: Number(pForm.commission_pack_per_unit ?? 200),
            };
            const res = editingPkgId
                ? await service.updatePackage(editingPkgId, payload)
                : await service.storePackage(payload);
            notify(res.message);
            setEditingPkgId(null);
            setPForm(makeEmptyPackageForm());
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleStartEditPkg = (p) => {
        setEditingPkgId(p.id);
        setPForm({
            name: p.name || '',
            category: p.category || 'kiloan',
            unit_type: p.unit_type || 'kg',
            price: Number(p.price || 0),
            min_qty: Number(p.min_qty || 1),
            estimated_hours: Number(p.estimated_hours || 48),
            commission_wash_per_unit: Number(p.commission_wash_per_unit || 0),
            commission_iron_per_unit: Number(p.commission_iron_per_unit || 0),
            commission_pack_per_unit: Number(p.commission_pack_per_unit ?? 200),
            is_active: p.is_active !== false,
        });
        pkgFormRef.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    };

    const handleTogglePkgActive = async (p) => {
        try {
            const res = await service.updatePackage(p.id, {
                name: p.name,
                category: p.category || 'kiloan',
                unit_type: p.unit_type || 'kg',
                price: Number(p.price || 0),
                min_qty: Number(p.min_qty || 1),
                estimated_hours: Number(p.estimated_hours || 48),
                commission_wash_per_unit: Number(p.commission_wash_per_unit || 0),
                commission_iron_per_unit: Number(p.commission_iron_per_unit || 0),
                commission_pack_per_unit: Number(p.commission_pack_per_unit ?? 200),
                is_active: !(p.is_active !== false),
            });
            notify(res.message);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleDeletePkg = async (p) => {
        if (!window.confirm(`Hapus paket "${p.name}"? Jika sudah pernah dipakai di nota, paket akan otomatis dinonaktifkan.`)) {
            return;
        }
        try {
            const res = await service.deletePackage(p.id);
            notify(res.message);
            if (editingPkgId === p.id) {
                setEditingPkgId(null);
                setPForm(makeEmptyPackageForm());
            }
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const filteredPackages = (state.packages || []).filter((p) => {
        const isAct = p.is_active !== false;
        if (pkgStatusFilter === 'active' && !isAct) return false;
        if (pkgStatusFilter === 'inactive' && isAct) return false;
        const q = pkgSearch.trim().toLowerCase();
        if (!q) return true;
        return (
            String(p.name || '').toLowerCase().includes(q) ||
            String(p.category || '').toLowerCase().includes(q) ||
            String(p.unit_type || '').toLowerCase().includes(q)
        );
    });

    return (
        <div className="space-y-5">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3.5">
                <div className="flex w-full sm:w-auto overflow-x-auto no-scrollbar rounded-xl bg-slate-100 p-1.5 border border-slate-200 text-xs sm:text-sm gap-1">
                    <button onClick={() => setTab('branches')} className={`whitespace-nowrap shrink-0 px-3.5 sm:px-4 py-2 rounded-lg font-medium ${tab === 'branches' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'}`}>
                        Cabang & GPS ({activeBranchesCount}/{maxBranches})
                    </button>
                    <button onClick={() => setTab('packages')} className={`whitespace-nowrap shrink-0 px-3.5 sm:px-4 py-2 rounded-lg font-medium ${tab === 'packages' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'}`}>
                        Harga Paket
                    </button>
                    <button onClick={() => setTab('profile')} className={`whitespace-nowrap shrink-0 px-3.5 sm:px-4 py-2 rounded-lg font-medium ${tab === 'profile' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'}`}>
                        Profil & Parfum
                    </button>
                </div>
                <span className="text-xs sm:text-sm text-slate-500">Gratis 3 cabang pertama pada paket Rp 100.000/bulan</span>
            </div>

            {upgradePrompt && (
                <div className="bg-amber-50 border border-amber-300 rounded-xl p-5 flex flex-wrap items-center justify-between gap-3 text-sm sm:text-base">
                    <div className="text-amber-900 font-medium max-w-lg">{upgradePrompt}</div>
                    <button onClick={() => onOpenWindow('billing')} className="px-4 py-2.5 rounded-lg bg-amber-500 text-slate-950 font-semibold text-sm">
                        Lihat Paket Rp 500rb
                    </button>
                </div>
            )}

            {tab === 'branches' ? (
                <div className="space-y-4">
                    {locBranch && (
                        <form onSubmit={handleSaveLocation} className="bg-blue-50/70 border border-blue-200 rounded-xl p-5 space-y-4 text-sm sm:text-base">
                            <div className="flex items-center justify-between">
                                <span className="font-semibold text-slate-900">
                                    Atur Titik Koordinat Absensi GPS dan Toleransi Radius, {locBranch.name}
                                </span>
                                <button type="button" onClick={() => setLocBranch(null)} className="text-sm font-medium text-slate-500 hover:text-slate-800">
                                    Tutup
                                </button>
                            </div>
                            <GojekPinPicker
                                latitude={locForm.latitude}
                                longitude={locForm.longitude}
                                radiusMeters={Number(locForm.gps_radius_meters || 300)}
                                pinLabel={`Ruko: ${locBranch.code}`}
                                height="250px"
                                onChange={({ latitude, longitude }) =>
                                    setLocForm((prev) => ({ ...prev, latitude, longitude }))
                                }
                            />
                            <div className="grid sm:grid-cols-3 gap-3.5">
                                <div>
                                    <label className="block text-sm text-slate-600 mb-1.5">Latitude</label>
                                    <input
                                        type="number"
                                        step="any"
                                        required
                                        value={locForm.latitude}
                                        onChange={(e) => setLocForm({ ...locForm, latitude: e.target.value })}
                                        className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm text-slate-600 mb-1.5">Longitude</label>
                                    <input
                                        type="number"
                                        step="any"
                                        required
                                        value={locForm.longitude}
                                        onChange={(e) => setLocForm({ ...locForm, longitude: e.target.value })}
                                        className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm text-slate-600 mb-1.5">Toleransi Radius (Meter)</label>
                                    <input
                                        type="number"
                                        min="50"
                                        max="2000"
                                        required
                                        value={locForm.gps_radius_meters}
                                        onChange={(e) => setLocForm({ ...locForm, gps_radius_meters: e.target.value })}
                                        className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white font-semibold"
                                    />
                                </div>
                            </div>
                            <div className="flex flex-wrap gap-2.5">
                                <button
                                    type="button"
                                    onClick={handleUseBrowserGps}
                                    className="px-4 py-2.5 rounded-lg bg-white border border-slate-300 hover:bg-slate-50 text-slate-800 font-medium text-sm"
                                >
                                    Ambil Titik GPS Perangkat Saat Ini
                                </button>
                                <button type="submit" className="px-5 py-2.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold text-sm">
                                    Simpan Lokasi & Radius
                                </button>
                            </div>
                        </form>
                    )}

                    <form ref={branchFormRef} onSubmit={handleSaveBranch} className="bg-slate-50 border border-slate-200 rounded-xl p-5 space-y-3.5 text-sm sm:text-base">
                        <div className="flex items-center justify-between">
                            <span className="font-semibold text-slate-800">
                                {editingBranchId ? `Edit Cabang: ${bForm.name}` : 'Tambah Cabang Baru'}
                            </span>
                            {editingBranchId && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        setEditingBranchId(null);
                                        setBForm(makeEmptyBranchForm());
                                    }}
                                    className="text-xs sm:text-sm font-semibold text-slate-500 hover:text-slate-800"
                                >
                                    Batal Edit
                                </button>
                            )}
                        </div>
                        <div className="grid sm:grid-cols-2 gap-3">
                            <input required placeholder="Kode Cabang (misal: CBG-03)" value={bForm.code} onChange={(e) => setBForm({ ...bForm, code: e.target.value })} className="px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white" />
                            <input required placeholder="Nama Cabang" value={bForm.name} onChange={(e) => setBForm({ ...bForm, name: e.target.value })} className="px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white" />
                            <input required placeholder="Alamat Cabang" value={bForm.address} onChange={(e) => setBForm({ ...bForm, address: e.target.value })} className="px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white" />
                            <input required placeholder="Nomor WhatsApp Cabang" value={bForm.phone_wa} onChange={(e) => setBForm({ ...bForm, phone_wa: e.target.value })} className="px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white" />
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Minimal Gratis Ongkir (Kg)</label>
                                <input type="number" step="0.5" min="0" value={bForm.free_delivery_min_kg} onChange={(e) => setBForm({ ...bForm, free_delivery_min_kg: e.target.value })} className="w-full px-3.5 py-2 rounded-lg border border-slate-300 bg-white" />
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Tarif Ongkir Antar-Jemput Flat (Rp)</label>
                                <input type="number" min="0" value={bForm.delivery_fee_flat} onChange={(e) => setBForm({ ...bForm, delivery_fee_flat: e.target.value })} className="w-full px-3.5 py-2 rounded-lg border border-slate-300 bg-white" />
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Takaran Deterjen per Kg (ml)</label>
                                <input type="number" min="1" max="500" value={bForm.detergent_ml_per_kg} onChange={(e) => setBForm({ ...bForm, detergent_ml_per_kg: e.target.value })} className="w-full px-3.5 py-2 rounded-lg border border-slate-300 bg-white" />
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Syarat / Footer Nota Pelanggan</label>
                                <input placeholder="Ketentuan klaim di nota..." value={bForm.receipt_footer_terms} onChange={(e) => setBForm({ ...bForm, receipt_footer_terms: e.target.value })} className="w-full px-3.5 py-2 rounded-lg border border-slate-300 bg-white" />
                            </div>
                        </div>
                        <div className="rounded-xl border border-blue-200 bg-blue-50/50 p-4 space-y-3">
                            <div>
                                <div className="font-bold text-slate-900 text-sm sm:text-base flex items-center gap-2">
                                    <CreditCard className="w-4 h-4 text-blue-700" /> Pembayaran Non-Tunai ke Toko
                                </div>
                                <p className="text-xs text-slate-500 mt-0.5">
                                    Pelanggan bayar langsung ke QRIS / rekening Anda (bukan lewat platform). Tampil di layar kasir, nota digital, dan pesan WA untuk nota yang belum lunas.
                                </p>
                            </div>
                            <div className="grid sm:grid-cols-[auto_1fr] gap-4 items-start">
                                <div className="flex flex-col items-center gap-2">
                                    {bForm.qris_preview ? (
                                        <img src={bForm.qris_preview} alt="QRIS" className="w-32 h-32 rounded-lg bg-white border border-slate-200 p-1 object-contain" />
                                    ) : (
                                        <div className="w-32 h-32 rounded-lg border-2 border-dashed border-slate-300 bg-white flex items-center justify-center text-center text-xs text-slate-400 p-2">
                                            Belum ada QRIS
                                        </div>
                                    )}
                                    <label className="px-3 py-1.5 rounded-lg border border-blue-300 bg-white text-blue-700 text-xs font-semibold cursor-pointer">
                                        {bForm.qris_preview ? 'Ganti QRIS' : 'Upload QRIS'}
                                        <input
                                            type="file"
                                            accept="image/png,image/jpeg,image/webp"
                                            className="hidden"
                                            onChange={async (e) => {
                                                const file = e.target.files?.[0];
                                                e.target.value = '';
                                                if (!file) return;
                                                try {
                                                    const img = await compressImageToWebP(file, { maxDim: 1000, quality: 0.92 });
                                                    setBForm((prev) => ({ ...prev, qris_image: img.dataUrl, qris_preview: img.dataUrl, remove_qris: false }));
                                                } catch (err) {
                                                    notify('Gambar QRIS gagal dibaca. Coba file PNG/JPG lain.', 'error');
                                                }
                                            }}
                                        />
                                    </label>
                                    {bForm.qris_preview && (
                                        <button
                                            type="button"
                                            onClick={() => setBForm((prev) => ({ ...prev, qris_image: null, qris_preview: null, remove_qris: true }))}
                                            className="text-xs font-semibold text-red-700"
                                        >
                                            Hapus QRIS
                                        </button>
                                    )}
                                </div>
                                <div className="grid sm:grid-cols-2 gap-3 text-sm">
                                    <div>
                                        <label className="block text-xs text-slate-500 mb-1">Nama Bank / E-wallet</label>
                                        <input placeholder="BCA, BRI, Mandiri, DANA..." value={bForm.bank_name} onChange={(e) => setBForm({ ...bForm, bank_name: e.target.value })} className="w-full px-3.5 py-2 rounded-lg border border-slate-300 bg-white" />
                                    </div>
                                    <div>
                                        <label className="block text-xs text-slate-500 mb-1">Nomor Rekening</label>
                                        <input inputMode="numeric" placeholder="1234567890" value={bForm.bank_account_number} onChange={(e) => setBForm({ ...bForm, bank_account_number: e.target.value })} className="w-full px-3.5 py-2 rounded-lg border border-slate-300 bg-white font-mono" />
                                    </div>
                                    <div className="sm:col-span-2">
                                        <label className="block text-xs text-slate-500 mb-1">Atas Nama</label>
                                        <input placeholder="Nama pemilik rekening" value={bForm.bank_account_holder} onChange={(e) => setBForm({ ...bForm, bank_account_holder: e.target.value })} className="w-full px-3.5 py-2 rounded-lg border border-slate-300 bg-white" />
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <button type="submit" className="px-5 py-2.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold text-sm sm:text-base">
                                {editingBranchId ? 'Simpan Perubahan Cabang' : '+ Tambah Cabang'}
                            </button>
                            {editingBranchId && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        setEditingBranchId(null);
                                        setBForm(makeEmptyBranchForm());
                                    }}
                                    className="px-4 py-2.5 rounded-lg border border-slate-300 bg-white text-slate-700 font-medium text-sm sm:text-base"
                                >
                                    Batal
                                </button>
                            )}
                        </div>
                    </form>

                    <div className="space-y-3">
                        {branches.map((b) => {
                            const isAct = b.is_active !== false;
                            return (
                                <div key={b.id} className={`border rounded-xl p-5 flex flex-wrap justify-between items-center gap-3 text-sm sm:text-base ${isAct ? 'bg-white border-slate-200' : 'bg-slate-50 border-slate-200 opacity-80'}`}>
                                    <div className="space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-semibold text-slate-900">{b.name} ({b.code})</span>
                                            {b.is_main && (
                                                <span className="text-xs px-2 py-0.5 rounded bg-blue-100 text-blue-800 font-semibold">Utama</span>
                                            )}
                                            {(b.qris_url || b.bank_account_number) && (
                                                <span className="text-xs px-2 py-0.5 rounded bg-violet-100 text-violet-800 font-semibold">
                                                    {b.qris_url ? 'QRIS' : ''}
                                                    {b.qris_url && b.bank_account_number ? ' + ' : ''}
                                                    {b.bank_account_number ? 'Rekening' : ''}
                                                </span>
                                            )}
                                            <span className={`text-xs px-2 py-0.5 rounded font-semibold ${isAct ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600'}`}>
                                                {isAct ? 'Aktif' : 'Nonaktif'}
                                            </span>
                                        </div>
                                        <div className="text-slate-500 text-xs sm:text-sm">
                                            {b.address} • WA: {b.phone_wa || '-'} • Ongkir {formatRp(b.delivery_fee_flat ?? 10000)} (Gratis ≥ {b.free_delivery_min_kg ?? 5}kg) • Radius GPS {b.gps_radius_meters || 300}m
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2 text-xs">
                                        <button
                                            type="button"
                                            onClick={() => handleStartEditBranch(b)}
                                            className="px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold inline-flex items-center gap-1"
                                        >
                                            <Edit3 className="w-3.5 h-3.5" /> Edit
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setLocBranch(b);
                                                setLocForm({
                                                    latitude: b.latitude || -6.2261,
                                                    longitude: b.longitude || 106.8583,
                                                    gps_radius_meters: b.gps_radius_meters || 300,
                                                });
                                            }}
                                            className="px-3 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold"
                                        >
                                            Set GPS
                                        </button>
                                        {!b.is_main && (
                                            <>
                                                <button
                                                    type="button"
                                                    onClick={() => handleToggleBranchActive(b)}
                                                    className={`px-3 py-2 rounded-lg border font-semibold ${isAct ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800'}`}
                                                >
                                                    {isAct ? 'Nonaktifkan' : 'Aktifkan'}
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => handleDeleteBranch(b)}
                                                    className="px-3 py-2 rounded-lg border border-red-200 bg-white hover:bg-red-50 text-red-700 font-semibold inline-flex items-center gap-1"
                                                >
                                                    <Trash2 className="w-3.5 h-3.5" /> Hapus
                                                </button>
                                            </>
                                        )}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                </div>
            ) : tab === 'profile' ? (
                <form onSubmit={handleSaveTenant} className="bg-slate-50 border border-slate-200 rounded-xl p-5 space-y-5 text-sm sm:text-base">
                    <div>
                        <h3 className="font-bold text-slate-900 text-base">Profil Usaha, PIN Keamanan Owner & Pilihan Parfum</h3>
                        <p className="text-xs sm:text-sm text-slate-500 mt-0.5">
                            Ubah nama laundry yang tampil di struk, ganti PIN pembatalan nota (Void), dan atur daftar parfum yang muncul di layar Kasir.
                        </p>
                    </div>

                    <div className="grid sm:grid-cols-2 gap-3.5">
                        <div>
                            <label className="block text-xs text-slate-500 mb-1">Nama Usaha Laundry *</label>
                            <input required value={tForm.name} onChange={(e) => setTForm({ ...tForm, name: e.target.value })} className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white font-semibold" />
                        </div>
                        <div>
                            <label className="block text-xs text-slate-500 mb-1">Nama Pemilik (Owner) *</label>
                            <input required value={tForm.owner_name} onChange={(e) => setTForm({ ...tForm, owner_name: e.target.value })} className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white" />
                        </div>
                        <div>
                            <label className="block text-xs text-slate-500 mb-1">Nomor WhatsApp Pusat</label>
                            <input value={tForm.phone_wa} onChange={(e) => setTForm({ ...tForm, phone_wa: e.target.value })} className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white" />
                        </div>
                        <div>
                            <label className="block text-xs text-slate-500 mb-1">PIN Owner Baru (Opsional, 4–6 angka)</label>
                            <input
                                type="password"
                                inputMode="numeric"
                                maxLength={6}
                                placeholder="Kosongkan jika tidak ganti PIN"
                                value={tForm.owner_pin}
                                onChange={(e) => setTForm({ ...tForm, owner_pin: e.target.value })}
                                className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white"
                            />
                        </div>
                    </div>

                    <div className="space-y-2.5 border-t border-slate-200 pt-4">
                        <label className="block font-semibold text-slate-800 text-sm">Daftar Pilihan Parfum di Kasir</label>
                        <div className="flex flex-wrap gap-2">
                            {tForm.parfum_options.map((opt) => (
                                <span key={opt} className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white border border-slate-300 text-slate-800 text-xs sm:text-sm font-medium">
                                    <span>{opt}</span>
                                    {tForm.parfum_options.length > 1 && (
                                        <button
                                            type="button"
                                            onClick={() => setTForm((prev) => ({ ...prev, parfum_options: prev.parfum_options.filter((item) => item !== opt) }))}
                                            className="text-slate-400 hover:text-red-600"
                                            title="Hapus parfum"
                                        >
                                            <X className="w-3.5 h-3.5" />
                                        </button>
                                    )}
                                </span>
                            ))}
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <input
                                placeholder="Tambah nama aroma parfum (misal: Lavender Soft)"
                                value={newParfumText}
                                onChange={(e) => setNewParfumText(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') {
                                        e.preventDefault();
                                        handleAddParfumOption();
                                    }
                                }}
                                className="flex-1 min-w-[220px] max-w-md px-3.5 py-2 rounded-lg border border-slate-300 bg-white text-sm"
                            />
                            <button
                                type="button"
                                onClick={handleAddParfumOption}
                                className="px-4 py-2 rounded-lg border border-blue-200 bg-blue-50 hover:bg-blue-100 text-blue-700 font-semibold text-xs sm:text-sm inline-flex items-center gap-1"
                            >
                                <Plus className="w-4 h-4" /> Tambah Aroma
                            </button>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-4">
                        <div>
                            <div className="flex items-center gap-2 font-bold text-slate-900 text-sm sm:text-base">
                                <MessageCircle className="w-4 h-4 text-emerald-600" />
                                <span>Notifikasi WA Otomatis ke Pelanggan</span>
                            </div>
                            <p className="text-xs text-slate-500 mt-0.5">
                                Kirim WA saat nota dibuat, cucian siap diambil, dan pembayaran lunas. Tiap pesan memakai 1 token WA (sisa: <strong>{state.tenant?.wa_token_balance ?? 0}</strong>).
                            </p>
                        </div>
                        <label className="inline-flex items-center gap-2 text-xs sm:text-sm font-semibold text-slate-700 cursor-pointer">
                            <input
                                type="checkbox"
                                checked={Boolean(tForm.wa_auto_notify)}
                                onChange={(e) => setTForm({ ...tForm, wa_auto_notify: e.target.checked })}
                                className="rounded border-slate-300 text-emerald-600"
                            />
                            <span>Aktifkan WA Otomatis</span>
                        </label>
                    </div>

                    <div className="space-y-3.5 border-t border-slate-200 pt-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <div className="flex items-center gap-2 font-bold text-slate-900 text-sm sm:text-base">
                                    <Globe className="w-4 h-4 text-blue-700" />
                                    <span>Landing Page Khusus Laundry</span>
                                </div>
                                <p className="text-xs text-slate-500 mt-0.5">
                                    Halaman publik berisi profil, daftar harga paket, pilihan parfum, dan lokasi cabang untuk dibagikan ke pelanggan.
                                </p>
                            </div>
                            <label className="inline-flex items-center gap-2 text-xs sm:text-sm font-semibold text-slate-700 cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={Boolean(tForm.landing_enabled)}
                                    onChange={(e) => setTForm({ ...tForm, landing_enabled: e.target.checked })}
                                    className="rounded border-slate-300 text-blue-700"
                                />
                                <span>Aktifkan Halaman Publik</span>
                            </label>
                        </div>

                        {tForm.slug && (
                            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 rounded-xl border border-blue-200 bg-blue-50/70 px-3.5 py-2.5 text-xs sm:text-sm">
                                <div className="min-w-0 break-all font-mono text-blue-900">
                                    {typeof window !== 'undefined' ? `${window.location.origin}/l/${tForm.slug}` : `/l/${tForm.slug}`}
                                </div>
                                <div className="flex shrink-0 items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={() => {
                                            const url = `${window.location.origin}/l/${tForm.slug}`;
                                            navigator.clipboard?.writeText(url);
                                            notify('Link landing page disalin ke clipboard!');
                                        }}
                                        className="inline-flex flex-1 sm:flex-none justify-center items-center gap-1 rounded-lg border border-blue-300 bg-white px-3 py-1.5 text-xs font-semibold text-blue-800 hover:bg-blue-100"
                                    >
                                        <Copy className="w-3.5 h-3.5" /> Salin Link
                                    </button>
                                    {state.tenant?.slug && (
                                        <a
                                            href={`/l/${state.tenant.slug}`}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="inline-flex flex-1 sm:flex-none justify-center items-center gap-1 rounded-lg bg-blue-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-800"
                                        >
                                            <ExternalLink className="w-3.5 h-3.5" /> Buka
                                        </a>
                                    )}
                                </div>
                            </div>
                        )}

                        <div className="grid sm:grid-cols-2 gap-3.5">
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Slug URL Halaman (huruf kecil &amp; tanda hubung)</label>
                                <input
                                    value={tForm.slug}
                                    onChange={(e) => setTForm({ ...tForm, slug: e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, '') })}
                                    placeholder="misal: berkah-bersih-laundry"
                                    className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white font-mono text-sm"
                                />
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Jam Operasional</label>
                                <input
                                    value={tForm.operating_hours}
                                    onChange={(e) => setTForm({ ...tForm, operating_hours: e.target.value })}
                                    placeholder="misal: Setiap Hari · 07.00 – 21.00 WIB"
                                    className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white"
                                />
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Tagline Singkat</label>
                                <input
                                    value={tForm.tagline}
                                    onChange={(e) => setTForm({ ...tForm, tagline: e.target.value })}
                                    placeholder="misal: Cucian Bersih, Wangi Tahan Lama & Cepat"
                                    className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white"
                                />
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Username Instagram (Opsional)</label>
                                <input
                                    value={tForm.instagram_handle}
                                    onChange={(e) => setTForm({ ...tForm, instagram_handle: e.target.value })}
                                    placeholder="misal: @berkahbersih.laundry"
                                    className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white"
                                />
                            </div>
                        </div>

                        <div>
                            <label className="block text-xs text-slate-500 mb-1">Deskripsi Tentang Laundry</label>
                            <textarea
                                rows={2}
                                value={tForm.about_text}
                                onChange={(e) => setTForm({ ...tForm, about_text: e.target.value })}
                                placeholder="Ceritakan keunggulan laundry Anda (mesin modern, setrika uap, antar-jemput gratis, dll.)"
                                className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white text-sm"
                            />
                        </div>

                        <div>
                            <label className="block text-xs text-slate-500 mb-1.5">Warna Tema Halaman</label>
                            <div className="flex flex-wrap gap-2">
                                {[
                                    { id: 'blue', label: 'Biru', dot: 'bg-blue-700' },
                                    { id: 'emerald', label: 'Hijau Emerald', dot: 'bg-emerald-700' },
                                    { id: 'violet', label: 'Ungu Violet', dot: 'bg-violet-700' },
                                    { id: 'amber', label: 'Kuning Amber', dot: 'bg-amber-600' },
                                    { id: 'rose', label: 'Merah Rose', dot: 'bg-rose-600' },
                                    { id: 'slate', label: 'Hitam Slate', dot: 'bg-slate-900' },
                                ].map((c) => (
                                    <button
                                        key={c.id}
                                        type="button"
                                        onClick={() => setTForm({ ...tForm, accent_color: c.id })}
                                        className={`inline-flex items-center gap-2 px-3 py-1.5 rounded-lg border text-xs font-semibold transition ${
                                            tForm.accent_color === c.id
                                                ? 'border-slate-900 bg-white text-slate-900 ring-2 ring-slate-900/15'
                                                : 'border-slate-300 bg-white text-slate-600 hover:bg-slate-100'
                                        }`}
                                    >
                                        <span className={`size-3 rounded-full ${c.dot}`} />
                                        {c.label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        {/* Kustomisasi Tampilan & Fitur Interaktif Landing Page */}
                        <div className="space-y-3.5 pt-3 border-t border-slate-200/80">
                            <div>
                                <label className="block text-xs text-slate-500 mb-1.5">Gaya Tampilan Halaman</label>
                                <div className="grid grid-cols-3 gap-2">
                                    {[
                                        { id: 'modern', label: 'Modern Terang', desc: 'Bersih & cerah' },
                                        { id: 'bold', label: 'Bold Kontras', desc: 'Hero gelap elegan' },
                                        { id: 'warm', label: 'Hangat Cream', desc: 'Ramah & santai' },
                                    ].map((st) => (
                                        <button
                                            key={st.id}
                                            type="button"
                                            onClick={() =>
                                                setTForm((prev) => ({
                                                    ...prev,
                                                    landing_config: { ...prev.landing_config, layout_style: st.id },
                                                }))
                                            }
                                            className={`p-2.5 rounded-xl border text-left transition ${
                                                tForm.landing_config?.layout_style === st.id
                                                    ? 'border-blue-700 bg-blue-50/70 text-blue-900 ring-1 ring-blue-700/20'
                                                    : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                                            }`}
                                        >
                                            <div className="text-xs font-bold">{st.label}</div>
                                            <div className="text-[11px] text-slate-500">{st.desc}</div>
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div className="grid sm:grid-cols-2 gap-3">
                                <div>
                                    <label className="block text-xs text-slate-500 mb-1">Banner Promo Atas (Opsional)</label>
                                    <input
                                        value={tForm.landing_config?.promo_banner || ''}
                                        onChange={(e) =>
                                            setTForm((prev) => ({
                                                ...prev,
                                                landing_config: { ...prev.landing_config, promo_banner: e.target.value },
                                            }))
                                        }
                                        placeholder="misal: Gratis antar-jemput min. 3kg!"
                                        className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="block text-xs text-slate-500 mb-1">Badge Hero (Opsional)</label>
                                    <input
                                        value={tForm.landing_config?.hero_badge || ''}
                                        onChange={(e) =>
                                            setTForm((prev) => ({
                                                ...prev,
                                                landing_config: { ...prev.landing_config, hero_badge: e.target.value },
                                            }))
                                        }
                                        placeholder="misal: Buka & Siap Jemput Sekarang"
                                        className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white text-sm"
                                    />
                                </div>
                            </div>

                            <div className="space-y-2">
                                <label className="block text-xs text-slate-500">Poin Keunggulan Laundry (Maks. 6)</label>
                                <div className="flex flex-wrap gap-2">
                                    {(tForm.landing_config?.highlights || []).map((hl, idx) => (
                                        <span key={idx} className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white border border-slate-300 text-slate-800 text-xs font-medium">
                                            <span>{hl}</span>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setTForm((prev) => ({
                                                        ...prev,
                                                        landing_config: {
                                                            ...prev.landing_config,
                                                            highlights: prev.landing_config.highlights.filter((_, i) => i !== idx),
                                                        },
                                                    }))
                                                }
                                                className="text-slate-400 hover:text-red-600"
                                            >
                                                <X className="w-3.5 h-3.5" />
                                            </button>
                                        </span>
                                    ))}
                                </div>
                                {(tForm.landing_config?.highlights || []).length < 6 && (
                                    <div className="flex gap-2">
                                        <input
                                            placeholder="Tambah keunggulan (misal: Express 6 Jam Jadi)"
                                            value={newHighlightText}
                                            onChange={(e) => setNewHighlightText(e.target.value)}
                                            onKeyDown={(e) => {
                                                if (e.key === 'Enter') {
                                                    e.preventDefault();
                                                    const val = newHighlightText.trim();
                                                    if (!val) return;
                                                    setTForm((prev) => ({
                                                        ...prev,
                                                        landing_config: {
                                                            ...prev.landing_config,
                                                            highlights: [...(prev.landing_config?.highlights || []), val].slice(0, 6),
                                                        },
                                                    }));
                                                    setNewHighlightText('');
                                                }
                                            }}
                                            className="flex-1 px-3.5 py-2 rounded-lg border border-slate-300 bg-white text-sm"
                                        />
                                        <button
                                            type="button"
                                            onClick={() => {
                                                const val = newHighlightText.trim();
                                                if (!val) return;
                                                setTForm((prev) => ({
                                                    ...prev,
                                                    landing_config: {
                                                        ...prev.landing_config,
                                                        highlights: [...(prev.landing_config?.highlights || []), val].slice(0, 6),
                                                    },
                                                }));
                                                setNewHighlightText('');
                                            }}
                                            className="px-3.5 py-2 rounded-lg border border-blue-200 bg-blue-50 text-blue-700 font-semibold text-xs shrink-0"
                                        >
                                            + Tambah
                                        </button>
                                    </div>
                                )}
                            </div>

                            <div className="flex flex-wrap gap-4 pt-1">
                                <label className="inline-flex items-center gap-2 text-xs sm:text-sm font-medium text-slate-700 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={tForm.landing_config?.show_order_calculator !== false}
                                        onChange={(e) =>
                                            setTForm((prev) => ({
                                                ...prev,
                                                landing_config: { ...prev.landing_config, show_order_calculator: e.target.checked },
                                            }))
                                        }
                                        className="rounded border-slate-300 text-blue-700"
                                    />
                                    <span>Tampilkan Kalkulator Estimasi &amp; Pesan WA</span>
                                </label>
                                <label className="inline-flex items-center gap-2 text-xs sm:text-sm font-medium text-slate-700 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={tForm.landing_config?.show_testimonials !== false}
                                        onChange={(e) =>
                                            setTForm((prev) => ({
                                                ...prev,
                                                landing_config: { ...prev.landing_config, show_testimonials: e.target.checked },
                                            }))
                                        }
                                        className="rounded border-slate-300 text-blue-700"
                                    />
                                    <span>Tampilkan Ulasan Pelanggan</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <button type="submit" className="px-5 py-2.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold text-sm sm:text-base">
                        Simpan Profil Toko &amp; Landing Page
                    </button>
                </form>
            ) : (
                <div className="space-y-4">
                    <form ref={pkgFormRef} onSubmit={handleSavePkg} className="bg-slate-50 border border-slate-200 rounded-xl p-5 space-y-3.5 text-sm sm:text-base">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <span className="font-semibold text-slate-800">
                                {editingPkgId ? `Edit Paket Layanan: ${pForm.name}` : 'Buat Paket Layanan Baru'}
                            </span>
                            {editingPkgId && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        setEditingPkgId(null);
                                        setPForm(makeEmptyPackageForm());
                                    }}
                                    className="text-xs sm:text-sm font-semibold text-slate-500 hover:text-slate-800"
                                >
                                    Batal Edit
                                </button>
                            )}
                        </div>
                        <div className="grid sm:grid-cols-3 gap-3">
                            <input required placeholder="Nama Paket" value={pForm.name} onChange={(e) => setPForm({ ...pForm, name: e.target.value })} className="sm:col-span-2 px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white" />
                            <input type="number" required min="500" placeholder="Harga (Rp)" value={pForm.price} onChange={(e) => setPForm({ ...pForm, price: e.target.value })} className="px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white" />
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Satuan Ukur</label>
                                <select
                                    value={pForm.unit_type}
                                    onChange={(e) => {
                                        const u = e.target.value;
                                        const cat = pForm.category === 'express' ? 'express' : u === 'pcs' ? 'satuan' : u === 'm2' ? 'meteran' : 'kiloan';
                                        setPForm({ ...pForm, unit_type: u, category: cat });
                                    }}
                                    className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white"
                                >
                                    <option value="kg">Kiloan (per Kg)</option>
                                    <option value="pcs">Satuan (per Potong / Pcs)</option>
                                    <option value="m2">Meteran (per m² / P×L)</option>
                                </select>
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Kategori Layanan</label>
                                <select
                                    value={pForm.category}
                                    onChange={(e) => setPForm({ ...pForm, category: e.target.value })}
                                    className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white"
                                >
                                    <option value="kiloan">Kiloan Reguler</option>
                                    <option value="satuan">Satuan</option>
                                    <option value="meteran">Meteran</option>
                                    <option value="express">Express / Kilat</option>
                                </select>
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Minimal Order (Kg/Pcs)</label>
                                <input
                                    type="number"
                                    step="0.5"
                                    min="0.5"
                                    max="100"
                                    required
                                    value={pForm.min_qty}
                                    onChange={(e) => setPForm({ ...pForm, min_qty: e.target.value })}
                                    className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white font-semibold"
                                />
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Estimasi Selesai (Jam)</label>
                                <input
                                    type="number"
                                    min="1"
                                    required
                                    value={pForm.estimated_hours}
                                    onChange={(e) => setPForm({ ...pForm, estimated_hours: e.target.value })}
                                    className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white"
                                />
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Komisi Cuci (Rp)</label>
                                <input type="number" required min="0" value={pForm.commission_wash_per_unit} onChange={(e) => setPForm({ ...pForm, commission_wash_per_unit: e.target.value })} className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white" />
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Komisi Setrika (Rp)</label>
                                <input type="number" required min="0" value={pForm.commission_iron_per_unit} onChange={(e) => setPForm({ ...pForm, commission_iron_per_unit: e.target.value })} className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white" />
                            </div>
                            <div>
                                <label className="block text-xs text-slate-500 mb-1">Komisi Packing (Rp)</label>
                                <input type="number" required min="0" value={pForm.commission_pack_per_unit} onChange={(e) => setPForm({ ...pForm, commission_pack_per_unit: e.target.value })} className="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white" />
                            </div>
                        </div>
                        <div className="flex flex-wrap items-center gap-3">
                            <button type="submit" className="px-5 py-2.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold text-sm sm:text-base">
                                {editingPkgId ? 'Simpan Perubahan Paket' : '+ Simpan Paket'}
                            </button>
                            {editingPkgId && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        setEditingPkgId(null);
                                        setPForm(makeEmptyPackageForm());
                                    }}
                                    className="px-4 py-2.5 rounded-lg border border-slate-300 bg-white text-slate-700 font-medium text-sm sm:text-base"
                                >
                                    Batal Edit
                                </button>
                            )}
                        </div>
                    </form>

                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="relative flex-1 min-w-[220px] max-w-sm">
                            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input
                                type="text"
                                placeholder="Cari nama paket, kategori, atau satuan..."
                                value={pkgSearch}
                                onChange={(e) => setPkgSearch(e.target.value)}
                                className="w-full pl-9 pr-3.5 py-2 rounded-lg border border-slate-300 bg-white text-sm"
                            />
                        </div>
                        <div className="inline-flex rounded-lg bg-slate-100 p-1 border border-slate-200 text-xs font-semibold">
                            {[
                                { id: 'all', label: 'Semua' },
                                { id: 'active', label: 'Aktif' },
                                { id: 'inactive', label: 'Nonaktif' },
                            ].map((f) => (
                                <button
                                    key={f.id}
                                    type="button"
                                    onClick={() => setPkgStatusFilter(f.id)}
                                    className={`px-3 py-1.5 rounded-md ${pkgStatusFilter === f.id ? 'bg-white text-blue-700 shadow-2xs' : 'text-slate-600'}`}
                                >
                                    {f.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="grid sm:grid-cols-2 gap-3">
                        {filteredPackages.length === 0 ? (
                            <div className="sm:col-span-2 p-6 text-center text-sm text-slate-500 border border-dashed border-slate-300 rounded-xl bg-slate-50">
                                Tidak ada paket layanan yang cocok dengan filter.
                            </div>
                        ) : (
                            filteredPackages.map((p) => {
                                const isAct = p.is_active !== false;
                                return (
                                    <div key={p.id} className={`border rounded-xl p-4 flex flex-col justify-between gap-3 text-sm sm:text-base ${isAct ? 'bg-white border-slate-200' : 'bg-slate-50 border-slate-200 opacity-80'}`}>
                                        <div className="flex justify-between items-start gap-3">
                                            <div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-semibold text-slate-800">{p.name}</span>
                                                    <span className="text-xs px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 font-semibold uppercase">
                                                        {p.category}
                                                    </span>
                                                    <span className={`text-xs px-2 py-0.5 rounded font-semibold ${isAct ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600'}`}>
                                                        {isAct ? 'Aktif' : 'Nonaktif'}
                                                    </span>
                                                </div>
                                                <div className="text-slate-500 text-xs sm:text-sm mt-1">
                                                    Min. {p.min_qty || 1} {String(p.unit_type).toUpperCase()} • Estimasi {p.estimated_hours} jam • Komisi C:{formatRp(p.commission_wash_per_unit)} / S:{formatRp(p.commission_iron_per_unit)} / P:{formatRp(p.commission_pack_per_unit ?? 200)}
                                                </div>
                                            </div>
                                            <span className="font-semibold text-blue-700 shrink-0 tabular-nums">{formatRp(p.price)}/{p.unit_type}</span>
                                        </div>

                                        <div className="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-slate-100 text-xs">
                                            <button
                                                type="button"
                                                onClick={() => handleStartEditPkg(p)}
                                                className="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold inline-flex items-center gap-1"
                                            >
                                                <Edit3 className="w-3.5 h-3.5" /> Edit
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => handleTogglePkgActive(p)}
                                                className={`px-3 py-1.5 rounded-lg border font-semibold ${
                                                    isAct
                                                        ? 'border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-800'
                                                        : 'border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800'
                                                }`}
                                            >
                                                {isAct ? 'Nonaktifkan' : 'Aktifkan'}
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => handleDeletePkg(p)}
                                                className="px-3 py-1.5 rounded-lg border border-red-200 bg-white hover:bg-red-50 text-red-700 font-semibold inline-flex items-center gap-1"
                                            >
                                                <Trash2 className="w-3.5 h-3.5" /> Hapus
                                            </button>
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}

const METHOD_LABELS = {
    cash: 'Tunai / Laci Kasir',
    qris_toko: 'QRIS Toko',
    transfer: 'Transfer Bank',
    deposit: 'Potong Deposit',
    cod: 'COD Kurir',
    cash_or_owner: 'Laci / Rekening Owner',
    payroll: 'Pembayaran Gaji',
    other: 'Lainnya',
};

const EXPENSE_CAT_LABELS = {
    gas_listrik: 'Gas LPG, Listrik & Air',
    deterjen_parfum: 'Sabun, Parfum & Kimia',
    plastik_packing: 'Plastik, Hanger & Nota',
    servis_mesin: 'Servis Mesin',
    operasional: 'Operasional & Bensin',
    ganti_rugi_klaim: 'Ganti Rugi Komplain',
    payroll: 'Pembayaran Gaji',
};

const PROCESS_LABELS = {
    queued: 'Antri',
    washing: 'Cuci',
    drying: 'Kering',
    ironing: 'Setrika',
    ready: 'Siap Ambil',
    completed: 'Selesai',
    voided: 'Batal (Void)',
};

function toCsvCell(val) {
    const str = String(val ?? '').replace(/"/g, '""');
    return `"${str}"`;
}

function downloadCsvFile(filename, headers, rows) {
    const lines = [
        headers.map(toCsvCell).join(','),
        ...rows.map((r) => r.map(toCsvCell).join(',')),
    ];
    const blob = new Blob([`\uFEFF${lines.join('\n')}`], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

export function ReportsAuditWindow({ state, service, notify, onOpenReceipt }) {
    const nowObj = new Date();
    const todayStr = localDateStr(nowObj);
    const monthStartStr = `${nowObj.getFullYear()}-${String(nowObj.getMonth() + 1).padStart(2, '0')}-01`;

    const [tab, setTab] = useState('overview');
    const [dateFrom, setDateFrom] = useState(monthStartStr);
    const [dateTo, setDateTo] = useState(todayStr);
    const [branchScope, setBranchScope] = useState('all');
    const [ledger, setLedger] = useState(null);
    const [loadingLedger, setLoadingLedger] = useState(true);

    // Filter Tab Mutasi & Transaksi & Audit
    const [mutFilterType, setMutFilterType] = useState('all');
    const [mutFilterMethod, setMutFilterMethod] = useState('all');
    const [mutSearch, setMutSearch] = useState('');

    const [txSearch, setTxSearch] = useState('');
    const [txStatusFilter, setTxStatusFilter] = useState('all');
    const [txMethodFilter, setTxMethodFilter] = useState('all');
    const [auditSeverityFilter, setAuditSeverityFilter] = useState('all');

    React.useEffect(() => {
        let cancelled = false;
        const loadLedger = async () => {
            setLoadingLedger(true);
            try {
                const res = await service.getFinancialLedger({
                    date_from: dateFrom,
                    date_to: dateTo,
                    branch_id: branchScope,
                });
                if (!cancelled) {
                    setLedger(res);
                }
            } catch (err) {
                if (!cancelled && notify) {
                    notify(err.message || 'Gagal memuat laporan keuangan.', 'error');
                }
            } finally {
                if (!cancelled) {
                    setLoadingLedger(false);
                }
            }
        };
        loadLedger();
        return () => {
            cancelled = true;
        };
    }, [dateFrom, dateTo, branchScope, state?.orders?.length, state?.expenses?.length, state?.payrolls?.length, state?.closed_shifts?.length]);

    const applyPresetRange = (preset) => {
        const cur = new Date();
        const endStr = localDateStr(cur);
        if (preset === 'today') {
            setDateFrom(endStr);
            setDateTo(endStr);
        } else if (preset === '7d') {
            const start = new Date(cur.getTime() - 6 * 86400000);
            setDateFrom(localDateStr(start));
            setDateTo(endStr);
        } else if (preset === '30d') {
            const start = new Date(cur.getTime() - 29 * 86400000);
            setDateFrom(localDateStr(start));
            setDateTo(endStr);
        } else if (preset === 'month') {
            setDateFrom(`${cur.getFullYear()}-${String(cur.getMonth() + 1).padStart(2, '0')}-01`);
            setDateTo(endStr);
        } else if (preset === 'year') {
            setDateFrom(`${cur.getFullYear()}-01-01`);
            setDateTo(endStr);
        }
    };

    const summary = ledger?.summary || {
        paid_revenue: state.metrics?.branch_revenue || 0,
        expenses_total: state.metrics?.branch_expenses || 0,
        payroll_paid_total: 0,
        total_cash_out: state.metrics?.branch_expenses || 0,
        net_cashflow: state.metrics?.branch_net_profit || 0,
        unpaid_receivables: state.metrics?.branch_unpaid || 0,
        voided_total: 0,
        voided_count: 0,
        orders_count: 0,
        paid_orders_count: 0,
        unpaid_orders_count: 0,
        total_weight_kg: 0,
        total_pieces: 0,
        shifts_diff_total: 0,
    };
    const byMethod = ledger?.by_payment_method || { cash: 0, qris_toko: 0, transfer: 0, deposit: 0, other: 0 };
    const expensesByCategory = ledger?.expenses_by_category || [];
    const branchBreakdown = ledger?.branch_breakdown || [];
    const dailyTrend = ledger?.daily_trend || [];
    const allMutations = ledger?.mutations || [];
    const allTransactions = ledger?.transactions || [];
    const closedShifts = ledger?.shifts || state.closed_shifts || [];
    const auditLogs = ledger?.audit_logs || state.audit_logs || [];

    const complaints = state.complaints || [];
    const activeComplaints = complaints.filter((c) => ['open', 'investigating'].includes(c.status));
    const totalCompensation = complaints.reduce((sum, c) => sum + Number(c.compensation_amount || 0), 0);

    const filteredMutations = allMutations.filter((m) => {
        if (mutFilterType !== 'all' && m.type !== mutFilterType) return false;
        if (mutFilterMethod !== 'all' && m.payment_method !== mutFilterMethod) return false;
        const q = mutSearch.trim().toLowerCase();
        if (!q) return true;
        return (
            String(m.ref_code || '').toLowerCase().includes(q) ||
            String(m.description || '').toLowerCase().includes(q) ||
            String(m.branch_name || '').toLowerCase().includes(q) ||
            String(m.category_label || '').toLowerCase().includes(q)
        );
    });

    const mutTotalIn = filteredMutations.filter((m) => m.type === 'in').reduce((s, m) => s + Number(m.amount || 0), 0);
    const mutTotalOut = filteredMutations.filter((m) => m.type === 'out').reduce((s, m) => s + Number(m.amount || 0), 0);

    const filteredTransactions = allTransactions.filter((tx) => {
        if (txStatusFilter === 'paid' && (tx.payment_status !== 'paid' || tx.process_status === 'voided')) return false;
        if (txStatusFilter === 'unpaid' && (tx.payment_status !== 'unpaid' || tx.process_status === 'voided')) return false;
        if (txStatusFilter === 'b2b' && (tx.payment_status !== 'b2b_billed' || tx.process_status === 'voided')) return false;
        if (txStatusFilter === 'voided' && tx.process_status !== 'voided') return false;
        if (txMethodFilter !== 'all' && tx.payment_method !== txMethodFilter) return false;
        const q = txSearch.trim().toLowerCase();
        if (!q) return true;
        return (
            String(tx.invoice_code || '').toLowerCase().includes(q) ||
            String(tx.customer?.name || '').toLowerCase().includes(q) ||
            String(tx.customer?.phone_wa || '').toLowerCase().includes(q) ||
            String(tx.branch_name || '').toLowerCase().includes(q)
        );
    });

    const filteredAuditLogs = auditLogs.filter((l) => auditSeverityFilter === 'all' || l.severity === auditSeverityFilter);

    const handleExportCsv = () => {
        if (tab === 'transactions') {
            downloadCsvFile(
                `transaksi-laundry-${dateFrom}-sd-${dateTo}.csv`,
                ['No Nota', 'Tanggal', 'Cabang', 'Pelanggan', 'No WA', 'Layanan', 'Berat (Kg)', 'Potong', 'Total (Rp)', 'Status Bayar', 'Metode', 'Status Proses'],
                filteredTransactions.map((tx) => [
                    tx.invoice_code,
                    String(tx.created_at || '').slice(0, 16).replace('T', ' '),
                    tx.branch_name || '-',
                    tx.customer?.name || '-',
                    tx.customer?.phone_wa || '-',
                    (tx.items || []).map((it) => `${it.package_name} (${it.qty} ${it.unit_type})`).join('; '),
                    tx.total_weight_kg || 0,
                    tx.total_pieces ?? '',
                    tx.total_amount || 0,
                    tx.process_status === 'voided' ? 'VOID' : tx.payment_status,
                    tx.payment_method || '-',
                    PROCESS_LABELS[tx.process_status] || tx.process_status,
                ])
            );
            notify?.('File CSV Riwayat Transaksi berhasil diunduh!');
            return;
        }

        downloadCsvFile(
            `mutasi-kas-${dateFrom}-sd-${dateTo}.csv`,
            ['Waktu', 'Referensi', 'Jenis', 'Cabang', 'Keterangan', 'Kategori/Metode', 'Masuk (Rp)', 'Keluar (Rp)', 'Saldo Berjalan (Rp)'],
            filteredMutations.map((m) => [
                String(m.occurred_at || '').slice(0, 19).replace('T', ' '),
                m.ref_code,
                m.type === 'in' ? 'MASUK' : 'KELUAR',
                m.branch_name,
                m.description,
                `${EXPENSE_CAT_LABELS[m.category_label] || m.category_label} (${METHOD_LABELS[m.payment_method] || m.payment_method})`,
                m.type === 'in' ? m.amount : 0,
                m.type === 'out' ? m.amount : 0,
                m.running_balance ?? 0,
            ])
        );
        notify?.('File CSV Buku Mutasi Kas berhasil diunduh!');
    };

    const maxDailyBar = Math.max(1, ...dailyTrend.map((d) => Math.max(d.cash_in || 0, d.cash_out || 0)));

    return (
        <div className="space-y-5">
            {activeComplaints.length > 0 && (
                <div className="p-4 rounded-xl bg-rose-50 border border-rose-300 text-rose-900 flex flex-wrap items-center justify-between gap-2 text-sm sm:text-base print:hidden">
                    <span>
                        <strong>Perhatian Owner:</strong> Terdapat <strong>{activeComplaints.length} komplain / laporan barang hilang</strong> yang masih terbuka (Total klaim tercatat: {formatRp(totalCompensation)}).
                    </span>
                </div>
            )}

            {/* Header Print Khusus PDF */}
            <div className="hidden print:block border-b border-slate-300 pb-3 mb-4">
                <div className="text-xs uppercase font-bold text-blue-700">{state.tenant?.name || 'KapanSaja Laundry'}</div>
                <h2 className="text-xl font-bold text-slate-900">Laporan Keuangan, Mutasi Kas & Transaksi</h2>
                <div className="text-xs text-slate-600 mt-0.5">
                    Periode: {dateFrom} s/d {dateTo} • Cakupan: {branchScope === 'all' ? 'Semua Cabang' : (state.branches || []).find((b) => Number(b.id) === Number(branchScope))?.name || 'Cabang'}
                </div>
            </div>

            {/* Filter Periode, Cabang & Aksi Export */}
            <div className="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-3 print:hidden">
                <div className="flex flex-wrap items-center justify-between gap-2.5">
                    <div className="flex flex-wrap items-center gap-1.5 text-xs font-semibold">
                        {[
                            { id: 'today', label: 'Hari Ini' },
                            { id: '7d', label: '7 Hari' },
                            { id: 'month', label: 'Bulan Ini' },
                            { id: '30d', label: '30 Hari' },
                            { id: 'year', label: 'Tahun Ini' },
                        ].map((pr) => (
                            <button
                                key={pr.id}
                                type="button"
                                onClick={() => applyPresetRange(pr.id)}
                                className="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-blue-50 hover:border-blue-300 text-slate-700 transition"
                            >
                                {pr.label}
                            </button>
                        ))}
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={handleExportCsv}
                            className="px-3.5 py-2 rounded-lg border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs sm:text-sm font-semibold inline-flex items-center gap-1.5"
                        >
                            <Download className="w-4 h-4" />
                            <span>Export CSV ({tab === 'transactions' ? 'Transaksi' : 'Mutasi'})</span>
                        </button>
                        <button
                            type="button"
                            onClick={() => window.print()}
                            className="px-3.5 py-2 rounded-lg bg-blue-700 hover:bg-blue-800 text-white text-xs sm:text-sm font-semibold inline-flex items-center gap-1.5"
                        >
                            <Printer className="w-4 h-4" />
                            <span>Cetak / PDF</span>
                        </button>
                    </div>
                </div>

                <div className="grid sm:grid-cols-3 gap-3 text-xs sm:text-sm">
                    <div>
                        <label className="block text-slate-500 mb-1">Dari Tanggal</label>
                        <input type="date" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-medium" />
                    </div>
                    <div>
                        <label className="block text-slate-500 mb-1">Sampai Tanggal</label>
                        <input type="date" value={dateTo} onChange={(e) => setDateTo(e.target.value)} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-medium" />
                    </div>
                    <div>
                        <label className="block text-slate-500 mb-1">Filter Cabang</label>
                        <select value={branchScope} onChange={(e) => setBranchScope(e.target.value)} className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white font-medium">
                            <option value="all">Semua Cabang Gabungan</option>
                            {(state.branches || []).map((b) => (
                                <option key={b.id} value={b.id}>{b.name} ({b.code})</option>
                            ))}
                        </select>
                    </div>
                </div>
            </div>

            {/* Sub-Navigasi 5 Tab */}
            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-3 print:hidden">
                <div className="flex w-full sm:w-auto overflow-x-auto no-scrollbar rounded-xl bg-slate-100 p-1.5 border border-slate-200 text-xs sm:text-sm gap-1">
                    <button type="button" onClick={() => setTab('overview')} className={`whitespace-nowrap shrink-0 px-3.5 py-2 rounded-lg font-medium ${tab === 'overview' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'}`}>
                        Ringkasan Laba
                    </button>
                    <button type="button" onClick={() => setTab('mutations')} className={`whitespace-nowrap shrink-0 px-3.5 py-2 rounded-lg font-medium ${tab === 'mutations' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'}`}>
                        Mutasi Kas ({allMutations.length})
                    </button>
                    <button type="button" onClick={() => setTab('transactions')} className={`whitespace-nowrap shrink-0 px-3.5 py-2 rounded-lg font-medium ${tab === 'transactions' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'}`}>
                        Transaksi ({allTransactions.length})
                    </button>
                    <button type="button" onClick={() => setTab('shifts')} className={`whitespace-nowrap shrink-0 px-3.5 py-2 rounded-lg font-medium ${tab === 'shifts' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'}`}>
                        Tutup Shift ({closedShifts.length})
                    </button>
                    <button type="button" onClick={() => setTab('audit')} className={`whitespace-nowrap shrink-0 px-3.5 py-2 rounded-lg font-medium ${tab === 'audit' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'}`}>
                        Log ({auditLogs.length})
                    </button>
                </div>
                {loadingLedger && <span className="text-xs text-blue-700 font-semibold">Memuat data periode...</span>}
            </div>

            {/* TAB 1: RINGKASAN LABA RUGI, METODE BAYAR & TREN HARIAN */}
            {tab === 'overview' && (
                <div className="space-y-5">
                    <div className="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
                        <div className="bg-slate-50 border border-slate-200 rounded-xl p-4">
                            <div className="text-slate-500 text-xs sm:text-sm">Pemasukan Lunas</div>
                            <div className="text-xl sm:text-2xl font-bold text-slate-900 mt-1 tabular-nums">{formatRp(summary.paid_revenue)}</div>
                            <div className="text-xs text-slate-500 mt-1">{summary.paid_orders_count} nota lunas • {summary.total_weight_kg} kg</div>
                        </div>
                        <div className="bg-rose-50/70 border border-rose-200 rounded-xl p-4">
                            <div className="text-rose-800 text-xs sm:text-sm">Total Uang Keluar</div>
                            <div className="text-xl sm:text-2xl font-bold text-red-600 mt-1 tabular-nums">{formatRp(summary.total_cash_out)}</div>
                            <div className="text-xs text-rose-700 mt-1">
                                Biaya {formatRp(summary.expenses_total)} • Gaji {formatRp(summary.payroll_paid_total)}
                            </div>
                        </div>
                        <div className="bg-emerald-50/70 border border-emerald-200 rounded-xl p-4">
                            <div className="text-emerald-800 text-xs sm:text-sm font-medium">Arus Kas Bersih (Net)</div>
                            <div className={`text-xl sm:text-2xl font-bold mt-1 tabular-nums ${summary.net_cashflow >= 0 ? 'text-emerald-800' : 'text-red-700'}`}>
                                {formatRp(summary.net_cashflow)}
                            </div>
                            <div className="text-xs text-emerald-700 mt-1">Total {summary.orders_count} nota aktif ({summary.total_pieces} pcs)</div>
                            {(summary.deposit_topup_total > 0 || summary.deposit_paid_revenue > 0) && (
                                <div className="text-xs text-emerald-700 mt-0.5">
                                    Isi deposit +{formatRp(summary.deposit_topup_total)} • Dibayar pakai deposit −{formatRp(summary.deposit_paid_revenue)}
                                </div>
                            )}
                        </div>
                        <div className="bg-amber-50/70 border border-amber-200 rounded-xl p-4">
                            <div className="text-amber-800 text-xs sm:text-sm">Piutang Belum Bayar</div>
                            <div className="text-xl sm:text-2xl font-bold text-amber-900 mt-1 tabular-nums">{formatRp(summary.unpaid_receivables)}</div>
                            <div className="text-xs text-amber-700 mt-1">
                                {summary.unpaid_orders_count} nota • Void: {summary.voided_count} ({formatRp(summary.voided_total)})
                            </div>
                        </div>
                    </div>

                    <div className="grid lg:grid-cols-2 gap-4">
                        {/* Pecahan Pemasukan per Metode Pembayaran */}
                        <div className="border border-slate-200 rounded-xl p-5 bg-white space-y-3.5">
                            <div className="font-bold text-slate-900 text-sm sm:text-base">
                                Rincian Pemasukan per Metode Pembayaran (Cocokkan Rekening/QRIS)
                            </div>
                            <div className="space-y-3 text-xs sm:text-sm">
                                {[
                                    { key: 'cash', label: 'Tunai (Masuk Laci Kasir)', color: 'bg-emerald-600' },
                                    { key: 'qris_toko', label: 'QRIS Toko', color: 'bg-blue-600' },
                                    { key: 'transfer', label: 'Transfer Bank', color: 'bg-indigo-600' },
                                    { key: 'deposit', label: 'Potong Saldo Deposit', color: 'bg-amber-500' },
                                ].map((item) => {
                                    const val = Number(byMethod[item.key] || 0);
                                    const pct = summary.paid_revenue > 0 ? Math.round((val / summary.paid_revenue) * 100) : 0;
                                    return (
                                        <div key={item.key} className="space-y-1">
                                            <div className="flex justify-between font-medium">
                                                <span className="text-slate-700">{item.label}</span>
                                                <span className="font-bold text-slate-900 tabular-nums">
                                                    {formatRp(val)} <span className="text-slate-400 font-normal">({pct}%)</span>
                                                </span>
                                            </div>
                                            <div className="h-2 rounded-full bg-slate-100 overflow-hidden">
                                                <div className={`h-full rounded-full ${item.color}`} style={{ width: `${Math.max(val > 0 ? 4 : 0, pct)}%` }} />
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>

                        {/* Pengeluaran per Kategori */}
                        <div className="border border-slate-200 rounded-xl p-5 bg-white space-y-3.5">
                            <div className="font-bold text-slate-900 text-sm sm:text-base">Rincian Pengeluaran per Kategori</div>
                            {expensesByCategory.length === 0 ? (
                                <div className="text-xs sm:text-sm text-slate-500 py-4">Belum ada pengeluaran operasional pada periode ini.</div>
                            ) : (
                                <div className="divide-y divide-slate-100 text-xs sm:text-sm">
                                    {expensesByCategory.map((row) => (
                                        <div key={row.category} className="py-2.5 flex items-center justify-between gap-2">
                                            <div>
                                                <div className="font-semibold text-slate-800">{EXPENSE_CAT_LABELS[row.category] || row.category}</div>
                                                <div className="text-xs text-slate-500">{row.count} transaksi</div>
                                            </div>
                                            <span className="font-bold text-red-600 tabular-nums">- {formatRp(row.total)}</span>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </div>

                    {/* Perbandingan per Cabang */}
                    {branchBreakdown.length > 0 && (
                        <div className="border border-slate-200 rounded-xl overflow-hidden bg-white">
                            <div className="px-5 py-3.5 bg-slate-50 border-b border-slate-200 font-bold text-slate-800 text-sm sm:text-base">
                                Performa Laba & Arus Kas per Cabang
                            </div>
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-xs sm:text-sm">
                                    <thead className="bg-slate-50/70 text-slate-500 border-b border-slate-200">
                                        <tr>
                                            <th className="px-4 py-2.5 font-semibold">Cabang</th>
                                            <th className="px-4 py-2.5 font-semibold text-right">Nota</th>
                                            <th className="px-4 py-2.5 font-semibold text-right">Pemasukan Lunas</th>
                                            <th className="px-4 py-2.5 font-semibold text-right">Biaya + Gaji</th>
                                            <th className="px-4 py-2.5 font-semibold text-right">Arus Kas Bersih</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {branchBreakdown.map((b) => (
                                            <tr key={b.branch_id}>
                                                <td className="px-4 py-3 font-semibold text-slate-900">{b.branch_name}</td>
                                                <td className="px-4 py-3 text-right tabular-nums">{b.orders_count}</td>
                                                <td className="px-4 py-3 text-right font-semibold text-slate-900 tabular-nums">{formatRp(b.paid_revenue)}</td>
                                                <td className="px-4 py-3 text-right font-semibold text-red-600 tabular-nums">-{formatRp(b.expenses_total + b.payroll_paid_total)}</td>
                                                <td className={`px-4 py-3 text-right font-bold tabular-nums ${b.net_cashflow >= 0 ? 'text-emerald-700' : 'text-red-700'}`}>
                                                    {formatRp(b.net_cashflow)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    {/* Tren Arus Kas Harian */}
                    <div className="border border-slate-200 rounded-xl overflow-hidden bg-white">
                        <div className="px-5 py-3.5 bg-slate-50 border-b border-slate-200 font-bold text-slate-800 text-sm sm:text-base">
                            Rekap Arus Kas Harian ({dateFrom} s/d {dateTo})
                        </div>
                        {dailyTrend.length === 0 ? (
                            <div className="p-5 text-sm text-slate-500">Belum ada mutasi kas pada rentang tanggal terpilih.</div>
                        ) : (
                            <div className="divide-y divide-slate-100 p-4 space-y-2.5 text-xs sm:text-sm">
                                {dailyTrend.map((d) => (
                                    <div key={d.date} className="pt-2.5 first:pt-0 grid sm:grid-cols-12 gap-2 items-center">
                                        <div className="sm:col-span-2 font-semibold text-slate-800">{d.date}</div>
                                        <div className="sm:col-span-6 space-y-1">
                                            <div className="flex items-center gap-2">
                                                <div className="h-2 rounded-full bg-emerald-500" style={{ width: `${Math.max(d.cash_in > 0 ? 4 : 0, Math.round((d.cash_in / maxDailyBar) * 100))}%` }} />
                                                <span className="text-xs text-emerald-700 font-semibold tabular-nums">+{formatRp(d.cash_in)}</span>
                                            </div>
                                            {d.cash_out > 0 && (
                                                <div className="flex items-center gap-2">
                                                    <div className="h-2 rounded-full bg-rose-500" style={{ width: `${Math.max(4, Math.round((d.cash_out / maxDailyBar) * 100))}%` }} />
                                                    <span className="text-xs text-red-600 font-semibold tabular-nums">-{formatRp(d.cash_out)}</span>
                                                </div>
                                            )}
                                        </div>
                                        <div className={`sm:col-span-4 text-right font-bold tabular-nums ${d.net >= 0 ? 'text-emerald-700' : 'text-red-700'}`}>
                                            Net Harian: {formatRp(d.net)}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            )}

            {/* TAB 2: BUKU MUTASI KAS (DEBIT / KREDIT + SALDO BERJALAN) */}
            {tab === 'mutations' && (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-2.5 print:hidden">
                        <div className="relative flex-1 min-w-[200px] max-w-sm">
                            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input
                                type="text"
                                placeholder="Cari no nota, keterangan, cabang..."
                                value={mutSearch}
                                onChange={(e) => setMutSearch(e.target.value)}
                                className="w-full pl-9 pr-3 py-2 rounded-lg border border-slate-300 bg-white text-sm"
                            />
                        </div>
                        <div className="flex flex-wrap items-center gap-2 text-xs font-semibold">
                            {[
                                { id: 'all', label: 'Semua Mutasi' },
                                { id: 'in', label: 'Uang Masuk (+)' },
                                { id: 'out', label: 'Uang Keluar (-)' },
                            ].map((f) => (
                                <button
                                    key={f.id}
                                    type="button"
                                    onClick={() => setMutFilterType(f.id)}
                                    className={`px-3 py-1.5 rounded-lg border ${mutFilterType === f.id ? 'bg-blue-700 border-blue-700 text-white' : 'bg-white border-slate-300 text-slate-700'}`}
                                >
                                    {f.label}
                                </button>
                            ))}
                            <select value={mutFilterMethod} onChange={(e) => setMutFilterMethod(e.target.value)} className="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700">
                                <option value="all">Semua Metode/Sumber</option>
                                <option value="cash">Tunai / Laci Kasir</option>
                                <option value="qris_toko">QRIS Toko</option>
                                <option value="transfer">Transfer Bank</option>
                                <option value="deposit">Potong Deposit</option>
                                <option value="cash_or_owner">Pengeluaran Toko</option>
                                <option value="payroll">Gaji Karyawan</option>
                            </select>
                        </div>
                    </div>

                    <div className="grid grid-cols-3 gap-3 text-xs sm:text-sm">
                        <div className="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200">
                            <span className="text-emerald-800 block">Total Masuk (Filter)</span>
                            <strong className="text-emerald-900 text-base tabular-nums">+{formatRp(mutTotalIn)}</strong>
                        </div>
                        <div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200">
                            <span className="text-rose-800 block">Total Keluar (Filter)</span>
                            <strong className="text-red-700 text-base tabular-nums">-{formatRp(mutTotalOut)}</strong>
                        </div>
                        <div className="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                            <span className="text-slate-600 block">Selisih Bersih</span>
                            <strong className={`text-base tabular-nums ${mutTotalIn - mutTotalOut >= 0 ? 'text-slate-900' : 'text-red-700'}`}>
                                {formatRp(mutTotalIn - mutTotalOut)}
                            </strong>
                        </div>
                    </div>

                    <div className="border border-slate-200 rounded-xl overflow-hidden bg-white">
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs sm:text-sm">
                                <thead className="bg-slate-50 text-slate-600 border-b border-slate-200">
                                    <tr>
                                        <th className="px-4 py-3 font-semibold">Tanggal</th>
                                        <th className="px-4 py-3 font-semibold">Ref</th>
                                        <th className="px-4 py-3 font-semibold">Keterangan & Cabang</th>
                                        <th className="px-4 py-3 font-semibold">Metode / Kategori</th>
                                        <th className="px-4 py-3 font-semibold text-right">Masuk (+)</th>
                                        <th className="px-4 py-3 font-semibold text-right">Keluar (-)</th>
                                        <th className="px-4 py-3 font-semibold text-right">Saldo Berjalan</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {filteredMutations.length === 0 ? (
                                        <tr>
                                            <td colSpan={7} className="px-4 py-8 text-center text-slate-500">
                                                Tidak ada mutasi kas yang cocok pada periode ini.
                                            </td>
                                        </tr>
                                    ) : (
                                        filteredMutations.map((m) => (
                                            <tr key={m.id} className="hover:bg-slate-50/70">
                                                <td className="px-4 py-3 whitespace-nowrap text-slate-600">
                                                    <div>{m.date}</div>
                                                    <div className="text-xs text-slate-400">{String(m.occurred_at || '').slice(11, 16)}</div>
                                                </td>
                                                <td className="px-4 py-3 font-mono text-xs font-semibold text-slate-700 whitespace-nowrap">
                                                    {m.order && onOpenReceipt ? (
                                                        <button type="button" onClick={() => onOpenReceipt(m.order)} className="text-blue-700 hover:underline">
                                                            {m.ref_code}
                                                        </button>
                                                    ) : (
                                                        m.ref_code
                                                    )}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="font-semibold text-slate-900 flex items-center gap-1.5">
                                                        {m.type === 'in' ? (
                                                            <ArrowDownLeft className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                                                        ) : (
                                                            <ArrowUpRight className="w-3.5 h-3.5 text-red-600 shrink-0" />
                                                        )}
                                                        <span>{m.description}</span>
                                                    </div>
                                                    <div className="text-xs text-slate-500">{m.branch_name}</div>
                                                </td>
                                                <td className="px-4 py-3 text-xs text-slate-600">
                                                    <div>{METHOD_LABELS[m.payment_method] || m.payment_method}</div>
                                                    <div className="text-xs text-slate-400">{EXPENSE_CAT_LABELS[m.category_label] || m.category_label}</div>
                                                </td>
                                                <td className="px-4 py-3 text-right font-bold text-emerald-700 tabular-nums whitespace-nowrap">
                                                    {m.type === 'in' ? `+${formatRp(m.amount)}` : '-'}
                                                </td>
                                                <td className="px-4 py-3 text-right font-bold text-red-600 tabular-nums whitespace-nowrap">
                                                    {m.type === 'out' ? `-${formatRp(m.amount)}` : '-'}
                                                </td>
                                                <td className={`px-4 py-3 text-right font-bold tabular-nums whitespace-nowrap ${m.running_balance >= 0 ? 'text-slate-900' : 'text-red-700'}`}>
                                                    {formatRp(m.running_balance)}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 3: RIWAYAT SEMUA TRANSAKSI / NOTA */}
            {tab === 'transactions' && (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-2.5 print:hidden">
                        <div className="relative flex-1 min-w-[210px] max-w-sm">
                            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input
                                type="text"
                                placeholder="Cari no nota, pelanggan, atau no WA..."
                                value={txSearch}
                                onChange={(e) => setTxSearch(e.target.value)}
                                className="w-full pl-9 pr-3 py-2 rounded-lg border border-slate-300 bg-white text-sm"
                            />
                        </div>
                        <div className="flex flex-wrap items-center gap-2 text-xs font-semibold">
                            <select value={txStatusFilter} onChange={(e) => setTxStatusFilter(e.target.value)} className="px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-700">
                                <option value="all">Semua Status Bayar</option>
                                <option value="paid">Lunas</option>
                                <option value="unpaid">Belum Bayar</option>
                                <option value="b2b">Tagihan B2B</option>
                                <option value="voided">Dibatalkan (Void)</option>
                            </select>
                            <select value={txMethodFilter} onChange={(e) => setTxMethodFilter(e.target.value)} className="px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-700">
                                <option value="all">Semua Metode Bayar</option>
                                <option value="cash">Tunai</option>
                                <option value="qris_toko">QRIS Toko</option>
                                <option value="transfer">Transfer Bank</option>
                                <option value="deposit">Potong Deposit</option>
                            </select>
                        </div>
                    </div>

                    <div className="space-y-3">
                        {filteredTransactions.length === 0 ? (
                            <div className="p-8 text-center rounded-xl border border-dashed border-slate-300 bg-slate-50 text-slate-500 text-sm">
                                Tidak ada transaksi nota yang cocok pada periode ini.
                            </div>
                        ) : (
                            filteredTransactions.map((tx) => {
                                const isVoided = tx.process_status === 'voided';
                                const isPaid = tx.payment_status === 'paid' && !isVoided;
                                return (
                                    <div key={tx.id} className={`border rounded-xl p-4 space-y-2.5 text-sm ${isVoided ? 'bg-red-50/40 border-red-200' : 'bg-white border-slate-200'}`}>
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-mono font-bold text-slate-900">{tx.invoice_code}</span>
                                                    <span className={`text-xs px-2 py-0.5 rounded font-semibold ${
                                                        isVoided ? 'bg-red-100 text-red-700' : isPaid ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'
                                                    }`}>
                                                        {isVoided ? 'VOID / BATAL' : isPaid ? `Lunas (${METHOD_LABELS[tx.payment_method] || tx.payment_method || 'Tunai'})` : tx.payment_status === 'b2b_billed' ? 'Tagihan B2B' : 'Belum Bayar'}
                                                    </span>
                                                    <span className="text-xs px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold">
                                                        {PROCESS_LABELS[tx.process_status] || tx.process_status}
                                                    </span>
                                                </div>
                                                <div className="text-xs sm:text-sm text-slate-600 mt-1">
                                                    <strong>{tx.customer?.name || 'Pelanggan'}</strong> ({tx.customer?.phone_wa || '-'}) • {tx.branch_name} • Masuk: {String(tx.created_at || '').slice(0, 16).replace('T', ' ')}
                                                </div>
                                            </div>
                                            <div className="text-right">
                                                <div className={`text-base sm:text-lg font-bold tabular-nums ${isVoided ? 'line-through text-slate-400' : 'text-slate-900'}`}>
                                                    {formatRp(tx.total_amount)}
                                                </div>
                                                {onOpenReceipt && (
                                                    <button
                                                        type="button"
                                                        onClick={() => onOpenReceipt(tx)}
                                                        className="mt-1 px-3 py-1 rounded-lg border border-blue-200 bg-blue-50 hover:bg-blue-100 text-blue-700 text-xs font-semibold"
                                                    >
                                                        Lihat / Cetak Struk
                                                    </button>
                                                )}
                                            </div>
                                        </div>

                                        <div className="text-xs text-slate-600 bg-slate-50 rounded-lg px-3 py-2 flex flex-wrap justify-between gap-2">
                                            <span>
                                                {(tx.items || []).map((it) => `${it.package_name} (${it.qty} ${it.unit_type})`).join(', ') || formatPieces(tx, 'pcs')}
                                            </span>
                                            <span>
                                                Ongkir: {formatRp(tx.delivery_fee_amount)} • Diskon: {formatRp(tx.discount_amount)} • Parfum: {tx.parfum_choice}
                                            </span>
                                        </div>
                                        {isVoided && tx.void_reason && (
                                            <div className="text-xs text-red-700 font-medium">Alasan pembatalan: {tx.void_reason}</div>
                                        )}
                                    </div>
                                );
                            })
                        )}
                    </div>
                </div>
            )}

            {/* TAB 4: REKAP TUTUP SHIFT & SELISIH LACI KASIR */}
            {tab === 'shifts' && (
                <div className="space-y-4">
                    <div className="p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs sm:text-sm text-slate-700 flex flex-wrap justify-between gap-2">
                        <span>Menampilkan catatan tutup shift & pencocokan uang laci kasir (Blind Cash Count).</span>
                        <strong>
                            Akumulasi Selisih Periode:{' '}
                            <span className={summary.shifts_diff_total === 0 ? 'text-emerald-700' : summary.shifts_diff_total > 0 ? 'text-blue-700' : 'text-red-600'}>
                                {formatRp(summary.shifts_diff_total)}
                            </span>
                        </strong>
                    </div>

                    {closedShifts.length === 0 ? (
                        <div className="p-8 text-center rounded-xl border border-dashed border-slate-300 bg-slate-50 text-slate-500 text-sm">
                            Belum ada data tutup shift kasir pada periode ini.
                        </div>
                    ) : (
                        <div className="space-y-3">
                            {closedShifts.map((sh) => {
                                const diff = Number(sh.difference_amount || 0);
                                return (
                                    <div key={sh.id} className="bg-white border border-slate-200 rounded-xl p-4 sm:p-5 space-y-3 text-sm">
                                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
                                            <div>
                                                <span className="font-bold text-slate-900">{sh.cashier_name}</span>
                                                <span className="ml-2 text-xs text-slate-500">({sh.branch_name || 'Cabang'})</span>
                                            </div>
                                            <span className={`px-2.5 py-0.5 rounded text-xs font-bold ${
                                                diff === 0 ? 'bg-emerald-100 text-emerald-800' : diff > 0 ? 'bg-blue-100 text-blue-800' : 'bg-red-100 text-red-800'
                                            }`}>
                                                {diff === 0 ? 'Uang Laci Pas' : diff > 0 ? `Lebih ${formatRp(diff)}` : `Kurang ${formatRp(Math.abs(diff))}`}
                                            </span>
                                        </div>

                                        <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs sm:text-sm">
                                            <div>
                                                <span className="text-slate-500 block">Modal Awal</span>
                                                <strong className="text-slate-900 tabular-nums">{formatRp(sh.opening_cash)}</strong>
                                            </div>
                                            <div>
                                                <span className="text-slate-500 block">Hitungan Sistem</span>
                                                <strong className="text-slate-900 tabular-nums">{formatRp(sh.system_expected_cash)}</strong>
                                            </div>
                                            <div>
                                                <span className="text-slate-500 block">Fisik Kasir</span>
                                                <strong className="text-blue-700 tabular-nums">{formatRp(sh.actual_counted_cash)}</strong>
                                            </div>
                                            <div>
                                                <span className="text-slate-500 block">Waktu Tutup</span>
                                                <strong className="text-slate-700">{String(sh.closed_at || '').slice(0, 16).replace('T', ' ')}</strong>
                                            </div>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </div>
            )}

            {/* TAB 5: LOG KEAMANAN & AUDIT */}
            {tab === 'audit' && (
                <div className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="font-semibold text-slate-800 text-sm sm:text-base flex items-center gap-2">
                            <ShieldCheck className="w-5 h-5 text-blue-700" /> Log Keamanan Kasir, Pembatalan Nota & Komplain
                        </div>
                        <div className="inline-flex rounded-lg bg-slate-100 p-1 border border-slate-200 text-xs font-semibold print:hidden">
                            {[
                                { id: 'all', label: 'Semua' },
                                { id: 'critical', label: 'Kritis' },
                                { id: 'warning', label: 'Peringatan' },
                                { id: 'info', label: 'Info' },
                            ].map((s) => (
                                <button
                                    key={s.id}
                                    type="button"
                                    onClick={() => setAuditSeverityFilter(s.id)}
                                    className={`px-3 py-1 rounded-md ${auditSeverityFilter === s.id ? 'bg-white text-blue-700 shadow-2xs' : 'text-slate-600'}`}
                                >
                                    {s.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    {filteredAuditLogs.length === 0 ? (
                        <div className="p-6 text-center rounded-xl border border-dashed border-slate-300 bg-slate-50 text-slate-500 text-sm">
                            Tidak ada catatan audit pada periode/filter ini.
                        </div>
                    ) : (
                        filteredAuditLogs.map((log) => (
                            <div
                                key={log.id}
                                className={`p-4 rounded-xl border text-sm sm:text-base flex items-start justify-between gap-3 ${
                                    log.severity === 'critical'
                                        ? 'bg-red-50/70 border-red-200 text-red-900'
                                        : log.severity === 'warning'
                                          ? 'bg-amber-50/70 border-amber-200 text-amber-900'
                                          : 'bg-slate-50 border-slate-200 text-slate-700'
                                }`}
                            >
                                <div>
                                    <div className="font-semibold">
                                        {log.actor_name}{' '}
                                        <span className="text-xs font-normal opacity-75 ml-1">
                                            ({String(log.created_at || '').slice(0, 16).replace('T', ' ')})
                                        </span>
                                    </div>
                                    <div className="mt-0.5 text-xs sm:text-sm">{log.description}</div>
                                </div>
                                <span className="text-xs sm:text-sm font-mono text-slate-500 shrink-0">{log.target_ref}</span>
                            </div>
                        ))
                    )}
                </div>
            )}
        </div>
    );
}

export function BillingSubscriptionWindow({ state, service, notify, reload }) {
    const t = state.tenant || {};
    const branchCount = (state.branches || []).length;
    const [billingCycle, setBillingCycle] = useState('yearly');
    const paymentsEnabled = state.payments_enabled !== false;
    const renewalMailto = state.support_email
        ? `mailto:${state.support_email}?subject=${encodeURIComponent(`Perpanjangan langganan - ${t.name || 'toko saya'}`)}&body=${encodeURIComponent(
              `Halo, saya ingin memperpanjang langganan KapanSaja Laundry.\n\nNama usaha: ${t.name || '-'}\nPaket: ${t.plan === 'juragan_500k' ? 'Juragan' : 'UMKM'}\nSisa masa aktif: ${t.days_remaining ?? '-'} hari\n\nMohon info cara pembayarannya.`,
          )}`
        : null;

    const handleOrderPlan = async (code) => {
        try {
            const res = await service.createSubscriptionInvoice({ package_code: code, payment_method: 'qris' });
            notify(res.message);
            if (res.invoice?.payment_url) {
                window.location.href = res.invoice.payment_url;
                return;
            }
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleSimulatePay = async (invId) => {
        try {
            const res = await service.confirmSubscriptionPayment(invId);
            notify(res.message);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const isJuraganActive = t.plan === 'juragan_500k' && !t.is_trial;
    const isUmkmActive = t.plan !== 'juragan_500k' && !t.is_trial;
    const umkmPlan = billingCycle === 'yearly'
        ? {
              code: 'yearly_1000k',
              price: 1000000,
              period: 'tahun',
              subPrice: 'Setara Rp 83.333 / bulan · Hemat Rp 200.000',
              badge: 'Hemat 2 Bulan',
              features: [
                  'Maksimal 3 cabang aktif',
                  'Unlimited nota, kasir & papan proses',
                  'Termasuk 100 token notifikasi WA',
                  'Laporan laba rugi, kas laci & slip gaji',
              ],
          }
        : {
              code: 'umkm_100k',
              price: 100000,
              period: 'bulan',
              subPrice: 'Tagihan fleksibel per bulan',
              badge: null,
              features: [
                  'Maksimal 3 cabang aktif',
                  'Unlimited nota, kasir & papan proses',
                  'Absensi GPS, kasbon & slip gaji',
                  'Laporan laba rugi & mutasi kas',
              ],
          };

    const umkmBlocked = branchCount > 3;

    return (
        <div className="space-y-5 max-w-4xl mx-auto">
            {!paymentsEnabled && (
                <div className="rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs sm:text-sm text-amber-900">
                    Pembayaran online belum tersedia. Bulan pertama gratis, hubungi kami di{' '}
                    {state.support_email ? (
                        <a href={`mailto:${state.support_email}`} className="font-semibold underline">
                            {state.support_email}
                        </a>
                    ) : (
                        'tim kami'
                    )}{' '}
                    untuk perpanjangan.
                    {renewalMailto && (
                        <div className="mt-2">
                            <a
                                href={renewalMailto}
                                className="inline-flex items-center rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-amber-700"
                            >
                                Minta perpanjangan lewat email
                            </a>
                        </div>
                    )}
                </div>
            )}

            {/* Status Langganan Saat Ini ala App AI */}
            <div className="rounded-2xl bg-slate-900 text-white p-4 sm:p-5 flex flex-wrap items-center justify-between gap-3 shadow-md">
                <div className="space-y-1 min-w-0">
                    <div className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-white/10 text-blue-200 text-[11px] font-semibold">
                        <Sparkles className="w-3.5 h-3.5" />
                        <span>{t.is_trial ? 'Mode Trial Gratis' : 'Langganan Aktif'}</span>
                    </div>
                    <div className="text-lg sm:text-xl font-bold tracking-tight">
                        {t.plan === 'juragan_500k' ? 'Paket Juragan Pro' : 'Paket UMKM'}
                    </div>
                    <div className="text-xs sm:text-sm text-slate-300">
                        Sisa masa aktif <strong className="text-white">{t.days_remaining ?? 30} hari</strong> · Cabang terpakai{' '}
                        <strong className="text-white">{branchCount}/{t.max_branches ?? 3}</strong>
                    </div>
                </div>
            </div>

            {/* Toggle Bulanan / Tahunan ala Langganan AI */}
            <div className="flex flex-col items-center gap-2 text-center">
                <div className="inline-flex rounded-full bg-slate-100 p-1 border border-slate-200 text-xs sm:text-sm">
                    <button
                        type="button"
                        onClick={() => setBillingCycle('monthly')}
                        className={`px-4 py-1.5 rounded-full font-semibold transition ${
                            billingCycle === 'monthly' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                        }`}
                    >
                        Bulanan
                    </button>
                    <button
                        type="button"
                        onClick={() => setBillingCycle('yearly')}
                        className={`px-4 py-1.5 rounded-full font-semibold transition flex items-center gap-1.5 ${
                            billingCycle === 'yearly' ? 'bg-white text-blue-700 shadow-xs' : 'text-slate-600'
                        }`}
                    >
                        <span>Tahunan</span>
                        <span className="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold">
                            Hemat 2 Bln
                        </span>
                    </button>
                </div>
            </div>

            {/* Kartu Paket AI-Style */}
            <div className="grid sm:grid-cols-2 gap-4">
                {/* Paket UMKM */}
                <div
                    className={`relative rounded-2xl p-5 flex flex-col justify-between gap-5 border transition ${
                        umkmPlan.badge ? 'bg-white border-blue-500 ring-2 ring-blue-600/10 shadow-sm' : 'bg-white border-slate-200 shadow-2xs'
                    }`}
                >
                    <div className="space-y-3">
                        <div className="flex items-center justify-between gap-2">
                            <span className="text-lg font-bold text-slate-900">UMKM</span>
                            {isUmkmActive ? (
                                <span className="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-xs font-bold">
                                    Paket Saat Ini
                                </span>
                            ) : (
                                umkmPlan.badge && (
                                    <span className="px-2.5 py-0.5 rounded-full bg-blue-700 text-white text-xs font-bold">
                                        {umkmPlan.badge}
                                    </span>
                                )
                            )}
                        </div>
                        <div>
                            <div className="flex items-baseline gap-1">
                                <span className="text-2xl sm:text-3xl font-extrabold text-slate-900 tabular-nums">{formatRp(umkmPlan.price)}</span>
                                <span className="text-sm font-medium text-slate-500">/ {umkmPlan.period}</span>
                            </div>
                            <div className="text-xs text-slate-500 mt-1">
                                {umkmBlocked ? `Toko Anda punya ${branchCount} cabang, silakan pilih Juragan.` : umkmPlan.subPrice}
                            </div>
                        </div>
                        <ul className="space-y-2 pt-2 border-t border-slate-100 text-xs sm:text-sm text-slate-700">
                            {umkmPlan.features.map((feat) => (
                                <li key={feat} className="flex items-start gap-2">
                                    <Check className="w-4 h-4 text-blue-700 shrink-0 mt-0.5" />
                                    <span>{feat}</span>
                                </li>
                            ))}
                        </ul>
                    </div>

                    <button
                        type="button"
                        onClick={() => handleOrderPlan(umkmPlan.code)}
                        disabled={umkmBlocked || !paymentsEnabled}
                        className="w-full py-3 rounded-xl bg-blue-700 hover:bg-blue-800 disabled:bg-slate-200 disabled:text-slate-500 disabled:cursor-not-allowed text-white font-bold text-sm sm:text-base transition"
                    >
                        {isUmkmActive ? 'Perpanjang UMKM' : 'Upgrade ke UMKM'}
                    </button>
                </div>

                {/* Paket Juragan */}
                <div className="relative rounded-2xl p-5 flex flex-col justify-between gap-5 border border-slate-800 bg-slate-950 text-white shadow-md">
                    <div className="space-y-3">
                        <div className="flex items-center justify-between gap-2">
                            <span className="text-lg font-bold text-white flex items-center gap-1.5">
                                Juragan <span className="px-2 py-0.5 rounded-md bg-indigo-500/30 text-indigo-200 text-[11px] font-bold">PRO</span>
                            </span>
                            {isJuraganActive && (
                                <span className="px-2.5 py-0.5 rounded-full bg-emerald-500/20 text-emerald-300 text-xs font-bold">
                                    Paket Saat Ini
                                </span>
                            )}
                        </div>
                        <div>
                            <div className="flex items-baseline gap-1">
                                <span className="text-2xl sm:text-3xl font-extrabold text-white tabular-nums">{formatRp(500000)}</span>
                                <span className="text-sm font-medium text-slate-400">/ bulan</span>
                            </div>
                            <div className="text-xs text-slate-400 mt-1">Untuk jaringan laundry 4 sampai 15 cabang</div>
                        </div>
                        <ul className="space-y-2 pt-2 border-t border-slate-800 text-xs sm:text-sm text-slate-200">
                            {[
                                '4 sampai 15 cabang aktif',
                                'Semua fitur lengkap Paket UMKM',
                                'Termasuk 100 token notifikasi WA/bulan',
                                'Pantau omzet & audit semua cabang',
                            ].map((feat) => (
                                <li key={feat} className="flex items-start gap-2">
                                    <Check className="w-4 h-4 text-emerald-400 shrink-0 mt-0.5" />
                                    <span>{feat}</span>
                                </li>
                            ))}
                        </ul>
                    </div>

                    <button
                        type="button"
                        onClick={() => handleOrderPlan('juragan_500k')}
                        disabled={!paymentsEnabled}
                        className="w-full py-3 rounded-xl bg-white hover:bg-slate-100 disabled:bg-slate-200 disabled:text-slate-500 disabled:cursor-not-allowed text-slate-950 font-bold text-sm sm:text-base transition"
                    >
                        {isJuraganActive ? 'Perpanjang Juragan' : 'Upgrade ke Juragan'}
                    </button>
                </div>
            </div>

            <div className="text-xs text-slate-500 text-center">
                {paymentsEnabled
                    ? 'Pembayaran instan via QRIS, Virtual Account, atau e-wallet. Paket langsung aktif otomatis.'
                    : 'Pembayaran online sedang dinonaktifkan sementara.'}
            </div>

            {(state.subscription_invoices || []).length > 0 && (
                <div className="space-y-2.5 pt-2">
                    <div className="font-semibold text-slate-700 text-sm">Riwayat Tagihan</div>
                    {state.subscription_invoices.map((rawInv) => {
                        const linkExpired = rawInv.status === 'pending' && rawInv.payment_url && Date.now() - new Date(rawInv.created_at).getTime() > 60 * 60 * 1000;
                        const inv = linkExpired ? { ...rawInv, status: 'expired' } : rawInv;
                        return (
                            <div key={inv.id} className="bg-slate-50 max-sm:bg-white border border-slate-200 rounded-xl p-3.5 sm:p-4 flex flex-wrap items-center justify-between gap-2.5 text-sm">
                                <div>
                                    <div className="font-mono font-semibold text-slate-800">{inv.invoice_number}</div>
                                    <div className="text-xs text-slate-500 font-semibold">{formatRp(inv.amount)}</div>
                                </div>
                                <div className="flex items-center gap-2">
                                    <span className={`px-2.5 py-1 rounded-lg font-semibold text-xs ${inv.status === 'paid' ? 'bg-emerald-50 text-emerald-700' : ['failed', 'expired'].includes(inv.status) ? 'bg-slate-100 text-slate-600' : 'bg-amber-50 text-amber-700'}`}>
                                        {inv.status === 'paid' ? 'Lunas' : inv.status === 'failed' ? 'Gagal' : inv.status === 'expired' ? 'Kedaluwarsa' : 'Menunggu Bayar'}
                                    </span>
                                    {inv.status === 'pending' && inv.payment_url && (
                                        <a href={inv.payment_url} className="px-3.5 py-1.5 rounded-lg bg-blue-700 text-white font-semibold text-xs sm:text-sm">
                                            Bayar
                                        </a>
                                    )}
                                    {inv.status === 'pending' && !inv.payment_url && (
                                        <button onClick={() => handleSimulatePay(inv.id)} className="px-3.5 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold text-xs sm:text-sm">
                                            Konfirmasi Lunas
                                        </button>
                                    )}
                                </div>
                            </div>
                        );
                    })}
                </div>
            )}
        </div>
    );
}

export function GuideWindow({ state, focusKey }) {
    const guides = state.guides || [];
    const [openId, setOpenId] = useState(() => {
        const focused = focusKey ? guides.find((g) => g.window_key === focusKey) : null;
        return focused?.id ?? guides[0]?.id ?? null;
    });

    return (
        <div className="space-y-3 sm:space-y-4">
            <div className="grid sm:grid-cols-2 gap-3 sm:gap-4 items-start">
                {guides.map((g) => {
                    const isFocused = focusKey && g.window_key === focusKey;
                    const isOpen = openId === g.id || isFocused;
                    return (
                        <div
                            key={g.id}
                            className={`rounded-xl border transition overflow-hidden ${
                                isFocused ? 'bg-blue-50/50 border-blue-300' : 'bg-slate-50/70 max-sm:bg-white border-slate-200'
                            }`}
                        >
                            <button
                                type="button"
                                onClick={() => setOpenId(openId === g.id ? null : g.id)}
                                className="w-full p-4 sm:p-5 flex items-center justify-between gap-3 text-left"
                            >
                                <span className="font-bold sm:font-semibold text-slate-800 text-base sm:text-lg">{g.title}</span>
                                <ChevronDown className={`w-5 h-5 text-slate-400 shrink-0 transition sm:hidden ${isOpen ? 'rotate-180' : ''}`} />
                            </button>
                            <ol className={`${isOpen ? 'block' : 'hidden sm:block'} px-4 sm:px-5 pb-4 sm:pb-5 list-decimal list-inside space-y-2 text-slate-600 text-sm sm:text-base border-t border-slate-100 sm:border-t-0 pt-3 sm:pt-0`}>
                                {(g.steps_json || []).map((st, idx) => (
                                    <li key={idx} className="leading-relaxed">{st}</li>
                                ))}
                            </ol>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

const SUP_USER_ROLE_LABELS = {
    owner: 'Pemilik (Owner)',
    admin_branch: 'Admin Cabang',
    cashier: 'Kasir',
    production: 'Produksi',
    courier: 'Kurir',
};

export function SuperuserWindow({ state, service, notify, reload, onImpersonated }) {
    const su = state.superuser_data || {
        tenants: [],
        invoices: [],
        all_announcements: [],
        all_guides: [],
        monitoring: { expiring_tenants: [], open_complaints: [], critical_audit_logs: [], pending_invoices_count: 0 },
        stats: {},
    };
    const [tab, setTab] = useState('tenants');

    // Filter Mitra & Inspector
    const [tenantSearch, setTenantSearch] = useState('');
    const [tenantFilter, setTenantFilter] = useState('all');
    const [inspectData, setInspectData] = useState(null);
    const [inspectLoading, setInspectLoading] = useState(false);
    const [inspectTab, setInspectTab] = useState('users');

    // Form Perbaikan Tenant (Status, Paket, Kuota Cabang, Token WA, Reset PIN Owner)
    const [tenantEditForm, setTenantEditForm] = useState({
        name: '',
        owner_name: '',
        phone_wa: '',
        status: 'active',
        plan: 'umkm_100k',
        max_branches: 3,
        extend_days: 0,
        bonus_wa_tokens: 0,
        reset_owner_pin: '',
    });

    // Form Perbaikan User Mitra + Reset Password
    const [editingUserId, setEditingUserId] = useState(null);
    const [userEditForm, setUserEditForm] = useState({
        name: '',
        email: '',
        phone: '',
        role: 'cashier',
        branch_id: '',
        is_active: true,
        new_password: '',
    });

    // Filter Invoices & Audit Monitoring
    const [invoiceFilter, setInvoiceFilter] = useState('all');
    const [invoiceSearch, setInvoiceSearch] = useState('');
    const [auditFilter, setAuditFilter] = useState('all');

    // Form Pengumuman (Announcements)
    const [editingAnnId, setEditingAnnId] = useState(null);
    const [annForm, setAnnForm] = useState({ title: '', message: '', level: 'info', is_active: true });

    // Form Panduan (Guides)
    const [editingGuideId, setEditingGuideId] = useState(null);
    const [guideForm, setGuideForm] = useState({
        title: '',
        category: 'owner',
        window_key: '',
        summary: '',
        stepsText: '',
        sort_order: 1,
        is_published: true,
    });

    const announcementsList = su.all_announcements || state.announcements || [];
    const guidesList = su.all_guides || state.guides || [];
    const monitoring = su.monitoring || { expiring_tenants: [], open_complaints: [], critical_audit_logs: [], pending_invoices_count: 0 };

    const openInspector = async (tenantId) => {
        setInspectLoading(true);
        setEditingUserId(null);
        setInspectTab('users');
        try {
            const res = await service.superuserInspectTenant(tenantId);
            setInspectData(res);
            setTenantEditForm({
                name: res.tenant?.name || '',
                owner_name: res.tenant?.owner_name || '',
                phone_wa: res.tenant?.phone_wa || '',
                status: res.tenant?.status || 'active',
                plan: res.tenant?.plan || 'umkm_100k',
                max_branches: Number(res.tenant?.max_branches || 3),
                extend_days: 0,
                bonus_wa_tokens: 0,
                reset_owner_pin: '',
            });
            setTab('tenants');
        } catch (err) {
            notify(err.message, 'error');
        } finally {
            setInspectLoading(false);
        }
    };

    const handleQuickUpdateTenant = async (t, plan, status, extendDays = 0) => {
        try {
            const res = await service.superuserUpdateTenant(t.id, { plan, status, extend_days: extendDays });
            notify(res.message);
            await reload();
            if (inspectData?.tenant?.id === t.id) {
                await openInspector(t.id);
            }
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleSaveInspectTenant = async (e) => {
        e.preventDefault();
        if (!inspectData?.tenant?.id) return;
        try {
            const payload = {
                name: tenantEditForm.name,
                owner_name: tenantEditForm.owner_name,
                phone_wa: tenantEditForm.phone_wa,
                status: tenantEditForm.status,
                plan: tenantEditForm.plan,
                max_branches: Number(tenantEditForm.max_branches || 3),
                extend_days: Number(tenantEditForm.extend_days || 0),
                bonus_wa_tokens: Number(tenantEditForm.bonus_wa_tokens || 0),
                ...(tenantEditForm.reset_owner_pin ? { reset_owner_pin: tenantEditForm.reset_owner_pin } : {}),
            };
            const res = await service.superuserUpdateTenant(inspectData.tenant.id, payload);
            notify(res.message);
            await reload();
            await openInspector(inspectData.tenant.id);
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleOpenEditUser = (u) => {
        setEditingUserId(u.id);
        setUserEditForm({
            name: u.name || '',
            email: u.email || '',
            phone: u.phone || '',
            role: u.role || 'cashier',
            branch_id: u.branch_id ? String(u.branch_id) : '',
            is_active: u.is_active !== false,
            new_password: '',
        });
    };

    const handleSaveUserEdit = async (e) => {
        e.preventDefault();
        if (!editingUserId) return;
        try {
            const payload = {
                name: userEditForm.name,
                email: userEditForm.email,
                phone: userEditForm.phone,
                role: userEditForm.role,
                branch_id: userEditForm.branch_id ? Number(userEditForm.branch_id) : null,
                is_active: Boolean(userEditForm.is_active),
                ...(userEditForm.new_password ? { new_password: userEditForm.new_password } : {}),
            };
            const res = await service.superuserUpdateUser(editingUserId, payload);
            notify(res.message);
            setEditingUserId(null);
            if (inspectData?.tenant?.id) {
                await openInspector(inspectData.tenant.id);
            }
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleImpersonate = async (userObj) => {
        if (!userObj?.id) return;
        if (!window.confirm(`Masuk ke Mode Support sebagai ${userObj.name} (${userObj.email})? Seluruh aksi tercatat di AuditLog.`)) return;
        try {
            const res = await service.superuserImpersonateUser(userObj.id);
            notify(res.message);
            if (onImpersonated) {
                onImpersonated();
            } else {
                await reload();
            }
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleMarkInvoicePaid = async (inv) => {
        if (!window.confirm(`Tandai tagihan ${inv.invoice_number} (${formatRp(inv.amount)}) sebagai LUNAS manual?`)) return;
        try {
            const res = await service.superuserMarkInvoicePaid(inv.id);
            notify(res.message);
            await reload();
            if (inspectData?.tenant?.id) {
                await openInspector(inspectData.tenant.id);
            }
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleSaveAnnouncement = async (e) => {
        e.preventDefault();
        try {
            const res = editingAnnId
                ? await service.superuserUpdateAnnouncement(editingAnnId, annForm)
                : await service.superuserStoreAnnouncement(annForm);
            notify(res.message);
            setEditingAnnId(null);
            setAnnForm({ title: '', message: '', level: 'info', is_active: true });
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleToggleAnnouncement = async (ann) => {
        try {
            const res = await service.superuserUpdateAnnouncement(ann.id, {
                title: ann.title,
                message: ann.message,
                level: ann.level || 'info',
                is_active: !ann.is_active,
            });
            notify(res.message);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleDeleteAnnouncement = async (ann) => {
        if (!window.confirm(`Hapus pengumuman "${ann.title}"?`)) return;
        try {
            const res = await service.superuserDeleteAnnouncement(ann.id);
            notify(res.message);
            if (editingAnnId === ann.id) {
                setEditingAnnId(null);
                setAnnForm({ title: '', message: '', level: 'info', is_active: true });
            }
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleSaveGuide = async (e) => {
        e.preventDefault();
        const steps = String(guideForm.stepsText || '')
            .split('\n')
            .map((s) => s.trim())
            .filter(Boolean);
        if (steps.length === 0) {
            notify('Isi minimal 1 langkah panduan.', 'error');
            return;
        }
        try {
            const payload = {
                title: guideForm.title,
                category: guideForm.category,
                window_key: guideForm.window_key || null,
                summary: guideForm.summary,
                steps,
                sort_order: Number(guideForm.sort_order || 1),
                is_published: Boolean(guideForm.is_published),
            };
            const res = editingGuideId
                ? await service.superuserUpdateGuide(editingGuideId, payload)
                : await service.superuserStoreGuide(payload);
            notify(res.message);
            setEditingGuideId(null);
            setGuideForm({ title: '', category: 'owner', window_key: '', summary: '', stepsText: '', sort_order: guidesList.length + 1, is_published: true });
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleToggleGuide = async (g) => {
        try {
            const res = await service.superuserUpdateGuide(g.id, {
                title: g.title,
                category: g.category,
                window_key: g.window_key || null,
                summary: g.summary,
                steps: g.steps_json || [],
                sort_order: Number(g.sort_order || 1),
                is_published: !g.is_published,
            });
            notify(res.message);
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const handleDeleteGuide = async (g) => {
        if (!window.confirm(`Hapus panduan "${g.title}"?`)) return;
        try {
            const res = await service.superuserDeleteGuide(g.id);
            notify(res.message);
            if (editingGuideId === g.id) {
                setEditingGuideId(null);
                setGuideForm({ title: '', category: 'owner', window_key: '', summary: '', stepsText: '', sort_order: 1, is_published: true });
            }
            await reload();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    const filteredTenants = (su.tenants || []).filter((t) => {
        if (tenantFilter === 'active' && t.status !== 'active') return false;
        if (tenantFilter === 'expiring' && !((t.days_remaining ?? 0) <= 7 || t.status !== 'active')) return false;
        if (tenantFilter === 'issue' && !(t.status !== 'active' || (t.open_complaints_count || 0) > 0 || (t.overdue_orders_count || 0) > 0)) return false;
        const q = tenantSearch.trim().toLowerCase();
        if (!q) return true;
        return (
            String(t.name || '').toLowerCase().includes(q) ||
            String(t.owner_name || '').toLowerCase().includes(q) ||
            String(t.phone_wa || '').toLowerCase().includes(q) ||
            String(t.slug || '').toLowerCase().includes(q)
        );
    });

    const filteredInvoices = (su.invoices || []).filter((inv) => {
        if (invoiceFilter === 'pending' && inv.status !== 'pending') return false;
        if (invoiceFilter === 'paid' && inv.status !== 'paid') return false;
        const q = invoiceSearch.trim().toLowerCase();
        if (!q) return true;
        return (
            String(inv.invoice_number || '').toLowerCase().includes(q) ||
            String(inv.tenant?.name || '').toLowerCase().includes(q) ||
            String(inv.type || '').toLowerCase().includes(q)
        );
    });

    const filteredGlobalLogs = (monitoring.critical_audit_logs || []).filter(
        (l) => auditFilter === 'all' || l.severity === auditFilter
    );

    const ownerUserOfInspect = inspectData?.users?.find((u) => u.role === 'owner') || inspectData?.users?.[0];

    return (
        <div className="space-y-5">
            <div className="inline-flex flex-wrap rounded-xl bg-slate-100 p-1.5 border border-slate-200 text-xs sm:text-sm gap-1">
                <button type="button" onClick={() => setTab('tenants')} className={`px-3.5 py-2 rounded-lg font-medium ${tab === 'tenants' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'}`}>
                    Mitra & Support ({su.tenants?.length || 0})
                </button>
                <button type="button" onClick={() => setTab('monitoring')} className={`px-3.5 py-2 rounded-lg font-medium flex items-center gap-1.5 ${tab === 'monitoring' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'}`}>
                    <span>Monitoring Global</span>
                    {(monitoring.open_complaints?.length > 0 || monitoring.expiring_tenants?.length > 0) && (
                        <span className="px-1.5 py-0.5 rounded-full bg-rose-600 text-white text-xs font-bold leading-none">
                            {(monitoring.open_complaints?.length || 0) + (monitoring.expiring_tenants?.length || 0)}
                        </span>
                    )}
                </button>
                <button type="button" onClick={() => setTab('invoices')} className={`px-3.5 py-2 rounded-lg font-medium flex items-center gap-1.5 ${tab === 'invoices' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'}`}>
                    <span>Tagihan ({su.invoices?.length || 0})</span>
                    {(monitoring.pending_invoices_count || 0) > 0 && (
                        <span className="px-1.5 py-0.5 rounded-full bg-amber-500 text-slate-950 text-xs font-bold leading-none">
                            {monitoring.pending_invoices_count}
                        </span>
                    )}
                </button>
                <button type="button" onClick={() => setTab('announcements')} className={`px-3.5 py-2 rounded-lg font-medium ${tab === 'announcements' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'}`}>
                    Pengumuman ({announcementsList.length})
                </button>
                <button type="button" onClick={() => setTab('guides')} className={`px-3.5 py-2 rounded-lg font-medium ${tab === 'guides' ? 'bg-white text-blue-700 shadow-2xs font-semibold' : 'text-slate-600'}`}>
                    Panduan Aplikasi ({guidesList.length})
                </button>
            </div>

            {/* TAB 1: MITRA UMKM & TENANT INSPECTOR / SUPPORT RECOVERY */}
            {tab === 'tenants' && (
                <div className="space-y-5">
                    <div className="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
                        <div className="bg-slate-50 border border-slate-200 rounded-xl p-4">
                            <div className="text-slate-500 text-xs sm:text-sm">Total Mitra UMKM</div>
                            <div className="text-xl sm:text-2xl font-bold text-slate-800 mt-1">{su.stats?.total_tenants || 0} Laundry</div>
                            <div className="text-xs text-slate-500 mt-0.5">Aktif: {su.stats?.active_tenants || 0}</div>
                        </div>
                        <div className="bg-slate-50 border border-slate-200 rounded-xl p-4">
                            <div className="text-slate-500 text-xs sm:text-sm">Total Cabang</div>
                            <div className="text-xl sm:text-2xl font-bold text-blue-700 mt-1">{su.stats?.total_branches || 0} Cabang</div>
                        </div>
                        <div className="bg-emerald-50/70 border border-emerald-200 rounded-xl p-4">
                            <div className="text-emerald-700 text-xs sm:text-sm">Estimasi MRR</div>
                            <div className="text-xl sm:text-2xl font-bold text-emerald-800 mt-1 tabular-nums">{formatRp(su.stats?.estimated_mrr)}</div>
                        </div>
                        <div className="bg-amber-50/70 border border-amber-200 rounded-xl p-4">
                            <div className="text-amber-800 text-xs sm:text-sm">Tagihan Pending / Komplain</div>
                            <div className="text-xl sm:text-2xl font-bold text-amber-900 mt-1">
                                {monitoring.pending_invoices_count || 0} / {monitoring.open_complaints?.length || 0}
                            </div>
                        </div>
                    </div>

                    {/* Panel Inspeksi Detail Mitra (Support & Recovery) */}
                    {inspectLoading && (
                        <div className="p-6 rounded-xl border border-blue-200 bg-blue-50/50 text-center text-sm font-semibold text-blue-700">
                            Memuat detail mitra, akun user, cabang, order & audit log...
                        </div>
                    )}

                    {inspectData && !inspectLoading && (
                        <div className="bg-slate-50 border-2 border-blue-300 rounded-2xl p-5 space-y-5">
                            <div className="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 pb-3.5">
                                <div>
                                    <div className="text-xs uppercase font-bold tracking-wider text-blue-700">Inspeksi & Perbaikan Data Mitra</div>
                                    <h3 className="text-lg sm:text-xl font-bold text-slate-900 mt-0.5">{inspectData.tenant?.name}</h3>
                                    <div className="text-xs sm:text-sm text-slate-600 mt-0.5">
                                        Owner: <strong>{inspectData.tenant?.owner_name}</strong> • WA: {inspectData.tenant?.phone_wa || '-'} • Token WA: <strong>{inspectData.tenant?.wa_token_balance ?? 0}</strong> • Sisa Aktif: <strong>{inspectData.tenant?.days_remaining ?? 0} hari</strong>
                                    </div>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    {ownerUserOfInspect && (
                                        <button
                                            type="button"
                                            onClick={() => handleImpersonate(ownerUserOfInspect)}
                                            className="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs sm:text-sm font-bold transition"
                                        >
                                            Masuk Sebagai Owner (Support Mode)
                                        </button>
                                    )}
                                    <button
                                        type="button"
                                        onClick={() => setInspectData(null)}
                                        className="px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs sm:text-sm font-semibold"
                                    >
                                        Tutup Inspeksi
                                    </button>
                                </div>
                            </div>

                            {/* KPI Cepat Mitra Terpilih */}
                            <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs sm:text-sm">
                                <div className="bg-white border border-slate-200 rounded-xl p-3">
                                    <span className="text-slate-500 block">Omzet Lunas Total</span>
                                    <strong className="text-slate-900 text-base tabular-nums">{formatRp(inspectData.metrics?.paid_revenue)}</strong>
                                </div>
                                <div className="bg-white border border-slate-200 rounded-xl p-3">
                                    <span className="text-slate-500 block">Total Order / Overdue</span>
                                    <strong className="text-slate-900 text-base">{inspectData.metrics?.total_orders} / <span className="text-red-600">{inspectData.metrics?.overdue_orders}</span></strong>
                                </div>
                                <div className="bg-white border border-slate-200 rounded-xl p-3">
                                    <span className="text-slate-500 block">Staf Aktif / Cabang</span>
                                    <strong className="text-slate-900 text-base">{inspectData.metrics?.active_staff} / {inspectData.branches?.length}</strong>
                                </div>
                                <div className="bg-white border border-slate-200 rounded-xl p-3">
                                    <span className="text-slate-500 block">Komplain Terbuka</span>
                                    <strong className={`text-base ${(inspectData.metrics?.open_complaints || 0) > 0 ? 'text-rose-600' : 'text-emerald-700'}`}>
                                        {inspectData.metrics?.open_complaints || 0} kasus
                                    </strong>
                                </div>
                            </div>

                            {/* Form Perbaikan Profil Tenant, Status, Kuota & Reset PIN Owner */}
                            <form onSubmit={handleSaveInspectTenant} className="bg-white border border-slate-200 rounded-xl p-4 space-y-3 text-xs sm:text-sm">
                                <div className="font-bold text-slate-800">Pengaturan Langganan, Kuota & Reset PIN Owner</div>
                                <div className="grid sm:grid-cols-3 lg:grid-cols-4 gap-3">
                                    <div>
                                        <label className="block text-slate-500 mb-1">Nama Toko</label>
                                        <input value={tenantEditForm.name} onChange={(e) => setTenantEditForm({ ...tenantEditForm, name: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300" />
                                    </div>
                                    <div>
                                        <label className="block text-slate-500 mb-1">Nama Owner</label>
                                        <input value={tenantEditForm.owner_name} onChange={(e) => setTenantEditForm({ ...tenantEditForm, owner_name: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300" />
                                    </div>
                                    <div>
                                        <label className="block text-slate-500 mb-1">No WA Owner</label>
                                        <input value={tenantEditForm.phone_wa} onChange={(e) => setTenantEditForm({ ...tenantEditForm, phone_wa: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300" />
                                    </div>
                                    <div>
                                        <label className="block text-slate-500 mb-1">Status Akun Toko</label>
                                        <select value={tenantEditForm.status} onChange={(e) => setTenantEditForm({ ...tenantEditForm, status: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300 font-semibold">
                                            <option value="active">Aktif</option>
                                            <option value="grace_period">Masa Tenggang</option>
                                            <option value="suspended">Suspend (Terkunci)</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label className="block text-slate-500 mb-1">Paket Langganan</label>
                                        <select value={tenantEditForm.plan} onChange={(e) => setTenantEditForm({ ...tenantEditForm, plan: e.target.value, max_branches: e.target.value === 'juragan_500k' ? 15 : 3 })} className="w-full px-3 py-2 rounded-lg border border-slate-300 font-semibold">
                                            <option value="umkm_100k">UMKM (Rp 100rb)</option>
                                            <option value="juragan_500k">Juragan (Rp 500rb)</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label className="block text-slate-500 mb-1">Kuota Maks Cabang</label>
                                        <input type="number" min="1" max="100" value={tenantEditForm.max_branches} onChange={(e) => setTenantEditForm({ ...tenantEditForm, max_branches: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300" />
                                    </div>
                                    <div>
                                        <label className="block text-slate-500 mb-1">Tambah Masa Aktif (Hari)</label>
                                        <input type="number" min="0" max="365" value={tenantEditForm.extend_days} onChange={(e) => setTenantEditForm({ ...tenantEditForm, extend_days: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300" />
                                    </div>
                                    <div>
                                        <label className="block text-slate-500 mb-1">Bonus Token WA</label>
                                        <input type="number" min="0" max="5000" value={tenantEditForm.bonus_wa_tokens} onChange={(e) => setTenantEditForm({ ...tenantEditForm, bonus_wa_tokens: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300" />
                                    </div>
                                    <div>
                                        <label className="block text-slate-500 mb-1">Reset PIN Owner (4–6 digit)</label>
                                        <input type="password" maxLength={6} placeholder="Kosongkan jika tetap" value={tenantEditForm.reset_owner_pin} onChange={(e) => setTenantEditForm({ ...tenantEditForm, reset_owner_pin: e.target.value })} className="w-full px-3 py-2 rounded-lg border border-slate-300" />
                                    </div>
                                </div>
                                <button type="submit" className="px-4 py-2 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold">
                                    Simpan Perbaikan Mitra
                                </button>
                            </form>

                            {/* Sub-tab Data Mitra */}
                            <div className="inline-flex flex-wrap rounded-lg bg-white p-1 border border-slate-200 text-xs font-semibold gap-1">
                                {[
                                    { id: 'users', label: `Akun User (${inspectData.users?.length || 0})` },
                                    { id: 'branches', label: `Cabang (${inspectData.branches?.length || 0})` },
                                    { id: 'orders', label: `Order & Komplain (${inspectData.recent_orders?.length || 0})` },
                                    { id: 'logs', label: `Audit Log (${inspectData.recent_audit_logs?.length || 0})` },
                                ].map((st) => (
                                    <button
                                        key={st.id}
                                        type="button"
                                        onClick={() => setInspectTab(st.id)}
                                        className={`px-3 py-1.5 rounded-md ${inspectTab === st.id ? 'bg-blue-700 text-white' : 'text-slate-600 hover:bg-slate-50'}`}
                                    >
                                        {st.label}
                                    </button>
                                ))}
                            </div>

                            {inspectTab === 'users' && (
                                <div className="space-y-3">
                                    {editingUserId && (
                                        <form onSubmit={handleSaveUserEdit} className="bg-amber-50/70 border border-amber-300 rounded-xl p-4 space-y-3 text-xs sm:text-sm">
                                            <div className="flex items-center justify-between">
                                                <span className="font-bold text-slate-900">Perbaiki Akun User / Reset Password: {userEditForm.name}</span>
                                                <button type="button" onClick={() => setEditingUserId(null)} className="text-xs font-semibold text-slate-600">Batal</button>
                                            </div>
                                            <div className="grid sm:grid-cols-3 gap-3">
                                                <input required placeholder="Nama" value={userEditForm.name} onChange={(e) => setUserEditForm({ ...userEditForm, name: e.target.value })} className="px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                                                <input type="email" required placeholder="Email Login" value={userEditForm.email} onChange={(e) => setUserEditForm({ ...userEditForm, email: e.target.value })} className="px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                                                <input placeholder="No WA / HP" value={userEditForm.phone} onChange={(e) => setUserEditForm({ ...userEditForm, phone: e.target.value })} className="px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                                                <select value={userEditForm.role} onChange={(e) => setUserEditForm({ ...userEditForm, role: e.target.value })} className="px-3 py-2 rounded-lg border border-slate-300 bg-white font-medium">
                                                    <option value="owner">Owner</option>
                                                    <option value="admin_branch">Admin Cabang</option>
                                                    <option value="cashier">Kasir</option>
                                                    <option value="production">Produksi</option>
                                                    <option value="courier">Kurir</option>
                                                </select>
                                                <select value={userEditForm.branch_id} onChange={(e) => setUserEditForm({ ...userEditForm, branch_id: e.target.value })} className="px-3 py-2 rounded-lg border border-slate-300 bg-white">
                                                    <option value="">-- Cabang Default --</option>
                                                    {(inspectData.branches || []).map((b) => (
                                                        <option key={b.id} value={b.id}>{b.name}</option>
                                                    ))}
                                                </select>
                                                <input type="password" placeholder="Password Baru (kosong = tetap)" value={userEditForm.new_password} onChange={(e) => setUserEditForm({ ...userEditForm, new_password: e.target.value })} className="px-3 py-2 rounded-lg border border-slate-300 bg-white" />
                                            </div>
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <label className="flex items-center gap-2 font-medium text-slate-800">
                                                    <input type="checkbox" checked={Boolean(userEditForm.is_active)} onChange={(e) => setUserEditForm({ ...userEditForm, is_active: e.target.checked })} />
                                                    Akun Aktif (Bisa Login)
                                                </label>
                                                <button type="submit" className="px-4 py-2 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold">
                                                    Simpan Perubahan User
                                                </button>
                                            </div>
                                        </form>
                                    )}

                                    <div className="divide-y divide-slate-200 border border-slate-200 rounded-xl bg-white">
                                        {(inspectData.users || []).map((u) => (
                                            <div key={u.id} className="p-3.5 flex flex-wrap items-center justify-between gap-3 text-xs sm:text-sm">
                                                <div>
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="font-bold text-slate-900">{u.name}</span>
                                                        <span className="px-2 py-0.5 rounded bg-blue-50 text-blue-700 text-xs font-semibold">
                                                            {SUP_USER_ROLE_LABELS[u.role] || u.role}
                                                        </span>
                                                        <span className={`px-2 py-0.5 rounded text-xs font-semibold ${u.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-700'}`}>
                                                            {u.is_active ? 'Aktif' : 'Nonaktif'}
                                                        </span>
                                                    </div>
                                                    <div className="text-slate-500 mt-0.5">
                                                        Email: <strong>{u.email}</strong> • WA: {u.phone || '-'} • {u.branch_name}
                                                    </div>
                                                </div>
                                                <div className="flex flex-wrap gap-2 text-xs">
                                                    <button type="button" onClick={() => handleOpenEditUser(u)} className="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 font-semibold inline-flex items-center gap-1">
                                                        <Edit3 className="w-3.5 h-3.5" /> Edit / Reset Password
                                                    </button>
                                                    <button type="button" onClick={() => handleImpersonate(u)} className="px-3 py-1.5 rounded-lg bg-amber-100 hover:bg-amber-200 text-amber-900 font-semibold">
                                                        Masuk Sebagai User
                                                    </button>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {inspectTab === 'branches' && (
                                <div className="divide-y divide-slate-200 border border-slate-200 rounded-xl bg-white text-xs sm:text-sm">
                                    {(inspectData.branches || []).map((b) => (
                                        <div key={b.id} className="p-3.5 flex flex-wrap justify-between gap-2">
                                            <div>
                                                <div className="font-bold text-slate-900">{b.name} ({b.code}) {b.is_main ? '• Utama' : ''}</div>
                                                <div className="text-slate-500">{b.address} • WA: {b.phone_wa}</div>
                                            </div>
                                            <div className="text-right text-slate-600">
                                                <div>Stok Deterjen: <strong>{b.detergent_stock_ml} ml</strong></div>
                                                <div>Radius GPS: {b.gps_radius_meters}m • {b.is_active ? 'Aktif' : 'Nonaktif'}</div>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}

                            {inspectTab === 'orders' && (
                                <div className="space-y-3">
                                    {(inspectData.recent_complaints || []).length > 0 && (
                                        <div className="border border-rose-200 rounded-xl bg-rose-50/50 p-3.5 space-y-2 text-xs sm:text-sm">
                                            <div className="font-bold text-rose-900">Komplain Terbaru Mitra</div>
                                            {inspectData.recent_complaints.map((c) => (
                                                <div key={c.id} className="bg-white border border-rose-200 rounded-lg p-2.5 flex justify-between gap-2">
                                                    <div>
                                                        <strong>{c.order?.invoice_code || `Order #${c.order_id}`}</strong> — {c.description}
                                                    </div>
                                                    <span className="uppercase text-xs font-bold text-rose-700 shrink-0">{c.status}</span>
                                                </div>
                                            ))}
                                        </div>
                                    )}

                                    <div className="divide-y divide-slate-200 border border-slate-200 rounded-xl bg-white text-xs sm:text-sm">
                                        {(inspectData.recent_orders || []).map((o) => (
                                            <div key={o.id} className="p-3 flex flex-wrap justify-between gap-2">
                                                <div>
                                                    <span className="font-mono font-bold text-slate-900">{o.invoice_code}</span>
                                                    <span className="ml-2 text-slate-600">{o.customer?.name || '-'} • {o.branch?.name || '-'}</span>
                                                </div>
                                                <div className="flex items-center gap-2">
                                                    <span className="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold">{o.process_status}</span>
                                                    <span className="font-bold text-slate-900 tabular-nums">{formatRp(o.total_amount)}</span>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {inspectTab === 'logs' && (
                                <div className="divide-y divide-slate-200 border border-slate-200 rounded-xl bg-white text-xs sm:text-sm">
                                    {(inspectData.recent_audit_logs || []).length === 0 ? (
                                        <div className="p-4 text-slate-500">Belum ada catatan audit pada mitra ini.</div>
                                    ) : (
                                        inspectData.recent_audit_logs.map((lg) => (
                                            <div key={lg.id} className="p-3 flex justify-between gap-2">
                                                <div>
                                                    <span className="font-semibold text-slate-900">{lg.actor_name}</span>
                                                    <span className="ml-2 text-slate-400">{String(lg.created_at || '').slice(0, 16).replace('T', ' ')}</span>
                                                    <div className="text-slate-600 mt-0.5">{lg.description}</div>
                                                </div>
                                                <span className="font-mono text-slate-400 shrink-0">{lg.target_ref}</span>
                                            </div>
                                        ))
                                    )}
                                </div>
                            )}
                        </div>
                    )}

                    {/* Filter & Daftar Mitra */}
                    <div className="flex flex-wrap items-center justify-between gap-2.5">
                        <div className="relative flex-1 min-w-[220px] max-w-sm">
                            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input
                                type="text"
                                placeholder="Cari nama laundry, owner, no WA..."
                                value={tenantSearch}
                                onChange={(e) => setTenantSearch(e.target.value)}
                                className="w-full pl-9 pr-3 py-2 rounded-lg border border-slate-300 bg-white text-sm"
                            />
                        </div>
                        <div className="inline-flex rounded-lg bg-slate-100 p-1 border border-slate-200 text-xs font-semibold">
                            {[
                                { id: 'all', label: 'Semua' },
                                { id: 'active', label: 'Aktif' },
                                { id: 'expiring', label: 'Expiring ≤7hr / Nonaktif' },
                                { id: 'issue', label: 'Ada Komplain / Overdue' },
                            ].map((f) => (
                                <button
                                    key={f.id}
                                    type="button"
                                    onClick={() => setTenantFilter(f.id)}
                                    className={`px-3 py-1.5 rounded-md ${tenantFilter === f.id ? 'bg-white text-blue-700 shadow-2xs' : 'text-slate-600'}`}
                                >
                                    {f.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="space-y-3">
                        {filteredTenants.map((t) => (
                            <div key={t.id} className="bg-slate-50 border border-slate-200 rounded-xl p-4 sm:p-5 flex flex-wrap items-center justify-between gap-3 text-sm sm:text-base">
                                <div className="space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-semibold text-slate-900">{t.name}</span>
                                        <span className={`text-xs px-2 py-0.5 rounded font-semibold uppercase ${
                                            t.status === 'active' ? 'bg-emerald-100 text-emerald-800' : t.status === 'grace_period' ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-700'
                                        }`}>
                                            {t.status}
                                        </span>
                                        {(t.open_complaints_count || 0) > 0 && (
                                            <span className="text-xs px-2 py-0.5 rounded bg-rose-100 text-rose-800 font-semibold">
                                                {t.open_complaints_count} Komplain
                                            </span>
                                        )}
                                        {(t.overdue_orders_count || 0) > 0 && (
                                            <span className="text-xs px-2 py-0.5 rounded bg-red-100 text-red-700 font-semibold">
                                                {t.overdue_orders_count} Overdue
                                            </span>
                                        )}
                                    </div>
                                    <div className="text-slate-500 text-xs sm:text-sm">
                                        Owner: {t.owner_name} ({t.phone_wa || '-'}) • {t.branches_count}/{t.max_branches} Cabang • {t.users_count} User • Paket: {t.plan === 'juragan_500k' ? 'Rp 500rb' : 'Rp 100rb'} • Sisa: {t.days_remaining ?? 0} hr • Omzet: {formatRp(t.paid_revenue)}
                                    </div>
                                </div>
                                <div className="flex flex-wrap gap-2 text-xs sm:text-sm">
                                    <button
                                        type="button"
                                        onClick={() => openInspector(t.id)}
                                        className="px-3.5 py-2 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold"
                                    >
                                        Inspeksi & Perbaiki Data
                                    </button>
                                    <button type="button" onClick={() => handleQuickUpdateTenant(t, t.plan, 'active', 30)} className="px-3 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-medium">
                                        +30 Hari
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => handleQuickUpdateTenant(t, t.plan === 'juragan_500k' ? 'umkm_100k' : 'juragan_500k', t.status, 0)}
                                        className="px-3 py-2 rounded-lg bg-white border border-slate-300 text-slate-700 font-medium"
                                    >
                                        Ubah Paket
                                    </button>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {/* TAB 2: MONITORING GLOBAL LINTAS MITRA */}
            {tab === 'monitoring' && (
                <div className="space-y-5 text-sm">
                    <div className="border border-amber-200 rounded-xl overflow-hidden bg-white">
                        <div className="px-5 py-3.5 bg-amber-50 border-b border-amber-200 font-bold text-amber-900">
                            Mitra Masa Aktif Hampir Habis (≤ 7 Hari) atau Terkunci ({monitoring.expiring_tenants?.length || 0})
                        </div>
                        {(monitoring.expiring_tenants || []).length === 0 ? (
                            <div className="p-4 text-slate-500">Semua mitra dalam kondisi aktif normal (&gt; 7 hari).</div>
                        ) : (
                            <div className="divide-y divide-slate-200">
                                {monitoring.expiring_tenants.map((t) => (
                                    <div key={t.id} className="p-4 flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <div className="font-bold text-slate-900">{t.name} <span className="text-xs font-normal text-slate-500">({t.status})</span></div>
                                            <div className="text-xs text-slate-600">Owner: {t.owner_name} • WA: {t.phone_wa || '-'} • Sisa masa aktif: <strong>{t.days_remaining} hari</strong></div>
                                        </div>
                                        <div className="flex gap-2 text-xs">
                                            <button type="button" onClick={() => openInspector(t.id)} className="px-3 py-1.5 rounded-lg bg-blue-700 text-white font-semibold">
                                                Inspeksi
                                            </button>
                                            <button type="button" onClick={() => handleQuickUpdateTenant(t, t.plan, 'active', 30)} className="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold">
                                                Aktifkan +30 Hr
                                            </button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    <div className="border border-rose-200 rounded-xl overflow-hidden bg-white">
                        <div className="px-5 py-3.5 bg-rose-50 border-b border-rose-200 font-bold text-rose-900">
                            Komplain Pelanggan Terbuka Lintas Mitra ({monitoring.open_complaints?.length || 0})
                        </div>
                        {(monitoring.open_complaints || []).length === 0 ? (
                            <div className="p-4 text-slate-500">Tidak ada komplain terbuka di seluruh platform.</div>
                        ) : (
                            <div className="divide-y divide-slate-200">
                                {monitoring.open_complaints.map((c) => (
                                    <div key={c.id} className="p-4 flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <div className="font-bold text-slate-900">{c.tenant_name} • {c.order?.invoice_code || `Order #${c.order_id}`}</div>
                                            <div className="text-xs sm:text-sm text-slate-600">{c.description}</div>
                                        </div>
                                        <button type="button" onClick={() => openInspector(c.tenant_id)} className="px-3 py-1.5 rounded-lg border border-blue-200 bg-blue-50 text-blue-700 text-xs font-semibold">
                                            Inspeksi Mitra
                                        </button>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    <div className="border border-slate-200 rounded-xl overflow-hidden bg-white">
                        <div className="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                            <span className="font-bold text-slate-800">Audit Log Keamanan Global</span>
                            <div className="inline-flex rounded-lg bg-white p-1 border border-slate-200 text-xs font-semibold">
                                {[
                                    { id: 'all', label: 'Semua' },
                                    { id: 'critical', label: 'Kritis' },
                                    { id: 'warning', label: 'Peringatan' },
                                    { id: 'info', label: 'Info' },
                                ].map((f) => (
                                    <button key={f.id} type="button" onClick={() => setAuditFilter(f.id)} className={`px-2.5 py-1 rounded ${auditFilter === f.id ? 'bg-blue-700 text-white' : 'text-slate-600'}`}>
                                        {f.label}
                                    </button>
                                ))}
                            </div>
                        </div>
                        <div className="divide-y divide-slate-200">
                            {filteredGlobalLogs.map((lg) => (
                                <div key={lg.id} className="p-3.5 flex flex-wrap items-center justify-between gap-2 text-xs sm:text-sm">
                                    <div>
                                        <div className="font-semibold text-slate-900">
                                            [{lg.tenant_name}] {lg.actor_name}
                                            <span className="ml-2 text-xs font-normal text-slate-400">{String(lg.created_at || '').slice(0, 16).replace('T', ' ')}</span>
                                        </div>
                                        <div className="text-slate-600 mt-0.5">{lg.description}</div>
                                    </div>
                                    <span className="font-mono text-xs text-slate-400">{lg.target_ref}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 3: TAGIHAN & KONFIRMASI MANUAL */}
            {tab === 'invoices' && (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-2.5">
                        <div className="relative flex-1 min-w-[200px] max-w-sm">
                            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input
                                type="text"
                                placeholder="Cari no invoice, nama mitra, jenis paket..."
                                value={invoiceSearch}
                                onChange={(e) => setInvoiceSearch(e.target.value)}
                                className="w-full pl-9 pr-3 py-2 rounded-lg border border-slate-300 bg-white text-sm"
                            />
                        </div>
                        <div className="inline-flex rounded-lg bg-slate-100 p-1 border border-slate-200 text-xs font-semibold">
                            {[
                                { id: 'all', label: 'Semua' },
                                { id: 'pending', label: 'Pending' },
                                { id: 'paid', label: 'Lunas' },
                            ].map((f) => (
                                <button key={f.id} type="button" onClick={() => setInvoiceFilter(f.id)} className={`px-3 py-1.5 rounded-md ${invoiceFilter === f.id ? 'bg-white text-blue-700 shadow-2xs' : 'text-slate-600'}`}>
                                    {f.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="divide-y divide-slate-200 border border-slate-200 rounded-xl bg-white text-sm">
                        {filteredInvoices.length === 0 ? (
                            <div className="p-6 text-center text-slate-500">Belum ada tagihan langganan yang cocok.</div>
                        ) : (
                            filteredInvoices.map((inv) => (
                                <div key={inv.id} className="p-4 flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-mono font-bold text-slate-900">{inv.invoice_number}</span>
                                            <span className="font-semibold text-slate-700">{inv.tenant?.name || `Tenant #${inv.tenant_id}`}</span>
                                            <span className={`px-2 py-0.5 rounded text-xs font-bold uppercase ${inv.status === 'paid' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}`}>
                                                {inv.status}
                                            </span>
                                        </div>
                                        <div className="text-xs text-slate-500 mt-0.5">
                                            Jenis: {inv.type} • Nominal: <strong>{formatRp(inv.amount)}</strong> • {inv.paid_at ? `Dibayar: ${String(inv.paid_at).slice(0, 16).replace('T', ' ')}` : `Dibuat: ${String(inv.created_at || '').slice(0, 16).replace('T', ' ')}`}
                                        </div>
                                    </div>
                                    <div className="flex gap-2 text-xs">
                                        {inv.status !== 'paid' && (
                                            <button type="button" onClick={() => handleMarkInvoicePaid(inv)} className="px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold">
                                                Konfirmasi Lunas Manual
                                            </button>
                                        )}
                                        <button type="button" onClick={() => openInspector(inv.tenant_id)} className="px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 font-semibold">
                                            Lihat Mitra
                                        </button>
                                    </div>
                                </div>
                            ))
                        )}
                    </div>
                </div>
            )}

            {tab === 'announcements' && (
                <div className="space-y-4">
                    <form onSubmit={handleSaveAnnouncement} className="bg-slate-50 border border-slate-200 rounded-xl p-5 space-y-3 text-sm">
                        <div className="flex items-center justify-between">
                            <span className="font-bold text-slate-900">{editingAnnId ? 'Edit Pengumuman' : 'Siarkan Pengumuman Baru'}</span>
                            {editingAnnId && (
                                <button type="button" onClick={() => { setEditingAnnId(null); setAnnForm({ title: '', message: '', level: 'info', is_active: true }); }} className="text-xs font-semibold text-slate-500">
                                    Batal Edit
                                </button>
                            )}
                        </div>
                        <div className="grid sm:grid-cols-3 gap-3">
                            <input required placeholder="Judul Pengumuman *" value={annForm.title} onChange={(e) => setAnnForm({ ...annForm, title: e.target.value })} className="sm:col-span-2 px-3.5 py-2 rounded-lg border border-slate-300 bg-white" />
                            <select value={annForm.level} onChange={(e) => setAnnForm({ ...annForm, level: e.target.value })} className="px-3.5 py-2 rounded-lg border border-slate-300 bg-white font-medium">
                                <option value="info">Info</option>
                                <option value="promo">Promo</option>
                                <option value="warning">Peringatan</option>
                            </select>
                        </div>
                        <textarea required rows="2" placeholder="Isi pesan pengumuman untuk seluruh mitra UMKM..." value={annForm.message} onChange={(e) => setAnnForm({ ...annForm, message: e.target.value })} className="w-full px-3.5 py-2 rounded-lg border border-slate-300 bg-white" />
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <label className="flex items-center gap-2 text-xs sm:text-sm text-slate-700">
                                <input type="checkbox" checked={Boolean(annForm.is_active)} onChange={(e) => setAnnForm({ ...annForm, is_active: e.target.checked })} />
                                Tampilkan di Desktop UMKM (Aktif)
                            </label>
                            <button type="submit" className="px-4 py-2 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold">
                                {editingAnnId ? 'Simpan Perubahan' : 'Terbitkan Pengumuman'}
                            </button>
                        </div>
                    </form>

                    <div className="space-y-3">
                        {announcementsList.map((a) => (
                            <div key={a.id} className="bg-white border border-slate-200 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3 text-sm">
                                <div className="space-y-1 max-w-2xl">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-bold text-slate-900">{a.title}</span>
                                        <span className="text-xs px-2 py-0.5 rounded bg-blue-50 text-blue-700 font-semibold uppercase">{a.level}</span>
                                        <span className={`text-xs px-2 py-0.5 rounded font-semibold ${a.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600'}`}>
                                            {a.is_active ? 'Aktif' : 'Nonaktif'}
                                        </span>
                                    </div>
                                    <div className="text-slate-600 text-xs sm:text-sm">{a.message}</div>
                                </div>
                                <div className="flex flex-wrap gap-2 text-xs">
                                    <button type="button" onClick={() => { setEditingAnnId(a.id); setAnnForm({ title: a.title, message: a.message, level: a.level || 'info', is_active: Boolean(a.is_active) }); }} className="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 font-semibold inline-flex items-center gap-1">
                                        <Edit3 className="w-3.5 h-3.5" /> Edit
                                    </button>
                                    <button type="button" onClick={() => handleToggleAnnouncement(a)} className="px-3 py-1.5 rounded-lg border border-amber-200 bg-amber-50 text-amber-800 font-semibold">
                                        {a.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                    </button>
                                    <button type="button" onClick={() => handleDeleteAnnouncement(a)} className="px-3 py-1.5 rounded-lg border border-red-200 bg-white hover:bg-red-50 text-red-700 font-semibold inline-flex items-center gap-1">
                                        <Trash2 className="w-3.5 h-3.5" /> Hapus
                                    </button>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {tab === 'guides' && (
                <div className="space-y-4">
                    <form onSubmit={handleSaveGuide} className="bg-slate-50 border border-slate-200 rounded-xl p-5 space-y-3 text-sm">
                        <div className="flex items-center justify-between">
                            <span className="font-bold text-slate-900">{editingGuideId ? 'Edit Artikel Panduan' : 'Tambah Artikel Panduan Baru'}</span>
                            {editingGuideId && (
                                <button type="button" onClick={() => { setEditingGuideId(null); setGuideForm({ title: '', category: 'owner', window_key: '', summary: '', stepsText: '', sort_order: 1, is_published: true }); }} className="text-xs font-semibold text-slate-500">
                                    Batal Edit
                                </button>
                            )}
                        </div>
                        <div className="grid sm:grid-cols-3 gap-3">
                            <input required placeholder="Judul Panduan *" value={guideForm.title} onChange={(e) => setGuideForm({ ...guideForm, title: e.target.value })} className="sm:col-span-2 px-3.5 py-2 rounded-lg border border-slate-300 bg-white" />
                            <input required placeholder="Kategori (owner / kasir / kurir)" value={guideForm.category} onChange={(e) => setGuideForm({ ...guideForm, category: e.target.value })} className="px-3.5 py-2 rounded-lg border border-slate-300 bg-white" />
                            <input required placeholder="Ringkasan singkat *" value={guideForm.summary} onChange={(e) => setGuideForm({ ...guideForm, summary: e.target.value })} className="sm:col-span-2 px-3.5 py-2 rounded-lg border border-slate-300 bg-white" />
                            <input type="number" min="0" placeholder="Urutan" value={guideForm.sort_order} onChange={(e) => setGuideForm({ ...guideForm, sort_order: e.target.value })} className="px-3.5 py-2 rounded-lg border border-slate-300 bg-white" />
                        </div>
                        <textarea required rows="3" placeholder="Langkah-langkah panduan (tulis 1 langkah per baris)..." value={guideForm.stepsText} onChange={(e) => setGuideForm({ ...guideForm, stepsText: e.target.value })} className="w-full px-3.5 py-2 rounded-lg border border-slate-300 bg-white" />
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <label className="flex items-center gap-2 text-xs sm:text-sm text-slate-700">
                                <input type="checkbox" checked={Boolean(guideForm.is_published)} onChange={(e) => setGuideForm({ ...guideForm, is_published: e.target.checked })} />
                                Publikasikan ke Buku Panduan UMKM
                            </label>
                            <button type="submit" className="px-4 py-2 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold">
                                {editingGuideId ? 'Simpan Perubahan' : 'Terbitkan Panduan'}
                            </button>
                        </div>
                    </form>

                    <div className="space-y-3">
                        {guidesList.map((g) => (
                            <div key={g.id} className="bg-white border border-slate-200 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3 text-sm">
                                <div className="space-y-1 max-w-2xl">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-bold text-slate-900">{g.title}</span>
                                        <span className="text-xs px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold uppercase">{g.category}</span>
                                        <span className={`text-xs px-2 py-0.5 rounded font-semibold ${g.is_published ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600'}`}>
                                            {g.is_published ? 'Terbit' : 'Draft'}
                                        </span>
                                    </div>
                                    <div className="text-slate-600 text-xs sm:text-sm">{g.summary}</div>
                                </div>
                                <div className="flex flex-wrap gap-2 text-xs">
                                    <button type="button" onClick={() => { setEditingGuideId(g.id); setGuideForm({ title: g.title, category: g.category || 'owner', window_key: g.window_key || '', summary: g.summary || '', stepsText: (g.steps_json || []).join('\n'), sort_order: g.sort_order || 1, is_published: Boolean(g.is_published) }); }} className="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 font-semibold inline-flex items-center gap-1">
                                        <Edit3 className="w-3.5 h-3.5" /> Edit
                                    </button>
                                    <button type="button" onClick={() => handleToggleGuide(g)} className="px-3 py-1.5 rounded-lg border border-amber-200 bg-amber-50 text-amber-800 font-semibold">
                                        {g.is_published ? 'Draft' : 'Terbitkan'}
                                    </button>
                                    <button type="button" onClick={() => handleDeleteGuide(g)} className="px-3 py-1.5 rounded-lg border border-red-200 bg-white hover:bg-red-50 text-red-700 font-semibold inline-flex items-center gap-1">
                                        <Trash2 className="w-3.5 h-3.5" /> Hapus
                                    </button>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            )}
        </div>
    );
}
