<?php

namespace Tests\Feature;

use App\Access\Accounts;
use App\Mail\Notice;
use App\Support\Agreement;
use App\Support\JsonStore;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private function signUp(array $extra = [])
    {
        return $this->withSession(['verified_email' => 'biz@example.com'])->postJson('/businessregistration', $extra + [
            'firstName' => 'Bina', 'lastName' => 'Rao', 'email' => 'biz@example.com', 'password' => 'long-enough',
            'mobile' => '9999999999', 'businessName' => 'Rao Traders', 'street' => 'MG Road', 'city' => 'Bengaluru', 'country' => 'India', 'pin' => '560001',
            'signature' => self::PNG, 'agree' => true, 'agreement_version' => Agreement::version(),
        ]);
    }

    public function test_the_agreement_is_shown_with_its_version(): void
    {
        $this->getJson('/api/agreement')
            ->assertOk()
            ->assertJsonPath('version', Agreement::version())
            ->assertJsonPath('clauses.0.key', 'terminate')
            ->assertJsonMissing(['<br>']);
    }

    public function test_signing_up_needs_the_agreement_accepted_and_records_it(): void
    {
        Mail::fake();
        $this->signUp(['agree' => false])->assertStatus(422)->assertJsonValidationErrors('agree');
        $this->signUp(['agreement_version' => 'old'])->assertStatus(409);

        $this->asStaff('admin');
        $this->flushSession();
        $this->signUp()->assertOk();

        $account = Accounts::find('business:1');
        $this->assertSame('pending', $account['status']);
        $this->assertSame(Agreement::version(), $account['acceptance']['version']);
        $this->assertSame('127.0.0.1', $account['acceptance']['ip']);
        $this->assertNotEmpty($account['acceptance']['accepted_at']);

        // Staff who approve sign-ups are told; no agreement is sent before approval.
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('admin@example.com') && str_contains($m->title, 'sign-up'));
        Mail::assertNotSent(Notice::class, fn ($m) => $m->hasTo('biz@example.com'));
        $this->assertFileDoesNotExist(JsonStore::privatePath('businessregistration/1.pdf'));
    }

    public function test_approval_is_a_post_sends_the_signed_agreement_and_lets_them_sign_in(): void
    {
        Mail::fake();
        $this->signUp()->assertOk();
        $this->withSession(['registered.businessregistration' => 1])->postJson('/businessproject', ['name' => 'Supply', 'description' => 'Office chairs'])->assertOk();
        $this->flushSession();

        $this->postJson('/login', ['email' => 'biz@example.com', 'password' => 'long-enough'])->assertForbidden();

        $this->asStaff('admin')->get('/api/builder/registrations/business/1/approve')->assertStatus(405);
        $this->asStaff('admin')->getJson('/api/builder/registrations/business/1')->assertOk()->assertJsonPath('project.description', 'Office chairs')->assertJsonMissingPath('account.password');
        $this->asStaff('admin')->postJson('/api/builder/registrations/business/1/approve')->assertOk()->assertJsonPath('status', 'approved');

        $this->assertFileExists(JsonStore::privatePath('businessregistration/1.pdf'));
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('biz@example.com') && $m->title === 'Your account is approved' && $m->attachPath !== null);

        $this->flushSession();
        $this->postJson('/login', ['email' => 'biz@example.com', 'password' => 'long-enough'])->assertOk()->assertSeeText('business');
    }

    public function test_a_declined_sign_up_is_told_why_and_cant_sign_in(): void
    {
        Mail::fake();
        $this->signUp()->assertOk();
        $this->flushSession();

        $this->asStaff('admin')->postJson('/api/builder/registrations/business/1/decline')->assertStatus(422);
        $this->asStaff('admin')->postJson('/api/builder/registrations/business/1/decline', ['reason' => 'We could not verify the GST number'])->assertOk()->assertJsonPath('status', 'declined');
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('biz@example.com') && in_array('Reason: We could not verify the GST number', $m->lines, true));

        $this->flushSession();
        $this->postJson('/login', ['email' => 'biz@example.com', 'password' => 'long-enough'])->assertForbidden()->assertJson(['message' => 'Your registration was not approved.']);
    }
}
