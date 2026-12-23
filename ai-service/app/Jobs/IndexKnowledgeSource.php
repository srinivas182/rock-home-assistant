<?php

namespace App\Jobs;

use App\Assistant\Knowledge\KnowledgeIndexer;
use App\Models\Correction;
use App\Models\Document;
use App\Models\Faq;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Extracts, chunks and embeds one knowledge source in the background.
 */
class IndexKnowledgeSource implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public string $type, public int $id) {}

    public function handle(KnowledgeIndexer $indexer): void
    {
        match ($this->type) {
            'document' => ($d = Document::find($this->id)) ? $indexer->indexDocument($d) : null,
            'faq' => ($f = Faq::find($this->id)) ? $indexer->indexFaq($f) : null,
            'correction' => ($c = Correction::find($this->id)) ? $indexer->indexCorrection($c) : null,
            default => null,
        };
    }
}
