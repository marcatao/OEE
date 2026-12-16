<?php

namespace App\Services\Tecnologia;

use App\Models\Manutencao\Mantenedor;
use App\Services\ImportadorUsuariosEntra;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Agenda do Office 365 dos mantenedores da Tecnologia no Painel de TI (pedido do usuário em 16/12/2026: "conecte a
 * agenda de todos os mantenedores e liste os compromissos de cada um; compromisso com mais de um envolvido aparece uma
 * vez só").
 *
 * Lê pelo Microsoft Graph com o token do APLICATIVO (o mesmo registro do login; permissão de aplicativo
 * `Calendars.Read` com consentimento do administrador — dá para limitar às caixas dos mantenedores por uma Application
 * Access Policy do Exchange). Só LEITURA, só hoje e amanhã (`DIAS`), só de quem tem conta do Office 365
 * (`usuarios.entra_oid`). A mesma reunião (mesmo `iCalUId`) de vários mantenedores vira UM compromisso com todos eles.
 * Compromisso marcado como particular aparece só como "Compromisso particular" (sem assunto e sem local); cancelado não
 * aparece. Guardado em cache por `MINUTOS_CACHE` para a TV (que atualiza a cada 30 s) não consultar a Microsoft toda hora;
 * erro (sem permissão, sem rede) vira um aviso no painel, nunca quebra a tela.
 */
final class AgendaMantenedores
{
    public const DIAS = 2;

    public const MINUTOS_CACHE = 5;

    public function __construct(private ImportadorUsuariosEntra $entra) {}

    /**
     * @param  Collection<int, Mantenedor>  $mantenedores  (com `usuario` carregado)
     * @return array{eventos: list<array<string, mixed>>, sem_conta: list<string>, erro: ?string, atualizado_em: ?string}
     */
    public function compromissos(Collection $mantenedores, string $fuso): array
    {
        $comConta = $mantenedores->filter(fn (Mantenedor $m) => filled($m->usuario?->entra_oid))->values();
        $semConta = $mantenedores->reject(fn (Mantenedor $m) => filled($m->usuario?->entra_oid))->map(fn ($m) => $m->nomeExibicao())->values()->all();
        if ($comConta->isEmpty()) {
            return ['eventos' => [], 'sem_conta' => $semConta, 'erro' => null, 'atualizado_em' => null];
        }
        $hoje = CarbonImmutable::now($fuso)->startOfDay();
        $chave = 'painel-ti.agenda.'.md5($hoje->format('Y-m-d').'|'.$comConta->map(fn ($m) => $m->id.':'.$m->usuario->entra_oid)->implode(','));

        $lido = Cache::get($chave);
        if (! is_array($lido)) {
            $lido = $this->ler($comConta, $hoje, $fuso);
            // Com erro guarda só 1 minuto: depois de dar a permissão no Entra ID a agenda aparece logo.
            Cache::put($chave, $lido, now()->addMinutes($lido['erro'] ? 1 : self::MINUTOS_CACHE));
        }

        return $lido + ['sem_conta' => $semConta];
    }

    /** @return array{eventos: list<array<string, mixed>>, erro: ?string, atualizado_em: string} */
    private function ler(Collection $mantenedores, CarbonImmutable $hoje, string $fuso): array
    {
        $inicio = $hoje->utc();
        $fim = $hoje->addDays(self::DIAS)->utc();
        $porChave = [];
        $erro = null;
        try {
            $graph = $this->entra->clienteGraph()->timeout(15)->withHeaders(['Prefer' => 'outlook.timezone="UTC"']);
        } catch (Throwable $e) {
            return ['eventos' => [], 'erro' => 'Agenda não conectada: '.$e->getMessage(), 'atualizado_em' => now()->toIso8601String()];
        }

        foreach ($mantenedores as $m) {
            try {
                $resposta = $graph->get('https://graph.microsoft.com/v1.0/users/'.rawurlencode((string) $m->usuario->entra_oid).'/calendarView', [
                    'startDateTime' => $inicio->format('Y-m-d\TH:i:s\Z'),
                    'endDateTime' => $fim->format('Y-m-d\TH:i:s\Z'),
                    '$select' => 'subject,start,end,isAllDay,location,isOnlineMeeting,showAs,sensitivity,isCancelled,iCalUId,organizer',
                    '$orderby' => 'start/dateTime',
                    '$top' => 100,
                ]);
            } catch (Throwable $e) {
                $erro ??= 'Sem conexão com o Office 365 agora.';

                continue;
            }
            if ($resposta->status() === 401 || $resposta->status() === 403) {
                $codigo = (string) ($resposta->json('error.code') ?? $resposta->status());
                $erro = 'Agenda não conectada: o aplicativo do portal precisa da permissão Calendars.Read do tipo APLICATIVO (não delegada), com consentimento do administrador, no Entra ID. Código da Microsoft: '.$codigo.'.';
                Log::warning('Painel de TI: agenda recusada pelo Graph', ['status' => $resposta->status(), 'codigo' => $codigo, 'mensagem' => $resposta->json('error.message'), 'mantenedor' => $m->id]);

                break;
            }
            if (! $resposta->successful()) {
                $erro ??= 'Não foi possível ler a agenda de '.$m->nomeExibicao().'.';

                continue;
            }
            foreach ((array) $resposta->json('value', []) as $ev) {
                if (! empty($ev['isCancelled'])) {
                    continue;
                }
                $comeca = $this->data($ev['start']['dateTime'] ?? null);
                $termina = $this->data($ev['end']['dateTime'] ?? null);
                if (! $comeca || ! $termina) {
                    continue;
                }
                $diaTodo = (bool) ($ev['isAllDay'] ?? false);
                // Dia todo = data "flutuante" (sem fuso): vale a data como veio; os outros, a data local do início.
                $dia = $diaTodo ? substr((string) $ev['start']['dateTime'], 0, 10) : $comeca->setTimezone($fuso)->format('Y-m-d');
                if ($dia < $hoje->format('Y-m-d') || $dia >= $hoje->addDays(self::DIAS)->format('Y-m-d')) {
                    continue;
                }
                $particular = in_array($ev['sensitivity'] ?? 'normal', ['private', 'confidential'], true);
                // A mesma reunião tem o mesmo iCalUId na agenda de cada participante: junta numa linha só.
                $chave = (string) ($ev['iCalUId'] ?? '') ?: md5(($ev['subject'] ?? '').$comeca->toIso8601String().$termina->toIso8601String());
                $porChave[$chave] ??= [
                    'titulo' => $particular ? 'Compromisso particular' : (trim((string) ($ev['subject'] ?? '')) ?: '(sem assunto)'),
                    'inicio' => $comeca->toIso8601String(),
                    'fim' => $termina->toIso8601String(),
                    'dia' => $dia,
                    'dia_todo' => $diaTodo,
                    'local' => $particular ? null : (trim((string) ($ev['location']['displayName'] ?? '')) ?: null),
                    'online' => ! $particular && ! empty($ev['isOnlineMeeting']),
                    'particular' => $particular,
                    'livre' => ($ev['showAs'] ?? '') === 'free',
                    'mantenedores' => [],
                ];
                if (! in_array((int) $m->id, $porChave[$chave]['mantenedores'], true)) {
                    $porChave[$chave]['mantenedores'][] = (int) $m->id;
                }
            }
        }

        // Por dia; no dia, os de dia todo primeiro e depois pelo horário.
        $eventos = collect($porChave)->sortBy(fn ($e) => [$e['dia'], $e['dia_todo'] ? 0 : 1, $e['inicio']])->values()->all();

        return ['eventos' => $eventos, 'erro' => $erro, 'atualizado_em' => now()->toIso8601String()];
    }

    private function data(?string $valor): ?CarbonImmutable
    {
        if (! $valor) {
            return null;
        }
        try {
            return CarbonImmutable::parse($valor, 'UTC');
        } catch (Throwable) {
            return null;
        }
    }
}
