<?php

namespace Tests\Unit;

use App\Services\DurgFleetDashboard;
use PHPUnit\Framework\TestCase;

/* DURG-CMS 3.1: the fleet table names the AI model and its accuracy */
class AiLabelTest extends TestCase
{
    public function test_model_and_accuracy(): void
    {
        $this->assertSame('on · language model · 94 %', DurgFleetDashboard::aiLabel(['enabled' => true, 'llm' => true,
            'model' => 'DURG AI language model (e4165e3a71af)', 'accuracy' => ['passed' => 97, 'total' => 103]]));
    }

    /* 3.2.0-rc9: the third-party model name reported by older units is never stored or shown */
    public function test_model_name_is_functional(): void
    {
        $this->assertSame('DURG AI language model (e4165e3a71af)', DurgFleetDashboard::aiModelName('phi-3.5-mini-instruct-q4_k_m 3.5', 'e4165e3a71af97f1'));
        $this->assertSame('DURG AI language model', DurgFleetDashboard::aiModelName('phi-3.5-mini-instruct-q4_k_m 3.5'));
        $this->assertSame('DURG AI language model (e4165e3a71af)', DurgFleetDashboard::aiModelName('DURG AI language model (e4165e3a71af)'));
        $this->assertSame('none loaded', DurgFleetDashboard::aiModelName('none loaded'));
        $this->assertNull(DurgFleetDashboard::aiModelName(null));
    }

    public function test_without_details(): void
    {
        $this->assertSame('on · language model', DurgFleetDashboard::aiLabel(['enabled' => true, 'llm' => true]));
        $this->assertSame('off', DurgFleetDashboard::aiLabel(['enabled' => false, 'installed' => true]));
        $this->assertSame('n/a', DurgFleetDashboard::aiLabel([]));
    }
}
