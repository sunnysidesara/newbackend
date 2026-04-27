<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Partnership extends Model
{
    protected $fillable = [
        'requester_id',
        'requested_id',
        'status',
    ];

    protected $casts = [
        'status' => 'string',
    ];

    public function requester()
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function requested()
    {
        return $this->belongsTo(User::class, 'requested_id');
    }

    public function partner()
    {
        return $this->belongsTo(User::class, 'requester_id');
    }
}