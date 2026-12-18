<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FormasPago extends Model
{
    public static function esTransferenciaDelMovimiento($movimiento): bool
    {
        $nombre = trim((string) ($movimiento->forma_pago_name ?? ''));
        if ($nombre === '' && !empty($movimiento->forma_pago_id)) {
            $nombre = trim((string) self::whereKey($movimiento->forma_pago_id)->value('nombre'));
        }

        return strtoupper($nombre) === 'TRANSFERENCIA';
    }

    protected $table = 'formas_pago';
    protected $fillable = [
        'company_id',
        'clasificacion_forma_pagos_id',
        'nombre',
        'descripcion',
        'code',
        'status',
        'credito_descargo_boveda',
    ];
}
