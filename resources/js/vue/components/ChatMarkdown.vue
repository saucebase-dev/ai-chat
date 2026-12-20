<script setup lang="ts">
import { Markdown } from 'vue-stream-markdown';
import { isOwnLink } from '../../lib/links';
import ChatCodeBlock from './ChatCodeBlock.vue';

/** A reply's text as Markdown, as it streams; code blocks are ours (highlight, copy, panel). */
defineProps<{ content: string }>();

const renderers = { code: ChatCodeBlock };
// The library asks before opening a link; not for the app's own pages.
const links = { isTrusted: (url: string) => isOwnLink(url) };
</script>

<template>
    <!-- Animation off: per-word transitions cost seconds of layout on long replies. -->
    <Markdown
        :content="content"
        :enable-animate="false"
        :node-renderers="renderers"
        :link-options="links"
        class="[&>*:first-child]:mt-0! [&>*:last-child]:mb-0!"
    />
</template>

<style>
/* In Tailwind's components layer: its utilities (our code blocks' padding) beat the library's reset. */
@import 'vue-stream-markdown/index.css' layer(components);
</style>
