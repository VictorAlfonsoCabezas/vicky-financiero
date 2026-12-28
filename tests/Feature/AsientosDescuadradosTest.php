<?php

namespace Tests\Feature;

use App\Http\Middleware\AdvertirAsientosDescuadrados;
use App\Http\Livewire\Creditos\CreditosComponet;
use App\Models\{CartolaDetail, CartolaHeader, CreditFolderAudit, CustomerTipoAhorros, FormasPago, TipoAhorros};
use App\Models\{AsientosDetalle, AsientosHeader, Company, Conceptos, ConfigPlanDetalle, ConfigPlanHeader, CreditFolderDetail, CreditFolderHeader, Customer, CustomerHistorial, CustomerMovimiento, CustomerMovimientoSolicitud, DescargoBovedasHeader, Gastos, GastosFormaPagos, GastosPlanCuentas, PlanCuentas, Prestamos, TypeTransaction, Utilidad, WhaEnvios};
use App\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AsientosDescuadradosTest extends TestCase
{
    public function testEntregaConEncajeEnCuentaAcreditaElValorRetenidoUnaVezPorCredito()
    {
        foreach ([\App\Models\Bancos::class, CartolaDetail::class, CartolaHeader::class, CreditFolderAudit::class, CustomerTipoAhorros::class, FormasPago::class, TipoAhorros::class] as $class) {
            $model = new $class;
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->increments('id');
                foreach (array_diff($model->getFillable(), ['id']) as $field) {
                    $table->string($field)->nullable();
                }
                $table->timestamps();
            });
        }
        Company::create(['id' => 10, 'contabilidad' => 1, 'fecha_inicio_contable' => '2020-01-01', 'cartola_a' => 10]);
        $cliente = Customer::create(['company_id' => 10, 'nombres' => 'Ana', 'code' => 'SOC-1']);
        $prestamo = Prestamos::create(['company_id' => 10, 'lleva_contabilidad' => 1, 'plan_cuenta_id' => 1]);
        $forma = FormasPago::create(['company_id' => 10, 'credito_descargo_boveda' => 0]);
        $tipoDescargo = TipoAhorros::create(['company_id' => 10, 'descargo_creditos' => 1, 'status' => 1]);
        $descargo = CustomerTipoAhorros::create(['company_id' => 10, 'customer_id' => $cliente->id,
            'tipo_ahorros_id' => $tipoDescargo->id, 'codigo' => '0000000001', 'status' => 1]);
        Conceptos::create(['id' => 1, 'company_id' => 10, 'nombre' => 'DIARIO']);
        Conceptos::create(['id' => 2, 'company_id' => 10, 'nombre' => 'EGRESO']);
        \App\Models\Bancos::create(['id' => 4, 'company_id' => 10, 'status' => 1]);
        PlanCuentas::where('id', 1)->update(['codigo' => '1.4.02.25', 'prestamo' => 1, 'tiempo_inicio' => 361, 'status' => 1]);
        PlanCuentas::where('id', 2)->update(['banco_id' => 4, 'codigo' => '1.1.03.01', 'prestamo' => 1, 'status' => 1]);
        $otroBanco = PlanCuentas::create(['company_id' => 10, 'banco_id' => 5, 'codigo' => '1.1.03.02', 'prestamo' => 1, 'status' => 1]);
        $enc = ConfigPlanHeader::create(['company_id' => 10, 'type_transaction_id' => 1, 'concepto_id' => 2, 'status' => 1]);
        foreach ([1, 2, $otroBanco->id] as $plan) {
            ConfigPlanDetalle::create(['company_id' => 10, 'config_plan_header_id' => $enc->id,
                'plan_cuentas_id' => $plan, 'debe_haber' => $plan === 1 ? 1 : 0, 'status' => 1]);
        }
        $pasivo = PlanCuentas::create(['company_id' => 10, 'codigo' => '2.1.01', 'status' => 1]);
        TypeTransaction::create(['id' => 1, 'company_id' => 10, 'name_corto' => 'ENC', 'action' => 'R', 'afecta' => 'E', 'status' => 1]);
        TypeTransaction::create(['id' => 2, 'company_id' => 10, 'name_corto' => 'SE', 'status' => 1]);
        TypeTransaction::create(['id' => 3, 'company_id' => 10, 'name_corto' => 'DNC', 'action' => 'S', 'afecta' => 'C', 'status' => 1]);
        $config = ConfigPlanHeader::create(['company_id' => 10, 'type_transaction_id' => 3, 'status' => 1]);
        ConfigPlanDetalle::create(['company_id' => 10, 'config_plan_header_id' => $config->id,
            'plan_cuentas_id' => $pasivo->id, 'debe_haber' => 0, 'status' => 1]);

        $datosCredito = ['company_id' => 10, 'customer_id' => $cliente->id, 'tipo_prestamo' => $prestamo->id,
            'status' => 'APROBADO', 'valor_solicitado' => 500, 'encaje' => 1, 'tipo_pago' => 'MENSUAL', 'cuotas_pagar' => 18,
            'encaje_credito_cuenta' => 'CUENTA', 'encaje_valor' => 80, 'cuenta_contable_id' => 1];
        $credito = CreditFolderHeader::create($datosCredito + ['code' => 'CR-01']);
        $componente = new class extends CreditosComponet {
            public function descargarBalorBoveda($id) {}
            public function seleccionarCliente($id) {}
        };
        $componente->formaPagoEntregaCredito = $forma->id;
        $componente->cuenta_credito = $descargo->id;
        $componente->banco_id = 4;
        $componente->documento_desembolso = 'BANCO-01';
        $componente->creditoDineroEntregar = $credito->id;

        $componente->entregarDinero();
        $this->assertSame('APROBADO', $credito->fresh()->status);
        $this->assertSame(0, CustomerMovimiento::count());

        TipoAhorros::create(['company_id' => 20, 'cuenta_encaje' => 1, 'status' => 1]);
        $encaje = TipoAhorros::create(['company_id' => 10, 'cuenta_encaje' => 1, 'status' => 1]);

        DB::unprepared("CREATE TRIGGER rechazar_cartola BEFORE INSERT ON cartola_details
            BEGIN SELECT RAISE(ABORT, 'Error de cartola simulado'); END");
        $componente->entregarDinero();
        $this->assertSame('APROBADO', $credito->fresh()->status);
        $this->assertSame(0, CustomerMovimiento::count());
        $this->assertSame(0, CustomerTipoAhorros::where('tipo_ahorros_id', $encaje->id)->count());
        DB::unprepared('DROP TRIGGER rechazar_cartola');

        $duplicado = ConfigPlanDetalle::create(['company_id' => 10, 'config_plan_header_id' => $enc->id,
            'plan_cuentas_id' => 2, 'debe_haber' => 0, 'status' => 1]);
        $componente->entregarDinero();
        $this->assertSame('APROBADO', $credito->fresh()->status);
        $this->assertSame(0, CustomerMovimiento::count());
        $this->assertSame(0, AsientosHeader::count());
        $this->assertEmpty(request()->attributes->get('asientos_descuadrados'));
        $duplicado->delete();

        $componente->entregarDinero();
        $this->assertSame('ENTREGADO', $credito->fresh()->status);
        $entrega = CustomerMovimiento::where('type_transaction_id', 1)->firstOrFail();
        $asientoEntrega = AsientosHeader::where('customer_movimiento_id', $entrega->id)->firstOrFail();
        foreach ([false, true] as $recalcular) {
            if ($recalcular) AsientosHeader::recalcularAsientos($entrega->id);
            $this->assertTrue(AsientosHeader::estaCuadrado($asientoEntrega->id));
            $this->assertEquals([1, 2], $asientoEntrega->detalles()->pluck('plan_cuentas_id')->all());
        }
        $cuenta = CustomerTipoAhorros::where('tipo_ahorros_id', $encaje->id)->firstOrFail();
        $this->assertEquals($cliente->id, $cuenta->customer_id);
        $this->assertSame('0000000002', $cuenta->codigo);
        $this->assertEquals(420, CustomerMovimiento::where('type_transaction_id', 1)->value('valor_movimiento'));

        $abono = CustomerMovimiento::where('type_transaction_id', 3)->firstOrFail();
        $this->assertEquals($cuenta->id, $abono->customer_tipo_ahorro_id);
        $this->assertEquals(80, CustomerHistorial::where('customer_tipo_ahorro_id', $cuenta->id)->value('valor_movimiento'));
        $this->assertEquals(80, CartolaDetail::where('customer_movimientos_id', $abono->id)->value('saldo_transaction'));
        $asiento = AsientosHeader::where('customer_movimiento_id', $abono->id)->firstOrFail();
        AsientosHeader::recalcularAsientos($abono->id);
        $this->assertTrue(AsientosHeader::estaCuadrado($asiento->id));
        $this->assertEquals($pasivo->id, $asiento->detalles()->where('debe_haber', false)->value('plan_cuentas_id'));

        $componente->entregarDinero();
        $this->assertSame(1, CustomerMovimiento::where('type_transaction_id', 3)->count());
        $otroCredito = CreditFolderHeader::create($datosCredito + ['code' => 'CR-02']);
        $componente->creditoDineroEntregar = $otroCredito->id;
        $componente->entregarDinero();
        $this->assertSame(1, CustomerTipoAhorros::where('tipo_ahorros_id', $encaje->id)->count());
        $this->assertEquals(160, CustomerHistorial::where('customer_tipo_ahorro_id', $cuenta->id)->sum('valor_movimiento'));
    }

    public function testGuardarAsientoCorrigeLaPalabraReestructuracion()
    {
        $asiento = AsientosHeader::create(['company_id' => 10, 'manual' => 1,
            'descripcion' => 'REESTRUCCTURACION de crédito']);
        $this->assertSame('REESTRUCTURACION de crédito', $asiento->fresh()->descripcion);
        $this->assertStringContainsString('REESTRUCTURACION de crédito', $asiento->fresh()->observacion);
        $detalle = AsientosDetalle::create(['company_id' => 10, 'asientos_header_id' => $asiento->id,
            'observacion' => 'REESTRUCCTURACION de crédito']);
        $this->assertSame('REESTRUCTURACION de crédito', $detalle->fresh()->observacion);
    }

    public function testRecalculoDesdeTodosModulosCorrigeNombreDeOperacion()
    {
        $datos = $this->configurarMovimiento();
        TypeTransaction::where('id', 1)->update(['name' => 'REESTRUCCTURACION']);
        $movimiento = CustomerMovimiento::create($datos);
        DB::table('asientos_header')->update(['observacion' => null]);
        $componente = new \App\Http\Livewire\TodosModulos\TodosModulosComponent;
        $componente->recalcularAsiento($movimiento->id);
        $texto = AsientosHeader::first()->observacion;
        $this->assertStringContainsString('REESTRUCTURACION', $texto);
        $this->assertStringNotContainsString('REESTRUCCTURACION', $texto);
    }

    /** @dataProvider recalculosDesdeTodosModulos */
    public function testTodosModulosPersisteObservacionAlRecalcular($masivo, $observacionAnterior)
    {
        $datos = $this->configurarMovimiento();
        $datos['code'] = 'MOV-RECALCULO-01';
        $datos['customer_name'] = 'Cliente de recálculo';
        $datos['observation'] = 'Abono en efectivo';
        TypeTransaction::where('id', 1)->update(['name' => 'Abono de ahorro']);
        $movimiento = CustomerMovimiento::create($datos);
        $id = AsientosHeader::first()->id;
        DB::table('asientos_header')->where('id', $id)->update(['observacion' => $observacionAnterior]);
        DB::table('customer_movimientos')->where('id', $movimiento->id)->update(['valor_movimiento' => 250]);

        $componente = new \App\Http\Livewire\TodosModulos\TodosModulosComponent;
        if ($masivo) {
            $componente->fechaInicio = '2026-10-01';
            $componente->fechaFin = '2026-10-31';
            $componente->calcularTodosAsientos();
        } else {
            $componente->recalcularAsiento($movimiento->id);
        }

        $asiento = AsientosHeader::findOrFail($id);
        $this->assertSame(1, AsientosHeader::count());
        $this->assertStringContainsString('Cliente: Cliente de recálculo', $asiento->observacion);
        $this->assertStringContainsString('Abono de ahorro por 250.00', $asiento->observacion);
        $this->assertStringContainsString('MOV-RECALCULO-01', $asiento->observacion);
    }

    public function recalculosDesdeTodosModulos()
    {
        return [[false, null], [false, 'Observación anterior'], [true, null], [true, 'Observación anterior']];
    }

    public function testTodosModulosCompletaObservacionDeAsientoGeneralExistente()
    {
        $this->configurarMovimiento();
        $asiento = AsientosHeader::create(['company_id' => 10, 'manual' => 0,
            'descripcion' => 'Ajuste general de prueba', 'fecha_contable' => '2026-10-13',
            'fecha_creacion' => '2026-10-13', 'user_created' => 1, 'status' => 1]);
        DB::table('asientos_header')->where('id', $asiento->id)->update(['observacion' => null]);
        $componente = new \App\Http\Livewire\TodosModulos\TodosModulosComponent;
        $componente->recalcularAsientoGeneral($asiento->id, 1);
        $texto = $asiento->fresh()->observacion;
        $this->assertStringContainsString('Usuario:', $texto);
        $this->assertStringContainsString('Ajuste general de prueba', $texto);
        $this->assertStringContainsString('Sin movimiento asociado', $texto);
    }

    public function testObservacionIdentificaClienteOperacionYMovimiento()
    {
        DB::table('customer_movimientos')->insert(['id' => 50, 'company_id' => 10,
            'code' => 'MOV-050', 'customer_id' => 8, 'customer_name' => 'María López',
            'type_transaction_name' => 'Abono de ahorro', 'customer_tipo_ahorro_id' => 1,
            'valor_movimiento' => 150, 'observation' => 'Depósito en efectivo']);
        $asiento = AsientosHeader::create(['company_id' => 10, 'customer_movimiento_id' => 50,
            'descripcion' => 'ASIENTO AUTOMATICO']);
        $texto = $asiento->fresh()->observacion;
        foreach (['Ahorros - Cliente: María López', 'Abono de ahorro por 150.00', 'Depósito en efectivo', 'MOV-050 (ID 50)'] as $parte) {
            $this->assertStringContainsString($parte, $texto);
        }
        $this->assertSame('ASIENTO AUTOMATICO', $asiento->descripcion);
        DB::table('customer_movimientos')->where('id', 50)->update(['valor_movimiento' => 200]);
        $asiento->save();
        $this->assertStringContainsString('200.00', $asiento->fresh()->observacion);
    }

    public function testObservacionManualIdentificaUsuarioYSinMovimiento()
    {
        User::insert(['id' => 1, 'company_id' => 10, 'firstname' => 'Carlos', 'lastname' => 'Pérez']);
        $asiento = AsientosHeader::create(['company_id' => 10, 'manual' => 1,
            'user_created' => 1, 'descripcion' => 'Ajuste del saldo de caja']);
        $texto = $asiento->fresh()->observacion;
        $this->assertStringContainsString('Asientos manuales - Usuario: Carlos Pérez', $texto);
        $this->assertStringContainsString('Ajuste del saldo de caja', $texto);
        $this->assertStringContainsString('Movimiento: Sin movimiento asociado', $texto);
    }

    public function testObservacionGeneralConservaContextoDeOrigen()
    {
        $asiento = new AsientosHeader(['company_id' => 10, 'user_created' => 1]);
        $asiento->contextoObservacion = ['modulo' => 'Créditos', 'customer_name' => 'Ana Ruiz',
            'operacion' => 'Se contabilizaron intereses por 45.00 del crédito CR-25'];
        $asiento->save();
        $texto = $asiento->fresh()->observacion;
        $this->assertStringContainsString('Créditos - Cliente: Ana Ruiz', $texto);
        $this->assertStringContainsString('crédito CR-25', $texto);
        $recargado = $asiento->fresh();
        $recargado->status = 1;
        $recargado->save();
        $this->assertSame($texto, $recargado->fresh()->observacion);
    }

    public function testObservacionNoConsultaMovimientoDeOtraEmpresa()
    {
        DB::table('customer_movimientos')->insert(['id' => 50, 'company_id' => 99,
            'code' => 'PRIVADO', 'customer_name' => 'Cliente privado']);
        $asiento = AsientosHeader::create(['company_id' => 10, 'customer_movimiento_id' => 50]);
        $this->assertStringNotContainsString('PRIVADO', $asiento->observacion);
        $this->assertStringNotContainsString('Cliente privado', $asiento->observacion);
    }

    public function testObservacionPagoAgrupadoIncluyeTodosLosCodigos()
    {
        TypeTransaction::create(['id' => 9, 'company_id' => 10, 'name_corto' => 'PC', 'name' => 'Pago de crédito']);
        foreach ([51 => 100, 52 => 25] as $id => $valor) {
            DB::table('customer_movimientos')->insert(['id' => $id, 'company_id' => 10,
                'code' => 'MOV-' . $id, 'customer_name' => 'Ana Ruiz', 'type_transaction_id' => 9,
                'credit_folder_details_id' => 7, 'valor_movimiento' => $valor, 'status' => 1]);
        }
        $asiento = AsientosHeader::create(['company_id' => 10, 'customer_movimiento_id' => 51]);
        $this->assertStringContainsString('MOV-51 (ID 51), MOV-52 (ID 52)', $asiento->observacion);
        $this->assertStringContainsString('Total de movimientos de la cuota: 125.00', $asiento->observacion);
    }

    public function test_alterna_debe_y_haber_sin_perder_importe_ni_modificar_otra_fila()
    {
        $component = new \App\Http\Livewire\Asientos\AsientosComponent;
        $otra = ['debe_haber' => false, 'debe' => '0.00', 'haber' => '75.20'];
        $component->asientos = [
            ['debe_haber' => true, 'debe' => '177.70', 'haber' => '0.00'],
            $otra,
        ];
        foreach (['Haber', 'Debe', 'Debe', 'Haber', 'Haber', 'Debe'] as $lado) {
            $component->actualizarDebHaber(0, $lado);
            $this->assertSame($lado === 'Debe', $component->asientos[0]['debe_haber']);
            $this->assertSame($lado === 'Debe' ? '177.70' : '0.00', $component->asientos[0]['debe']);
            $this->assertSame($lado === 'Haber' ? '177.70' : '0.00', $component->asientos[0]['haber']);
            $this->assertSame($otra, $component->asientos[1]);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'asientos_test', 'database.connections.asientos_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        require_once base_path('database/migrations/2026_12_20_120000_create_periodos_contables.php');
        (new \CreatePeriodosContables)->crearArchivo();
        require_once base_path('database/migrations/2026_12_20_160000_versionar_cierres_contables.php');
        (new \VersionarCierresContables)->crearHistorial();
        foreach ([\App\Models\OperacionesDescargoBovedas::class, \App\Models\RegistroFormasPago::class] as $clase) {
            $modelo = new $clase;
            Schema::create($modelo->getTable(), function (Blueprint $table) use ($modelo) {
                $table->increments('id');
                foreach ($modelo->getFillable() as $campo) {
                    if ($campo !== 'id') $table->string($campo)->nullable();
                }
                $table->timestamps();
            });
        }
        foreach ([AsientosDetalle::class, AsientosHeader::class, Company::class, Conceptos::class, ConfigPlanDetalle::class, ConfigPlanHeader::class, CreditFolderDetail::class, CreditFolderHeader::class, Customer::class, CustomerHistorial::class, CustomerMovimiento::class, CustomerMovimientoSolicitud::class, DescargoBovedasHeader::class, Gastos::class, GastosFormaPagos::class, GastosPlanCuentas::class, PlanCuentas::class, Prestamos::class, TypeTransaction::class, Utilidad::class, WhaEnvios::class, User::class] as $class) {
            $model = new $class;
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->increments('id');
                foreach (array_unique(array_merge($model->getFillable(), $model instanceof Gastos ? ['fecha_emision'] : [])) as $field) {
                    if ($field !== 'id') $table->string($field)->nullable();
                }
                $table->timestamps();
            });
        }
        $user = new User;
        $user->id = 1;
        $user->company_id = 10;
        $this->actingAs($user);
        request()->attributes->set('asientos_descuadrados', []);
        ConfigPlanHeader::create(['id' => 1, 'company_id' => 10, 'operaciones_descargo_bovedas_id' => 1, 'status' => 1]);
        foreach ([1 => true, 2 => false] as $id => $debe) {
            PlanCuentas::create(['id' => $id, 'company_id' => 10, 'banco_id' => $debe ? null : 2]);
            ConfigPlanDetalle::create(['company_id' => 10, 'config_plan_header_id' => 1,
                'plan_cuentas_id' => $id, 'debe_haber' => $debe ? 1 : 0, 'campo_foraneo' => 'valor', 'status' => 1]);
        }
        DB::table('descargo_bovedas_header')->insert(['id' => 1, 'company_id' => 10,
            'operaciones_descargo_bovedas_id' => 1, 'estado' => 'FINALIZADO', 'status' => 1,
            'bancos_id' => 1, 'valor' => 100, 'fecha_creacion' => '2026-10-13']);
    }

    public function testEntregaDeValoresNoGeneraAsientoDeBovedaEnNingunaFormaDePago()
    {
        Schema::create('formas_pago', function (Blueprint $table) {
            $table->increments('id');
            $table->boolean('credito_descargo_boveda');
        });
        Company::create(['id' => 10, 'contabilidad' => 1, 'fecha_inicio_contable' => '2020-01-01']);
        DB::table('operaciones_descargo_bovedas')->insert(['id' => 2, 'company_id' => 10, 'nombre_corto' => 'EVC']);
        foreach ([0, 1] as $efectivo) {
            $forma = DB::table('formas_pago')->insertGetId(['credito_descargo_boveda' => $efectivo]);
            $credito = DB::table('credit_folder_headers')->insertGetId(['company_id' => 10, 'forma_pago_id' => $forma]);
            $descargo = DescargoBovedasHeader::create(['company_id' => 10, 'credit_folder_header_id' => $credito,
                'operaciones_descargo_bovedas_id' => 2, 'estado' => 'FINALIZADO', 'status' => 1,
                'valor' => 100, 'fecha_creacion' => '2026-10-13']);
            $asientos = AsientosHeader::where('descargo_bovedas_header_id', $descargo->id);
            $this->assertSame(0, $asientos->count());
            $resultado = AsientosHeader::recalcularAsientosBovedas($descargo->id);
            $this->assertSame('204', $resultado['code']);
            $this->assertSame(0, $asientos->count());
        }
    }

    public function testUnbalancedEntryIsSavedAndRecalculationDoesNotDuplicateIt()
    {
        $result = AsientosHeader::recalcularAsientosBovedas(1);
        $this->assertSame('200', $result['code']);
        $this->assertTrue($result['warning']);
        $this->assertSame(1, AsientosHeader::count());
        $this->assertSame(1, AsientosDetalle::count());
        $this->assertFalse(AsientosHeader::estaCuadrado($result['asiento_id']));
        $this->assertStringContainsString('Diferencia: 100.00', $result['msg']);
        AsientosHeader::recalcularAsientosBovedas(1);
        $this->assertSame(1, AsientosHeader::count());
        $this->assertCount(1, request()->attributes->get('asientos_descuadrados'));
    }

    public function testInitialVaultLoadKeepsItsAccountingDateWhenRecalculated()
    {
        Company::create(['id' => 10, 'contabilidad' => 1, 'fecha_inicio_contable' => '2026-01-01']);
        PlanCuentas::where('id', 2)->update(['banco_id' => 1]);

        $component = new \App\Http\Livewire\DescargoBovedasHeader\DescargoBovedasHeaderComponent;
        $component->banco_id = 1;
        $component->boveda_id = 1;
        $component->operacion_id = 1;
        $component->valor = 100;
        $component->fecha_contable_carga = '2026-02-15';
        $component->storeCarga();

        $carga = DescargoBovedasHeader::where('observacion', 'CARGA INICIAL')->firstOrFail();
        $this->assertSame('2026-02-15', $carga->fecha_contable);
        $this->assertSame(date('Y-m-d'), substr($carga->fecha_creacion, 0, 10));

        $asientos = AsientosHeader::where('descargo_bovedas_header_id', $carga->id)->get();
        $this->assertCount(1, $asientos);
        $asiento = $asientos->first();
        $this->assertSame('2026-02-15', $asiento->fecha_contable);
        AsientosHeader::recalcularAsientosBovedas($carga->id);
        $this->assertSame('2026-02-15', $asiento->fresh()->fecha_contable);
        $this->assertSame(
            ['2026-02-15', '2026-02-15'],
            AsientosDetalle::where('asientos_header_id', $asiento->id)->pluck('fecha_contable')->all()
        );
    }

    public function testTransactionCommitsWithItsUnbalancedAutomaticEntry()
    {
        Company::create(['id' => 10, 'contabilidad' => 1, 'fecha_inicio_contable' => '2026-01-01']);
        Conceptos::create(['id' => 1, 'company_id' => 10, 'nombre' => 'DIARIO']);
        Conceptos::create(['id' => 2, 'company_id' => 10, 'nombre' => 'EGRESO']);
        TypeTransaction::create(['id' => 1, 'company_id' => 10, 'name_corto' => 'PRUEBA']);
        ConfigPlanHeader::where('id', 1)->update(['type_transaction_id' => 1, 'concepto_id' => 1]);
        ConfigPlanDetalle::query()->update(['campo_foraneo' => 'valor_movimiento']);
        DB::transaction(function () {
            $movimiento = CustomerMovimiento::create(['company_id' => 10, 'type_transaction_id' => 1,
                'valor_movimiento' => 100, 'banco_id' => 1, 'date_created' => '2026-10-13',
                'hour_created' => '12:00:00', 'status' => 1]);
            $result = AsientosHeader::recalcularAsientos($movimiento->id);
            $this->assertSame('200', $result['code']);
            $this->assertTrue($result['warning']);
        });
        $this->assertSame(1, CustomerMovimiento::count());
        $this->assertSame(1, AsientosHeader::count());
        $this->assertSame(1, AsientosDetalle::count());
        $this->assertEquals(100, AsientosHeader::totales(AsientosHeader::first()->id)['debe']);
    }

    public function testLivewireGetsWarningAlongsideExistingSuccessEvent()
    {
        $request = request();
        $request->headers->set('X-Livewire', 'true');
        $response = (new AdvertirAsientosDescuadrados)->handle($request, function () {
            AsientosHeader::recalcularAsientosBovedas(1);
            return new JsonResponse(['effects' => ['dispatches' => [['event' => 'alerta', 'data' => ['color' => 'success']]]]]);
        });
        $events = $response->getData(true)['effects']['dispatches'];
        $this->assertCount(2, $events);
        $this->assertSame('asiento-descuadrado', $events[1]['event']);
    }

    public function testRolledBackEntryDoesNotNotify()
    {
        $request = request();
        $request->headers->set('X-Livewire', 'true');
        $response = (new AdvertirAsientosDescuadrados)->handle($request, function () {
            DB::beginTransaction();
            AsientosHeader::recalcularAsientosBovedas(1);
            DB::rollBack();
            return new JsonResponse(['effects' => []]);
        });
        $this->assertArrayNotHasKey('dispatches', $response->getData(true)['effects']);
    }

    public function testRedirectKeepsWarningForNextPage()
    {
        $request = request();
        $request->setLaravelSession(app('session.store'));
        (new AdvertirAsientosDescuadrados)->handle($request, function () {
            AsientosHeader::recalcularAsientosBovedas(1);
            return redirect('/asientos');
        });
        $this->assertCount(1, $request->session()->get('asientos_descuadrados'));
    }

    public function testBalancedEntryHasNoWarning()
    {
        PlanCuentas::where('id', 2)->update(['banco_id' => 1]);
        $result = AsientosHeader::recalcularAsientosBovedas(1);
        $this->assertSame('200', $result['code']);
        $this->assertArrayNotHasKey('warning', $result);
        $this->assertTrue(AsientosHeader::estaCuadrado(AsientosHeader::first()->id));
        $this->assertEmpty(request()->attributes->get('asientos_descuadrados'));
    }

    private function configurarMovimiento()
    {
        Company::create(['id' => 10, 'contabilidad' => 1, 'fecha_inicio_contable' => '2026-01-01']);
        Conceptos::create(['id' => 1, 'company_id' => 10, 'nombre' => 'DIARIO']);
        Conceptos::create(['id' => 2, 'company_id' => 10, 'nombre' => 'EGRESO']);
        TypeTransaction::create(['id' => 1, 'company_id' => 10, 'name_corto' => 'PRUEBA']);
        ConfigPlanHeader::where('id', 1)->update(['type_transaction_id' => 1, 'concepto_id' => 1]);
        ConfigPlanDetalle::query()->update(['campo_foraneo' => 'valor_movimiento']);
        return ['company_id' => 10, 'type_transaction_id' => 1, 'valor_movimiento' => 100,
            'banco_id' => 1, 'date_created' => '2026-10-13', 'hour_created' => '12:00:00', 'status' => 1];
    }

    public function testIngresoSeleccionaCajaSinBancoYBancoEnTransferencia()
    {
        $datos = $this->configurarMovimiento();
        TypeTransaction::whereKey(1)->update(['name_corto' => 'IN']);
        PlanCuentas::whereKey(1)->update(['codigo' => '1.1.01.05.01']);
        PlanCuentas::whereKey(2)->update(['codigo' => '2.1.01.35.01', 'banco_id' => null]);
        PlanCuentas::create(['id' => 3, 'company_id' => 10, 'codigo' => '1.1.03.05', 'banco_id' => 5]);
        ConfigPlanDetalle::create(['company_id' => 10, 'config_plan_header_id' => 1,
            'plan_cuentas_id' => 3, 'debe_haber' => 1, 'campo_foraneo' => 'valor_movimiento', 'status' => 1]);

        foreach ([null, '', 0, '0', 5] as $banco) {
            $datos['banco_id'] = $banco;
            $movimiento = CustomerMovimiento::create($datos);
            AsientosHeader::recalcularAsientos($movimiento->id);
            $id = AsientosHeader::where('customer_movimiento_id', $movimiento->id)->firstOrFail()->id;
            $lineas = AsientosDetalle::where('asientos_header_id', $id)->get();
            $this->assertCount(2, $lineas);
            $this->assertEquals($banco ? 3 : 1, $lineas->firstWhere('debe_haber', 1)->plan_cuentas_id);
            $this->assertEquals(2, $lineas->firstWhere('debe_haber', 0)->plan_cuentas_id);
            $this->assertTrue(AsientosHeader::estaCuadrado($id));
        }
    }

    /** @dataProvider configuracionesFaltantes */
    public function testMissingConfigurationCreatesPendingEntryAndKeepsTransaction($caso)
    {
        $datos = $this->configurarMovimiento();
        if ($caso === 'conceptos') Conceptos::query()->delete();
        if ($caso === 'cabecera') ConfigPlanHeader::query()->delete();
        if ($caso === 'detalle') ConfigPlanDetalle::query()->delete();
        if ($caso === 'tipo') TypeTransaction::query()->delete();
        if ($caso === 'codigo') TypeTransaction::query()->update(['name_corto' => null]);
        if ($caso === 'cuenta') PlanCuentas::where('id', 2)->delete();
        if ($caso === 'campo') ConfigPlanDetalle::query()->update(['campo_foraneo' => 'campo_inexistente']);
        $movimiento = DB::transaction(function () use ($datos) { return CustomerMovimiento::create($datos); });
        $resultado = AsientosHeader::recalcularAsientos($movimiento->id);
        $this->assertSame('200', $resultado['code']);
        $this->assertTrue($resultado['warning']);
        $this->assertSame(1, CustomerMovimiento::count());
        $this->assertSame(1, AsientosHeader::count());
        $this->assertTrue(AsientosHeader::first()->pendiente_contable);
    }

    public function configuracionesFaltantes()
    {
        return array_map(function ($caso) { return [$caso]; }, ['conceptos', 'cabecera', 'detalle', 'tipo', 'codigo', 'cuenta', 'campo']);
    }

    public function testRecalculationRepairsPendingEntryWithoutDuplicatingIt()
    {
        $datos = $this->configurarMovimiento();
        ConfigPlanDetalle::query()->update(['status' => 0]);
        $movimiento = CustomerMovimiento::create($datos);
        $id = AsientosHeader::first()->id;
        ConfigPlanDetalle::query()->update(['status' => 1]);
        PlanCuentas::where('id', 2)->update(['banco_id' => 1]);
        $resultado = AsientosHeader::recalcularAsientos($movimiento->id);
        $this->assertSame('200', $resultado['code']);
        $this->assertArrayNotHasKey('warning', $resultado);
        $this->assertSame(1, AsientosHeader::count());
        $this->assertFalse(AsientosHeader::first()->pendiente_contable);
        $this->assertTrue(AsientosHeader::estaCuadrado($id));
    }

    public function testVaultMissingConfigurationCreatesPendingEntry()
    {
        ConfigPlanHeader::query()->delete();
        $resultado = AsientosHeader::recalcularAsientosBovedas(1);
        $this->assertSame('200', $resultado['code']);
        $this->assertTrue(AsientosHeader::first()->pendiente_contable);
        $this->assertSame('FINALIZADO', DescargoBovedasHeader::find(1)->estado);
        $this->assertStringContainsString('Bóvedas - Usuario:', AsientosHeader::first()->observacion);
        $this->assertStringContainsString('registro ID 1', AsientosHeader::first()->observacion);
    }

    public function testAprobacionRevierteGastoYCuentaSiFallaElDiario()
    {
        $this->configurarMovimiento();
        DB::statement('CREATE TABLE gastos_impuestos (gastos_id INTEGER)');
        DB::statement('CREATE TABLE impuestos (codigo INTEGER)');
        $gasto = Gastos::create(['company_id' => 10, 'estado' => 'PENDIENTE', 'valor' => 100]);
        $cuenta = GastosPlanCuentas::create(['company_id' => 10, 'gasto_id' => $gasto->id,
            'plan_cuentas_id' => 1, 'valor' => 100]);
        $componente = new \App\Http\Livewire\Gasto\GastoComponent();
        $componente->subtotal_descuento = 90;
        DB::statement("CREATE TRIGGER fallo BEFORE INSERT ON asientos_header BEGIN SELECT RAISE(ABORT, 'fallo'); END");
        $componente->aprobar($gasto->id);
        $this->assertSame('PENDIENTE', $gasto->fresh()->estado);
        $this->assertEquals(100, $cuenta->fresh()->valor);
        DB::statement('DROP TRIGGER fallo');
        $componente->aprobar($gasto->id);
        $this->assertSame('APROBADO', $gasto->fresh()->estado);
        $this->assertEquals(90, $cuenta->fresh()->valor);
        $this->assertSame(1, AsientosHeader::diarioGasto($gasto->id)->count());
    }

    public function fechasDeGasto()
    {
        return [
            'sin emisión' => [null, '2026-10-12', '2026-10-13'],
            'emisión anterior al pago' => ['2025-12-28', '2025-12-28', '2025-12-28'],
        ];
    }

    /** @dataProvider fechasDeGasto */
    public function testAbonosConservanDiarioYEgresosSeparados($emision, $fechaDiario, $fechaEgreso)
    {
        $datos = $this->configurarMovimiento();
        Company::where('id', 10)->update(['fecha_inicio_contable' => '2025-01-01']);
        TypeTransaction::where('id', 1)->update(['name_corto' => 'PPR']);
        ConfigPlanHeader::where('id', 1)->update(['concepto_id' => 2]);
        TypeTransaction::create(['id' => 2, 'company_id' => 10, 'name_corto' => 'GAS']);
        ConfigPlanHeader::create(['id' => 2, 'company_id' => 10, 'type_transaction_id' => 2,
            'concepto_id' => 1, 'status' => 1]);
        foreach ([1, 2] as $plan) {
            ConfigPlanDetalle::create(['company_id' => 10, 'config_plan_header_id' => 2,
                'plan_cuentas_id' => $plan, 'debe_haber' => $plan === 1 ? 1 : 0, 'status' => 1]);
        }
        $gasto = Gastos::create(['company_id' => 10, 'estado' => 'PENDIENTE', 'valor' => 100]);
        GastosPlanCuentas::create(['company_id' => 10, 'gasto_id' => $gasto->id, 'plan_cuentas_id' => 1, 'valor' => 100]);
        $gasto->fecha_emision = $emision;
        $gasto->update(['estado' => 'APROBADO', 'fecha_aprobacion' => '2026-10-12', 'user_aprueba_id' => 1]);
        $this->assertSame(1, AsientosHeader::diarioGasto($gasto->id)->count());
        AsientosHeader::borrarAsientos($gasto->id, 'gastos');
        $datos['gastos_id'] = $gasto->id;
        $datos['valor_movimiento'] = 50;
        $primero = CustomerMovimiento::create($datos);
        AsientosHeader::recalcularAsientos($primero->id);
        $gasto->asegurarDiarioParaPago();
        $diario = AsientosHeader::diarioGasto($gasto->id)->firstOrFail();
        $this->assertSame($fechaDiario, $diario->fecha_contable);
        $this->assertSame(2, $diario->detalles()->where('fecha_contable', $fechaDiario)->count());
        $lineas = $diario->detalles()->pluck('id')->all();
        $this->assertCount(2, $lineas);
        $gasto->asegurarDiarioParaPago();
        $gasto->update(['estado' => 'PAGADO']);
        $segundo = CustomerMovimiento::create($datos);
        AsientosHeader::recalcularAsientos($segundo->id);
        $this->assertSame($lineas, $diario->detalles()->pluck('id')->all());
        $this->assertSame(3, AsientosHeader::where('gasto_id', $gasto->id)->count());
        foreach ([$primero, $segundo] as $pago) {
            $egreso = AsientosHeader::where('customer_movimiento_id', $pago->id)->firstOrFail();
            $this->assertEquals(2, $egreso->concepto_id);
            $this->assertSame('2026-10-13', $pago->fresh()->date_created);
            $this->assertSame($fechaEgreso . ' 12:00:00', $egreso->fecha_contable);
            $this->assertSame(2, $egreso->detalles()->where('fecha_contable', $egreso->fecha_contable)->count());
            $this->assertEquals(50, AsientosHeader::totales($egreso->id)['debe']);
        }
    }

    public function testApprovedExpenseKeepsPendingAccounting()
    {
        $this->configurarMovimiento();
        $gasto = new Gastos;
        $gasto->forceFill(['company_id' => 10, 'estado' => 'APROBADO',
            'fecha_emision' => '2026-10-13', 'user_aprueba_id' => 1, 'valor' => 100])->save();
        $this->assertSame('APROBADO', $gasto->fresh()->estado);
        $this->assertStringContainsString('Gastos - Usuario:', AsientosHeader::first()->observacion);
        $this->assertStringContainsString('Gasto ID ' . $gasto->id, AsientosHeader::first()->observacion);
        $this->assertTrue(AsientosHeader::first()->pendiente_contable);
        $this->assertEquals($gasto->id, AsientosHeader::first()->gasto_id);
    }

    public function testInactiveAccountingDoesNotTurnIntoPaymentError()
    {
        $datos = $this->configurarMovimiento();
        Company::where('id', 10)->update(['contabilidad' => 0]);
        $movimiento = CustomerMovimiento::create($datos);
        $resultado = AsientosHeader::recalcularAsientos($movimiento->id);
        $this->assertSame('200', $resultado['code']);
        $this->assertTrue($resultado['skipped']);
        $this->assertSame(0, AsientosHeader::count());
    }

    public function testManualEntryCanBeSavedUnbalancedAndCorrected()
    {
        $this->configurarMovimiento();
        auth()->user()->setRelation('company', Company::find(10));
        $component = new \App\Http\Livewire\Asientos\AsientosComponent;
        $component->fecha = '2026-10-13';
        $component->concepto_id = 1;
        $component->descripcion = 'Asiento en revision';
        $component->asientos = [
            ['cuenta_id' => 1, 'sedes_centro_costos' => 1, 'debe_haber' => true, 'debe' => 100, 'haber' => 0],
            ['cuenta_id' => 2, 'sedes_centro_costos' => 1, 'debe_haber' => false, 'debe' => 0, 'haber' => 80],
        ];
        $component->store();
        $id = AsientosHeader::first()->id;
        $this->assertSame(2, AsientosDetalle::count());
        $this->assertFalse(AsientosHeader::estaCuadrado($id));
        $component->id_seleccionado = $id;
        $component->asientos[1]['haber'] = 100;
        $component->store();
        $this->assertSame(1, AsientosHeader::count());
        $this->assertTrue(AsientosHeader::estaCuadrado($id));
    }

    public function testInterestAccountingWithoutConfigurationKeepsAnEntryForReview()
    {
        $this->configurarMovimiento();
        DB::table('credit_folder_details')->insert(['company_id' => 10, 'code_folder_header' => 'CR001', 'interes_periodo' => 25]);
        $credito = new CreditFolderHeader(['code' => 'CR001', 'customer_name' => 'Ana']);
        $tipo = new Prestamos;
        $method = new \ReflectionMethod(\App\Http\Livewire\Creditos\CreditosComponet::class, 'contabilizarInteresesGeneradosCredito');
        $method->setAccessible(true);
        $component = new \App\Http\Livewire\Creditos\CreditosComponet;
        $method->invoke($component, $credito, $tipo, Company::find(10), '2026-10-13');
        $this->assertTrue(AsientosHeader::first()->pendiente_contable);
        $method->invoke($component, $credito, $tipo, Company::find(10), '2026-10-13');
        $this->assertSame(1, AsientosHeader::count());
    }

    public function testUtilitiesBatchWithoutConfigurationIsApprovedWithPendingEntries()
    {
        $this->configurarMovimiento();
        request()->setLaravelSession(app('session.store'));
        ConfigPlanHeader::query()->delete();
        TypeTransaction::where('id', 1)->update(['name_corto' => 'EUS', 'action' => 'S', 'afecta' => 'C']);
        Customer::create(['id' => 1, 'company_id' => 10, 'code' => 'CLI001', 'nombres' => 'Ana']);
        CustomerMovimientoSolicitud::create(['id' => 1, 'company_id' => 10, 'customer_id' => 1, 'estado' => 'PENDIENTE', 'valor' => 100]);
        $component = new \App\Http\Livewire\Utilidades\UtilidadesComponent;
        $component->aceptarMasivo('1');
        $this->assertSame('APROBADO', CustomerMovimientoSolicitud::find(1)->estado, json_encode(session()->all()));
        $this->assertEquals(100, CustomerMovimiento::sum('valor_movimiento'));
        $this->assertSame(2, AsientosHeader::count());
        foreach (AsientosHeader::all() as $asiento) $this->assertTrue($asiento->pendiente_contable);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function testWebMiddlewareDeliversWarningDuringTheSameLivewireRequest()
    {
        \Illuminate\Support\Facades\Route::middleware('web')->post('/testing-asiento-pendiente', function () {
            AsientosHeader::recalcularAsientosBovedas(1);
            return response()->json(['effects' => [], 'serverMemo' => []]);
        });
        $this->postJson('/testing-asiento-pendiente', [], ['X-Livewire' => 'true'])
            ->assertOk()->assertJsonPath('effects.dispatches.0.event', 'asiento-descuadrado');
    }

    public function testPendingReasonIsKeptEvenWhenExistingAmountsBalance()
    {
        PlanCuentas::where('id', 2)->update(['banco_id' => 1]);
        AsientosHeader::recalcularAsientosBovedas(1);
        $asiento = AsientosHeader::first();
        $request = request();
        $request->headers->set('X-Livewire', 'true');
        $response = (new AdvertirAsientosDescuadrados)->handle($request, function () use ($asiento) {
            AsientosHeader::advertirRevision($asiento, 'La configuracion requiere revision.');
            return new JsonResponse(['effects' => []]);
        });
        $this->assertTrue(AsientosHeader::estaCuadrado($asiento->id));
        $this->assertSame('asiento-descuadrado', $response->getData(true)['effects']['dispatches'][0]['event']);
    }

    public function testPendingReasonFitsTheExistingDescriptionColumn()
    {
        AsientosHeader::recalcularAsientosBovedas(1);
        $asiento = AsientosHeader::first();
        $asiento->descripcion = str_repeat('Descripcion ', 25);
        AsientosHeader::advertirRevision($asiento, str_repeat('Motivo largo ', 30));
        $this->assertLessThanOrEqual(255, mb_strlen($asiento->fresh()->descripcion));
        $this->assertTrue($asiento->fresh()->pendiente_contable);
    }

    public function testEntryFromAnotherCompanyCannotBeRecalculated()
    {
        $datos = $this->configurarMovimiento();
        $datos['company_id'] = 20;
        DB::table('customer_movimientos')->insert(array_merge($datos, ['id' => 99]));
        $this->assertSame('404', AsientosHeader::recalcularAsientos(99)['code']);
        $this->assertSame(0, AsientosHeader::count());
    }

    public function testManualEntryFromModulesIsKeptUnbalanced()
    {
        $datos = $this->configurarMovimiento();
        Company::where('id', 10)->update(['contabilidad' => 0]);
        $movimiento = CustomerMovimiento::create($datos);
        Company::where('id', 10)->update(['contabilidad' => 1]);
        auth()->user()->setRelation('company', Company::find(10));
        $component = new \App\Http\Livewire\TodosModulos\TodosModulosComponent;
        $component->movimiento_manual_id = $movimiento->id;
        $component->fecha_manual = '2026-10-13';
        $component->concepto_id = 1;
        $component->descripcion = 'Revision manual desde modulos';
        $component->asientos = [
            ['cuenta_id' => 1, 'sedes_centro_costos' => 1, 'debe_haber' => true, 'debe' => 100, 'haber' => 0],
            ['cuenta_id' => 2, 'sedes_centro_costos' => 1, 'debe_haber' => false, 'debe' => 0, 'haber' => 50],
        ];
        $component->storeManual();
        $this->assertSame(1, AsientosHeader::count());
        $this->assertFalse(AsientosHeader::estaCuadrado(AsientosHeader::first()->id));
    }

    public function testModifiedViewsCompileAndInitialWarningsRenderSafely()
    {
        foreach (['layouts.js_library', 'livewire.asientos.asientos-component',
            'livewire.libro-mayor.libro-mayor-component', 'livewire.todos-modulos.todos-modulos-component'] as $view) {
            $path = app('view')->getFinder()->find($view);
            $compiled = app('blade.compiler')->compileString(file_get_contents($path));
            $temporary = tempnam(sys_get_temp_dir(), 'asientos_blade_');
            try {
                file_put_contents($temporary, $compiled);
                exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($temporary), $output, $status);
                $this->assertSame(0, $status, $view . ': ' . implode('\n', $output));
            } finally {
                unlink($temporary);
            }
        }
        request()->setLaravelSession(app('session.store'));
        request()->attributes->set('asientos_descuadrados', [1 => 'Revisar </script> asiento']);
        $html = view('layouts.js_library')->render();
        $this->assertStringContainsString('window.advertenciasAsientos', $html);
        $this->assertStringNotContainsString('Revisar </script>', $html);
    }

    public function testGeneralEntryWithoutDetailsStaysPendingAndPreservesOtherEntries()
    {
        $datos = $this->configurarMovimiento();
        $movimiento = CustomerMovimiento::create($datos);
        $otroAsiento = AsientosHeader::first();
        $general = AsientosHeader::create(['company_id' => 10, 'manual' => 0,
            'descripcion' => 'Asiento general en revision', 'fecha_contable' => '2026-10-13',
            'fecha_creacion' => '2026-10-13', 'user_created' => 1, 'status' => 1]);
        $resultado = AsientosHeader::recalcularAsientos($general->id, 'customer_movimientos', true, TypeTransaction::find(1));
        $this->assertSame('200', $resultado['code']);
        $this->assertTrue($general->fresh()->pendiente_contable);
        $this->assertEquals($movimiento->id, $otroAsiento->fresh()->customer_movimiento_id);
        $this->assertSame(2, AsientosHeader::count());
        $this->assertSame(1, AsientosDetalle::where('asientos_header_id', $otroAsiento->id)->count());
    }
}
