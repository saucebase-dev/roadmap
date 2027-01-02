<?php

namespace Modules\Roadmap\Tests\Feature;

use App\Models\User;
use Modules\Roadmap\Events\CommentPosted;
use Modules\Roadmap\Events\ItemVoted;
use Modules\Roadmap\Models\RoadmapComment;
use Modules\Roadmap\Models\RoadmapItem;
use Saucebase\Core\Facades\Capabilities;
use Tests\TestCase;

/** What Roadmap offers an analytics module to count. */
class AnalyticsEventsTest extends TestCase
{
    public function test_a_vote_says_which_item_and_whether_it_was_taken_back(): void
    {
        $event = Capabilities::group('analytics')['roadmap_item_voted'];

        $this->assertSame(ItemVoted::class, $event['event']);
        $this->assertSame(
            ['item_id' => 3, 'voted' => false],
            $event['properties'](new ItemVoted((new RoadmapItem)->forceFill(['id' => 3]), new User, false)),
        );
    }

    public function test_a_comment_says_which_item_and_not_what_was_written(): void
    {
        $event = Capabilities::group('analytics')['roadmap_comment_posted'];
        $comment = (new RoadmapComment)->forceFill(['roadmap_item_id' => 3, 'body' => 'Private words']);

        $this->assertSame(CommentPosted::class, $event['event']);
        $this->assertSame(['item_id' => 3], $event['properties'](new CommentPosted($comment)));
    }
}
