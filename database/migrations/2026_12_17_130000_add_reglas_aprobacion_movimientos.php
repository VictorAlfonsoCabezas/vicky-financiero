<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddReglasAprobacionMovimientos extends Migration
{
    public function up()
    {
        Schema::table('customer_movimientos', function (Blueprint $table) {
            $table->unsignedBigInteger('config_plan_regla_id')->nullable();
        });
        Schema::table('customer_movimiento_solicitud', function (Blueprint $table) {
            $table->json('reglas_aprobacion')->nullable();
        });
    }

    public function down()
    {
        Schema::table('customer_movimiento_solicitud', function (Blueprint $table) {
            $table->dropColumn('reglas_aprobacion');
        });
        Schema::table('customer_movimientos', function (Blueprint $table) {
            $table->dropColumn('config_plan_regla_id');
        });
    }
}
