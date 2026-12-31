<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Support\Changelog;
use App\Support\ChangelogEntry;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "What's new": the features, shops, Pro features and fixes that shipped,
 * newest first. The entries live in `config/changelog.php`.
 */
final class ChangelogController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('changelog', [
            'title' => __("What's new"),
            'days' => array_map(fn (array $day): array => [
                'date' => $day['date']->toDateString(),
                'label' => $day['date']->translatedFormat('j F Y'),
                'entries' => array_map($this->entry(...), $day['entries']),
            ], Changelog::byDate()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(ChangelogEntry $entry): array
    {
        return [
            'category' => ['label' => $entry->category->label(), 'color' => $entry->category->color()],
            'title' => $entry->title,
            'paragraphs' => $entry->paragraphs(),
            'video' => $entry->video === null ? null : ['src' => $entry->videoUrl(), 'poster' => $entry->posterUrl()],
            'image' => $entry->image === null ? null : [
                'src' => asset($entry->image['src']),
                'alt' => $entry->image['alt'],
                'size' => $entry->imageSize(),
            ],
            'link' => $entry->link === null ? null : [
                'label' => $entry->link['label'],
                'url' => $entry->linkUrl(),
                'isInApp' => $entry->linkIsInApp(),
            ],
        ];
    }
}
