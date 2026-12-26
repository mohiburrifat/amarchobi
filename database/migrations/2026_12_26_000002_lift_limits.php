<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('batches', fn (Blueprint $t) => $t->longText('links')->nullable()->change());
        Schema::table('photos', function (Blueprint $t) {
            // Size and checksum of the cleaned file, so a ZIP can be streamed without being built first
            $t->char('crc', 8)->nullable()->after('bytes');
            $t->unsignedBigInteger('clean_bytes')->nullable()->after('crc');
        });
    }

    public function down(): void
    {
        Schema::table('photos', fn (Blueprint $t) => $t->dropColumn(['crc', 'clean_bytes']));
    }
};
