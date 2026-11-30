<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import {
    SidebarGroup,
    SidebarGroupContent,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useClipboard } from '@vueuse/core';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, onMounted, shallowRef } from 'vue';
import IconBot from '~icons/lucide/bot';
import IconBotOff from '~icons/lucide/bot-off';
import IconCheck from '~icons/lucide/check';
import IconCopy from '~icons/lucide/copy';
import IconEye from '~icons/lucide/eye';
import IconPencil from '~icons/lucide/pencil';
import { offeredTools as currentTools, onOfferedToolsChange, webMcpSupported } from '../../lib/webmcp';
import { Button } from './ui/button';

/**
 * What the visitor's own browser agent can do on this page (core's
 * `dashboard::sidebar.end`). Shown only while a page offers tools; without
 * WebMCP in the browser it lists them anyway, with the steps to turn it on.
 */
// The lib is plain JavaScript (React reads it too): a ref follows it while this is mounted.
const offeredTools = shallowRef(currentTools());
let stopListening = () => {};
onMounted(() => {
    offeredTools.value = currentTools();
    stopListening = onOfferedToolsChange(() => (offeredTools.value = currentTools()));
});
onBeforeUnmount(() => stopListening());

const label = computed(() => (webMcpSupported ? 'WebMCP tools' : 'WebMCP is available'));
const icon = computed(() => (webMcpSupported ? IconBot : IconBotOff));

const prompt = computed(() => trans("Open :url. Discover and use this page's WebMCP tools to help me", { url: route('ai-chat.index') }));
const { copy, copied } = useClipboard({ copiedDuring: 2000 });
</script>

<template>
    <SidebarGroup v-if="offeredTools.length" data-testid="webmcp-menu">
        <SidebarGroupContent>
            <SidebarMenu>
                <SidebarMenuItem>
                    <Dialog>
                        <DialogTrigger as-child>
                            <SidebarMenuButton :tooltip="$t(label)" data-testid="webmcp-trigger">
                                <component :is="icon" />
                                <span>{{ $t(label) }}</span>
                            </SidebarMenuButton>
                        </DialogTrigger>

                        <SidebarMenuBadge>
                            <Badge v-if="webMcpSupported" variant="secondary" class="font-mono text-[10px]" data-testid="webmcp-count">
                                {{ offeredTools.length }}
                            </Badge>
                            <Badge v-else variant="outline" class="text-[10px] font-medium text-orange-500">{{ $t('Off') }}</Badge>
                        </SidebarMenuBadge>

                        <DialogContent class="sm:max-w-lg" data-testid="webmcp-panel">
                            <DialogHeader class="-mx-6 border-b px-6 pb-4">
                                <DialogTitle class="flex items-center gap-2">
                                    <component :is="icon" class="size-4" />
                                    {{ $t('WebMCP') }}
                                    <Badge variant="secondary" class="font-mono text-xs">{{ offeredTools.length }}</Badge>
                                </DialogTitle>
                                <DialogDescription>
                                    {{
                                        webMcpSupported
                                            ? $t('Your AI agent can call any of these directly, as you.')
                                            : $t('Your own AI agent could operate this page. Two steps to enable it:')
                                    }}
                                </DialogDescription>
                            </DialogHeader>

                            <!-- chrome:// URLs can't be linked from a page, so they are shown to copy. -->
                            <ol
                                v-if="!webMcpSupported"
                                class="text-muted-foreground -mx-6 list-decimal space-y-2 border-b px-6 pb-4 pl-10 text-xs"
                                data-testid="webmcp-setup"
                            >
                                <li>
                                    <code class="bg-muted text-foreground rounded px-1 py-0.5 select-all"
                                        >chrome://flags/#enable-webmcp-testing</code
                                    >
                                    → {{ $t('Enabled') }} → {{ $t('Relaunch') }}
                                </li>
                                <li>
                                    <code class="bg-muted text-foreground rounded px-1 py-0.5 select-all"
                                        >chrome://inspect/#remote-debugging</code
                                    >
                                    → {{ $t('allow remote debugging') }}
                                </li>
                            </ol>

                            <section class="bg-muted/40 -mx-6 -my-4 border-b px-6 py-4">
                                <div class="mb-2 flex items-center justify-between gap-3">
                                    <p class="text-sm font-medium">{{ $t('Prompt for your agent') }}</p>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="xs"
                                        aria-live="polite"
                                        data-testid="webmcp-copy-prompt"
                                        @click="copy(prompt)"
                                    >
                                        <IconCheck v-if="copied" class="text-emerald-600 dark:text-emerald-400" />
                                        <IconCopy v-else />
                                        {{ copied ? $t('Copied') : $t('Copy') }}
                                    </Button>
                                </div>
                                <p class="text-muted-foreground text-xs leading-relaxed break-words" data-testid="webmcp-prompt">
                                    {{ prompt }}
                                </p>
                            </section>

                            <ul class="divide-border/70 -mx-6 max-h-80 min-h-0 divide-y overflow-y-auto px-6 py-2">
                                <li v-for="tool in offeredTools" :key="tool.name" class="py-2" :data-testid="`webmcp-tool-${tool.name}`">
                                    <div class="flex items-center gap-2">
                                        <component
                                            :is="tool.readOnly ? IconEye : IconPencil"
                                            class="text-muted-foreground size-3.5 shrink-0"
                                            :aria-label="tool.readOnly ? $t('Reads only') : $t('Changes something')"
                                        />
                                        <code class="text-xs font-medium">{{ tool.name }}</code>
                                    </div>
                                    <p class="text-muted-foreground mt-0.5 ml-5.5 text-xs">{{ tool.description }}</p>
                                </li>
                            </ul>
                        </DialogContent>
                    </Dialog>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarGroupContent>
    </SidebarGroup>
</template>
