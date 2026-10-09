<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The host app's own tables: its projects on `tenants` (the table the engine's
 * content references), their members, and a staff flag on users.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Testbench's skeleton creates `users`; the host adds its staff flag.
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_staff')->default(false);
        });

        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('domain')->nullable();
            $table->timestamps();
        });

        Schema::create('project_user', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['tenant_id', 'user_id']);
        });
    }
};
