<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Jobs\ScheduledAppointmentAutomationJob;
use Carbon\Carbon;

class AppointmentAutomationController extends Controller
{
    /**
     * Trigger appointment automation via web request
     */
    public function trigger(Request $request): JsonResponse
    {
        $action = $request->input('action', 'all');
        $secret = $request->input('secret');
        
        // Simple security check - you can change this secret
        $expectedSecret = config('app.automation_secret', 'your-secret-key-here');
        
        if ($secret !== $expectedSecret) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 401);
        }

        // Dispatch the job
        ScheduledAppointmentAutomationJob::dispatch($action);

        return response()->json([
            'success' => true,
            'message' => "Appointment automation job dispatched for action: {$action}",
            'timestamp' => Carbon::now()->toISOString()
        ]);
    }

    /**
     * Get automation status
     */
    public function status(): JsonResponse
    {
        $today = Carbon::today();
        
        $pendingAppointments = \App\Models\Appointment::whereDate('appointment_date', '<', $today)
            ->whereIn('status', ['pending', 'approved', 'confirmed'])
            ->count();

        $upcomingAppointments = \App\Models\Appointment::where('status', 'approved')
            ->whereDate('appointment_date', '>=', $today)
            ->count();

        return response()->json([
            'success' => true,
            'data' => [
                'pending_cancellations' => $pendingAppointments,
                'upcoming_appointments' => $upcomingAppointments,
                'last_check' => Carbon::now()->toISOString(),
                'server_time' => Carbon::now()->format('Y-m-d H:i:s')
            ]
        ]);
    }
}
