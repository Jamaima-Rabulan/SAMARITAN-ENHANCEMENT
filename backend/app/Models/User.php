<?php

namespace App\Models;

use App\Http\Filters\V1\QueryFilter;
use App\Permissions\V1\Abilities;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use HasApiTokens;
    use HasFactory;

    protected $fillable = ['email', 'password_hash', 'first_name', 'last_name', 'full_name', 'role_id', 'branch_id', 'is_active', 'auth_version'];

    public function knowledgeArticles(): HasMany
    {
        return $this->hasMany(KnowledgeArticle::class, 'updated_by');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    public function scopeFilter(Builder $query, QueryFilter $filter): Builder
    {
        return $filter->apply($query);
    }

    protected $attributes = ['auth_version' => 1];

    protected $table = 'users';

    protected $hidden = ['password_hash'];

    protected $casts = ['is_active' => 'boolean', 'last_login_at' => 'datetime'];

    private ?string $roleCodeCache = null;

    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    /** The value stored inside the token to identify the user (the user id). */
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    /** Extra claims written into the token: the role and the abilities that role holds. */
    public function getJWTCustomClaims()
    {
        return ['role' => $this->roleCode(), 'abilities' => Abilities::for($this), 'auth_version' => (int) $this->auth_version];
    }

    /** Abilities carried by the current token (falls back to the role's abilities). */
    public function tokenAbilities(): array
    {
        if ($this->currentAccessToken() instanceof PersonalAccessToken) {
            return array_values(array_intersect($this->currentAccessToken()->abilities, Abilities::for($this)));
        }
        try {
            $claim = auth('api')->payload()->get('abilities');
        } catch (\Throwable) {
            $claim = null;
        }

        // Old tokens cannot gain newly granted abilities; revoked role abilities fail closed.
        return is_array($claim) ? array_values(array_intersect($claim, Abilities::for($this))) : [];
    }

    public function tokenCan(string $ability): bool
    {
        return in_array($ability, $this->tokenAbilities(), true);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function roleCode(): string
    {
        return $this->roleCodeCache ??= (string) $this->role()->value('code');
    }

    public function isStaffApprover(): bool
    {
        return in_array($this->roleCode(), ['admin', 'superadmin'], true);
    }

    public function member(): ?object
    {
        $selected = request()->header('X-Member-ID');
        if (is_string($selected) && ctype_digit($selected)) {
            $member = $this->memberships()->whereKey((int) $selected)->first();
            if ($member) {
                return $member;
            }
        }

        return $this->memberships()->orderByDesc('id')->first();
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'full_name' => $this->full_name,
            'first_name' => $this->first_name,
            'role' => $this->roleCode(),
            'branch_id' => $this->branch_id,
            'avatar_path' => $this->avatar_path,
        ];
    }
}
