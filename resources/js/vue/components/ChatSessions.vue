<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Link } from '@inertiajs/vue3';
import IconPlus from '~icons/heroicons/plus';

export interface ChatSession {
    id: string;
    title: string;
}

defineProps<{
    sessions: ChatSession[];
    activeId?: string | null;
}>();
</script>

<template>
    <nav class="flex h-full flex-col gap-2 p-3" :aria-label="$t('Chats')" data-testid="chat-sessions">
        <Button variant="outline" class="justify-start" as-child>
            <Link :href="route('ai-chat.index')" data-testid="new-chat">
                <IconPlus class="size-4" />
                {{ $t('New chat') }}
            </Link>
        </Button>

        <p v-if="sessions.length === 0" class="text-muted-foreground px-2 py-4 text-sm">
            {{ $t('Your chats will show up here.') }}
        </p>

        <ul v-else class="flex min-h-0 flex-1 flex-col gap-0.5 overflow-y-auto">
            <li v-for="session in sessions" :key="session.id">
                <Link
                    :href="route('ai-chat.show', session.id)"
                    :data-testid="`chat-session-${session.id}`"
                    :aria-current="session.id === activeId ? 'page' : undefined"
                    class="hover:bg-accent aria-[current=page]:bg-accent block truncate rounded-md px-2 py-1.5 text-sm"
                >
                    {{ session.title }}
                </Link>
            </li>
        </ul>
    </nav>
</template>
