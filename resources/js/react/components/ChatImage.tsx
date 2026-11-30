import { useT } from '@saucebase/react/i18n';
import IconDownload from '~icons/heroicons/arrow-down-tray';
import IconExpand from '~icons/heroicons/arrows-pointing-out';
import type { GeneratedImage } from '../../lib/tools';
import { useOpenArtifact } from './artifact';
import { Button } from './ui/button';

/** An image the assistant made: opens large in the side panel, or downloads. */
export function ChatImage({ image }: { image: GeneratedImage }) {
    const t = useT();
    const openArtifact = useOpenArtifact();
    const open = () =>
        openArtifact?.({ kind: 'image', title: image.prompt, url: image.url });

    return (
        <figure
            className="group/image relative w-fit max-w-sm overflow-hidden rounded-xl border"
            data-testid="chat-image-card"
        >
            <button
                type="button"
                className="block cursor-zoom-in"
                aria-label={t('Open image')}
                disabled={!openArtifact}
                onClick={open}
            >
                <img
                    src={image.url}
                    alt={image.prompt}
                    className="block"
                    loading="lazy"
                    data-testid="chat-image"
                />
            </button>
            <div className="absolute top-2 right-2 flex gap-1 opacity-0 transition-opacity group-focus-within/image:opacity-100 group-hover/image:opacity-100">
                {openArtifact && (
                    <Button
                        variant="secondary"
                        size="icon-xs"
                        aria-label={t('Open image')}
                        onClick={open}
                    >
                        <IconExpand />
                    </Button>
                )}
                <Button
                    asChild
                    variant="secondary"
                    size="icon-xs"
                    aria-label={t('Download image')}
                >
                    <a href={image.url} download>
                        <IconDownload />
                    </a>
                </Button>
            </div>
            {image.prompt && (
                <figcaption className="text-muted-foreground border-t px-3 py-2 text-xs">
                    {image.prompt}
                </figcaption>
            )}
        </figure>
    );
}
