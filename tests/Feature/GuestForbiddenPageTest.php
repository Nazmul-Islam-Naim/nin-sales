<?php

namespace Tests\Feature;

use Tests\TestCase;

class GuestForbiddenPageTest extends TestCase
{
    // A guest hitting a forbidden URL outside auth (e.g. /storage/...) must get a 403 page, not a 500.
    public function test_guest_gets_403_not_500_on_storage_path(): void
    {
        $this->get('/storage/backups/nothing.sql')->assertForbidden();
    }
}
