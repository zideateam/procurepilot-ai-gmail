<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationOrganizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_an_isolated_organization_for_the_user(): void
    {
        $this->post('/register', [
            'name' => 'Synthetic User',
            'email' => 'synthetic-ui@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect('/dashboard');

        $user = User::where('email', 'synthetic-ui@example.test')->firstOrFail();
        $this->assertNotNull($user->organization_id);
        $this->assertDatabaseHas('organizations', ['id' => $user->organization_id]);
    }
}
