<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddDetalleLiquidacionToRegistroFormasLiquidacion extends Migration
{
    public function up()
    {
        Schema::table('registro_formas_liquidacion', function (Blueprint $table) {
            $table->json('detalle_liquidacion')->nullable();
        });
    }

    public function down()
    {
        Schema::table('registro_formas_liquidacion', function (Blueprint $table) {
            $table->dropColumn('detalle_liquidacion');
        });
    }
}
