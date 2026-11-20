<?php

namespace App\Services;

use App\Models\Promotion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PromotionService
{
    public function save(User $actor, array $attributes, ?Promotion $promotion = null): Promotion
    {
        return DB::transaction(function () use ($actor, $attributes, $promotion) {
            $new = $promotion === null;
            $promotion ??= new Promotion;
            $before = $promotion->getAttributes();
            foreach (['starts_at', 'ends_at'] as $field) {
                if (! empty($attributes[$field])) {
                    $attributes[$field] = Carbon::parse($attributes[$field])->setTimezone(config('app.timezone'));
                }
            }
            $promotion->fill($attributes);
            abort_if($promotion->starts_at && $promotion->ends_at && $promotion->ends_at->lt($promotion->starts_at), 422, 'Promotion end must follow its start.');
            $promotion->save();
            Audit::log($actor, $new ? 'promotion_create' : 'promotion_update', 'promotions', $promotion->id, $before, $attributes);

            return $promotion->load('plan');
        });
    }
}
