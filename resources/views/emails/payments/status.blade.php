@include('emails.partials.header')
<div style="font-family:Arial,sans-serif;color:#2c3e50;padding:20px;">
    @if($status === 'approved')
        <div style="text-align:center;margin-bottom:20px;">
            <div style="background:#d4edda;border:1px solid #c3e6cb;border-radius:50px;width:80px;height:80px;margin:0 auto 16px;display:flex;align-items:center;justify-content:center;">
                <span style="font-size:32px;color:#155724;">✓</span>
            </div>
            <h2 style="margin:0 0 8px 0;color:#155724;">Payment Confirmed! 🎉</h2>
            <p style="margin:0;color:#155724;font-size:16px;">Your payment has been successfully processed</p>
        </div>
        
        <p style="margin:0 0 16px 0;font-size:16px;">Hi <strong>{{ $user_name }}</strong>,</p>
        
        <p style="margin:0 0 20px 0;font-size:16px;line-height:1.5;">
            Great news! Your payment for <strong>Appointment #{{ $appointment_id }}</strong> has been confirmed and processed successfully. 
            Your appointment is now fully secured and ready to go! 🚗✨
        </p>
        
        <div style="background:#f8f9fa;border:1px solid #e9ecef;border-radius:12px;padding:20px;margin-bottom:20px;">
            <h3 style="margin:0 0 16px 0;color:#2c3e50;font-size:18px;">Payment Details</h3>
            <div style="display:flex;justify-content:space-between;margin-bottom:8px;">
                <span style="font-weight:bold;">Amount Paid:</span>
                <span style="color:#28a745;font-weight:bold;">₱{{ number_format($amount, 2) }}</span>
            </div>
            @if(!empty($payment_method))
            <div style="display:flex;justify-content:space-between;margin-bottom:8px;">
                <span style="font-weight:bold;">Payment Method:</span>
                <span>{{ ucfirst($payment_method) }}</span>
            </div>
            @endif
            @if(!empty($reference))
            <div style="display:flex;justify-content:space-between;margin-bottom:8px;">
                <span style="font-weight:bold;">Reference Number:</span>
                <span style="font-family:monospace;">{{ $reference }}</span>
            </div>
            @endif
            <div style="display:flex;justify-content:space-between;margin-bottom:8px;">
                <span style="font-weight:bold;">Confirmation Date:</span>
                <span>{{ now()->format('M d, Y \a\t h:i A') }}</span>
            </div>
        </div>
        
        <div style="background:#e7f3ff;border:1px solid #b3d9ff;border-radius:8px;padding:16px;margin-bottom:20px;">
            <h4 style="margin:0 0 8px 0;color:#0066cc;">What's Next?</h4>
            <p style="margin:0;font-size:14px;line-height:1.4;">
                Your appointment is confirmed and ready! You'll receive reminders before your scheduled time. 
                If you have any questions, feel free to contact us anytime.
            </p>
        </div>
        
        <p style="margin:0 0 8px 0;font-size:16px;">
            You can view your appointment details and payment history anytime from your account dashboard.
        </p>
        
        <p style="margin:0;font-size:16px;">
            Thank you for choosing our auto repair services! We look forward to serving you. 🚗💨
        </p>
        
    @elseif($status === 'rejected')
        <div style="text-align:center;margin-bottom:20px;">
            <div style="background:#f8d7da;border:1px solid #f5c6cb;border-radius:50px;width:80px;height:80px;margin:0 auto 16px;display:flex;align-items:center;justify-content:center;">
                <span style="font-size:32px;color:#721c24;">⚠</span>
            </div>
            <h2 style="margin:0 0 8px 0;color:#721c24;">Payment Verification Needed</h2>
            <p style="margin:0;color:#721c24;font-size:16px;">We need to verify your payment details</p>
        </div>
        
        <p style="margin:0 0 16px 0;font-size:16px;">Hi <strong>{{ $user_name }}</strong>,</p>
        
        <p style="margin:0 0 20px 0;font-size:16px;line-height:1.5;">
            We received your payment for <strong>Appointment #{{ $appointment_id }}</strong>, but we need to verify some details 
            before we can confirm your payment. Don't worry - this is just a quick verification process! 🔍
        </p>
        
        <div style="background:#f8f9fa;border:1px solid #e9ecef;border-radius:12px;padding:20px;margin-bottom:20px;">
            <h3 style="margin:0 0 16px 0;color:#2c3e50;font-size:18px;">Payment Details</h3>
            <div style="display:flex;justify-content:space-between;margin-bottom:8px;">
                <span style="font-weight:bold;">Amount:</span>
                <span>₱{{ number_format($amount, 2) }}</span>
            </div>
            @if(!empty($payment_method))
            <div style="display:flex;justify-content:space-between;margin-bottom:8px;">
                <span style="font-weight:bold;">Payment Method:</span>
                <span>{{ ucfirst($payment_method) }}</span>
            </div>
            @endif
            @if(!empty($reference))
            <div style="display:flex;justify-content:space-between;margin-bottom:8px;">
                <span style="font-weight:bold;">Reference Number:</span>
                <span style="font-family:monospace;">{{ $reference }}</span>
            </div>
            @endif
        </div>
        
        @if(!empty($note))
        <div style="background:#fff3cd;border:1px solid #ffeaa7;border-radius:8px;padding:16px;margin-bottom:20px;">
            <h4 style="margin:0 0 8px 0;color:#856404;">Additional Information</h4>
            <p style="margin:0;font-size:14px;line-height:1.4;color:#856404;">{{ $note }}</p>
        </div>
        @endif
        
        <div style="background:#e7f3ff;border:1px solid #b3d9ff;border-radius:8px;padding:16px;margin-bottom:20px;">
            <h4 style="margin:0 0 8px 0;color:#0066cc;">What Should You Do?</h4>
            <p style="margin:0;font-size:14px;line-height:1.4;">
                Please contact us as soon as possible to resolve this verification. You can call us directly or 
                reply to this email with any additional information that might help us verify your payment.
            </p>
        </div>
        
        <p style="margin:0 0 8px 0;font-size:16px;">
            We're here to help and want to get your appointment confirmed as quickly as possible!
        </p>
        
        <p style="margin:0;font-size:16px;">
            Thank you for your patience and for choosing our auto repair services. 🚗
        </p>
        
    @else
        <h2 style="margin:0 0 8px 0;">Payment {{ ucfirst($status) }}</h2>
        <p style="margin:0 0 16px 0;">Hi {{ $user_name }}, your payment for Appointment #{{ $appointment_id }} has been {{ $status }}.</p>
        <div style="background:#f8f9fa;border:1px solid #e9ecef;border-radius:8px;padding:12px 16px;margin-bottom:16px;">
            <div><strong>Amount:</strong> ₱{{ number_format($amount, 2) }}</div>
            @if(!empty($reference))<div><strong>Reference #:</strong> {{ $reference }}</div>@endif
            @if(!empty($note))<div><strong>Note:</strong> {{ $note }}</div>@endif
        </div>
        <p style="margin:0 0 8px 0;">You can view your payment history in your account anytime.</p>
    @endif
</div>
@include('emails.partials.footer')


