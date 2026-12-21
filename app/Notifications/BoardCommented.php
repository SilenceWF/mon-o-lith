<?php

namespace App\Notifications;

use App\Models\Board;
use App\Models\BoardComment;
use Illuminate\Support\Str;

/** Somebody commented on a board you started, or answered your comment: in the bell, and pushed to your phone. */
class BoardCommented extends HubNotification
{
    public const KIND = 'board_comment';

    public function __construct(public Board $board, public BoardComment $comment) {}

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $locale = method_exists($notifiable, 'preferredLocale') ? $notifiable->preferredLocale() : null;
        $this->comment->loadMissing('author');

        return [
            'kind' => 'board_comment',
            'title' => __('boards.comments.notify_title', ['name' => $this->comment->author->name, 'board' => $this->board->title], $locale),
            'body' => Str::limit((string) $this->comment->body, 140),
            'url' => route('boards.show', $this->board, false), 'board_id' => $this->board->id,
        ];
    }
}
