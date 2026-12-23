<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackOfficeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_signs_in_with_rightally_and_sees_every_screen(): void
    {
        $this->get('/admin/sso/callback?token='.$this->bridgeToken('admin', 1, 'sso', ['admin_level' => 'super', 'name' => 'Super Admin'], 60))
            ->assertRedirect('/admin');

        $user = User::query()->where('rightally_ref', 'admin:1')->firstOrFail();
        $this->assertSame('super', $user->admin_level);

        foreach (['/admin', '/admin/conversations', '/admin/documents', '/admin/faqs', '/admin/corrections', '/admin/leads',
            '/admin/access-rules', '/admin/website-assistant', '/admin/limits-and-privacy'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_sso_link_cannot_be_reused(): void
    {
        $token = $this->bridgeToken('admin', 1, 'sso', [], 60);
        $this->get('/admin/sso/callback?token='.$token)->assertRedirect('/admin');
        auth()->logout();

        $this->get('/admin/sso/callback?token='.$token)->assertRedirect('/admin/login');
    }

    public function test_agents_cannot_use_back_office_sso(): void
    {
        $this->get('/admin/sso/callback?token='.$this->bridgeToken('agent', 214, 'sso', [], 60))->assertForbidden();
    }

    public function test_chat_token_cannot_be_used_for_sso(): void
    {
        $this->get('/admin/sso/callback?token='.$this->bridgeToken('admin', 1, 'chat'))->assertRedirect('/admin/login');
    }

    public function test_staff_without_settings_rights_cannot_open_settings_or_conversations(): void
    {
        $this->get('/admin/sso/callback?token='.$this->bridgeToken('staff', 7, 'sso', ['staff_perms' => ['dashboard', 'supportView']], 60))
            ->assertRedirect('/admin');

        $this->get('/admin/documents')->assertOk();
        $this->get('/admin/leads')->assertOk();
        $this->get('/admin/access-rules')->assertForbidden();
        $this->get('/admin/website-assistant')->assertForbidden();
        $this->get('/admin/conversations')->assertForbidden();
    }

    public function test_staff_without_back_office_permission_are_refused(): void
    {
        $this->get('/admin/sso/callback?token='.$this->bridgeToken('staff', 8, 'sso', ['staff_perms' => ['supportView']], 60))
            ->assertForbidden();
    }

    public function test_security_headers_are_set(): void
    {
        $this->get('/admin/login')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
