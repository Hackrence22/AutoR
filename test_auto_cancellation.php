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

echo "=== AUTO CANCELLATION TEST ===\n";
echo "Testing appointment cancellation logic...\n\n";

$today = Carbon::today();
echo "Today's date: " . $today->format('Y-m-d') . "\n";

// Find past-day appointments that are not finalized
$appointments = Appointment::whereDate('appointment_date', '<', $today)
    ->whereIn('status', ['pending', 'approved', 'confirmed'])
    ->with(['shop', 'service'])
    ->get();

echo "Found {$appointments->count()} appointments to cancel.\n\n";

if ($appointments->count() > 0) {
    echo "Appointments that would be cancelled:\n";
    foreach ($appointments as $appointment) {
        echo "- ID: {$appointment->id}, Date: {$appointment->appointment_date}, Status: {$appointment->status}, Customer: {$appointment->customer_name}\n";
    }
    
    echo "\nDo you want to proceed with cancellation? (y/n): ";
    $handle = fopen("php://stdin", "r");
    $line = fgets($handle);
    fclose($handle);
    
    if (trim($line) === 'y' || trim($line) === 'Y') {
        echo "\nProceeding with cancellation...\n";
        
        $count = 0;
        $shopIdToCount = [];
        
        foreach ($appointments as $appointment) {
            $appointment->status = 'cancelled';
            $appointment->cancelled_at = now();
            $appointment->save();
            
            echo "✓ Cancelled appointment #{$appointment->id} for {$appointment->customer_name}\n";
            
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
                echo "  ✓ Created notification\n";
            } catch (\Throwable $e) {
                echo "  ✗ Error creating notification: " . $e->getMessage() . "\n";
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
                        echo "✓ Created admin notification for shop #{$shopId}\n";
                    }
                } catch (\Throwable $e) {
                    echo "✗ Error creating admin notification for shop #{$shopId}: " . $e->getMessage() . "\n";
                }
            }
        }
        
        echo "\n=== CANCELLATION COMPLETED ===\n";
        echo "Auto-cancelled {$count} past-day appointments.\n";
    } else {
        echo "Cancellation cancelled by user.\n";
    }
} else {
    echo "No appointments need to be cancelled.\n";
}

// Check total appointments
$totalAppointments = Appointment::count();
echo "\nTotal appointments in database: {$totalAppointments}\n";

// Check appointments by status
$statusCounts = Appointment::selectRaw('status, count(*) as count')
    ->groupBy('status')
    ->get();

echo "\nAppointments by status:\n";
foreach ($statusCounts as $status) {
    echo "- {$status->status}: {$status->count}\n";
}

echo "\n=== TEST COMPLETED ===\n";
