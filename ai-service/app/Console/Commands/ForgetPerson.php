<?php

namespace App\Console\Commands;

use App\Models\Conversation;
use App\Models\Lead;
use Illuminate\Console\Command;

/**
 * Privacy request: delete everything the assistant holds about one person
 * (a website lead by email, or an internal user by actor key such as agent:214).
 */
class ForgetPerson extends Command
{
    protected $signature = 'assistant:forget {--email=} {--actor=}';

    protected $description = 'Delete a person\'s leads and conversations (privacy request)';

    public function handle(): int
    {
        $email = $this->option('email');
        $actor = $this->option('actor');
        if (! $email && ! $actor) {
            $this->error('Pass --email= for a website lead or --actor= (e.g. agent:214).');

            return self::FAILURE;
        }

        $count = 0;
        if ($email) {
            $leads = Lead::query()->where('email', strtolower($email))->get();
            $conversationIds = $leads->pluck('conversation_id')->filter()->all();
            $count += Conversation::query()->whereIn('id', $conversationIds)->delete();
            $count += $leads->each->delete()->count();
        }
        if ($actor) {
            $count += Conversation::query()->where('actor_key', $actor)->delete();
        }
        $this->info("Deleted {$count} records.");

        return self::SUCCESS;
    }
}
