<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        if (! $this->migrator->exists('ai_chat.api_keys')) {
            $this->migrator->addEncrypted('ai_chat.api_keys', []);
        }

        foreach (['ai_chat.image_provider', 'ai_chat.image_model', 'ai_chat.image_quality'] as $name) {
            if (! $this->migrator->exists($name)) {
                $this->migrator->add($name, null);
            }
        }
    }
};
