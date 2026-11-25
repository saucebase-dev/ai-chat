import { registerIcon } from '@saucebase/vue/lib/navigation';
import IconChat from '~icons/heroicons/chat-bubble-left-right';

/**
 * Called before the first render, on the server too.
 */
export function setup() {
    registerIcon('ai-chat', IconChat);
}
