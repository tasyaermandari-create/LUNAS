<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('pesanan', 'whatsapp_status') || !Schema::hasColumn('pesanan', 'whatsapp_error')) {
            Schema::table('pesanan', function (Blueprint $table) {
                if (!Schema::hasColumn('pesanan', 'whatsapp_status')) {
                    $table->string('whatsapp_status', 20)->nullable()->after('catatan');
                }
                if (!Schema::hasColumn('pesanan', 'whatsapp_error')) {
                    $table->text('whatsapp_error')->nullable()->after('whatsapp_status');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pesanan', 'whatsapp_status')) {
            Schema::table('pesanan', function (Blueprint $table) {
                $table->dropColumn(['whatsapp_status', 'whatsapp_error']);
            });
        }
    }
};
