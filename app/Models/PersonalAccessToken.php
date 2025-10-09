<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PersonalAccessToken extends Model
{
    protected $fillable = [
        'tokenable_type',
        'tokenable_id',
        'name',
        'token',
        'abilities',
        'last_used_at',
        'expires_at',
    ];

    protected $casts = [
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
        'abilities' => 'array',
    ];

    protected $hidden = [
        'token',
    ];

    /**
     * Get the user that owns the token.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tokenable_id');
    }

    /**
     * Get the tokenable model that the access token belongs to.
     */
    public function tokenable()
    {
        return $this->morphTo();
    }

    /**
     * Create a new token for the given user.
     */
    public static function createToken(User $user, string $name = 'api-token', array $abilities = ['*']): array
    {
        $plainTextToken = Str::random(64);
        
        $personalAccessToken = static::create([
            'tokenable_type' => User::class,
            'tokenable_id' => $user->id,
            'name' => $name,
            'token' => hash('sha256', $plainTextToken),
            'abilities' => $abilities,
        ]);

        return [
            'accessToken' => $personalAccessToken,
            'plainTextToken' => $personalAccessToken->id . '|' . $plainTextToken,
        ];
    }

    /**
     * Find the token instance matching the given token.
     *
     * @return static|null
     */
    public static function findToken(string $token): ?self
    {
        // 如果 token 包含 | 分隔符，使用 ID 查詢（更快速）
        if (strpos($token, '|') !== false) {
            [$id, $plainTextToken] = explode('|', $token, 2);
            
            if ($instance = static::find($id)) {
                return hash_equals($instance->token, hash('sha256', $plainTextToken)) 
                    ? $instance 
                    : null;
            }
            
            return null;
        }

        // 否則直接用雜湊值查詢（向後相容）
        return static::where('token', hash('sha256', $token))->first();
    }

}

