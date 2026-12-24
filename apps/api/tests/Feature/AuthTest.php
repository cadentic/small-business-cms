<?php

namespace Tests\Feature;

use App\Mail\DemoEmail;
use App\Support\JsonStore;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthTest extends TestCase
{
    private function seedAdmin(): void
    {
        JsonStore::write(JsonStore::privatePath('admin.json'), [[
            'email' => 'admin@example.com',
            'name' => 'Admin',
            'password' => Hash::make('correct-horse'),
            'role' => 'admin',
        ]]);
    }

    public function test_admin_signs_in_with_a_hashed_password(): void
    {
        $this->seedAdmin();

        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'correct-horse'])
            ->assertOk()
            ->assertSeeText('admin');

        $this->assertSame('admin', session('role'));
    }

    public function test_wrong_password_is_refused(): void
    {
        $this->seedAdmin();

        $this->from('/login')
            ->post('/login', ['email' => 'admin@example.com', 'password' => 'nope'])
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Wrong Credentials');

        $this->assertNull(session('role'));
    }

    public function test_unapproved_business_user_cannot_sign_in(): void
    {
        JsonStore::write(JsonStore::privatePath('businessregistration/user.json'), [[
            'id' => 1, 'name' => 'B', 'email' => 'b@example.com', 'password' => Hash::make('secret-pass'),
            'mobile' => '9999999999', 'role' => 'business', 'validated' => false,
        ]]);

        $this->from('/login')
            ->post('/login', ['email' => 'b@example.com', 'password' => 'secret-pass'])
            ->assertSessionHas('error', 'Your account has not been approved by admin');
    }

    public function test_approved_business_user_signs_in(): void
    {
        JsonStore::write(JsonStore::privatePath('businessregistration/user.json'), [[
            'id' => 1, 'name' => 'B', 'email' => 'b@example.com', 'password' => Hash::make('secret-pass'),
            'mobile' => '9999999999', 'role' => 'business', 'validated' => true,
        ]]);

        $this->post('/login', ['email' => 'b@example.com', 'password' => 'secret-pass'])
            ->assertOk()->assertSeeText('client');
    }

    public function test_logout_clears_the_session(): void
    {
        $this->asAdmin()->get('/logout')->assertRedirect('/client_main/client_main_content');
        $this->assertNull(session('role'));
    }

    public function test_email_otp_is_kept_in_the_session_and_checked(): void
    {
        Mail::fake();
        $sent = null;

        $this->post('/sendemail', ['email' => 'new@example.com'])->assertOk();

        Mail::assertSent(DemoEmail::class, function (DemoEmail $mail) use (&$sent) {
            $sent = substr($mail->demo, strlen('The OTP is '));

            return $mail->hasTo('new@example.com');
        });

        $this->assertFileDoesNotExist(public_path('json/emailotp.json'));

        $this->postJson('/validateemail', ['emailotp' => 'wrong'])->assertJson(['validated' => false]);
        $this->postJson('/validateemail', ['emailotp' => $sent])->assertJson(['validated' => true]);
        $this->assertSame('new@example.com', session('verified_email'));
    }

    public function test_registration_needs_a_verified_email(): void
    {
        $this->postJson('/employeeregistration', [
            'firstName' => 'A', 'lastName' => 'B', 'email' => 'a@example.com', 'password' => 'long-enough',
            'mobile' => '9999999999', 'signature' => 'data:image/png;base64,AAAA',
        ])->assertStatus(422);
    }

    public function test_employee_registration_stores_the_account_outside_public(): void
    {
        $png = 'data:image/png;base64,'.base64_encode(base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='
        ));

        $this->withSession(['verified_email' => 'a@example.com'])->postJson('/employeeregistration', [
            'firstName' => 'A', 'lastName' => 'B', 'email' => 'a@example.com', 'password' => 'long-enough',
            'mobile' => '9999999999', 'signature' => $png,
        ])->assertOk()->assertJsonMissingPath('password')->assertJson(['id' => 1, 'validated' => false]);

        $users = JsonStore::read(JsonStore::privatePath('employeeregistration/user.json'));
        $this->assertCount(1, $users);
        $this->assertTrue(Hash::check('long-enough', $users[0]->password));
        $this->assertFileExists(JsonStore::privatePath('employeeregistration/signatures/1.png'));
    }

    public function test_signature_must_be_an_image_data_uri(): void
    {
        $this->withSession(['verified_email' => 'a@example.com'])->postJson('/employeeregistration', [
            'firstName' => 'A', 'email' => 'a@example.com', 'password' => 'long-enough',
            'mobile' => '9999999999', 'signature' => '/etc/passwd',
        ])->assertStatus(422);
    }

    public function test_mobile_otp_is_verified_with_msg91(): void
    {
        config(['services.msg91.key' => 'test-key']);
        Http::fake(['*verifyRequestOTP.php*' => Http::response(['type' => 'success'])]);

        $this->postJson('/validateotp', ['mobile' => '919999999999', 'otp' => '1234'])
            ->assertJson(['validated' => true]);

        $this->assertSame('919999999999', session('verified_mobile'));
    }
}
