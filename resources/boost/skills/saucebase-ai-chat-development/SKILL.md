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
| Sidebar list | `src/Sessions.php` (pinned + newest, Show more) |
| Limits | `src/Usage.php`, `routes/capabilities.php` |
| Admin | `src/Settings/AiChatSettings.php`, `src/Filament/Pages/AiChatSettings.php`, `src/Filament/Resources/Conversations/` |
| Jobs | `src/Jobs/GenerateConversationTitle.php` |
| Test mode | `src/Ai/Demo/` (`Demos`, `DemoProvider`, `DemoGateway`), demos in `resources/demos/*.json` |
| Page | Vue and React mirror each other, same names and test ids: `resources/js/{vue,react}/pages/Index`, `components/ChatMessage.vue`, `ChatSteps.vue`, `ChatSessions.vue` (date groups, search, rename, delete), `ChatPanel.vue` (the list's own sidebar), `ChatScrollButton.vue`, `ChatInputBar.vue` (the strip above the box, `ChatInput`'s `top` slot), `ChatUsageBar.vue`, `WebMcpMenuItem.vue` |
| Browser lib | `resources/js/lib/tools.ts` (step labels, images), `sessions.ts` (date groups), `dictation.ts`, `chatTools.ts` + `webmcp.ts` (WebMCP). Plain TypeScript, shared by both stacks: no `vue` or `react` imports here |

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
- A reply that fails after its first step is stored by laravel/ai with the `failed` status; `forgetFailedTurn()` deletes it and its question, so it costs no monthly message. Read tool calls from a message's `steps` (or its read-only `tool_results`), never from columns of their own.
- A chat opens on its newest 50 messages (`AiChatController::MESSAGES_PER_PAGE`, `hasOlder`). Older pages come from `GET chat/{id}/history?before=<message id>` when the marker above the messages scrolls into view, and go before the ones shown. The marker sits outside `MessageScrollerContent`: the scroller treats each of its children as a message, and keeps the view in place on a prepend by its first one.
- Steps are built on `trace`, like shadcn-vue's Reasoning: a thought is a plain "Thinking…" line until its first words, then a closed line that opens onto it, rendered as markdown (models write bold and headings). Closed while streaming too: a thought that opened, grew and closed again moved the reply under the reader and pulled the view back. Until a reply shows anything, `ChatMessage` renders that same line (`showsNothing()`), and before the reply exists the page renders an empty `ChatMessage` in its place: the line never moves when the thought takes over. The `thinking` demo has a long thought.
- Scrolling, as in ChatGPT minus the blank screen: a chat opens at the end, and a new question takes the view there once (`ChatScrollButton`, by the question count); nothing else moves it. No `auto-scroll` (chasing the reply moved the text from under the reader) and no `scroll-anchor` (holding the question at the top took a spacer up to a screen tall, which, shrinking, yanked the view). Instead a fixed `pb-48` under the messages, and while the end is out of view the button over it shows dots while a reply streams, an arrow after.
- The page reloads `initialMessages` on back/forward (Inertia's `navigate` event, type `history`): history keeps each page's first props.

## Test mode

`AI_CHAT_TEST_MODE=true` swaps every provider call for the demo provider; refused in production. Test mode offers the demos as the picker's models (`Demo: Steps`…), and titles and images use the demo provider too, so nothing reaches a paid API. The real agent, tools, storage and stream all run. Tests that need a real provider set `config(['ai-chat.test_mode' => false])` in `setUp()`, so a local `.env` can't change them.

Each demo is a file, `resources/demos/<name>.json`: `description`, `messages` (a short conversation in the AI SDK's UI message shape: `text`, `reasoning`, `tool-<name>`, `source-url` parts) and an optional `error` (the provider message a failed reply ends on). `DemoGateway` plays the last assistant message one model step at a time: a step ends after each run of tool calls, laravel/ai runs the real tools (their output in the file is for Storybook only), and the next step follows. Images are drawn by the demo provider (a PNG from the prompt). A call to a tool that doesn't exist fails that call only (`#[RepairToolCalls]` on `ChatAgent`). Adding a demo is adding a file; Storybook stories can import the same files.

`Demos::provider()` registers the provider with laravel/ai on first use, never at boot: the admin's provider list reads every configured provider.

## Sessions

`PATCH chat/{id}` renames (sets `renamed_at`, so `GenerateConversationTitle` leaves it alone; `updated_at` untouched) or pins (`pinned: bool` sets or clears `pinned_at`; pinned chats lead the list under Pinned, `groupSessions()`), `DELETE chat/{id}` removes the chat and its messages and returns to the open chat, or to a new one when that was the one deleted. `chat.sessions` is `{data, has_more}`: every pinned chat and the newest 50 others (`Sessions::PER_PAGE`), each with `updated_at` for the date groups. Show more (`POST chat/sessions/more`) raises the count for the rest of the login session, so every reload of the shared list (a message, a rename, another page) returns the same list and nothing is kept in the browser.

## Where the list lives

`ai-chat.sessions` (config, shared as `chat.sessions_in`):

- `page` (default): the app sidebar gets a "Chat" item (`routes/navigation.php`, `active` on every `ai-chat.*` route) and starts collapsed to its icons on the chat (AppLayout's `collapseSidebar`, not saved over the reader's choice). The list, search and WebMCP sit in `ChatPanel`, a nested `SidebarProvider` with a static `Sidebar`, resizable with core's `SidebarResizer` (width in `ai-chat:panel-width`). On phones a "Chats" button opens it in a sheet. `chat.sessions` is shared only on the chat routes; other pages skip the query.
- `sidebar`: a chat-first app (the chat template sets it at boot). `app.ts` renders the list and WebMCP in the app sidebar slots on every page, with no item and no panel; the app sidebar itself is resizable on the chat.

Search: `GET chat/sessions/search?q=` (`Sessions::search()`), the user's chats by title, newest 20, `LOWER(title) LIKE ? ESCAPE '!'`: case-insensitive on MySQL and Postgres; SQLite's `LOWER()` folds ASCII only, so there "École" and "école" differ. The box replaces the date groups while it has text.

## WebMCP

Beta: off until an admin turns it on (`AiChatSettings::$webmcp_enabled`, the page's `webmcp` prop). The page then registers its tools with `registerWebMcpTools()`; `offeredTools()` lists them (`onOfferedToolsChange()` to follow: React's `useSyncExternalStore`, a ref in Vue) for the sidebar's WebMCP panel (`dashboard::sidebar.end`), also in browsers without WebMCP, where it shows the steps to turn it on.

## Limits

`ai_chat_messages` and `ai_chat_images` are billing limits. The chat page's `usage` prop (`used`, `limit`, `upgrade_url` when billing has `billing.plans`; null without a limit) feeds `ChatUsageBar` in the box's `top` slot: nothing below 80% (`lib/usage.ts`), a muted "You've used 40 of 50" bar from there (✕ hides it until next month, `localStorage` `ai-chat:usage-dismissed`), an orange one at the limit, which stays, and Send is disabled. The page counts a message as it is sent (optimistic); each reload of `usage` (with the chat list after a reply, or on an error) replaces it with the server's count. A key none of the owner's plans declares is unlimited (billing would read it as 0). Messages are counted from stored user messages since the 1st; images from files in `ai-chat/images/{user}/{Y-m}` on the public disk.

**Whose plan, whose count.** The limit is read from whoever pays for the user: `Usage::owner()`, billing's `BillingOwners::for($user)`. That is the user by default, and the current workspace with tenancy's `bill-tenants` patch, where a member's own plans count for nothing. `AboutMyAccount` reports that same owner's plan. What is used is counted per user, never pooled: a workspace plan of 50 messages gives each member 50 (chats belong to a user, not to a workspace, so there is nothing to count a workspace by). Three cases, in `Usage::limit()`:

- no billing module: unlimited;
- billing, and nobody pays for the user (the resolver returns null, e.g. no current workspace): 0, the chat and images are refused;
- an owner: its plans' limit, or unlimited when none declares the key.

Never read `$user->planLimit()` or `$user->entitlements()` here: go through `Usage`. Tests register their own resolver (`UsageLimitsTest::workspaceOf()`, on billing's `TestWorkspace`) and otherwise forget the app's (`forgetInstance(BillingOwners::class)`), so they pass in a workspace-billed app too.

## Gotchas

- Message ids are UUIDv7 (time-ordered): order transcripts by `id`.
- A rename must not touch `updated_at`, which orders the session list (`GenerateConversationTitle` sets `timestamps = false`).
- Titles need a queue worker; restart it after changing the job.
- Every button inside the message form other than Send needs `type="button"`: the default is submit, which sent the text and stopped dictation.
- The page body must not remount when a new chat moves onto its URL: core's `PageTransition` is keyed on the page component, not the URL.
- A reka tooltip never wraps a menu trigger (the chat's `…`): poppers find their root by inject, so the menu would anchor nowhere and open off-screen. The tooltip's trigger goes inside the button.
- `ui/message-scroller/useMessageScroller.ts` is patched (`markHandled`): anchors already in a loaded transcript or a prepended page count as handled. Upstream, the first swap that kept the child count took the transcript's first question for a new one and scrolled to the top. Keep the patch when updating the component.
- Messages are `content-visibility: auto`, sized at a 10rem estimate until laid out. A message arriving in the session starts `visible` and joins them two frames later (`settled` in `Index.vue`), once the browser has its real size: at the estimate, the scroller placed a new question 118px off and the view dropped, then jumped back when the reply ended. Loaded messages (the page's, older pages) are settled from the start.
- The message box is opaque in dark mode too (`InputGroup`'s own `dark:bg-input/30` is see-through): a top bar runs under its edge.
- React renders Markdown with Streamdown, whose own elements carry Tailwind classes from its dist files, which the app doesn't scan (`@source` covers modules, not `node_modules`). `ChatMarkdown.tsx` gives every element it uses its own classes, vue-stream-markdown's values so replies match Vue, and drops Streamdown's `node` prop (`domProps()`), which would land in the HTML; `inlineCode` set makes `code` receive fenced blocks only (Streamdown's `pre` marks them, so leave `pre` alone). Vue's tables have a copy/download/fullscreen bar; React's have none yet.
- React's `ChatScrollButton` scrolls to the end when the last question's id changes, not the count: older pages prepended above raised the count and slid the view off them.
- The two stacks' UI kits differ in defaults; match Vue by hand: React's model `SelectContent` takes `position="popper"` (Radix defaults to item-aligned, a short scrolling list), and its phone sheet `preventDefault`s `onOpenAutoFocus` (Radix skips links and focuses the search box, bringing up a phone's keyboard). The React highlighter's languages mirror Vue's `ui/code-block/highlighter.ts`.
- A `SidebarMenuButton` tooltip opens on focus even when hidden (expanded, or on a phone) and takes the first Escape: in Vue's phone sheet Escape closed an invisible tooltip, not the sheet. `ChatSessions` gives New chat a tooltip only when collapsed to icons.
- React's page: the SDK's `onFinish`/`onError` are made with the first render, so they only record the event in state; effects act on it with current values.
- The panel's resize handle reads "Resize sidebar" in React (core's React `SidebarResizer` takes no label); Vue's falls through "Resize chat list".
- A vue-stream-markdown node renderer (`ChatCodeBlock`) sets `inheritAttrs: false`: the library passes it `parentNode`, `markdownParser` and more, which would land on its root element, and `parentNode` warns on every streamed chunk.
- `AiChatSettings` properties carry no `@var` array shapes: spatie/laravel-settings parses them for casts.

## Testing

```bash
php artisan test --compact modules/ai-chat/tests   # PHPUnit
npx vitest run modules/ai-chat                     # lib unit tests
npx playwright test modules/ai-chat/tests/e2e --project="@ai-chat*"   # E2E
```

E2E specs turn test mode on per test (`laravel.config('ai-chat.test_mode', true)` in `beforeEach`, as themes does), so no key is needed in CI or locally.

They also run inside the chat template, which puts the list in the app sidebar (`sessions=sidebar`) and seeds a Free plan of 50 messages a month. A spec about the panel sets `laravel.config('ai-chat.sessions', 'page')` too; one that sends many messages makes room with `limitMessages()`, and the limits specs count from the limit it returns, not a fixed number.
