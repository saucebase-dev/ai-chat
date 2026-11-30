import { Badge } from '@/components/ui/badge';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    SidebarGroup,
    SidebarGroupContent,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useT } from '@saucebase/react/i18n';
import { useEffect, useState, useSyncExternalStore } from 'react';
import IconBot from '~icons/lucide/bot';
import IconBotOff from '~icons/lucide/bot-off';
import IconCheck from '~icons/lucide/check';
import IconCopy from '~icons/lucide/copy';
import IconEye from '~icons/lucide/eye';
import IconPencil from '~icons/lucide/pencil';
import {
    offeredTools,
    onOfferedToolsChange,
    webMcpSupported,
    type WebMcpTool,
} from '../../lib/webmcp';
import { Button } from './ui/button';

// The server offers no tools: one list, so React reads the same snapshot every time.
const NONE: WebMcpTool[] = [];

/**
 * What the visitor's own browser agent can do on this page (core's
 * `dashboard::sidebar.end`). Shown only while a page offers tools; without WebMCP in the
 * browser it lists them anyway, with the steps to turn it on.
 */
export function WebMcpMenuItem() {
    const t = useT();
    const tools = useSyncExternalStore(
        onOfferedToolsChange,
        offeredTools,
        () => NONE,
    );
    const [copied, setCopied] = useState(false);

    useEffect(() => {
        if (!copied) {
            return;
        }

        const timer = setTimeout(() => setCopied(false), 2000);

        return () => clearTimeout(timer);
    }, [copied]);

    if (!tools.length) {
        return null;
    }

    const label = webMcpSupported ? 'WebMCP tools' : 'WebMCP is available';
    const Icon = webMcpSupported ? IconBot : IconBotOff;
    const prompt = t(
        "Open :url. Discover and use this page's WebMCP tools to help me",
        {
            url: route('ai-chat.index'),
        },
    );

    return (
        <SidebarGroup data-testid="webmcp-menu">
            <SidebarGroupContent>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <Dialog>
                            <DialogTrigger asChild>
                                <SidebarMenuButton
                                    tooltip={t(label)}
                                    data-testid="webmcp-trigger"
                                >
                                    <Icon />
                                    <span>{t(label)}</span>
                                </SidebarMenuButton>
                            </DialogTrigger>

                            <SidebarMenuBadge>
                                {webMcpSupported ? (
                                    <Badge
                                        variant="secondary"
                                        className="font-mono text-[10px]"
                                        data-testid="webmcp-count"
                                    >
                                        {tools.length}
                                    </Badge>
                                ) : (
                                    <Badge
                                        variant="outline"
                                        className="text-[10px] font-medium text-orange-500"
                                    >
                                        {t('Off')}
                                    </Badge>
                                )}
                            </SidebarMenuBadge>

                            <DialogContent
                                className="sm:max-w-lg"
                                data-testid="webmcp-panel"
                            >
                                <DialogHeader className="-mx-6 border-b px-6 pb-4">
                                    <DialogTitle className="flex items-center gap-2">
                                        <Icon className="size-4" />
                                        {t('WebMCP')}
                                        <Badge
                                            variant="secondary"
                                            className="font-mono text-xs"
                                        >
                                            {tools.length}
                                        </Badge>
                                    </DialogTitle>
                                    <DialogDescription>
                                        {webMcpSupported
                                            ? t(
                                                  'Your AI agent can call any of these directly, as you.',
                                              )
                                            : t(
                                                  'Your own AI agent could operate this page. Two steps to enable it:',
                                              )}
                                    </DialogDescription>
                                </DialogHeader>

                                {/* chrome:// URLs can't be linked from a page, so they are shown to copy. */}
                                {!webMcpSupported && (
                                    <ol
                                        className="text-muted-foreground -mx-6 list-decimal space-y-2 border-b px-6 pb-4 pl-10 text-xs"
                                        data-testid="webmcp-setup"
                                    >
                                        <li>
                                            <code className="bg-muted text-foreground rounded px-1 py-0.5 select-all">
                                                chrome://flags/#enable-webmcp-testing
                                            </code>{' '}
                                            → {t('Enabled')} → {t('Relaunch')}
                                        </li>
                                        <li>
                                            <code className="bg-muted text-foreground rounded px-1 py-0.5 select-all">
                                                chrome://inspect/#remote-debugging
                                            </code>{' '}
                                            → {t('allow remote debugging')}
                                        </li>
                                    </ol>
                                )}

                                <section className="bg-muted/40 -mx-6 -my-4 border-b px-6 py-4">
                                    <div className="mb-2 flex items-center justify-between gap-3">
                                        <p className="text-sm font-medium">
                                            {t('Prompt for your agent')}
                                        </p>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="xs"
                                            aria-live="polite"
                                            data-testid="webmcp-copy-prompt"
                                            onClick={() =>
                                                navigator.clipboard
                                                    .writeText(prompt)
                                                    .then(() => setCopied(true))
                                                    .catch(() => {})
                                            }
                                        >
                                            {copied ? (
                                                <IconCheck className="text-emerald-600 dark:text-emerald-400" />
                                            ) : (
                                                <IconCopy />
                                            )}
                                            {copied ? t('Copied') : t('Copy')}
                                        </Button>
                                    </div>
                                    <p
                                        className="text-muted-foreground text-xs leading-relaxed break-words"
                                        data-testid="webmcp-prompt"
                                    >
                                        {prompt}
                                    </p>
                                </section>

                                <ul className="divide-border/70 -mx-6 max-h-80 min-h-0 divide-y overflow-y-auto px-6 py-2">
                                    {tools.map((tool) => {
                                        const ToolIcon = tool.readOnly
                                            ? IconEye
                                            : IconPencil;

                                        return (
                                            <li
                                                key={tool.name}
                                                className="py-2"
                                                data-testid={`webmcp-tool-${tool.name}`}
                                            >
                                                <div className="flex items-center gap-2">
                                                    <ToolIcon
                                                        className="text-muted-foreground size-3.5 shrink-0"
                                                        aria-label={
                                                            tool.readOnly
                                                                ? t(
                                                                      'Reads only',
                                                                  )
                                                                : t(
                                                                      'Changes something',
                                                                  )
                                                        }
                                                    />
                                                    <code className="text-xs font-medium">
                                                        {tool.name}
                                                    </code>
                                                </div>
                                                <p className="text-muted-foreground mt-0.5 ml-5.5 text-xs">
                                                    {tool.description}
                                                </p>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </DialogContent>
                        </Dialog>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroupContent>
        </SidebarGroup>
    );
}
