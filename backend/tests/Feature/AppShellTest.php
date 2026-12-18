<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_requires_sign_in(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_dashboard_renders_inside_the_app_shell(): void
    {
        $this->signInWithOrganization(['name' => 'Asha Menon']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Skip to content')
            ->assertSee('aria-label="Main"', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee('data-theme-choice="system"', false)
            ->assertSee('<h1>Dashboard</h1>', false)
            ->assertSee('Asha Menon')
            ->assertSee('Sign out');
    }

    public function test_styleguide_renders_every_component(): void
    {
        $this->get('/styleguide')
            ->assertOk()
            ->assertSee('Fix 2 problems before saving.')
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="registration_no-help registration_no-error"', false)
            ->assertSee('role="switch"', false)
            ->assertSee('status status-success', false)
            ->assertSee('id="demo-modal"', false)
            ->assertSee('id="demo-drawer"', false)
            ->assertSee('₹12,45,000.00');  // Indian digit grouping
    }
}
