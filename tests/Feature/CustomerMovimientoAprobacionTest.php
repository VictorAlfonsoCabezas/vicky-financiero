<?php

namespace Tests\Feature;

use App\Http\Livewire\CustomerMovimientoAprobacion\CustomerMovimientoAprobacionComponent;
use App\Models\{Bancos, Bovedas, CartolaDetail, CartolaHeader, Company, Customer, CustomerHistorial, CustomerMovimiento, CustomerMovimientoSolicitud, CustomerTipoAhorros, DescargoBovedasHeader, FormasPago, OperacionesDescargoBovedas, TipoAhorros, TipoAhorrosDetalle, TypeTransaction, WhaEnvios};
use App\User;
use App\Models\{AsientosDetalle, AsientosHeader, Conceptos, ConfigPlanDetalle, ConfigPlanHeader, PlanCuentas, TransaccionesCuentas};

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CustomerMovimientoAprobacionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'approval_test', 'database.connections.approval_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        foreach ([AsientosDetalle::class, AsientosHeader::class, Conceptos::class, ConfigPlanDetalle::class,
            ConfigPlanHeader::class, PlanCuentas::class, TransaccionesCuentas::class, User::class,
            Bancos::class, Bovedas::class, CartolaDetail::class, CartolaHeader::class, Company::class,
            Customer::class, CustomerHistorial::class, CustomerMovimiento::class, CustomerMovimientoSolicitud::class,
            CustomerTipoAhorros::class, DescargoBovedasHeader::class, FormasPago::class, OperacionesDescargoBovedas::class,
            TipoAhorros::class, TipoAhorrosDetalle::class, TypeTransaction::class, WhaEnvios::class] as $class) {
            $model = new $class;
            Schema::create($model->getTable(), function (Blueprint $t) use ($model) {
                $t->increments('id');
                if ($model instanceof TipoAhorros) $t->boolean('cuenta_transaccional')->default(false);
                if ($model instanceof CustomerMovimiento) $t->integer('config_plan_regla_id')->nullable();
                if ($model instanceof CustomerMovimiento) $t->integer('config_plan_ahorro_id')->nullable();
                if ($model instanceof CustomerMovimientoSolicitud) $t->text('reglas_aprobacion')->nullable();
                foreach (array_unique($model->getFillable()) as $field) {
                    if ($field === 'id') continue;
                    if ($field === 'status' && !($model instanceof CartolaHeader)) $t->boolean($field)->default(true);
                    else $t->string($field)->nullable();
                }
                $t->timestamps();
            });
        }
        DB::table('company')->insert(['id' => 10, 'comercial_name' => 'Test', 'cartola_a' => 100, 'cartola_b' => 100]);
        $user = new User; $user->id = 1; $user->company_id = 10;
        $user->setRelation('company', Company::find(10));
        $this->actingAs($user);
        DB::table('customer')->insert(['id' => 1, 'company_id' => 10, 'code' => 'CLI001', 'nombres' => 'Ana', 'apellidos' => 'Test', 'numero_documento' => '00123']);
        DB::table('tipo_ahorros')->insert(['id' => 1, 'company_id' => 10, 'name' => 'Ahorros']);
        DB::table('customer_tipo_ahorros')->insert(['id' => 1, 'company_id' => 10, 'customer_id' => 1, 'tipo_ahorros_id' => 1, 'codigo' => 'CTA001']);
        DB::table('bovedas')->insert(['id' => 1, 'company_id' => 10, 'principal' => 1]);
        DB::table('formas_pago')->insert(['id' => 1, 'nombre' => 'Efectivo']);
        DB::table('operaciones_descargo_bovedas')->insert(['id' => 1, 'company_id' => 10, 'nombre_corto' => 'INVA', 'descripcion' => 'Ingreso']);
        foreach (['SOL', 'SE', 'SC'] as $i => $name) DB::table('type_transactions')->insert(['id' => $i + 1, 'company_id' => 10, 'name_corto' => $name, 'name' => $name, 'action' => 'S', 'afecta' => $name === 'SE' ? 'E' : 'C']);
        DB::table('cartola_headers')->insert(['id' => 1, 'company_id' => 10, 'customer_id' => 1, 'customer_tipo_ahorro_id' => 1, 'status' => 'ACTIVA', 'code' => '001']);
    }

    private function requestRow(array $data = [])
    {
        return CustomerMovimientoSolicitud::create(array_merge(['company_id' => 10, 'customer_id' => 1,
            'customer_tipo_ahorro_id' => 1, 'forma_pago_id' => '1', 'valor' => '100.00', 'estado' => 'PENDIENTE',
            'fecha_creacion' => '2026-10-06', 'comprobante' => 'REF001'], $data));
    }

    private function approve($component, $id)
    {
        $component->aceptar($id);
    }

    private function prepararReglas()
    {
        DB::table('formas_pago')->insert([
            ['id' => 2, 'nombre' => 'CHEQUE '],
            ['id' => 8, 'nombre' => ' Transferencia '],
        ]);
        DB::table('company')->update(['contabilidad' => 1, 'fecha_inicio_contable' => '2020-01-01']);
        DB::table('tipo_ahorros')->update(['cuenta_transaccional' => 1]);
        TypeTransaction::create(['id' => 4, 'company_id' => 10, 'name_corto' => 'DCT', 'name' => 'Débito', 'action' => 'R', 'afecta' => 'C']);
        foreach ([1 => 'DIARIO', 2 => 'EGRESO'] as $id => $nombre) {
            Conceptos::create(['id' => $id, 'company_id' => 10, 'nombre' => $nombre]);
            PlanCuentas::create(['id' => $id, 'company_id' => 10, 'codigo' => "2.1.$id"]);
        }
        foreach ([1, 39, 40, 41] as $id) {
            ConfigPlanHeader::create(['id' => $id, 'company_id' => 10, 'concepto_id' => 1, 'type_transaction_id' => $id === 1 ? 1 : 9]);
            foreach ([1 => 1, 2 => 0] as $plan => $lado) {
                ConfigPlanDetalle::create(['company_id' => 10, 'config_plan_header_id' => $id,
                    'plan_cuentas_id' => $plan, 'debe_haber' => $lado, 'campo_foraneo' => 'valor_movimiento']);
            }
            if ($id === 1) continue;
            TransaccionesCuentas::create(['id' => $id, 'tipo_ahorro_id' => 1, 'config_plan_header_id' => $id,
                'concepto' => "Regla $id", 'valor_recaudacion' => 1, 'porcentaje_recaudacion' => $id === 40 ? 1 : 0,
                'valor_multa' => $id === 41 ? 2 : 0, 'dia_mes' => 15]);
        }
    }

    private function confirmarReglas($solicitud, $decisiones)
    {
        $firma = null;
        return \Livewire\Livewire::test(CustomerMovimientoAprobacionComponent::class)
            ->call('prepararAprobacion', $solicitud->id)
            ->assertDispatchedBrowserEvent('confirmar-deposito', function ($evento, $datos) use (&$firma) {
                $firma = $datos['firma'];
                return count($datos['reglas']) === 3 && $datos['reglas'][2]['multa'];
            })->call('aceptar', $solicitud->id, $decisiones, $firma);
    }

    public function testReglasPorDepositoConMultaAutorizadaYOmitida()
    {
        $this->prepararReglas();
        $primera = $this->requestRow();
        $this->confirmarReglas($primera, [41 => true])->assertHasNoErrors();
        $this->assertEquals([100, 1, 1, 2], CustomerMovimiento::orderBy('id')->pluck('valor_movimiento')->all());
        $this->assertEquals([1, 39, 40, 41], AsientosHeader::whereNotNull('customer_movimiento_id')->orderBy('id')->pluck('config_plan_header_id')->all());
        $this->assertEquals(96, CartolaDetail::orderByDesc('id')->value('saldo_transaction'));
        $retiro = CustomerMovimiento::where('config_plan_regla_id', 40)->firstOrFail();
        AsientosHeader::recalcularAsientos($retiro->id);
        $this->assertEquals(40, AsientosHeader::where('customer_movimiento_id', $retiro->id)->value('config_plan_header_id'));
        $segunda = $this->requestRow(['valor' => 50]);
        $this->confirmarReglas($segunda, [41 => false])->assertHasNoErrors();
        $this->assertFalse(json_decode($segunda->fresh()->reglas_aprobacion, true)['reglas'][2]['cobrar']);
        $this->assertEquals(144.5, CartolaDetail::orderByDesc('id')->value('saldo_transaction'));
        $this->assertEquals(7, AsientosHeader::whereNotNull('customer_movimiento_id')->count());
        $this->assertEquals(14, AsientosDetalle::count());
        $this->assertEquals(7, CustomerHistorial::count());
    }

    public function testImportesEditadosSoloAfectanLaAprobacionActual()
    {
        $this->prepararReglas();
        $solicitud = $this->requestRow();
        $this->confirmarReglas($solicitud, [39 => '3.50', 40 => '0.75', 41 => '5.25'])->assertHasNoErrors();
        $registro = json_decode($solicitud->fresh()->reglas_aprobacion, true);
        $multa = $registro['reglas'][2];
        $this->assertEquals(1, $registro['usuario_id']);
        $this->assertSame('2.00', $multa['valor_original']);
        $this->assertSame('5.25', $multa['valor']);
        $this->assertTrue($multa['cobrar']);
        $this->assertEquals(2, TransaccionesCuentas::findOrFail(41)->valor_multa);
        $this->assertEquals([100, 3.50, 0.75, 5.25], CustomerMovimiento::orderBy('id')->pluck('valor_movimiento')->all());
        foreach ([0 => '3.50', 1 => '0.75'] as $indice => $valor) {
            $regla = $registro['reglas'][$indice];
            $this->assertSame('1.00', $regla['valor_original']);
            $this->assertSame($valor, $regla['valor']);
            $this->assertEquals([$valor, $valor], AsientosHeader::findOrFail($regla['asiento_id'])->detalles()->pluck('valor')->all());
        }
        $this->assertEquals([5.25, 5.25], AsientosHeader::findOrFail($multa['asiento_id'])->detalles()->pluck('valor')->all());
        $this->assertEquals(90.50, CartolaDetail::orderByDesc('id')->value('saldo_transaction'));
        $this->assertEquals(5.25, CustomerHistorial::orderByDesc('id')->value('valor_movimiento'));
        $this->confirmarReglas($this->requestRow(), [41 => '0.50'])->assertHasNoErrors();
        $this->assertEquals([1, 1, 0.50], CustomerMovimiento::orderBy('id')->pluck('valor_movimiento')->take(-3)->values()->all());
        $this->assertEquals(0.50, CustomerMovimiento::orderByDesc('id')->value('valor_movimiento'));
    }

    public function testMultaEditadaInvalidaOSinSaldoDejaPendienteElDeposito()
    {
        $this->prepararReglas();
        $solicitud = $this->requestRow();
        foreach ([false, '0', '1.001', '99.01'] as $valor) {
            $this->confirmarReglas($solicitud, [39 => $valor, 41 => false])->assertHasErrors('solicitud');
            $this->assertSame('PENDIENTE', $solicitud->fresh()->estado);
            $this->assertEquals(0, CustomerMovimiento::count());
        }
        foreach (['0', '-1', '0.001', '1e2', '1000000', '98.01'] as $valor) {
            $this->confirmarReglas($solicitud, [41 => $valor])->assertHasErrors('solicitud');
            $this->assertSame('PENDIENTE', $solicitud->fresh()->estado);
            $this->assertEquals(0, CustomerMovimiento::count());
            $this->assertEquals(0, AsientosHeader::count());
        }
    }

    public function testNoHayCobrosParcialesSinDecisionSaldoOAsiento()
    {
        $this->prepararReglas();
        $solicitud = $this->requestRow();
        $this->confirmarReglas($solicitud, [])->assertHasErrors('solicitud');
        TransaccionesCuentas::where('id', 41)->update(['valor_multa' => 101]);
        $this->confirmarReglas($solicitud, [41 => true])->assertHasErrors('solicitud');
        TransaccionesCuentas::where('id', 40)->update(['config_plan_header_id' => null]);
        $this->confirmarReglas($solicitud, [41 => false])->assertHasErrors('solicitud');
        $this->assertEquals('PENDIENTE', $solicitud->fresh()->estado);
        $this->assertEquals(0, CustomerMovimiento::count());
        $this->assertEquals(0, AsientosHeader::count());
        $this->assertEquals(0, CartolaDetail::count());
    }

    public function testDepositoDivididoCobraUnaVezYExigeConfirmarCambios()
    {
        $this->prepararReglas();
        foreach (['E' => 40, 'C' => 60] as $afecta => $valor) {
            TipoAhorrosDetalle::create(['company_id' => 10, 'tipo_ahorros_id' => 1, 'afecta' => $afecta, 'valor' => $valor]);
        }
        $solicitud = $this->requestRow();
        $firma = null;
        $componente = \Livewire\Livewire::test(CustomerMovimientoAprobacionComponent::class)
            ->call('prepararAprobacion', $solicitud->id)
            ->assertDispatchedBrowserEvent('confirmar-deposito', function ($evento, $datos) use (&$firma) {
                $firma = $datos['firma'];
                return true;
            });
        TransaccionesCuentas::where('id', 41)->update(['valor_multa' => 3]);
        $componente->call('aceptar', $solicitud->id, [41 => true], $firma)->assertHasErrors('solicitud');
        $this->assertEquals(0, CustomerMovimiento::count());
        $this->confirmarReglas($solicitud, [41 => true])->assertHasNoErrors();
        $this->assertEquals([40, 60, 1, 1, 3], CustomerMovimiento::orderBy('id')->pluck('valor_movimiento')->all());
        $this->assertCount(2, json_decode($solicitud->fresh()->reglas_aprobacion, true)['depositos']);
    }

    public function testAdicionalAhorroConservaPlantillaYExcluyeDebitosDeReglas()
    {
        $this->prepararReglas();
        DB::table('tipo_ahorros')->update(['config_plan_deposito_id' => 39, 'config_plan_retiro_id' => 40]);
        $this->confirmarReglas($this->requestRow(['forma_pago_id' => 8, 'banco_id' => 3]), [41 => true])->assertHasNoErrors();
        $deposito = CustomerMovimiento::orderBy('id')->firstOrFail();
        $this->assertEquals(4, CustomerMovimiento::count());
        $this->assertEquals(4, CartolaDetail::count());
        $this->assertEquals(4, CustomerHistorial::count());
        $this->assertEquals(1, AsientosHeader::where('adicional_ahorro', 1)->count());
        $adicional = AsientosHeader::where('adicional_ahorro', 1)->firstOrFail();
        $this->assertEquals(39, $adicional->config_plan_header_id);
        $this->assertEquals([100, 100], $adicional->detalles()->pluck('valor')->all());
        DB::table('tipo_ahorros')->update(['config_plan_deposito_id' => 41]);
        AsientosHeader::recalcularAsientos($deposito->id);
        $this->assertEquals([1, 39], AsientosHeader::where('customer_movimiento_id', $deposito->id)
            ->orderBy('id')->pluck('config_plan_header_id')->all());
        $this->assertEquals(2, $adicional->detalles()->count());
        $deposito->delete();
        $this->assertEquals(0, AsientosHeader::where('customer_movimiento_id', $deposito->id)->count());
        $this->assertEquals(0, $adicional->detalles()->count());
    }

    public function testSinTransferenciaNoSeGeneraAdicionalNiAlRecalcularConfiguracionesAnteriores()
    {
        $this->prepararReglas();
        DB::table('tipo_ahorros')->update(['config_plan_deposito_id' => 39, 'config_plan_retiro_id' => 40]);
        TypeTransaction::create(['id' => 5, 'company_id' => 10, 'name_corto' => 'EG', 'name' => 'Retiro', 'action' => 'R']);
        ConfigPlanHeader::where('id', 41)->update(['type_transaction_id' => 5]);
        foreach ([1 => 'S', 5 => 'R'] as $tipo => $accion) {
            foreach ([1, 2, null] as $forma) {
                $mov = CustomerMovimiento::create([
                    'company_id' => 10, 'customer_id' => 1, 'customer_tipo_ahorro_id' => 1,
                    'type_transaction_id' => $tipo, 'type_transaction_action' => $accion,
                    'forma_pago_id' => $forma, 'banco_id' => $forma === 2 ? 3 : null,
                    'valor_movimiento' => 25, 'status' => true, 'date_created' => date('Y-m-d'),
                    'hour_created' => '10:00:00', 'user_created_id' => 1,
                ]);
                $this->assertNull($mov->fresh()->config_plan_ahorro_id);
                CustomerMovimiento::whereKey($mov->id)->update(['config_plan_ahorro_id' => $tipo === 1 ? 39 : 40]);
                AsientosHeader::recalcularAsientos($mov->id);
                $asientos = AsientosHeader::where('customer_movimiento_id', $mov->id)->get();
                $this->assertCount(1, $asientos);
                $this->assertNull($asientos->first()->adicional_ahorro);
                $this->assertTrue(AsientosHeader::estaCuadrado($asientos->first()->id));
            }
        }
    }

    public function testAdicionalFijoRespetaElBancoConfiguradoEnTransferenciasConOtroBanco()
    {
        $this->prepararReglas();
        DB::table('tipo_ahorros')->update(['config_plan_deposito_id' => 39, 'config_plan_retiro_id' => 40]);
        TypeTransaction::create(['id' => 5, 'company_id' => 10, 'name_corto' => 'EG', 'name' => 'Retiro', 'action' => 'R']);
        ConfigPlanHeader::where('id', 41)->update(['type_transaction_id' => 5]);
        PlanCuentas::create(['id' => 3, 'company_id' => 10, 'codigo' => '1.1.03.05', 'banco_id' => 3]);
        foreach ([39 => 1, 40 => 0] as $config => $lado) {
            ConfigPlanDetalle::where('config_plan_header_id', $config)->where('debe_haber', $lado)
                ->update(['plan_cuentas_id' => 3]);
            $movimiento = CustomerMovimiento::create([
                'company_id' => 10, 'customer_id' => 1, 'customer_tipo_ahorro_id' => 1,
                'type_transaction_id' => $lado ? 1 : 5, 'type_transaction_action' => $lado ? 'S' : 'R',
                'forma_pago_id' => 8, 'banco_id' => 1, 'valor_movimiento' => 1000, 'status' => true,
                'date_created' => date('Y-m-d'), 'hour_created' => '10:00:00', 'user_created_id' => 1,
            ]);
            AsientosHeader::recalcularAsientos($movimiento->id);
            $asientos = AsientosHeader::where('customer_movimiento_id', $movimiento->id)->get();
            $this->assertCount(2, $asientos);
            $extra = $asientos->firstWhere('adicional_ahorro', 1);
            $this->assertFalse($extra->pendiente_contable);
            $this->assertEquals($lado ? [3, 2] : [1, 3], $extra->detalles()->pluck('plan_cuentas_id')->all());
            $this->assertEquals([1000, 1000], $extra->detalles()->pluck('valor')->all());
        }
    }

    public function testRetiroAdicionalSeleccionaBancoYSeAnulaConElMovimiento()
    {
        $this->prepararReglas();
        DB::table('tipo_ahorros')->update(['config_plan_retiro_id' => 40]);
        TypeTransaction::create(['id' => 5, 'company_id' => 10, 'name_corto' => 'EG', 'name' => 'Retiro', 'action' => 'R']);
        ConfigPlanHeader::where('id', 39)->update(['type_transaction_id' => 5]);
        PlanCuentas::where('id', 2)->update(['codigo' => '1.1.01.05.01']);
        foreach ([3, 4] as $banco) {
            PlanCuentas::create(['id' => $banco, 'company_id' => 10, 'codigo' => "1.1.03.$banco", 'banco_id' => $banco]);
            ConfigPlanDetalle::create(['company_id' => 10, 'config_plan_header_id' => 40,
                'plan_cuentas_id' => $banco, 'debe_haber' => 0, 'campo_foraneo' => 'valor_movimiento']);
        }
        $retiro = CustomerMovimiento::create(['company_id' => 10, 'customer_id' => 1, 'customer_tipo_ahorro_id' => 1,
            'type_transaction_id' => 5, 'type_transaction_action' => 'R', 'type_transaction_name' => 'Retiro',
            'valor_movimiento' => 25, 'date_created' => date('Y-m-d'), 'hour_created' => '10:00:00',
            'forma_pago_name' => 'TRANSFERENCIA', 'banco_id' => 4, 'status' => true, 'user_created_id' => 1]);
        $adicional = AsientosHeader::where('adicional_ahorro', 1)->firstOrFail();
        $this->assertEquals(40, $adicional->config_plan_header_id);
        $this->assertEquals([1, 4], $adicional->detalles()->pluck('plan_cuentas_id')->all());
        $this->assertEquals([25, 25], $adicional->detalles()->pluck('valor')->all());
        $this->assertEquals(2, AsientosHeader::count());
        $retiro->update(['status' => false]);
        $this->assertEquals(0, AsientosHeader::where('status', true)->count());
    }

    public function testApprovalCreatesConsistentRecordsAndCannotBeRepeated()
    {
        $row = $this->requestRow(['banco_id' => 999]);
        $component = new CustomerMovimientoAprobacionComponent;
        $this->approve($component, $row->id);
        $this->assertSame('APROBADO', $row->fresh()->estado);
        $this->assertEquals(100, CustomerMovimiento::sum('valor_movimiento'));
        $this->assertNull(CustomerMovimiento::first()->banco_id);
        $this->assertEquals(100, CustomerHistorial::sum('valor_movimiento'));
        $this->assertEquals(100, DescargoBovedasHeader::sum('valor'));
        $this->assertEquals(100, CartolaDetail::sum('valor_transaction'));
        $this->assertSame(1, WhaEnvios::count());
        try { $this->approve($component, $row->id); $this->fail('Duplicate approval accepted'); }
        catch (ValidationException $e) { $this->assertSame(1, CustomerMovimiento::count()); }
    }

    public function testSplitApprovalUsesEachInstallmentValueInHistory()
    {
        TipoAhorrosDetalle::create(['company_id' => 10, 'tipo_ahorros_id' => 1, 'afecta' => 'E', 'valor' => 40]);
        TipoAhorrosDetalle::create(['company_id' => 10, 'tipo_ahorros_id' => 1, 'afecta' => 'C', 'valor' => 60]);
        $row = $this->requestRow();
        $this->approve(new CustomerMovimientoAprobacionComponent, $row->id);
        $this->assertSame('APROBADO', $row->fresh()->estado);
        $this->assertSame(2, CustomerMovimiento::count());
        $this->assertEquals(100, CustomerHistorial::sum('valor_movimiento'));
        $this->assertEquals([40, 60], CustomerHistorial::orderBy('id')->pluck('valor_movimiento')->map(function ($v) { return (float) $v; })->all());
    }

    public function testFailureRollsBackAllApprovalRecords()
    {
        $row = $this->requestRow();
        Schema::drop('cartola_details');
        try { $this->approve(new CustomerMovimientoAprobacionComponent, $row->id); $this->fail('Expected database failure'); }
        catch (\Illuminate\Database\QueryException $e) {
            $this->assertSame('PENDIENTE', $row->fresh()->estado);
            $this->assertSame(0, CustomerMovimiento::count());
            $this->assertSame(0, CustomerHistorial::count());
            $this->assertSame(0, DescargoBovedasHeader::count());
        }
    }

    public function testRejectionRequiresReasonAndCannotOverwriteApproval()
    {
        $row = $this->requestRow();
        $component = new CustomerMovimientoAprobacionComponent;
        $component->seleccionar($row->id); $component->razon_rechazo = '   ';
        try { $component->storeRechazar(); $this->fail('Blank reason accepted'); }
        catch (ValidationException $e) { $this->assertSame('PENDIENTE', $row->fresh()->estado); }
        $component->razon_rechazo = ' Comprobante inválido '; $component->storeRechazar();
        $this->assertSame('RECHAZADO', $row->fresh()->estado);
        $this->assertSame('Comprobante inválido', $row->fresh()->razon_rechazado);
        $this->assertEquals(1, $row->fresh()->user_rechazado);
        $row->estado = 'APROBADO'; $row->save();
        $component->razon_rechazo = 'Otro motivo';
        $this->expectException(ValidationException::class); $component->storeRechazar();
    }

    public function testOtherCompanyRequestIsNotAccessible()
    {
        $row = $this->requestRow(['company_id' => 20]);
        $this->expectException(ModelNotFoundException::class);
        $this->approve(new CustomerMovimientoAprobacionComponent, $row->id);
    }

    public function testNewPassbookBelongsToCurrentCompany()
    {
        CartolaHeader::query()->delete();
        $row = $this->requestRow();
        $this->approve(new CustomerMovimientoAprobacionComponent, $row->id);
        $this->assertEquals(10, CartolaHeader::first()->company_id);
        $this->assertSame(1, CartolaDetail::count());
    }

    public function testFullPassbookCreatesNextPassbookForCurrentCompany()
    {
        DB::table('company')->where('id', 10)->update(['cartola_a' => 1, 'cartola_b' => 1]);
        CartolaDetail::create(['cartola_headers_id' => 1, 'cara' => 'A']);
        CartolaDetail::create(['cartola_headers_id' => 1, 'cara' => 'B']);
        $row = $this->requestRow();
        $this->approve(new CustomerMovimientoAprobacionComponent, $row->id);
        $this->assertSame('CERRADA', CartolaHeader::find(1)->status);
        $this->assertEquals(10, CartolaHeader::where('status', 'ACTIVA')->first()->company_id);
        $this->assertEquals('002', CartolaHeader::where('status', 'ACTIVA')->first()->code);
    }
    public function testMissingVaultLeavesRequestPending()
    {
        Bovedas::query()->delete();
        $row = $this->requestRow();
        $this->approve(new CustomerMovimientoAprobacionComponent, $row->id);
        $this->assertSame('PENDIENTE', $row->fresh()->estado);
        $this->assertSame(0, CustomerMovimiento::count());
    }

    public function testInvalidInitialDepositDoesNotWriteMovements()
    {
        TipoAhorrosDetalle::create(['company_id' => 10, 'tipo_ahorros_id' => 1, 'afecta' => 'C', 'valor' => 150]);
        $row = $this->requestRow();
        $this->approve(new CustomerMovimientoAprobacionComponent, $row->id);
        $this->assertSame('PENDIENTE', $row->fresh()->estado);
        $this->assertSame(0, CustomerMovimiento::count());
    }

    public function testBalancesExcludeOtherCompany()
    {
        CustomerHistorial::create(['company_id' => 20, 'customer_code' => 'CLI001', 'customer_tipo_ahorro_id' => 1, 'type_transaction_action' => 'S', 'valor_movimiento' => 900]);
        $component = new CustomerMovimientoAprobacionComponent;
        $this->assertEquals(0, $component->saldoEnCuenta(1, 1));
    }
    public function testScreenRendersActionsAndFilters()
    {
        $this->requestRow();
        \Livewire\Livewire::test(CustomerMovimientoAprobacionComponent::class)
            ->assertSee('Aprobación de movimientos')->assertSee('Aprobar')->assertSee('Detalles')
            ->set('search', 'NO-EXISTE')->assertSee('No hay solicitudes para estos filtros');
    }

    public function testDetallesCambianConLaSolicitudYConservanLosImportesAprobados()
    {
        $this->prepararReglas();
        $aprobada = $this->requestRow(['path' => 'comprobantes/prueba.jpg']);
        $this->confirmarReglas($aprobada, [39 => '3.75', 41 => false])->assertHasNoErrors();
        $rechazada = $this->requestRow(['estado' => 'RECHAZADO', 'razon_rechazado' => 'Referencia repetida',
            'path' => 'comprobantes/prueba.pdf']);
        $pendiente = $this->requestRow();
        \Livewire\Livewire::test(CustomerMovimientoAprobacionComponent::class)
            ->call('abrirModal', $aprobada->id)
            ->assertSee('Cliente y cuenta')->assertSee('CTA001')->assertSee('Reglas de la aprobación')
            ->assertSee('$ 3.75')->assertSee('Sin cobro')->assertSee('comprobantes/prueba.jpg')
            ->call('abrirModal', $rechazada->id)
            ->assertSee('Referencia repetida')->assertSee('comprobantes/prueba.pdf')
            ->assertDontSee('comprobantes/prueba.jpg')->assertDontSee('Reglas de la aprobación')
            ->call('abrirModal', $pendiente->id)
            ->assertSee('Sin revisar')->assertSee('Esta solicitud no tiene un comprobante adjunto.')
            ->assertDontSee('comprobantes/prueba.pdf')->assertSet('detalleSolicitud.motivo', null);
    }

    public function testDetailsHandleMissingBankAndClearPreviousRejectionReason()
    {
        $row = $this->requestRow(['banco_id' => 999]);
        $component = new CustomerMovimientoAprobacionComponent;
        $component->razon_rechazo = 'Motivo anterior';
        $component->abrirModal($row->id);
        $this->assertSame('', $component->banco);
        $this->assertSame('', $component->razon_rechazo);
        $this->assertEquals(100, $component->valor);
    }
    public function testSearchStateFiltersAndPagination()
    {
        $this->requestRow(); $this->requestRow(['estado' => 'RECHAZADO', 'comprobante' => 'RECHAZO02']);
        $this->requestRow(['company_id' => 20]);
        $component = new CustomerMovimientoAprobacionComponent;
        $this->assertSame(1, $component->render()->getData()['movimientos']->total());
        $component->estadoFiltro = ''; $component->search = 'CTA001';
        $this->assertSame(2, $component->render()->getData()['movimientos']->total());
        $component->search = 'RECHAZO02';
        $this->assertSame(1, $component->render()->getData()['movimientos']->total());
        $component->page = 3; $component->updated('search'); $this->assertSame(1, $component->page);
    }
}
