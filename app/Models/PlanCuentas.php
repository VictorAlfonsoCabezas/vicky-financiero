<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanCuentas extends Model
{
    public function scopeDeMovimiento($query, $companyId)
    {
        return $query->where('company_id', $companyId)->where('status', true)
            ->whereNotExists(function ($hijas) {
                $hijas->selectRaw('1')->from('plan_cuentas as hija')
                    ->whereColumn('hija.company_id', 'plan_cuentas.company_id')
                    ->whereRaw('SUBSTR(hija.codigo, 1, LENGTH(plan_cuentas.codigo)) = plan_cuentas.codigo')
                    ->whereRaw("SUBSTR(hija.codigo, LENGTH(plan_cuentas.codigo) + 1, 1) = '.'");
            });
    }

    public function scopeBancarias($query)
    {
        return $query->where('codigo', 'like', '1.1.03.%');
    }

    protected $table = "plan_cuentas";
    protected $fillable = [
        'id',
        'company_id',
        'nombre',
        'codigo',
        'nivel1',
        'nivel2',
        'nivel3',
        'nivel4',
        'nivel5',
        'nivel6',
        'nivel7',
        'saldo',
        'prestamo',
        'banco_id',
        'tiempo_inicio',
        'tiempo_fin',
        'gasto',
        'utilidad',
        'creado_usuario',
        'estado_resultados',
        'status',
        'accion_cuenta',
    ];
    public function creditos()
    {
        return $this->hasMany('\App\Models\CreditFolderHeader', 'cuenta_contable_id');
    }
}
