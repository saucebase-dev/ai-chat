import { SidebarResizer } from '@/components/SidebarResizer';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarProvider,
} from '@/components/ui/sidebar';
import { clampSidebarWidth } from '@/hooks/useSidebarState';
import { cn } from '@/lib/utils';
import { type CSSProperties, useState } from 'react';
import { useStored } from '../hooks/useStored';
import { ChatSessions } from './ChatSessions';
import { WebMcpMenuItem } from './WebMcpMenuItem';

/**
 * The chat's own sidebar (`ai-chat.sessions` = page): New chat, search and the chats, WebMCP
 * at the foot, beside the app sidebar. A sidebar of its own (a nested provider), so the list's
 * sidebar parts work as in the app's; resizable, its width kept apart from the app sidebar's.
 */
export function ChatPanel({ className }: { className?: string }) {
    const [stored, setStored] = useStored<number | null>(
        'ai-chat:panel-width',
        null,
    );
    const width =
        typeof stored === 'number' && Number.isFinite(stored)
            ? clampSidebarWidth(stored)
            : null;
    const [resizing, setResizing] = useState(false);

    return (
        <SidebarProvider
            className={cn(
                'relative min-h-0 w-auto flex-none',
                resizing && 'cursor-col-resize select-none',
                className,
            )}
            style={
                width
                    ? ({ '--sidebar-width': `${width}px` } as CSSProperties)
                    : undefined
            }
            data-testid="chat-panel"
        >
            <Sidebar
                collapsible="none"
                className="bg-background h-full border-r"
            >
                <SidebarContent>
                    <ChatSessions />
                </SidebarContent>
                <SidebarFooter className="p-0">
                    <WebMcpMenuItem />
                </SidebarFooter>
            </Sidebar>
            {/* contained: on this panel's edge, measured from its left, not fixed to the window. */}
            <SidebarResizer
                width={width}
                onWidthChange={setStored}
                resizing={resizing}
                onResizingChange={setResizing}
                contained
            />
        </SidebarProvider>
    );
}
