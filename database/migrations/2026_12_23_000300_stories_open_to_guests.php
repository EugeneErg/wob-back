<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stories the site's owner has opened to people who have not signed in.
 *
 * Its own column rather than an early crown: the canon is what players voted
 * for, and handing it out by decree would make the word mean nothing.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('stories', static function (Blueprint $table): void {
            $table->boolean('open_to_guests')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('stories', static function (Blueprint $table): void {
            $table->dropColumn('open_to_guests');
        });
    }
};
