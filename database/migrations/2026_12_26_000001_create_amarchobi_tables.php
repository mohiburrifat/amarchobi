<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batches', function (Blueprint $t) {
            $t->id();
            $t->uuid('token')->unique();
            $t->string('source', 10);                 // upload | link
            $t->text('links')->nullable();
            $t->string('status', 12)->default('open'); // open queued working done failed
            $t->string('step', 20)->nullable();
            $t->unsignedInteger('done')->default(0);
            $t->unsignedInteger('total')->default(0);
            $t->string('error', 500)->nullable();
            $t->string('ip', 45)->index();
            $t->timestamp('rights_confirmed_at')->nullable();
            $t->timestamp('expires_at')->nullable()->index();
            $t->timestamp('files_deleted_at')->nullable();
            $t->timestamps();
        });

        Schema::create('photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('ext', 5);
            $t->unsignedInteger('width');
            $t->unsignedInteger('height');
            $t->unsignedBigInteger('bytes');
            $t->string('status', 12)->default('waiting'); // waiting cleaned check none refused failed
            $t->json('boxes')->nullable();
            $t->string('note', 300)->nullable();
            $t->timestamps();
            $t->index(['batch_id', 'status']);
        });

        Schema::create('ip_places', function (Blueprint $t) {
            $t->string('ip', 45)->primary();
            $t->string('city', 100)->nullable();
            $t->string('region', 100)->nullable();
            $t->string('country', 100)->nullable();
            $t->string('network', 150)->nullable();
            $t->timestamps();
        });

        Schema::create('visits', function (Blueprint $t) {
            $t->id();
            $t->string('ip', 45)->index();
            $t->string('path', 190);
            $t->string('referrer', 300)->nullable();
            $t->string('device', 10);
            $t->string('browser', 30);
            $t->string('system', 30);
            $t->string('user_agent', 400)->nullable();
            $t->foreignId('batch_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['visits', 'ip_places', 'photos', 'batches'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
