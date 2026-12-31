<?php

use Tests\Support\PageTestCase;

final class PagesOtherRolesTest extends PageTestCase
{
    protected function roles(): array
    {
        return ['branch_manager', 'staff', 'technician', 'auditor'];
    }
}
