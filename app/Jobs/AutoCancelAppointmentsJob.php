<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Bus\Queueable as BusQueueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use App\Models\Appointment;
use App\Models\Notification;
use App\Models\Shop;
use App\Services\SmsService;
use App\Services\EmailService;
use Carbon\Carbon;

class AutoCancelAppointmentsJob implements ShouldQueue, ShouldBeUnique
{
    use BusQueueable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 300;

    /**
     * Create a new job instance.
     */
    public function __construct()
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        Log::info('Starting automatic appointment cancellation job');

        $today = Carbon::today();

        // Find past-day appointments that are not finalized
        $appointments = Appointment::whereDate('appointment_date', '<', $today)
            ->whereIn('status', ['pending', 'approved', 'confirmed'])
            ->with(['shop', 'service'])
            ->get();

        Log::info("Found {$appointments->count()} appointments to cancel");

        $count = 0;
        $shopIdToCount = [];

        foreach ($appointments as $appointment) {
            $appointment->status = 'cancelled';
            $appointment->cancelled_at = now();
            $appointment->save();

            Log::info("Cancelled appointment #{$appointment->id} for {$appointment->customer_name}");

            // In-app notification to user about auto-cancellation
            try {
                Notification::create([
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
            } catch (\Throwable $e) {
                Log::warning("Failed to create notification for appointment #{$appointment->id}: " . $e->getMessage());
            }

            // SMS to user (best-effort)
            try {
                $sms = app(SmsService::class);
                $to = $sms->toE164($appointment->phone);
                if ($to) {
                    $sms->send($to, 'Hi '.$appointment->customer_name.'! Your appointment #'.$appointment->id.' was auto-cancelled because it was not confirmed before the day reset.');
                }
            } catch (\Throwable $e) {
                Log::warning("Failed to send SMS for appointment #{$appointment->id}: " . $e->getMessage());
            }

            // Email to user (best-effort)
            try {
                $emailService = app(EmailService::class);
                $emailService->sendAppointmentStatusChanged([
                    'email' => $appointment->email,
                    'customer_name' => $appointment->customer_name,
                    'status' => 'cancelled',
                    'date' => optional($appointment->appointment_date)->format('M d, Y'),
                    'time' => optional($appointment->appointment_time)->format('h:i A'),
                    'note' => 'Auto-cancelled due to day reset without confirmation.',
                    'appointment_id' => $appointment->id,
                ]);
            } catch (\Throwable $e) {
                Log::warning("Failed to send email for appointment #{$appointment->id}: " . $e->getMessage());
            }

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
                    $shop = Shop::find($shopId);
                    if ($shop && $shop->admin_id && $shopCount > 0) {
                        Notification::create([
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
                } catch (\Throwable $e) {
                    Log::warning("Failed to create admin notification for shop #{$shopId}: " . $e->getMessage());
                }
            }
        }

        Log::info("Auto-cancelled {$count} past-day appointments");
    }

    /**
     * Get the unique ID for the job.
     */
    public function uniqueId(): string
    {
        return 'auto-cancel-appointments-' . Carbon::today()->format('Y-m-d');
    }
}
