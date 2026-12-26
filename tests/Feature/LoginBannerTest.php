<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/* DURG-CMS 3.1 (CC FTA_TAB.1): advisory warning on the sign-in page */
class LoginBannerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\User::create(['name' => 'A', 'email' => 'a@example.test', 'password' => 'Lab-Only-Passw0rd!', 'role' => 'admin']);
    }

    public function test_sign_in_page_shows_the_warning_banner(): void
    {
        $this->get('/login')->assertOk()->assertSee('Authorized use only. All activity is monitored and logged.');
    }

    public function test_banner_can_be_switched_off(): void
    {
        config(['durg-security.banner' => '']);
        $this->get('/login')->assertOk()->assertDontSee('Authorized use only');
    }
}
