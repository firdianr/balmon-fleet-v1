<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

test('password reset screen is disabled and redirects to login', function () {
    $this->get('/forgot-password')->assertRedirect('/login');
});

test('password reset link request is blocked', function () {
    Notification::fake();

    $response = $this->post('/forgot-password', ['email' => 'test@example.com']);

    Notification::assertNothingSent();
    $response->assertRedirect('/login');
});
