<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'address',
        'profile_picture',
        'google_id',
        'avatar',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }

    public function getProfilePictureUrlAttribute()
    {
        if ($this->profile_picture) {
            // If already a full URL (e.g., Cloudinary secure URL), return as-is
            if (str_starts_with($this->profile_picture, 'http://') || str_starts_with($this->profile_picture, 'https://')) {
                return $this->profile_picture;
            }
            $path = strpos($this->profile_picture, 'profile-pictures/') === 0 ||
                    strpos($this->profile_picture, 'user-profiles/') === 0
                ? $this->profile_picture
                : ('profile-pictures/' . $this->profile_picture);
            return Storage::disk('public')->url($path);
        }
        
        // If user has Google avatar but no profile_picture, try to upload it to Cloudinary
        if ($this->avatar && str_contains($this->avatar, 'googleusercontent.com')) {
            $cloudinaryUrl = $this->uploadGoogleAvatarToCloudinary();
            if ($cloudinaryUrl) {
                return $cloudinaryUrl;
            }
        }
        
        return asset('images/default-profile.png');
    }

    /**
     * Upload Google avatar to Cloudinary and update profile_picture
     */
    private function uploadGoogleAvatarToCloudinary()
    {
        try {
            // Check if we're using Cloudinary
            $publicDisk = config('filesystems.disks.public.driver');
            if ($publicDisk !== 'cloudinary') {
                return null;
            }

            // Download the Google avatar
            $response = \Illuminate\Support\Facades\Http::timeout(10)
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; AutoRepairShop/1.0)'])
                ->get($this->avatar);

            if (!$response->ok()) {
                return null;
            }

            $imageData = $response->body();
            if (empty($imageData)) {
                return null;
            }

            // Determine file extension from content type
            $contentType = $response->header('Content-Type');
            $ext = 'jpg';
            if (is_string($contentType)) {
                if (str_contains($contentType, 'png')) { $ext = 'png'; }
                elseif (str_contains($contentType, 'jpeg') || str_contains($contentType, 'jpg')) { $ext = 'jpg'; }
                elseif (str_contains($contentType, 'gif')) { $ext = 'gif'; }
                elseif (str_contains($contentType, 'webp')) { $ext = 'webp'; }
            }

            // Upload to Cloudinary using temporary file
            $tmp = tempnam(sys_get_temp_dir(), 'avatar_');
            if ($tmp !== false) {
                file_put_contents($tmp, $imageData);
                try {
                    $result = \CloudinaryLabs\CloudinaryLaravel\Facades\Cloudinary::uploadFile($tmp, [
                        'folder' => 'profile-pictures',
                        'public_id' => 'user_' . $this->id . '_' . time()
                    ]);
                    @unlink($tmp);
                    
                    $secureUrl = $result->getSecurePath();
                    if ($secureUrl) {
                        // Update the user's profile_picture with the Cloudinary URL
                        $this->update(['profile_picture' => $secureUrl]);
                        return $secureUrl;
                    }
                } catch (\Throwable $e) {
                    @unlink($tmp);
                    \Log::warning('Failed to upload Google avatar to Cloudinary', [
                        'user_id' => $this->id,
                        'error' => $e->getMessage()
                    ]);
                }
            }
        } catch (\Exception $e) {
            \Log::warning('Failed to process Google avatar', [
                'user_id' => $this->id,
                'error' => $e->getMessage()
            ]);
        }

        return null;
    }
}
