<?php

namespace App\Services;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use App\Mail\AppointmentBookedMail;
use App\Mail\AppointmentStatusChangedMail;
use App\Mail\PaymentStatusMail;
use App\Mail\VerifyRegistrationMail;

class GoogleSmtpService
{
    /**
     * Send registration verification email
     */
    public function sendRegistrationVerification(string $email, string $name, string $verifyUrl): bool
    {
        try {
            Mail::to($email)->send(new VerifyRegistrationMail($name, $verifyUrl));
            
            Log::info('Registration verification email sent successfully via Google SMTP', [
                'email' => $email
            ]);
            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send registration verification email via Google SMTP', [
                'email' => $email,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Send appointment booked email
     */
    public function sendAppointmentBooked(array $data): bool
    {
        try {
            Mail::to($data['email'])->send(new AppointmentBookedMail($data));
            
            Log::info('Appointment booked email sent successfully via Google SMTP', [
                'email' => $data['email'],
                'appointment_id' => $data['appointment_id'] ?? null
            ]);
            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send appointment booked email via Google SMTP', [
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
            Mail::to($data['email'])->send(new AppointmentStatusChangedMail($data));
            
            Log::info('Appointment status changed email sent successfully via Google SMTP', [
                'email' => $data['email'],
                'appointment_id' => $data['appointment_id'] ?? null,
                'status' => $data['status'] ?? null
            ]);
            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send appointment status changed email via Google SMTP', [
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
            Mail::to($data['email'])->send(new PaymentStatusMail($data));
            
            Log::info('Payment status email sent successfully via Google SMTP', [
                'email' => $data['email'],
                'appointment_id' => $data['appointment_id'] ?? null,
                'status' => $data['status'] ?? null
            ]);
            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send payment status email via Google SMTP', [
                'email' => $data['email'],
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
            Mail::raw($content, function ($message) use ($email, $subject) {
                $message->to($email)->subject($subject);
            });
            
            Log::info('Raw email sent successfully via Google SMTP', [
                'email' => $email,
                'subject' => $subject
            ]);
            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send raw email via Google SMTP', [
                'email' => $email,
                'subject' => $subject,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Check if Google SMTP is properly configured
     */
    public function isConfigured(): bool
    {
        $mailer = config('mail.default');
        $host = config('mail.mailers.smtp.host');
        $username = config('mail.mailers.smtp.username');
        $password = config('mail.mailers.smtp.password');
        
        if ($mailer === 'smtp' && 
            !empty($host) && 
            !empty($username) && 
            !empty($password) &&
            str_contains($host, 'gmail.com')) {
            return true;
        }
        
        return false;
    }

    /**
     * Get Google SMTP configuration status
     */
    public function getConfigurationStatus(): array
    {
        return [
            'mailer' => config('mail.default'),
            'smtp_host' => config('mail.mailers.smtp.host'),
            'smtp_port' => config('mail.mailers.smtp.port'),
            'smtp_encryption' => config('mail.mailers.smtp.encryption'),
            'smtp_username' => config('mail.mailers.smtp.username'),
            'smtp_password_configured' => !empty(config('mail.mailers.smtp.password')),
            'from_address' => config('mail.from.address'),
            'from_name' => config('mail.from.name'),
            'is_gmail' => str_contains(config('mail.mailers.smtp.host', ''), 'gmail.com'),
        ];
    }
}
