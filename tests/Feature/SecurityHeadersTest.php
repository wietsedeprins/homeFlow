<?php

it('sends security headers on web pages', function () {
    $this->get('/')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

it('sends no referrer from pages with a secret token in the URL', function () {
    $this->get('/invitations/'.str_repeat('a', 64))->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get('/reset-password/'.str_repeat('a', 64).'?email=x@example.test')->assertHeader('Referrer-Policy', 'no-referrer');
});
