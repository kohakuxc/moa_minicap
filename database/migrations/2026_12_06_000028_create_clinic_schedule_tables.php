<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctor_weekly_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctor_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 0 (Sunday) .. 6 (Saturday)
            $table->boolean('is_open')->default(true);
            $table->json('slot_times')->nullable(); // ["10:00:00","13:00:00","15:00:00"]
            $table->timestamps();

            $table->index(['doctor_id', 'day_of_week']);
        });

        Schema::create('clinic_closed_dates', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 120);
            $table->boolean('is_recurring')->default(true);
            $table->string('month_day', 5)->nullable()->index(); // MM-DD when recurring
            $table->date('closed_date')->nullable()->index(); // YYYY-MM-DD when one-time
            $table->timestamps();
        });

        $now = now();
        $defaultClosedDates = [
            ['title' => "New Year's Day", 'is_recurring' => true, 'month_day' => '01-01', 'closed_date' => null],
            ['title' => 'New Year Holiday', 'is_recurring' => true, 'month_day' => '01-02', 'closed_date' => null],
            ['title' => "All Saints' Day", 'is_recurring' => true, 'month_day' => '11-01', 'closed_date' => null],
            ['title' => "All Souls' Day", 'is_recurring' => true, 'month_day' => '11-02', 'closed_date' => null],
            ['title' => 'Christmas Eve', 'is_recurring' => true, 'month_day' => '12-24', 'closed_date' => null],
            ['title' => 'Christmas Day', 'is_recurring' => true, 'month_day' => '12-25', 'closed_date' => null],
        ];

        foreach ($defaultClosedDates as $row) {
            DB::table('clinic_closed_dates')->insert(array_merge($row, [
                'created_at' => $now,
                'updated_at' => $now,
            ]));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_closed_dates');
        Schema::dropIfExists('doctor_weekly_schedules');
    }
};
