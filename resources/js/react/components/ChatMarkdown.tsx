import { cn } from '@/lib/utils';
import { type Components, Streamdown } from 'streamdown';
import { ChatCodeBlock } from './ChatCodeBlock';

/**
 * Streamdown styles its own elements with Tailwind classes from its dist files, which the
 * app's Tailwind doesn't scan (`@source` covers modules, not node_modules). So every element
 * a reply uses is rendered here, with classes from this file, which it does scan. The classes
 * are vue-stream-markdown's, so replies look the same on both stacks.
 */
/** Streamdown hands each element its syntax-tree `node`; spread as is, it lands in the HTML as `node="[object Object]"`. */
function domProps<T extends { node?: unknown }>(props: T): Omit<T, 'node'> {
    const rest = { ...props };
    delete rest.node;

    return rest;
}

const components: Components = {
    h1: ({ children, ...props }) => (
        <h1 className="mt-6 mb-2 text-3xl font-semibold" {...domProps(props)}>
            {children}
        </h1>
    ),
    h2: ({ children, ...props }) => (
        <h2 className="mt-6 mb-2 text-2xl font-semibold" {...domProps(props)}>
            {children}
        </h2>
    ),
    h3: ({ children, ...props }) => (
        <h3 className="mt-6 mb-2 text-xl font-semibold" {...domProps(props)}>
            {children}
        </h3>
    ),
    h4: ({ children, ...props }) => (
        <h4 className="mt-6 mb-2 text-lg font-semibold" {...domProps(props)}>
            {children}
        </h4>
    ),
    h5: ({ children, ...props }) => (
        <h5 className="mt-6 mb-2 text-base font-semibold" {...domProps(props)}>
            {children}
        </h5>
    ),
    h6: ({ children, ...props }) => (
        <h6 className="mt-6 mb-2 text-sm font-semibold" {...domProps(props)}>
            {children}
        </h6>
    ),
    p: (props) => <p className="my-4" {...domProps(props)} />,
    ul: (props) => (
        <ul className="list-disc ps-5 leading-6" {...domProps(props)} />
    ),
    ol: (props) => (
        <ol className="list-decimal ps-5 leading-6" {...domProps(props)} />
    ),
    li: (props) => <li className="py-1 ps-1 [&_p]:m-0" {...domProps(props)} />,
    strong: (props) => (
        <strong className="font-semibold" {...domProps(props)} />
    ),
    a: ({ href, children, ...props }) => (
        <a
            href={href}
            target="_blank"
            rel="noopener noreferrer"
            className="text-primary underline underline-offset-2 hover:no-underline"
            {...domProps(props)}
        >
            {children}
        </a>
    ),
    blockquote: (props) => (
        <blockquote
            className="text-muted-foreground border-s-muted-foreground/30 my-4 border-s-4 ps-4 italic [&_p]:mb-0"
            {...domProps(props)}
        />
    ),
    hr: () => <hr className="my-6" />,
    table: (props) => (
        <div className="my-4 overflow-x-auto">
            <table
                className="w-full border-collapse overflow-hidden rounded-lg border [&_tr]:border-b"
                {...domProps(props)}
            />
        </div>
    ),
    th: (props) => (
        <th
            className="bg-muted/80 px-4 py-2 text-start text-sm font-semibold whitespace-nowrap"
            {...domProps(props)}
        />
    ),
    td: (props) => (
        <td className="bg-muted/40 px-4 py-2 text-sm" {...domProps(props)} />
    ),
    img: ({ alt, ...props }) => (
        <img
            alt={alt ?? ''}
            className="my-4 max-w-full rounded-lg"
            {...domProps(props)}
        />
    ),
    // With `inlineCode` set, Streamdown sends `code` only fenced blocks (its `pre` marks them).
    code: ({ className, children }) => (
        <ChatCodeBlock
            language={className?.match(/language-(\S+)/)?.[1] ?? 'text'}
            code={String(children ?? '')}
        />
    ),
    inlineCode: ({ children }) => (
        <code className="bg-muted rounded px-1 py-0.5 font-mono text-[0.9em]">
            {children}
        </code>
    ),
};

/** A reply's text as Markdown, as it streams; code blocks are ours (highlight, copy, panel). */
export function ChatMarkdown({
    content,
    className,
}: {
    content: string;
    className?: string;
}) {
    return (
        <Streamdown
            components={components}
            className={cn(
                '[&>*:first-child]:mt-0! [&>*:last-child]:mb-0!',
                className,
            )}
        >
            {content}
        </Streamdown>
    );
}
