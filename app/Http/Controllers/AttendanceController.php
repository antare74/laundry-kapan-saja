<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\StaffSchedule;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AttendanceController extends Controller
{
    public function clockAttendance(Request $request)
    {
        $user = $request->user();
        // Jarak, telat & lembur dihitung server: karyawan hanya mengirim koordinat asli perangkat.
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $request->user()->tenant_id)],
            'selfie_note' => ['nullable', 'string', 'max:120'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $branch = Branch::findOrFail($validated['branch_id']);
        $maxRadius = (int) ($branch->gps_radius_meters ?: 300);
        $hasDeviceGps = isset($validated['latitude'], $validated['longitude']);
        $hasBranchGps = $branch->latitude !== null && $branch->longitude !== null;
        $distance = $hasDeviceGps && $hasBranchGps
            ? self::distanceInMeters((float) $validated['latitude'], (float) $validated['longitude'], (float) $branch->latitude, (float) $branch->longitude)
            : 0;

        if ($user->role !== 'courier') {
            abort_unless($hasBranchGps, 422, "Titik GPS cabang {$branch->name} belum diatur. Minta Owner mengatur lewat menu Cabang & Harga, tombol Set GPS.");
            abort_unless($hasDeviceGps, 422, 'Lokasi perangkat tidak terbaca. Izinkan akses lokasi di browser, lalu coba lagi.');

            if ($distance > $maxRadius) {
                return response()->json([
                    'message' => "Absensi ditolak! Jarak Anda ({$distance}m) berada di luar batas toleransi radius {$maxRadius}m dari titik cabang {$branch->name}.",
                ], 422);
            }
        }

        $today = now()->toDateString();
        $attendance = Attendance::where('user_id', $user->id)->where('work_date', $today)->first();

        if (! $attendance) {
            $shiftStart = now()->setTimeFromTimeString($user->shift_start ?: '08:00');
            $lateMins = max(0, (int) floor($shiftStart->diffInMinutes(now(), false)));
            Attendance::create([
                'tenant_id' => $user->tenant_id,
                'branch_id' => $branch->id,
                'user_id' => $user->id,
                'work_date' => $today,
                'clock_in_at' => now(),
                'worked_hours' => 0,
                'late_minutes' => $lateMins,
                'overtime_hours' => 0,
                'gps_distance_meters' => $distance,
                'selfie_note' => ($validated['selfie_note'] ?? null) ?: "Terverifikasi GPS ({$distance}m / maks {$maxRadius}m)",
                'status' => $lateMins > 0 ? 'late' : 'present',
            ]);

            return response()->json(['message' => "Absen MASUK tercatat (Jarak {$distance}m dari titik toko, batas {$maxRadius}m)."]);
        }

        abort_if($attendance->clock_out_at !== null, 422, 'Absen pulang hari ini sudah tercatat. Hubungi Owner bila perlu koreksi.');

        $worked = $attendance->clock_in_at ? round(max(0, $attendance->clock_in_at->diffInMinutes(now()) / 60), 2) : 0.0;
        $overtime = max(0, round($worked - 8, 1));

        $attendance->update([
            'clock_out_at' => now(),
            'worked_hours' => $worked,
            'overtime_hours' => $overtime,
        ]);

        return response()->json(['message' => "Absen PULANG tercatat (Total kerja: {$worked} jam, Lembur: {$overtime} jam)."]);
    }

    /**
     * Jarak dua titik GPS (rumus haversine), dibulatkan ke meter.
     */
    private static function distanceInMeters(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $earthRadius = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return (int) round($earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }

    public function storeSchedule(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $request->user()->tenant_id)],
            'user_id' => ['required', 'integer'],
            'schedule_date' => ['required', 'date'],
            'type' => ['required', 'in:work,day_off,leave,sick,permit'],
            'shift_label' => ['required', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:200'],
        ]);

        $targetUserId = $user->isOwner() ? (int) $validated['user_id'] : $user->id;
        $staff = User::where('tenant_id', $user->tenant_id)->findOrFail($targetUserId);
        $approvalStatus = $user->isOwner() ? 'approved' : 'pending';

        $schedule = StaffSchedule::updateOrCreate(
            [
                'user_id' => $staff->id,
                'schedule_date' => $validated['schedule_date'],
            ],
            [
                'tenant_id' => $user->tenant_id,
                'branch_id' => $validated['branch_id'],
                'type' => $validated['type'],
                'shift_label' => $validated['shift_label'],
                'notes' => $validated['notes'] ?? null,
                'approval_status' => $approvalStatus,
                'requested_by_user_id' => $user->id,
            ]
        );

        return response()->json([
            'message' => $user->isOwner()
                ? 'Jadwal kalender / cuti karyawan berhasil disimpan!'
                : 'Pengajuan izin/cuti terkirim & menunggu persetujuan Owner.',
            'schedule' => $schedule->load('user'),
        ], 201);
    }

    public function approveSchedule(Request $request, StaffSchedule $schedule)
    {
        abort_unless($request->user()->isOwner(), 403, 'Hanya Owner yang dapat menyetujui jadwal/cuti.');

        $validated = $request->validate([
            'approval_status' => ['required', 'in:approved,rejected'],
            'notes' => ['nullable', 'string', 'max:200'],
        ]);

        $schedule->update([
            'approval_status' => $validated['approval_status'],
            'notes' => $validated['notes'] ?? $schedule->notes,
        ]);

        return response()->json([
            'message' => $validated['approval_status'] === 'approved'
                ? 'Pengajuan izin / cuti disetujui!'
                : 'Pengajuan izin / cuti ditolak.',
            'schedule' => $schedule->fresh('user'),
        ]);
    }

    public function deleteSchedule(Request $request, StaffSchedule $schedule)
    {
        $user = $request->user();
        abort_unless((int) $schedule->tenant_id === (int) $user->tenant_id, 403);

        $canDeleteOwnPending = (int) $schedule->user_id === (int) $user->id && $schedule->approval_status === 'pending';
        abort_unless($user->isOwner() || $canDeleteOwnPending, 403, 'Hanya Owner atau pengajuan Pending milik sendiri yang dapat dihapus.');

        $schedule->delete();

        return response()->json(['message' => 'Jadwal kalender / pengajuan berhasil dihapus!']);
    }

    public function upsertManualAttendance(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isOwner(), 403, 'Hanya Owner yang dapat mengoreksi absensi manual.');

        $validated = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $request->user()->tenant_id)],
            'user_id' => ['required', 'integer'],
            'work_date' => ['required', 'date'],
            'worked_hours' => ['required', 'numeric', 'min:0', 'max:24'],
            'overtime_hours' => ['nullable', 'numeric', 'min:0', 'max:12'],
            'late_minutes' => ['nullable', 'integer', 'min:0', 'max:480'],
            'status' => ['required', 'in:present,late,absent'],
            'selfie_note' => ['nullable', 'string', 'max:120'],
        ]);

        $staff = User::where('tenant_id', $user->tenant_id)->findOrFail($validated['user_id']);
        $workDate = substr((string) $validated['work_date'], 0, 10);

        $existing = Attendance::where('user_id', $staff->id)->where('work_date', $workDate)->first();

        $attendance = Attendance::updateOrCreate(
            [
                'user_id' => $staff->id,
                'work_date' => $workDate,
            ],
            [
                'tenant_id' => $user->tenant_id,
                'branch_id' => $validated['branch_id'],
                'clock_in_at' => $existing?->clock_in_at ?? ($validated['status'] === 'absent' ? null : now()->parse($workDate.' '.($staff->shift_start ?: '08:00'))),
                'clock_out_at' => $existing?->clock_out_at ?? ($validated['status'] === 'absent' ? null : now()->parse($workDate.' '.($staff->shift_end ?: '17:00'))),
                'worked_hours' => (float) $validated['worked_hours'],
                'late_minutes' => (int) ($validated['late_minutes'] ?? 0),
                'overtime_hours' => (float) ($validated['overtime_hours'] ?? 0),
                'gps_distance_meters' => $existing?->gps_distance_meters ?? 0,
                'selfie_note' => $validated['selfie_note'] ?: 'Koreksi manual Owner',
                'status' => $validated['status'],
            ]
        );

        return response()->json([
            'message' => "Absensi {$staff->name} tanggal {$workDate} berhasil disimpan!",
            'attendance' => $attendance->load('user'),
        ]);
    }
}
