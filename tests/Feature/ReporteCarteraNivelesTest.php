<?php

namespace Tests\Feature;

use App\Exports\ReporteCarteraNiveles\ReporteCarteranivelesExport;
use App\Http\Livewire\ReporteCarteraNiveles\ReporteCarteraNivelesComponent;
use App\Models\CarteraGestionCobranza;
use App\Models\Company;
use App\Support\ReporteCarteraNiveles;
use App\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class ReporteCarteraNivelesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'cartera_test',
            'database.connections.cartera_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);

        $tablas = [
            'company' => ['comercial_name', 'dias_gracia', 'porcentaje_mora', 'interes_fijo_parametrizado'],
            'credit_folder_details' => ['company_id', 'status', 'code_folder_header', 'numero_cuota', 'date_vencimiento', 'valor_cuota'],
            'credit_folder_headers' => ['company_id', 'code', 'customer_id', 'customer_name', 'customer_phone',
                'customer_garante_id', 'customer_garante_name', 'tipo_prestamo'],
            'customer' => ['company_id', 'nombres', 'apellidos', 'telefono', 'telefono_2', 'telefono_3', 'telefono_fijo'],
            'customer_parentezco' => ['company_id', 'customer_id', 'nombres_apellidos', 'celular'],
            'interes_fijo_parametrizado' => ['status', 'valor_inicio', 'valor_fin', 'porcentaje', 'primer_valor', 'segundo_valor'],
            'prestamos' => ['periodo_id'],
            'recurencia_prestamo' => ['code'],
        ];

        foreach ($tablas as $nombre => $columnas) {
            Schema::create($nombre, function (Blueprint $tabla) use ($columnas) {
                $tabla->increments('id');
                foreach ($columnas as $columna) {
                    $tabla->string($columna)->nullable();
                }
            });
        }

        require_once database_path('migrations/2026_12_10_000000_create_cartera_gestiones_cobranza_table.php');
        (new \CreateCarteraGestionesCobranzaTable())->up();

        DB::table('company')->insert(['id' => 1, 'comercial_name' => 'Cooperativa', 'dias_gracia' => 2, 'porcentaje_mora' => 3]);

        $usuario = new User();
        $usuario->id = 1;
        $usuario->company_id = 1;
        $usuario->firstname = 'Ana';
        $usuario->lastname = 'Vera';
        $this->actingAs($usuario);
    }

    public function testLaBitacoraMuestraLosTelefonosDelClienteYSusReferenciasDeLaEmpresa(): void
    {
        $cuotaId = $this->cuota(today()->toDateString(), 'CREDITO');
        DB::table('credit_folder_headers')->insert([
            'company_id' => 1, 'code' => 'CREDITO', 'customer_id' => 1,
        ]);
        DB::table('customer')->insert([
            'id' => 1, 'company_id' => 1, 'nombres' => 'María', 'apellidos' => 'Pérez',
            'telefono' => '0990000001', 'telefono_2' => '0990000002', 'telefono_3' => '0990000003',
            'telefono_fijo' => '022000004',
        ]);
        DB::table('customer_parentezco')->insert([
            ['company_id' => 1, 'customer_id' => 1, 'nombres_apellidos' => 'Juan Pérez', 'celular' => '0990000005'],
            ['company_id' => 2, 'customer_id' => 1, 'nombres_apellidos' => 'Otra empresa', 'celular' => '0990000006'],
            ['company_id' => 1, 'customer_id' => 2, 'nombres_apellidos' => 'Otro cliente', 'celular' => '0990000007'],
        ]);

        Livewire::test(ReporteCarteraNivelesComponent::class)
            ->call('abrirBitacora', $cuotaId)
            ->assertSee('María Pérez')
            ->assertSee('0990000001')
            ->assertSee('0990000002')
            ->assertSee('0990000003')
            ->assertSee('022000004')
            ->assertSee('Juan Pérez')
            ->assertSee('0990000005')
            ->assertDontSee('0990000006')
            ->assertDontSee('0990000007')
            ->assertDontSee('Garante')
            ->call('cerrarBitacora')
            ->assertDontSee('0990000005');
    }

    public function testLaBitacoraMuestraLosDatosDelGaranteVinculadoAlCredito(): void
    {
        $cuotaId = $this->cuota(today()->toDateString(), 'CON-GARANTE');
        $otraCuotaId = $this->cuota(today()->toDateString(), 'GARANTE-EXTERNO');
        DB::table('credit_folder_headers')->insert([
            ['company_id' => 1, 'code' => 'CON-GARANTE', 'customer_garante_id' => 2, 'customer_garante_name' => 'Nombre anterior'],
            ['company_id' => 1, 'code' => 'GARANTE-EXTERNO', 'customer_garante_id' => 3, 'customer_garante_name' => 'Garante registrado en el crédito'],
        ]);
        DB::table('customer')->insert([
            ['id' => 2, 'company_id' => 1, 'nombres' => 'Lucía', 'apellidos' => 'Ruiz', 'telefono' => '0990000010', 'telefono_fijo' => '022000011'],
            ['id' => 3, 'company_id' => 2, 'nombres' => 'Garante', 'apellidos' => 'Externo', 'telefono' => '0990000012', 'telefono_fijo' => null],
        ]);

        Livewire::test(ReporteCarteraNivelesComponent::class)
            ->call('abrirBitacora', $cuotaId)
            ->assertSee('Lucía Ruiz')
            ->assertSee('0990000010')
            ->assertSee('022000011')
            ->assertDontSee('Nombre anterior')
            ->call('abrirBitacora', $otraCuotaId)
            ->assertSee('Garante registrado en el crédito')
            ->assertSee('Garante sin teléfonos registrados.')
            ->assertDontSee('0990000010')
            ->assertDontSee('0990000012');
    }

    public function testRegistraGestionesPorCuotaYOrdenaElHistorialPorFecha(): void
    {
        $cuotaId = $this->cuota(today()->toDateString(), 'CREDITO');
        $compromiso = today()->addDays(2)->toDateString();
        $seguimiento = today()->addDays(3)->toDateString();

        Livewire::test(ReporteCarteraNivelesComponent::class)
            ->assertSee('Sin gestiones')
            ->call('abrirBitacora', $cuotaId)
            ->assertDispatchedBrowserEvent('cartera-bitacora-abrir')
            ->set('gestionCanal', 'llamada')
            ->set('gestionResultado', 'promesa_pago')
            ->set('gestionNota', 'Confirma que realizará el pago.')
            ->call('guardarGestion')
            ->assertHasErrors(['gestionCompromiso' => 'required_if'])
            ->set('gestionCompromiso', $compromiso)
            ->set('gestionSeguimiento', $seguimiento)
            ->call('guardarGestion')
            ->assertHasNoErrors()
            ->assertSee('Gestión registrada.')
            ->assertSee('Llamada · Promesa de pago')
            ->assertSee('Ana Vera')
            ->set('gestionFecha', today()->subDay()->toDateString())
            ->set('gestionCanal', 'whatsapp')
            ->set('gestionResultado', 'sin_contacto')
            ->set('gestionNota', 'Mensaje sin respuesta.')
            ->call('guardarGestion')
            ->assertHasNoErrors()
            ->assertSeeInOrder(['Confirma que realizará el pago.', 'Mensaje sin respuesta.'])
            ->call('cerrarBitacora')
            ->assertDontSee('Confirma que realizará el pago.')
            ->assertSee('Llamada · Promesa de pago');

        $this->assertSame(2, CarteraGestionCobranza::count());
        $this->assertDatabaseHas('cartera_gestiones_cobranza', [
            'company_id' => 1, 'credit_folder_detail_id' => $cuotaId, 'user_id' => 1,
            'usuario' => 'Ana Vera', 'resultado' => 'promesa_pago',
        ]);
        $promesa = CarteraGestionCobranza::where('resultado', 'promesa_pago')->firstOrFail();
        $this->assertSame($compromiso, $promesa->fecha_compromiso->toDateString());
        $this->assertSame($seguimiento, $promesa->fecha_seguimiento->toDateString());
        $this->assertDatabaseHas('credit_folder_details', ['id' => $cuotaId, 'status' => 'PENDIENTE', 'valor_cuota' => 100]);
    }

    public function testLaBitacoraNoAbreCuotasDeOtraEmpresa(): void
    {
        $cuotaExterna = $this->cuota(today()->toDateString(), 'EXTERNA', 2);
        $this->expectException(ModelNotFoundException::class);

        Livewire::test(ReporteCarteraNivelesComponent::class)
            ->call('abrirBitacora', $cuotaExterna);
    }

    public function testNoSePuedeGuardarEnUnaCuotaDeOtraEmpresaManipulandoElId(): void
    {
        $cuotaExterna = $this->cuota(today()->toDateString(), 'EXTERNA', 2);
        $cuotaLocal = $this->cuota(today()->toDateString(), 'LOCAL');

        $componente = Livewire::test(ReporteCarteraNivelesComponent::class)
            ->call('abrirBitacora', $cuotaLocal)
            ->set('cuotaGestionId', $cuotaExterna)
            ->set('gestionCanal', 'llamada')
            ->set('gestionResultado', 'sin_contacto')
            ->set('gestionNota', 'Gestión externa');

        $this->expectException(ModelNotFoundException::class);
        try {
            $componente->call('guardarGestion');
        } finally {
            $this->assertSame(0, CarteraGestionCobranza::count());
        }
    }

    public function testConsultaYExcelCompartenCorteGraciaYEmpresa(): void
    {
        $corte = '2025-06-01';
        foreach ([0, 2, 3, 32, 33, 62, 63, 92, 93, 1003, 1004, -1] as $atraso) {
            $this->cuota(date('Y-m-d', strtotime($corte) - $atraso * 86400), "D$atraso");
        }
        $this->cuota($corte, 'OTRA-EMPRESA', 2);
        $this->cuota($corte, 'YA-PAGADA', 1, 'PAGADA');
        DB::table('credit_folder_headers')->insert(['company_id' => 2, 'code' => 'D32', 'customer_name' => 'Socio externo']);

        $inicio = date('Y-m-d', strtotime("$corte -1003 days"));
        $empresa = Company::findOrFail(1);
        $cuotas = (new ReporteCarteranivelesExport($empresa, $inicio, $corte))->view()->getData()['cuotas'];
        $this->assertSame(
            [1001, 91, 90, 61, 60, 31, 30, 1, 0, 0],
            $cuotas->pluck('diasInteres')->all()
        );
        $this->assertSame([4, 4, 3, 3, 2, 2, 1, 1, 0, 0], $cuotas->pluck('nivelMora')->all());
        $this->assertSame(2, $cuotas->firstWhere('code_folder_header', 'D32')->diasGraciaAplicados);
        $this->assertSame(0, $cuotas->firstWhere('code_folder_header', 'D0')->diasGraciaAplicados);
        $this->assertSame(103.0, $cuotas->firstWhere('code_folder_header', 'D32')->totalCartera);
        $this->assertNull($cuotas->firstWhere('code_folder_header', 'D32')->nombreCliente);

        Livewire::test(ReporteCarteraNivelesComponent::class)
            ->set('fecha_inicio', $inicio)
            ->set('fecha_fin', $corte)
            ->assertHasNoErrors()
            ->assertSet('desdeAplicado', $inicio)
            ->assertSet('hastaAplicado', $corte)
            ->assertSee('D32')
            ->assertSee('Días de gracia configurados: 2')
            ->assertSee('No aplica')
            ->assertDontSee('OTRA-EMPRESA')
            ->assertDontSee('Socio externo')
            ->call('export')
            ->assertFileDownloaded("cartera-$inicio-al-$corte.xlsx")
            ->set('fecha_fin', '2020-01-01')
            ->assertHasErrors(['fecha_fin' => 'after_or_equal'])
            ->assertSet('hastaAplicado', $corte)
            ->set('fecha_fin', today()->addDay()->toDateString())
            ->assertHasErrors(['fecha_fin' => 'before_or_equal'])
            ->set('fecha_fin', $corte)
            ->assertHasNoErrors()
            ->set('fecha_inicio', $corte)
            ->assertHasNoErrors()
            ->assertSet('desdeAplicado', $corte)
            ->assertDontSee('D32');
    }

    public function testMuestraGraciaParcialYEmpresasSinGracia(): void
    {
        $this->cuota('2025-05-31', 'CREDITO');
        $empresa = Company::findOrFail(1);
        $reporte = new ReporteCarteraNiveles();
        $cuotas = $reporte->consulta($empresa, '2025-05-31', '2025-06-01')->get();
        $reporte->calcular($cuotas, $empresa, '2025-06-01');

        $this->assertSame(1, $cuotas->first()->diasGraciaAplicados);
        $this->assertSame(0, $cuotas->first()->diasInteres);

        $empresa->dias_gracia = 0;
        $reporte->calcular($cuotas, $empresa, '2025-06-01');

        $this->assertSame(0, $cuotas->first()->diasGraciaAplicados);
        $this->assertSame(1, $cuotas->first()->diasInteres);
    }

    public function testReglaFijaUsaElTramoDespuesDeLaGraciaYLaFrecuenciaDelPrestamo(): void
    {
        DB::table('company')->where('id', 1)->update(['interes_fijo_parametrizado' => 1]);
        DB::table('recurencia_prestamo')->insert(['id' => 1, 'code' => 'S']);
        DB::table('prestamos')->insert(['id' => 1, 'periodo_id' => 1]);
        DB::table('credit_folder_headers')->insert(['company_id' => 1, 'code' => 'SEMANAL', 'tipo_prestamo' => 1]);
        DB::table('interes_fijo_parametrizado')->insert([
            'status' => 1, 'valor_inicio' => 50, 'valor_fin' => 150, 'porcentaje' => 1,
            'primer_valor' => 8, 'segundo_valor' => 12,
        ]);

        $this->cuota('2025-04-30', 'SEMANAL');
        $empresa = Company::findOrFail(1);
        $reporte = new ReporteCarteraNiveles();
        $cuotas = $reporte->consulta($empresa, '2025-04-30', '2025-06-01')->get();
        $reporte->calcular($cuotas, $empresa, '2025-06-01');

        $this->assertSame(30, $cuotas->first()->diasInteres);
        $this->assertSame(2.0, $cuotas->first()->valorInteres);
    }

    private function cuota(string $vencimiento, string $codigo, int $empresa = 1, string $estado = 'PENDIENTE'): int
    {
        return DB::table('credit_folder_details')->insertGetId([
            'company_id' => $empresa, 'status' => $estado, 'code_folder_header' => $codigo,
            'numero_cuota' => 1, 'date_vencimiento' => $vencimiento, 'valor_cuota' => 100,
        ]);
    }
}
