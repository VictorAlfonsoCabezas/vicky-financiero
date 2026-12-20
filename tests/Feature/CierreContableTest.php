<?php

namespace Tests\Feature;

use App\Services\CierreContable;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CierreContableTest extends TestCase
{
    private $servicio;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'cierres_test',
            'database.connections.cierres_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        require_once base_path('database/migrations/2026_12_20_120000_create_periodos_contables.php');
        (new \CreatePeriodosContables)->crearArchivo();
        require_once base_path('database/migrations/2026_12_20_160000_versionar_cierres_contables.php');
        (new \VersionarCierresContables)->crearHistorial();
        DB::statement('CREATE TABLE company (id integer)');
        DB::statement('INSERT INTO company VALUES (1)');
        DB::statement('CREATE TABLE plan_cuentas (id, company_id, codigo, nombre, estado_resultados,
            nivel1, nivel2, nivel3, nivel4, nivel5, nivel6, nivel7)');
        DB::statement("INSERT INTO plan_cuentas (id, company_id, codigo, nombre, estado_resultados, nivel1)
            VALUES (1,1,'1','Activo',0,1),(2,1,'5','Ingresos',1,5)");
        DB::statement('CREATE TABLE asientos_header (id,company_id,fecha_contable,status,manual,descripcion,detalle_borrador)');
        DB::statement("INSERT INTO asientos_header VALUES (1,1,'2024-01-31 23:59:59',1,1,'Prueba',NULL)");
        DB::statement('CREATE TABLE asientos_detalle (asientos_header_id,company_id,plan_cuentas_id,status,debe_haber,valor)');
        DB::statement('INSERT INTO asientos_detalle VALUES (1,1,1,1,1,19.99),(1,1,2,1,0,19.99),(1,1,1,0,1,2)');
        $this->actingAs((new User)->forceFill(['id'=>1,'company_id'=>1,'admin'=>1,'firstname'=>'Prueba']));
        $this->servicio = new class extends CierreContable {
            public function pdf($tipo, $inicio, $fin, $datos)
            {
                return '%PDF-'.$tipo;
            }
        };
    }

    public function test_conserva_ambos_originales_y_aisla_empresas()
    {
        $s = $this->servicio;
        $r = $s->revisar('2024-01-01', '2024-01-31');
        $s->cerrar('2024-01-01', '2024-01-31', $r['firma'], 'Enero');
        DB::table('plan_cuentas')->update(['nombre'=>'Nuevo']);
        $p = $s->periodos()->first();
        $this->assertEquals(19.99, $p->resultado);
        $this->assertEquals('Activo', json_decode($p->cuentas)->balance[0]->nombre);
        $this->assertEquals('%PDF-balance', base64_decode($p->pdf_balance));
        $this->assertEquals('%PDF-resultados', base64_decode($p->pdf_resultados));
        auth()->user()->company_id = 2;
        $this->assertFalse($s->periodos()->exists());
        auth()->user()->company_id = 1;
        $this->expectException(ValidationException::class);
        $s->revisar('2024-01-01', '2024-01-31');
    }

    public function test_exige_revision_nueva_si_cambia_el_saldo_anual()
    {
        $s = $this->servicio;
        $r = $s->revisar('2024-01-01', '2024-12-31');
        $this->assertSame('Anual', $r['resumen']['tipo']);
        DB::table('asientos_detalle')->update(['valor'=>20]);
        $this->expectException(ValidationException::class);
        $s->cerrar('2024-01-01', '2024-12-31', $r['firma'], '');
    }

    public function test_descuadre_requiere_aceptar_aviso_antes_de_confirmar()
    {
        DB::table('asientos_detalle')->where('debe_haber', 0)->update(['valor'=>18]);
        $r = $this->servicio->revisar('2024-01-01', '2024-01-31');
        $this->assertStringContainsString('1.99', $r['advertencia']);
        \Livewire\Livewire::test(\App\Http\Livewire\ReportesResultados\ReportesResultadosComponent::class)
            ->call('abrirCierre')->set('cierreDesde', '2024-01-01')->set('cierreHasta', '2024-01-31')
            ->call('revisarCierre')->assertDispatchedBrowserEvent('advertencia-cierre')
            ->assertSet('revision', null)->assertSet('firmaCierre', null)
            ->call('revisarCierre', $r['aviso'])->assertSee('Confirmar cierre')
            ->assertSee('1.99')->call('editarFechasCierre')->assertSet('avisoAceptado', null);
        $this->assertFalse($this->servicio->periodos()->exists());
        $this->expectException(ValidationException::class);
        $this->servicio->cerrar('2024-01-01', '2024-01-31', $r['firma'], '');
    }

    public function test_selecciona_periodos_en_ambos_reportes()
    {
        foreach ([
            \App\Http\Livewire\BalanceGeneral\BalanceGeneralComponent::class,
            \App\Http\Livewire\ReportesResultados\ReportesResultadosComponent::class,
        ] as $clase) {
            \Livewire\Livewire::test($clase)
                ->set('fechaInicio', '2024-01-15')->set('fechaFin', '2024-01-31')
                ->call('abrirCierre')->assertDispatchedBrowserEvent('abrir-cierre-contable')
                ->assertSet('cierreDesde', '2024-01-15')->assertSee('Revisar período')
                ->set('cierreHasta', '2024-02-10')->call('revisarCierre')
                ->assertSet('revision.tipo', 'Por rango')
                ->assertSee('Confirmar cierre')->assertSet('fechaInicio', '2024-01-15')
                ->call('editarFechasCierre')->assertSet('firmaCierre', null)
                ->call('periodoAnterior', 'mensual')
                ->assertSet('cierreHasta', today()->startOfMonth()->subDay()->toDateString())
                ->call('periodoAnterior', 'anual')->assertSet('cierreDesde', (today()->year - 1).'-01-01')
                ->assertSet('fechaInicio', '2024-01-15')->assertSet('fechaFin', '2024-01-31');
        }
    }

    public function test_reabre_y_versiona_sin_perder_el_original()
    {
        $s = $this->servicio;
        $cerrar = function ($desde, $hasta) use ($s) {
            $r = $s->revisar($desde, $hasta);
            return $s->cerrar($desde, $hasta, $r['firma'], '');
        };
        $id = $cerrar('2024-01-01', '2024-01-31');
        $otro = $cerrar('2024-01-20', '2024-02-15');
        $this->assertEquals([$otro], $s->reabrir($id, 'Corregir valor')->all());
        $this->assertNull($s->archivo('2024-01-01', '2024-01-31'));
        $this->assertSame('Corregir valor', $s->historial()->where('id', $id)->value('motivo'));
        $s->reabrir($otro, 'Ajuste');
        DB::table('asientos_detalle')->update(['valor' => 50]);
        $cerrar('2024-01-01', '2024-01-31');
        $original = $s->archivo('2024-01-01', '2024-01-31', $id);
        $this->assertEquals(19.99, $original->resultado);
        $this->assertNotNull($original->reversado_en);
        $vigente = $s->archivo('2024-01-01', '2024-01-31');
        $this->assertEquals(2, $vigente->version);
        $this->assertEquals(50, $vigente->resultado);
        $this->expectException(ValidationException::class);
        $s->reabrir($id, 'Intento duplicado');
    }

    public function test_reapertura_exige_permiso_propio_empresa_y_motivo()
    {
        $s = $this->servicio;
        $r = $s->revisar('2024-01-01','2024-01-31');
        $id = $s->cerrar('2024-01-01','2024-01-31',$r['firma'],'');
        $url = '/cierres-contables/'.$id.'/reabrir';
        auth()->user()->admin = 0;
        auth()->user()->permiso_cierre_contable = 1;
        $this->post($url, ['motivo'=>'Corrección'])->assertStatus(403);
        auth()->user()->permiso_reabrir_periodo = 1;
        $this->post($url, ['motivo'=>'   '])->assertSessionHasErrors('motivo');
        auth()->user()->company_id = 2;
        $this->post($url, ['motivo'=>'Corrección'])->assertStatus(404);
        auth()->user()->company_id = 1;
        $this->assertTrue($s->periodos()->exists());
        $this->post($url, ['motivo'=>'Corrección'])->assertSessionHas('reapertura');
        $this->assertFalse($s->periodos()->exists());
    }

    public function test_exige_permiso()
    {
        auth()->user()->admin = 0;
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->servicio->revisar('2024-01-01', '2024-01-31');
    }

    public function test_cierra_fechas_exactas_incluso_un_solo_dia()
    {
        $s = $this->servicio;
        $this->assertSame('Mensual', $s->revisar('2024-01-01', '2024-01-31')['resumen']['tipo']);
        $r = $s->revisar('2024-01-31', '2024-01-31');
        $s->cerrar('2024-01-31', '2024-01-31', $r['firma'], '');
        $this->assertSame('Por rango', $s->archivo('2024-01-31', '2024-01-31')->tipo);
        $this->assertNull($s->archivo('2024-01-01', '2024-01-31'));
    }

    public function test_rechaza_fechas_invertidas()
    {
        $this->expectException(ValidationException::class);
        $this->servicio->revisar('2024-02-01', '2024-01-31');
    }

    public function test_exige_autenticacion_para_historial_y_descarga()
    {
        auth()->logout();
        $this->get('/cierres-contables')->assertRedirect('/login');
        $this->get('/cierres-contables/1/balance')->assertRedirect('/login');
    }

    public function test_registra_aceptacion_de_pendientes_automaticos()
    {
        DB::table('asientos_header')->update(['manual'=>0,'descripcion'=>'[PENDIENTE CONTABLE] Pendiente']);
        $s = $this->servicio;
        $r = $s->revisar('2024-01-01', '2024-01-31');
        $s->cerrar('2024-01-01', '2024-01-31', $r['firma'], 'Prueba', $r['aviso']);
        $this->assertStringContainsString('Advertencia aceptada', $s->periodos()->value('observaciones'));
    }
}
