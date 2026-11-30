<script setup lang="ts">
import { inject } from 'vue';
import IconDownload from '~icons/heroicons/arrow-down-tray';
import IconExpand from '~icons/heroicons/arrows-pointing-out';
import { openArtifactKey } from './artifact';
import { Button } from './ui/button';
import type { GeneratedImage } from '../../lib/tools';

/** An image the assistant made: opens large in the side panel, or downloads. */
defineProps<{ image: GeneratedImage }>();

const openArtifact = inject(openArtifactKey, null);
</script>

<template>
    <figure class="group/image relative w-fit max-w-sm overflow-hidden rounded-xl border" data-testid="chat-image-card">
        <button
            type="button"
            class="block cursor-zoom-in"
            :aria-label="$t('Open image')"
            :disabled="!openArtifact"
            @click="openArtifact?.({ kind: 'image', title: image.prompt, url: image.url })"
        >
            <img :src="image.url" :alt="image.prompt" class="block" loading="lazy" data-testid="chat-image" />
        </button>
        <div
            class="absolute top-2 right-2 flex gap-1 opacity-0 transition-opacity group-focus-within/image:opacity-100 group-hover/image:opacity-100"
        >
            <Button
                v-if="openArtifact"
                variant="secondary"
                size="icon-xs"
                :aria-label="$t('Open image')"
                @click="openArtifact({ kind: 'image', title: image.prompt, url: image.url })"
            >
                <IconExpand />
            </Button>
            <Button as="a" :href="image.url" download variant="secondary" size="icon-xs" :aria-label="$t('Download image')">
                <IconDownload />
            </Button>
        </div>
        <figcaption v-if="image.prompt" class="text-muted-foreground border-t px-3 py-2 text-xs">{{ image.prompt }}</figcaption>
    </figure>
</template>
