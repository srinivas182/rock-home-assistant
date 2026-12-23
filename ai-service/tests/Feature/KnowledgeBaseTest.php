<?php

namespace Tests\Feature;

use App\Assistant\Knowledge\KnowledgeSearch;
use App\Models\Correction;
use App\Models\Document;
use App\Models\Faq;
use App\Models\KnowledgeChunk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class KnowledgeBaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_faq_is_indexed_and_follows_status_and_audience(): void
    {
        $faq = Faq::query()->create(['question' => 'When are monthly fees billed?', 'answer' => 'Monthly fees are billed on the 1st.', 'audience' => 'agents', 'status' => 'live']);
        $search = app(KnowledgeSearch::class);

        $this->assertNotEmpty($search->search('monthly fees billed', ['agents']));
        $this->assertEmpty($search->search('monthly fees billed', ['public']));

        $faq->update(['status' => 'draft']);
        $this->assertEmpty($search->search('monthly fees billed', ['agents']));

        $faq->delete();
        $this->assertSame(0, KnowledgeChunk::query()->count());
    }

    public function test_corrections_rank_above_other_passages(): void
    {
        Faq::query()->create(['question' => 'What is the cap amount?', 'answer' => 'The cap amount is $15,000.', 'audience' => 'agents', 'status' => 'live']);
        Correction::query()->create(['question' => 'What is the cap amount for 2027?', 'answer' => 'The 2027 cap amount is $12,000.', 'audience' => 'agents', 'status' => 'live']);

        $results = app(KnowledgeSearch::class)->search('cap amount 2027', ['agents']);

        $this->assertSame('correction', $results[0]['source']);
    }

    public function test_uploaded_text_document_is_chunked_and_scheduled_publish_retires_old_version(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('knowledge/plan-2026.txt', "Revenue share\n\nAgents earn revenue share on closings by agents they recruit, paid monthly.");
        Storage::disk('local')->put('knowledge/plan-2027.txt', "Revenue share 2027\n\nFrom 2027 revenue share is paid fortnightly.");

        $old = Document::query()->create(['title' => 'Plan 2026', 'audience' => 'public', 'status' => 'live', 'source_type' => 'text', 'file_path' => 'knowledge/plan-2026.txt']);
        $new = Document::query()->create(['title' => 'Plan 2027', 'audience' => 'public', 'status' => 'draft', 'source_type' => 'text',
            'file_path' => 'knowledge/plan-2027.txt', 'replaces_id' => $old->id, 'publish_at' => now()->subMinute()]);

        $this->assertGreaterThan(0, $old->fresh()->chunk_count);
        $this->assertEmpty(app(KnowledgeSearch::class)->search('fortnightly', ['public']));

        Artisan::call('assistant:publish-scheduled');

        $this->assertSame('live', $new->fresh()->status);
        $this->assertSame('retired', $old->fresh()->status);
        $this->assertNotEmpty(app(KnowledgeSearch::class)->search('fortnightly', ['public']));
        $this->assertEmpty(app(KnowledgeSearch::class)->search('closings by agents they recruit', ['public']));
    }
}
