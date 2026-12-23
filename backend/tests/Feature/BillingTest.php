<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\PaymentReceipt;
use App\Services\Entitlements;
use App\Services\Settings;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class BillingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Http::preventStrayRequests();
    }

    private function price(string $plan, string $currency = 'BDT', string $interval = 'monthly'): PlanPrice
    {
        return PlanPrice::where(['plan_id' => Plan::where('code', $plan)->value('id'), 'currency' => $currency, 'interval' => $interval])->first();
    }

    private function checkout(User $u, string $plan, string $gateway = 'sandbox', array $x = [], string $currency = 'BDT')
    {
        return $this->actingAs($u)->postJson('/api/v1/billing/checkout', $x + ['price_id' => $this->price($plan, $currency)->id, 'gateway' => $gateway, 'idempotency_key' => (string) Str::uuid()]);
    }

    private function pay(User $u, string $plan, array $x = []): Payment
    {
        $r = $this->checkout($u, $plan, 'sandbox', $x)->assertCreated();
        parse_str(parse_url($r->json('redirect'), PHP_URL_QUERY), $q);
        $this->get($q['paid'])->assertRedirect();

        return Payment::where('reference', $r->json('reference'))->first();
    }

    private function rank(User $u): int
    {
        $this->app->forgetScopedInstances();

        return app(Entitlements::class)->rank($u->fresh());
    }

    public function test_paying_opens_the_plan_and_expiry_closes_it(): void
    {
        $u = User::factory()->create();
        $this->assertSame(0, $this->rank($u));
        $p = $this->pay($u, 'premium');
        $this->assertSame(['paid', 19900, 'BDT'], [$p->status, $p->amount_minor, $p->currency]);
        $this->assertNotNull($p->invoice_number);
        $this->assertSame(2, $this->rank($u));
        Notification::assertSentTo($u, PaymentReceipt::class);
        $this->getJson('/api/v1/lessons/L3-01')->assertJsonPath('data.locked', false);
        $this->travel(31)->days();
        $this->assertSame(0, $this->rank($u));
    }

    public function test_the_browser_cannot_unlock_access_by_itself(): void
    {
        $u = User::factory()->create();
        $r = $this->checkout($u, 'pro')->assertCreated();
        $this->get('/api/v1/payments/sandbox/return?ref='.$r->json('reference').'&outcome=paid')->assertForbidden();
        parse_str(parse_url($r->json('redirect'), PHP_URL_QUERY), $q);
        $this->get(str_replace('outcome=failed', 'outcome=paid', $q['failed']))->assertForbidden();
        $this->assertSame(0, $this->rank($u));
    }

    public function test_double_click_and_double_callback_change_nothing(): void
    {
        $u = User::factory()->create();
        $key = (string) Str::uuid();
        $a = $this->checkout($u, 'basic', 'sandbox', ['idempotency_key' => $key]);
        $b = $this->checkout($u, 'basic', 'sandbox', ['idempotency_key' => $key]);
        $this->assertSame($a->json('reference'), $b->json('reference'));
        parse_str(parse_url($a->json('redirect'), PHP_URL_QUERY), $q);
        $this->get($q['paid']);
        $end = Subscription::where('user_id', $u->id)->value('ends_at');
        $this->get($q['paid'])->assertRedirect();
        $this->assertSame(1, Subscription::where('user_id', $u->id)->count());
        $this->assertEquals($end, Subscription::where('user_id', $u->id)->value('ends_at'));
    }

    public function test_renewal_upgrade_and_downgrade(): void
    {
        $this->freezeTime();
        $u = User::factory()->create();
        $this->pay($u, 'basic');
        $this->pay($u, 'basic');
        $s = Subscription::where('user_id', $u->id)->sole();
        $this->assertEqualsWithDelta(60, now()->diffInDays($s->ends_at), 0.01);

        $this->pay($u, 'premium');   // 60 Basic days are worth 29 Premium days (99 : 199)
        $this->assertSame('replaced', $s->fresh()->status);
        $premium = Subscription::where(['user_id' => $u->id, 'status' => 'active'])->sole();
        $this->assertEqualsWithDelta(59, now()->diffInDays($premium->ends_at), 0.01);

        $this->pay($u, 'basic');     // lower plan waits for its turn
        $this->assertSame(2, $this->rank($u));
        $this->travelTo($premium->ends_at->copy()->addHour());
        $this->assertSame(1, $this->rank($u));
    }

    public function test_cancelling_keeps_access_until_the_end(): void
    {
        $u = User::factory()->create();
        $this->pay($u, 'basic');
        $id = Subscription::where('user_id', $u->id)->value('id');
        $this->actingAs(User::factory()->create())->postJson("/api/v1/billing/subscriptions/$id/cancel")->assertNotFound();
        $this->actingAs($u)->postJson("/api/v1/billing/subscriptions/$id/cancel")->assertOk();
        $this->assertSame(1, $this->rank($u));
    }

    public function test_coupons(): void
    {
        Coupon::create(['code' => 'HALF', 'type' => 'percent', 'value' => 50, 'max_redemptions' => 1]);
        Coupon::create(['code' => 'FREE100', 'type' => 'percent', 'value' => 100]);
        Coupon::create(['code' => 'OLD', 'type' => 'percent', 'value' => 50, 'ends_at' => now()->subDay()]);
        $u = User::factory()->create();
        $this->assertSame(9950, $this->pay($u, 'premium', ['coupon' => 'half'])->amount_minor);
        $this->checkout($u, 'premium', 'sandbox', ['coupon' => 'HALF'])->assertJsonValidationErrors('coupon');
        $this->checkout(User::factory()->create(), 'premium', 'sandbox', ['coupon' => 'HALF'])->assertJsonValidationErrors('coupon');
        $this->checkout($u, 'premium', 'sandbox', ['coupon' => 'OLD'])->assertJsonValidationErrors('coupon');
        $v = User::factory()->create();
        $this->checkout($v, 'pro', 'none', ['coupon' => 'FREE100'])->assertCreated();
        $this->assertSame(3, $this->rank($v));
    }

    public function test_refund_takes_the_days_back(): void
    {
        $u = User::factory()->create();
        $p = $this->pay($u, 'premium');
        $admin = $this->staff('admin');
        $this->actingAs($admin)->postJson("/api/v1/admin/payments/$p->id/refunds", ['amount' => 500, 'reason' => 'too much'])->assertUnprocessable();
        $this->postJson("/api/v1/admin/payments/$p->id/refunds", ['amount' => 50, 'reason' => 'part'])->assertCreated();
        $this->assertSame(2, $this->rank($u));
        $this->postJson("/api/v1/admin/payments/$p->id/refunds", ['amount' => 149, 'reason' => 'rest'])->assertCreated();
        $this->assertSame('refunded', $p->fresh()->status);
        $this->assertSame(0, $this->rank($u));
        $this->postJson("/api/v1/admin/payments/$p->id/refunds", ['amount' => 1, 'reason' => 'again'])->assertUnprocessable();
    }

    public function test_manual_payment_waits_for_a_person(): void
    {
        $u = User::factory()->create();
        $this->checkout($u, 'basic', 'manual')->assertUnprocessable();
        app(Settings::class)->set('manual_payment_instructions', 'Send to 01XXXXXXXXX');
        $ref = $this->checkout($u, 'basic', 'manual')->assertCreated()->json('reference');
        $this->postJson("/api/v1/billing/payments/$ref/manual", ['transaction_id' => 'ABC1234567', 'sender' => '01700000000'])->assertOk();
        $this->assertSame(0, $this->rank($u));
        $p = Payment::where('reference', $ref)->first();
        $other = $this->checkout($v = User::factory()->create(), 'basic', 'manual')->json('reference');
        $this->actingAs($v)->postJson("/api/v1/billing/payments/$other/manual", ['transaction_id' => 'ABC1234567', 'sender' => '1'])->assertJsonValidationErrors('transaction_id');
        $this->actingAs($this->staff('admin'))->postJson("/api/v1/admin/payments/$p->id/decision", ['approve' => true])->assertOk()->assertJsonPath('status', 'paid');
        $this->assertSame(1, $this->rank($u));
    }

    public function test_referral_reward_is_given_once(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create(['referred_by' => $a->id]);
        $this->pay($b, 'basic');
        $this->pay($b, 'basic');
        $this->assertSame(1, $this->rank($a));
        $this->actingAs($a)->getJson('/api/v1/me/referrals')->assertJson(['signed_up' => 1, 'rewarded' => 1, 'days_earned' => 7]);
    }

    private function ssl(): void
    {
        config(['cmbd.payments.sslcommerz' => ['live' => false, 'store_id' => 'test', 'store_password' => 'test']]);
    }

    public function test_sslcommerz_is_confirmed_with_the_validation_api(): void
    {
        $this->ssl();
        Http::fake(function (HttpRequest $r) use (&$amount) {
            if (str_contains($r->url(), 'gwprocess')) {
                return Http::response(['status' => 'SUCCESS', 'sessionkey' => 'S1', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/S1']);
            }

            return Http::response(['status' => 'VALID', 'tran_id' => Payment::latest('id')->value('reference'), 'val_id' => 'V1', 'bank_tran_id' => 'B1', 'currency_type' => 'BDT', 'currency_amount' => $amount, 'risk_level' => '0']);
        });
        $u = User::factory()->create();
        $r = $this->checkout($u, 'premium', 'sslcommerz')->assertCreated();
        $this->assertStringStartsWith('https://sandbox.sslcommerz.com', $r->json('redirect'));
        Http::assertSent(fn ($q) => $q['total_amount'] === '199.00' && $q['tran_id'] === $r->json('reference'));
        $ipn = ['tran_id' => $r->json('reference'), 'val_id' => 'V1', 'status' => 'VALID', 'amount' => '199.00'];

        $amount = '1.00';       // someone paid less than the price
        $this->postJson('/api/v1/webhooks/sslcommerz', $ipn)->assertOk();
        $this->assertSame(0, $this->rank($u));
        $this->assertSame('awaiting_review', Payment::latest('id')->value('status'));

        $amount = '199.00';
        $r = $this->checkout($u, 'premium', 'sslcommerz');
        $ipn['tran_id'] = $r->json('reference');
        $this->postJson('/api/v1/webhooks/sslcommerz', $ipn)->assertOk();
        $this->post('/api/v1/payments/sslcommerz/return', $ipn)->assertRedirect(config('cmbd.frontend_url').'/billing/result?ref='.$ipn['tran_id']);
        $this->assertSame(2, $this->rank($u));
        $this->assertSame(1, Subscription::where('user_id', $u->id)->count());
    }

    public function test_bkash_executes_before_granting(): void
    {
        config(['cmbd.payments.bkash' => ['live' => false, 'app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p']]);
        Http::fake([
            '*/token/grant' => Http::response(['id_token' => 'T']),
            '*/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'P1', 'bkashURL' => 'https://sandbox.payment.bkash.com/P1']),
            '*/execute' => fn () => Http::response(['statusCode' => '0000', 'transactionStatus' => 'Completed', 'trxID' => 'TRX1', 'amount' => '99.00', 'currency' => 'BDT', 'merchantInvoiceNumber' => Payment::latest('id')->value('reference')]),
        ]);
        $u = User::factory()->create();
        $this->checkout($u, 'basic', 'bkash')->assertCreated();
        $this->checkout($u, 'basic', 'bkash', [], 'USD')->assertUnprocessable();
        $this->get('/api/v1/payments/bkash/return?paymentID=P1&status=success')->assertRedirect();
        $this->assertSame(1, $this->rank($u));
        $this->assertDatabaseHas('payments', ['transaction_id' => 'TRX1', 'status' => 'paid']);
    }

    public function test_stripe_webhook_needs_a_valid_signature(): void
    {
        config(['cmbd.payments.stripe' => ['secret' => 'sk', 'webhook_secret' => 'whsec']]);
        Http::fake([
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/cs_1']),
            'api.stripe.com/v1/checkout/sessions/cs_1' => fn () => Http::response(['client_reference_id' => Payment::latest('id')->value('reference'), 'payment_status' => 'paid', 'status' => 'complete', 'payment_intent' => 'pi_1', 'amount_total' => 399, 'currency' => 'usd']),
        ]);
        $u = User::factory()->create();
        $this->checkout($u, 'premium', 'stripe', [], 'USD')->assertCreated();
        $body = json_encode(['id' => 'evt_1', 'data' => ['object' => ['id' => 'cs_1']]]);
        $send = fn ($sig) => $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $sig], $body);
        $t = time();
        $send("t=$t,v1=bad")->assertStatus(400);
        $old = $t - 1000;
        $send("t=$old,v1=".hash_hmac('sha256', "$old.$body", 'whsec'))->assertStatus(400);
        $this->assertSame(0, $this->rank($u));
        $send("t=$t,v1=".hash_hmac('sha256', "$t.$body", 'whsec'))->assertOk();
        $this->assertSame(2, $this->rank($u));
    }

    public function test_sandbox_cannot_run_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->getJson('/api/v1/plans')->assertJsonPath('gateways.BDT', []);
    }
}
