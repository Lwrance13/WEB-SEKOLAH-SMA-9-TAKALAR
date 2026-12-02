<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_permissions', function (Blueprint $t): void {
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->string('permission', 64);
            $t->unique(['user_id', 'permission']);
            $t->timestamps();
        });

        foreach (['classes', 'subjects', 'students'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($table): void {
                $t->id();
                $t->string('name');
                $t->string('setup_key', 32)->nullable()->unique();
                if ($table === 'subjects') {
                    $t->boolean('is_active')->default(true);
                }
                $t->timestamps();
            });
        }

        Schema::create('class_memberships', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $t->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $t->date('start_date');
            $t->date('end_date')->nullable();
            $t->unique(['student_id', 'start_date']);
            $t->index(['class_id', 'start_date', 'end_date'], 'membership_roster_dates');
            $t->timestamps();
        });

        Schema::create('teaching_assignments', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $t->date('start_date');
            $t->date('end_date')->nullable();
            $t->unique(['user_id', 'class_id', 'start_date'], 'assignment_period_start');
            $t->index(['user_id', 'start_date', 'end_date'], 'assignment_user_dates');
            $t->timestamps();
        });

        Schema::create('schedules', function (Blueprint $t): void {
            $t->id();
            $this->teachingContext($t);
            $t->enum('kind', ['once', 'weekly']);
            $t->date('date')->nullable();
            $t->unsignedTinyInteger('weekday')->nullable();
            $t->date('start_date');
            $t->date('end_date');
            $this->timeslot($t);
            $t->index(['teacher_id', 'start_date', 'end_date'], 'schedule_teacher_dates');
            $t->index(['class_id', 'start_date', 'end_date'], 'schedule_class_dates');
            $t->timestamps();
        });

        Schema::create('meetings', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('schedule_id')->constrained('schedules')->restrictOnDelete();
            $this->teachingContext($t);
            $t->date('date');
            $this->timeslot($t);
            $t->unsignedInteger('version')->default(0);
            $t->boolean('recorded')->default(false);
            $t->unique(['schedule_id', 'date']);
            $t->index(['teacher_id', 'date', 'start_time', 'end_time'], 'meeting_teacher_overlap');
            $t->index(['class_id', 'date', 'start_time', 'end_time'], 'meeting_class_overlap');
            $t->timestamps();
        });

        Schema::create('meeting_rosters', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('meeting_id')->constrained('meetings')->restrictOnDelete();
            $t->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $t->unique(['meeting_id', 'student_id']);
            $t->timestamps();
        });

        $statuses = ['present', 'excused', 'sick', 'absent'];
        Schema::create('attendance_records', function (Blueprint $t) use ($statuses): void {
            $t->id();
            $t->unsignedBigInteger('meeting_id');
            $t->unsignedBigInteger('student_id');
            $t->unique(['meeting_id', 'student_id']);
            $t->foreign(['meeting_id', 'student_id'], 'record_roster_fk')
                ->references(['meeting_id', 'student_id'])->on('meeting_rosters')->restrictOnDelete();
            $t->enum('status', $statuses);
            $t->string('note', 250)->nullable();
            $t->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });

        Schema::create('attendance_corrections', function (Blueprint $t) use ($statuses): void {
            $t->id();
            $t->unsignedBigInteger('meeting_id');
            $t->unsignedBigInteger('student_id');
            $t->index(['meeting_id', 'student_id', 'version'], 'correction_record_version');
            $t->foreign(['meeting_id', 'student_id'], 'correction_record_fk')
                ->references(['meeting_id', 'student_id'])->on('attendance_records')->restrictOnDelete();
            $t->enum('old_status', $statuses)->nullable();
            $t->enum('new_status', $statuses);
            $t->string('old_note', 250)->nullable();
            $t->string('new_note', 250)->nullable();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->string('reason', 500)->nullable();
            $t->unsignedInteger('version');
            $t->timestamp('created_at')->useCurrent();
        });
    }

    private function teachingContext(Blueprint $t): void
    {
        $t->foreignId('teacher_id')->constrained('users')->restrictOnDelete();
        $t->foreignId('class_id')->constrained('classes')->restrictOnDelete();
        $t->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
    }

    private function timeslot(Blueprint $t): void
    {
        $t->time('start_time');
        $t->time('end_time');
        $t->string('period', 30);
    }

    public function down(): void
    {
        foreach (['attendance_corrections', 'attendance_records', 'meeting_rosters', 'meetings', 'schedules',
            'teaching_assignments', 'class_memberships', 'students', 'subjects', 'classes', 'user_permissions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};