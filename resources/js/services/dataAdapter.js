import { demoSandboxService } from './demoSandbox';

function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

async function apiFetch(url, options = {}) {
    const res = await fetch(url, {
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': getCsrfToken(),
            ...(options.headers || {}),
        },
        ...options,
    });

    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        const err = new Error(data.message || 'Terjadi kesalahan pada permintaan.');
        err.status = res.status;
        err.requires_upgrade = data.requires_upgrade;
        throw err;
    }
    return data;
}

export function createDataService(mode) {
    if (mode === 'demo') {
        return demoSandboxService;
    }

    return {
        bootstrap: (branchId = null) =>
            apiFetch(`/api/workspace/bootstrap${branchId ? `?branch_id=${branchId}` : ''}`),
        updateTenant: (payload) =>
            apiFetch('/api/workspace/tenant/update', { method: 'POST', body: JSON.stringify(payload) }),
        createOrder: (payload) =>
            apiFetch('/api/workspace/orders', { method: 'POST', body: JSON.stringify(payload) }),
        updateOrder: (orderId, payload) =>
            apiFetch(`/api/workspace/orders/${orderId}/update`, { method: 'POST', body: JSON.stringify(payload) }),
        advanceOrderStage: (orderId, payload) =>
            apiFetch(`/api/workspace/orders/${orderId}/stage`, { method: 'POST', body: JSON.stringify(payload) }),
        payOrder: (orderId, payload) =>
            apiFetch(`/api/workspace/orders/${orderId}/pay`, { method: 'POST', body: JSON.stringify(payload) }),
        voidOrder: (orderId, payload) =>
            apiFetch(`/api/workspace/orders/${orderId}/void`, { method: 'POST', body: JSON.stringify(payload) }),
        storeBranch: (payload) =>
            apiFetch('/api/workspace/branches', { method: 'POST', body: JSON.stringify(payload) }),
        updateBranch: (branchId, payload) =>
            apiFetch(`/api/workspace/branches/${branchId}/update`, { method: 'POST', body: JSON.stringify(payload) }),
        deleteBranch: (branchId) =>
            apiFetch(`/api/workspace/branches/${branchId}/delete`, { method: 'POST' }),
        updateBranchLocation: (branchId, payload) =>
            apiFetch(`/api/workspace/branches/${branchId}/location`, { method: 'POST', body: JSON.stringify(payload) }),
        storePackage: (payload) =>
            apiFetch('/api/workspace/packages', { method: 'POST', body: JSON.stringify(payload) }),
        updatePackage: (packageId, payload) =>
            apiFetch(`/api/workspace/packages/${packageId}/update`, { method: 'POST', body: JSON.stringify(payload) }),
        deletePackage: (packageId) =>
            apiFetch(`/api/workspace/packages/${packageId}/delete`, { method: 'POST' }),
        storeCustomer: (payload) =>
            apiFetch('/api/workspace/customers', { method: 'POST', body: JSON.stringify(payload) }),
        updateCustomer: (customerId, payload) =>
            apiFetch(`/api/workspace/customers/${customerId}/update`, { method: 'POST', body: JSON.stringify(payload) }),
        deleteCustomer: (customerId) =>
            apiFetch(`/api/workspace/customers/${customerId}/delete`, { method: 'POST' }),
        topupCustomerDeposit: (customerId, payload) =>
            apiFetch(`/api/workspace/customers/${customerId}/topup`, { method: 'POST', body: JSON.stringify(payload) }),
        searchCustomers: (query) => apiFetch(`/api/workspace/customers/search?q=${encodeURIComponent(query)}`),
        getDepositHistory: (customerId) => apiFetch(`/api/workspace/customers/${customerId}/deposit-history`),
        storePickupTask: (payload) =>
            apiFetch('/api/workspace/deliveries/pickup', { method: 'POST', body: JSON.stringify(payload) }),
        updateDelivery: (deliveryId, payload) =>
            apiFetch(`/api/workspace/deliveries/${deliveryId}/update`, { method: 'POST', body: JSON.stringify(payload) }),
        deleteDelivery: (deliveryId) =>
            apiFetch(`/api/workspace/deliveries/${deliveryId}/delete`, { method: 'POST' }),
        clockAttendance: (payload) =>
            apiFetch('/api/workspace/attendance/clock', { method: 'POST', body: JSON.stringify(payload) }),
        upsertManualAttendance: (payload) =>
            apiFetch('/api/workspace/attendance/manual', { method: 'POST', body: JSON.stringify(payload) }),
        storeSchedule: (payload) =>
            apiFetch('/api/workspace/schedules', { method: 'POST', body: JSON.stringify(payload) }),
        approveSchedule: (scheduleId, payload) =>
            apiFetch(`/api/workspace/schedules/${scheduleId}/approval`, { method: 'POST', body: JSON.stringify(payload) }),
        deleteSchedule: (scheduleId) =>
            apiFetch(`/api/workspace/schedules/${scheduleId}/delete`, { method: 'POST' }),
        storeExpense: (payload) =>
            apiFetch('/api/workspace/expenses', { method: 'POST', body: JSON.stringify(payload) }),
        updateExpense: (expenseId, payload) =>
            apiFetch(`/api/workspace/expenses/${expenseId}/update`, { method: 'POST', body: JSON.stringify(payload) }),
        deleteExpense: (expenseId) =>
            apiFetch(`/api/workspace/expenses/${expenseId}/delete`, { method: 'POST' }),
        closeBlindShift: (payload) =>
            apiFetch('/api/workspace/shifts/close-blind', { method: 'POST', body: JSON.stringify(payload) }),
        storeStaff: (payload) =>
            apiFetch('/api/workspace/staff', { method: 'POST', body: JSON.stringify(payload) }),
        updateStaff: (staffId, payload) =>
            apiFetch(`/api/workspace/staff/${staffId}/update`, { method: 'POST', body: JSON.stringify(payload) }),
        storeLoan: (payload) =>
            apiFetch('/api/workspace/loans', { method: 'POST', body: JSON.stringify(payload) }),
        updateLoan: (loanId, payload) =>
            apiFetch(`/api/workspace/loans/${loanId}/update`, { method: 'POST', body: JSON.stringify(payload) }),
        deleteLoan: (loanId) =>
            apiFetch(`/api/workspace/loans/${loanId}/delete`, { method: 'POST' }),
        payLoanInstallment: (loanId, payload) =>
            apiFetch(`/api/workspace/loans/${loanId}/pay`, { method: 'POST', body: JSON.stringify(payload) }),
        generatePayroll: (payload = {}) =>
            apiFetch('/api/workspace/payrolls/generate', { method: 'POST', body: JSON.stringify(payload) }),
        markPayrollPaid: (payrollId) =>
            apiFetch(`/api/workspace/payrolls/${payrollId}/mark-paid`, { method: 'POST' }),
        createSubscriptionInvoice: (payload) =>
            apiFetch('/api/workspace/billing/invoices', { method: 'POST', body: JSON.stringify(payload) }),
        confirmSubscriptionPayment: (invoiceId) =>
            apiFetch(`/api/workspace/billing/invoices/${invoiceId}/confirm`, { method: 'POST' }),
        storeComplaint: (orderId, payload) =>
            apiFetch(`/api/workspace/orders/${orderId}/complaints`, { method: 'POST', body: JSON.stringify(payload) }),
        resolveComplaint: (complaintId, payload) =>
            apiFetch(`/api/workspace/complaints/${complaintId}/resolve`, { method: 'POST', body: JSON.stringify(payload) }),
        leaveImpersonation: () =>
            apiFetch('/api/workspace/impersonate/leave', { method: 'POST' }),
        getFinancialLedger: (params = {}) => {
            const qs = new URLSearchParams(params).toString();
            return apiFetch(`/api/workspace/reports/ledger${qs ? `?${qs}` : ''}`);
        },

        // Superuser endpoints
        superuserUpdateTenant: (tenantId, payload) =>
            apiFetch(`/api/superuser/tenants/${tenantId}`, { method: 'POST', body: JSON.stringify(payload) }),
        superuserInspectTenant: (tenantId) =>
            apiFetch(`/api/superuser/tenants/${tenantId}/inspect`),
        superuserUpdateUser: (userId, payload) =>
            apiFetch(`/api/superuser/users/${userId}/update`, { method: 'POST', body: JSON.stringify(payload) }),
        superuserMarkInvoicePaid: (invoiceId) =>
            apiFetch(`/api/superuser/invoices/${invoiceId}/mark-paid`, { method: 'POST' }),
        superuserImpersonateUser: (userId) =>
            apiFetch(`/api/superuser/impersonate/${userId}`, { method: 'POST' }),
        superuserStoreAnnouncement: (payload) =>
            apiFetch('/api/superuser/announcements', { method: 'POST', body: JSON.stringify(payload) }),
        superuserUpdateAnnouncement: (announcementId, payload) =>
            apiFetch(`/api/superuser/announcements/${announcementId}/update`, { method: 'POST', body: JSON.stringify(payload) }),
        superuserDeleteAnnouncement: (announcementId) =>
            apiFetch(`/api/superuser/announcements/${announcementId}/delete`, { method: 'POST' }),
        superuserStoreGuide: (payload) =>
            apiFetch('/api/superuser/guides', { method: 'POST', body: JSON.stringify(payload) }),
        superuserUpdateGuide: (guideId, payload) =>
            apiFetch(`/api/superuser/guides/${guideId}/update`, { method: 'POST', body: JSON.stringify(payload) }),
        superuserDeleteGuide: (guideId) =>
            apiFetch(`/api/superuser/guides/${guideId}/delete`, { method: 'POST' }),
    };
}

