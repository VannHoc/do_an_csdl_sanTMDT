<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tạo bảng users theo ERD DT05 (dùng password_hash, role, khóa tài khoản)
     * cùng các bảng hạ tầng xác thực/phiên mặc định của Laravel.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->string('email', 255)->unique('uq_users_email');
            $table->string('password_hash', 255);
            $table->enum('role', ['user', 'admin'])->default('user');
            $table->dateTime('locked_at')->nullable();
            $table->string('lock_reason', 500)->nullable();
            $table->dateTime('created_at')->useCurrent();
        });

        DB::statement("
            ALTER TABLE users
            ADD CONSTRAINT chk_users_lock_reason
            CHECK (
                (locked_at IS NULL AND lock_reason IS NULL)
                OR (locked_at IS NOT NULL AND lock_reason IS NOT NULL AND CHAR_LENGTH(TRIM(lock_reason)) > 0)
            )
        ");

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
