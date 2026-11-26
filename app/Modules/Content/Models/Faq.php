<?php

namespace App\Modules\Content\Models;

use App\Shared\Locale\BilingualData;
use Illuminate\Database\Eloquent\Model;

class Faq extends Model
{
    protected $fillable = ['question_ar', 'question_en', 'answer_ar', 'answer_en', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function card(bool $withActive = false): array
    {
        $card = [
            'id' => $this->id,
            'question' => BilingualData::pair($this->question_ar, $this->question_en),
            'answer' => BilingualData::pair($this->answer_ar, $this->answer_en),
            'sort_order' => (int) $this->sort_order,
        ];
        if ($withActive) {
            $card['is_active'] = (bool) $this->is_active;
        }

        return $card;
    }
}
