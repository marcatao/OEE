<?php

namespace App\Services\Entra;

use App\Models\Entra\AgendaSincronizacaoEntra;
use App\Models\Entra\ExecucaoSincronizacaoEntra;
use App\Models\Entra\HistoricoAgendaEntra;
use App\Models\Entra\MudancaSituacaoEntra;
use App\Models\Entra\SincronizacaoAtual;
use App\Models\Usuario;
use App\Services\ImportadorGruposEntra;
use App\Services\ImportadorUsuariosEntra;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Regra ÚNICA da sincronização automática com o Entra ID (Segurança › Sincronização Entra ID, pedido do usuário em
 * 18/12/2026): agenda (dias da semana e horários LOCAIS), o que sincronizar (contas, grupos), espelhar a situação
 * Entra → portal e refletir a desativação do portal no Entra, histórico da configuração e de cada execução.
 *
 * O agendador chama `executarSeDevido()` a cada minuto (`entra:sincronizar-agendada`): roda num horário da agenda que
 * passou há no máximo `TOLERANCIA_MIN` minutos e ainda não rodou, ou o "Sincronizar agora" pedido na tela (a
 * sincronização inteira nunca roda dentro de uma requisição web).
 */
class SincronizacaoEntra
{
    /** Um horário perdido (servidor parado) ainda roda até esta quantidade de minutos depois. */
    public const TOLERANCIA_MIN = 60;

    /** Execução "executando" sem terminar há mais que isto = caiu (vira erro). */
    private const HORAS_TRAVADA = 3;

    private const TRAVA = 'entra-sincronizacao:trava';

    public function __construct(private ImportadorUsuariosEntra $usuarios, private ImportadorGruposEntra $grupos) {}

    public function agenda(): AgendaSincronizacaoEntra
    {
        return AgendaSincronizacaoEntra::with('atualizadoPor', 'pedidoPor')->first() ?? new AgendaSincronizacaoEntra;
    }

    /** Grava a configuração e o histórico (só quando algo mudou). Devolve o texto do que mudou (null = nada). */
    public function salvar(array $dados, Usuario $por): ?string
    {
        $agenda = AgendaSincronizacaoEntra::first() ?? new AgendaSincronizacaoEntra;
        $antes = $agenda->exists ? $agenda->retrato() : null;

        $horarios = array_values(array_unique(array_filter(array_map('trim', $dados['horarios'] ?? []))));
        sort($horarios);
        $dias = array_values(array_unique(array_map('intval', $dados['dias'] ?? [])));
        sort($dias);
        $agenda->fill([
            'ativo' => (bool) ($dados['ativo'] ?? false),
            'dias_semana' => implode(',', $dias),
            'horarios' => implode(',', $horarios),
            'usuarios' => (bool) ($dados['usuarios'] ?? false),
            'grupos' => (bool) ($dados['grupos'] ?? false),
            'espelhar_situacao' => (bool) ($dados['espelhar_situacao'] ?? false),
            'refletir_no_entra' => (bool) ($dados['refletir_no_entra'] ?? false),
        ]);
        $depois = $agenda->retrato();
        $mudou = $this->descreverMudancas($antes ?? (new AgendaSincronizacaoEntra)->retrato(), $depois);
        if ($antes !== null && $mudou === []) {
            return null;
        }

        $agenda->atualizado_em = now();
        $agenda->atualizado_por_id = $por->id;
        $agenda->save();
        $resumo = $antes === null ? 'Configuração gravada pela 1ª vez'.($mudou ? ': '.implode('; ', $mudou) : '').'.' : implode('; ', $mudou).'.';
        HistoricoAgendaEntra::create([
            'alterado_em' => now(), 'alterado_por_id' => $por->id,
            'resumo' => mb_substr($resumo, 0, 1000), 'antes' => $antes, 'depois' => $depois,
        ]);

        return $resumo;
    }

