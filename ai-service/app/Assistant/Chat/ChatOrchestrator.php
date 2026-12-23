<?php

namespace App\Assistant\Chat;

use App\Assistant\Access\AccessPolicy;
use App\Assistant\Claude\ClaudeClient;
use App\Assistant\Identity\Actor;
use App\Assistant\Identity\Role;
use App\Assistant\Masking\Masker;
use App\Assistant\Masking\MaskMap;
use App\Assistant\Settings\SettingsRepository;
use App\Assistant\Tools\Sql\OpenQuestionQuery;
use App\Assistant\Tools\Tool;
use App\Assistant\Tools\ToolRegistry;
use App\Assistant\Tools\ToolResult;
use App\Assistant\Usage\UsageMeter;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ToolCall;
use Illuminate\Support\Str;
use Throwable;

/**
 * Runs one question end to end:
 *
 *  1. find or start the person's conversation (never someone else's)
 *  2. mask the question, then ask Claude with the tools this person may use
 *  3. run each tool Claude asks for, after checking it is allowed, mask the
 *     result and log it
 *  4. put real values back into the final answer, save everything, record cost
 */
class ChatOrchestrator
{
    private const HISTORY_MESSAGES = 10;

    private const MAX_TOOL_RESULT_CHARS = 24000;

    public function __construct(
        private readonly ClaudeClient $claude,
        private readonly ToolRegistry $tools,
        private readonly AccessPolicy $policy,
        private readonly Masker $masker,
        private readonly SystemPrompts $prompts,
        private readonly UsageMeter $usage,
        private readonly SettingsRepository $settings,
    ) {}

    public function ask(Actor $actor, string $question, ?string $conversationId = null, ?string $ipHash = null): ChatReply
    {
        $channel = $actor->role === Role::Visitor ? 'public' : 'internal';
        $conversation = $this->conversation($actor, $channel, $conversationId, $ipHash);
        $map = $conversation->maskMap();

        if ($this->usage->capReached()) {
            return new ChatReply($conversation->id, null, $this->limitMessage($channel), limited: true);
        }

        $question = trim(mb_substr($question, 0, 4000));
        $maskedQuestion = $this->masker->maskText($question, $map);

        $userMessage = $conversation->messages()->create([
            'role' => 'user',
            'content' => $question,
            'masked_content' => $maskedQuestion,
        ]);

        $allowedTools = $this->tools->forActor($actor);
        $capabilities = $this->policy->capabilitiesFor($actor);
        $sqlTool = $allowedTools['run_read_only_query'] ?? null;
        $system = $channel === 'public'
            ? $this->prompts->public()
            : $this->prompts->internal($actor, $capabilities, $sqlTool instanceof OpenQuestionQuery ? $sqlTool : null);
        $model = $channel === 'public' ? config('assistant.claude.public_model') : config('assistant.claude.model');
        $definitions = $this->tools->definitions($allowedTools);

        $messages = $this->history($conversation, $userMessage->id);
        $messages[] = ['role' => 'user', 'content' => $maskedQuestion];

        $started = microtime(true);
        $tokensIn = $tokensOut = 0;
        $cost = 0.0;
        $sources = [];
        $actions = [];
        $toolLog = [];
        $finalText = '';

        try {
            $rounds = (int) config('assistant.claude.max_tool_rounds', 6);
            for ($round = 0; $round <= $rounds; $round++) {
                $result = $this->claude->send($model, $system, $messages, $definitions, null, $round < $rounds);
                $tokensIn += $result->inputTokens;
                $tokensOut += $result->outputTokens;
                $cost += $this->claude->cost($result, $model);

                $uses = $result->toolUses();
                if ($result->stopReason !== 'tool_use' || $uses === []) {
                    $finalText = $result->text();
                    break;
                }

                $messages[] = ['role' => 'assistant', 'content' => $result->content];
                $toolResults = [];
                foreach ($uses as $use) {
                    [$content, $isError, $logged] = $this->runTool($actor, $allowedTools, $use, $map, $conversation);
                    $toolLog[] = $logged;
                    if ($logged['status'] === 'ok' && $logged['source']) {
                        $sources[] = $logged['source'];
                    }
                    array_push($actions, ...$logged['actions']);
                    $toolResults[] = [
                        'type' => 'tool_result',
                        'tool_use_id' => $use['id'],
                        'content' => $content,
                        'is_error' => $isError,
                    ];
                }
                $messages[] = ['role' => 'user', 'content' => $toolResults];
            }
        } catch (Throwable $e) {
            report($e);
            $finalText = "Sorry, I couldn't answer that just now. Please try again in a minute.";
        }

        $noAnswer = str_contains($finalText, SystemPrompts::NO_ANSWER_MARKER);
        $maskedAnswer = trim(str_replace(SystemPrompts::NO_ANSWER_MARKER, '', $finalText));
        if ($maskedAnswer === '') {
            $maskedAnswer = "I don't have that information.";
        }
        $answer = $map->unmask($maskedAnswer);

        $assistantMessage = $conversation->messages()->create([
            'role' => 'assistant',
            'content' => $answer,
            'masked_content' => $maskedAnswer,
            'sources' => array_values(array_unique($sources)),
            'model' => $model,
            'tokens_in' => $tokensIn,
            'tokens_out' => $tokensOut,
            'cost_usd' => $cost,
            'latency_ms' => (int) round((microtime(true) - $started) * 1000),
            'masked_values' => $map->count(),
        ]);

        ToolCall::query()->whereIn('id', array_filter(array_column($toolLog, 'id')))->update(['message_id' => $assistantMessage->id]);

        $conversation->storeMaskMap($map);
        $conversation->forceFill([
            'title' => $conversation->title ?? Str::limit($question, 120),
            'message_count' => $conversation->message_count + 2,
            'cost_usd' => (float) $conversation->cost_usd + $cost,
            'had_no_answer' => $conversation->had_no_answer || $noAnswer,
            'had_denial' => $conversation->had_denial || in_array('denied', array_column($toolLog, 'status'), true),
            'last_message_at' => now(),
        ])->save();

        $this->usage->record($channel, $tokensIn, $tokensOut, $cost);

        return new ChatReply($conversation->id, $assistantMessage->id, $answer, $sources, $actions);
    }

