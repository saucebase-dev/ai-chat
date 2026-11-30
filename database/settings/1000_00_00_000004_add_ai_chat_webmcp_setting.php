<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Beta: off until an admin turns it on.
        if (! $this->migrator->exists('ai_chat.webmcp_enabled')) {
            $this->migrator->add('ai_chat.webmcp_enabled', false);
        }
    }
};