    /** "Sincronizar agora": fica na fila e o agendador começa em até 1 minuto. */
    public function pedirAgora(Usuario $por): void
    {
        $agenda = AgendaSincronizacaoEntra::first() ?? new AgendaSincronizacaoEntra;
        if (! $agenda->exists) {
            $agenda->atualizado_em = now();
            $agenda->atualizado_por_id = $por->id;
        }
        $agenda->executar_agora_em = now();
        $agenda->executar_agora_por_id = $por->id;
        $agenda->save();
    }

    public function emAndamento(): ?ExecucaoSincronizacaoEntra
    {
        $this->encerrarTravadas();

        return ExecucaoSincronizacaoEntra::where('situacao', 'executando')->latest('iniciado_em')->first();
    }

    public function ultima(): ?ExecucaoSincronizacaoEntra
    {
        return ExecucaoSincronizacaoEntra::with('solicitadoPor')->where('situacao', '!=', 'executando')->latest('iniciado_em')->latest('id')->first();
    }

    /** Próximo horário da agenda (UTC) depois de $agora; null = agenda desligada ou sem dia/horário. */
    public function proxima(?Carbon $agora = null): ?Carbon
    {
        $agenda = $this->agenda();
        if (! $agenda->ativo || $agenda->dias() === [] || $agenda->listaHorarios() === []) {
            return null;
        }
        $fuso = (string) config('app.schedule_timezone', 'America/Sao_Paulo');
        $agora = ($agora ?? now())->copy()->setTimezone($fuso);
        for ($d = 0; $d <= 7; $d++) {
            $dia = $agora->copy()->startOfDay()->addDays($d);
            if (! in_array($dia->isoWeekday(), $agenda->dias(), true)) {
                continue;
            }
            foreach ($agenda->listaHorarios() as $h) {
                $momento = Carbon::createFromFormat('Y-m-d H:i', $dia->format('Y-m-d').' '.$h, $fuso);
                if ($momento->gt($agora)) {
                    return $momento->utc();
                }
            }
        }

        return null;
    }

    /** Horário da agenda (UTC) que está para rodar agora: passou há até TOLERANCIA_MIN e não rodou depois dele. */
    public function horarioDevido(?Carbon $agora = null): ?Carbon
    {
        $agenda = $this->agenda();
        if (! $agenda->ativo || (! $agenda->usuarios && ! $agenda->grupos)) {
            return null;
        }
        $fuso = (string) config('app.schedule_timezone', 'America/Sao_Paulo');
        $agora = ($agora ?? now())->copy()->setTimezone($fuso);
        $devido = null;
        foreach ([$agora->copy()->subDay(), $agora] as $dia) { // depois da meia-noite: o das 23:50 de ontem
            if (! in_array($dia->isoWeekday(), $agenda->dias(), true)) {
                continue;
            }
            foreach ($agenda->listaHorarios() as $h) {
                $momento = Carbon::createFromFormat('Y-m-d H:i', $dia->format('Y-m-d').' '.$h, $fuso)->startOfMinute();
                if ($momento->lte($agora) && $momento->diffInMinutes($agora) <= self::TOLERANCIA_MIN) {
                    $devido = $momento->utc();
                }
            }
        }
        if (! $devido) {
            return null;
        }
        $jaRodou = ExecucaoSincronizacaoEntra::where('origem', 'agendada')->where('iniciado_em', '>=', $devido)->exists();

        return $jaRodou ? null : $devido;
    }

    /** Agendador (a cada minuto): roda o pedido da tela ou o horário da agenda. Null = nada a fazer. */
    public function executarSeDevido(?Carbon $agora = null): ?ExecucaoSincronizacaoEntra
    {
        if ($this->emAndamento()) {
            return null;
        }
        $agenda = AgendaSincronizacaoEntra::first();
        if ($agenda?->executar_agora_em) {
            $por = $agenda->executar_agora_por_id;
            $agenda->forceFill(['executar_agora_em' => null, 'executar_agora_por_id' => null])->save();

            return $this->executar('manual', $por ? (int) $por : null);
        }

        return $this->horarioDevido($agora) ? $this->executar('agendada', null) : null;
    }

