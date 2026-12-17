<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One payment reminder per unpaid order, a few hours before the unpaid-order sweep would cancel it.
 *
 *  - orders.payment_reminder_sent_at: set the moment the reminder is claimed, so an hourly run can never email
 *    the same order twice
 *  - three settings rows (the settings page saves into existing rows, and a seeder does not re-run on update):
 *      orders.payment_reminder_enabled      reminders on/off (on: the owner asked for them)
 *      orders.payment_reminder_hours_before how long before the cancellation the email goes out
 *      orders.payment_link_validity_days    how long an invoice / stand-alone payment link stays valid
 *
 * Additive, idempotent, reversible.
 */
return new class extends Migration
{
    private const SETTINGS = [
        ['key' => 'payment_reminder_enabled', 'value' => '1', 'type' => 'boolean'],
        ['key' => 'payment_reminder_hours_before', 'value' => '6', 'type' => 'integer'],
        ['key' => 'payment_link_validity_days', 'value' => '30', 'type' => 'integer'],
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'payment_reminder_sent_at')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->timestamp('payment_reminder_sent_at')->nullable();
            });
        }

        foreach (self::SETTINGS as $row) {
            $exists = DB::table('settings')->where('group', 'orders')->where('key', $row['key'])->exists();
            if (! $exists) {
                DB::table('settings')->insert($row + ['group' => 'orders', 'is_encrypted' => false, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('group', 'orders')->whereIn('key', array_column(self::SETTINGS, 'key'))->delete();

        if (Schema::hasColumn('orders', 'payment_reminder_sent_at')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('payment_reminder_sent_at');
            });
        }
    }
};
