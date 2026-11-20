<?php

namespace App\Providers;

use App\Models\KnowledgeArticle;
use App\Models\Promotion;
use App\Models\User;
use App\Policies\V1\AdministrationPolicy;
use App\Policies\V1\ClaimPolicy;
use App\Policies\V1\KnowledgePolicy;
use App\Policies\V1\PromotionPolicy;
use App\Policies\V1\UserPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // The web app reads plain arrays/objects, so API resources are not wrapped in {"data": ...}.
        // Resources use the standard data wrapper; React normalizes it at the API boundary.

        // Policies (claims are database rows, so their policy is bound to an ability name).
        Gate::define('administration.access', [AdministrationPolicy::class, 'access']);
        Gate::define('services.manage', [AdministrationPolicy::class, 'services']);
        Gate::policy(Promotion::class, PromotionPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(KnowledgeArticle::class, KnowledgePolicy::class);
        Gate::define('claims.decide', [ClaimPolicy::class, 'decide']);
    }
}
