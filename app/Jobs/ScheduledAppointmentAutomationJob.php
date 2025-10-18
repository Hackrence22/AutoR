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

class ScheduledAppointmentAutomationJob implements ShouldQueue, ShouldBeUnique
{
    use BusQueueable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 300;

    protected $action;

    public function __construct($action = 'all')
    {
        $this->action = $action;
    }

    public function handle(): void
    {
        Log::info("Starting scheduled appointment automation job: {$this->action}");

        switch ($this->action) {
            case 'cancel':
                $this->autoCancelAppointments();
                break;
            case 'hourly':
                $this->sendHourlyReminders();
                break;
            case 'five-minute':
                $this->sendFiveMinuteReminders();
                break;
            case 'all':
            default:
                $this->autoCancelAppointments();
                $this->sendHourlyReminders();
                $this->sendFiveMinuteReminders();
                break;
        }

        Log::info("Scheduled appointment automation job completed: {$this->action}");
    }

    private function autoCancelAppointments(): void
    {
        $today = Carbon::today();
        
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

            // In-app notification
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

            // SMS notification
            try {
                $sms = app(SmsService::class);
                $to = $sms->toE164($appointment->phone);
                if ($to) {
                    $sms->send($to, 'Hi '.$appointment->customer_name.'! Your appointment #'.$appointment->id.' was auto-cancelled because it was not confirmed before the day reset.');
                }
            } catch (\Throwable $e) {
                Log::warning("Failed to send SMS for appointment #{$appointment->id}: " . $e->getMessage());
            }

            // Email notification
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

            if ($appointment->shop_id) {
                $shopIdToCount[$appointment->shop_id] = ($shopIdToCount[$appointment->shop_id] ?? 0) + 1;
            }
        }

        // Admin notifications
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

        Log::info("Auto-cancelled {$count} appointments");
    }

    private function sendHourlyReminders(): void
    {
        $reminderTime = Carbon::now()->addHour();
        $appointments = Appointment::where('status', 'approved')
            ->whereDate('appointment_date', $reminderTime->format('Y-m-d'))
            ->whereTime('appointment_time', $reminderTime->format('H:i'))
            ->where('hourly_reminder_sent', false)
            ->with(['shop', 'service'])
            ->get();

        foreach ($appointments as $appointment) {
            try {
                // Send SMS
                $sms = app(SmsService::class);
                $to = $sms->toE164($appointment->phone);
                
                if ($to) {
                    $message = "Hi {$appointment->customer_name}! 📅 Friendly reminder: Your auto repair appointment is in 1 hour at {$appointment->appointment_time->format('h:i A')}. Please prepare to arrive on time. See you soon! 🚗";
                    $sms->send($to, $message);
                }

                // Create notification
                Notification::create([
                    'user_id' => $appointment->user_id,
                    'type' => 'appointment_reminder',
                    'title' => 'Appointment Reminder - 1 Hour',
                    'message' => "Your appointment is in 1 hour at {$appointment->appointment_time->format('h:i A')}",
                    'data' => [
                        'appointment_id' => $appointment->id,
                        'reminder_type' => '1_hour',
                        'appointment_time' => $appointment->appointment_time->format('H:i'),
                        'shop_name' => $appointment->shop->name ?? 'Auto Repair Shop'
                    ],
                ]);

                // Notify shop owner
                if ($appointment->shop && $appointment->shop->admin_id) {
                    Notification::create([
                        'admin_id' => $appointment->shop->admin_id,
                        'shop_id' => $appointment->shop->id,
                        'type' => 'appointment_reminder_admin',
                        'title' => 'Customer Appointment in 1 Hour',
                        'message' => "Customer {$appointment->customer_name} has an appointment in 1 hour at {$appointment->appointment_time->format('h:i A')}",
                        'data' => [
                            'appointment_id' => $appointment->id,
                            'customer_name' => $appointment->customer_name,
                            'customer_phone' => $appointment->phone,
                            'reminder_type' => '1_hour',
                            'appointment_time' => $appointment->appointment_time->format('H:i'),
                            'service_name' => $appointment->service->name ?? 'Unknown Service'
                        ],
                    ]);
                }

                $appointment->update(['hourly_reminder_sent' => true]);

            } catch (\Throwable $e) {
                Log::error("Failed to send 1-hour reminder for appointment #{$appointment->id}: " . $e->getMessage());
            }
        }

        Log::info("Sent {$appointments->count()} hourly reminders");
    }

    private function sendFiveMinuteReminders(): void
    {
        $reminderTime = Carbon::now()->addMinutes(5);
        $appointments = Appointment::where('status', 'approved')
            ->whereDate('appointment_date', $reminderTime->format('Y-m-d'))
            ->whereTime('appointment_time', $reminderTime->format('H:i'))
            ->where('reminder_sent', false)
            ->with(['shop', 'service'])
            ->get();

        foreach ($appointments as $appointment) {
            try {
                // Send SMS
                $sms = app(SmsService::class);
                $to = $sms->toE164($appointment->phone);
                
                if ($to) {
                    $message = "Hi {$appointment->customer_name}! ⏰ Reminder: Your appointment is in 5 minutes at {$appointment->appointment_time->format('h:i A')}. Please arrive on time. Thank you! 🚗";
                    $sms->send($to, $message);
                }

                // Create notification
                Notification::create([
                    'user_id' => $appointment->user_id,
                    'type' => 'appointment_reminder',
                    'title' => 'Appointment Reminder',
                    'message' => "Your appointment is in 5 minutes at {$appointment->appointment_time->format('h:i A')}",
                    'data' => [
                        'appointment_id' => $appointment->id,
                        'reminder_type' => '5_minutes',
                        'appointment_time' => $appointment->appointment_time->format('H:i'),
                        'shop_name' => $appointment->shop->name ?? 'Auto Repair Shop'
                    ],
                ]);

                // Notify shop owner
                if ($appointment->shop && $appointment->shop->admin_id) {
                    Notification::create([
                        'admin_id' => $appointment->shop->admin_id,
                        'shop_id' => $appointment->shop->id,
                        'type' => 'appointment_reminder_admin',
                        'title' => 'Customer Arriving Soon',
                        'message' => "Customer {$appointment->customer_name} has an appointment in 5 minutes at {$appointment->appointment_time->format('h:i A')}",
                        'data' => [
                            'appointment_id' => $appointment->id,
                            'customer_name' => $appointment->customer_name,
                            'customer_phone' => $appointment->phone,
                            'reminder_type' => '5_minutes',
                            'appointment_time' => $appointment->appointment_time->format('H:i'),
                            'service_name' => $appointment->service->name ?? 'Unknown Service'
                        ],
                    ]);
                }

                $appointment->update(['reminder_sent' => true]);

            } catch (\Throwable $e) {
                Log::error("Failed to send 5-minute reminder for appointment #{$appointment->id}: " . $e->getMessage());
            }
        }

        Log::info("Sent {$appointments->count()} five-minute reminders");
    }

    public function uniqueId(): string
    {
        return 'scheduled-appointment-automation-' . $this->action . '-' . Carbon::now()->format('Y-m-d-H-i');
    }
}
