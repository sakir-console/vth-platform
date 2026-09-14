<?php

it('issues the XSRF-TOKEN cookie the SPA needs before stateful requests', function () {
    $this->get('/sanctum/csrf-cookie')
        ->assertNoContent()
        ->assertCookie('XSRF-TOKEN');
});
