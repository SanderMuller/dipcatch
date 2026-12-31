import { PhotoIcon } from '@heroicons/react/16/solid';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { cn } from '@/lib/cn';

/**
 * A product's picture on top of a placeholder tile. A scraped address can
 * stop working long after it was stored, and only the browser knows: on an
 * error the picture goes and the tile shows through.
 */
export function ProductThumb({ src, size = 'size-12', className, flySource = false }: {
    src: string | null;
    size?: string | undefined;
    className?: string | undefined;
    /** The picture `flyToList()` copies. */
    flySource?: boolean | undefined;
}): ReactElement {
    // By address, so another product in the same place starts over.
    const [loaded, setLoaded] = useState<string | null>(null);
    const [failed, setFailed] = useState<string | null>(null);

    return (
        <div
            className={cn(size, 'relative shrink-0 overflow-hidden rounded-xl bg-white outline-1 -outline-offset-1 outline-black/5 dark:bg-white/5 dark:outline-white/10', className)}
            {...(flySource ? { 'data-fly-source': '' } : {})}
        >
            <div className="flex size-full items-center justify-center bg-amber-50 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300">
                <PhotoIcon className="size-4" aria-hidden="true" />
            </div>
            {src !== null && src !== failed && (
                <>
                    {/* The white backing for transparent photos waits for the picture, so a photo still loading shows the tile. */}
                    {loaded === src && <div className="absolute inset-0 bg-paper dark:bg-white/90" />}
                    <img
                        // A cached picture can be done before React listens for its events.
                        ref={(image) => {
                            if (image?.complete === true && image.naturalWidth > 0) {
                                setLoaded(src);
                            }
                        }}
                        src={src}
                        alt=""
                        loading="lazy"
                        className="absolute inset-0 size-full object-contain"
                        onLoad={() => {
                            setLoaded(src);
                        }}
                        onError={() => {
                            setFailed(src);
                        }}
                    />
                </>
            )}
        </div>
    );
}
