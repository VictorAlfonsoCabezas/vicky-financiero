<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreatePeriodosContables extends Migration
{
    public function crearArchivo()
    {
        Schema::create('periodos_contables', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->integer('company_id');
            $t->date('inicio');
            $t->date('fin');
            $t->string('tipo', 10);
            $t->unique(['company_id', 'inicio', 'fin']);
            $t->integer('user_id');
            $t->string('responsable');
            $t->dateTime('cerrado_en');
            $t->text('observaciones')->nullable();
            $t->integer('asientos');
            foreach (['debe', 'haber', 'ingresos', 'gastos', 'resultado'] as $campo) {
                $t->decimal($campo, 22, 2);
            }
            // Una fila inmutable contiene la auditoría, las cuentas y ambos originales.
            $t->longText('cuentas');
            $t->longText('pdf_balance');
            $t->longText('pdf_resultados');
        });
    }

    public function up()
    {
        $this->crearArchivo();
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('permiso_cierre_contable')->default(false);
        });

        foreach (['UPDATE', 'DELETE'] as $evento) {
            DB::unprepared("CREATE TRIGGER periodo_$evento BEFORE $evento ON periodos_contables
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cierre contable definitivo'");
        }

        $this->instalarBloqueos();

        $balance = DB::table('menu')->where('url', '/balance-general')->first();
        if ($balance && !DB::table('menu')->where('url', '/cierres-contables')->exists()) {
            $id = DB::table('menu')->insertGetId([
                'menu_id' => $balance->menu_id, 'nombre' => 'Cierres Contables',
                'url' => '/cierres-contables', 'icono' => 'fa-lock',
                'orden' => DB::table('menu')->where('menu_id', $balance->menu_id)->max('orden') + 1,
            ]);
            foreach (DB::table('menu_rol')->where('menu_id', $balance->id)->pluck('rol_id') as $rol) {
                DB::table('menu_rol')->insert(['rol_id' => $rol, 'menu_id' => $id]);
            }
        }
    }

    public function instalarBloqueos($conReaperturas = false, $reemplazar = false)
    {
        $origen = $conReaperturas
            ? 'periodos_contables p LEFT JOIN reversiones_contables r ON r.periodo_id = p.id WHERE r.periodo_id IS NULL AND'
            : 'periodos_contables WHERE';
        $maria = stripos(DB::selectOne('SELECT VERSION() as motor')->motor, 'MariaDB') !== false;
        foreach (['asientos_header', 'asientos_detalle'] as $tabla) {
            foreach (['INSERT', 'UPDATE', 'DELETE'] as $evento) {
                $nombre = "bloqueo_{$tabla}_$evento";
                if ($reemplazar && !$maria) {
                    DB::unprepared("DROP TRIGGER IF EXISTS $nombre");
                }
                $crear = $reemplazar && $maria ? 'CREATE OR REPLACE' : 'CREATE';
                $sql = "$crear TRIGGER $nombre BEFORE $evento ON $tabla FOR EACH ROW
                    BEGIN DECLARE empresa BIGINT; DECLARE fecha DATE; DECLARE cerrado BIGINT;";
                foreach ($evento == 'UPDATE' ? ['OLD', 'NEW'] : [$evento == 'INSERT' ? 'NEW' : 'OLD'] as $fila) {
                    // El cierre toma el bloqueo exclusivo antes de leer los movimientos.
                    $sql .= " SET empresa = NULL;
                        SELECT id INTO empresa FROM company WHERE id = $fila.company_id LOCK IN SHARE MODE;
                        SET fecha = DATE($fila.fecha_contable);";
                    if ($tabla == 'asientos_detalle') {
                        $sql .= " SELECT company_id, DATE(fecha_contable) INTO empresa, fecha
                            FROM asientos_header WHERE id = $fila.asientos_header_id LOCK IN SHARE MODE;";
                    }
                    $sql .= " SET cerrado = NULL;
                        SELECT id INTO cerrado FROM $origen company_id = empresa
                        AND (fecha BETWEEN inicio AND fin OR DATE($fila.fecha_contable) BETWEEN inicio AND fin)
                        LIMIT 1 LOCK IN SHARE MODE;
                        IF cerrado IS NOT NULL THEN SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Periodo contable cerrado. Registre el ajuste en un periodo abierto.';
                        END IF;";
                }
                DB::unprepared($sql . ' END');
            }
        }
    }

    public function down()
    {
        if (DB::table('periodos_contables')->exists()) {
            throw new RuntimeException('Hay cierres definitivos. No se puede eliminar el historial.');
        }
        foreach (['asientos_header', 'asientos_detalle'] as $tabla) {
            foreach (['INSERT', 'UPDATE', 'DELETE'] as $evento) {
                DB::unprepared("DROP TRIGGER IF EXISTS bloqueo_{$tabla}_$evento");
            }
        }
        $menu = DB::table('menu')->where('url', '/cierres-contables');
        DB::table('menu_rol')->whereIn('menu_id', $menu->pluck('id'))->delete();
        $menu->delete();
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('permiso_cierre_contable');
        });
        Schema::drop('periodos_contables');
    }
}
