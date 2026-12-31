<?php

use Tests\Support\PageTestCase;

final class PagesAdministrationTest extends PageTestCase
{
    protected function roles(): array
    {
        return ['super_admin', 'admin', 'inventory_officer'];
    }
}
