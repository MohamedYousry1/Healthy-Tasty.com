<?php

namespace App\Modules\Identity\Models;

use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Customer extends Authenticatable implements MustVerifyEmail
{
    use CanResetPassword, HasApiTokens, MustVerifyEmailTrait, Notifiable;

    protected $fillable = ['name', 'email', 'mobile', 'password', 'google_sub', 'email_verified_at'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'email_verified_at' => 'datetime'];
    }

    public function addresses()
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Modules\Identity\Notifications\CustomerResetPassword($token));
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new \App\Modules\Identity\Notifications\CustomerVerifyEmail);
    }
}