function formatDurationId(absMs) {
    const totalMinutes = Math.max(1, Math.round(absMs / 60000));
    if (totalMinutes < 60) {
        return `${totalMinutes} menit`;
    }
    const hours = Math.round(totalMinutes / 60);
    if (hours < 24) {
        return `${hours} jam`;
    }
    const days = Math.floor(hours / 24);
    const remHours = hours % 24;
    return remHours > 0 ? `${days} hr ${remHours} jam` : `${days} hari`;
}

export function getDueInfo(order) {
    if (!order?.due_at || ['ready', 'completed', 'voided'].includes(order.process_status)) {
        return null;
    }

    const dueDate = new Date(order.due_at);
    if (Number.isNaN(dueDate.getTime())) {
        return null;
    }

    const diffMs = dueDate.getTime() - Date.now();
    const dueFormatted = dueDate.toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    });

    if (diffMs < 0) {
        return {
            state: 'overdue',
            diffMs,
            dueFormatted,
            badgeText: `TERLAMBAT ${formatDurationId(Math.abs(diffMs))}`,
        };
    }

    if (diffMs <= 4 * 3600 * 1000) {
        return {
            state: 'soon',
            diffMs,
            dueFormatted,
            badgeText: `Deadline ${formatDurationId(diffMs)} lagi`,
        };
    }

    return {
        state: 'ok',
        diffMs,
        dueFormatted,
        badgeText: `Target: ${dueFormatted}`,
    };
}

