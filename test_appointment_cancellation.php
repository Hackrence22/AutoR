<?php

require_once __DIR__ . '/vendor/autoload.php';

$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Appointment;
use Carbon\Carbon;

echo "Testing appointment cancellation logic...\n";

$today = Carbon::today();
echo "Today's date: " . $today->format('Y-m-d') . "\n";

// Find past-day appointments that are not finalized
$appointments = Appointment::whereDate('appointment_date', '<', $today)
    ->whereIn('status', ['pending', 'approved', 'confirmed'])
    ->get();

echo "Found {$appointments->count()} appointments to cancel.\n";

if ($appointments->count() > 0) {
    echo "Appointments that would be cancelled:\n";
    foreach ($appointments as $appointment) {
        echo "- ID: {$appointment->id}, Date: {$appointment->appointment_date}, Status: {$appointment->status}, Customer: {$appointment->customer_name}\n";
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

echo "\nTest completed.\n";
