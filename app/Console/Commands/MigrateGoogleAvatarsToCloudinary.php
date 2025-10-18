<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use CloudinaryLabs\CloudinaryLaravel\Facades\Cloudinary;

class MigrateGoogleAvatarsToCloudinary extends Command
{
    protected $signature = 'users:migrate-google-avatars {--limit=50 : Max users to process in one run} {--force : Force re-upload even if profile_picture exists}';
    protected $description = 'Migrate Google avatar URLs to Cloudinary for users who still have Google URLs';

    public function handle()
    {
        $limit = (int) $this->option('limit');
        $force = $this->option('force');
        
        // Check if Cloudinary is configured
        $publicDisk = config('filesystems.disks.public.driver');
        if ($publicDisk !== 'cloudinary') {
            $this->error('Cloudinary is not configured as the public disk driver.');
            $this->info('Set PUBLIC_DISK_DRIVER=cloudinary in your .env file.');
            return 1;
        }

        $query = User::whereNotNull('avatar')
            ->where('avatar', 'like', '%googleusercontent.com%');

        if (!$force) {
            $query->where(function ($q) {
                $q->whereNull('profile_picture')->orWhere('profile_picture', '');
            });
        }

        $users = $query->limit($limit)->get();

        if ($users->isEmpty()) {
            $this->info('No users found with Google avatar URLs to migrate.');
            return 0;
        }

        $this->info("Found {$users->count()} users with Google avatar URLs to migrate.");

        $successCount = 0;
        $errorCount = 0;

        foreach ($users as $user) {
            $this->line("Processing user {$user->id}: {$user->email}");
            
            try {
                $cloudinaryUrl = $this->uploadGoogleAvatarToCloudinary($user);
                
                if ($cloudinaryUrl) {
                    $user->update(['profile_picture' => $cloudinaryUrl]);
                    $this->info("  ✓ Successfully uploaded to Cloudinary");
                    $successCount++;
                } else {
                    $this->warn("  ✗ Failed to upload avatar");
                    $errorCount++;
                }
            } catch (\Exception $e) {
                $this->error("  ✗ Error: " . $e->getMessage());
                $errorCount++;
            }
        }

        $this->info("\nMigration completed:");
        $this->info("Successfully migrated: {$successCount}");
        $this->info("Failed: {$errorCount}");
        
        if ($successCount > 0) {
            $this->info("Google avatars have been uploaded to Cloudinary and users' profile_picture fields have been updated.");
        }

        return 0;
    }

    private function uploadGoogleAvatarToCloudinary(User $user)
    {
        try {
            // Download the Google avatar
            $response = Http::timeout(10)
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; AutoRepairShop/1.0)'])
                ->get($user->avatar);

            if (!$response->ok()) {
                $this->warn("  ✗ Failed to download avatar (HTTP {$response->status()})");
                return null;
            }

            $imageData = $response->body();
            if (empty($imageData)) {
                $this->warn("  ✗ Empty response body");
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
            if ($tmp === false) {
                $this->warn("  ✗ Failed to create temporary file");
                return null;
            }

            file_put_contents($tmp, $imageData);
            
            try {
                $result = Cloudinary::uploadFile($tmp, [
                    'folder' => 'profile-pictures',
                    'public_id' => 'user_' . $user->id . '_' . time()
                ]);
                
                @unlink($tmp);
                
                $secureUrl = $result->getSecurePath();
                if ($secureUrl) {
                    return $secureUrl;
                } else {
                    $this->warn("  ✗ No secure URL returned from Cloudinary");
                    return null;
                }
            } catch (\Throwable $e) {
                @unlink($tmp);
                $this->warn("  ✗ Cloudinary upload failed: " . $e->getMessage());
                return null;
            }
        } catch (\Exception $e) {
            $this->warn("  ✗ Exception: " . $e->getMessage());
            return null;
        }
    }
}
