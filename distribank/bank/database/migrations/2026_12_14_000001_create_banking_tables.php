<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        DB::statement('CREATE SEQUENCE IF NOT EXISTS account_number_seq START 1');

        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->char('code', 16)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->string('type', 12);                       // CLIENTE | COMPENSACION | CAPITAL
            $table->decimal('balance', 18, 2)->default(0);
            $table->string('status', 10)->default('ACTIVA');  // ACTIVA | BLOQUEADA
            $table->timestampsTz();
        });
        // Última barrera contra sobregiros (RN-02)
        DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_no_overdraft CHECK (type <> 'CLIENTE' OR balance >= 0)");

        Schema::create('transfers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('origin_account_id')->constrained('accounts');
            $table->string('type', 14)->nullable();           // INTRABANCARIA | INTERBANCARIA
            $table->uuid('idempotency_key');
            $table->char('payload_hash', 64);
            $table->string('destination_code', 40);
            $table->decimal('amount', 18, 2)->default(0);
            $table->string('requested_amount', 40);
            $table->string('description', 140)->nullable();
            $table->string('status', 15);
            $table->string('reason', 60)->nullable();
            $table->string('end_to_end_id', 35)->nullable()->unique();
            $table->uuid('uetr')->nullable()->unique();
            $table->uuid('correlation_id');
            $table->timestampsTz();

            $table->unique(['user_id', 'idempotency_key']);
            $table->index(['status', 'updated_at']);
        });
        DB::statement('ALTER TABLE transfers ADD CONSTRAINT transfers_amount_nonneg CHECK (amount >= 0)');

        Schema::create('inbound_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('destination_account_id')->constrained('accounts');
            $table->string('end_to_end_id', 35);
            $table->uuid('uetr')->unique();
            $table->char('origin_bank', 4);
            $table->string('origin_account', 34)->nullable();
            $table->string('msg_id', 35);
            $table->decimal('amount', 18, 2);
            $table->string('status', 12);
            $table->string('reason', 60)->nullable();
            $table->uuid('correlation_id');
            $table->timestampsTz();

            $table->index(['status', 'created_at']);
            $table->index('end_to_end_id');
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->uuid('transfer_id')->nullable();
            $table->foreignId('inbound_transfer_id')->nullable()->constrained('inbound_transfers');
            $table->foreignId('account_id')->constrained('accounts');
            $table->string('entry_type', 7);                  // DEBITO | CREDITO
            $table->decimal('amount', 18, 2);
            $table->decimal('balance_after', 18, 2);
            $table->string('counterparty', 40)->nullable();
            $table->string('memo', 60)->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();

            $table->foreign('transfer_id')->references('id')->on('transfers');
            $table->index(['account_id', 'created_at']);
        });
        DB::statement('ALTER TABLE ledger_entries ADD CONSTRAINT ledger_amount_positive CHECK (amount > 0)');
        DB::statement('CREATE INDEX ledger_entries_account_created_desc ON ledger_entries (account_id, created_at DESC, id DESC)');

        Schema::create('iso_messages', function (Blueprint $table) {
            $table->id();
            $table->uuid('transfer_id')->nullable();
            $table->foreignId('inbound_transfer_id')->nullable()->constrained('inbound_transfers');
            $table->string('message_type', 16);               // pacs.008 | pacs.002
            $table->string('direction', 3);                   // IN | OUT
            $table->string('msg_id', 60);
            $table->string('end_to_end_id', 35)->nullable();
            $table->text('xml');
            $table->string('status', 12);                     // PENDIENTE ENVIADO RECIBIDO FALLIDO CANCELADO
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('next_attempt_at')->nullable();
            $table->uuid('correlation_id');
            $table->unsignedInteger('response_ms')->nullable();
            $table->string('detail', 255)->nullable();
            $table->timestampsTz();

            $table->foreign('transfer_id')->references('id')->on('transfers');
            $table->unique(['direction', 'msg_id']);          // MsgId único por dirección
            $table->index(['status', 'next_attempt_at']);
        });
        DB::statement('ALTER TABLE iso_messages ADD CONSTRAINT iso_messages_one_owner CHECK (transfer_id IS NULL OR inbound_transfer_id IS NULL)');

        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->string('reference_type', 12);             // TRANSFER | INBOUND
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

        Schema::create('revoked_tokens', function (Blueprint $table) {
            $table->id();
            $table->uuid('jti')->unique();
            $table->timestampTz('expires_at');
        });

        Schema::create('ledger_checks', function (Blueprint $table) {
            $table->id();
            $table->decimal('total_debits', 20, 2);
            $table->decimal('total_credits', 20, 2);
            $table->decimal('difference', 20, 2);
            $table->unsignedInteger('mismatched_accounts')->default(0);
            $table->string('result', 8);                      // OK | ERROR
            $table->timestampTz('created_at')->useCurrent();
        });

        // Registros de solo inserción (RF-09.3, 3.4)
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION forbid_mutation() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'La tabla % es de solo inserción', TG_TABLE_NAME;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER audit_events_append_only BEFORE UPDATE OR DELETE ON audit_events
                FOR EACH ROW EXECUTE FUNCTION forbid_mutation();
            CREATE TRIGGER ledger_entries_append_only BEFORE UPDATE OR DELETE ON ledger_entries
                FOR EACH ROW EXECUTE FUNCTION forbid_mutation();
        SQL);
    }

    public function down(): void
    {
        foreach (['ledger_checks', 'revoked_tokens', 'audit_events', 'iso_messages', 'ledger_entries', 'inbound_transfers', 'transfers', 'accounts'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::statement('DROP SEQUENCE IF EXISTS account_number_seq');
        DB::statement('DROP FUNCTION IF EXISTS forbid_mutation()');
    }
};
