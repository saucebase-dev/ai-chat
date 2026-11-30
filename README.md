# AI Chat

A streaming AI chat for Saucebase apps, at `/chat`.

- Conversations per user, titled automatically, with a session list.
- Tools: web search (the provider's own), image generation, and `about_my_account`, which reads the signed-in user's profile, plan and workspace from the installed modules. It is the example to copy for your own tools.
- Monthly limits per plan (`ai_chat_messages`, `ai_chat_images`) with the Billing module.
- Admin: extra instructions, the models users can pick, and a read-only conversation viewer.
- WebMCP: the visitor's own browser agent can ask the assistant and read or switch chats.

## Install

```bash
php artisan saucebase:module-install ai-chat
npm install && npm run build
```

Set a provider key in `.env` (see `config/ai.php` from laravel/ai). Without one, `AI_CHAT_TEST_MODE=true` answers through a demo provider (the replies in `resources/demos/`, offered as models in the picker) so the chat can be built and tried for free.
