## AI Chat module

`modules/ai-chat` (namespace `Modules\AiChat`) owns the streaming AI chat at `/chat`: conversations (laravel/ai's `agent_conversations` tables), the agent and its tools, monthly plan limits, the admin settings and conversation viewer, and the page's WebMCP tools.

- Resolve every client-sent conversation id through `AiChatController::ownedConversation()`: laravel/ai's `continue()` checks no ownership.
- A tool acts on the user the agent was built with (`new ChatAgent($request->user())`), never on an id the model passes.
- The browser may pick only a model listed in `AiChatSettings::$models`.

Activate the `saucebase-ai-chat-development` skill before changing this module.
