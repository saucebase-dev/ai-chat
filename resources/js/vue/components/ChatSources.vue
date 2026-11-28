<script setup lang="ts">
import { HoverCard, HoverCardContent, HoverCardTrigger } from './ui/hover-card';
import type { Source } from '../../lib/tools';
import IconLink from '~icons/heroicons/link';

/** The links a reply cited, under it: a chip each, the full title and address on hover. */
defineProps<{ sources: Source[] }>();

const host = (url: string) => new URL(url).hostname.replace(/^www\./, '');
</script>

<template>
    <div v-if="sources.length" class="flex flex-wrap items-center gap-1.5" data-testid="chat-sources">
        <span class="text-muted-foreground text-xs">{{ $t('Sources') }}</span>
        <HoverCard v-for="(source, index) in sources" :key="source.url" :open-delay="200">
            <HoverCardTrigger as-child>
                <a
                    :href="source.url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="bg-muted text-muted-foreground hover:text-foreground inline-flex max-w-48 items-center gap-1 rounded-full px-2 py-0.5 text-xs transition-colors"
                    data-testid="chat-source"
                >
                    <span class="tabular-nums">{{ index + 1 }}</span>
                    <span class="truncate">{{ host(source.url) }}</span>
                </a>
            </HoverCardTrigger>
            <HoverCardContent class="w-72 text-sm">
                <p class="font-medium">{{ source.title }}</p>
                <p class="text-muted-foreground mt-1 flex items-center gap-1 truncate text-xs">
                    <IconLink class="size-3 shrink-0" />
                    <span class="truncate">{{ source.url }}</span>
                </p>
            </HoverCardContent>
        </HoverCard>
    </div>
</template>
