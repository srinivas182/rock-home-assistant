<?php

namespace App\Models;

use App\Assistant\Masking\MaskMap;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One chat thread, internal or public.
 *
 * @property string $id
 * @property string $channel
 * @property string $actor_key
 * @property string $role
 */
class Conversation extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $hidden = ['mask_map'];

    protected function casts(): array
    {
        return [
            'mask_map' => 'encrypted:array',
            'had_no_answer' => 'boolean',
            'had_denial' => 'boolean',
            'cost_usd' => 'decimal:5',
            'last_message_at' => 'datetime',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    public function toolCalls(): HasMany
    {
        return $this->hasMany(ToolCall::class)->orderBy('id');
    }

    public function maskMap(): MaskMap
    {
        return MaskMap::fromArray($this->mask_map ?? []);
    }

    public function storeMaskMap(MaskMap $map): void
    {
        $this->mask_map = $map->toArray();
    }
}
