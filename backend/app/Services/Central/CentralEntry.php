<?php

namespace App\Services\Central;

use Illuminate\Support\Facades\DB;

/**
 * The Central entry at the bottom of the sidebar, which opens the page that says what Central adds.
 *
 * Only administrators see it, and only while the panel has no key for Central: a connected panel needs no
 * introduction, and may carry a reseller's brand. An administrator can take it out of the sidebar for
 * everyone on this panel.
 */
class CentralEntry
{
    public function hidden(): bool
    {
        return (bool) DB::table('settings')->where('id', 1)->value('central_entry_hidden');
    }

    public function hide(bool $hidden): void
    {
        DB::table('settings')->updateOrInsert(
            ['id' => 1],
            ['central_entry_hidden' => $hidden, 'updated_at' => now()],
        );
    }
}
