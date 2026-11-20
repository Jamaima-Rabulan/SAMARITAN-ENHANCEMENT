<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PlanPhotoService
{
    public function replace(Plan $plan, UploadedFile $photo, User $actor): array
    {
        $path = $photo->store('plan-photos', 'local');
        abort_unless($path, 500, 'Could not save the photo. Please try again.');
        $previous = $plan->image_path;
        $url = '/api/v1/public/plans/'.$plan->id.'/photo?v='.bin2hex(random_bytes(5));
        try {
            DB::transaction(function () use ($plan, $path, $url, $actor) {
                $plan->update(['image_path' => $path, 'image_url' => $url]);
                Audit::log($actor, 'plan_photo_update', 'plans', $plan->id, null, ['image_path' => $path]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
        if ($previous && str_starts_with($previous, 'plan-photos/')) {
            Storage::disk('local')->delete($previous);
        }

        return ['image_url' => $url];
    }

    public function path(Plan $plan): string
    {
        abort_unless($plan->status === 'active' && $plan->image_path && str_starts_with($plan->image_path, 'plan-photos/'), 404);
        abort_unless(Storage::disk('local')->exists($plan->image_path), 404);

        return Storage::disk('local')->path($plan->image_path);
    }
}
