<?php

namespace App\Services;

use App\Models\AsientosHeader;
use App\Models\Company;
use App\Models\CreditFolderDetail;
use App\Models\CreditFolderHeader;
use App\Models\CustomerMovimiento;
use App\Models\TypeTransaction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RegularizarDebitoAutomatico
{
    // Sin confirmación solo consulta. Al confirmar se valida de nuevo bajo bloqueo.
    public static function revisar(int $id, ?string $confirmacion = null): array
    {
        return DB::transaction(function () use ($id, $confirmacion) {
            $empresa = Auth::user()->company_id;
            $asiento = AsientosHeader::where('company_id', $empresa)->where('status', true)
                ->lockForUpdate()->findOrFail($id);
            if ($asiento->manual || $asiento->adicional_ahorro || !$asiento->pendiente_contable
                || strpos($asiento->descripcion, 'credit_folder_details_id') === false || $asiento->detalles()->exists()) {
                throw new \DomainException('Solo se pueden regularizar asientos automáticos pendientes sin detalle por falta de cuota.');
            }
            $tipos = TypeTransaction::where('company_id', $empresa)->whereIn('name_corto', ['DEA','PCA'])
                ->get();
            if ($tipos->count() !== 2 || $tipos->pluck('name_corto')->unique()->count() !== 2) {
                throw new \DomainException('Revisa la configuración de los tipos DEA y PCA.');
            }
            $movimientos = CustomerMovimiento::where('company_id', $empresa)->where('status', true);
            $pca = (clone $movimientos)->where('type_transaction_id', $tipos->firstWhere('name_corto','PCA')->id)
                ->lockForUpdate()->find($asiento->customer_movimiento_id);
            if (!$pca || $pca->credit_folder_details_id || $pca->credit_folder_header_id || !$pca->hour_created
                || !Company::findOrFail($empresa)->puedeContabilizar($pca->date_created)) {
                throw new \DomainException('El PCA ya tiene referencias, no está activo o la fecha no admite contabilización.');
            }

            // No inferir el vínculo por correlativos ni por coincidencia de importe solamente.
            $pares = (clone $movimientos)->whereIn('type_transaction_id', $tipos->pluck('id'))
                ->where('customer_id', $pca->customer_id)->where('date_created', $pca->date_created)
                ->where('hour_created', $pca->hour_created)->where('user_created_id', $pca->user_created_id)
                ->lockForUpdate()->get();
            $dea = $pares->firstWhere('type_transaction_id', $tipos->firstWhere('name_corto','DEA')->id);
            if ($pares->count() !== 2 || !$dea || !$dea->credit_folder_details_id || !$dea->credit_folder_header_id
                || round($dea->valor_movimiento * 100) != round($pca->valor_movimiento * 100)) {
                throw new \DomainException("PCA #$pca->id sin cuota. No hay un débito único del mismo socio, usuario, hora e importe.");
            }
            $otros = (clone $movimientos)->where('credit_folder_details_id', $dea->credit_folder_details_id)
                ->where('id', '!=', $dea->id)->lockForUpdate()->pluck('id');
            if ($otros->isNotEmpty()) {
                throw new \DomainException("PCA #$pca->id sin cuota. La cuota ID $dea->credit_folder_details_id ya tiene otros movimientos activos: "
                    . $otros->implode(', ') . '. Verifica un posible pago duplicado antes de conciliar.');
            }
            $credito = CreditFolderHeader::where('company_id', $empresa)->where('customer_id', $pca->customer_id)
                ->lockForUpdate()->find($dea->credit_folder_header_id);
            $cuota = CreditFolderDetail::where('company_id', $empresa)->lockForUpdate()->find($dea->credit_folder_details_id);
            if (!$credito || !$cuota || $cuota->code_folder_header !== $credito->code || $credito->tipo_pago !== 'MENSUAL'
                || $credito->cuotas_pagar <= 0 || $cuota->status !== 'PAGADA' || $cuota->tipo_pago !== 'DEBITO AUTOMATICO'
                || $cuota->date_pay !== $pca->date_created || $cuota->hour_pay !== $pca->hour_created
                || $cuota->user_pay_id != $pca->user_created_id || round($cuota->valor_pagado * 100) != round($pca->valor_movimiento * 100)) {
                throw new \DomainException("El pago de la cuota del DEA #$dea->id no coincide con el PCA #$pca->id. Requiere conciliación manual.");
            }

            $previos = AsientosHeader::where('company_id', $empresa)->where('status', true)
                ->whereIn('customer_movimiento_id', [$dea->id, $pca->id])->where('id', '!=', $id)
                ->lockForUpdate()->get();
            $anterior = $previos->first();
            if ($previos->count() > 1 || ($anterior && ($anterior->customer_movimiento_id != $dea->id
                || $anterior->manual || $anterior->adicional_ahorro || AsientosHeader::estaCuadrado($anterior->id)))) {
                throw new \DomainException('Existe otro asiento manual, cuadrado o ambiguo. No se puede sustituir.');
            }
            $planes = AsientoDebitoAutomatico::preparar($dea, $pca, $cuota, $credito);
            [$config, $lineas, $haber, $gastoPendiente] = $planes['PCA'];
            [$plantillaDea, $lineasDea, , $avisoDea] = $planes['DEA'];
            $debe = (int) round($dea->valor_movimiento * 100);
            $texto = "El PCA #$pca->id no tiene cuota ni crédito. Se vinculará al DEA #$dea->id, crédito #$credito->id, cuota $cuota->numero_cuota (ID $cuota->id). ";
            if ($anterior) {
                $texto .= "Se desactivará el asiento descuadrado #$anterior->id y sus líneas. ";
            }
            $texto .= "Se creará un asiento DEA con " . count($lineasDea) . " líneas. ";
            if ($avisoDea) {
                $texto .= $avisoDea . ' ';
            }
            $texto .= sprintf('El asiento PCA #%d tendrá %d líneas. Debe $%.2f, Haber $%.2f, diferencia $%.2f. No se volverá a cobrar.',
                $id, count($lineas), $debe / 100, $haber / 100, abs($debe - $haber) / 100);
            if ($gastoPendiente) {
                $texto .= ' ' . $gastoPendiente;
            }
            $detallePrevio = $anterior ? $anterior->detalles()->lockForUpdate()->get()->toArray() : [];
            $firma = hash_hmac('sha256', serialize([$empresa, Auth::id(), $texto, $config->id, $lineas, $config->concepto_id,
                $plantillaDea->id, $plantillaDea->concepto_id, $lineasDea, $detallePrevio,
                $asiento->getAttributes(), optional($anterior)->updated_at, $dea->getAttributes(), $pca->getAttributes()]), config('app.key'));
            if ($confirmacion === null) {
                return ['id' => $id, 'texto' => $texto, 'firma' => $firma];
            }
            if (!hash_equals($firma, $confirmacion)) {
                throw new \DomainException('Los datos cambiaron. Vuelve a revisar el asiento.');
            }
            if ($anterior) {
                $anterior->detalles()->update(['status' => false]);
                $anterior->status = false;
                $anterior->saveOrFail();
            }
            $pca->credit_folder_details_id = $cuota->id;
            $pca->credit_folder_header_id = $credito->id;
            $pca->saveOrFail();
            $resultado = AsientosHeader::recalcularAsientos($pca->id);
            if ($resultado['code'] !== '200' || !empty($resultado['skipped']) || !$asiento->detalles()->exists()) {
                throw new \DomainException($resultado['msg']);
            }
            return $resultado;
        });
    }
}
