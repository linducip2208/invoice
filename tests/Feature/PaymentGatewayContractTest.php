<?php

namespace Tests\Feature;

use App\Models\PaymentGateway;
use App\Services\PaymentGatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Contract tests for the gateway adapters: request shape, auth headers,
 * deterministic signatures, response mapping and fail-closed behaviour.
 *
 * No sandbox credentials needed (Http::fake). A real sandbox run is still
 * required for B1/B2 (provider-side signature and settlement).
 */
class PaymentGatewayContractTest extends TestCase
{
    use RefreshDatabase;

    private function gateway(string $name, array $keys): PaymentGateway
    {
        $gateway = new PaymentGateway([
            'gateway' => $name,
            'name' => ucfirst($name),
            'base_url' => 'https://gw.test',
        ]);

        foreach ($keys as $key => $value) {
            $gateway->setNonEncryptedKey($key, $value);
        }

        return $gateway;
    }

    private function invoiceData(array $overrides = []): array
    {
        return array_merge([
            'channel' => 'bca',
            'order_id' => 'INV-1',
            'invoice_no' => 'INV-1',
            'amount' => 150000,
            'customer_name' => 'Budi',
            'customer_email' => 'budi@example.test',
            'customer_phone' => '0812',
        ], $overrides);
    }

    #[Test]
    public function midtrans_sends_the_expected_charge_payload_and_maps_the_response(): void
    {
        Http::fake(['*' => Http::response([
            'transaction_status' => 'pending',
            'transaction_id' => 'mt-123',
            'redirect_url' => 'https://pay.midtrans.test/abc',
            'va_numbers' => [['va_number' => '8808123456']],
        ])]);

        $result = (new PaymentGatewayService())->createTransaction(
            $this->gateway('midtrans', ['server_key' => 'server-key']),
            $this->invoiceData()
        );

        Http::assertSent(function ($request) {
            return $request->url() === 'https://gw.test/charge'
                && $request->hasHeader('Authorization', 'Basic ' . base64_encode('server-key:'))
                && $request['transaction_details']['order_id'] === 'INV-1'
                && $request['transaction_details']['gross_amount'] === 150000
                && $request['bank_transfer']['bank'] === 'bca'
                && $request['customer_details']['email'] === 'budi@example.test';
        });

        $this->assertFalse($result['success']);
        $this->assertSame('pending', $result['status']);
        $this->assertSame('mt-123', $result['transaction_id']);
        $this->assertSame('https://pay.midtrans.test/abc', $result['payment_url']);
        $this->assertSame('8808123456', $result['va_number']);
    }

    #[Test]
    public function midtrans_qris_uses_the_gopay_payment_type(): void
    {
        Http::fake(['*' => Http::response(['transaction_status' => 'pending'])]);

        (new PaymentGatewayService())->createTransaction(
            $this->gateway('midtrans', ['server_key' => 'k']),
            $this->invoiceData(['channel' => 'qris'])
        );

        Http::assertSent(fn ($request) => $request['payment_type'] === 'gopay');
    }

    #[Test]
    public function xendit_virtual_account_charge_maps_account_number(): void
    {
        Http::fake(['*' => Http::response([
            'id' => 'va-9',
            'account_number' => '99887766',
            'status' => 'PENDING',
        ])]);

        $result = (new PaymentGatewayService())->createTransaction(
            $this->gateway('xendit', ['api_key' => 'xnd-key']),
            $this->invoiceData(['channel' => 'bni'])
        );

        Http::assertSent(function ($request) {
            return $request->url() === 'https://gw.test/callback_virtual_accounts'
                && $request->hasHeader('Authorization', 'Basic ' . base64_encode('xnd-key:'))
                && $request['bank_code'] === 'BNI'
                && $request['expected_amount'] === 150000
                && $request['external_id'] === 'INV-1';
        });

        $this->assertTrue($result['success']);
        $this->assertSame('va-9', $result['transaction_id']);
        $this->assertSame('99887766', $result['va_number']);
    }

    #[Test]
    public function xendit_fails_closed_when_the_provider_rejects_the_charge(): void
    {
        Http::fake(['*' => Http::response(['message' => 'bank not available'], 400)]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Xendit charge failed: bank not available');

        (new PaymentGatewayService())->createTransaction(
            $this->gateway('xendit', ['api_key' => 'xnd-key']),
            $this->invoiceData()
        );
    }

    #[Test]
    public function tripay_signature_is_hmac_of_merchant_order_and_amount(): void
    {
        Http::fake(['*' => Http::response([
            'success' => true,
            'data' => ['reference' => 'T-1', 'status' => 'UNPAID', 'checkout_url' => 'https://tripay.test/x'],
        ])]);

        $result = (new PaymentGatewayService())->createTransaction(
            $this->gateway('tripay', ['api_key' => 'tripay-key', 'api_secret' => 'tripay-secret', 'merchant_id' => 'M-1']),
            $this->invoiceData()
        );

        $expected = hash_hmac('sha256', 'M-1' . 'INV-1' . 150000, 'tripay-secret');

        Http::assertSent(function ($request) use ($expected) {
            return $request->url() === 'https://gw.test/transaction/create'
                && $request->hasHeader('Authorization', 'Bearer tripay-key')
                && $request['signature'] === $expected
                && $request['merchant_ref'] === 'INV-1';
        });

        $this->assertTrue($result['success']);
        $this->assertSame('T-1', $result['transaction_id']);
    }

    #[Test]
    public function duitku_signature_is_sha256_of_merchant_order_amount_and_key(): void
    {
        Http::fake(['*' => Http::response([
            'statusCode' => '00',
            'reference' => 'D-1',
            'paymentUrl' => 'https://duitku.test/pay',
            'vaNumber' => '5511',
        ])]);

        $result = (new PaymentGatewayService())->createTransaction(
            $this->gateway('duitku', ['api_key' => 'duitku-key', 'merchant_id' => 'M-1']),
            $this->invoiceData()
        );

        $expected = hash('sha256', 'M-1' . 'INV-1' . 150000 . 'duitku-key');

        Http::assertSent(function ($request) use ($expected) {
            return $request->url() === 'https://gw.test/inquiry'
                && $request['signature'] === $expected
                && $request['merchantCode'] === 'M-1'
                && $request['paymentAmount'] === 150000;
        });

        $this->assertTrue($result['success']);
        $this->assertSame('D-1', $result['transaction_id']);
        $this->assertSame('PENDING', $result['status']);
    }
}
