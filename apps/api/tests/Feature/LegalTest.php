<?php

namespace Tests\Feature;

use App\Support\Agreement;
use App\Support\JsonStore;
use App\Support\Legal;
use Tests\TestCase;

class LegalTest extends TestCase
{
    public function test_starter_pages_are_drafts_that_visitors_cannot_see(): void
    {
        $this->getJson('/api/legal')->assertOk()->assertExactJson([]);
        $this->getJson('/api/legal/terms')->assertNotFound();

        $all = $this->asStaff('admin')->getJson('/api/builder/legal')->assertOk()->json();
        $this->assertSame(['terms', 'privacy', 'cookies'], array_column($all, 'slug'));
        $this->assertStringStartsWith(Legal::DRAFT_MARK, $all[0]['draft']['body']);
        $this->assertNull($all[0]['published']);
    }

    public function test_the_draft_notice_must_come_out_before_publishing(): void
    {
        $this->asStaff('admin')->postJson('/api/builder/legal/terms/publish')->assertStatus(422);
    }

    public function test_staff_edit_and_publish_versions_with_an_effective_date(): void
    {
        $this->asStaff('admin')->putJson('/api/builder/legal/terms', ['title' => 'Terms of Service', 'body' => "## Use\nBe nice.", 'effective_date' => '2027-01-01'])->assertOk();
        $this->getJson('/api/legal/terms')->assertNotFound();

        $this->asStaff('admin')->postJson('/api/builder/legal/terms/publish')->assertOk()->assertJsonPath('published.version', 1);
        $this->getJson('/api/legal/terms')->assertOk()->assertJson(['title' => 'Terms of Service', 'version' => 1, 'effective_date' => '2027-01-01', 'body' => "## Use\nBe nice."]);

        // A new draft doesn't change what visitors see until it is published.
        $this->asStaff('admin')->putJson('/api/builder/legal/terms', ['title' => 'Terms of Service', 'body' => 'Version two.', 'effective_date' => null])->assertOk();
        $this->getJson('/api/legal/terms')->assertJsonPath('version', 1);
        $this->asStaff('admin')->postJson('/api/builder/legal/terms/publish')->assertOk();

        $this->getJson('/api/legal/terms')->assertJson(['version' => 2, 'body' => 'Version two.'])->assertJsonPath('versions.1.version', 1);
        $this->getJson('/api/legal/terms?version=1')->assertJson(['version' => 1, 'body' => "## Use\nBe nice."]);
        $this->getJson('/api/legal')->assertJsonPath('0.slug', 'terms')->assertJsonPath('0.version', 2);
        $this->assertSame(now()->toDateString(), Legal::find('terms')['published']['effective_date']);
    }

    public function test_only_people_with_legal_edit_change_legal_pages(): void
    {
        $this->asStaff('editor')->putJson('/api/builder/legal/terms', ['title' => 'x', 'body' => 'y'])->assertForbidden();
        $this->asStaff('support')->getJson('/api/builder/legal')->assertForbidden();
        $this->putJson('/api/builder/legal/terms', ['title' => 'x', 'body' => 'y'])->assertForbidden();
    }

    public function test_new_legal_pages_can_be_added_and_links_that_run_code_are_refused(): void
    {
        $this->asStaff('admin')->postJson('/api/builder/legal', ['slug' => 'refunds', 'title' => 'Refund Policy'])->assertCreated();
        $this->asStaff('admin')->postJson('/api/builder/legal', ['slug' => 'terms', 'title' => 'Again'])->assertStatus(422);
        $this->asStaff('admin')->postJson('/api/builder/legal', ['slug' => '../etc', 'title' => 'x'])->assertStatus(422);
        $this->asStaff('admin')->putJson('/api/builder/legal/refunds', ['title' => 'Refund Policy', 'body' => 'javascript:alert(1)'])->assertStatus(422);
    }

    public function test_sign_up_records_the_terms_and_privacy_versions_accepted(): void
    {
        $this->asStaff('admin')->putJson('/api/builder/legal/terms', ['title' => 'Terms', 'body' => 'Terms text'])->assertOk();
        $this->asStaff('admin')->postJson('/api/builder/legal/terms/publish')->assertOk();
        $this->flushSession();

        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
        $this->withVerifiedEmail('a@example.com')->postJson('/employeeregistration', [
            'firstName' => 'A', 'email' => 'a@example.com', 'password' => 'long-enough', 'mobile' => '9999999999',
            'signature' => $png, 'agree' => true, 'agreement_version' => Agreement::version(),
        ])->assertOk();

        $user = JsonStore::readArray(JsonStore::privatePath('employeeregistration/user.json'))[0];
        $this->assertSame(1, $user['acceptance']['terms_version']);
        $this->assertNull($user['acceptance']['privacy_version']);
    }

    public function test_cookie_choices_are_recorded_without_the_address(): void
    {
        $res = $this->postJson('/api/consent', ['choices' => ['media' => true, 'security' => false, 'tracking' => true]])->assertOk()->json();
        $this->assertMatchesRegularExpression('/^[0-9a-z]{26}$/', $res['id']);
        $this->assertSame(['necessary' => true, 'media' => true, 'security' => false], $res['choices']);

        $line = trim((string) file_get_contents(glob(JsonStore::privatePath('consents/*.jsonl'))[0]));
        $this->assertStringNotContainsString('127.0.0.1', $line);
        $this->assertStringContainsString('"ip_hash"', $line);
    }
}
