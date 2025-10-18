<?php

namespace App\Services;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use App\Mail\AppointmentBookedMail;
use App\Mail\AppointmentStatusChangedMail;
use App\Mail\PaymentStatusMail;
use App\Mail\VerifyRegistrationMail;
use App\Services\GoogleSmtpService;

class EmailService
{
    /**
     * Send appointment booked email
     */
    public function sendAppointmentBooked(array $data): bool
    {
        try {
            $googleSmtpService = new GoogleSmtpService();
            return $googleSmtpService->sendAppointmentBooked($data);
        } catch (\Throwable $e) {
            Log::error('Failed to send appointment booked email', [
                'email' => $data['email'],
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Send appointment status changed email
     */
    public function sendAppointmentStatusChanged(array $data): bool
    {
        try {
            $googleSmtpService = new GoogleSmtpService();
            return $googleSmtpService->sendAppointmentStatusChanged($data);
        } catch (\Throwable $e) {
            Log::error('Failed to send appointment status changed email', [
                'email' => $data['email'],
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Send payment status email
     */
    public function sendPaymentStatus(array $data): bool
    {
        try {
            $googleSmtpService = new GoogleSmtpService();
            return $googleSmtpService->sendPaymentStatus($data);
        } catch (\Throwable $e) {
            Log::error('Failed to send payment status email', [
                'email' => $data['email'],
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Send registration verification email
     */
    public function sendRegistrationVerification(string $email, string $name, string $verifyUrl): bool
    {
        try {
            $googleSmtpService = new GoogleSmtpService();
            return $googleSmtpService->sendRegistrationVerification($email, $name, $verifyUrl);
        } catch (\Throwable $e) {
            Log::error('Failed to send registration verification email', [
                'email' => $email,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }


    /**
     * Send custom email with raw content
     */
    public function sendRawEmail(string $email, string $subject, string $content): bool
    {
        try {
            $googleSmtpService = new GoogleSmtpService();
            return $googleSmtpService->sendRawEmail($email, $subject, $content);
        } catch (\Throwable $e) {
            Log::error('Failed to send raw email', [
                'email' => $email,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Check if email service is properly configured
     */
    public function isConfigured(): bool
    {
        $googleSmtpService = new GoogleSmtpService();
        return $googleSmtpService->isConfigured();
    }

    /**
     * Get email configuration status
     */
    public function getConfigurationStatus(): array
    {
        $googleSmtpService = new GoogleSmtpService();
        return $googleSmtpService->getConfigurationStatus();
    }
}
