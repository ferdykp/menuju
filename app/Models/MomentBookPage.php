<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MomentBookPage extends Model
{
    protected $fillable = ['moment_book_id', 'title', 'moment_date', 'story', 'layout', 'image_path', 'sort_order'];

    protected function casts(): array
    {
        return ['moment_date' => 'date'];
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(MomentBook::class, 'moment_book_id');
    }
}
