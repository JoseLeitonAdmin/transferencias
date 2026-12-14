<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('inbound_transfers', function (Blueprint $table) {
            $table->string('origin_name', 140)->nullable();
            $table->string('description', 140)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('inbound_transfers', function (Blueprint $table) {
            $table->dropColumn(['origin_name', 'description']);
        });
    }
};
