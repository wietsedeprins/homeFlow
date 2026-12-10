<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

it('reports healthy when database and cache are reachable', function () {
    $this->getJson('/health')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson([
            'status' => 'ok',
            'checks' => [
                'database' => 'ok',
                'cache' => 'ok',
            ],
        ]);
});

it('returns 503 without leaking error details when the database is unreachable', function () {
    DB::shouldReceive('connection')->andThrow(new RuntimeException('SQLSTATE[08006] host=db.internal password=hunter2'));

    $response = $this->getJson('/health');

    $response->assertStatus(503)
        ->assertJsonPath('status', 'fail')
        ->assertJsonPath('checks.database', 'fail')
        ->assertJsonPath('checks.cache', 'ok');

    expect($response->getContent())
        ->not->toContain('SQLSTATE')
        ->not->toContain('db.internal')
        ->not->toContain('hunter2');
});

it('returns 503 when the cache store is unreachable', function () {
    Cache::shouldReceive('put')->andThrow(new RuntimeException('Connection refused'));

    $this->getJson('/health')
        ->assertStatus(503)
        ->assertJsonPath('checks.cache', 'fail')
        ->assertJsonPath('checks.database', 'ok');
});

it('does not start a session or set cookies', function () {
    $response = $this->get('/health');

    expect($response->headers->getCookies())->toBeEmpty();
});

it('keeps the framework liveness probe available', function () {
    $this->get('/up')->assertOk();
});
