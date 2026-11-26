<?php

namespace App\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class AdminNotification extends Model
{
    protected $fillable = ['type', 'subject_type', 'subject_id', 'alert_on', 'title', 'body', 'read_at'];

    protected function casts(): array
    {
        return [
            'alert_on' => 'date',
            'read_at' => 'datetime',
        ];
    }

    public function card(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'subject_type' => $this->subject_type,
            'subject_id' => (int) $this->subject_id,
            'alert_on' => $this->alert_on?->toDateString(),
            'title' => $this->title,
            'body' => $this->body,
            'read_at' => $this->read_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
