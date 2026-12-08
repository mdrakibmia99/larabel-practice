<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_login_and_logout_without_escalating_role(): void
    {
        $register = $this->postJson('/api/v1/auth/register', [
            'name' => 'Example User',
            'email' => 'user@example.com',
            'phone' => '01700000000',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $register->assertCreated()
            ->assertJsonPath('data.user.role', UserRole::USER->value)
            ->assertJsonStructure(['data' => ['token']]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'user@example.com',
            'password' => 'password123',
        ])->assertOk();

        $this->withToken($login->json('data.token'))
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_registration_rejects_role_and_duplicate_email(): void
    {
        User::factory()->create(['email' => 'existing@example.com']);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Attacker',
            'email' => 'new@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => UserRole::SUPER_ADMIN->value,
        ])->assertUnprocessable()->assertJsonValidationErrors('role');

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Duplicate',
            'email' => 'existing@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_invalid_login_and_unauthenticated_profile_fail(): void
    {
        User::factory()->create(['email' => 'user@example.com']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'user@example.com',
            'password' => 'wrong-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->getJson('/api/v1/profile')->assertUnauthorized();
    }

    public function test_user_can_request_password_reset_and_update_profile_avatar(): void
    {
        Notification::fake();
        Storage::fake('uploads');
        $user = User::factory()->create(['email' => 'user@example.com']);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        Notification::assertSentTo($user, ResetPassword::class);

        $this->actingAs($user, 'sanctum')->patch('/api/v1/profile', [
            'name' => 'Updated Name',
            'phone' => '01800000000',
            'avatar' => UploadedFile::fake()->create('avatar.jpg', 100, 'image/jpeg'),
        ])->assertOk()->assertJsonPath('data.name', 'Updated Name');

        $user->refresh();
        $this->assertNotNull($user->avatar_path);
        Storage::disk('uploads')->assertExists($user->avatar_path);
    }
}
