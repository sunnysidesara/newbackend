<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',        // 'innovator' | 'investor'
        'bio',
        'status',      // 'looking_for_investor' | 'looking_to_collaborate' | 'open_to_connect'
        'avatar_url',
        'is_admin',    // ← ADD THIS LINE
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password'          => 'hashed',
        'is_admin'          => 'boolean',  // ← ADD THIS LINE
    ];

    // One user has many posts
    public function posts()
    {
        return $this->hasMany(Post::class);
    }

    // One user has many comments
    public function comments()
    {
        return $this->hasMany(Comment::class);
    }
}