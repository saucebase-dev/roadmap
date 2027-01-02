<?php

use Modules\Roadmap\Events\CommentPosted;
use Modules\Roadmap\Events\ItemVoted;
use Saucebase\Core\Facades\Capabilities;

// What an analytics module may count, if one is installed.
Capabilities::add('analytics', [
    'roadmap_item_voted' => [
        'event' => ItemVoted::class,
        'properties' => fn (ItemVoted $event): array => ['item_id' => $event->item->getKey(), 'voted' => $event->voted],
    ],
    'roadmap_comment_posted' => [
        'event' => CommentPosted::class,
        'properties' => fn (CommentPosted $event): array => ['item_id' => $event->comment->roadmap_item_id],
    ],
]);
