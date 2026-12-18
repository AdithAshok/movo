<?php

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Model;

class LoginEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'event', 'identifier', 'ip_address', 'user_agent'];
}
