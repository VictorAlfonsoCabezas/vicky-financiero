<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CarteraGestionCobranza extends Model
{
    public const CANALES = [
        'llamada' => 'Llamada',
        'whatsapp' => 'WhatsApp',
        'correo' => 'Correo electrónico',
        'visita' => 'Visita',
        'otro' => 'Otro',
    ];

    public const RESULTADOS = [
        'sin_contacto' => 'Sin contacto',
        'contactado' => 'Contactado',
        'promesa_pago' => 'Promesa de pago',
        'seguimiento' => 'Seguimiento acordado',
        'otro' => 'Otro',
    ];

    protected $table = 'cartera_gestiones_cobranza';

    protected $fillable = [
        'company_id', 'credit_folder_detail_id', 'user_id', 'usuario', 'fecha_gestion',
        'canal', 'resultado', 'nota', 'fecha_compromiso', 'fecha_seguimiento',
    ];

    protected $casts = [
        'fecha_gestion' => 'date',
        'fecha_compromiso' => 'date',
        'fecha_seguimiento' => 'date',
    ];

    public function scopeMasRecientes($query)
    {
        return $query->orderByDesc('fecha_gestion')->orderByDesc('id');
    }
}
