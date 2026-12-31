<?php

namespace Tests\Feature;

use App\Models\{AuditLog, Client, ClientLink, RoleAssignment, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ClientLinksTest extends TestCase
{
    use RefreshDatabase;

    private function person(string $name, array $rights): User
    {
        config(['crm.mfa.enforce' => false, "crm.roles.$name" => [$name, 'Sample', $rights]]);
        $u = User::create(['name' => $name, 'email' => $name.'@example.test', 'status' => 'active', 'password' => 'fixture-password-1'] + (Schema::hasColumn('users', 'timezone') ? ['timezone' => 'UTC'] : []));
        RoleAssignment::create(['user_id' => $u->id, 'role' => $name]);
        return $u;
    }

    public function test_only_real_pages_of_that_website_fit(): void
    {
        foreach ([['google', 'https://share.google/abc'], ['google', 'https://g.co/kgs/a'], ['google', 'https://www.google.com/maps?cid=1'], ['facebook', 'https://www.facebook.com/profile.php?id=1'], ['twitter', 'https://x.com/a']] as [$k, $u]) $this->assertTrue(ClientLink::fits($k, $u), $u);
        foreach ([['facebook', 'https://facebook.com.example.test/a'], ['facebook', 'http://facebook.com/a'], ['google', 'javascript:alert(1)'], ['facebook', 'https://facebook.com@example.test/'], ['instagram', 'https://facebook.com/a'], ['other', 'https://x.com/a'], ['twitter', 'https://x.com/"><b>'], ['google', 'https://notgoogle.com/a']] as [$k, $u]) $this->assertFalse(ClientLink::fits($k, $u), $u);
    }

    public function test_saving_keeps_what_is_not_sent_and_is_logged(): void
    {
        $u = $this->person('editor', ['clients.view_all', 'clients.edit']); $c = Client::create(['legal_name' => 'Sample Ltd', 'status' => 'active', 'timezone' => 'Europe/London']);
        ClientLink::create(['client_id' => $c->id, 'kind' => 'tiktok', 'url' => 'https://www.tiktok.com/@sample']);
        $this->actingAs($u);
        $this->post("/clients/$c->id/links", ['links' => ['facebook' => 'https://www.facebook.com/sample']])->assertRedirect();
        $this->assertSame(['facebook' => 'https://www.facebook.com/sample', 'tiktok' => 'https://www.tiktok.com/@sample'], ClientLink::of($c->id));
        $this->post("/clients/$c->id/links", ['links' => ['facebook' => 'https://example.test/x', 'tiktok' => '']])->assertSessionHasErrors('links.facebook');
        $this->assertCount(2, ClientLink::of($c->id));
        $this->post("/clients/$c->id/links", ['links' => ['tiktok' => '']])->assertRedirect();
        $this->assertSame(['facebook'], array_keys(ClientLink::of($c->id)));
        $this->assertSame(2, AuditLog::where('action', 'client.link_saved')->count());
    }

    public function test_a_person_without_the_right_cannot_change_them(): void
    {
        $c = Client::create(['legal_name' => 'Sample Ltd', 'status' => 'active', 'timezone' => 'Europe/London']);
        $u = $this->person('reader', ['clients.view_all']);
        ClientLink::create(['client_id' => $c->id, 'kind' => 'tiktok', 'url' => 'https://www.tiktok.com/@sample']);
        $this->actingAs($u)->get("/clients/$c->id")->assertOk()->assertSee('https://www.tiktok.com/@sample')->assertDontSee('Save links');
        $this->post("/clients/$c->id/links", ['links' => ['facebook' => 'https://www.facebook.com/sample']])->assertForbidden();
        $this->assertSame(1, ClientLink::count());
    }
}
