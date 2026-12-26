<?php

it('redirects root path to login page', function () {
    $this->get('/')->assertRedirect('/login');
});
