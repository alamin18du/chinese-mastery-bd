<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name', 60);
            $t->unsignedTinyInteger('rank')->unique();      // matches access_rank on content
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('plan_prices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $t->char('currency', 3);
            $t->string('interval', 12);                     // monthly | quarterly | yearly
            $t->unsignedBigInteger('amount_minor');         // poisha / cents, never floats
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['plan_id', 'currency', 'interval']);
        });
        Schema::create('coupons', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('campaign', 120)->nullable();
            $t->string('type', 10);                         // percent | fixed
            $t->unsignedBigInteger('value');                // percent, or minor units
            $t->char('currency', 3)->nullable();
            $t->foreignId('plan_id')->nullable()->constrained()->cascadeOnDelete();
            $t->unsignedInteger('max_redemptions')->nullable();
            $t->unsignedInteger('per_user_limit')->default(1);
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('plan_id')->constrained()->restrictOnDelete();
            $t->string('status', 16)->index();              // active | cancelled | expired | replaced | refunded
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamp('reminded_at')->nullable();
            $t->string('origin', 16)->default('payment');   // payment | admin | referral
            $t->timestamps();
            $t->index(['user_id', 'status', 'ends_at']);
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->uuid('reference')->unique();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('plan_price_id')->constrained()->restrictOnDelete();
            $t->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $t->string('idempotency_key', 80);
            $t->string('gateway', 20)->index();
            $t->string('status', 20)->default('pending')->index(); // pending | awaiting_review | paid | failed | cancelled | refunded | partially_refunded
            $t->char('currency', 3);
            $t->unsignedBigInteger('subtotal_minor');
            $t->unsignedBigInteger('discount_minor')->default(0);
            $t->unsignedBigInteger('amount_minor');
            $t->unsignedInteger('days_granted')->default(0);
            $t->string('gateway_session', 191)->nullable()->index();
            $t->string('transaction_id', 191)->nullable();
            $t->json('gateway_data')->nullable();
            $t->string('invoice_number', 30)->nullable()->unique();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'idempotency_key']);
            $t->unique(['gateway', 'transaction_id']);
        });
        Schema::create('payment_events', function (Blueprint $t) {
            $t->id();
            $t->string('gateway', 20);
            $t->string('event_key', 191);                   // the same notification twice is stored and handled once
            $t->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $t->string('outcome', 40)->nullable();
            $t->json('payload');
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['gateway', 'event_key']);
        });
        Schema::create('refunds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payment_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('amount_minor');
            $t->string('status', 16);                       // processing | completed | failed
            $t->string('reason', 300);
            $t->string('gateway_reference', 191)->nullable();
            $t->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('coupon_redemptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('payment_id')->unique()->constrained()->cascadeOnDelete();
            $t->timestamps();
        });
        Schema::create('referral_rewards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('referred_id')->unique()->constrained('users')->cascadeOnDelete(); // one reward per new customer
            $t->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('days');
            $t->timestamps();
        });
        Schema::create('blog_posts', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 160)->unique();
            $t->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 16)->default('draft')->index();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
        });
        Schema::create('pages', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 80)->unique();
            $t->string('status', 16)->default('draft');
            $t->timestamps();
        });
        Schema::create('faqs', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('position')->default(0);
            $t->string('status', 16)->default('draft');
            $t->timestamps();
        });
        Schema::create('testimonials', function (Blueprint $t) {
            $t->id();
            $t->string('student_name', 120);
            $t->string('detail', 160)->nullable();
            $t->string('quote', 600);
            $t->boolean('consent_confirmed')->default(false); // only real students who agreed are ever shown
            $t->string('status', 16)->default('draft');
            $t->timestamps();
        });
        Schema::create('announcements', function (Blueprint $t) {
            $t->id();
            $t->string('audience', 16)->default('all');     // all | free | paid
            $t->string('status', 16)->default('draft');
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->timestamps();
        });
        Schema::create('import_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 30);
            $t->string('filename');
            $t->string('path');
            $t->string('status', 16);                       // previewed | committed | rolled_back
            $t->unsignedInteger('total_rows')->default(0);
            $t->unsignedInteger('valid_rows')->default(0);
            $t->unsignedInteger('duplicate_rows')->default(0);
            $t->unsignedInteger('error_rows')->default(0);
            $t->json('errors')->nullable();
            $t->json('created_records')->nullable();
            $t->json('updated_records')->nullable();        // previous values, used by rollback
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['import_batches', 'announcements', 'testimonials', 'faqs', 'pages', 'blog_posts', 'referral_rewards', 'coupon_redemptions', 'refunds', 'payment_events', 'payments', 'subscriptions', 'coupons', 'plan_prices', 'plans'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
