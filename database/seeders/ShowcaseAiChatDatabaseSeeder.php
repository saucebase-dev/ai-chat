<?php

namespace Modules\AiChat\Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\AiChat\Ai\ChatAgent;
use Ramsey\Uuid\Uuid;

/**
 * The showcase state: sample content for local development and the demo site. Runs only
 * with `php artisan modules:seed --state=showcase`, never on a fresh install. Data the module
 * needs to work belongs in a `DatabaseSeeder` instead.
 *
 * The demo admin's chat history: a few conversations, already answered, so the chat and its
 * sidebar open on something to read. Written as rows, with no provider called.
 */
class ShowcaseAiChatDatabaseSeeder extends Seeder
{
    /** Newest first, as the sidebar lists them: a title, then what was asked and answered in turn. */
    private const CONVERSATIONS = [
        'Rate limiting an API route' => [
            'How do I rate limit an API route in Laravel, per user?',
            <<<'MD'
            Define a named limiter, then attach it to the route.

            **1. The limiter**, in `AppServiceProvider::boot()`:

            ```php
            RateLimiter::for('api', function (Request $request) {
                return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
            });
            ```

            **2. The route:**

            ```php
            Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
                Route::get('/reports', ReportController::class);
            });
            ```

            Signed-in users are counted by their id and everyone else by IP address. Past the limit the route answers `429 Too Many Requests`, with a `Retry-After` header.
            MD,
            'Can paid plans get a higher limit?',
            <<<'MD'
            Yes: return a different limit from the same closure.

            ```php
            RateLimiter::for('api', fn (Request $request) => $request->user()?->subscribed()
                ? Limit::perMinute(600)->by($request->user()->id)
                : Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));
            ```

            The limit is read on every request, so an upgrade applies at once.
            MD,
        ],
        'Welcome email for new users' => [
            'Write a short welcome email for people who just signed up to my invoicing app.',
            "**Subject:** Welcome aboard\n\nHi {{ name }},\n\nYour account is ready. Three things worth doing first:\n\n1. Add your company details, so they appear on every invoice.\n2. Create your first client.\n3. Send a test invoice to yourself.\n\nReply to this email if anything is unclear. A person reads it.",
        ],
        'Queue or schedule?' => [
            'When should I use a queued job and when a scheduled command?',
            "A **queued job** answers something that happened: a user uploaded a file, an order was paid. It runs once, soon, and can retry.\n\nA **scheduled command** answers the clock: every night, every five minutes. Nothing triggered it.\n\nThey combine well: a schedule that finds the work, and dispatches one job per item.",
        ],
        'Pricing page copy' => [
            'Give me three headlines for a pricing page. The product is a starter kit for developers.',
            "1. Start free. Pay when you ship.\n2. One price, every module.\n3. Less than a day of your time, saved on the first one.",
        ],
        'Explain database indexes' => [
            'Explain database indexes like I am new to SQL.',
            "An index is the alphabetical list at the back of a book. Without it, finding a word means reading every page; with it, you look the word up and go straight to its page.\n\nThe database keeps that list for the columns you ask for. Reads that filter or sort by them get fast. Writes get a little slower, since the list is kept up to date.",
        ],
    ];

    public function run(): void
    {
        $chef = User::firstOrCreate(
            ['email' => 'chef@saucebase.dev'],
            ['name' => 'Admin Chef', 'password' => bcrypt(config('saucebase.demo_password'))],
        );
        $owner = ['participant_type' => $chef->getMorphClass(), 'participant_id' => $chef->id];
        $conversations = DB::table(config('ai.conversations.tables.conversations', 'agent_conversations'));
        $messages = DB::table(config('ai.conversations.tables.messages', 'agent_conversation_messages'));
        $age = 0;

        foreach (self::CONVERSATIONS as $title => $turns) {
            // The same ids on every run, so seeding again changes nothing.
            $id = Uuid::uuid5(Uuid::NAMESPACE_URL, "saucebase/ai-chat/showcase/$title")->toString();
            $at = now()->subHours(3 + 26 * $age++);

            (clone $conversations)->updateOrInsert(['id' => $id], [...$owner, 'title' => $title, 'created_at' => $at, 'updated_at' => $at]);

            foreach ($turns as $turn => $content) {
                // The chat orders a transcript by id (Laravel AI's are time-ordered), so the turn leads.
                $messageId = sprintf('%08x', $turn).substr(Uuid::uuid5(Uuid::NAMESPACE_URL, "$id/$turn")->toString(), 8);

                (clone $messages)->updateOrInsert(['id' => $messageId], [
                    ...$owner,
                    'conversation_id' => $id,
                    'agent' => ChatAgent::class,
                    'role' => $turn % 2 ? 'assistant' : 'user',
                    'content' => $content,
                    'attachments' => '[]',
                    'steps' => '[]',
                    'usage' => '[]',
                    'meta' => '[]',
                    'status' => 'completed',
                    // In the order they were said.
                    'created_at' => $at->copy()->addSeconds($turn * 20),
                    'updated_at' => $at->copy()->addSeconds($turn * 20),
                ]);
            }
        }
    }
}
