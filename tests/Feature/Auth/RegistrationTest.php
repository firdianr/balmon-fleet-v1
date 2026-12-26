<?php

test('registration screen is disabled and redirects to login', function () {
    $this->get('/register')->assertRedirect('/login');
});

test('public users can not self-register', function () {
    $response = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertGuest();
    $response->assertRedirect('/login');
});

