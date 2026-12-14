<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('participants', function (Blueprint $table) {
            $table->id();
            $table->char('code', 4)->unique();
            $table->string('name');
            $table->string('base_url');
            $table->string('secret');
            $table->string('status', 10)->default('ACTIVO');
            $table->timestampsTz();
        });

        Schema::create('settlement_cycles', function (Blueprint $table) {
            $table->id();
            $table->date('business_date')->unique();
            $table->string('status', 10)->default('ABIERTO');   // ABIERTO | CERRADO
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('debtor_participant_id')->constrained('participants');
            $table->foreignId('creditor_participant_id')->nullable()->constrained('participants');
            $table->char('creditor_code', 4);                    // conserva el código aunque no sea participante (RC01)
            $table->foreignId('cycle_id')->constrained('settlement_cycles');
            $table->string('msg_id', 35);
            $table->string('end_to_end_id', 35);
            $table->uuid('uetr')->unique();
            $table->char('payload_hash', 64);
            $table->decimal('amount', 18, 2);
            $table->string('status', 10);                        // RECIBIDA ENTREGADA LIQUIDADA RECHAZADA
            $table->string('reason_code', 4)->nullable();
            $table->uuid('correlation_id');
            $table->timestampsTz();

            $table->index('end_to_end_id');
            $table->index('msg_id');
            $table->index(['status', 'created_at']);
        });

        Schema::create('positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_id')->constrained('participants');
            $table->foreignId('cycle_id')->constrained('settlement_cycles');
            $table->decimal('total_debits', 20, 2)->default(0);
            $table->decimal('total_credits', 20, 2)->default(0);
            $table->decimal('net_position', 20, 2)->default(0);
            $table->timestampsTz();

            $table->unique(['participant_id', 'cycle_id']);     // una posición por ciclo
        });

        Schema::create('iso_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->nullable()->constrained('payments');
            $table->foreignId('participant_id')->constrained('participants');
            $table->string('message_type', 16);
            $table->string('direction', 3);
            $table->string('msg_id', 60);
            $table->string('end_to_end_id', 35)->nullable();
            $table->text('xml');
            $table->string('status', 12);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('next_attempt_at')->nullable();
            $table->uuid('correlation_id');
            $table->unsignedInteger('response_ms')->nullable();
            $table->string('detail', 255)->nullable();
            $table->timestampsTz();

            $table->unique(['direction', 'message_type', 'msg_id']);
            $table->index(['status', 'next_attempt_at']);
        });

        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->string('reference_type', 12);
            $table->string('reference_id', 64);
            $table->uuid('correlation_id');
            $table->string('node', 4);
            $table->string('event', 40);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->string('reason', 100)->nullable();
            $table->jsonb('detail')->nullable();
            $table->timestampTz('created_at', 6)->default(DB::raw('clock_timestamp()'));

            $table->index(['reference_type', 'reference_id']);
            $table->index('correlation_id');
        });

        Schema::create('ledger_checks', function (Blueprint $table) {
            $table->id();
            $table->decimal('total_debits', 20, 2);
            $table->decimal('total_credits', 20, 2);
            $table->decimal('difference', 20, 2);
            $table->unsignedInteger('mismatched_accounts')->default(0);
            $table->string('result', 8);
            $table->timestampTz('created_at')->useCurrent();
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION forbid_mutation() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'La tabla % es de solo inserción', TG_TABLE_NAME;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER audit_events_append_only BEFORE UPDATE OR DELETE ON audit_events
                FOR EACH ROW EXECUTE FUNCTION forbid_mutation();
        SQL);
    }

    public function down(): void
    {
        foreach (['ledger_checks', 'audit_events', 'iso_messages', 'positions', 'payments', 'settlement_cycles', 'participants'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::statement('DROP FUNCTION IF EXISTS forbid_mutation()');
    }
};
