<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

use Illuminate\Queue\SerializesModels;

class PaymentStatusMail extends Mailable
{
    use Queueable, SerializesModels;

    public array $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function build(): self
    {
        $subject = match($this->data['status']) {
            'approved' => '🎉 Payment Confirmed - Your Appointment is Ready!',
            'rejected' => '⚠️ Payment Verification Needed - Action Required',
            default => 'Payment Status Update'
        };
        
        return $this->subject($subject)
            ->view('emails.payments.status')
            ->with($this->data);
    }
}


