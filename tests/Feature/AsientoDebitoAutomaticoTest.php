<?php

namespace Tests\Feature;

use App\Models\AsientosHeader;
use App\Models\CustomerMovimiento;
use App\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AsientoDebitoAutomaticoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'prueba_debito', 'database.connections.prueba_debito' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        require_once base_path('database/migrations/2026_12_20_120000_create_periodos_contables.php');
        (new \CreatePeriodosContables)->crearArchivo();
        require_once base_path('database/migrations/2026_12_20_160000_versionar_cierres_contables.php');
        (new \VersionarCierresContables)->crearHistorial();
        $this->actingAs((new User)->forceFill(['id' => 1, 'company_id' => 1]));
        foreach ([
            'registro_formas_pagos' => 'company_id, letra_id, solicitado, status, customer_movimientos_id',
            'company' => 'contabilidad, fecha_inicio_contable',
            'customer' => 'company_id',
            'users' => 'company_id',
            'type_transactions' => 'company_id, name_corto',
            'customer_tipo_ahorros' => 'company_id, customer_id, tipo_ahorros_id',
            'tipo_ahorros' => 'company_id, config_plan_retiro_id',
            'credit_folder_headers' => 'company_id, customer_id, code, tipo_pago, cuotas_pagar',
            'credit_folder_details' => 'company_id, code_folder_header, status, tipo_pago, numero_cuota integer, valor_pagado, capital_amortizado, interes_periodo, interes_mora',
            'customer_movimientos' => 'company_id, customer_id, customer_tipo_ahorro_id, customer_ruc, customer_name, type_transaction_name, type_transaction_id, credit_folder_details_id, credit_folder_header_id, valor_movimiento, date_created, hour_created, code, status integer default 1, created_at, updated_at',
            'config_plan_header' => 'company_id, type_transaction_id, concepto_id, status',
            'config_plan_detalle' => 'company_id, config_plan_header_id, plan_cuentas_id, debe_haber, campo_foraneo, campo, status',
            'plan_cuentas' => 'company_id, codigo, tiempo_inicio, tiempo_fin, banco_id, status',
            'asientos_header' => 'company_id, manual, adicional_ahorro, status, fecha_contable, fecha_creacion, user_created, concepto_id, config_plan_header_id, customer_movimiento_id, descripcion, observacion, created_at, updated_at',
            'asientos_detalle' => 'company_id, asientos_header_id, plan_cuentas_id, valor, debe_haber, sedes_centro_costos_id, fecha_contable, fecha_creacion, user_created, observacion, status, created_at, updated_at',
        ] as $tabla => $campos) {
            $campos = preg_replace('/\b(\w+_id|status|debe_haber)\b(?=,|$)/', '$1 integer', $campos);
            DB::statement("CREATE TABLE $tabla (id integer primary key, $campos)");
        }
        require_once base_path('database/migrations/2026_12_19_140000_add_detalle_borrador_to_asientos_header.php');
        (new \AddDetalleBorradorToAsientosHeader())->up();
        DB::statement("INSERT INTO company VALUES (1,1,'2020-01-01')");
        DB::statement("INSERT INTO type_transactions VALUES (1,1,'DEA'),(2,1,'PCA')");
        DB::statement("INSERT INTO customer_tipo_ahorros VALUES (1,1,1,1)");
        DB::statement("INSERT INTO tipo_ahorros VALUES (1,1,null)");
        DB::statement("INSERT INTO credit_folder_headers VALUES (1,1,1,'C','MENSUAL',12)");
        DB::statement("INSERT INTO credit_folder_details VALUES (1,1,'C','PAGADA','DEBITO AUTOMATICO',3,181.24,150,29.24,2)");
        DB::statement("INSERT INTO config_plan_header VALUES (1,1,1,1,1),(2,1,2,2,1)");
        DB::statement("INSERT INTO plan_cuentas VALUES (1,1,'2.1',0,0,null,1),(2,1,'1.4',181,360,null,1),
            (3,1,'1.4',361,null,null,1),(4,1,'5.1',null,null,null,1),(5,1,'5.2',null,null,null,1)");
        DB::statement("INSERT INTO config_plan_detalle VALUES (1,1,1,1,1,'valor_movimiento',null,1),
            (2,1,2,2,0,'credit_folder_details_id','capital_amortizado',1),(3,1,2,3,0,'credit_folder_details_id','capital_amortizado',1),
            (4,1,2,4,0,'credit_folder_details_id','interes_periodo',1),(5,1,2,5,0,'credit_folder_details_id','interes_mora',1)");
        DB::statement("INSERT INTO plan_cuentas VALUES (6,1,'1.1.01.05.01',null,null,null,1),(7,1,'1.1.03.05',null,null,3,1)");
        DB::statement("INSERT INTO config_plan_detalle VALUES (6,1,1,2,0,'valor_movimiento',null,1),
            (7,1,2,1,1,'valor_movimiento',null,1),(8,1,1,3,0,'valor_movimiento',null,1),
            (9,1,1,4,0,'valor_movimiento',null,1),(10,1,1,5,0,'valor_movimiento',null,1)");
        DB::transaction(function () {
            foreach ([1,2] as $tipo) {
                CustomerMovimiento::crearParaDebitoAutomatico([
                    'company_id' => 1, 'customer_id' => 1, 'customer_tipo_ahorro_id' => $tipo === 1 ? 1 : null,
                    'type_transaction_id' => $tipo, 'credit_folder_details_id' => 1, 'credit_folder_header_id' => 1,
                    'valor_movimiento' => 181.24, 'date_created' => '2026-12-19', 'hour_created' => '11:33:18', 'code' => $tipo,
                ]);
            }
        });
    }

    private function prepararHistorico()
    {
        DB::statement('ALTER TABLE customer_movimientos ADD COLUMN user_created_id integer');
        DB::statement('ALTER TABLE credit_folder_details ADD COLUMN user_pay_id integer');
        DB::statement('ALTER TABLE credit_folder_details ADD COLUMN date_pay');
        DB::statement('ALTER TABLE credit_folder_details ADD COLUMN hour_pay');
        DB::table('customer_movimientos')->update(['user_created_id'=>1]);
        DB::table('credit_folder_details')->update(['user_pay_id'=>1,'date_pay'=>'2026-12-19','hour_pay'=>'11:33:18']);
        DB::table('customer_movimientos')->where('id',2)->update(['credit_folder_details_id'=>null,'credit_folder_header_id'=>null]);
        DB::statement("INSERT INTO asientos_header (id,company_id,manual,status,customer_movimiento_id,descripcion)
            VALUES (1294,1,0,1,1,'ASIENTO AUTOMATICO'),(1295,1,0,1,2,'[PENDIENTE CONTABLE] Falta credit_folder_details_id')");
        DB::statement('INSERT INTO asientos_detalle (company_id,asientos_header_id,valor,debe_haber,status) VALUES (1,1294,181.24,1,1)');
    }

    public function test_regulariza_sin_cobrar_y_conserva_el_asiento_anterior_inactivo()
    {
        $this->prepararHistorico();
        $vista = \App\Services\RegularizarDebitoAutomatico::revisar(1295);
        $this->assertNull(CustomerMovimiento::find(2)->credit_folder_details_id);
        $this->assertEquals(0, AsientosHeader::find(1295)->detalles()->count());
        $resultado = \App\Services\RegularizarDebitoAutomatico::revisar(1295, $vista['firma']);
        $this->assertSame('200', $resultado['code']);
        $this->assertEquals(2, CustomerMovimiento::count());
        $this->assertEquals(1, CustomerMovimiento::find(2)->credit_folder_details_id);
        $this->assertEquals(1, CustomerMovimiento::find(2)->credit_folder_header_id);
        $this->assertEquals(0, AsientosHeader::find(1294)->status);
        $this->assertEquals(0, AsientosHeader::find(1294)->detalles()->first()->status);
        $this->assertEquals(4, AsientosHeader::find(1295)->detalles()->count());
        $this->assertTrue(AsientosHeader::estaCuadrado(1295));
        $this->expectException(\DomainException::class);
        \App\Services\RegularizarDebitoAutomatico::revisar(1295, $vista['firma']);
    }

    public function test_bloquea_otro_movimiento_de_la_cuota_entre_revision_y_confirmacion()
    {
        $this->prepararHistorico();
        $vista = \App\Services\RegularizarDebitoAutomatico::revisar(1295);
        DB::table('customer_movimientos')->insert(['id'=>1794,'company_id'=>1,'credit_folder_details_id'=>1,'status'=>1]);
        try {
            \App\Services\RegularizarDebitoAutomatico::revisar(1295, $vista['firma']);
            $this->fail('Debía bloquear la duplicación');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('1794', $e->getMessage());
        }
        $this->assertNull(CustomerMovimiento::find(2)->credit_folder_details_id);
        $this->assertEquals(1, AsientosHeader::find(1294)->status);
        $this->assertEquals(0, AsientosHeader::find(1295)->detalles()->count());
    }

    public function test_fallo_de_regularizacion_restaurara_los_dos_asientos_y_el_pago()
    {
        $this->prepararHistorico();
        $vista = \App\Services\RegularizarDebitoAutomatico::revisar(1295);
        DB::statement("CREATE TRIGGER fallo BEFORE INSERT ON asientos_detalle WHEN NEW.debe_haber=0
            BEGIN SELECT RAISE(ABORT, 'fallo de prueba'); END");
        try {
            \App\Services\RegularizarDebitoAutomatico::revisar(1295, $vista['firma']);
            $this->fail('Se esperaba el fallo al registrar el Haber');
        } catch (\Illuminate\Database\QueryException $error) {
            $this->assertStringContainsString('fallo de prueba', $error->getMessage());
        }
        $this->assertEquals(1, AsientosHeader::find(1294)->status);
        $this->assertEquals(1, AsientosHeader::find(1294)->detalles()->first()->status);
        $this->assertEquals(2, AsientosHeader::find(1295)->customer_movimiento_id);
        $this->assertTrue(AsientosHeader::find(1295)->pendiente_contable);
        $this->assertEquals(0, AsientosHeader::find(1295)->detalles()->count());
        $this->assertNull(CustomerMovimiento::find(2)->credit_folder_details_id);
    }

    public function test_no_sustituye_el_asiento_manual_ni_confirma_una_vista_desactualizada()
    {
        $this->prepararHistorico();
        $vista = \App\Services\RegularizarDebitoAutomatico::revisar(1295);
        DB::table('asientos_detalle')->update(['valor'=>180]);
        try {
            \App\Services\RegularizarDebitoAutomatico::revisar(1295, $vista['firma']);
            $this->fail('La confirmación ya no corresponde al detalle actual');
        } catch (\DomainException $error) {
            $this->assertStringContainsString('cambiaron', $error->getMessage());
        }
        DB::table('asientos_header')->where('id',1294)->update(['manual'=>1]);
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('manual');
        \App\Services\RegularizarDebitoAutomatico::revisar(1295);
    }

    public function test_concepto_y_cuentas_de_pca()
    {
        DB::table('config_plan_detalle')->whereIn('id',[8,9,10])->delete();
        DB::table('config_plan_header')->where('id',2)->update(['concepto_id'=>3]);
        DB::table('config_plan_detalle')->where('id',7)->update(['plan_cuentas_id'=>6]);
        $resultado = AsientosHeader::recalcularAsientos(1);
        $this->assertSame('200', $resultado['code']);
        $asiento = AsientosHeader::findOrFail($resultado['PCA']);
        $this->assertEquals(3, $asiento->concepto_id);
        $this->assertEquals(2, $asiento->config_plan_header_id);
        $this->assertEquals(2, $asiento->customer_movimiento_id);
        $this->assertEquals([6,2,4,5], $asiento->detalles->pluck('plan_cuentas_id')->all());
    }

    public function test_cuota_con_diferencia_se_registra_en_pca()
    {
        DB::table('credit_folder_details')->update(['numero_cuota'=>13,'capital_amortizado'=>146.21,
            'interes_periodo'=>18.54,'interes_mora'=>16.48]);
        DB::table('credit_folder_headers')->update(['cuotas_pagar'=>24]);
        $resultado = AsientosHeader::recalcularAsientos(2);
        $this->assertTrue($resultado['warning']);
        $this->assertEquals(['debe'=>181.24,'haber'=>181.23], AsientosHeader::totales($resultado['asiento_id']));
        $this->assertEquals(1, AsientosHeader::count());
        $this->assertEquals(2, AsientosHeader::find(1)->customer_movimiento_id);
        $this->assertEquals([1=>181.24,3=>146.21,4=>18.54,5=>16.48],
            DB::table('asientos_detalle')->pluck('valor','plan_cuentas_id')->all());
    }

    public function test_rechaza_debe_de_pca_ambiguo_inactivo_o_de_otra_empresa()
    {
        DB::statement("INSERT INTO config_plan_detalle VALUES (11,1,2,6,1,'valor_movimiento',null,1)");
        $this->assertSame('204', AsientosHeader::recalcularAsientos(1)['code']);
        DB::table('config_plan_detalle')->where('id',11)->update(['status'=>0]);
        DB::table('plan_cuentas')->where('id',1)->update(['company_id'=>2]);
        $this->assertSame('204', AsientosHeader::recalcularAsientos(1)['code']);
        DB::table('config_plan_header')->where('id',2)->update(['status'=>0]);
        $this->assertSame('204', AsientosHeader::recalcularAsientos(1)['code']);
        $this->assertSame(0, AsientosHeader::count());
    }

    public function test_conserva_asientos_historicos_separados()
    {
        DB::statement("INSERT INTO asientos_header (id,company_id,manual,status,customer_movimiento_id,descripcion)
            VALUES (10,1,0,1,1,'DEA'),(20,1,0,1,2,'PCA')");
        $this->assertSame('200', AsientosHeader::recalcularAsientos(2)['code']);
        $this->assertEquals([10,20], AsientosHeader::orderBy('id')->pluck('id')->all());
        $componente = new \App\Http\Livewire\TodosModulos\TodosModulosComponent();
        $consulta = new \ReflectionMethod($componente, 'consultaModulos');
        $consulta->setAccessible(true);
        $filas = $consulta->invoke($componente, 1, '2026-12-01', '2026-12-31')->get();
        $this->assertEquals([1=>10,2=>20], $filas->pluck('asiento_header_id','id')->all());
    }

    public function test_si_falla_el_haber_pca_se_revierte_el_asiento()
    {
        DB::statement("CREATE TRIGGER fallo_pca BEFORE INSERT ON asientos_detalle WHEN NEW.plan_cuentas_id=4
            BEGIN SELECT RAISE(ABORT, 'fallo PCA'); END");
        try {
            AsientosHeader::recalcularAsientos(1);
            $this->fail('Se esperaba el fallo en PCA');
        } catch (\Illuminate\Database\QueryException $error) {
            $this->assertStringContainsString('fallo PCA', $error->getMessage());
        }
        $this->assertEquals(0, AsientosHeader::count());
        $this->assertEquals(0, DB::table('asientos_detalle')->count());
    }

    public function test_no_desdobla_un_asiento_historico_consolidado()
    {
        DB::statement("INSERT INTO asientos_header (id,company_id,manual,status,customer_movimiento_id,descripcion)
            VALUES (1,1,0,1,1,'DÉBITO AUTOMÁTICO · DEA 1 / PCA 2 · Cuota 3')");
        $this->assertSame('204', AsientosHeader::recalcularAsientos(2)['code']);
        $this->assertEquals(1, AsientosHeader::count());
        $this->assertStringContainsString('/ PCA 2', AsientosHeader::find(1)->descripcion);
    }

    public function test_solo_pca_sin_plantilla_dea_al_recalcular_desde_cualquier_movimiento()
    {
        DB::table('config_plan_header')->where('id',1)->delete();
        foreach ([1,2,1] as $id) {
            $resultado = AsientosHeader::recalcularAsientos($id);
            $this->assertSame('200', $resultado['code'], $resultado['msg']);
            $this->assertArrayNotHasKey('DEA', $resultado);
            $this->assertEquals($resultado['PCA'], $resultado['asiento_id']);
            $this->assertSame(1, AsientosHeader::count());
            $this->assertEquals(2, AsientosHeader::first()->customer_movimiento_id);
            $this->assertEquals(['debe'=>181.24,'haber'=>181.24], AsientosHeader::totales($resultado['PCA']));
            $this->assertEquals(4, DB::table('asientos_detalle')->count());
        }
    }
    public function test_editar_borrador_no_publica_otro_pago()
    {
        AsientosHeader::recalcularAsientos(1);
        $dea = AsientosHeader::find(1);
        $dea->customer_movimiento_id = 1;
        $dea->detalle_borrador = $dea->detalles->toArray();
        $dea->save();
        $dea->detalles()->delete();
        AsientosHeader::recalcularAsientos(2);
        $modulo = new \App\Http\Livewire\Asientos\AsientosComponent();
        $modulo->abrirModal(1);
        $this->assertTrue($modulo->editandoBorrador);
        $this->assertCount(4, $modulo->asientos);
        foreach ($modulo->asientos as $key => $fila) {
            $modulo->asientos[$key]['sedes_centro_costos'] = 1;
        }
        $modulo->asientos[1]['haber'] = 149;
        $modulo->store();
        $this->assertEquals(149, AsientosHeader::find(1)->detalle_borrador[1]['valor']);
        $this->assertEquals(4, DB::table('asientos_detalle')->count());
        $this->assertEquals(['debe'=>181.24,'haber'=>181.24], AsientosHeader::totales(2));
    }

    public function test_recalcular_dea_conserva_pca_existente()
    {
        AsientosHeader::recalcularAsientos(2);
        $antes = AsientosHeader::with('detalles')->first()->toArray();
        $this->assertSame('200', AsientosHeader::recalcularAsientos(1)['code']);
        $this->assertSame($antes, AsientosHeader::with('detalles')->first()->toArray());
        $this->assertSame(1, AsientosHeader::count());
    }
    public function test_cada_movimiento_tiene_estado_propio_en_todos_los_modulos()
    {
        AsientosHeader::recalcularAsientos(1);
        $componente = new \App\Http\Livewire\TodosModulos\TodosModulosComponent();
        $consulta = new \ReflectionMethod($componente, 'consultaModulos');
        $consulta->setAccessible(true);
        $filas = $consulta->invoke($componente, 1, '2026-12-01', '2026-12-31')->get();
        $this->assertCount(2, $filas);
        foreach ($filas as $fila) {
            $this->assertEquals($fila->id == 1 ? null : 1, $fila->asiento_header_id);
            $this->assertSame($fila->id == 1 ? 'sin_asiento' : 'cuadrado', $fila->estado_contable);
        }
    }

    public function test_fallo_al_guardar_haber_conserva_el_asiento_anterior()
    {
        AsientosHeader::recalcularAsientos(1);
        $antes = DB::table('asientos_detalle')->get();
        DB::statement("CREATE TRIGGER fallo BEFORE INSERT ON asientos_detalle WHEN NEW.debe_haber=0
            BEGIN SELECT RAISE(ABORT, 'fallo de prueba'); END");
        try {
            AsientosHeader::recalcularAsientos(2);
            $this->fail('Se esperaba un error en el Haber');
        } catch (\Illuminate\Database\QueryException $error) {
            $this->assertStringContainsString('fallo de prueba', $error->getMessage());
        }
        $this->assertEquals($antes, DB::table('asientos_detalle')->get());
    }
    public function test_gasto_sin_cuenta_queda_pendiente_y_se_completa_sin_repetir_el_pago()
    {
        DB::statement('ALTER TABLE credit_folder_details ADD COLUMN valor_gasto');
        DB::table('credit_folder_headers')->update(['cuotas_pagar'=>6]);
        DB::table('plan_cuentas')->where('id',2)->update(['tiempo_inicio'=>91,'tiempo_fin'=>180]);
        DB::table('credit_folder_details')->update(['numero_cuota'=>1,'valor_pagado'=>64.26,
            'capital_amortizado'=>48.76,'interes_periodo'=>3,'interes_mora'=>0,'valor_gasto'=>12.50]);
        DB::table('customer_movimientos')->update(['valor_movimiento'=>64.26]);
        $r = AsientosHeader::recalcularAsientos(2);
        $this->assertSame('200', $r['code']);
        $this->assertTrue($r['warning']);
        $this->assertStringContainsString('$12.50', $r['msg']);
        $this->assertTrue(AsientosHeader::find(1)->pendiente_contable);
        $this->assertEquals(['debe'=>64.26,'haber'=>51.76], AsientosHeader::totales(1));
        DB::statement("INSERT INTO plan_cuentas VALUES (8,1,'5.4.90.01',null,null,null,1)");
        DB::statement("INSERT INTO config_plan_detalle VALUES (11,1,2,8,0,'credit_folder_details_id','valor_gasto',1)");
        $this->assertSame('200', AsientosHeader::recalcularAsientos(2)['code']);
        $this->assertFalse(AsientosHeader::find(1)->pendiente_contable);
        $this->assertEquals(['debe'=>64.26,'haber'=>64.26], AsientosHeader::totales(1));
        $this->assertEquals(12.50, DB::table('asientos_detalle')->where('plan_cuentas_id',8)->value('valor'));
        DB::table('config_plan_detalle')->where('id',11)->update(['status'=>0]);
        $this->assertSame('204', AsientosHeader::recalcularAsientos(2)['code']);
        $this->assertTrue(AsientosHeader::estaCuadrado(1));
        $this->assertEquals(1, AsientosHeader::count());
        $this->assertEquals(2, CustomerMovimiento::count());
    }

    public function importesCuota()
    {
        return [[150, 179.24], [149.99, 179.23], [162.50, 191.74], [137.50, 166.74, 12.50]];
    }

    private function prepararPago($capital = 150, $gasto = 0)
    {
        DB::table('customer_movimientos')->delete();
        // IDs distintos para detectar si se intercambian el crédito y la cuota.
        DB::table('credit_folder_headers')->update(['id' => 42]);
        foreach ([
            'company' => 'cartola_a, enviar_mails, porcentaje_mora, dias_gracia, interes_fijo_parametrizado',
            'customer' => 'code, nombres, apellidos',
            'customer_tipo_ahorros' => 'status integer, codigo',
            'tipo_ahorros' => 'status integer, descargo_creditos integer, name',
            'type_transactions' => 'action, name, description',
            'customer_movimientos' => 'customer_code, afecta, customer_address, customer_telefono, type_transaction_action, saldo_general, observation, user_created_id',
            'credit_folder_headers' => 'status, total_pagando, updated_at',
            'credit_folder_details' => 'date_vencimiento, created_at, saldo_anterior_cuota, faltante_anterior_cuota, faltante_prox_cuota, fondo_desgravamen, valor_gasto, valor_cuota, valor_final, obervation_pago, date_pay, hour_pay, user_pay_id, updated_at',
        ] as $tabla => $campos) {
            foreach (explode(', ', $campos) as $campo) {
                DB::statement("ALTER TABLE $tabla ADD COLUMN $campo");
            }
        }
        foreach ([\App\Models\CreditFolderAudit::class, \App\Models\CartolaHeader::class, \App\Models\CartolaDetail::class,
            \App\Models\CustomerHistorial::class, \App\Models\TipoAhorrosDetalle::class] as $clase) {
            $modelo = new $clase;
            \Illuminate\Support\Facades\Schema::create($modelo->getTable(), function ($tabla) use ($modelo) {
                $tabla->increments('id');
                foreach (array_unique(array_diff($modelo->getFillable(), ['id'])) as $campo) {
                    if ($modelo instanceof \App\Models\CustomerHistorial && $campo === 'status') {
                        $tabla->boolean('status')->default(true);
                    } else {
                        $tabla->string($campo)->nullable();
                    }
                }
                $tabla->timestamps();
            });
        }
        DB::statement("INSERT INTO customer (id,company_id,code) VALUES (1,1,'S1')");
        DB::statement("INSERT INTO type_transactions (id,company_id,name_corto) VALUES (3,1,'SE')");
        DB::statement("UPDATE type_transactions SET action=CASE WHEN id=1 THEN 'R' ELSE 'S' END, name=name_corto");
        DB::statement('UPDATE tipo_ahorros SET status=1, descargo_creditos=1');
        DB::statement("UPDATE company SET cartola_a=20, enviar_mails=0");
        DB::statement("UPDATE customer_tipo_ahorros SET status=1, codigo='001'");
        DB::statement("UPDATE credit_folder_headers SET status='ENTREGADO', total_pagando=0");
        DB::statement("UPDATE credit_folder_details SET status='PENDIENTE', valor_cuota=179.24, valor_pagado=0");
        DB::statement("INSERT INTO customer_historials (customer_code,customer_tipo_ahorro_id,type_transaction_action,status,valor_movimiento)
            VALUES ('S1',1,'S',1,500)");
        DB::statement("INSERT INTO cartola_headers (company_id, customer_id, customer_code, customer_tipo_ahorro_id, code, status)
            VALUES (1,1,'S1',1,'C1','ACTIVA')");
        $this->mock(\Illuminate\Contracts\Debug\ExceptionHandler::class, function ($mock) {
            $mock->shouldReceive('report')->andReturnUsing(function ($e) { throw $e; });
        });
        DB::table('credit_folder_details')->update(['capital_amortizado' => $capital, 'valor_gasto' => $gasto]);
        DB::table('credit_folder_details')->update(['date_vencimiento'=>'2026-01-31']);
    }

    public function test_historial_por_fecha_de_pago_socio_usuario_y_retiro_verificable()
    {
        $this->prepararPago();
        DB::statement('ALTER TABLE customer ADD COLUMN numero_documento');
        DB::table('customer')->update(['nombres'=>'Ana','numero_documento'=>'123']);
        DB::table('customer_tipo_ahorros')->update(['codigo'=>'001']);
        $modulo = new \App\Http\Livewire\DebitoAutomatico\DebitoAutomaticoComponent();
        $modulo->debitoAutomatico(1,1,false,'100');
        $modulo->historial = true;
        $modulo->pagoDesde = $modulo->pagoHasta = date('Y-m-d');
        $modulo->origenPago = 'mios';
        $modulo->search = '123';
        $datos = $modulo->render()->getData();
        $this->assertEquals(100, $datos['totalPagado']);
        $this->assertEquals('001', $datos['detalle']->first()->cuenta);
        $this->assertEquals(79.24, $datos['detalle']->first()->faltante_prox_cuota);
        $this->assertEquals(CustomerMovimiento::where('type_transaction_name','DEA')->value('code'), $datos['detalle']->first()->movimiento);
        $modulo->search = 'Otro';
        $this->assertEquals(0, $modulo->render()->getData()['detalle']->total());
        $modulo->search = 'Ana';
        $modulo->pagoDesde = $modulo->pagoHasta = date('Y-m-d', strtotime('-1 day'));
        $this->assertEquals(0, $modulo->render()->getData()['detalle']->total());
        $modulo->pagoDesde = $modulo->pagoHasta = date('Y-m-d');
        DB::table('credit_folder_details')->where('id',1)->update(['user_pay_id'=>2]);
        $this->assertEquals(0, $modulo->render()->getData()['detalle']->total());
        $modulo->origenPago = 'vinculados';
        $this->assertEquals(1, $modulo->render()->getData()['detalle']->total());
        $copia = (array) DB::table('customer_movimientos')->where('type_transaction_name','DEA')->first();
        unset($copia['id']);
        DB::table('customer_movimientos')->insert(['company_id'=>2] + $copia);
        $this->assertEquals(1, $modulo->render()->getData()['detalle']->total());
        DB::table('customer_movimientos')->insert($copia);
        $this->assertEquals(0, $modulo->render()->getData()['detalle']->total());
        $modulo->origenPago = 'sin_vinculo';
        $this->assertEquals(100, $modulo->render()->getData()['totalPagado']);
        DB::table('customer_movimientos')->update(['status'=>0]);
        $this->assertEquals(1, $modulo->render()->getData()['detalle']->total());
        DB::table('credit_folder_details')->update(['tipo_pago'=>'EFECTIVO']);
        $this->assertEquals(0, $modulo->render()->getData()['detalle']->total());
    }

    public function test_confirma_y_debita_solo_la_cuenta_elegida_del_socio()
    {
        $this->prepararPago();
        DB::statement("INSERT INTO customer_tipo_ahorros VALUES (2,1,1,1,1,'002'),(3,1,2,1,1,'003')");
        DB::statement("INSERT INTO customer_historials (customer_code,customer_tipo_ahorro_id,type_transaction_action,status,valor_movimiento)
            VALUES ('S1',2,'S',1,250)");
        $modulo = new \App\Http\Livewire\DebitoAutomatico\DebitoAutomaticoComponent();
        $modulo->debitoAutomaticonotificacion(1,2,false);
        $datos = $modulo->getDispatchQueue()[0]['data'];
        $this->assertEquals(25000, $datos['saldo']);
        $this->assertStringContainsString('002', $datos['cuenta']);
        $modulo->debitoAutomatico(1,3,false,'100');
        DB::table('customer_tipo_ahorros')->where('id',2)->update(['status'=>0]);
        $modulo->debitoAutomatico(1,2,false,'100');
        $this->assertEquals(0, CustomerMovimiento::count());
        DB::table('customer_tipo_ahorros')->where('id',2)->update(['status'=>1]);
        $modulo->debitoAutomatico(1,2,false,'100');
        $this->assertEquals(2, CustomerMovimiento::where('type_transaction_name','DEA')->value('customer_tipo_ahorro_id'));
        $this->assertEquals(500, \App\Http\Controllers\Base\BaseController::saldoCuentaCliente(1));
        $this->assertEquals(150, \App\Http\Controllers\Base\BaseController::saldoCuentaCliente(2));
        $this->assertTrue(AsientosHeader::estaCuadrado(1));
    }

    public function test_abono_con_mora_gastos_seguro_interes_y_capital_en_orden()
    {
        $this->prepararPago(130, 12);
        DB::table('company')->update(['porcentaje_mora'=>10, 'dias_gracia'=>0,'interes_fijo_parametrizado'=>0]);
        DB::table('credit_folder_details')->update(['date_vencimiento'=>date('Y-m-d', strtotime('-30 days')), 'fondo_desgravamen'=>8]);
        DB::statement("INSERT INTO plan_cuentas VALUES (8,1,'5.4',null,null,null,1),(9,1,'5.5',null,null,null,1)");
        DB::statement("INSERT INTO config_plan_detalle VALUES (11,1,2,8,0,'credit_folder_details_id','valor_gasto',1),
            (12,1,2,9,0,'credit_folder_details_id','fondo_desgravamen',1)");
        DB::table('credit_folder_details')->insert(['company_id'=>1,'code_folder_header'=>'C','numero_cuota'=>4,
            'status'=>'PENDIENTE','capital_amortizado'=>80,'interes_periodo'=>20,'valor_cuota'=>100,'date_vencimiento'=>date('Y-m-d')]);
        $modulo = new \App\Http\Livewire\DebitoAutomatico\DebitoAutomaticoComponent();
        $modulo->debitoAutomaticonotificacion(1,1,true);
        $this->assertEquals(19716, $modulo->getDispatchQueue()[0]['data']['total']);
        $modulo->debitoAutomatico(1,1,true,'35.00',19716);
        $this->assertEquals([1=>35,5=>17.92,8=>12,9=>5.08], DB::table('asientos_detalle')->pluck('valor','plan_cuentas_id')->all());
        $this->assertEquals(162.16, DB::table('credit_folder_details')->find(2)->faltante_anterior_cuota);
        $modulo->debitoAutomatico(2,1,false,'262.16',26216);
        $this->assertEquals([1=>262.16,9=>2.92,4=>49.24,2=>210], DB::table('asientos_detalle')->where('asientos_header_id',2)->pluck('valor','plan_cuentas_id')->all());
        $this->assertTrue(AsientosHeader::estaCuadrado(1));
        $this->assertTrue(AsientosHeader::estaCuadrado(2));
        $this->assertEquals(2, DB::table('credit_folder_details')->count());
    }

    public function test_adelanto_saldo_insuficiente_y_fallo_de_configuracion_no_duplican_el_cobro()
    {
        $this->prepararPago();
        DB::table('credit_folder_details')->update(['saldo_anterior_cuota'=>10]);
        DB::table('customer_historials')->update(['valor_movimiento'=>100]);
        $modulo = new \App\Http\Livewire\DebitoAutomatico\DebitoAutomaticoComponent();
        $modulo->debitoAutomatico(1,1,false,'100.01');
        DB::table('plan_cuentas')->where('id',4)->update(['status'=>0]);
        $modulo->debitoAutomatico(1,1,false,'100');
        $this->assertEquals(0, CustomerMovimiento::count());
        $this->assertEquals(1, DB::table('credit_folder_details')->count());
        DB::table('plan_cuentas')->where('id',4)->update(['status'=>1]);
        $modulo->debitoAutomatico(1,1,false,'100');
        $this->assertEquals([1=>100,4=>19.24,2=>80.76], DB::table('asientos_detalle')->pluck('valor','plan_cuentas_id')->all());
        $this->assertEquals(69.24, DB::table('credit_folder_details')->find(2)->faltante_anterior_cuota);
    }

    public function test_abono_ultima_letra_y_cobro_del_faltante_con_asientos_individuales()
    {
        $this->prepararPago();
        $modulo = new \App\Http\Livewire\DebitoAutomatico\DebitoAutomaticoComponent();
        $modulo->debitoAutomatico(1,1,false,'100.00',17924);
        $this->assertEquals(2, CustomerMovimiento::count(), json_encode($modulo->getDispatchQueue()));
        $this->assertEquals([1=>100,2=>70.76,4=>29.24], DB::table('asientos_detalle')->pluck('valor','plan_cuentas_id')->all());
        $siguiente = DB::table('credit_folder_details')->find(2);
        $this->assertEquals(79.24, $siguiente->faltante_anterior_cuota);
        $this->assertEquals('2026-02-28', $siguiente->date_vencimiento);
        $this->assertEquals('PENDIENTE', $siguiente->status);
        $modulo->debitoAutomatico(2,1,false,'79.24',7924);
        $this->assertEquals(4, CustomerMovimiento::count(), json_encode($modulo->getDispatchQueue()));
        $this->assertEquals([1=>79.24,2=>79.24], DB::table('asientos_detalle')->where('asientos_header_id',2)->pluck('valor','plan_cuentas_id')->all());
        $this->assertEquals(179.24, DB::table('credit_folder_headers')->value('total_pagando'));
        $this->assertEquals('200', AsientosHeader::recalcularAsientos(2)['code']);
        $this->assertEquals(2, AsientosHeader::count());
    }

    public function test_abonos_consecutivos_con_redondeo_y_recalculo()
    {
        $this->prepararPago(149.99);
        $modulo = new \App\Http\Livewire\DebitoAutomatico\DebitoAutomaticoComponent();
        foreach ([1=>'0.01', 2=>'29.23', 3=>'150.00'] as $id => $importe) {
            $modulo->debitoAutomatico($id,1,false,$importe);
            $this->assertEquals($id, AsientosHeader::count(), json_encode($modulo->getDispatchQueue()));
            $this->assertEquals(['debe'=>$importe,'haber'=>$importe], AsientosHeader::totales($id));
        }
        $this->assertEquals('200', AsientosHeader::recalcularAsientos(6)['code']);
        $this->assertEquals(150, DB::table('asientos_detalle')->where('plan_cuentas_id',2)->sum('valor'));
        $this->assertEquals(29.24, DB::table('asientos_detalle')->where('plan_cuentas_id',4)->sum('valor'));
        $this->assertEquals(3, DB::table('credit_folder_details')->count());
        $this->assertEquals(179.24, DB::table('credit_folder_headers')->value('total_pagando'));
    }

    public function test_rechaza_importes_invalidos_y_revierte_si_se_omite_pca()
    {
        $this->prepararPago();
        $modulo = new \App\Http\Livewire\DebitoAutomatico\DebitoAutomaticoComponent();
        foreach (['0','-1','1.001','180','abc'] as $valor) {
            $modulo->debitoAutomatico(1,1,false,$valor);
        }
        $modulo->debitoAutomatico(1,1,false,'100',18000);
        DB::table('company')->update(['contabilidad'=>0]);
        $modulo->debitoAutomatico(1,1,false,'100');
        $this->assertSame(0, CustomerMovimiento::count());
        $this->assertSame(0, AsientosHeader::count());
        $this->assertSame(1, DB::table('credit_folder_details')->count());
        $this->assertSame('PENDIENTE', DB::table('credit_folder_details')->value('status'));
        $this->assertSame(0, DB::table('cartola_details')->count());
    }
    /** @dataProvider importesCuota */
    public function test_pago_completo_revierte_si_falla_la_configuracion_y_no_cobra_dos_veces($capital, $haber, $gasto = 0)
    {
        $this->prepararPago($capital, $gasto);
        $modulo = new \App\Http\Livewire\DebitoAutomatico\DebitoAutomaticoComponent();
        DB::table('plan_cuentas')->where('id',2)->update(['status'=>0]);
        $modulo->debitoAutomatico(1,1,false);
        $this->assertEquals(0, CustomerMovimiento::count());
        $this->assertEquals(0, DB::table('cartola_details')->count());
        $this->assertEquals(1, DB::table('customer_historials')->count());
        $this->assertSame('PENDIENTE', DB::table('credit_folder_details')->value('status'));
        DB::table('plan_cuentas')->where('id',2)->update(['status'=>1]);
        $modulo->debitoAutomatico(1,1,false);
        $modulo->debitoAutomatico(1,1,false);
        $this->assertEquals(2, CustomerMovimiento::count(), json_encode($modulo->getDispatchQueue()));
        foreach (['DEA', 'PCA'] as $codigo) {
            $movimiento = CustomerMovimiento::where('type_transaction_name', $codigo)->firstOrFail();
            $this->assertEquals(42, $movimiento->credit_folder_header_id);
            $this->assertEquals(1, $movimiento->credit_folder_details_id);
        }
        $this->assertEquals(1, AsientosHeader::count());
        $this->assertEquals(3, AsientosHeader::find(1)->detalles()->where('valor', '>', 0)->count());
        $this->assertEquals(1, DB::table('cartola_details')->count());
        $this->assertEquals(3, DB::table('customer_historials')->count());
        $this->assertSame('PAGADA', DB::table('credit_folder_details')->value('status'));
        $this->assertEquals(179.24, DB::table('credit_folder_headers')->value('total_pagando'));
        $this->assertEquals(['debe'=>179.24,'haber'=>$haber], AsientosHeader::totales(1));
        $alerta = $modulo->getDispatchQueue()[1]['data'];
        $this->assertSame($haber == 179.24 ? 'success' : 'warning', $alerta['color']);
        if ($gasto) {
            $this->assertTrue(AsientosHeader::find(1)->pendiente_contable);
            $this->assertStringContainsString('$12.50', $alerta['mensaje']);
        }
        if ($haber != 179.24) {
            $this->assertStringContainsString('Pago realizado', $alerta['mensaje']);
            $this->assertTrue(AsientosHeader::recalcularAsientos(2)['warning']);
            $this->assertEquals(1, AsientosHeader::count());
            $this->assertEquals(2, CustomerMovimiento::count());
        }
    }
    public function test_saldo_disponible_por_cuenta_coincide_con_el_cobro()
    {
        DB::statement('ALTER TABLE customer ADD COLUMN code');
        DB::statement("INSERT INTO customer VALUES (1,1,'S1')");
        DB::statement('CREATE TABLE customer_historials (customer_code,customer_tipo_ahorro_id integer,type_transaction_action,status integer,valor_movimiento)');
        DB::statement("INSERT INTO customer_historials VALUES ('S1',1,'S',1,500),('S1',1,'R',1,40),
            ('S1',1,'S',0,100),('S2',1,'S',1,125),('S1',2,'S',1,10)");
        DB::statement('CREATE TABLE tipo_ahorros_detalle (tipo_ahorros_id integer,bloqueado integer,valor)');
        DB::statement('INSERT INTO tipo_ahorros_detalle VALUES (1,1,25.50),(1,0,50)');
        $filas = collect([1,1,2,null])->map(function ($id) {
            return (object) ['customer_tipo_ahorros_id'=>$id,'codigo_socio'=>'S1','tipo_ahorros_id'=>1];
        });
        $modulo = new \App\Http\Livewire\DebitoAutomatico\DebitoAutomaticoComponent();
        $metodo = new \ReflectionMethod($modulo, 'cargarSaldos');
        $metodo->setAccessible(true);
        $metodo->invoke($modulo, $filas);
        $this->assertEquals([434.50,434.50,0,null], $filas->pluck('saldo_disponible')->all());
        $this->assertEquals(\App\Http\Controllers\Base\BaseController::saldoCuentaCliente(1), $filas[0]->saldo_disponible);
    }

    public function test_sin_mora_y_plazo_abierto()
    {
        DB::table('credit_folder_headers')->update(['cuotas_pagar' => 13]);
        DB::table('credit_folder_details')->update(['interes_mora' => 0, 'valor_pagado' => 179.24]);
        DB::table('customer_movimientos')->update(['valor_movimiento' => 179.24]);
        $this->assertSame('200', AsientosHeader::recalcularAsientos(1)['code']);
        $this->assertEquals([1=>179.24,3=>150,4=>29.24], DB::table('asientos_detalle')->where('asientos_header_id',1)->pluck('valor','plan_cuentas_id')->all());
    }

    public function test_rechaza_ambiguedad_desglose_vacio_y_movimiento_huerfano()
    {
        DB::table('plan_cuentas')->where('id',3)->update(['tiempo_inicio'=>360]);
        $this->assertSame('204', AsientosHeader::recalcularAsientos(2)['code']);
        DB::table('plan_cuentas')->where('id',3)->update(['tiempo_inicio'=>361]);
        DB::table('credit_folder_details')->update(['capital_amortizado'=>0, 'interes_periodo'=>0, 'interes_mora'=>0]);
        $this->assertSame('204', AsientosHeader::recalcularAsientos(2)['code']);
        DB::table('credit_folder_details')->update(['capital_amortizado'=>150]);
        DB::table('customer_movimientos')->where('id',2)->delete();
        $this->assertSame('204', AsientosHeader::recalcularAsientos(1)['code']);
        $this->assertSame(0, AsientosHeader::count());
    }
}