/**
 * Kompresi Foto Cucian / Absen di Sisi Browser -> WebP < 50 KB
 * Agar RAM Shared Hosting 0% terbebani dan tagihan AWS S3 super irit!
 */
/** maxDim & quality bisa dinaikkan untuk gambar yang harus tetap tajam (mis. QRIS agar tetap terbaca scanner). */
export async function compressImageToWebP(file, { maxDim = 780, quality = 0.7 } = {}) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = (ev) => {
            const img = new Image();
            img.onload = () => {
                let { width, height } = img;
                if (width > maxDim || height > maxDim) {
                    const scale = Math.min(maxDim / width, maxDim / height);
                    width = Math.round(width * scale);
                    height = Math.round(height * scale);
                }
                const canvas = document.createElement('canvas');
                canvas.width = width;
                canvas.height = height;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, width, height);
                canvas.toBlob(
                    (blob) => {
                        if (!blob) return reject(new Error('Gagal kompres gambar'));
                        resolve({
                            blob,
                            sizeKb: Math.max(1, Math.round(blob.size / 1024)),
                            previewUrl: URL.createObjectURL(blob),
                            // Dikirim bersama nota; server memeriksa ulang isinya.
                            dataUrl: canvas.toDataURL('image/webp', quality),
                        });
                    },
                    'image/webp',
                    quality
                );
            };
            img.onerror = reject;
            img.src = ev.target.result;
        };
        reader.onerror = reject;
        reader.readAsDataURL(file);
    });
}

/**
 * Tanggal lokal perangkat (YYYY-MM-DD). Jangan pakai toISOString(): itu tanggal UTC, meleset 7 jam di WIB.
 */
export function localDateStr(date = new Date()) {
    const d = date instanceof Date ? date : new Date(date);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

/**
 * total_pieces NULL = kasir sengaja memilih "tidak dihitung" saat menerima cucian.
 */
export function formatPieces(order, unit = 'Pcs') {
    return order?.total_pieces ? `${order.total_pieces} ${unit}` : 'Tidak dihitung';
}

/** Link chat WA ke nomor pelanggan (08xx → 628xx) dengan pesan terisi. Pakai api.whatsapp.com langsung: redirect wa.me kadang merusak emoji jadi "�". */
export function buildWaUrl(phone, text) {
    const cleanPhone = String(phone || '')
        .replace(/[^0-9]/g, '')
        .replace(/^0/, '62');
    return `https://api.whatsapp.com/send?phone=${cleanPhone}&text=${encodeURIComponent(text)}`;
}

export function formatRp(num) {
    return 'Rp ' + Number(num || 0).toLocaleString('id-ID');
}

/**
 * Format intent RawBT untuk semua printer thermal Bluetooth Rp 150 ribuan di Android
 */
export function buildRawBtUrl(order, tenantName, branch) {
    const lines = [
        tenantName || 'LAUNDRY UMKM',
        branch?.name || '',
        '--------------------------------',
        `Nota   : ${order.invoice_code}`,
        `Plg    : ${order.customer?.name || 'Belum diisi'}`,
        `Potong : ${formatPieces(order)} | Parfum: ${order.parfum_choice}`,
        order.due_at ? `Target : ${new Date(order.due_at).toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })}` : null,
        '--------------------------------',
        ...(order.items || []).map(
            (i) => `${i.package_name}\n${i.qty} ${i.unit_type} x ${i.unit_price} = Rp ${Number(i.subtotal).toLocaleString('id-ID')}${i.item_notes ? `\n  Catatan: ${i.item_notes}` : ''}`
        ),
        '--------------------------------',
        `TOTAL  : ${formatRp(order.total_amount)}`,
        `STATUS : ${order.payment_status === 'paid' ? 'LUNAS' : 'BELUM BAYAR'}`,
        order.precheck_condition_notes ? `Ket    : ${order.precheck_condition_notes}` : null,
        '--------------------------------',
        `Cek cucian: ${order.tracking_url || ''}`,
        'Terima kasih!',
        '\n\n',
    ]
        .filter((line) => line !== null)
        .join('\n');

    const base64 = btoa(unescape(encodeURIComponent(lines)));
    return `rawbt:base64,${base64}`;
}
