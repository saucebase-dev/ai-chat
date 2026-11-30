<script setup lang="ts">
import { Markdown } from 'vue-stream-markdown';
import ChatCodeBlock from './ChatCodeBlock.vue';

/** A reply's text as Markdown, as it streams; code blocks are ours (highlight, copy, panel). */
defineProps<{ content: string }>();

const renderers = { code: ChatCodeBlock };
</script>

<template>
    <!-- Animation off: per-word transitions cost seconds of layout on long replies. -->
    <Markdown
        :content="content"
        :enable-animate="false"
        :node-renderers="renderers"
        class="[&>*:first-child]:mt-0! [&>*:last-child]:mb-0!"
    />
</template>

<style>
/* In Tailwind's components layer: its utilities (our code blocks' padding) beat the library's reset. */
@import 'vue-stream-markdown/index.css' layer(components);
</style>
