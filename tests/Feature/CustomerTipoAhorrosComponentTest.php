<?php

namespace Tests\Feature;

use App\Http\Livewire\CustomerTipoAhorros\CustomerTipoAhorrosComponent;
use App\Models\CustomerTipoAhorros;
use App\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerTipoAhorrosComponentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'cuentas_test', 'database.connections.cuentas_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);

        DB::statement('CREATE TABLE customer (id INTEGER PRIMARY KEY, company_id INTEGER, nombres TEXT, apellidos TEXT, numero_documento TEXT)');
        DB::statement('CREATE TABLE tipo_ahorros (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE customer_tipo_ahorros (id INTEGER PRIMARY KEY, company_id INTEGER, customer_id INTEGER, tipo_ahorros_id INTEGER, codigo TEXT, status INTEGER, created_at TEXT, updated_at TEXT)');
        DB::table('customer')->insert([
            ['id' => 1, 'company_id' => 10, 'nombres' => 'Ana', 'apellidos' => 'Pérez', 'numero_documento' => '100'],
            ['id' => 2, 'company_id' => 20, 'nombres' => 'Ana', 'apellidos' => 'Pérez', 'numero_documento' => '200'],
        ]);
        DB::table('tipo_ahorros')->insert(['id' => 1, 'name' => 'Ahorro']);
        DB::table('customer_tipo_ahorros')->insert([
            ['id' => 1, 'company_id' => 10, 'customer_id' => 1, 'tipo_ahorros_id' => 1, 'codigo' => 'CTA-PROPIA', 'status' => 1],
            ['id' => 2, 'company_id' => 20, 'customer_id' => 2, 'tipo_ahorros_id' => 1, 'codigo' => 'CTA-AJENA', 'status' => 1],
        ]);

        $this->actingAs(new User(['company_id' => 10, 'admin' => true]));
    }

    public function testAdminCanSearchDeactivateAndReactivateAnAccount()
    {
        $component = Livewire::test(CustomerTipoAhorrosComponent::class)
            ->set('search', 'Ana Pérez')
            ->assertSee('CTA-PROPIA')
            ->assertDontSee('CTA-AJENA')
            ->call('guardarEstado', 1, false)
            ->assertSee('Cuenta desactivada.');
        $this->assertFalse((bool) CustomerTipoAhorros::findOrFail(1)->status);

        $component->set('estado', '0')
            ->assertSee('CTA-PROPIA')
            ->call('guardarEstado', 1, true)
            ->assertSee('Cuenta activada.')
            ->assertDontSee('CTA-PROPIA');
        $this->assertTrue((bool) CustomerTipoAhorros::findOrFail(1)->status);
    }

    public function testAdminCannotChangeAnAccountFromAnotherCompany()
    {
        try {
            Livewire::test(CustomerTipoAhorrosComponent::class)->call('guardarEstado', 2, false);
            $this->fail('La cuenta de otra empresa no se debe poder editar.');
        } catch (ModelNotFoundException $exception) {
            $this->assertTrue((bool) CustomerTipoAhorros::findOrFail(2)->status);
        }
    }

    public function testNonAdminCannotAccessTheAccountManager()
    {
        $this->actingAs(new User(['company_id' => 10, 'admin' => false]));

        Livewire::test(CustomerTipoAhorrosComponent::class)->assertStatus(403);
    }
}
