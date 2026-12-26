<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->foreignId('printer_id')->nullable()->after('shop_id')->constrained()->nullOnDelete();
            // The server could not count the pages itself, so the shopkeeper releases the job.
            $table->boolean('needs_review')->default(false)->after('total_amount');
        });
    }

    public function down(): void
    {
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('printer_id');
            $table->dropColumn('needs_review');
        });
    }
};
