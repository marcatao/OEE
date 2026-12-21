<?php

namespace App\Http\Controllers;

use App\Services\Seguranca\ChavesApis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API do Monitoramento de APIs (sem login; chave de TELEMETRIA da própria API no Authorization: Bearer):
 * - POST /oee/api/monitor/v1/telemetria: a API envia os seus acessos (até `apis.monitor.telemetria_max_eventos`).
 * - POST /oee/api/monitor/v1/chaves/validar: a API confere uma chave de CONSUMO emitida para ela (revogar no portal vale lá).
 */
class MonitorApisApiController extends Controller
{
    public function telemetria(Request $request, ChavesApis $chaves): JsonResponse
    {
        $chave = $chaves->validar((string) $request->bearerToken(), tipo: 'telemetria');
        if (! $chave) {
            return response()->json(['erro' => 'chave_invalida', 'mensagem' => 'Chave de telemetria inválida, vencida ou revogada.'], 401);
        }
        $max = (int) config('apis.monitor.telemetria_max_eventos', 500);
        $dados = $request->validate([
            'eventos' => ['required', 'array', 'min:1', "max:{$max}"],
            'eventos.*.metodo' => ['required', 'string', 'max:7'],
            'eventos.*.caminho' => ['required', 'string', 'max:2000'],
            'eventos.*.status' => ['required', 'integer', 'between:100,599'],
            'eventos.*.latencia_ms' => ['nullable', 'integer', 'min:0', 'max:3600000'],
            'eventos.*.consumidor' => ['nullable', 'string', 'max:100'],
            'eventos.*.ip' => ['nullable', 'ip'],
            'eventos.*.ocorrido_em' => ['nullable', 'date'],
        ]);

        return response()->json(['aceitos' => $chaves->receberTelemetria($chave, $dados['eventos'])], 202);
    }

    public function validar(Request $request, ChavesApis $chaves): JsonResponse
    {
        $origem = $chaves->validar((string) $request->bearerToken(), tipo: 'telemetria');
        if (! $origem) {
            return response()->json(['erro' => 'chave_invalida', 'mensagem' => 'Chave da API inválida.'], 401);
        }
        $dados = $request->validate(['chave' => ['required', 'string', 'max:100'], 'escopo' => ['nullable', 'string', 'max:60']]);
        $chave = $chaves->validar($dados['chave'], (int) $origem->api_id, $dados['escopo'] ?? null, 'consumo');

        return response()->json($chave
            ? ['valida' => true, 'consumidor' => $chave->consumidor?->nome, 'escopos' => $chave->listaEscopos(), 'expira_em' => $chave->expira_em?->toIso8601String()]
            : ['valida' => false]);
    }
}
