<?php

namespace App\Support;

use App\Models\CentroCusto;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lista do filtro "Centro de custo" das telas de SS/OS (14/12/2026): os códigos usados nos registros da consulta (o que a
 * pessoa vê), com a descrição do cadastro (cópia da CTT) quando existe, ordenados pelo código.
 */
final class CentrosCustoLista
{
    /** @return array<string, string> código => "código — descrição" */
    public static function daConsulta(Builder $consulta, string $coluna): array
    {
        $codigos = $consulta->reorder()->whereNotNull($coluna)->distinct()->pluck($coluna)
            ->map(fn ($c) => trim((string) $c))->filter()->unique()->sort()->values();
        if ($codigos->isEmpty()) {
            return [];
        }
        $descricoes = CentroCusto::withoutGlobalScopes()->whereIn('ctt_custo', $codigos->all())->get()
            ->mapWithKeys(fn ($c) => [trim((string) $c->ctt_custo) => $c->descricao()]);

        return $codigos->mapWithKeys(fn ($c) => [$c => $c.(isset($descricoes[$c]) ? ' — '.$descricoes[$c] : '')])->all();
    }
}
