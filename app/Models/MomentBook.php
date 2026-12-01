<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MomentBook extends Model
{
    protected $fillable = [
        'workspace_id', 'created_by', 'edition_number', 'slug', 'title', 'subtitle',
        'dedication', 'theme_key', 'cover_image_path', 'published_at',
    ];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function pages(): HasMany
    {
        return $this->hasMany(MomentBookPage::class)->orderBy('sort_order')->orderBy('id');
    }
}
