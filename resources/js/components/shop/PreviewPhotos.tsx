import { ArrowTopRightOnSquareIcon } from '@heroicons/react/16/solid';
import { PhotoIcon } from '@heroicons/react/24/outline';
import { useState } from 'react';
import type { CSSProperties, MouseEvent, ReactElement } from 'react';
import { Modal } from '@/components/ui/Modal';
import { cn } from '@/lib/cn';
import type { ShopLink, ShopName } from '@/types/generated';
import { OpenPageLink } from './ShopName';

/**
 * The photos of a shop's page: the first one, and all of them large in a
 * dialog. No referrer: some shops' image servers refuse one from elsewhere.
 */
export function PreviewPhotos({ images, shop, page, className }: { images: string[]; shop: ShopName; page: ShopLink | null; className?: string | undefined }): ReactElement {
    const [open, setOpen] = useState(false);
    const [failed, setFailed] = useState(false);
    const zoom = useZoom(2.2);
    const first = images[0];

    if (first === undefined) {
        return (
            <div className={cn('flex shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700 outline-1 -outline-offset-1 outline-black/5 dark:bg-amber-950/60 dark:text-amber-300 dark:outline-white/10', className ?? 'size-36 sm:size-40')}>
                <PhotoIcon className="size-6" aria-hidden="true" />
            </div>
        );
    }

    return (
        <>
            <button
                type="button"
                {...zoom.handlers}
                onClick={() => {
                    setOpen(true);
                }}
                aria-label={images.length === 1 ? 'Show the photo full size' : `Show the ${images.length} photos full size`}
                className={cn('relative block shrink-0 cursor-zoom-in overflow-hidden rounded-xl bg-white outline-1 -outline-offset-1 outline-black/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:bg-white/90 dark:outline-white/10', className ?? 'size-36 sm:size-40')}
                data-test="preview-photo"
            >
                <span className="absolute inset-0 flex items-center justify-center bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300">
                    <PhotoIcon className="size-6" aria-hidden="true" />
                </span>
                {! failed && (
                    <img
                        src={first}
                        alt=""
                        referrerPolicy="no-referrer"
                        className="relative size-full bg-white object-contain p-1.5 transition-transform duration-75 dark:bg-white/90"
                        style={zoom.style}
                        onError={() => {
                            setFailed(true);
                        }}
                        data-test="preview-image"
                    />
                )}
                {images.length > 1 && <span className="absolute right-1.5 bottom-1.5 rounded-full bg-zinc-900/75 px-1.5 py-0.5 text-xs font-medium text-white tabular-nums" data-test="preview-photo-count">{images.length} photos</span>}
            </button>

            <Modal
                open={open}
                onClose={() => {
                    setOpen(false);
                }}
                className="max-w-3xl"
                title={`Photos on ${shop.name}`}
                data-test="preview-photo-dialog"
            >
                <Gallery images={images} shop={shop} page={page} />
            </Modal>
        </>
    );
}

function Gallery({ images, shop, page }: { images: string[]; shop: ShopName; page: ShopLink | null }): ReactElement {
    const [shown, setShown] = useState(images[0] ?? '');
    const [failed, setFailed] = useState<string[]>([]);
    const zoom = useZoom(2.5);

    return (
        <div className="space-y-4">
            <div {...zoom.handlers} className="relative aspect-square max-h-[65vh] w-full cursor-zoom-in overflow-hidden rounded-xl bg-white">
                <img
                    src={shown}
                    alt={`Photo ${images.indexOf(shown) + 1} of ${images.length} on ${shop.name}`}
                    referrerPolicy="no-referrer"
                    className="size-full object-contain p-3"
                    style={zoom.style}
                    data-test="preview-photo-large"
                />
            </div>

            {images.length > 1 && (
                <div className="flex flex-wrap gap-2" role="group" aria-label="Photos">
                    {images.map((image, index) => (failed.includes(image) ? null : (
                        <button
                            key={image}
                            type="button"
                            onClick={() => {
                                setShown(image);
                            }}
                            aria-pressed={image === shown}
                            aria-label={`Photo ${index + 1}`}
                            className={cn('size-16 overflow-hidden rounded-lg bg-white -outline-offset-1 focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-offset-2', image === shown ? 'outline-2 outline-brand' : 'outline-1 outline-black/10')}
                        >
                            <img
                                src={image}
                                alt=""
                                loading="lazy"
                                referrerPolicy="no-referrer"
                                className="size-full object-contain p-1"
                                onError={() => {
                                    setFailed((before) => [...before, image]);
                                }}
                            />
                        </button>
                    )))}
                </div>
            )}

            <div className="flex flex-wrap gap-x-5 gap-y-2">
                {/* The zoom above needs a hovering pointer; this is the way for keyboard and touch. */}
                <a href={shown} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 text-sm font-medium text-zinc-700 underline decoration-zinc-400 underline-offset-4 hover:text-brand dark:text-zinc-300">
                    Open this photo in a new tab
                    <ArrowTopRightOnSquareIcon className="size-4" aria-hidden="true" />
                </a>
                {page !== null && <OpenPageLink shop={page} />}
            </div>
        </div>
    );
}

type Zoom = {
    style: CSSProperties | undefined;
    handlers: { onMouseEnter: () => void; onMouseLeave: () => void; onMouseMove: (event: MouseEvent<HTMLElement>) => void };
};

/** Enlarges a photo around the pointer while it hovers. */
function useZoom(scale: number): Zoom {
    const [zoomed, setZoomed] = useState(false);
    const [origin, setOrigin] = useState('50% 50%');

    return {
        style: zoomed ? { transform: `scale(${scale})`, transformOrigin: origin } : undefined,
        handlers: {
            onMouseEnter: () => {
                setZoomed(window.matchMedia('(hover: hover)').matches);
            },
            onMouseLeave: () => {
                setZoomed(false);
            },
            onMouseMove: (event) => {
                const box = event.currentTarget.getBoundingClientRect();
                setOrigin(`${(event.clientX - box.left) / box.width * 100}% ${(event.clientY - box.top) / box.height * 100}%`);
            },
        },
    };
}
