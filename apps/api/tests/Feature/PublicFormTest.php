<?php

namespace Tests\Feature;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\Challenge;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\SolveChallengeOptions;
use App\Access\Accounts;
use App\Mail\DemoEmail;
use App\Security\ApiKeys;
use App\Security\FormToken;
use App\Support\JsonStore;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PublicFormTest extends TestCase
{
    private function enquiry(array $extra = []): array
    {
        return $extra + ['name' => 'Asha', 'email' => 'asha@example.com', 'message' => 'Do you build websites?'];
    }

    public function test_a_guest_must_confirm_their_email_with_a_code_first(): void
    {
        Mail::fake();

        $this->postJson('/enquiry', $this->enquiry())->assertStatus(422)->assertJson(['needs_email_code' => true]);
        $this->postJson('/contact-us', ['subject' => 'Help', 'mail' => 'asha@example.com'])->assertStatus(422)->assertJson(['needs_email_code' => true]);
        $this->assertSame([], JsonStore::readArray(JsonStore::privatePath('enquiry.json')));

        $code = null;
        $this->postJson('/sendemail', ['email' => 'Asha@Example.com'])->assertOk()->assertJson(['sent' => true]);
        Mail::assertSent(DemoEmail::class, function ($m) use (&$code) {
            $code = substr($m->demo, strlen('The OTP is '));

            return true;
        });
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $code);

        $this->postJson('/validateemail', ['emailotp' => $code])->assertJson(['validated' => true]);
        $this->postJson('/enquiry', $this->enquiry())->assertOk();

        // Confirming one address doesn't let the visitor send as someone else.
        $this->postJson('/enquiry', $this->enquiry(['email' => 'boss@example.com']))->assertStatus(422);
    }

    public function test_signed_in_people_need_no_code(): void
    {
        Mail::fake();

        $this->asCustomer('business', 1, 'one@example.com')->postJson('/contact-us', ['subject' => 'Help'])->assertCreated();
        $this->asStaff('support')->postJson('/enquiry', $this->enquiry(['email' => 'support@example.com']))->assertOk();
    }

    public function test_a_code_allows_five_tries_and_expires(): void
    {
        Mail::fake();
        $this->postJson('/sendemail', ['email' => 'a@example.com'])->assertOk();

        foreach (range(1, 5) as $_) {
            $this->postJson('/validateemail', ['emailotp' => '000000'])->assertJson(['validated' => false]);
        }

        $code = null;
        Mail::assertSent(DemoEmail::class, function ($m) use (&$code) {
            $code = substr($m->demo, strlen('The OTP is '));

            return true;
        });
        // Even the right code fails after five wrong ones.
        $this->postJson('/validateemail', ['emailotp' => $code])->assertJson(['validated' => false]);
    }

    public function test_one_address_gets_only_a_few_codes_an_hour(): void
    {
        Mail::fake();
        config(['cms.forms.codes_per_email_hour' => 2]);

        $this->postJson('/sendemail', ['email' => 'victim@example.com'])->assertOk();
        $this->postJson('/sendemail', ['email' => 'victim@example.com'])->assertOk();
        $this->postJson('/sendemail', ['email' => 'victim@example.com'])->assertStatus(429);
        Mail::assertSentCount(2);
    }

    public function test_the_hidden_field_and_the_form_token_stop_bots(): void
    {
        Mail::fake();

        $this->withVerifiedEmail('asha@example.com')->postJson('/enquiry', $this->enquiry(['website' => 'http://spam.example']))->assertStatus(422);

        config(['cms.forms.min_seconds' => 3]);
        $this->withVerifiedEmail('asha@example.com')->postJson('/enquiry', $this->enquiry())->assertStatus(422)->assertJsonPath('message', 'This form has expired. Reload the page and try again.');
        $this->withVerifiedEmail('asha@example.com')->postJson('/enquiry', $this->enquiry(['form_token' => 'made-up']))->assertStatus(422);

        $token = $this->getJson('/api/forms/start')->assertOk()->json('token');
        $this->withVerifiedEmail('asha@example.com')->postJson('/enquiry', $this->enquiry(['form_token' => $token]))->assertStatus(422)->assertJsonPath('message', 'That was quick. Please check the form and send it again.');

        $this->travel(5)->seconds();
        $this->withVerifiedEmail('asha@example.com')->postJson('/enquiry', $this->enquiry(['form_token' => $token]))->assertOk();
        $this->assertNull(FormToken::problem($token));
    }

    public function test_messages_full_of_links_are_refused(): void
    {
        $this->withVerifiedEmail('asha@example.com')->postJson('/enquiry', $this->enquiry([
            'message' => 'Cheap pills https://a.example https://b.example www.c.example http://d.example',
        ]))->assertStatus(422);
    }

    public function test_each_address_can_send_a_form_only_so_often(): void
    {
        Mail::fake();
        config(['cms.forms.per_email_hour' => 2]);

        $this->withVerifiedEmail('asha@example.com')->postJson('/enquiry', $this->enquiry())->assertOk();
        $this->withVerifiedEmail('asha@example.com')->postJson('/enquiry', $this->enquiry())->assertOk();
        $this->withVerifiedEmail('asha@example.com')->postJson('/enquiry', $this->enquiry())->assertStatus(429);
    }

    public function test_turnstile_is_checked_when_it_is_set_up(): void
    {
        Mail::fake();
        config(['services.turnstile.secret' => 'test-secret', 'cms.captcha.provider' => 'turnstile']);
        Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => false])->push(['success' => true])]);

        $this->withVerifiedEmail('asha@example.com')->postJson('/enquiry', $this->enquiry(['cf-turnstile-response' => 'x']))->assertStatus(422);
        $this->withVerifiedEmail('asha@example.com')->postJson('/enquiry', $this->enquiry(['cf-turnstile-response' => 'y']))->assertOk();
        $this->getJson('/api/forms/start')->assertJson(['turnstile' => true, 'captcha' => ['provider' => 'turnstile']]);
    }

    /** Solves an ALTCHA puzzle the way the browser does. */
    private function solve(array $challenge): string
    {
        $altcha = new Altcha(hmacSignatureSecret: 'unused');
        $solution = $altcha->solveChallenge(new SolveChallengeOptions(
            algorithm: new Pbkdf2,
            challenge: Challenge::fromArray($challenge),
        ));

        return base64_encode(json_encode(['challenge' => $challenge, 'solution' => $solution->toArray()]));
    }

    public function test_altcha_proof_of_work_is_needed_and_counts_once(): void
    {
        Mail::fake();
        config(['cms.captcha.provider' => 'altcha', 'cms.captcha.altcha_cost' => 10, 'cms.captcha.altcha_min' => 5, 'cms.captcha.altcha_max' => 20]);

        $challenge = $this->getJson('/api/forms/captcha')->assertOk()->assertJsonPath('provider', 'altcha')->json('altcha');
        $this->assertSame('PBKDF2/SHA-256', $challenge['parameters']['algorithm']);
        $answer = $this->solve($challenge);

        $this->withVerifiedEmail('asha@example.com')->postJson('/enquiry', $this->enquiry())->assertStatus(422);
        $this->withVerifiedEmail('asha@example.com')->postJson('/enquiry', $this->enquiry(['altcha' => base64_encode('{"nope":1}')]))->assertStatus(422);
        $this->withVerifiedEmail('asha@example.com')->postJson('/enquiry', $this->enquiry(['altcha' => $answer]))->assertOk();
        // The same answer can't be used again.
        $this->withVerifiedEmail('asha@example.com')->postJson('/enquiry', $this->enquiry(['altcha' => $answer]))->assertStatus(422);

        // A puzzle signed with another key is refused.
        $other = (new Altcha(hmacSignatureSecret: 'someone-else'))->createChallenge(new CreateChallengeOptions(
            algorithm: new Pbkdf2, cost: 10, counter: 5, expiresAt: time() + 600,
        ))->toArray();
        $this->withVerifiedEmail('asha@example.com')->postJson('/enquiry', $this->enquiry(['altcha' => $this->solve($other)]))->assertStatus(422);

        // Signed-in people and API keys don't solve puzzles.
        $this->asCustomer('business', 1, 'one@example.com')->postJson('/enquiry', $this->enquiry(['email' => 'one@example.com']))->assertOk();
    }

    public function test_with_turnstile_set_visitors_who_refuse_its_cookies_still_pass_with_altcha(): void
    {
        Mail::fake();
        config(['services.turnstile.secret' => 'test-secret', 'cms.captcha.provider' => 'turnstile', 'cms.captcha.altcha_cost' => 10, 'cms.captcha.altcha_min' => 5, 'cms.captcha.altcha_max' => 20]);
        Http::fake();

        $answer = $this->solve($this->getJson('/api/forms/captcha')->json('altcha'));
        $this->withVerifiedEmail('asha@example.com')->postJson('/enquiry', $this->enquiry(['altcha' => $answer]))->assertOk();
        Http::assertNothingSent();
    }

    public function test_an_unknown_captcha_setting_falls_back_to_altcha(): void
    {
        config(['cms.captcha.provider' => 'turnstile']);
        $this->getJson('/api/forms/captcha')->assertJsonPath('provider', 'altcha');
    }

    public function test_an_api_key_with_forms_submit_sends_forms_without_a_code(): void
    {
        Mail::fake();
        $this->asStaff('admin');
        $owner = Accounts::find('staff:admin@example.com');
        $this->flushSession();

        $withScope = ApiKeys::issue($owner, 'Website chat', ['forms.submit'], 30)['key'];
        $without = ApiKeys::issue($owner, 'Reader', [], 30)['key'];

        $this->postJson('/enquiry', $this->enquiry(), ['Authorization' => "Bearer {$without}"])->assertForbidden();
        $this->postJson('/enquiry', $this->enquiry(), ['Authorization' => "Bearer {$withScope}"])->assertOk();

        $saved = JsonStore::readArray(JsonStore::privatePath('enquiry.json'));
        $this->assertSame('Website chat', $saved[0]['via']);
    }

    public function test_sign_up_still_needs_the_code(): void
    {
        $this->postJson('/employeeregistration', ['email' => 'new@example.com'])->assertStatus(422)->assertJson(['needs_email_code' => true]);
    }
}
