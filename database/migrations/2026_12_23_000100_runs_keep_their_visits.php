<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a run needs in order to be checked, and what the check had to say.
 *
 * A chapter or a story is several visits to levels, each in a world of its own,
 * so its log is a list of visits rather than one flat list of input. The column
 * was missing and the visits were dropped on the way in, which left nothing to
 * replay.
 *
 * And a refusal is written down instead of deleting the row. A run can fail to
 * reproduce through no fault of the runner — another browser rounding a sine
 * differently is enough — and a deleted record cannot be looked at afterwards.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('speedrun_records', static function (Blueprint $table): void {
            $table->jsonb('segments')->default('[]');

            // Fingerprints of the world the client saw, one a second. They never
            // decide anything; they tell "played differently there" apart from
            // "never reached the goal".
            $table->jsonb('checks')->default('[]');

            // Every attempt to check, including the ones that got no answer.
            // The queue goes round by this, so a run nobody can check does not
            // stand in front of the ones somebody can.
            $table->timestamp('checked_at')->nullable();

            $table->timestamp('rejected_at')->nullable();
            $table->string('rejected_reason', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('speedrun_records', static function (Blueprint $table): void {
            $table->dropColumn(['segments', 'checks', 'checked_at', 'rejected_at', 'rejected_reason']);
        });
    }
};
