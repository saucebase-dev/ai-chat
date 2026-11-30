import { usePage } from '@inertiajs/react';
import { registerGlobalComponent } from '@saucebase/react/lib/globalComponents';
import { registerIcon } from '@saucebase/react/lib/navigation';
import type { ComponentType } from 'react';
import IconChat from '~icons/heroicons/chat-bubble-left-right';
import { ChatSessions } from './components/ChatSessions';
import { WebMcpMenuItem } from './components/WebMcpMenuItem';

/** Only while the list lives in the app sidebar (`ai-chat.sessions` = sidebar); else the chat's own panel holds it. */
function inAppSidebar(Component: ComponentType): ComponentType {
    return function InAppSidebar() {
        const page = usePage();
        const where = (page.props.chat as { sessions_in?: string } | undefined)
            ?.sessions_in;

        return where === 'sidebar' ? <Component /> : null;
    };
}

const SidebarSessions = inAppSidebar(ChatSessions);
const SidebarWebMcp = inAppSidebar(WebMcpMenuItem);

/**
 * Called before the first render, on the server too.
 */
export function setup() {
    // The "Chat" item (routes/navigation.php), with the list on the chat page.
    registerIcon('chat', IconChat);
    // New chat and the history, in the app sidebar between the nav and the bottom links.
    registerGlobalComponent('dashboard::sidebar.content', SidebarSessions);
    // What the visitor's browser agent can do here, while a page offers WebMCP tools.
    registerGlobalComponent('dashboard::sidebar.end', SidebarWebMcp);
}
