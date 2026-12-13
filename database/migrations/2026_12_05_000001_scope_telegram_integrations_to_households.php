<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained();
            $table->unsignedBigInteger('bot_id')->unique();
            $table->uuid('public_id')->unique();
            $table->string('username', 100);
            $table->text('bot_token')->nullable();
            $table->text('webhook_secret');
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('version')->default(1);
            $table->string('last_error')->nullable();
            $table->timestamps();
        });
        Schema::create('household_integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->unique()->constrained();
            $table->foreignId('telegram_connection_id')->nullable()->constrained()->nullOnDelete();
            $table->text('groq_key')->nullable();
            $table->string('ai_status', 20)->default('missing');
            $table->timestamps();
        });
        Schema::create('telegram_bot_updates', function (Blueprint $table) {
            $table->foreignId('telegram_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('update_id');
            $table->json('response')->nullable();
            $table->primary(['telegram_connection_id', 'update_id']);
        });
        Schema::table('telegram_links', function (Blueprint $table) {
            $table->foreignId('telegram_connection_id')->nullable()->constrained();
            $table->index('user_id', 'telegram_links_user_lookup');
            $table->dropUnique(['telegram_id']);
            $table->dropUnique(['user_id']);
            $table->unique(['telegram_connection_id', 'telegram_id'], 'telegram_member_identity');
            $table->unique(['telegram_connection_id', 'user_id'], 'telegram_member_account');
        });
        Schema::table('telegram_codes', function (Blueprint $table) {
            $table->foreignId('telegram_connection_id')->nullable()->constrained();
        });
        Schema::table('telegram_drafts', function (Blueprint $table) {
            $table->foreignId('telegram_connection_id')->nullable()->constrained();
            $table->dropUnique(['update_id']);
            $table->unique(['telegram_connection_id', 'update_id'], 'telegram_draft_update');
            $table->string('action', 30)->nullable();
            $table->string('state', 20)->default('expired');
            $table->unsignedInteger('version')->default(1);
            $table->string('awaiting', 40)->nullable();
            $table->json('result')->nullable();
        });
    }

    public function down(): void
    {
        // Only integration metadata is removed; financial entries remain intact.
        DB::table('telegram_drafts')->delete();
        DB::table('telegram_codes')->delete();
        DB::table('telegram_links')->delete();
        Schema::table('telegram_drafts', function (Blueprint $table) {
            $table->dropForeign(['telegram_connection_id']);
            $table->dropUnique('telegram_draft_update');
            $table->dropColumn('telegram_connection_id');
            $table->dropColumn(['action', 'state', 'version', 'awaiting', 'result']);
            $table->unique('update_id');
        });
        Schema::table('telegram_codes', fn (Blueprint $table) => $table->dropConstrainedForeignId('telegram_connection_id'));
        Schema::table('telegram_links', function (Blueprint $table) {
            $table->dropForeign(['telegram_connection_id']);
            $table->dropUnique('telegram_member_identity');
            $table->dropUnique('telegram_member_account');
            $table->dropColumn('telegram_connection_id');
            $table->unique('telegram_id');
            $table->unique('user_id');
        });
        Schema::dropIfExists('telegram_bot_updates');
        Schema::dropIfExists('household_integrations');
        Schema::dropIfExists('telegram_connections');
    }
};
