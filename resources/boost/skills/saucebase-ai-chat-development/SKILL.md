---
name: saucebase-ai-chat-development
description: Develop the Saucebase AI Chat module: the chat agent and its tools, streaming and the test-mode demo provider, conversation titles, plan usage limits, admin settings and model picker, and the page's WebMCP tools. Use when working under modules/ai-chat or adding a tool to the assistant.
---

# AI Chat Module

Paths are relative to `modules/ai-chat/` unless they say otherwise. Commands run from the application root.

## Key Files

| Layer | Files |
|-------|-------|
| Agent | `src/Ai/ChatAgent.php` (instructions, tools), `src/Ai/ConversationTitleAgent.php` |
| Tools | `src/Ai/Tools/AboutMyAccount.php` (the example of an app tool), `GenerateImage.php`; web search is laravel/ai's provider `WebSearch` |
| HTTP | `src/Http/Controllers/AiChatController.php` (index, show, messages, stream, update, destroy) |
| Limits | `src/Usage.php`, `routes/capabilities.php` |
| Admin | `src/Settings/AiChatSettings.php`, `src/Filament/Pages/AiChatSettings.php`, `src/Filament/Resources/Conversations/` |
| Jobs | `src/Jobs/GenerateConversationTitle.php` |
| Test mode | `src/Ai/Demo/` (`Demos`, `DemoProvider`, `DemoGateway`), demos in `resources/demos/*.json` |
| Page | `resources/js/vue/pages/Index.vue`, `components/ChatMessage.vue`, `ChatSteps.vue`, `ChatSessions.vue` (date groups, rename, delete), `WebMcpMenuItem.vue` |
| Browser lib | `resources/js/lib/tools.ts` (step labels, images), `sessions.ts` (date groups), `dictation.ts`, `chatTools.ts` + `webmcp.ts` (WebMCP) |

## Adding a tool

1. A class in `src/Ai/Tools/` implementing `Laravel\Ai\Contracts\Tool`, with a `NAME` constant. Take the user in the constructor; return a string (JSON for structured results).
2. Return it from `ChatAgent::tools()`.
3. Give it labels in `TOOL_LABELS` (`resources/js/lib/tools.ts`), or it shows under its name.
4. Optional: a demo in `resources/demos/` so test mode can show it.

Provider-hosted tools (`WebSearch`) stream no parts: the steps list never shows them.

## Streaming

- `stream()` creates the conversation first and returns its id in `X-Conversation-Id`; the page moves onto `/chat/{id}` with a partial visit (`only: ['chat']`).
- `keepFailuresInTheStream()` turns a provider exception into an `error` frame and rewrites every error frame's text, so keys and account details never reach the browser.
- Over the monthly message limit the route answers 429 JSON before creating anything. The page shows the message and puts the text back in the box (422 too).
- laravel/ai stores the turn only after the stream completes. So the stream sets `ignore_user_abort(true)` (Stop would otherwise end PHP before storing; the reply finishes and is kept) and `set_time_limit(300)` (the default 30 s cuts long replies).
- `regenerate: true` (Ask again, Try again) deletes the previous turn after the new one is stored, only when its question matches: a failed reply stores nothing, so the turn before it stays.
- The page reloads `initialMessages` on back/forward (Inertia's `navigate` event, type `history`): history keeps each page's first props.

## Test mode

`AI_CHAT_TEST_MODE=true` swaps every provider call for the demo provider; refused in production. Test mode offers the demos as the picker's models (`Demo: Steps`…), and titles and images use the demo provider too, so nothing reaches a paid API. The real agent, tools, storage and stream all run. Tests that need a real provider set `config(['ai-chat.test_mode' => false])` in `setUp()`, so a local `.env` can't change them.

Each demo is a file, `resources/demos/<name>.json`: `description`, `messages` (a short conversation in the AI SDK's UI message shape: `text`, `reasoning`, `tool-<name>`, `source-url` parts) and an optional `error` (the provider message a failed reply ends on). `DemoGateway` plays the last assistant message one model step at a time: a step ends after each run of tool calls, laravel/ai runs the real tools (their output in the file is for Storybook only), and the next step follows. Images are drawn by the demo provider (a PNG from the prompt). A call to a tool that doesn't exist fails that call only (`#[RepairToolCalls]` on `ChatAgent`). Adding a demo is adding a file; Storybook stories can import the same files.

`Demos::provider()` registers the provider with laravel/ai on first use, never at boot: the admin's provider list reads every configured provider.

## Sessions

`PATCH chat/{id}` renames (sets `renamed_at`, so `GenerateConversationTitle` leaves it alone; `updated_at` untouched), `DELETE chat/{id}` removes the chat and its messages and returns to the open chat, or to a new one when that was the one deleted. `chat.sessions` carries `updated_at` for the sidebar's date groups.

## WebMCP

`Index.vue` registers its tools with `registerWebMcpTools()`; `offeredTools` lists them for the sidebar's WebMCP panel (`dashboard::sidebar.end`), also in browsers without WebMCP, where it shows the steps to turn it on.

## Limits

`ai_chat_messages` and `ai_chat_images` are billing limits. A key none of the user's plans declares is unlimited (billing would read it as 0). Messages are counted from stored user messages since the 1st; images from files in `ai-chat/images/{user}/{Y-m}` on the public disk.

## Gotchas

- Message ids are UUIDv7 (time-ordered): order transcripts by `id`.
- A rename must not touch `updated_at`, which orders the session list (`GenerateConversationTitle` sets `timestamps = false`).
- Titles need a queue worker; restart it after changing the job.
- Every button inside the message form other than Send needs `type="button"`: the default is submit, which sent the text and stopped dictation.
- The page body must not remount when a new chat moves onto its URL: core's `PageTransition` is keyed on the page component, not the URL.
- `AiChatSettings` properties carry no `@var` array shapes: spatie/laravel-settings parses them for casts.

## Testing

```bash
php artisan test --compact modules/ai-chat/tests   # PHPUnit
npx vitest run modules/ai-chat                     # lib unit tests
```
