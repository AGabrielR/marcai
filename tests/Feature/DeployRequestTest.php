<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Partner;
use App\Models\User;
use App\Services\DeployService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DeployRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'tenant_id' => null, 'active' => true, 'name' => 'Antonio']);
    }

    public function test_the_admin_asks_to_publish_now_and_the_page_shows_the_request(): void
    {
        Storage::fake('local');
        $admin = $this->admin();

        $this->actingAs($admin)->post('http://localhost/admin/saude/publicar')->assertRedirect();

        $this->assertStringStartsWith('Antonio|', Storage::disk('local')->get(DeployService::REQUEST_FILE));

        $this->get('http://localhost/admin/saude')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('deploy.request.by', 'Antonio')
                ->where('deploy.known', false)
                ->has('deploy.window'));
    }

    public function test_only_the_admin_can_ask_for_a_deploy(): void
    {
        Storage::fake('local');
        $partner = Partner::create(['name' => 'Camila', 'active' => true]);
        $seller = User::factory()->create(['role' => UserRole::Vendedor, 'partner_id' => $partner->id, 'active' => true, 'tenant_id' => null]);

        $this->actingAs($seller)->post('http://localhost/admin/saude/publicar')->assertForbidden();
        $this->assertFalse(Storage::disk('local')->exists(DeployService::REQUEST_FILE));
    }

    public function test_the_server_report_shows_what_is_live_and_what_waits_for_the_night(): void
    {
        Storage::fake('local');
        $deploys = app(DeployService::class);

        $deploys->writeStatus(
            "deployed\tabc1234567\tMerge da feat/domicilio\npending\tdef4567890\tDeploy noturno com botão\npending\t\tlinha quebrada\nlixo",
            '2026-10-05T22:10:00Z'
        );

        $status = $deploys->status();

        $this->assertTrue($status['known']);
        $this->assertSame(['sha' => 'abc1234', 'subject' => 'Merge da feat/domicilio'], $status['deployed']);
        $this->assertSame([['sha' => 'def4567', 'subject' => 'Deploy noturno com botão']], $status['pending']);
        $this->assertNotNull($status['deployed_at']);
        $this->assertNull($status['request']);
    }
}
