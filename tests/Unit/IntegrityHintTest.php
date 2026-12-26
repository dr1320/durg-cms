<?php

namespace Tests\Unit;

use App\Services\DurgAlertRules;
use PHPUnit\Framework\TestCase;

/* DURG-CMS 3.1: the integrity alert names the first changed files */
class IntegrityHintTest extends TestCase
{
    public function test_names_first_three_files_and_the_rest(): void
    {
        $changed = ['changed: /usr/local/www/index.php', 'changed: /usr/local/durgfw/scripts/shell/password.php',
            'missing: /usr/local/etc/inc/auth.inc', 'changed: /usr/local/bin/x'];
        $this->assertSame(' · index.php, password.php, auth.inc, +29 more', DurgAlertRules::fileHint($changed, 32));
    }

    public function test_empty_list_gives_nothing(): void
    {
        $this->assertSame('', DurgAlertRules::fileHint([], 3));
    }
}
