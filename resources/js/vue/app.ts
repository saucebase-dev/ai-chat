import { registerGlobalComponent } from '@saucebase/vue/lib/globalComponents';
import ChatSessions from './components/ChatSessions.vue';
import WebMcpMenuItem from './components/WebMcpMenuItem.vue';

/**
 * Called before the first render, on the server too.
 */
export function setup() {
    // New chat and the history, in the app sidebar between the nav and the bottom links.
    registerGlobalComponent('dashboard::sidebar.content', ChatSessions);
    // What the visitor's browser agent can do here, while a page offers WebMCP tools.
    registerGlobalComponent('dashboard::sidebar.end', WebMcpMenuItem);
}
