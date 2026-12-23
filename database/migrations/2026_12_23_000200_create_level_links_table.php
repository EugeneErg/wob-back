<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Links to a single released level.
 *
 * A row rather than an address made of the release and level ids, because a
 * visitor already knows some of those: the preview of the first story carries
 * its release id and the whole map. If the ids were the address, the one-level
 * gate would be opened by anyone who can read a response.
 *
 * Bound to a release, not to a story. A link is mostly sent to be raced, and
 * times compare only within one frozen version.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('level_links', static function (Blueprint $table): void {
            $table->string('code', 16)->primary();
            $table->uuid('release_id');
            $table->string('level_public_id', 64);
            $table->timestamp('created_at');

            $table->foreign('release_id')->references('id')->on('releases')->cascadeOnDelete();

            // One level, one link: everybody who shares it shares the same one.
            $table->unique(['release_id', 'level_public_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('level_links');
    }
};
