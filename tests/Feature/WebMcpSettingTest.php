<?php

namespace Modules\AiChat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use Modules\AiChat\Database\Seeders\DatabaseSeeder;
use Modules\AiChat\Filament\Pages\AiChatSettings as SettingsPage;
use Modules\AiChat\Settings\AiChatSettings;
use Tests\TestCase;

/**
 * WebMCP is beta: the chat offers the visitor's browser agent its tools only once an admin
 * turns it on.
 */
class WebMcpSettingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_it_is_off_on_a_fresh_install(): void
    {
        $this->assertFalse(app(AiChatSettings::class)->webmcp_enabled);

        $this->actingAs(User::factory()->create())
            ->get(route('ai-chat.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('webmcp', false));
    }

    public function test_the_chat_offers_its_tools_once_turned_on(): void
    {
        $settings = app(AiChatSettings::class);
        $settings->webmcp_enabled = true;
        $settings->save();

        $this->actingAs(User::factory()->create())
            ->get(route('ai-chat.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('webmcp', true));
    }

    public function test_an_admin_turns_it_on(): void
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(['access admin panel', 'manage ai chat']);

        Livewire::actingAs($manager)
            ->test(SettingsPage::class)
            ->fillForm(['webmcp_enabled' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue((new AiChatSettings)->webmcp_enabled);
    }
}
