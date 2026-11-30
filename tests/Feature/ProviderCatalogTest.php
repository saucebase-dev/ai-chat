<?php

namespace Modules\AiChat\Tests\Feature;

use App\Models\User;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\AiChat\Ai\Providers;
use Modules\AiChat\Database\Seeders\DatabaseSeeder;
use Modules\AiChat\Filament\Pages\AiChatSettings as SettingsPage;
use Tests\TestCase;

class ProviderCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_providers_that_can_chat_are_offered_for_models(): void
    {
        $text = Providers::text();

        $this->assertArrayHasKey('openai', $text);
        $this->assertArrayHasKey('anthropic', $text);
        $this->assertArrayHasKey('gemini', $text);

        // Embeddings, reranking and audio only: laravel/ai has no text provider for them.
        foreach (['cohere', 'jina', 'voyageai', 'eleven'] as $provider) {
            $this->assertArrayNotHasKey($provider, $text, $provider);
        }
    }

    public function test_only_providers_that_make_images_are_offered_for_images(): void
    {
        $images = Providers::images();

        $this->assertArrayHasKey('openai', $images);
        $this->assertArrayHasKey('gemini', $images);
        $this->assertArrayNotHasKey('anthropic', $images);
        $this->assertArrayNotHasKey('cohere', $images);
    }

    public function test_providers_have_their_own_names(): void
    {
        $this->assertSame('OpenAI', Providers::label('openai'));
        $this->assertSame('OpenAI-compatible', Providers::label('openai-compatible'));
        $this->assertSame('xAI', Providers::label('xai'));
        $this->assertSame('DeepSeek', Providers::label('deepseek'));
        $this->assertSame('OpenRouter', Providers::label('openrouter'));
        // A provider added to config/ai.php later still gets a readable name.
        $this->assertSame('Some New Lab', Providers::label('some-new-lab'));
    }

    public function test_the_settings_form_refuses_providers_that_cannot_do_the_job(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::factory()->create();
        $user->givePermissionTo(['access admin panel', 'manage ai chat']);
        $this->actingAs($user);
        $repeater = Repeater::fake();

        Livewire::test(SettingsPage::class)
            ->fillForm([
                'default_model' => null,
                'providers' => [['provider' => 'cohere', 'key' => '', 'forget_key' => false, 'models' => []]],
                'image_provider' => 'anthropic',
            ])
            ->call('save')
            ->assertHasFormErrors(['providers.0.provider' => 'in', 'image_provider' => 'in']);

        $repeater();
    }
}
