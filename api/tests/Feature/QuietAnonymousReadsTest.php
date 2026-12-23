<?php

declare(strict_types=1);

use App\Models\User;

/**
 * A page fires several reads at once. Each used to open a session of its own and hand back a new session + XSRF pair,
 * overwriting the pair the visitor's first write was about to use (419 on the view count of a listing profile).
 */
function fromTheSite(): array
{
    return ['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/startups'];
}

function cookieNames($response): array
{
    return array_map(fn ($cookie) => $cookie->getName(), $response->headers->getCookies());
}

it('hands no session to a visitor who only reads', function (): void {
    $response = $this->withHeaders(fromTheSite())->getJson('/api/v1/settings/public')->assertOk();

    expect(cookieNames($response))->not->toContain(config('session.cookie'))->not->toContain('XSRF-TOKEN');
});

it('keeps the session of a visitor who already has one', function (): void {
    $response = $this->withHeaders(fromTheSite())->withCredentials()->withCookie(config('session.cookie'), 'an-existing-session')
        ->getJson('/api/v1/settings/public')->assertOk();

    expect(cookieNames($response))->toContain(config('session.cookie'))->toContain('XSRF-TOKEN');
});

it('still opens a session when the visitor writes', function (): void {
    $user = User::factory()->entrepreneur()->create(['password' => 'StrongPass123!']);

    $response = $this->withHeaders(fromTheSite())
        ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'StrongPass123!', 'device_name' => 'web'])
        ->assertOk();

    expect(cookieNames($response))->toContain(config('session.cookie'));
    $this->assertAuthenticatedAs($user, 'web');
});

it('leaves requests from outside the site as they were', function (): void {
    $response = $this->getJson('/api/v1/settings/public')->assertOk();

    expect(cookieNames($response))->not->toContain(config('session.cookie'));
});
