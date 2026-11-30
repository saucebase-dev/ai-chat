<script setup lang="ts">
import { Button } from './ui/button';
import {
    CodeBlock,
    CodeBlockActions,
    CodeBlockContent,
    CodeBlockCopyButton,
    CodeBlockHeader,
    CodeBlockLine,
    CodeBlockTitle,
    CodeBlockToken,
    useHighlightedCode,
} from './ui/code-block';
import type { Artifact } from './artifact';
import IconClose from '~icons/heroicons/x-mark';
import IconDownload from '~icons/heroicons/arrow-down-tray';

/**
 * A long code block or an image, opened beside the chat: a column on wide
 * screens, the whole screen on phones.
 */
const props = defineProps<{ artifact: Artifact }>();

defineEmits<{ close: [] }>();

const lines = useHighlightedCode(
    () => (props.artifact.kind === 'code' ? props.artifact.code : ''),
    () => (props.artifact.kind === 'code' ? props.artifact.language : 'text'),
);
</script>

<template>
    <aside
        class="bg-background fixed inset-0 z-50 flex min-h-0 flex-col lg:static lg:z-auto lg:w-[45%] lg:border-l"
        :aria-label="$t('Artifact')"
        data-testid="chat-artifact"
    >
        <header class="flex items-center gap-2 border-b px-4 py-2">
            <h2 class="min-w-0 flex-1 truncate text-sm font-medium">{{ artifact.title }}</h2>
            <Button
                v-if="artifact.kind === 'image'"
                as="a"
                :href="artifact.url"
                download
                variant="ghost"
                size="icon-sm"
                :aria-label="$t('Download image')"
            >
                <IconDownload />
            </Button>
            <Button variant="ghost" size="icon-sm" :aria-label="$t('Close')" data-testid="chat-artifact-close" @click="$emit('close')">
                <IconClose />
            </Button>
        </header>

        <div class="min-h-0 flex-1 overflow-auto p-4">
            <CodeBlock v-if="artifact.kind === 'code'" class="h-full">
                <CodeBlockHeader>
                    <CodeBlockTitle>{{ artifact.language }}</CodeBlockTitle>
                    <CodeBlockActions>
                        <CodeBlockCopyButton :value="artifact.code" :aria-label="$t('Copy code')" />
                    </CodeBlockActions>
                </CodeBlockHeader>
                <CodeBlockContent line-numbers class="min-h-0 flex-1">
                    <CodeBlockLine v-for="(line, index) in lines" :key="index">
                        <CodeBlockToken v-for="(token, t) in line" :key="t" :token="token" />
                    </CodeBlockLine>
                </CodeBlockContent>
            </CodeBlock>
            <img v-else :src="artifact.url" :alt="artifact.title" class="mx-auto max-h-full rounded-lg" />
        </div>
    </aside>
</template>
