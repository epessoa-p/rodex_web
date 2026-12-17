<?php

namespace App\Support;

/**
 * Correlativos de documentos (VEN-00001, OT-00001, COM-00001…), en un solo lugar.
 *
 * Antes cada pantalla contaba los registros (+1). Eso repetía números cuando
 * se borraban registros (el conteo baja). Ahora es el mayor de:
 *   · el conteo (+1), y
 *   · el número más alto ya usado (+1),
 * sin contar los códigos de los datos de prueba (PREFIX-D00001), que tienen
 * su propia serie y se pueden borrar sin dejar huecos ni repetidos.
 */
class DocumentCode
{
    /**
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model  con SoftDeletes
     * @param  bool  $byBranch  correlativo independiente por sucursal
     */
    public static function next(string $model, string $prefix, int $companyId, ?int $branchId = null, bool $byBranch = false): string
    {
        $base = fn () => $model::withTrashed()
            ->where('company_id', $companyId)
            ->when($byBranch, fn ($q) => $q->where('branch_id', $branchId));

        $count = $base()->where('code', 'not like', $prefix . '-D%')->count() + 1;
        $max = (int) $base()
            ->whereRaw('code REGEXP ?', ['^' . preg_quote($prefix, '/') . '-[0-9]+$'])
            ->selectRaw('MAX(CAST(SUBSTRING(code, ' . (strlen($prefix) + 2) . ') AS UNSIGNED)) AS m')
            ->value('m');

        return $prefix . '-' . str_pad((string) max($count, $max + 1), 5, '0', STR_PAD_LEFT);
    }
}
