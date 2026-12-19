<?php

namespace Tests\Feature;

use App\RoadAI\Services\SmsRu;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RoadSmsTest extends TestCase
{
    public function test_settings_replace_duplicates_without_touching_other_values(): void
    {
        $env = "APP_ENV=local\nROADAI_SMS_DRIVER=file\nROADAI_SMS_LIMIT=30\nROADAI_SMS_KEY=old\nROADAI_SMS_DRIVER=smsru\n";
        $this->assertSame("APP_ENV=local\nROADAI_SMS_LIMIT=30\nROADAI_SMS_DRIVER=smsru\nROADAI_SMS_KEY=example-test-key\n", SmsRu::settings($env, 'example-test-key'));
    }

    public function test_diagnostics_do_not_send_a_message(): void
    {
        Http::preventStrayRequests();
        Http::fake(['sms.ru/my/balance' => Http::response(['status' => 'OK', 'balance' => 15])]);
        config(['roadclub.sms' => 'smsru', 'roadclub.sms_key' => 'example-test-key']);
        $this->artisan('roadai:sms')->expectsOutputToContain('Баланс · 15')->doesntExpectOutputToContain('example-test-key')->assertSuccessful();
        Http::assertSentCount(1);
    }

    public function test_rejected_api_id(): void
    {
        Http::fake(['sms.ru/my/balance' => Http::response(['status' => 'ERROR', 'status_code' => 200])]);
        $this->expectExceptionMessage('Проверьте API ID');
        SmsRu::balance('example-test-key');
    }

    public function test_check_per_recipient_status(): void
    {
        config(['roadclub.sms_key' => 'example-test-key']);
        Http::fake(['sms.ru/sms/send' => Http::response(['status' => 'OK', 'sms' => ['79990000000' => ['status' => 'ERROR', 'status_code' => 201]]])]);
        $this->expectExceptionMessage('Недостаточно средств');
        SmsRu::send('+79990000000', '123456');
    }

    public function test_timeout_is_redacted(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: example-test-key'));
        $this->expectExceptionMessageMatches('/^SMS.RU недоступен из контейнера · тайм-аут$/u');
        SmsRu::balance('example-test-key');
    }
}
