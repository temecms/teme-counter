<?php

/**
 * Counts visitors beside views: the day's codes, kept until the day is over,
 * and how many new ones each view and each day brought. Days counted before
 * this have no visitors, which is null, never zero.
 *
 * @package Teme Counter
 * @since   0.2.0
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
        Schema::create('counter_visitors', function (Blueprint $table): void {
            $table->date('day');
            $table->ulid('item_id')->nullable();
            $table->string('visitor', 64);
        });
        DB::statement('ALTER TABLE counter_visitors ADD CONSTRAINT counter_visitors_once UNIQUE NULLS NOT DISTINCT (day, item_id, visitor)');

        Schema::table('counter_hits', function (Blueprint $table): void {
            $table->integer('visitors')->nullable();
            $table->integer('site_visitors')->nullable();
        });

        Schema::table('counter_daily', function (Blueprint $table): void {
            $table->bigInteger('visitors')->nullable();
        });
    }
};
