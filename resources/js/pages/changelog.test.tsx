import { screen } from '@testing-library/react';
import { renderOnPage } from '@/test/render';
import Changelog from './changelog';

const entry = { category: { label: 'New', color: 'sky' as const }, title: 'A thing', paragraphs: ['It is here.'], video: null, image: null, link: null };

test('a video waits for the reader, so it neither plays nor loads by itself', () => {
    const { container } = renderOnPage(<Changelog days={[{ date: '2026-09-15', label: '15 September 2026', entries: [{ ...entry, video: { src: '/a.mp4', poster: '/a.jpg' } }] }]} />);
    const video = container.querySelector('video');

    expect(video?.getAttribute('preload')).toBe('none');
    expect(video?.hasAttribute('autoplay')).toBe(false);
});

test('says so when there are no entries', () => {
    renderOnPage(<Changelog days={[]} />);

    expect(screen.getByText('Nothing here yet.')).toBeDefined();
});
