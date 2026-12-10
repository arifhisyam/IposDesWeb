<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_groups', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->string('description')->nullable();
            $table->boolean('is_super_admin')->default(false);
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('module', 60);
            $table->string('key', 100)->unique();
            $table->string('label', 120);
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('user_group_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_group_id')->constrained('user_groups')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->boolean('can_view')->default(false);
            $table->boolean('can_create')->default(false);
            $table->boolean('can_edit')->default(false);
            $table->boolean('can_delete')->default(false);
            $table->boolean('can_print')->default(false);
            $table->timestamps();

            $table->unique(['user_group_id', 'permission_id']);
        });

        Schema::create('database_connections', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('display_name', 120);
            $table->string('driver', 20)->default('sqlite');
            $table->string('host', 120)->default('127.0.0.1');
            $table->string('port', 10)->nullable();
            $table->string('database', 255);
            $table->string('username', 100)->nullable();
            $table->text('password')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_tested_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 60)->nullable()->unique()->after('id');
            $table->string('email')->nullable()->change();
            $table->string('location_code', 20)->default('UTM')->after('email');
            $table->foreignId('user_group_id')->nullable()->after('location_code')->constrained('user_groups')->nullOnDelete();
            $table->boolean('is_active')->default(true)->after('user_group_id');
            $table->timestamp('last_login_at')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_group_id');
            $table->dropColumn(['username', 'location_code', 'is_active', 'last_login_at']);
        });

        Schema::dropIfExists('database_connections');
        Schema::dropIfExists('user_group_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('user_groups');
    }
};
