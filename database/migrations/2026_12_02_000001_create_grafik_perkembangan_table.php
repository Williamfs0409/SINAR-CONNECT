<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('grafik_perkembangan')) {
            return;
        }

        Schema::create('grafik_perkembangan', function (Blueprint $table): void {
            $table->id();
            $table->integer('id_rombel')->index();
            $table->date('tanggal')->index();
            $table->unsignedTinyInteger('agama_budi_pekerti');
            $table->unsignedTinyInteger('jati_diri');
            $table->unsignedTinyInteger('literasi_steam');
            $table->unsignedTinyInteger('motorik_sosial');
            $table->string('catatan', 255)->nullable();
            $table->integer('id_user_pencatat')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grafik_perkembangan');
    }
};
