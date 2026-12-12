<?php

namespace Modules\AiChat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\AiChat\Database\Seeders\ShowcaseAiChatDatabaseSeeder;
use Tests\TestCase;

class ShowcaseSeederTest extends TestCase
{
    use RefreshDatabase;

    /** The demo admin opens the chat on a history: several conversations, each asked and answered. */
    public function test_the_demo_admin_gets_conversations_with_answers(): void
    {
        $this->seed(ShowcaseAiChatDatabaseSeeder::class);

        $chef = User::where('email', 'chef@saucebase.dev')->sole();
        $conversations = DB::table('agent_conversations')
            ->where(['participant_type' => $chef->getMorphClass(), 'participant_id' => $chef->id])
            ->get();

        $this->assertGreaterThanOrEqual(4, $conversations->count());

        foreach ($conversations as $conversation) {
            $roles = DB::table('agent_conversation_messages')
                ->where('conversation_id', $conversation->id)
                ->orderBy('created_at')
                ->pluck('role')
                ->all();

            $this->assertSame('user', $roles[0], $conversation->title);
            $this->assertSame('assistant', end($roles), $conversation->title);
        }

        // The chat itself lists them: the rows are the shape it reads.
        $this->actingAs($chef)->get('/chat')->assertOk();
    }

    /** The chat pages a transcript by message id, so the ids must run in the order the turns were said. */
    public function test_message_ids_run_in_the_order_the_turns_were_said(): void
    {
        $this->seed(ShowcaseAiChatDatabaseSeeder::class);

        foreach (DB::table('agent_conversations')->pluck('title', 'id') as $id => $title) {
            $messages = DB::table('agent_conversation_messages')->where('conversation_id', $id);

            $this->assertSame(
                (clone $messages)->orderBy('created_at')->pluck('id')->all(),
                (clone $messages)->orderBy('id')->pluck('id')->all(),
                $title,
            );
        }
    }

    public function test_seeding_twice_leaves_the_same_conversations(): void
    {
        $this->seed(ShowcaseAiChatDatabaseSeeder::class);
        $count = [DB::table('agent_conversations')->count(), DB::table('agent_conversation_messages')->count()];

        $this->seed(ShowcaseAiChatDatabaseSeeder::class);

        $this->assertSame($count, [DB::table('agent_conversations')->count(), DB::table('agent_conversation_messages')->count()]);
    }
}
