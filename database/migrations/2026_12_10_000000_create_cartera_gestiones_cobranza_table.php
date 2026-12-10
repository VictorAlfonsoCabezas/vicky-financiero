<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCarteraGestionesCobranzaTable extends Migration
{
    public function up()
    {
        Schema::create('cartera_gestiones_cobranza', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('credit_folder_detail_id');
            $table->unsignedBigInteger('user_id');
            $table->string('usuario');
            $table->date('fecha_gestion');
            $table->string('canal', 24);
            $table->string('resultado', 32);
            $table->text('nota');
            $table->date('fecha_compromiso')->nullable();
            $table->date('fecha_seguimiento')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'credit_folder_detail_id', 'fecha_gestion', 'id'], 'cartera_gestion_historial_idx');
        });
    }

    public function down()
    {
        Schema::dropIfExists('cartera_gestiones_cobranza');
    }
}
