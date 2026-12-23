<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['review_by' => 'date', 'publish_at' => 'datetime'];
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(KnowledgeChunk::class, 'source_id')->where('source_type', 'document');
    }

    public function replaces(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'replaces_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
