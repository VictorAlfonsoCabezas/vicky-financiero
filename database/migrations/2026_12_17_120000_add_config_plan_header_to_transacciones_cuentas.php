<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddConfigPlanHeaderToTransaccionesCuentas extends Migration
{
    public function up()
    {
        Schema::table('transacciones_cuentas', function (Blueprint $table) {
            $table->unsignedBigInteger('config_plan_header_id')->nullable();
            $table->foreign('config_plan_header_id')->references('id')->on('config_plan_header')->onDelete('set null');
        });
    }

    public function down()
    {
        Schema::table('transacciones_cuentas', function (Blueprint $table) {
            $table->dropForeign(['config_plan_header_id']);
            $table->dropColumn('config_plan_header_id');
        });
    }
}
