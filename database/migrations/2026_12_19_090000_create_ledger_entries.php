<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every shilling between Oppah and a driver or rider, one row each.
        // Balance: negative = they owe Oppah, positive = Oppah owes them.
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->string('account', 10);            // driver, rider
            $table->string('type', 20);               // commission, payment, payout, cancellation_fee, fee_collected, fee_paid, adjustment
            $table->integer('amount');                // + to them, - from them
            $table->integer('balance_after');
            $table->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 20)->nullable(); // payments: cash_office, mpesa, mixx, airtel, halopesa, bank
            $table->string('reference', 60)->nullable();
            $table->string('note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at');
            $table->index(['user_id', 'account', 'id']);
            $table->index(['type', 'created_at']);
        });

        Schema::table('rider_profiles', fn (Blueprint $t) => $t->integer('balance')->default(0)->after('trips_count'));
        Schema::table('trips', fn (Blueprint $t) => $t->unsignedInteger('previous_fees')->default(0)->after('final_fare'));

        // Opening entries so each driver's history adds up to the balance they already have.
        foreach (DB::table('driver_profiles')->where('balance', '!=', 0)->get(['user_id', 'balance']) as $d) {
            DB::table('ledger_entries')->insert([
                'user_id' => $d->user_id, 'account' => 'driver', 'type' => 'adjustment', 'amount' => $d->balance,
                'balance_after' => $d->balance, 'note' => 'Opening balance', 'created_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        Schema::table('rider_profiles', fn (Blueprint $t) => $t->dropColumn('balance'));
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn('previous_fees'));
    }
};
