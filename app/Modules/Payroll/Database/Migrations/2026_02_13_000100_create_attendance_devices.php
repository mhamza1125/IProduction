<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance devices (Y4): punches imported from devices or files, mapped to
 * employees, kept once (re-imports never duplicate) and never edited:
 * corrections void a punch or add a manual one, with a reason. Daily
 * attendance is worked out from the punches and the shift settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_devices', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('driver', 30);
            $table->json('settings')->nullable()->comment('Column mapping and formats');
            $table->string('import_path', 255)->nullable()->comment('Folder read by the scheduled import');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_imported_at')->nullable();
            $table->timestamps();
        });

        Schema::create('attendance_device_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_device_id')->constrained()->cascadeOnDelete();
            $table->string('device_user_id', 50);
            $table->foreignId('employee_id')->nullable()->constrained('employees');
            $table->timestamps();
            $table->unique(['attendance_device_id', 'device_user_id'], 'adu_device_user');
        });

        Schema::create('attendance_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_device_id')->constrained()->cascadeOnDelete();
            $table->string('file_name', 255);
            $table->string('file_hash', 64)->index();
            $table->string('trigger', 20)->default('manual');
            $table->unsignedInteger('rows_read')->default(0);
            $table->unsignedInteger('added')->default(0);
            $table->unsignedInteger('duplicates')->default(0);
            $table->unsignedInteger('unmapped')->default(0);
            $table->json('errors')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
        });

        Schema::create('attendance_punches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('device_user_id', 50)->nullable();
            $table->foreignId('employee_id')->nullable()->constrained('employees');
            $table->dateTime('punched_at');
            $table->string('source', 10)->default('device')->comment('device | manual');
            $table->foreignId('attendance_import_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 255)->nullable()->comment('Why a manual punch was added');
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();
            $table->unique(['attendance_device_id', 'device_user_id', 'punched_at'], 'ap_unique_device_punch');
            $table->index(['employee_id', 'punched_at']);
        });

        Schema::create('attendance_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->date('work_date');
            $table->time('first_in')->nullable();
            $table->time('last_out')->nullable();
            $table->unsignedSmallInteger('punches')->default(0);
            $table->unsignedSmallInteger('worked_minutes')->default(0);
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->unsignedSmallInteger('early_minutes')->default(0);
            $table->unsignedSmallInteger('overtime_minutes')->default(0);
            $table->string('status', 20)->comment('present | missing_punch');
            $table->timestamps();
            $table->unique(['employee_id', 'work_date']);
            $table->index(['work_date', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['attendance_days', 'attendance_punches', 'attendance_imports', 'attendance_device_users', 'attendance_devices'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
