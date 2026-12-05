import React, { useState } from 'react';
import { Printer, MessageCircle, Smartphone, Bluetooth, X, CheckCircle2 } from 'lucide-react';
import { buildRawBtUrl, buildWaUrl, formatPieces, formatRp } from '../services/dataAdapter';

export default function ReceiptAndWaModal({ order, tenant, branch, isDemo, onClose }) {
    const [tab, setTab] = useState('receipt');
    if (!order) return null;

    const waText = [
        `Halo Kak *${order.customer?.name || 'Pelanggan'}* 👋`,
        `Terima kasih telah mencuci di *${tenant?.name || 'Laundry Kami'}* (${branch?.name || 'Outlet'}).`,
        '',
        `🧾 *No. Nota:* ${order.invoice_code}`,
        `👕 *Jumlah Potong:* ${order.total_pieces ? formatPieces(order) : 'Tidak dihitung saat diterima'}`,
        `🌸 *Parfum:* ${order.parfum_choice}`,
        order.due_at
            ? `⏰ *Estimasi Selesai:* ${new Date(order.due_at).toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })}`
            : null,
        `💰 *Total:* ${formatRp(order.total_amount)} (${order.payment_status === 'paid' ? 'LUNAS' : 'BELUM BAYAR'})`,
        order.precheck_condition_notes ? `📝 *Catatan Khusus:* ${order.precheck_condition_notes}` : null,
        '',
        order.payment_status !== 'paid' && (branch?.qris_url || branch?.bank_account_number)
            ? `💳 Bayar via QRIS/transfer & pantau cucian di sini:`
            : `📍 Pantau proses cucian real-time tanpa aplikasi di sini:`,
        `${order.tracking_url || window.location.origin}`,
    ]
        .filter((line) => line !== null)
        .join('\n');

    const waDeepLink = buildWaUrl(order.customer?.phone_wa, waText);
    const rawBtLink = buildRawBtUrl(order, tenant?.name, branch);

    return (
        <div className="fixed inset-0 z-[90] bg-slate-950/75 backdrop-blur-sm flex items-center justify-center p-0 sm:p-4 print:static print:bg-white print:p-0 print:backdrop-blur-none print:block">
            <div className="bg-white text-slate-900 w-full h-full sm:h-auto max-w-2xl rounded-none sm:rounded-2xl shadow-2xl border-0 sm:border border-slate-200 overflow-hidden flex flex-col sm:max-h-[90vh] print:h-auto print:max-h-none print:shadow-none print:border-none print:rounded-none print:w-auto">
                <div className="bg-slate-900 text-white px-5 py-3.5 flex items-center justify-between print:hidden">
                    <div className="flex items-center gap-2">
                        <Printer className="w-4 h-4 text-cyan-400" />
                        <span className="font-bold text-sm">Struk Thermal dan Notifikasi Pelanggan, {order.invoice_code}</span>
                    </div>
                    <button onClick={onClose} className="p-1 rounded-lg hover:bg-white/10">
                        <X className="w-4 h-4" />
                    </button>
                </div>

                <div className="flex border-b border-slate-200 bg-slate-50 px-5 pt-2 gap-2 print:hidden">
                    <button
                        onClick={() => setTab('receipt')}
                        className={`px-4 py-2 text-xs font-bold rounded-t-xl border-b-2 transition ${
                            tab === 'receipt' ? 'border-blue-600 text-blue-700 bg-white' : 'border-transparent text-slate-500'
                        }`}
                    >
                        🧾 Preview Struk Thermal (58mm/80mm)
                    </button>
                    <button
                        onClick={() => setTab('wa_sim')}
                        className={`px-4 py-2 text-xs font-bold rounded-t-xl border-b-2 transition ${
                            tab === 'wa_sim' ? 'border-emerald-600 text-emerald-700 bg-white' : 'border-transparent text-slate-500'
                        }`}
                    >
                        📱 Simulasi Layar WA HP Pelanggan
                    </button>
                </div>

                <div className="p-5 overflow-y-auto flex-1 bg-slate-100 print:p-0 print:bg-white print:overflow-visible">
                    {tab === 'receipt' ? (
                        <div className="grid md:grid-cols-2 gap-5 items-start print:block">
                            <div
                                id="thermal-print-area"
                                className="bg-white mx-auto w-72 p-4 rounded-xl shadow border border-slate-200 font-mono text-xs leading-snug text-slate-900 print:text-xs print:w-[72mm] print:mx-0 print:p-1 print:shadow-none print:border-none print:rounded-none print:text-black"
                            >
                                <div className="text-center border-b border-dashed border-slate-400 pb-2">
                                    <div className="font-extrabold text-sm uppercase">{tenant?.name || 'LAUNDRY UMKM'}</div>
                                    <div>{branch?.name}</div>
                                    <div className="text-xs text-slate-600 print:text-[10px]">{branch?.address}</div>
                                </div>
                                <div className="py-2 border-b border-dashed border-slate-400 space-y-0.5">
                                    <div>Nota   : {order.invoice_code}</div>
                                    <div>Plg    : {order.customer?.name}</div>
                                    <div>Potong : {order.total_pieces ? `${formatPieces(order)} (Wajib Cek)` : 'Tidak dihitung'}</div>
                                    <div>Parfum : {order.parfum_choice}</div>
                                    {order.due_at && (
                                        <div>
                                            Target : {new Date(order.due_at).toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })}
                                        </div>
                                    )}
                                    {order.rack_location && <div>Rak    : {order.rack_location}</div>}
                                </div>
                                <div className="py-2 border-b border-dashed border-slate-400 space-y-1.5">
                                    {(order.items || []).map((item, i) => (
                                        <div key={i}>
                                            <div className="font-bold">{item.package_name}</div>
                                            <div className="flex justify-between">
                                                <span>
                                                    {item.qty} {item.unit_type}
                                                    {item.length_m && item.width_m ? ` (${item.length_m}x${item.width_m}m)` : ''} x{' '}
                                                    {Number(item.unit_price).toLocaleString('id-ID')}
                                                </span>
                                                <span>{Number(item.subtotal).toLocaleString('id-ID')}</span>
                                            </div>
                                            {item.item_notes && (
                                                <div className="text-xs text-slate-600 print:text-[10px] pl-1">Ket: {item.item_notes}</div>
                                            )}
                                        </div>
                                    ))}
                                    {order.delivery_fee_amount > 0 && (
                                        <div className="flex justify-between">
                                            <span>Ongkir Kurir</span>
                                            <span>{Number(order.delivery_fee_amount).toLocaleString('id-ID')}</span>
                                        </div>
                                    )}
                                </div>
                                <div className="py-2 border-b border-dashed border-slate-400">
                                    <div className="flex justify-between font-extrabold text-xs">
                                        <span>TOTAL</span>
                                        <span>{formatRp(order.total_amount)}</span>
                                    </div>
                                    <div className="flex justify-between mt-0.5">
                                        <span>STATUS</span>
                                        <span className="font-bold">{order.payment_status === 'paid' ? 'LUNAS' : 'BELUM BAYAR'}</span>
                                    </div>
                                    {order.precheck_condition_notes && (
                                        <div className="mt-1 text-xs print:text-[10px]">Ket Awal: {order.precheck_condition_notes}</div>
                                    )}
                                </div>
                                <div className="pt-2 text-center text-xs print:text-[10px] space-y-1">
                                    <div className="font-bold">[ SCAN / KLIK LINK TRACKING ]</div>
                                    <div className="break-all text-[9px]">{order.tracking_url}</div>
                                    <div className="text-[9px] text-slate-600 pt-1">
                                        {branch?.receipt_footer_terms || 'Klaim maks 1x24 jam disertai nota. Ganti rugi maks 10x biaya cuci.'}
                                    </div>
                                </div>
                            </div>

                            <div className="space-y-3 print:hidden">
                                <button
                                    onClick={() => window.print()}
                                    className="w-full py-3 px-4 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs flex items-center justify-center gap-2 shadow"
                                >
                                    <Printer className="w-4 h-4" />
                                    Cetak Printer Kasir (USB / Windows 58-80mm)
                                </button>

                                <a
                                    href={rawBtLink}
                                    className="w-full py-3 px-4 rounded-xl bg-slate-800 hover:bg-slate-700 text-white font-bold text-xs flex items-center justify-center gap-2"
                                >
                                    <Bluetooth className="w-4 h-4 text-cyan-400" />
                                    Cetak Bluetooth HP Android (1-Klik RawBT)
                                </a>

                                {!isDemo && order.tracking_url && (
                                    <a
                                        href={order.tracking_url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="w-full py-2.5 px-4 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-slate-800 font-bold text-xs flex items-center justify-center gap-2"
                                    >
                                        🌐 Buka Halaman Nota Digital Publik
                                    </a>
                                )}

                                <button
                                    onClick={() => setTab('wa_sim')}
                                    className="w-full py-3 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs flex items-center justify-center gap-2"
                                >
                                    <MessageCircle className="w-4 h-4" />
                                    Kirim / Lihat Preview WhatsApp Pelanggan
                                </button>

                                <div className="p-3 rounded-xl bg-blue-50 border border-blue-200 text-xs text-blue-900 leading-relaxed">
                                    <strong>Tips Anti-Boncos WA:</strong> Kirim via tombol 1-klik WhatsApp gratis Rp 0 selamanya & bebas blokir Meta! Atau gunakan Token WA Resmi jika ingin pengiriman otomatis di latar belakang.
                                </div>
                            </div>
                        </div>
                    ) : (
                        <div className="max-w-sm mx-auto bg-emerald-950 text-white rounded-3xl p-4 shadow-xl border-4 border-slate-800 space-y-3">
                            <div className="flex items-center justify-between border-b border-white/15 pb-2">
                                <div className="flex items-center gap-2">
                                    <Smartphone className="w-4 h-4 text-emerald-400" />
                                    <div>
                                        <div className="text-xs font-bold">{tenant?.name || 'Laundry Resmi'}</div>
                                        <div className="text-xs text-emerald-300">Simulasi Layar HP {order.customer?.name}</div>
                                    </div>
                                </div>
                                <CheckCircle2 className="w-4 h-4 text-emerald-400" />
                            </div>
                            <div className="bg-emerald-900/90 rounded-2xl p-3.5 text-xs whitespace-pre-line leading-relaxed border border-emerald-700/50">
                                {waText}
                            </div>
                            {!isDemo ? (
                                <a
                                    href={waDeepLink}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="block text-center py-2.5 rounded-xl bg-emerald-400 text-slate-950 font-extrabold text-xs hover:bg-emerald-300"
                                >
                                    Buka WhatsApp Asli dan Kirim Sekarang
                                </a>
                            ) : (
                                <div className="p-2.5 rounded-xl bg-amber-400/20 border border-amber-300/40 text-amber-200 text-xs text-center">
                                    Mode Demo Aman: Pengiriman WA disimulasikan di layar tanpa menembak nomor HP asli.
                                </div>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
