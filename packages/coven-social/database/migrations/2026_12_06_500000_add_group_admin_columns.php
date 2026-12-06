<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Group administration. A group's welcome text moves from config into the database (config stays
 * the fallback for the starter groups), and a member can be muted inside one group.
 */
return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('social_communities', function (Blueprint $table): void {
            $table->text('welcome')->nullable()->after('description');
            $table->boolean('managed')->default(false)->after('welcome');
        });

        Schema::table('social_community_memberships', function (Blueprint $table): void {
            $table->timestamp('muted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('social_community_memberships', fn (Blueprint $table) => $table->dropColumn('muted_at'));
        Schema::table('social_communities', fn (Blueprint $table) => $table->dropColumn(['welcome', 'managed']));
    }
};
