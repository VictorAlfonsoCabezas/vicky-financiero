<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddAsientosAdicionalesAhorro extends Migration
{
    public function up()
    {
        Schema::table('tipo_ahorros', function (Blueprint $table) {
            foreach (['config_plan_deposito_id', 'config_plan_retiro_id'] as $campo) {
                $table->unsignedBigInteger($campo)->nullable();
                $table->foreign($campo)->references('id')->on('config_plan_header')->onDelete('set null');
            }
        });
        Schema::table('customer_movimientos', function (Blueprint $table) {
            $table->unsignedBigInteger('config_plan_ahorro_id')->nullable();
        });
        Schema::table('asientos_header', function (Blueprint $table) {
            // NULL conserva la cardinalidad de los asientos anteriores.
            $table->boolean('adicional_ahorro')->nullable();
            $table->unique(['company_id', 'customer_movimiento_id', 'adicional_ahorro'], 'unico_adicional_ahorro');
        });
    }

    public function down()
    {
        Schema::table('asientos_header', function (Blueprint $table) {
            $table->dropUnique('unico_adicional_ahorro');
            $table->dropColumn('adicional_ahorro');
        });
        Schema::table('customer_movimientos', function (Blueprint $table) {
            $table->dropColumn('config_plan_ahorro_id');
        });
        Schema::table('tipo_ahorros', function (Blueprint $table) {
            foreach (['config_plan_deposito_id', 'config_plan_retiro_id'] as $campo) {
                $table->dropForeign([$campo]);
                $table->dropColumn($campo);
            }
        });
    }
}
