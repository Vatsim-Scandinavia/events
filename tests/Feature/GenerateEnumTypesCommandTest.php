<?php

namespace Tests\Feature;

use Tests\TestCase;

class GenerateEnumTypesCommandTest extends TestCase
{
    public function test_the_typescript_enum_types_match_the_php_enums(): void
    {
        $this->artisan('typescript:enums --check')->assertSuccessful();
    }
}
