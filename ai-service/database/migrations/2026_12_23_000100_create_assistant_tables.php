<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The assistant's own tables, in the separate `homerock_ai` database.
 * Nothing here touches the RightAlly database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 16)->default('admin')->after('email');
            $table->string('rightally_ref', 32)->nullable()->unique()->after('role');
            $table->string('admin_level', 16)->nullable()->after('rightally_ref');
            $table->json('staff_permissions')->nullable()->after('admin_level');
            $table->boolean('is_emergency')->default(false)->after('staff_permissions');
            $table->text('two_factor_secret')->nullable()->after('is_emergency');
            $table->timestamp('last_login_at')->nullable();
        });

        Schema::create('conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('channel', 16)->index();            // internal | public
            $table->string('actor_key', 64)->index();          // admin:3, agent:214, visitor:<hash>
            $table->string('role', 16)->index();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name', 120)->nullable();
            $table->string('title', 200)->nullable();
            $table->longText('mask_map')->nullable();          // encrypted MaskMap
            $table->string('rating', 16)->nullable()->index(); // helpful | unhelpful
            $table->string('review_status', 16)->default('open')->index(); // open | reviewed
            $table->boolean('had_no_answer')->default(false)->index();
            $table->boolean('had_denial')->default(false);
            $table->unsignedInteger('message_count')->default(0);
            $table->decimal('cost_usd', 10, 5)->default(0);
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16);                        // user | assistant
            $table->longText('content');                       // what the person saw or typed (real values)
            $table->longText('masked_content')->nullable();    // what Claude saw
            $table->json('sources')->nullable();
            $table->string('model', 64)->nullable();
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->decimal('cost_usd', 10, 5)->default(0);
            $table->unsignedInteger('latency_ms')->nullable();
            $table->unsignedSmallInteger('masked_values')->default(0);
            $table->timestamps();
        });

        Schema::create('tool_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('message_id')->nullable()->constrained()->nullOnDelete();
            $table->string('tool', 64)->index();
            $table->string('capability', 32)->nullable();
            $table->json('input')->nullable();
            $table->text('sql')->nullable();
            $table->unsignedInteger('row_count')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('status', 16)->index();             // ok | denied | error
            $table->string('error', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->json('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('access_rules', function (Blueprint $table) {
            $table->id();
            $table->string('subject', 64);                     // admin | agent | flag:<staff permission>
            $table->string('capability', 32);
            $table->boolean('allowed')->default(false);
            $table->timestamps();
            $table->unique(['subject', 'capability']);
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('audience', 16)->index();           // public | agents | internal
            $table->string('status', 16)->default('draft')->index(); // draft | live | retired | failed
            $table->string('source_type', 16);                 // pdf | docx | text
            $table->string('file_path', 500)->nullable();
            $table->string('original_name', 255)->nullable();
            $table->unsignedInteger('pages')->nullable();
            $table->unsignedInteger('chunk_count')->default(0);
            $table->date('review_by')->nullable();
            $table->timestamp('publish_at')->nullable();
            $table->foreignId('replaces_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->unsignedInteger('used_count')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('error', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->text('question');
            $table->longText('answer');
            $table->string('audience', 16)->index();
            $table->string('status', 16)->default('live')->index();
            $table->unsignedInteger('used_count')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->nullable()->constrained()->nullOnDelete();
            $table->text('question');
            $table->longText('answer');
            $table->string('audience', 16)->index();
            $table->string('status', 16)->default('live')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('knowledge_chunks', function (Blueprint $table) {
            $table->id();
            $table->string('source_type', 16);                 // document | faq | correction
            $table->unsignedBigInteger('source_id');
            $table->string('audience', 16)->index();
            $table->string('status', 16)->index();
            $table->unsignedInteger('chunk_index')->default(0);
            $table->unsignedInteger('page')->nullable();
            $table->string('heading', 255)->nullable();
            $table->text('content');
            $table->timestamps();
            $table->index(['source_type', 'source_id']);
        });

        // Vector column: native VECTOR on MariaDB 11.7+, JSON text elsewhere (tests).
        $dims = (int) config('assistant.embeddings.dimensions', 1024);
        if ($this->isMariaDbWithVectors()) {
            DB::statement("ALTER TABLE knowledge_chunks ADD COLUMN embedding VECTOR({$dims}) NULL");
        } else {
            Schema::table('knowledge_chunks', fn (Blueprint $t) => $t->longText('embedding')->nullable());
        }
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE knowledge_chunks ADD FULLTEXT INDEX knowledge_chunks_content_ft (content)');
        }

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('email', 150);
            $table->string('phone', 30);
            $table->boolean('licensed')->nullable();
            $table->string('location', 150)->nullable();
            $table->boolean('consent')->default(false);
            $table->text('consent_text')->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->string('calendar_key', 64)->nullable();
            $table->string('forward_status', 16)->default('pending')->index(); // pending | sent | failed
            $table->string('forward_error', 500)->nullable();
            $table->timestamp('forwarded_at')->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('usage_daily', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('channel', 16);
            $table->unsignedInteger('requests')->default(0);
            $table->unsignedBigInteger('tokens_in')->default(0);
            $table->unsignedBigInteger('tokens_out')->default(0);
            $table->decimal('cost_usd', 12, 5)->default(0);
            $table->unique(['day', 'channel']);
        });

        Schema::create('admin_activity', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 64);
            $table->string('subject_type', 64)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->json('changes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['admin_activity', 'usage_daily', 'leads', 'knowledge_chunks', 'corrections', 'faqs',
            'documents', 'access_rules', 'settings', 'tool_calls', 'messages', 'conversations'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['rightally_ref']);
            $table->dropColumn(['role', 'rightally_ref', 'admin_level', 'staff_permissions', 'is_emergency', 'two_factor_secret', 'last_login_at']);
        });
    }

    private function isMariaDbWithVectors(): bool
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return false;
        }
        $version = (string) DB::selectOne('SELECT VERSION() AS v')->v;
        if (! str_contains(strtolower($version), 'mariadb')) {
            return false;
        }
        preg_match('/^(\d+)\.(\d+)/', $version, $m);

        return isset($m[1]) && ((int) $m[1] > 11 || ((int) $m[1] === 11 && (int) $m[2] >= 7));
    }
};
