<?php

namespace Tests\Unit;

use App\Services\DurgFwApiService;
use PHPUnit\Framework\TestCase;

/* DURG-CMS 3.1: DURG-FW refusals answered with HTTP 200 become readable errors */
class AssertSavedTest extends TestCase
{
    public function test_saved_passes(): void
    {
        DurgFwApiService::assertSaved(['result' => 'saved', 'uuid' => 'x'], 'Create');
        $this->assertTrue(true);
    }

    public function test_password_policy_refusal_is_reported(): void
    {
        try {
            DurgFwApiService::assertSaved([
                'errorTitle' => 'Password policy',
                'errorMessage' => "Password must have at least 12 characters\nPassword should contain at least 3 of the 4 different character groups",
                'errorLevel' => 'error',
            ], 'Failed to create the user on DURG-FW');
            $this->fail('no exception');
        } catch (\Exception $e) {
            $this->assertSame('Failed to create the user on DURG-FW: Password policy: Password must have at least 12 characters; '
                .'Password should contain at least 3 of the 4 different character groups', $e->getMessage());
        }
    }

    public function test_validation_refusal_is_reported_readably(): void
    {
        try {
            DurgFwApiService::assertSaved(['result' => 'failed', 'validations' => ['user.name' => 'A user with this name already exists.']], 'Create');
            $this->fail('no exception');
        } catch (\Exception $e) {
            $this->assertSame('Create: name: A user with this name already exists.', $e->getMessage());
        }
    }

    public function test_non_array_is_an_error(): void
    {
        $this->expectException(\Exception::class);
        DurgFwApiService::assertSaved(null, 'Create');
    }
}