    /** Uma sincronização inteira (contas e/ou grupos, como a agenda manda), com o registro da execução. */
    public function executar(string $origem, ?int $porId): ExecucaoSincronizacaoEntra
    {
        $agenda = $this->agenda();
        $trava = Cache::lock(self::TRAVA, self::HORAS_TRAVADA * 3600);
        if (! $trava->get()) {
            throw new RuntimeException('Já há uma sincronização com o Entra ID em andamento.');
        }
        $execucao = ExecucaoSincronizacaoEntra::create([
            'origem' => $origem, 'solicitado_por_id' => $porId, 'iniciado_em' => now(), 'situacao' => 'executando',
        ]);
        SincronizacaoAtual::$id = (int) $execucao->id;
        $resumo = ['opcoes' => $agenda->retrato()];
        try {
            if ($agenda->usuarios || $agenda->grupos) {
                // As contas antes dos grupos: os membros precisam existir no portal.
                $resumo['usuarios'] = $this->usuarios->importar((bool) $agenda->espelhar_situacao);
            }
            if ($agenda->grupos) {
                $resumo['grupos'] = $this->grupos->importar();
            }
            $execucao->fill(['situacao' => 'sucesso', 'mensagem' => mb_substr($this->texto($resumo), 0, 1000)]);
        } catch (Throwable $e) {
            Log::warning('Sincronização com o Entra ID falhou', ['erro' => $e->getMessage(), 'tipo' => $e::class]);
            $motivo = $e instanceof RuntimeException && ! $e instanceof QueryException
                ? $e->getMessage() : 'erro ao falar com o Microsoft Graph ou com o banco (detalhes no log do portal).';
            $execucao->fill(['situacao' => 'erro', 'mensagem' => mb_substr('Não foi possível sincronizar: '.$motivo, 0, 1000)]);
        } finally {
            SincronizacaoAtual::$id = null;
            $execucao->fill(['terminado_em' => now(), 'resumo' => $resumo])->save();
            $trava->release();
        }

        return $execucao;
    }

    /**
     * Portal → Entra ID (pedido do usuário em 18/12/2026): o administrador ativou/desativou o usuário no cadastro.
     * Com "Refletir no Entra ID" ligado, habilita/desabilita a conta lá; senão (ou se o Entra recusar), a desativação
     * fica só no portal e é marcada (`bloqueado_no_portal_em`) para o espelho Entra → portal não reativar.
     * Os e-mails de config('oee.admins') nunca são desabilitados no Entra. Devolve o aviso para a tela (null = nada).
     */
    public function refletirSituacao(Usuario $usuario, bool $ativo, Usuario $por): ?string
    {
        $agenda = $this->agenda();
        $marcarNoPortal = fn (bool $bloqueado) => Usuario::whereKey($usuario->id)->update(['bloqueado_no_portal_em' => $bloqueado ? now() : null]);
        $oid = strtolower((string) $usuario->entra_oid);
        $guid = (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $oid);
        $protegido = in_array(strtolower((string) $usuario->email), array_map('strtolower', config('oee.admins', [])), true);

        if (! $agenda->refletir_no_entra || ! $guid || ($protegido && ! $ativo)) {
            $marcarNoPortal(! $ativo);
            if (! $agenda->refletir_no_entra || $ativo) {
                return null;
            }

            return $protegido ? 'A conta é de um administrador do portal: ela continua habilitada no Entra ID (só o portal foi bloqueado).' : null;
        }

        try {
            $erro = $this->usuarios->definirContaHabilitada($oid, $ativo);
        } catch (Throwable $e) {
            Log::warning('Refletir a situação no Entra ID falhou', ['erro' => $e->getMessage(), 'usuario' => $usuario->id]);
            $erro = $e instanceof RuntimeException ? $e->getMessage() : 'erro ao falar com o Microsoft Graph.';
        }
        if ($erro !== null) {
            $marcarNoPortal(! $ativo);
            MudancaSituacaoEntra::registrar(['tipo' => 'usuario', 'usuario_id' => $usuario->id, 'acao' => 'erro_no_entra', 'sentido' => 'portal_entra',
                'feito_por_id' => $por->id, 'detalhe' => mb_substr(($ativo ? 'Habilitar' : 'Desabilitar').': '.$erro, 0, 500)]);

            return 'O portal foi atualizado, mas o Entra ID não: '.$erro;
        }

        $marcarNoPortal(false);
        Usuario::whereKey($usuario->id)->update(['entra_conta_habilitada' => $ativo, 'entra_situacao_em' => now()]);
        MudancaSituacaoEntra::registrar(['tipo' => 'usuario', 'usuario_id' => $usuario->id, 'acao' => $ativo ? 'ativado_no_entra' : 'desativado_no_entra',
            'sentido' => 'portal_entra', 'feito_por_id' => $por->id, 'detalhe' => $ativo ? 'Ativado no cadastro do portal.' : 'Desativado no cadastro do portal.']);

        return null;
    }

