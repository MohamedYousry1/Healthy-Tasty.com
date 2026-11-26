<?php

namespace App\Modules\Content\Models;

use App\Shared\Locale\BilingualData;
use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    protected $fillable = ['key', 'title_ar', 'title_en', 'body_ar', 'body_en'];

    public function card(): array
    {
        return [
            'key' => $this->key,
            'title' => BilingualData::pair($this->title_ar, $this->title_en),
            'body' => BilingualData::pair($this->body_ar, $this->body_en),
        ];
    }
}
