<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Appointment;
use Carbon\Carbon;

class ResetDailyAppointments extends Command
{
    protected $signature = 'appointments:reset-daily';
    protected $description = 'Auto-cancel unfinalized past-day appointments at midnight and notify users';

    public function handle()
    {
        $today = \Carbon\Carbon::today();

        // Find past-day appointments that are not finalized
        $appointments = \App\Models\Appointment::whereDate('appointment_date', '<', $today)
            ->whereIn('status', ['pending', 'approved', 'confirmed'])
            ->with(['shop', 'service'])
            ->get();

        $count = 0;
        $shopIdToCount = [];
        foreach ($appointments as $appointment) {
            $appointment->status = 'cancelled';
            $appointment->cancelled_at = now();
            $appointment->save();

            // In-app notification to user about auto-cancellation
            try {
                \App\Models\Notification::create([
                    'user_id' => $appointment->user_id,
                    'shop_id' => $appointment->shop_id,
                    'type' => 'status',
                    'title' => 'Appointment Auto-Cancelled',
                    'message' => 'Your appointment #'.$appointment->id.' was auto-cancelled because it wasn\'t confirmed before the day reset.',
                    'data' => [
                        'appointment_id' => $appointment->id,
                        'status' => 'cancelled',
                    ],
                ]);
            } catch (\Throwable $e) {}

            // SMS to user (best-effort)
            try {
                $sms = app(\App\Services\SmsService::class);
                $to = $sms->toE164($appointment->phone);
                if ($to) {
                    $sms->send($to, 'Hi '.$appointment->customer_name.'! Your appointment #'.$appointment->id.' was auto-cancelled because it was not confirmed before the day reset.');
                }
            } catch (\Throwable $e) {}

            // Email to user (best-effort)
            try {
                $emailService = app(\App\Services\EmailService::class);
                $emailService->sendAppointmentStatusChanged([
                    'email' => $appointment->email,
                    'customer_name' => $appointment->customer_name,
                    'status' => 'cancelled',
                    'date' => optional($appointment->appointment_date)->format('M d, Y'),
                    'time' => optional($appointment->appointment_time)->format('h:i A'),
                    'note' => 'Auto-cancelled due to day reset without confirmation.',
                    'appointment_id' => $appointment->id,
                ]);
            } catch (\Throwable $e) {}

            $count++;

            // Track per-shop counts for admin summary
            if ($appointment->shop_id) {
                $shopIdToCount[$appointment->shop_id] = ($shopIdToCount[$appointment->shop_id] ?? 0) + 1;
            }
        }

        // Send per-shop admin summary notification for auto-cancels
        if (!empty($shopIdToCount)) {
            foreach ($shopIdToCount as $shopId => $shopCount) {
                try {
                    $shop = \App\Models\Shop::find($shopId);
                    if ($shop && $shop->admin_id && $shopCount > 0) {
                        \App\Models\Notification::create([
                            'admin_id' => $shop->admin_id,
                            'shop_id' => $shop->id,
                            'type' => 'auto_cancel_summary',
                            'title' => 'Daily Auto-Cancel Summary',
                            'message' => $shopCount.' appointment(s) were auto-cancelled after day reset.',
                            'data' => [
                                'count' => $shopCount,
                                'date' => $today->format('Y-m-d'),
                            ],
                        ]);
                    }
                } catch (\Throwable $e) {}
            }
        }

        $this->info('Auto-cancelled '.$count.' past-day appointments.');
    }
} 