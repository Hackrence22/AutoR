# Google SMTP Configuration Guide

## Environment Variables (.env)

Add these variables to your `.env` file:

```env
# Google SMTP Configuration
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=your-email@gmail.com
MAIL_PASSWORD=your-app-password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=your-email@gmail.com
MAIL_FROM_NAME="Auto Repair Shop"

# Remove Resend configuration (no longer needed)
# RESEND_KEY=
```

## Google SMTP Setup Steps

1. **Enable 2-Factor Authentication** on your Google account
2. **Generate App Password**:
   - Go to Google Account settings
   - Security → 2-Step Verification → App passwords
   - Generate a new app password for "Mail"
   - Use this password (not your regular Gmail password)

3. **Update .env file** with your Gmail credentials:
   - `MAIL_USERNAME`: Your Gmail address
   - `MAIL_PASSWORD`: The app password (16 characters)
   - `MAIL_FROM_ADDRESS`: Same as MAIL_USERNAME

## Testing Email

Run this command to test email configuration:
```bash
php artisan tinker
```

Then test:
```php
Mail::raw('Test email from Google SMTP', function ($message) {
    $message->to('test@example.com')->subject('Test Email');
});
```

## Features

- ✅ All emails now use Google SMTP
- ✅ No more Resend API dependencies
- ✅ Works with any Gmail account
- ✅ Supports all existing email types:
  - Registration verification
  - Appointment booked
  - Appointment status changes
  - Payment status updates
  - Custom emails

## Migration Complete

- Updated `config/mail.php` to use SMTP by default
- Created `GoogleSmtpService` for clean email handling
- Updated `EmailService` to use Google SMTP
- Removed Resend API dependencies
- All existing email functionality preserved
