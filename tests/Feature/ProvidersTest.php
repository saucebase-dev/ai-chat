<?php

namespace Modules\AiChat\Tests\Feature;

use App\Models\User;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\AiManager;
use Laravel\Ai\Image;
use Laravel\Ai\Tools\Request;
use Livewire\Livewire;
use Modules\AiChat\Ai\Tools\GenerateImage;
use Modules\AiChat\Database\Seeders\DatabaseSeeder;
use Modules\AiChat\Filament\Pages\AiChatSettings as SettingsPage;
use Modules\AiChat\Providers\ApplyProviderKeys;
use Modules\AiChat\Settings\AiChatSettings;
use Tests\TestCase;

class ProvidersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['ai-chat.test_mode' => false]);
        config(['ai.providers.openai.key' => null, 'ai.providers.anthropic.key' => null, 'ai.providers.gemini.key' => null]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    protected function settings(array $values): void
    {
        $settings = app(AiChatSettings::class);

        foreach ($values as $key => $value) {
            $settings->{$key} = $value;
        }

        $settings->save();
    }

    protected function manager(): User
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::factory()->create();
        $user->givePermissionTo(['access admin panel', 'manage ai chat']);

        return $user;
    }

    public function test_a_key_saved_in_settings_reaches_laravel_ai(): void
    {
        config(['ai.providers.openai.key' => 'from-env']);
        $this->settings(['api_keys' => ['openai' => 'from-settings']]);

        ApplyProviderKeys::apply();

        $this->assertSame('from-settings', config('ai.providers.openai.key'));
    }

    public function test_the_env_key_is_kept_when_settings_have_none(): void
    {
        config(['ai.providers.openai.key' => 'from-env']);

        ApplyProviderKeys::apply();

        $this->assertSame('from-env', config('ai.providers.openai.key'));
    }

    public function test_keys_apply_when_laravel_ai_is_first_used(): void
    {
        $this->settings(['api_keys' => ['anthropic' => 'from-settings']]);
        $this->app->forgetInstance(AiManager::class);

        app(AiManager::class);

        $this->assertSame('from-settings', config('ai.providers.anthropic.key'));
    }

    public function test_keys_are_stored_encrypted(): void
    {
        $this->settings(['api_keys' => ['openai' => 'sk-secret-value']]);

        $stored = DB::table('settings')->where('group', 'ai_chat')->where('name', 'api_keys')->value('payload');

        $this->assertStringNotContainsString('sk-secret-value', (string) $stored);
        $this->assertSame('sk-secret-value', app(AiChatSettings::class)->api_keys['openai']);
    }

    public function test_the_picker_offers_only_models_whose_provider_has_a_key(): void
    {
        config(['ai.providers.anthropic.key' => 'from-env']);
        $this->settings(['api_keys' => ['openai' => 'from-settings'], 'models' => [
            ['label' => 'Luna', 'provider' => 'openai', 'model' => 'gpt-5.6-luna'],
            ['label' => 'Haiku', 'provider' => 'anthropic', 'model' => 'claude-haiku'],
            ['label' => 'Flash', 'provider' => 'gemini', 'model' => 'gemini-flash'],
        ]]);

        $this->actingAs(User::factory()->create())
            ->get(route('ai-chat.index'))
            ->assertInertia(fn ($page) => $page->where('models', [
                ['label' => 'Luna', 'model' => 'gpt-5.6-luna'],
                ['label' => 'Haiku', 'model' => 'claude-haiku'],
            ]));
    }

    public function test_a_model_without_a_key_is_refused(): void
    {
        $this->settings(['models' => [['label' => 'Flash', 'provider' => 'gemini', 'model' => 'gemini-flash']]]);

        $this->actingAs(User::factory()->create())
            ->post(route('ai-chat.stream'), ['message' => 'Hi', 'model' => 'gemini-flash'])
            ->assertSessionHasErrors('model');
    }

    public function test_saved_keys_load_as_rows_without_the_key(): void
    {
        $this->actingAs($this->manager());
        $this->settings(['api_keys' => ['openai' => 'sk-keep-me']]);

        $repeater = Repeater::fake();

        Livewire::test(SettingsPage::class)
            ->assertDontSee('sk-keep-me')
            ->assertSchemaStateSet(['api_keys' => [['provider' => 'openai', 'key' => null]]]);

        $repeater();
    }

    public function test_a_blank_key_keeps_the_saved_one_and_a_new_row_adds_one(): void
    {
        $this->actingAs($this->manager());
        $this->settings(['api_keys' => ['openai' => 'sk-keep-me']]);
        $repeater = Repeater::fake();

        Livewire::test(SettingsPage::class)
            ->fillForm(['api_keys' => [['provider' => 'openai', 'key' => ''], ['provider' => 'anthropic', 'key' => 'sk-ant-new']]])
            ->call('save')
            ->assertHasNoFormErrors();

        $repeater();
        $this->assertSame(['openai' => 'sk-keep-me', 'anthropic' => 'sk-ant-new'], app(AiChatSettings::class)->refresh()->api_keys);
    }

    public function test_removing_a_row_deletes_its_key(): void
    {
        $this->actingAs($this->manager());
        $this->settings(['api_keys' => ['openai' => 'sk-one', 'anthropic' => 'sk-two']]);
        $repeater = Repeater::fake();

        Livewire::test(SettingsPage::class)
            ->fillForm(['api_keys' => [['provider' => 'anthropic', 'key' => '']]])
            ->call('save')
            ->assertHasNoFormErrors();

        $repeater();
        $this->assertSame(['anthropic' => 'sk-two'], app(AiChatSettings::class)->refresh()->api_keys);
    }

    public function test_a_provider_gets_one_key(): void
    {
        $this->actingAs($this->manager());
        $repeater = Repeater::fake();

        Livewire::test(SettingsPage::class)
            ->fillForm(['api_keys' => [['provider' => 'openai', 'key' => 'a'], ['provider' => 'openai', 'key' => 'b']]])
            ->call('save')
            ->assertHasFormErrors(['api_keys.1.provider']);

        $repeater();
    }

    public function test_a_model_row_names_a_provider_laravel_ai_knows(): void
    {
        $this->actingAs($this->manager());
        $repeater = Repeater::fake();

        Livewire::test(SettingsPage::class)
            ->fillForm(['models' => [['label' => 'Typo', 'provider' => 'opnai', 'model' => 'x']]])
            ->call('save')
            ->assertHasFormErrors(['models.0.provider' => 'in']);

        $repeater();
    }

    public function test_the_form_names_keys_that_come_from_the_server_environment(): void
    {
        $this->actingAs($this->manager());
        config(['ai.providers.openai.key' => 'from-env', 'ai.providers.anthropic.key' => 'from-env']);
        $this->settings(['api_keys' => ['anthropic' => 'from-settings']]);

        // Anthropic's saved key replaces its environment one, so only OpenAI is named.
        Livewire::test(SettingsPage::class)
            ->assertSee('From your server environment: OpenAI.')
            ->assertDontSee('from-env');
    }

    public function test_no_environment_note_without_environment_keys(): void
    {
        $this->actingAs($this->manager());

        Livewire::test(SettingsPage::class)->assertDontSee('From your server environment');
    }

    public function test_the_seeder_offers_common_models_and_defaults_to_the_cheapest(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $settings = app(AiChatSettings::class)->refresh();
        $providers = collect($settings->models)->pluck('provider')->unique()->values()->all();
        $cheapest = app(AiManager::class)->textProvider('openai')->cheapestTextModel();

        $this->assertSame(['openai', 'anthropic', 'gemini'], $providers);
        $this->assertSame($cheapest, $settings->default_model);
        $this->assertSame(count(collect($settings->models)->unique('model')), count($settings->models), 'Seeding twice must not duplicate.');
    }

    public function test_the_seeder_leaves_an_admins_models_alone(): void
    {
        $this->settings(['models' => [['label' => 'Mine', 'provider' => 'openai', 'model' => 'my-model']]]);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame('my-model', app(AiChatSettings::class)->refresh()->models[0]['model']);
        $this->assertCount(1, app(AiChatSettings::class)->models);
    }

    public function test_image_settings_win_over_config(): void
    {
        Storage::fake('public');
        Image::fake();
        config(['ai-chat.images' => ['provider' => 'gemini', 'model' => 'from-config', 'quality' => 'high']]);
        $this->settings(['image_provider' => 'openai', 'image_model' => 'gpt-image-2', 'image_quality' => 'low']);

        (new GenerateImage(User::factory()->create()))->handle(new Request(['prompt' => 'A kite']));

        Image::assertGenerated(fn ($prompt): bool => $prompt->provider->name() === 'openai'
            && $prompt->model === 'gpt-image-2'
            && $prompt->quality === 'low');
    }
}
