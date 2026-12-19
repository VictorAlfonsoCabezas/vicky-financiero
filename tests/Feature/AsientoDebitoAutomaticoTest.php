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
        DB::statement("INSERT INTO config_plan_detalle VALUES (6,1,1,6,0,'valor_movimiento',null,1),
            (7,1,2,6,1,'valor_movimiento',null,1),(8,1,1,7,0,'valor_movimiento',null,1),(9,1,2,7,1,'valor_movimiento',null,1)");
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

    private function configurarHaberRepetido()
    {
        DB::table('config_plan_detalle')->where('id',6)->delete();
        foreach ([2,3,4,5] as $cuenta) {
            DB::table('config_plan_detalle')->insert([
                'company_id'=>1, 'config_plan_header_id'=>1, 'plan_cuentas_id'=>$cuenta,
                'debe_haber'=>0, 'campo_foraneo'=>'valor_movimiento', 'status'=>1,
            ]);
        }
    }

    public function test_con_desglose_repetido_solo_pca_abona_capital_e_intereses()
    {
        $this->configurarHaberRepetido();
        DB::table('plan_cuentas')->where('id',6)->update(['codigo'=>'9.8.7']);
        foreach ([1,2] as $origen) {
            $r = AsientosHeader::recalcularAsientos($origen);
            $this->assertSame('200', $r['code'], $r['msg']);
            $this->assertEquals(2, AsientosHeader::count());
            $this->assertEquals([1=>181.24,6=>181.24], AsientosHeader::find($r['egreso_id'])->detalles->pluck('valor','plan_cuentas_id')->all());
            $this->assertEquals([6=>181.24,2=>150,4=>29.24,5=>2], AsientosHeader::find($r['ingreso_id'])->detalles->pluck('valor','plan_cuentas_id')->all());
        }
    }

    public function test_desglose_repetido_no_adivina_entre_dos_cuentas_o_una_plantilla_incompleta()
    {
        $this->configurarHaberRepetido();
        DB::statement("INSERT INTO plan_cuentas VALUES (10,1,'9.9',null,null,null,1)");
        DB::statement("INSERT INTO config_plan_detalle VALUES (20,1,2,10,1,'valor_movimiento',null,1)");
        $this->assertSame('204', AsientosHeader::recalcularAsientos(1)['code']);
        DB::table('config_plan_detalle')->where('id',20)->delete();
        DB::table('config_plan_detalle')->where('config_plan_header_id',1)->where('plan_cuentas_id',4)->delete();
        $this->assertSame('204', AsientosHeader::recalcularAsientos(1)['code']);
        $this->assertEquals(0, AsientosHeader::count());
    }

    public function test_cada_asiento_usa_el_concepto_de_su_plantilla_al_crear_y_recalcular()
    {
        foreach ([[3,2],[2,3]] as [$dea,$pca]) {
            DB::table('config_plan_header')->where('id',1)->update(['concepto_id'=>$dea]);
            DB::table('config_plan_header')->where('id',2)->update(['concepto_id'=>$pca]);
            $resultado = AsientosHeader::recalcularAsientos(2);
            $this->assertSame('200', $resultado['code']);
            foreach ([1=>[$dea,'DEA'],2=>[$pca,'PCA']] as $id=>[$concepto,$codigo]) {
                $asiento = AsientosHeader::where('customer_movimiento_id',$id)->firstOrFail();
                $this->assertEquals($concepto, $asiento->concepto_id);
                $this->assertEquals($id, $asiento->config_plan_header_id);
                $this->assertStringStartsWith($codigo.' ', $asiento->descripcion);
            }
        }
    }

    public function test_reproduce_la_cuota_13_con_diferencia_solo_en_el_ingreso()
    {
        $this->configurarHaberRepetido();
        DB::table('credit_folder_details')->update(['numero_cuota'=>13,'capital_amortizado'=>146.21,
            'interes_periodo'=>18.54,'interes_mora'=>16.48]);
        DB::table('credit_folder_headers')->update(['cuotas_pagar'=>24]);
        DB::table('config_plan_header')->where('id',2)->update(['concepto_id'=>3]);
        $resultado = AsientosHeader::recalcularAsientos(1);
        $this->assertTrue($resultado['warning']);
        $this->assertEquals($resultado['ingreso_id'], $resultado['asiento_id']);
        $this->assertEquals(['debe'=>181.24,'haber'=>181.24], AsientosHeader::totales($resultado['egreso_id']));
        $this->assertEquals(['debe'=>181.24,'haber'=>181.23], AsientosHeader::totales($resultado['ingreso_id']));
        $this->assertEquals(3, AsientosHeader::find($resultado['ingreso_id'])->concepto_id);
        $this->assertEquals([0,1], DB::table('asientos_detalle')->where('plan_cuentas_id',6)
            ->orderBy('asientos_header_id')->pluck('debe_haber')->all());
    }

    public function test_usa_la_cuenta_comun_configurada_y_el_debe_de_dea()
    {
        DB::statement("INSERT INTO plan_cuentas VALUES (8,1,'2.9.90.90.25',null,null,null,1),
            (9,1,'2.1.02',null,null,null,1)");
        DB::table('config_plan_detalle')->where('id',1)->update(['plan_cuentas_id'=>9]);
        DB::table('config_plan_detalle')->where('id',7)->update(['plan_cuentas_id'=>8]);
        DB::statement("INSERT INTO config_plan_detalle VALUES (10,1,1,8,0,'valor_movimiento',null,1)");
        DB::table('tipo_ahorros')->update(['config_plan_retiro_id'=>2]);
        $resultado = AsientosHeader::recalcularAsientos(1);
        $this->assertSame('200', $resultado['code'], $resultado['msg']);
        $this->assertEquals([9,8], AsientosHeader::find($resultado['egreso_id'])->detalles->pluck('plan_cuentas_id')->all());
        $this->assertEquals([8,2,4,5], AsientosHeader::find($resultado['ingreso_id'])->detalles->pluck('plan_cuentas_id')->all());
    }

    public function test_regularizacion_muestra_el_codigo_configurado()
    {
        $this->prepararHistorico();
        DB::table('plan_cuentas')->where('id',6)->update(['codigo'=>'2.9.90.90.25']);
        $vista = \App\Services\RegularizarDebitoAutomatico::revisar(1295);
        $this->assertStringContainsString('2.9.90.90.25', $vista['texto']);
        $this->assertStringNotContainsString('1.1.01.05.01', $vista['texto']);
    }

    public function test_rechaza_contrapartidas_ambiguas_duplicadas_o_de_otra_empresa()
    {
        DB::table('plan_cuentas')->where('id',7)->update(['banco_id'=>null]);
        $this->assertSame('204', AsientosHeader::recalcularAsientos(1)['code']);
        DB::table('config_plan_detalle')->where('id',8)->update(['plan_cuentas_id'=>6]);
        $this->assertSame('204', AsientosHeader::recalcularAsientos(1)['code']);
        DB::table('plan_cuentas')->where('id',6)->update(['company_id'=>2]);
        $this->assertSame('204', AsientosHeader::recalcularAsientos(1)['code']);
        $this->assertSame(0, AsientosHeader::count());
    }

    public function test_sin_contrapartida_en_pca_no_se_utiliza_un_banco()
    {
        DB::table('config_plan_detalle')->where('id',7)->update(['status'=>0]);
        $resultado = AsientosHeader::recalcularAsientos(1);
        $this->assertSame('204', $resultado['code']);
        $this->assertStringContainsString('/configuracion-cuenta', $resultado['msg']);
        $this->assertEquals(0, AsientosHeader::count());
    }

    public function test_si_falla_el_ingreso_se_revierte_el_egreso()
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

    public function test_dos_asientos_al_recalcular_desde_cualquier_movimiento()
    {
        foreach ([1,2] as $id) {
            $resultado = AsientosHeader::recalcularAsientos($id);
            $this->assertSame('200', $resultado['code'], $resultado['msg']);
            $this->assertSame(2, AsientosHeader::count());
            $this->assertEquals(['debe' => 181.24, 'haber' => 181.24], AsientosHeader::totales(1));
            $this->assertEquals([1=>181.24,6=>181.24], DB::table('asientos_detalle')->where('asientos_header_id',1)->pluck('valor','plan_cuentas_id')->all());
            $this->assertEquals([6=>181.24,2=>150,4=>29.24,5=>2], DB::table('asientos_detalle')->where('asientos_header_id',2)->pluck('valor','plan_cuentas_id')->all());
        }
    }

    public function test_ambos_movimientos_figuran_cuadrados_en_todos_los_modulos()
    {
        AsientosHeader::recalcularAsientos(1);
        $componente = new \App\Http\Livewire\TodosModulos\TodosModulosComponent();
        $consulta = new \ReflectionMethod($componente, 'consultaModulos');
        $consulta->setAccessible(true);
        $filas = $consulta->invoke($componente, 1, '2026-12-01', '2026-12-31')->get();
        $this->assertCount(2, $filas);
        foreach ($filas as $fila) {
            $this->assertEquals($fila->id, $fila->asiento_header_id);
            $this->assertSame('cuadrado', $fila->estado_contable);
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
    public function importesCuota()
    {
        return [[150, 179.24], [149.99, 179.23], [162.50, 191.74]];
    }

    /** @dataProvider importesCuota */
    public function test_pago_completo_revierte_si_falla_la_configuracion_y_no_cobra_dos_veces($capital, $haber)
    {
        DB::table('customer_movimientos')->delete();
        // IDs distintos para detectar si se intercambian el crédito y la cuota.
        DB::table('credit_folder_headers')->update(['id' => 42]);
        foreach ([
            'company' => 'cartola_a, enviar_mails',
            'customer' => 'code, nombres, apellidos',
            'customer_tipo_ahorros' => 'status integer',
            'type_transactions' => 'action, name, description',
            'customer_movimientos' => 'customer_code, afecta, customer_address, customer_telefono, type_transaction_action, saldo_general, observation, user_created_id',
            'credit_folder_headers' => 'status, total_pagando, updated_at',
            'credit_folder_details' => 'valor_cuota, valor_final, obervation_pago, date_pay, hour_pay, user_pay_id, updated_at',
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
                    $tabla->string($campo)->nullable();
                }
                $tabla->timestamps();
            });
        }
        DB::statement("INSERT INTO customer (id,company_id,code) VALUES (1,1,'S1')");
        DB::statement("INSERT INTO type_transactions (id,company_id,name_corto) VALUES (3,1,'SE')");
        DB::statement("UPDATE type_transactions SET action=CASE WHEN id=1 THEN 'R' ELSE 'S' END, name=name_corto");
        DB::statement("UPDATE company SET cartola_a=20, enviar_mails=0");
        DB::statement("UPDATE customer_tipo_ahorros SET status=1");
        DB::statement("UPDATE credit_folder_headers SET status='ENTREGADO', total_pagando=0");
        DB::statement("UPDATE credit_folder_details SET status='PENDIENTE', valor_cuota=179.24, valor_pagado=0");
        DB::statement("INSERT INTO customer_historials (customer_code,customer_tipo_ahorro_id,type_transaction_action,status,valor_movimiento)
            VALUES ('S1',1,'S',1,500)");
        DB::statement("INSERT INTO cartola_headers (company_id, customer_id, customer_code, customer_tipo_ahorro_id, code, status)
            VALUES (1,1,'S1',1,'C1','ACTIVA')");
        $this->mock(\Illuminate\Contracts\Debug\ExceptionHandler::class, function ($mock) {
            $mock->shouldReceive('report')->andReturnUsing(function ($e) { throw $e; });
        });
        DB::table('credit_folder_details')->update(['capital_amortizado' => $capital]);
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
        $this->assertEquals(2, AsientosHeader::count());
        $this->assertEquals(3, AsientosHeader::find(2)->detalles()->where('valor', '>', 0)->count());
        $this->assertEquals(1, DB::table('cartola_details')->count());
        $this->assertEquals(3, DB::table('customer_historials')->count());
        $this->assertSame('PAGADA', DB::table('credit_folder_details')->value('status'));
        $this->assertEquals(179.24, DB::table('credit_folder_headers')->value('total_pagando'));
        $this->assertEquals(['debe'=>179.24,'haber'=>$haber], AsientosHeader::totales(2));
        $alerta = $modulo->getDispatchQueue()[1]['data'];
        $this->assertSame($haber == 179.24 ? 'success' : 'warning', $alerta['color']);
        if ($haber != 179.24) {
            $this->assertStringContainsString('Pago realizado', $alerta['mensaje']);
            $this->assertTrue(AsientosHeader::recalcularAsientos(2)['warning']);
            $this->assertEquals(2, AsientosHeader::count());
            $this->assertEquals(2, CustomerMovimiento::count());
        }
    }
    public function test_sin_mora_y_plazo_abierto()
    {
        DB::table('credit_folder_headers')->update(['cuotas_pagar' => 13]);
        DB::table('credit_folder_details')->update(['interes_mora' => 0, 'valor_pagado' => 179.24]);
        DB::table('customer_movimientos')->update(['valor_movimiento' => 179.24]);
        $this->assertSame('200', AsientosHeader::recalcularAsientos(1)['code']);
        $this->assertEquals([6=>179.24,3=>150,4=>29.24], DB::table('asientos_detalle')->where('asientos_header_id',2)->pluck('valor','plan_cuentas_id')->all());
    }

    public function test_rechaza_ambiguedad_desglose_vacio_y_movimiento_huerfano()
    {
        DB::table('plan_cuentas')->where('id',3)->update(['tiempo_inicio'=>360]);
        $this->assertSame('204', AsientosHeader::recalcularAsientos(1)['code']);
        DB::table('plan_cuentas')->where('id',3)->update(['tiempo_inicio'=>361]);
        DB::table('credit_folder_details')->update(['capital_amortizado'=>0, 'interes_periodo'=>0, 'interes_mora'=>0]);
        $this->assertSame('204', AsientosHeader::recalcularAsientos(1)['code']);
        DB::table('credit_folder_details')->update(['capital_amortizado'=>150]);
        DB::table('customer_movimientos')->where('id',2)->delete();
        $this->assertSame('204', AsientosHeader::recalcularAsientos(1)['code']);
        $this->assertSame(0, AsientosHeader::count());
    }
}