    /** Texto do resultado de uma execução. */
    public function texto(?array $resumo): string
    {
        $partes = [];
        if ($u = $resumo['usuarios'] ?? null) {
            $partes[] = "{$u['lidos']} conta(s) lida(s), {$u['criados']} nova(s)";
            if (($resumo['opcoes']['espelhar_situacao'] ?? false)) {
                $partes[] = ($u['ativados'] ?? 0).' usuário(s) ativado(s) e '.($u['desativados'] ?? 0).' desativado(s) pelo Entra ID';
            }
            if (! empty($u['suspensos'])) {
                $partes[] = "ATENÇÃO: {$u['suspensos']} desativação(ões) suspensa(s) pela trava (muitas de uma vez; confira o Entra ID)";
            }
        }
        if ($g = $resumo['grupos'] ?? null) {
            $partes[] = "{$g['grupos']} grupo(s), {$g['novos']} novo(s), {$g['desativados']} desativado(s)"
                .(! empty($g['reativados']) ? ", {$g['reativados']} reativado(s)" : '')
                .", {$g['incluidos']} membro(s) incluído(s) e {$g['removidos']} removido(s)";
        }

        return $partes ? 'Entra ID: '.implode('; ', $partes).'.' : 'Nada a sincronizar (contas e grupos desligados).';
    }

    /** @return list<string> */
    private function descreverMudancas(array $antes, array $depois): array
    {
        $sim = fn ($v) => $v ? 'ligado' : 'desligado';
        $dias = fn (string $v) => $v === '' ? 'nenhum' : implode(', ', array_map(fn ($d) => AgendaSincronizacaoEntra::DIAS[(int) $d] ?? $d, explode(',', $v)));
        $rotulos = [
            'ativo' => ['Agendamento', $sim],
            'dias_semana' => ['Dias', $dias],
            'horarios' => ['Horários', fn ($v) => $v === '' ? 'nenhum' : str_replace(',', ', ', $v)],
            'usuarios' => ['Contas (usuários)', $sim],
            'grupos' => ['Grupos', $sim],
            'espelhar_situacao' => ['Espelhar situação Entra ID → portal', $sim],
            'refletir_no_entra' => ['Refletir desativação portal → Entra ID', $sim],
        ];
        $mudou = [];
        foreach ($rotulos as $campo => [$rotulo, $fmt]) {
            if (($antes[$campo] ?? null) !== ($depois[$campo] ?? null)) {
                $mudou[] = "{$rotulo}: ".$fmt($antes[$campo] ?? '').' → '.$fmt($depois[$campo]);
            }
        }

        return $mudou;
    }

    private function encerrarTravadas(): void
    {
        ExecucaoSincronizacaoEntra::where('situacao', 'executando')->where('iniciado_em', '<', now()->subHours(self::HORAS_TRAVADA))
            ->update(['situacao' => 'erro', 'terminado_em' => now(), 'mensagem' => 'A execução parou sem terminar (servidor reiniciado ou tempo esgotado).']);
    }
}
