<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A title of only symbols or emoji used to be stored with an empty slug, and no address
 * can be built for it: every page listing the item failed. The unique index allows one
 * such row at most; it gets the slug such a title is given from here on.
 */
return new class extends Migration
{
    public function up(): void
    {
        $items = DB::table('roadmap_items');

        if ((clone $items)->where('slug', '')->doesntExist()) {
            return;
        }

        $slug = 'item';

        for ($number = 2; (clone $items)->where('slug', $slug)->exists(); $number++) {
            $slug = 'item-'.$number;
        }

        (clone $items)->where('slug', '')->update(['slug' => $slug]);
    }

    public function down(): void
    {
        // Nothing to restore: an empty slug was never usable.
    }
};
