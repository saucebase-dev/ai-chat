import { registerGlobalComponent } from '@saucebase/vue/lib/globalComponents';
import { registerIcon } from '@saucebase/vue/lib/navigation';
import IconChat from '~icons/heroicons/chat-bubble-left-right';
import ChatSessions from './components/ChatSessions.vue';

/**
 * Called before the first render, on the server too.
 */
export function setup() {
    registerIcon('ai-chat', IconChat);

    // New chat and the history, in the app sidebar between the nav and the bottom links.
    registerGlobalComponent('dashboard::sidebar.content', ChatSessions);
}
