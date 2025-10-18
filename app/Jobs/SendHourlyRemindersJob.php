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
use App\Services\SmsService;
use App\Models\Notification;
use Carbon\Carbon;

class SendHourlyRemindersJob implements ShouldQueue, ShouldBeUnique
{
    use BusQueueable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 300;

    public function handle(): void
    {
        Log::info('Starting 1-hour appointment reminder job');

        // Get appointments that are 1 hour away
        $reminderTime = Carbon::now()->addHour();
        $appointments = Appointment::where('status', 'approved')
            ->whereDate('appointment_date', $reminderTime->format('Y-m-d'))
            ->whereTime('appointment_time', $reminderTime->format('H:i'))
            ->where('hourly_reminder_sent', false)
            ->with(['shop', 'service'])
            ->get();

        Log::info("Found {$appointments->count()} appointments needing 1-hour reminders");

        foreach ($appointments as $appointment) {
            $this->sendHourlyReminder($appointment);
        }

        Log::info('1-hour appointment reminder job completed');
    }

    private function sendHourlyReminder(Appointment $appointment): void
    {
        try {
            // Send SMS reminder
            $sms = app(SmsService::class);
            $to = $sms->toE164($appointment->phone);
            
            if ($to) {
                $message = "Hi {$appointment->customer_name}! 📅 Friendly reminder: Your auto repair appointment is in 1 hour at {$appointment->appointment_time->format('h:i A')}. Please prepare to arrive on time. See you soon! 🚗";
                $sms->send($to, $message);
                Log::info("1-hour SMS reminder sent to {$appointment->customer_name} ({$appointment->phone})");
            }

            // Create in-app notification for customer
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

            // Notify shop owner about upcoming appointment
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

            // Mark hourly reminder as sent
            $appointment->update(['hourly_reminder_sent' => true]);

        } catch (\Throwable $e) {
            Log::error("Failed to send 1-hour reminder for appointment #{$appointment->id}: " . $e->getMessage());
        }
    }

    public function uniqueId(): string
    {
        return 'send-hourly-reminders-' . Carbon::now()->format('Y-m-d-H-i');
    }
}
