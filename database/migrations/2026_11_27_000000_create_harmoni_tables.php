<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('households', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('household_id')->constrained();
            $table->string('role', 10);
            $table->boolean('must_change_password')->default(false);
            $table->unique(['household_id', 'role']);
        });
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained();
            $table->string('name');
            $table->string('type', 10);
            $table->string('owner', 10);
            $table->string('institution')->nullable();
            $table->string('account_number', 64)->nullable();
            $table->unsignedBigInteger('balance')->default(0);
            $table->unique(['household_id', 'type', 'institution', 'account_number'], 'wallet_identity');
        });
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained();
            $table->string('name', 80);
            $table->string('kind', 10);
            $table->unique(['household_id', 'kind', 'name']);
        });
        Schema::create('goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->unique()->constrained();
            $table->string('name');
            $table->unsignedBigInteger('target');
        });
        Schema::create('entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('wallet_id')->constrained();
            $table->foreignId('target_wallet_id')->nullable()->constrained('wallets');
            $table->foreignId('category_id')->nullable()->constrained();
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('entries');
            $table->string('kind', 10);
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('fee')->default(0);
            $table->string('description');
            $table->dateTime('recorded_at');
            $table->index(['household_id', 'recorded_at', 'id']);
        });
        Schema::create('telegram_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained();
            $table->string('telegram_id', 32)->unique();
        });
        Schema::create('telegram_codes', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained();
            $table->string('digest', 64)->unique();
            $table->dateTime('expires_at');
        });
        Schema::create('telegram_updates', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
        });
        Schema::create('telegram_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('telegram_link_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('update_id')->unique();
            $table->foreignId('entry_id')->nullable()->constrained();
            $table->json('payload');
            $table->dateTime('expires_at');
        });
    }

    public function down(): void
    {
        foreach (['telegram_drafts', 'telegram_updates', 'telegram_codes', 'telegram_links', 'entries', 'goals', 'categories', 'wallets'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['household_id']);
            $table->dropUnique(['household_id', 'role']);
            $table->dropColumn(['household_id', 'role', 'must_change_password']);
        });
        Schema::dropIfExists('households');
    }
};
