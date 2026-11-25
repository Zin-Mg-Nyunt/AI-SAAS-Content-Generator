<?php

use App\Models\User;

test('the ui preview pages are not registered outside the local environment', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/dev/ui')->assertNotFound();
    $this->get('/dev/ui/admin')->assertNotFound();
});
