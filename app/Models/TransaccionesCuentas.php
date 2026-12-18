<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TransaccionesCuentas extends Model
{
    protected $table = 'transacciones_cuentas';
    protected $fillable = [
        'id',
        'concepto',
        'dia_mes',
        'porcentaje_recaudacion',
        'valor_recaudacion',
        'dias_multa',
        'porcentaje_multa',
        'valor_multa',
        'tipo_ahorro_id',
        'banco_id',
        'config_plan_header_id',
    ];

    public function configuracionAsiento()
    {
        return $this->belongsTo(ConfigPlanHeader::class, 'config_plan_header_id');
    }

    public function banco()
    {
        return $this->belongsTo(Bancos::class, 'banco_id');
    }
}
