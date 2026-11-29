<script setup lang="ts">
import { computed, inject } from 'vue';
import IconExpand from '~icons/heroicons/arrows-pointing-out';
import { ARTIFACT_MIN_LINES, openArtifactKey } from './artifact';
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
import { Button } from './ui/button';

/**
 * A fenced code block in a reply, highlighted as it streams, with copy; a long
 * one also opens in the side panel. The markdown renderer passes its node.
 */
const props = defineProps<{
    node: { lang?: string | null; value: string };
}>();

// The renderer also passes markdownParser, nodeRenderers, deep and parentNode; falling
// through to the div, they land as attributes, and parentNode (a read-only DOM getter) warns.
defineOptions({ inheritAttrs: false });

const language = computed(() => props.node.lang || 'text');
const lines = useHighlightedCode(() => props.node.value, language);
const openArtifact = inject(openArtifactKey, null);
const long = computed(() => props.node.value.split('\n').length >= ARTIFACT_MIN_LINES);
</script>

<template>
    <CodeBlock class="not-prose my-3" data-testid="chat-code">
        <CodeBlockHeader>
            <CodeBlockTitle>{{ language }}</CodeBlockTitle>
            <CodeBlockActions>
                <Button
                    v-if="openArtifact && long"
                    variant="ghost"
                    size="icon-xs"
                    :aria-label="$t('Open in panel')"
                    data-testid="chat-code-open"
                    @click="openArtifact({ kind: 'code', title: language, language, code: node.value })"
                >
                    <IconExpand />
                </Button>
                <CodeBlockCopyButton :value="node.value" :aria-label="$t('Copy code')" />
            </CodeBlockActions>
        </CodeBlockHeader>
        <CodeBlockContent :class="long && openArtifact ? 'max-h-96' : undefined">
            <CodeBlockLine v-for="(line, index) in lines" :key="index">
                <CodeBlockToken v-for="(token, t) in line" :key="t" :token="token" />
            </CodeBlockLine>
        </CodeBlockContent>
    </CodeBlock>
</template>
