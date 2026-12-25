<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;
    protected $primaryKey = 'user_handle';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = [
        'user_handle',
        'name', 'email', 'password',
        'status', 'role_id',
        'linkedin_url', 'github_url', 'portfolio_url',
        'last_active_at', 'previous_active_at',
        'current_streak','max_streak','solved_problems',
        'social_score', 'technical_score', 'muted_notifications',
    ];
    protected $hidden = [
        'password', 'remember_token',
        // Loaded by hasAuthority(): the page props carry the user, and have no use for it
        'role',
    ];
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_active_at' => 'datetime',
            'previous_active_at' => 'datetime',
            'muted_notifications' => 'array',
        ];
    }

    
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function hasAuthority(string $authorityName): bool
    {
        // Optional: Make sure role and authorities are loaded
        $this->loadMissing('role.authorities');
    
        // Check if user has a role and authorities
        if (!$this->role || !$this->role->authorities) {
            return false;
        }
    
        return $this->role->authorities->contains('name', $authorityName);
    }
    


    /** @return list<string> what the staff pages may show this user */
    public function authorityNames(): array
    {
        return $this->role_id ? $this->loadMissing('role.authorities')->role->authorities->pluck('name')->all() : [];
    }

    /** Blogs the user saved to read later. */
    public function bookmarks(): BelongsToMany
    {
        return $this->belongsToMany(Blog::class, 'blog_bookmarks', 'user_id', 'blog_id')->withTimestamps();
    }

    public function following(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'follows', 'follower_id', 'followed_id')->withTimestamps();
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'follows', 'followed_id', 'follower_id')->withTimestamps();
    }

    /** People whose messages the user does not want. */
    public function blocked(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'blocks', 'blocker_id', 'blocked_id')->withTimestamps();
    }

    /** Whether one of the two blocked the other. */
    public function hasBlockWith(self $other): bool
    {
        return $this->blocked()->whereKey($other->user_handle)->exists() || $other->blocked()->whereKey($this->user_handle)->exists();
    }

    public function profile()
    {
        return $this->hasOne(UserProfile::class);
    }

}
