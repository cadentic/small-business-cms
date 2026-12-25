<?php

namespace Tests\Feature;

use App\Builder\PageBuilder;
use App\Mail\DemoEmail;
use App\Support\JsonStore;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    public function test_answers_carry_security_headers(): void
    {
        $response = $this->getJson('/api/builder/site')->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString("default-src 'none'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertFalse($response->headers->has('X-Powered-By'));
    }

    public function test_https_answers_ask_browsers_to_stay_on_https(): void
    {
        $this->getJson('https://localhost/api/builder/site')->assertHeader('Strict-Transport-Security');
    }

    public function test_repeated_wrong_passwords_lock_the_account_for_a_while(): void
    {
        JsonStore::write(JsonStore::privatePath('admin.json'), [['email' => 'ana@example.com', 'name' => 'Ana', 'password' => Hash::make('right-password'), 'roles' => ['super_admin']]]);

        foreach (range(1, 5) as $_) {
            $this->postJson('/login', ['email' => 'ana@example.com', 'password' => 'wrong'])->assertStatus(422);
        }

        // Locked: even the right password waits, and a different case of the email doesn't get round it.
        $this->postJson('/login', ['email' => 'ANA@example.com', 'password' => 'right-password'])->assertStatus(429);

        $this->travel(16)->minutes();
        $this->postJson('/login', ['email' => 'ana@example.com', 'password' => 'right-password'])->assertOk();
    }

    public function test_unknown_and_known_emails_get_the_same_answer(): void
    {
        $this->postJson('/login', ['email' => 'nobody@example.com', 'password' => 'x'])->assertStatus(422)->assertJson(['message' => 'Wrong email or password.']);
    }

    public function test_sign_out_is_a_post(): void
    {
        $this->asAdmin()->get('/logout')->assertStatus(405);
        $this->asAdmin()->post('/logout')->assertRedirect('/');
    }

    public function test_links_that_run_code_are_refused_in_page_content(): void
    {
        $builder = app(PageBuilder::class);
        $builder->saveTemplate('inner', ['name' => 'Inner', 'sections' => [['key' => 's1', 'type' => 'hero', 'props' => ['title' => 'Hi']]]]);
        $this->asStaff('editor')->postJson('/api/builder/pages/inner', ['name' => 'about', 'title' => 'About'])->assertCreated();
        $uid = $builder->readPage('inner', 'about')['sections'][0]['uid'];

        foreach (['javascript:alert(1)', ' JaVaScRiPt:alert(1)', "java\tscript:alert(1)", 'javascript&colon;alert(1)', 'data:text/html,<script>alert(1)</script>', 'vbscript:msgbox(1)'] as $bad) {
            $this->asStaff('editor')->putJson("/api/builder/pages/inner/about/sections/{$uid}", ['props' => ['button' => ['text' => 'Go', 'link' => $bad]]])
                ->assertStatus(422);
        }

        $this->asStaff('editor')->postJson('/api/builder/sections', ['name' => 'Bad', 'type' => 'hero', 'props' => ['items' => [['url' => 'javascript:fetch(1)']]]])->assertStatus(422);

        // Ordinary links, pictures as data and the old empty-link placeholder still save.
        $this->asStaff('editor')->putJson("/api/builder/pages/inner/about/sections/{$uid}", ['props' => [
            'button' => ['text' => 'Go', 'link' => 'https://example.com'],
            'mail' => 'mailto:hi@example.com',
            'image' => 'data:image/png;base64,iVBORw0KGgo=',
            'old' => 'javascript:void(0);',
        ]])->assertOk();
    }

    public function test_the_mcp_connector_has_no_session_or_csrf_to_abuse(): void
    {
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertStatus(401)->assertHeader('WWW-Authenticate');
        $this->assertFalse($this->getJson('/api/mcp')->headers->has('Set-Cookie'));
    }

    public function test_email_code_mail_does_not_render_html_it_was_given(): void
    {
        $html = (new DemoEmail('<b>x</b>'))->render();
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $html);
    }

    public function test_each_route_has_its_own_rate_limit(): void
    {
        Mail::fake();

        // Asking for form tokens doesn't use up the allowance for sending email codes.
        foreach (range(1, 8) as $_) {
            $this->getJson('/api/forms/start')->assertOk();
        }
        $this->postJson('/sendemail', ['email' => 'a@example.com'])->assertOk();
    }
}
