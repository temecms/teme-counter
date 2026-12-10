<?php

/**
 * Creates the view buffer and the daily totals.
 *
 * @package Teme Counter
 * @since   0.1.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('counter_hits', function (Blueprint $table): void {
            $table->ulid('item_id')->nullable();
            $table->text('path');
            $table->timestamp('minute');
            $table->smallInteger('shard');
            $table->integer('hits');
            $table->index('minute');
        });
        DB::statement('ALTER TABLE counter_hits ADD CONSTRAINT counter_hits_bucket UNIQUE NULLS NOT DISTINCT (item_id, path, minute, shard)');
        DB::statement('ALTER TABLE counter_hits ADD CONSTRAINT counter_hits_shard CHECK (shard BETWEEN 0 AND 15)');

        Schema::create('counter_daily', function (Blueprint $table): void {
            $table->ulid('item_id')->nullable();
            $table->date('day');
            $table->bigInteger('views');
            $table->timestamp('last_minute');
            $table->index('day');
        });
        DB::statement('ALTER TABLE counter_daily ADD CONSTRAINT counter_daily_bucket UNIQUE NULLS NOT DISTINCT (item_id, day)');
    }
};
