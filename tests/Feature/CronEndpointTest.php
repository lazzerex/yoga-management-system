<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\CoachProfile;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\StudentProfile;
use App\Models\User;
use App\Notifications\ClassReminderNotification;
use App\Notifications\TuitionOverdueNotification;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CronEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = PermissionSeeder::class;

    public function test_returns_404_when_cron_secret_is_not_configured(): void
    {
        config(['services.cron.secret' => null]);

        $this->withToken('any-token')
            ->post('/cron/tuition-due')
            ->assertNotFound();
    }

    public function test_rejects_missing_or_invalid_bearer_token(): void
    {
        config(['services.cron.secret' => 'top-secret-token']);

        $this->post('/cron/tuition-due')->assertForbidden();

        $this->withToken('wrong-token')
            ->post('/cron/tuition-due')
            ->assertForbidden();
    }

    public function test_returns_404_for_unknown_job(): void
    {
        config(['services.cron.secret' => 'top-secret-token']);

        $this->withToken('top-secret-token')
            ->post('/cron/migrate-fresh')
            ->assertNotFound();
    }

    public function test_triggers_tuition_due_command_with_valid_token(): void
    {
        Notification::fake();
        config(['services.cron.secret' => 'top-secret-token']);

        $user = User::factory()->create(['role' => 'member']);
        $profile = StudentProfile::factory()->create(['user_id' => $user->id]);
        Invoice::factory()->overdue()->create([
            'student_profile_id' => $profile->id,
            'status' => 'unpaid',
        ]);

        $this->withToken('top-secret-token')
            ->post('/cron/tuition-due')
            ->assertOk()
            ->assertJson([
                'job' => 'tuition-due',
                'command' => 'notify:tuition-due',
                'exit_code' => 0,
            ]);

        Notification::assertSentTo($user, TuitionOverdueNotification::class);
    }

    public function test_triggers_upcoming_classes_command_with_valid_token(): void
    {
        Notification::fake();
        config(['services.cron.secret' => 'top-secret-token']);

        $coachUser = User::factory()->create(['role' => 'coach']);
        $coachProfile = CoachProfile::factory()->create(['user_id' => $coachUser->id]);
        $session = ClassSession::factory()->create([
            'coach_profile_id' => $coachProfile->id,
            'session_date' => today()->addDay()->toDateString(),
            'status' => 'scheduled',
        ]);

        $memberUser = User::factory()->create(['role' => 'member']);
        $memberProfile = StudentProfile::factory()->create(['user_id' => $memberUser->id]);
        Enrollment::factory()->create([
            'class_session_id' => $session->id,
            'student_profile_id' => $memberProfile->id,
            'status' => 'booked',
        ]);

        $this->withToken('top-secret-token')
            ->post('/cron/upcoming-classes')
            ->assertOk()
            ->assertJson([
                'job' => 'upcoming-classes',
                'command' => 'notify:upcoming-classes',
                'exit_code' => 0,
            ]);

        Notification::assertSentTo($memberUser, ClassReminderNotification::class);
        Notification::assertSentTo($coachUser, ClassReminderNotification::class);
    }
}
