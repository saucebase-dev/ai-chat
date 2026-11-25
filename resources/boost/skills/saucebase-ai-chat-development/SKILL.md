---
name: saucebase-ai-chat-development
description: Develop the Saucebase AI Chat module: the chat agent and its tools, streaming and canned test mode, conversation titles, plan usage limits, admin settings and model picker, and the page's WebMCP tools. Use when working under modules/ai-chat or adding a tool to the assistant.
---

# AI Chat Module

Paths are relative to `modules/ai-chat/` unless they say otherwise. Commands run from the application root.

## Key Files

| Layer | Files |
|-------|-------|
| Agent | `src/Ai/ChatAgent.php` (instructions, tools), `src/Ai/ConversationTitleAgent.php` |
| Tools | `src/Ai/Tools/AboutMyAccount.php` (the example of an app tool), `GenerateImage.php`; web search is laravel/ai's provider `WebSearch` |
| HTTP | `src/Http/Controllers/AiChatController.php` (index, show, messages, stream) |
| Limits | `src/Usage.php`, `routes/capabilities.php` |
| Admin | `src/Settings/AiChatSettings.php`, `src/Filament/Pages/AiChatSettings.php`, `src/Filament/Resources/Conversations/` |
| Jobs | `src/Jobs/GenerateConversationTitle.php` |
| Test mode | `src/Testing/CannedReplies.php` |
| Page | `resources/js/vue/pages/Index.vue`, `components/ChatMessage.vue`, `ChatSteps.vue`, `ChatSessions.vue` |
| Browser lib | `resources/js/lib/tools.ts` (step labels, images), `chatTools.ts` + `webmcp.ts` (WebMCP) |

## Adding a tool

1. A class in `src/Ai/Tools/` implementing `Laravel\Ai\Contracts\Tool`, with a `NAME` constant. Take the user in the constructor; return a string (JSON for structured results).
2. Return it from `ChatAgent::tools()`.
3. Give it labels in `TOOL_LABELS` (`resources/js/lib/tools.ts`), or it shows under its name.
4. Optional: a canned scenario in `CannedReplies` so test mode can show it.

Provider-hosted tools (`WebSearch`) stream no parts: the steps list never shows them.

## Streaming

- `stream()` creates the conversation first and returns its id in `X-Conversation-Id`; the page moves onto `/chat/{id}` with a partial visit (`only: ['chat']`).
- `keepFailuresInTheStream()` turns a provider exception into an `error` frame and rewrites every error frame's text, so keys and account details never reach the browser.
- Over the monthly message limit the route answers 429 JSON before creating anything.

## Test mode

`AI_CHAT_TEST_MODE=true` streams canned replies (`?scenario=reply|markdown|account|image|tool_error|failure`) instead of calling a provider; refused in production. Tests that need the agent set `config(['ai-chat.test_mode' => false])` in `setUp()`, so a local `.env` can't change them.

## Limits

`ai_chat_messages` and `ai_chat_images` are billing limits. A key none of the user's plans declares is unlimited (billing would read it as 0). Messages are counted from stored user messages since the 1st; images from files in `ai-chat/images/{user}/{Y-m}` on the public disk.

## Gotchas

- Message ids are UUIDv7 (time-ordered): order transcripts by `id`.
- A rename must not touch `updated_at`, which orders the session list (`GenerateConversationTitle` sets `timestamps = false`).
- Titles need a queue worker; restart it after changing the job.
- `AiChatSettings` properties carry no `@var` array shapes: spatie/laravel-settings parses them for casts.

## Testing

```bash
php artisan test --compact modules/ai-chat/tests   # PHPUnit
npx vitest run modules/ai-chat                     # lib unit tests
```
