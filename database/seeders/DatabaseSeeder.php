<?php

namespace Modules\AiChat\Database\Seeders;

use Illuminate\Database\Seeder;
use Laravel\Ai\AiManager;
use Modules\AiChat\Ai\Providers;
use Modules\AiChat\Settings\AiChatSettings;
use Spatie\Permission\Models\Permission;
use Throwable;

class DatabaseSeeder extends Seeder
{
    /**
     * Providers offered on a fresh install, in picker order. Their models come
     * from laravel/ai, so names follow the package rather than this file.
     */
    public const array PROVIDERS = ['openai', 'anthropic', 'gemini'];

    /**
     * The chat admin's permission, granted to nobody: the app's roles seeder
     * decides who gets it, and `admin` passes every check anyway. Then common
     * models, once: an admin's own list is never touched.
     */
    public function run(): void
    {
        Permission::findOrCreate('manage ai chat');

        $settings = app(AiChatSettings::class);

        if ($settings->models !== []) {
            return;
        }

        $settings->models = $this->commonModels();
        $settings->default_model ??= $settings->models[0]['model'] ?? null;
        $settings->save();
    }

    /**
     * Each provider's cheapest, default and smartest text model, cheapest first.
     *
     * @return list<array{label: string, provider: string, model: string}>
     */
    protected function commonModels(): array
    {
        $rows = [];

        foreach (self::PROVIDERS as $provider) {
            $label = Providers::label($provider);

            try {
                $text = app(AiManager::class)->textProvider($provider);
                $models = [$text->cheapestTextModel(), $text->defaultTextModel(), $text->smartestTextModel()];
            } catch (Throwable) {
                // A provider this laravel/ai build can't construct: leave it out.
                continue;
            }

            foreach (array_unique($models) as $model) {
                $rows[] = ['label' => "{$label} {$model}", 'provider' => $provider, 'model' => $model];
            }
        }

        return $rows;
    }
}
