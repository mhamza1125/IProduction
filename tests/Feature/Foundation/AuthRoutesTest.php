<?php

use App\Models\User;

beforeEach(function () {
    seedBase();
});

/** Runs $fn with CSRF checks on (they are skipped while the environment is "testing"). */
function withCsrf(Closure $fn): mixed
{
    app()->detectEnvironment(fn () => 'local');
    try {
        return $fn();
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
}

it('sends a GET to /demo-login to the sign-in page, or the dashboard when signed in, never signing in', function () {
    config(['iproduction.demo_login.enabled' => true, 'iproduction.demo_login.email' => admin()->email]);
    auth()->logout();
    $this->get('/demo-login')->assertRedirect(route('login'));
    $this->assertGuest();

    $this->actingAs(admin())->get('/demo-login')->assertRedirect(route('dashboard'));
});

it('sends a GET to /logout back without signing out', function () {
    $user = admin();
    $this->actingAs($user)->get('/logout')->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
});

it('still answers JSON callers with 405', function () {
    $this->getJson('/demo-login')->assertStatus(405);
});

it('returns an expired sign-in form to the sign-in page with a message', function () {
    config(['iproduction.demo_login.enabled' => true]);
    $response = withCsrf(fn () => $this->post('/demo-login'));
    $response->assertRedirect(route('login'))->assertSessionHasErrors(['login' => 'Your session expired. Please sign in again.']);

    $response = withCsrf(fn () => $this->post(route('login.store'), ['login' => 'x', 'password' => 'y']));
    $response->assertRedirect(route('login'))->assertSessionHasErrors(['login' => 'Your session expired. Please sign in again.']);
    $this->assertGuest();
});

it('signs out even when the page has expired', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $response = withCsrf(fn () => $this->post(route('logout')));
    $response->assertRedirect(route('login'));
    $this->assertGuest();
});

it('signs in with the demo button and lands on the dashboard', function () {
    config(['iproduction.demo_login.enabled' => true, 'iproduction.demo_login.email' => admin()->email]);
    auth()->logout();
    $this->post('/demo-login')->assertRedirect(route('dashboard'));
    $this->assertAuthenticated();
    $this->get(route('dashboard'))->assertOk();
});
