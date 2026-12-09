<?php

namespace App\Notifications;

use App\Notifications\Channels\WebPushChannel;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

final class RhythmChangeNotification extends Notification
{
    public function __construct(public readonly array $payload, public readonly string $changeId) {}

    public function via(object $notifiable): array
    {
        return ['database', WebPushChannel::class];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['title' => $this->payload['title'], 'message' => $this->payload['message'],
            'url' => route('personal-notebook.show', absolute: false), 'kind' => 'rhythm-change', 'icon' => 'calendar'];
    }

    public function toWebPush(object $notifiable): array
    {
        return ['title' => $this->payload['title'], 'body' => Str::limit($this->payload['summary'] ?? $this->payload['message'], 240),
            'url' => route('personal-notebook.show', absolute: false), 'tag' => 'rhythm-change-'.$this->changeId, 'icon' => '/brand-icon.svg'];
    }
}
