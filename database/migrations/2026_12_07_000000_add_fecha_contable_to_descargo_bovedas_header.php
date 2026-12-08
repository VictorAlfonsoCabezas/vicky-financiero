<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddFechaContableToDescargoBovedasHeader extends Migration
{
    public function up()
    {
        Schema::table('descargo_bovedas_header', function (Blueprint $table) {
            $table->date('fecha_contable')->nullable();
        });
    }

    public function down()
    {
        Schema::table('descargo_bovedas_header', function (Blueprint $table) {
            $table->dropColumn('fecha_contable');
        });
    }
}
