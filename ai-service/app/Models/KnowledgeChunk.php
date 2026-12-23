<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A searchable passage from a document, FAQ or correction.
 * The embedding column is written with raw SQL (see VectorStore).
 */
class KnowledgeChunk extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['embedding'];
}
