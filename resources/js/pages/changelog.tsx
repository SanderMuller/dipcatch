import { ArrowRightIcon } from '@heroicons/react/16/solid';
import type { ReactElement } from 'react';
import { Badge } from '@/components/ui/Badge';
import type { BadgeColor } from '@/components/ui/Badge';
import { ButtonLink } from '@/components/ui/Button';
import { Heading, Text } from '@/components/ui/Text';

type Entry = {
    category: { label: string; color: BadgeColor };
    title: string;
    paragraphs: string[];
    video: { src: string; poster: string } | null;
    image: { src: string; alt: string; size: { width: number; height: number } | null } | null;
    link: { label: string; url: string; isInApp: boolean } | null;
};

type Props = {
    days: Array<{ date: string; label: string; entries: Entry[] }>;
};

export default function Changelog({ days }: Props): ReactElement {
    return (
        <div className="max-w-3xl">
            <Heading size="xl" level={1} className="tracking-tight">What’s new</Heading>
            <Text className="mt-1 max-w-[60ch] text-base text-pretty text-zinc-600 sm:text-sm dark:text-zinc-400">New features, new shops, Pro features and fixes, newest first.</Text>

            {days.length === 0
                ? <Text className="mt-8 dark:text-zinc-400" data-test="changelog-empty">Nothing here yet.</Text>
                : (
                    <div className="mt-8 divide-y divide-zinc-950/5 dark:divide-white/10">
                        {days.map((day) => (
                            <section key={day.date} className="py-6 first:pt-0" data-test="changelog-day">
                                <Heading size="lg" level={2} className="font-semibold tracking-tight"><time dateTime={day.date}>{day.label}</time></Heading>
                                <ul className="mt-4 space-y-5">
                                    {day.entries.map((entry) => <EntryItem key={entry.title} entry={entry} />)}
                                </ul>
                            </section>
                        ))}
                    </div>
                )}
        </div>
    );
}

function EntryItem({ entry }: { entry: Entry }): ReactElement {
    return (
        <li data-test="changelog-entry">
            <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                <Badge size="sm" color={entry.category.color}>{entry.category.label}</Badge>
                <Heading level={3} className="font-semibold">{entry.title}</Heading>
            </div>
            {entry.paragraphs.map((paragraph) => (
                <Text key={paragraph} as="p" className="mt-1.5 max-w-[65ch] text-base text-pretty text-zinc-700 sm:text-sm dark:text-zinc-300">{paragraph}</Text>
            ))}

            {/* The reader starts the video, with sound: no autoplay, and preload="none" keeps the MP4s off the page load. */}
            {entry.video !== null && (
                <video
                    controls
                    preload="none"
                    playsInline
                    poster={entry.video.poster}
                    width={1280}
                    height={720}
                    className="mt-4 aspect-video h-auto w-full max-w-2xl rounded-xl bg-zinc-950/5 ring-1 ring-zinc-950/10 dark:ring-white/10"
                    data-test="changelog-video"
                >
                    <source src={entry.video.src} type="video/mp4" />
                    <a href={entry.video.src}>Watch the video</a>
                </video>
            )}
            {entry.image !== null && (
                <img
                    src={entry.image.src}
                    alt={entry.image.alt}
                    loading="lazy"
                    width={entry.image.size?.width}
                    height={entry.image.size?.height}
                    className="mt-4 h-auto w-full max-w-2xl rounded-xl ring-1 ring-zinc-950/10 dark:ring-white/10"
                    data-test="changelog-image"
                />
            )}
            {entry.link !== null && (
                <ButtonLink size="sm" variant="ghost" iconTrailing={ArrowRightIcon} href={entry.link.url} external={! entry.link.isInApp} className="-ms-3 mt-2" data-test="changelog-link">{entry.link.label}</ButtonLink>
            )}
        </li>
    );
}
