<?php

namespace Tests\Feature;

use App\Http\Livewire\ReportesResultados\ReportesResultadosComponent;
use App\Http\Livewire\BalanceGeneral\BalanceGeneralComponent;
use App\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class BalanceGeneralDetalleTest extends TestCase
{
    public function reportes()
    {
        return [[BalanceGeneralComponent::class, false], [ReportesResultadosComponent::class, true]];
    }

    /** @dataProvider reportes */
    public function testElDetalleCuadraConElSaldoYPaginaSoloLosAsientosDeLaSubcuenta($clase, $resultados)
    {
        config([
            'database.default' => 'balance_test',
            'database.connections.balance_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);

        require_once base_path('database/migrations/2026_12_20_120000_create_periodos_contables.php');
        (new \CreatePeriodosContables)->crearArchivo();
        require_once base_path('database/migrations/2026_12_20_160000_versionar_cierres_contables.php');
        (new \VersionarCierresContables)->crearHistorial();
        Schema::create('plan_cuentas', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('company_id');
            $table->string('codigo');
            $table->string('nombre');
            $table->boolean('estado_resultados')->default(false);
            for ($nivel = 1; $nivel <= 7; $nivel++) {
                $table->integer('nivel' . $nivel)->nullable();
            }
        });
        Schema::create('conceptos', function (Blueprint $table) {
            $table->increments('id');
            $table->string('nombre');
        });
        Schema::create('asientos_header', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('company_id');
            $table->dateTime('fecha_contable');
            $table->boolean('status')->default(true);
            $table->string('descripcion');
            $table->integer('concepto_id')->default(1);
        });
        Schema::create('asientos_detalle', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('asientos_header_id');
            $table->integer('company_id')->default(10);
            $table->boolean('status')->default(true);
            $table->integer('plan_cuentas_id');
            $table->boolean('debe_haber');
            $table->decimal('valor', 12, 2);
        });

        DB::table('plan_cuentas')->insert([
            ['id' => 1, 'company_id' => 10, 'codigo' => '1', 'nombre' => 'Activos', 'nivel1' => 1, 'nivel2' => null],
            ['id' => 2, 'company_id' => 10, 'codigo' => '1.1', 'nombre' => 'Caja', 'nivel1' => 1, 'nivel2' => 1],
        ]);
        DB::table('conceptos')->insert(['id' => 1, 'nombre' => 'Diario']);
        DB::table('asientos_header')->insert([
            ['id' => 1, 'company_id' => 10, 'fecha_contable' => '2024-01-31 23:59:59', 'descripcion' => 'Apertura de caja'],
            ['id' => 2, 'company_id' => 10, 'fecha_contable' => '2024-02-01 00:00:00', 'descripcion' => 'Fuera del periodo'],
            ['id' => 3, 'company_id' => 20, 'fecha_contable' => '2024-01-20 00:00:00', 'descripcion' => 'Otra empresa'],
        ]);
        DB::table('asientos_detalle')->insert(array_fill(0, 16, [
            'asientos_header_id' => 1, 'plan_cuentas_id' => 2, 'debe_haber' => true, 'valor' => 10,
        ]));
        DB::table('asientos_detalle')->insert([
            ['asientos_header_id' => 1, 'plan_cuentas_id' => 1, 'debe_haber' => false, 'valor' => 25],
            ['asientos_header_id' => 2, 'plan_cuentas_id' => 2, 'debe_haber' => true, 'valor' => 300],
            ['asientos_header_id' => 3, 'plan_cuentas_id' => 2, 'debe_haber' => true, 'valor' => 500],
        ]);

        $user = new User();
        $user->id = 1;
        $user->company_id = 10;
        $this->actingAs($user);

        if ($resultados) {
            DB::table('plan_cuentas')->update(['estado_resultados' => true, 'nivel1' => 5]);
            DB::table('asientos_detalle')->update(['debe_haber' => DB::raw('1 - debe_haber')]);
        }

        $component = Livewire::test($clase)
            ->assertSee('Ver detalle')
            ->set('fechaInicio', '2024-01-01')
            ->set('fechaFin', '2024-01-31')
            ->call('abrirDetalleBalance', 1)
            ->assertDispatchedBrowserEvent('balance-detalle-abrir')
            ->assertSee('Movimientos directos');

        $detalle = $component->viewData('detalle');
        $this->assertEquals($resultados ? 25 : 160, $detalle['totales']->debe);
        $this->assertEquals($resultados ? 160 : 25, $detalle['totales']->haber);
        $this->assertEquals(135, $detalle['totales']->neto);
        $this->assertEquals($component->viewData('planCuentas')->first()->saldo, $detalle['totales']->neto);
        $this->assertEquals($resultados ? -135 : 135, $detalle['subcuentas']->sum('neto'));

        $component->call('seleccionarSubcuenta', 2)
            ->assertSee('Diario')
            ->assertSee('Apertura de caja')
            ->call('gotoPage', 2, 'detallePage');
        $this->assertCount(1, $component->viewData('detalle')['movimientos']);
        $this->assertEquals(16, $component->viewData('detalle')['movimientos']->total());
        $this->assertEquals(135, $component->viewData('detalle')['totales']->neto);
        $this->assertEquals(1, $component->viewData('planCuentas')->currentPage());

        $component->call('cerrarDetalleBalance');
        $this->assertNull($component->viewData('detalle'));
    }
}
