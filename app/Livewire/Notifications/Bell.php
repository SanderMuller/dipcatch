<?php declare(strict_types=1);

namespace App\Livewire\Notifications;

use App\Models\User;
use App\Support\NotificationPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * The in-app notification bell.
 *
 * Built rather than ported: Filament's panel bell lists only rows whose payload
 * carries `data->format = 'filament'`, and this app writes none, so the bell has
 * never displayed a price drop despite the settings page offering it. See the
 * spec's Findings.
 */
final class Bell extends Component
{
    /** How many rows the dropdown shows. Older ones live on the notifications page. */
    private const int LIMIT = 10;

    public function markAsRead(string $id): void
    {
        $this->notificationQuery()
            ->where('id', $id)
            ->get()
            ->each(fn (DatabaseNotification $notification) => $notification->markAsRead());
    }

    public function markAllAsRead(): void
    {
        $this->user()?->unreadNotifications()->update(['read_at' => now()]);
    }

    public function render(): View
    {
        return view('livewire.notifications.bell', [
            'unreadCount' => $this->unreadCount(),
            'items' => $this->items(),
        ]);
    }

    private function unreadCount(): int
    {
        return $this->user()?->unreadNotifications()->count() ?? 0;
    }

    /**
     * @return Collection<int, non-empty-array<string, mixed>>
     */
    private function items(): Collection
    {
        $notifications = $this->notificationQuery()
            ->latest()
            ->limit(self::LIMIT)
            ->get();

        $user = $this->user();
        $products = $user === null ? new EloquentCollection() : NotificationPresenter::productsFor($user, $notifications);

        return $notifications->map(fn (DatabaseNotification $notification): array => [
            'id' => $notification->id,
            'unread' => $notification->read_at === null,
            'at' => $notification->created_at,
            'product' => $products->get(NotificationPresenter::productId($notification)),
            ...NotificationPresenter::present($notification),
        ]);
    }

    /**
     * @return MorphMany<DatabaseNotification, User>
     */
    private function notificationQuery(): MorphMany
    {
        $user = $this->user();

        abort_if($user === null, 403);

        return $user->notifications();
    }

    private function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
