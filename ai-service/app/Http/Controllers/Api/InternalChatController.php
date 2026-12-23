<?php

namespace App\Http\Controllers\Api;

use App\Assistant\Chat\ChatOrchestrator;
use App\Assistant\Identity\Actor;
use App\Assistant\Settings\SettingsRepository;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Chat for signed-in admins, staff and agents (bridge token required).
 */
class InternalChatController extends Controller
{
    public function __construct(private readonly ChatOrchestrator $chat) {}

    public function config(Request $request, SettingsRepository $settings): JsonResponse
    {
        /** @var Actor $actor */
        $actor = $request->attributes->get('actor');

        return response()->json([
            'greeting' => $settings->get('internal.greeting'),
            'name' => $actor->displayName,
            'role' => $actor->role->label(),
        ]);
    }

    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:4000'],
            'conversation_id' => ['nullable', 'uuid'],
        ]);

        $reply = $this->chat->ask($request->attributes->get('actor'), $data['message'], $data['conversation_id'] ?? null);

        return response()->json($reply->toArray(), $reply->limited ? 429 : 200);
    }

    public function rate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'message_id' => ['required', 'integer'],
            'rating' => ['required', 'in:helpful,unhelpful'],
        ]);
        /** @var Actor $actor */
        $actor = $request->attributes->get('actor');

        $message = Message::query()->whereKey($data['message_id'])->where('role', 'assistant')->firstOrFail();
        $conversation = Conversation::query()->whereKey($message->conversation_id)->where('actor_key', $actor->key())->firstOrFail();
        $conversation->forceFill(['rating' => $data['rating']])->save();

        return response()->json(['ok' => true]);
    }
}
