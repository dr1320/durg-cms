<?php

namespace Tests\Unit;

use App\Services\DurgFwApiService;
use PHPUnit\Framework\TestCase;

/* DURG-CMS 3.2.0-rc6 (test CMS-08): the firmware baseline compares the bare product version */
class ReleaseLabelTest extends TestCase
{
    public function test_bare_version(): void
    {
        $this->assertSame('4.0.34', DurgFwApiService::releaseLabel('4.0.34', '26.7.4_134', 'x'));
    }

    public function test_architecture_suffix_is_dropped(): void
    {
        $this->assertSame('4.0.34', DurgFwApiService::releaseLabel('4.0.34-amd64', '26.7.4_134', 'x'));
        $this->assertSame('4.0.34', DurgFwApiService::releaseLabel('4.0.34-aarch64', '', 'x'));
    }

    public function test_other_forms_fall_back_to_the_build(): void
    {
        $this->assertSame('26.7.4_118', DurgFwApiService::releaseLabel('4', '26.7.4_118', 'x'));
        $this->assertSame('26.7.4_134', DurgFwApiService::releaseLabel('4.0.34-evil', '26.7.4_134', 'x'));
        $this->assertSame('x', DurgFwApiService::releaseLabel('', '', 'x'));
    }
}
