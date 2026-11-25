<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $defaults = [
            'ai_chat.instructions' => '',
            'ai_chat.models' => [],
            'ai_chat.default_model' => null,
        ];

        foreach ($defaults as $name => $value) {
            if (! $this->migrator->exists($name)) {
                $this->migrator->add($name, $value);
            }
        }
    }
};
