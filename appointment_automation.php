<?php

require_once __DIR__ . '/vendor/autoload.php';

$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Appointment;
use App\Models\Notification;
use App\Models\Shop;
use App\Services\SmsService;
use App\Services\EmailService;
use Carbon\Carbon;

// Auto-cancel appointments at midnight
function autoCancelAppointments()
{
    $today = Carbon::today();
    
    // Find past-day appointments that are not finalized
    $appointments = Appointment::whereDate('appointment_date', '<', $today)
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
            // Log error but continue
        }

        // SMS to user (best-effort)
        try {
            $sms = app(SmsService::class);
            $to = $sms->toE164($appointment->phone);
            if ($to) {
                $sms->send($to, 'Hi '.$appointment->customer_name.'! Your appointment #'.$appointment->id.' was auto-cancelled because it was not confirmed before the day reset.');
            }
        } catch (\Throwable $e) {
            // Log error but continue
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
            // Log error but continue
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
                // Log error but continue
            }
        }
    }

    return $count;
}

// Send 1-hour reminders
function sendHourlyReminders()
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
            // Send SMS reminder
            $sms = app(SmsService::class);
            $to = $sms->toE164($appointment->phone);
            
            if ($to) {
                $message = "Hi {$appointment->customer_name}! 📅 Friendly reminder: Your auto repair appointment is in 1 hour at {$appointment->appointment_time->format('h:i A')}. Please prepare to arrive on time. See you soon! 🚗";
                $sms->send($to, $message);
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

            // Mark hourly reminder as sent
            $appointment->update(['hourly_reminder_sent' => true]);

        } catch (\Throwable $e) {
            // Log error but continue
        }
    }

    return $appointments->count();
}

// Send 5-minute reminders
function sendFiveMinuteReminders()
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
            // Send SMS reminder
            $sms = app(SmsService::class);
            $to = $sms->toE164($appointment->phone);
            
            if ($to) {
                $message = "Hi {$appointment->customer_name}! ⏰ Reminder: Your appointment is in 5 minutes at {$appointment->appointment_time->format('h:i A')}. Please arrive on time. Thank you! 🚗";
                $sms->send($to, $message);
            }

            // Create in-app notification for customer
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

            // Mark reminder as sent
            $appointment->update(['reminder_sent' => true]);

        } catch (\Throwable $e) {
            // Log error but continue
        }
    }

    return $appointments->count();
}

// Main execution
$action = $argv[1] ?? 'all';

switch ($action) {
    case 'cancel':
        $cancelled = autoCancelAppointments();
        echo "Auto-cancelled {$cancelled} appointments.\n";
        break;
        
    case 'hourly':
        $sent = sendHourlyReminders();
        echo "Sent {$sent} hourly reminders.\n";
        break;
        
    case 'five-minute':
        $sent = sendFiveMinuteReminders();
        echo "Sent {$sent} five-minute reminders.\n";
        break;
        
    case 'all':
    default:
        $cancelled = autoCancelAppointments();
        $hourlySent = sendHourlyReminders();
        $fiveMinuteSent = sendFiveMinuteReminders();
        
        echo "=== APPOINTMENT AUTOMATION COMPLETED ===\n";
        echo "Auto-cancelled: {$cancelled} appointments\n";
        echo "Hourly reminders sent: {$hourlySent}\n";
        echo "Five-minute reminders sent: {$fiveMinuteSent}\n";
        break;
}

echo "Script completed at " . Carbon::now()->format('Y-m-d H:i:s') . "\n";
