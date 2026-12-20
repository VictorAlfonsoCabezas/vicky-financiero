<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/2026_12_20_120000_create_periodos_contables.php';

class VersionarCierresContables extends Migration
{
    public function crearHistorial()
    {
        if (!Schema::hasColumn('periodos_contables', 'version')) {
            Schema::table('periodos_contables', function (Blueprint $t) {
                $t->unsignedInteger('version')->default(1);
                $t->unique(['company_id','inicio','fin','version'], 'cierre_version');
                $t->dropUnique(['company_id','inicio','fin']);
            });
        }
        if (!Schema::hasTable('reversiones_contables')) {
            Schema::create('reversiones_contables', function (Blueprint $t) {
                $t->unsignedBigInteger('periodo_id')->primary();
                $t->foreign('periodo_id')->references('id')->on('periodos_contables');
                $t->integer('reversado_por');
                $t->string('autor_reversion');
                $t->dateTime('reversado_en');
                $t->text('motivo');
            });
        }
    }

    public function up()
    {
        $this->crearHistorial();
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('permiso_reabrir_periodo')->default(false);
        });
        foreach (['UPDATE','DELETE'] as $evento) {
            DB::unprepared("CREATE TRIGGER reversion_$evento BEFORE $evento ON reversiones_contables
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La auditoria de reapertura es inmutable'");
        }
        (new CreatePeriodosContables)->instalarBloqueos(true, true);
    }

    public function down()
    {
        if (DB::table('reversiones_contables')->exists()) {
            throw new RuntimeException('Hay reaperturas registradas. Se debe conservar el historial.');
        }
        (new CreatePeriodosContables)->instalarBloqueos(false, true);
        Schema::drop('reversiones_contables');
        Schema::table('periodos_contables', function (Blueprint $t) {
            $t->dropUnique('cierre_version');
            $t->unique(['company_id','inicio','fin']);
            $t->dropColumn('version');
        });
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('permiso_reabrir_periodo');
        });
    }
}
