import { usePage } from '@inertiajs/vue3';
import { registerGlobalComponent } from '@saucebase/vue/lib/globalComponents';
import { registerIcon } from '@saucebase/vue/lib/navigation';
import { type Component, defineComponent, h } from 'vue';
import IconChat from '~icons/heroicons/chat-bubble-left-right';
import ChatSessions from './components/ChatSessions.vue';
import WebMcpMenuItem from './components/WebMcpMenuItem.vue';

/** Only while the list lives in the app sidebar (`ai-chat.sessions` = sidebar); else the chat's own panel holds it. */
function inAppSidebar(component: Component): Component {
    return defineComponent({
        setup() {
            const page = usePage();

            return () => ((page.props.chat as { sessions_in?: string } | undefined)?.sessions_in === 'sidebar' ? h(component) : null);
        },
    });
}

/**
 * Called before the first render, on the server too.
 */
export function setup() {
    // The "Chat" item (routes/navigation.php), with the list on the chat page.
    registerIcon('chat', IconChat);
    // New chat and the history, in the app sidebar between the nav and the bottom links.
    registerGlobalComponent('dashboard::sidebar.content', inAppSidebar(ChatSessions));
    // What the visitor's browser agent can do here, while a page offers WebMCP tools.
    registerGlobalComponent('dashboard::sidebar.end', inAppSidebar(WebMcpMenuItem));
}
