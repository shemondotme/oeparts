<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payment links: a stable, emailable "pay this" address for an order, a custom invoice or a free-standing
 * amount.
 *
 *  - payment_links: one row per link. The address the customer holds is `ref` (public, random) plus an HMAC
 *    of it made with the application key, so the row alone cannot be turned into a working link while the
 *    same URL can be rebuilt for a reminder. `payable_*` points at the order or invoice it settles (NULL =
 *    a stand-alone amount). Amount and currency are frozen when the link is issued.
 *  - payment_link_attempts: every Paysera order opened for a link. A link can be clicked again after the
 *    hosted page expired; a payment arriving for ANY earlier attempt must still be credited, so the webhook
 *    resolves through this table.
 *
 * Additive, idempotent and reversible; nothing existing is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payment_links')) {
            Schema::create('payment_links', function (Blueprint $table) {
                $table->id();
                $table->char('ref', 12)->unique();
                $table->string('payable_type', 40)->nullable();
                $table->unsignedBigInteger('payable_id')->nullable();
                $table->decimal('amount', 12, 2);
                $table->char('currency', 3);
                $table->string('description', 255)->nullable();
                $table->string('payer_email')->nullable();
                $table->string('locale', 5)->default('en');
                $table->string('status', 20)->default('active');
                $table->timestamp('expires_at')->nullable();
                $table->unsignedInteger('sent_count')->default(0);
                $table->timestamp('last_sent_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
                $table->timestamp('paid_at')->nullable();
                $table->decimal('paid_amount', 12, 2)->nullable();
                $table->json('gateway_response')->nullable();
                $table->timestamps();

                $table->index(['payable_type', 'payable_id']);
                $table->index(['status', 'expires_at']);
            });
        }

        if (! Schema::hasTable('payment_link_attempts')) {
            Schema::create('payment_link_attempts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('payment_link_id')->constrained('payment_links')->cascadeOnDelete();
                $table->string('paysera_order_id', 100)->unique();
                $table->text('payment_url');
                $table->string('status', 20)->default('pending');
                $table->json('gateway_response')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_link_attempts');
        Schema::dropIfExists('payment_links');
    }
};