    /**
     * @return array{0:string,1:bool,2:array} [content for Claude, is_error, audit summary]
     */
    private function runTool(Actor $actor, array $allowedTools, array $use, MaskMap $map, Conversation $conversation): array
    {
        $name = (string) $use['name'];
        $input = is_array($use['input'] ?? null) ? $use['input'] : [];
        $tool = $allowedTools[$name] ?? null;
        $started = microtime(true);

        if (! $tool instanceof Tool) {
            $call = ToolCall::query()->create([
                'conversation_id' => $conversation->id,
                'tool' => mb_substr($name, 0, 64),
                'input' => $input,
                'status' => 'denied',
                'error' => 'Tool not available to this user.',
            ]);

            return ['This information is outside what this person can access. Tell them politely.', true,
                ['id' => $call->id, 'status' => 'denied', 'source' => null, 'actions' => []]];
        }

        try {
            $result = $tool->run($actor, $input);
        } catch (Throwable $e) {
            report($e);
            $result = ToolResult::error('The tool failed. Try a different approach or tell the person it is unavailable.');
        }

        $masked = $this->masker->maskData($result->data, $map);
        $json = json_encode($masked, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if (mb_strlen($json) > self::MAX_TOOL_RESULT_CHARS) {
            $json = mb_substr($json, 0, self::MAX_TOOL_RESULT_CHARS).'… [cut: ask for a narrower range or an aggregate]';
        }

        $call = ToolCall::query()->create([
            'conversation_id' => $conversation->id,
            'tool' => $name,
            'capability' => $tool->capability()->value,
            'input' => $input,
            'sql' => $result->sql,
            'row_count' => $result->rowCount,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'status' => $result->isError() ? 'error' : 'ok',
            'error' => $result->isError() ? mb_substr((string) $result->data['error'], 0, 500) : null,
        ]);

        return [$json, $result->isError(), [
            'id' => $call->id,
            'status' => $result->isError() ? 'error' : 'ok',
            'source' => $result->source,
            'actions' => $result->actions,
        ]];
    }

    private function conversation(Actor $actor, string $channel, ?string $id, ?string $ipHash): Conversation
    {
        if ($id !== null && Str::isUuid($id)) {
            $existing = Conversation::query()->whereKey($id)->where('actor_key', $actor->key())->first();
            if ($existing) {
                return $existing;
            }
        }

        return Conversation::query()->create([
            'channel' => $channel,
            'actor_key' => $actor->key(),
            'role' => $actor->role->value,
            'actor_id' => $actor->id,
            'actor_name' => $actor->displayName,
            'ip_hash' => $ipHash,
            'mask_map' => [],
        ]);
    }

    /**
     * Earlier turns as plain masked text (tool calls are not replayed).
     */
    private function history(Conversation $conversation, int $beforeMessageId): array
    {
        $previous = Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('id', '<', $beforeMessageId)
            ->orderByDesc('id')
            ->limit(self::HISTORY_MESSAGES)
            ->get(['role', 'masked_content'])
            ->reverse()
            ->values();

        $messages = [];
        foreach ($previous as $m) {
            $role = $m->role === 'assistant' ? 'assistant' : 'user';
            $text = (string) $m->masked_content;
            if ($text === '') {
                continue;
            }
            // The API needs alternating roles; merge consecutive turns from the same side.
            if ($messages !== [] && end($messages)['role'] === $role) {
                $messages[count($messages) - 1]['content'] .= "\n\n".$text;
            } else {
                $messages[] = ['role' => $role, 'content' => $text];
            }
        }
        if ($messages !== [] && $messages[0]['role'] === 'assistant') {
            array_shift($messages);
        }
        if ($messages !== [] && end($messages)['role'] === 'user') {
            array_pop($messages);
        }

        return $messages;
    }

    private function limitMessage(string $channel): string
    {
        return $channel === 'public'
            ? 'Our assistant is taking a short break. Please use the contact form or call us, and the team will get back to you.'
            : 'The assistant has reached its daily limit. It will be back tomorrow, or an admin can raise the limit in the back office.';
    }
}
