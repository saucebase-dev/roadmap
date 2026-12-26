<?php

namespace Modules\Roadmap\Events;

use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Roadmap\Models\RoadmapItem;

/** A user upvoted an item, or took the vote back (`voted` is false). */
class ItemVoted implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public RoadmapItem $item,
        public User $user,
        public bool $voted,
    ) {}
}
