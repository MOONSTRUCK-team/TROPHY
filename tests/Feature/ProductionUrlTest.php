<?php

namespace Tests\Feature;

use App\Mail\AccountVerificationMail;
use App\Providers\AppServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ProductionUrlTest extends TestCase
{
    public function test_production_mail_and_signed_links_use_the_public_origin_instead_of_the_request_host(): void
    {
        $publicUrl = 'https://trophy-fon.moonstruck.io';
        $herokuUrl = 'https://trophy-d14604b18dda.herokuapp.com';
        config(['app.url' => $publicUrl]);
        $this->app['env'] = 'production';
        app('url')->setRequest(Request::create($herokuUrl));
        (new AppServiceProvider($this->app))->boot();

        $verificationUrl = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => 123, 'hash' => sha1('fixture@example.test')]);
        $this->assertStringStartsWith($publicUrl.'/email/verify/', $verificationUrl);
        $this->assertTrue(URL::hasValidSignature(Request::create($verificationUrl)));
        $this->assertFalse(URL::hasValidSignature(Request::create(str_replace($publicUrl, $herokuUrl, $verificationUrl))));
        $this->assertStringStartsWith($publicUrl.'/reset-password/', route('password.reset', ['token' => 'fixture']));
        $this->assertStringStartsWith($publicUrl.'/', route('account.mentor'));
        $this->assertStringStartsWith($publicUrl.'/', route('account.opportunities'));

        $message = Mail::mailer('array')->to('owned@example.test')->sendNow(new AccountVerificationMail($verificationUrl))->getOriginalMessage();
        $this->assertStringContainsString('href="'.$publicUrl.'"', $message->getHtmlBody());
        $this->assertStringNotContainsString('herokuapp.com', $message->getHtmlBody());
        $this->assertStringNotContainsString('herokuapp.com', $message->getTextBody());
    }

    public function test_local_and_test_url_generation_keeps_the_local_origin(): void
    {
        $request = Request::create('http://127.0.0.1:8123');
        app('url')->setRequest($request);
        (new AppServiceProvider($this->app))->boot();
        $this->assertSame('http://127.0.0.1:8123/login', route('login'));
    }
}
