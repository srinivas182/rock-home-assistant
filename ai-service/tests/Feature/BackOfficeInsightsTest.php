<?php

namespace Tests\Feature;

use App\Assistant\Identity\Role;
use App\Assistant\Knowledge\KnowledgePreview;
use App\Assistant\Knowledge\KnowledgeSearch;
use App\Filament\Resources\AuditLog\Pages\ListToolCalls;
use App\Filament\Pages\TestAssistant;
use App\Filament\Widgets\KnowledgeGaps;
use App\Filament\Widgets\TopQuestions;
use App\Models\AdminActivity;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\Faq;
use App\Models\Setting;
use App\Models\ToolCall;
use App\Models\UsageDaily;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class BackOfficeInsightsTest extends TestCase
{
    use RefreshDatabase;

    private function signInAdmin(): void
    {
        $this->get('/admin/sso/callback?token='.$this->bridgeToken('admin', 1, 'sso', ['admin_level' => 'super', 'name' => 'Super Admin'], 60))
            ->assertRedirect('/admin');
    }

    private function conversation(array $attrs = []): Conversation
    {
        return Conversation::query()->create(array_merge([
            'id' => (string) Str::uuid(), 'channel' => 'internal', 'actor_key' => 'agent:214', 'role' => 'agent',
            'actor_name' => 'Jordan Lee', 'title' => 'What is my cap status?', 'message_count' => 2, 'cost_usd' => 0.012,
            'last_message_at' => now(),
        ], $attrs));
    }

    public function test_new_screens_load_with_data(): void
    {
        $this->signInAdmin();
        $c = $this->conversation();
        $this->conversation(['actor_key' => 'visitor:abc', 'role' => 'visitor', 'channel' => 'public', 'title' => 'How do I join?', 'had_no_answer' => true]);
        ToolCall::query()->create(['conversation_id' => $c->id, 'tool' => 'run_read_only_query', 'capability' => 'open_questions',
            'input' => ['question' => 'x'], 'sql' => 'SELECT 1', 'row_count' => 1, 'status' => 'ok', 'duration_ms' => 40]);
        UsageDaily::query()->upsert([['day' => today()->toDateString(), 'channel' => 'internal', 'requests' => 3, 'tokens_in' => 900, 'tokens_out' => 300, 'cost_usd' => 0.04]], ['day', 'channel']);
        AdminActivity::query()->create(['user_id' => auth()->id(), 'action' => 'settings.updated', 'changes' => ['limits.daily_spend_cap_usd' => 100]]);

        $this->get('/admin')->assertOk();
        Livewire::test(TopQuestions::class)->assertSee('Top questions this week')->assertSee('What is my cap status?');
        Livewire::test(KnowledgeGaps::class)->assertSee('How do I join?')->assertDontSee('What is my cap status?');
        $this->get('/admin/usage-and-cost')->assertOk()->assertSee('Spend today')->assertSee('Jordan Lee');
        $this->get('/admin/audit-log')->assertOk()->assertSee('run_read_only_query');
        $this->get('/admin/admin-activities')->assertOk()->assertSee('settings.updated');
        $this->get('/admin/test-assistant')->assertOk()->assertSee('Ask as');
    }

    public function test_audit_log_filters_work(): void
    {
        $this->signInAdmin();
        $c = $this->conversation();
        $sql = ToolCall::query()->create(['conversation_id' => $c->id, 'tool' => 'run_read_only_query', 'status' => 'ok']);
        $api = ToolCall::query()->create(['conversation_id' => $c->id, 'tool' => 'get_my_dashboard', 'status' => 'denied']);

        Livewire::test(ListToolCalls::class)
            ->filterTable('sql')->assertCanSeeTableRecords([$sql])->assertCanNotSeeTableRecords([$api])
            ->resetTableFilters()
            ->filterTable('status', 'denied')->assertCanSeeTableRecords([$api])->assertCanNotSeeTableRecords([$sql])
            ->resetTableFilters()
            ->filterTable('date', ['from' => today()->subDay()->toDateString(), 'until' => today()->toDateString()])
            ->assertCanSeeTableRecords([$sql, $api]);
    }

    public function test_staff_cannot_see_usage_or_audit_but_can_test_answers(): void
    {
        $this->get('/admin/sso/callback?token='.$this->bridgeToken('staff', 7, 'sso', ['staff_perms' => ['dashboard']], 60))->assertRedirect('/admin');

        $this->get('/admin/usage-and-cost')->assertForbidden();
        $this->get('/admin/audit-log')->assertForbidden();
        $this->get('/admin/admin-activities')->assertForbidden();
        $this->get('/admin/test-assistant')->assertOk();
        $this->assertFalse(TopQuestions::canView());
        $this->assertFalse(KnowledgeGaps::canView());
    }

    public function test_preview_respects_audience_and_draft_toggle(): void
    {
        Faq::query()->create(['question' => 'What is the onboarding fee?', 'answer' => 'The onboarding fee is waived.', 'audience' => 'public', 'status' => 'draft']);
        Faq::query()->create(['question' => 'What is the internal onboarding checklist?', 'answer' => 'Internal onboarding checklist lives in the drive.', 'audience' => 'internal', 'status' => 'live']);
        $preview = app(KnowledgePreview::class);

        $this->assertEmpty($preview->run('onboarding fee', Role::Visitor, false, false)['passages']);
        $withDrafts = $preview->run('onboarding fee', Role::Visitor, true, false)['passages'];
        $this->assertNotEmpty($withDrafts);
        $this->assertNotContains('internal', array_column($withDrafts, 'audience'));
        $this->assertStringNotContainsString('checklist', implode(' ', array_column($withDrafts, 'content')));

        $staff = $preview->run('onboarding checklist', Role::Staff, false, false)['passages'];
        $this->assertStringContainsString('checklist', implode(' ', array_column($staff, 'content')));
    }

    public function test_preview_answer_calls_claude_and_records_test_spend(): void
    {
        Faq::query()->create(['question' => 'What is the onboarding fee?', 'answer' => 'The onboarding fee is waived.', 'audience' => 'public', 'status' => 'live']);
        Http::fake(['*/v1/messages' => Http::response($this->claudeText('The onboarding fee is waived.'))]);

        $result = app(KnowledgePreview::class)->run('onboarding fee', Role::Visitor, false, true);

        $this->assertSame('The onboarding fee is waived.', $result['answer']);
        $this->assertNull($result['error']);
        $this->assertSame(1, (int) UsageDaily::query()->where('channel', 'test')->value('requests'));
        Http::assertSent(fn ($r) => str_contains($r['messages'][0]['content'], 'The onboarding fee is waived.'));
    }

    public function test_test_page_shows_answer_and_passages(): void
    {
        $this->signInAdmin();
        Faq::query()->create(['question' => 'What is the onboarding fee?', 'answer' => 'The onboarding fee is waived.', 'audience' => 'agents', 'status' => 'draft']);
        Http::fake(['*/v1/messages' => Http::response($this->claudeText('It is waived for new agents.'))]);

        Livewire::test(TestAssistant::class)
            ->set('data.ask_as', 'agent')->set('data.question', 'onboarding fee')->set('data.include_drafts', true)
            ->call('withAnswer')
            ->assertSee('It is waived for new agents.')->assertSee('Passages used (1)');
    }

    public function test_preview_answer_stops_at_spend_cap(): void
    {
        Setting::query()->updateOrCreate(['key' => 'limits.daily_spend_cap_usd'], ['value' => 1]);
        UsageDaily::query()->upsert([['day' => today()->toDateString(), 'channel' => 'internal', 'requests' => 1, 'tokens_in' => 0, 'tokens_out' => 0, 'cost_usd' => 5]], ['day', 'channel']);

        $result = app(KnowledgePreview::class)->run('anything', Role::Visitor, false, true);

        $this->assertNull($result['answer']);
        $this->assertStringContainsString('cap', $result['error']);
    }

    public function test_retired_documents_never_appear_even_with_drafts(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('knowledge/old.txt', "Splits\n\nThe old split was seventy thirty.");
        $doc = Document::query()->create(['title' => 'Old plan', 'audience' => 'public', 'status' => 'live', 'source_type' => 'text', 'file_path' => 'knowledge/old.txt']);
        $doc->update(['status' => 'retired']);

        $this->assertEmpty(app(KnowledgeSearch::class)->search('old split seventy thirty', ['public'], 5, true));
    }

    public function test_top_questions_groups_similar_wording(): void
    {
        $this->conversation(['title' => 'What is my cap status?']);
        $this->conversation(['title' => 'what is my cap status']);
        $this->conversation(['title' => 'Who referred me?']);

        $rows = TopQuestions::group(Conversation::query());

        $this->assertSame(2, $rows[0]['count']);
        $this->assertCount(2, $rows);
    }
}
