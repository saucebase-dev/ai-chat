---
name: saucebase-ai-chat-development
description: Work on the Ai Chat module (modules/ai-chat). Use when changing its routes, models, pages, or tests.
---

# Ai Chat Module

Paths are relative to `modules/ai-chat/` unless they say otherwise. Commands run from the application root.

## Key Files

| Layer | Files |
|-------|-------|
| Provider | `AiChatServiceProvider` |
| Controller | `AiChatController` |
| Filament | `AiChatPlugin` |

## Testing

```bash
php artisan test --testsuite=Modules --filter='^Modules\\AiChat\\Tests'  # PHPUnit
npx playwright test --project="@ai-chat*"                               # E2E
```
