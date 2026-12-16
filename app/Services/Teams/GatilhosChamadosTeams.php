<?php

namespace App\Services\Teams;

use App\Models\Manutencao\HistoricoOs;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Teams\GatilhoTeams;
use App\Models\Usuario;
use App\Services\Manutencao\SsAutomatica;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Gatilhos Teams SS (pedido do usuário em 16/12/2026): avisam pelo Teams o SOLICITANTE de cada chamado nos marcos da
 * SS/OS e pedem a avaliação na conclusão. O sistema continua igual: o Teams só avisa e oferece uma porta a mais.
 *
 * - Destino = o solicitante daquele chamado (`teams_gatilho_avisos.usuario_id`), sem lista fixa na tela.
 * - Acontecimentos lidos do histórico da SS/OS (`os_historico`, id > `ultimo_id` de cada gatilho): um aviso por linha,
 *   chave única (nunca duas vezes); ao ligar, o que já existia não vira mensagem.
 * - Não avisa o que o próprio solicitante fez (ex.: cancelou a SS dele) nem o usuário técnico do IoT. Solicitante que
 *   não pode receber (inativo ou que nunca entrou pelo Office 365) = aviso "ignorado", com o motivo, sem tentar de novo.
 * - Avaliação = links com nome Ruim · Bom · Ótimo (`MensageiroTeams::html`): abrem a tela da OS com a nota marcada;
 *   quem grava é o botão "Enviar avaliação" (o Safe Links do Microsoft Defender abre os links sozinho para conferir:
 *   abrir o link nunca pode avaliar). Mesma regra de hoje (`FluxoOrdemServico::avaliar`), histórico "pelo Teams".
 */
class GatilhosChamadosTeams
{
    /** Gatilho => ações do histórico que ele avisa. */
    public const ACOES = [
        'ss_aprovada' => ['aprovada'],
        'ss_recusada' => ['rejeitada', 'cancelada'],
        'ss_aguardando_solicitante' => ['aguardar_solicitante'],
        'ss_os_concluida' => ['concluir'],
        'ss_os_cancelada' => ['cancelar'],
    ];

    public const LEMBRETE = 'ss_lembrete_avaliacao';

    /** Dias depois da conclusão sem avaliação para o lembrete (um só). */
    public const DIAS_LEMBRETE = 2;

    /** Lembrete só das conclusões até este tanto de dias atrás (gatilho ligado há muito tempo). */
    public const DIAS_JANELA_LEMBRETE = 30;

    /** Notas da avaliação no Teams (texto do link => valor gravado, o mesmo do portal). */
    public const NOTAS = ['Ruim' => 'ruim', 'Bom' => 'boa', 'Ótimo' => 'excelente'];

    public static function ehDoSolicitante(string $chave): bool
    {
        return isset(self::ACOES[$chave]) || $chave === self::LEMBRETE;
    }

    /** Até onde o gatilho já viu ao ligar: o maior id do histórico. */
    public static function ultimoIdAtual(): int
    {
        return (int) (HistoricoOs::max('id') ?? 0);
    }

    public function detectar(GatilhoTeams $g, GatilhosTeams $base): int
    {
        return $g->chave === self::LEMBRETE ? $this->detectarLembretes($g, $base) : $this->detectarHistorico($g, $base);
    }

    private function detectarHistorico(GatilhoTeams $g, GatilhosTeams $base): int
    {
        $novos = 0;
        $linhas = HistoricoOs::with('usuario:id,nome')->where('id', '>', (int) $g->ultimo_id)
            ->whereIn('acao', self::ACOES[$g->chave])->orderBy('id')->limit(300)->get();
        foreach ($linhas as $h) {
            $novos += $this->avisar($g, $base, 'historico-'.$h->id, $h);
            $g->ultimo_id = max((int) $g->ultimo_id, (int) $h->id);
        }
        // Sem nada novo destas ações, avança até o fim do histórico (a próxima consulta começa mais à frente).
        if ($linhas->count() < 300) {
            $g->ultimo_id = max((int) $g->ultimo_id, self::ultimoIdAtual());
        }
        $g->save();

        return $novos;
    }

    /** OS concluídas depois de ligar, há DIAS_LEMBRETE dias ou mais e ainda sem avaliação: um lembrete por conclusão. */
    private function detectarLembretes(GatilhoTeams $g, GatilhosTeams $base): int
    {
        $desde = $g->ativado_em && $g->ativado_em->gt(now()->subDays(self::DIAS_JANELA_LEMBRETE)) ? $g->ativado_em : now()->subDays(self::DIAS_JANELA_LEMBRETE);
        $linhas = HistoricoOs::with('usuario:id,nome')->where('acao', 'concluir')->where('criado_em', '>=', $desde)
            ->where('criado_em', '<=', now()->subDays(self::DIAS_LEMBRETE))->orderBy('id')->limit(300)->get();
        $novos = 0;
        foreach ($linhas as $h) {
            $os = $this->ordem((int) $h->ordem_servico_id);
            // Só a conclusão MAIS RECENTE de uma OS que continua esperando a avaliação.
            if (! $os || $os->status !== 'concluida'
                || (int) HistoricoOs::where('ordem_servico_id', $os->id)->where('acao', 'concluir')->max('id') !== (int) $h->id) {
                continue;
            }
            $novos += $this->avisar($g, $base, 'lembrete-'.$h->id, $h, $os);
        }

        return $novos;
    }

    /** Cria o aviso da linha do histórico para o solicitante (ou o "ignorado" com o motivo). */
    private function avisar(GatilhoTeams $g, GatilhosTeams $base, string $chave, HistoricoOs $h, ?OrdemServico $os = null): int
    {
        $os ??= $h->ordem_servico_id ? $this->ordem((int) $h->ordem_servico_id) : null;
        $ss = $h->solicitacao_id ? $this->solicitacao((int) $h->solicitacao_id) : null;
        $chamado = $os ?? $ss;
        $solicitanteId = $chamado?->solicitante_id !== null ? (int) $chamado->solicitante_id : null;
        if (! $chamado || $solicitanteId === null || SsAutomatica::solicitanteEhIot($solicitanteId)) {
            return 0;
        }
        if ($h->usuario_id !== null && (int) $h->usuario_id === $solicitanteId && $g->chave !== self::LEMBRETE) {
            return 0; // foi o próprio solicitante: ele já sabe
        }
        $destino = Usuario::find($solicitanteId);
        $texto = $this->texto($g->chave, $h, $os, $ss);
        $motivo = match (true) {
            ! $destino => 'Solicitante não encontrado.',
            ! $destino->ativo => 'Solicitante bloqueado (inativo): não recebe pelo Teams.',
            ! $destino->entra_oid || ! $destino->ultimo_login_em => 'Solicitante nunca entrou pelo Office 365: não recebe pelo Teams.',
            default => null,
        };

        return $base->criarAviso($g, $chave, (int) ($os?->id ?? $ss?->id), $texto, $solicitanteId, $motivo);
    }

    public function texto(string $chave, HistoricoOs $h, ?OrdemServico $os, ?SolicitacaoServico $ss): string
    {
        $quem = $h->usuario?->nome ?? 'não informado';
        $quando = $this->quando($h->criado_em ?? now());
        $obs = trim((string) $h->observacao);
        $chamado = $os ?? $ss;
        $base = array_values(array_filter([
            '**Chamado:** '.$this->numeros($os, $ss),
            '**Título:** '.Str::limit(trim((string) ($chamado->titulo ?: $chamado->descricao)), 120),
            ($onde = $this->onde($chamado)) ? '**Onde:** '.$onde : null,
        ]));
        $linkOs = $os ? rescue(fn () => route('os.ordens.show', $os), null, false) : null;
        $linkSs = $ss ? rescue(fn () => route('os.solicitacoes.show', $ss), null, false) : null;

        return match ($chave) {
            'ss_aprovada' => GatilhosTeams::mensagem('Solicitação de serviço aprovada', array_merge($base, array_filter([
                $os?->areaExecutante ? '**Área executante:** '.$os->areaExecutante->nome : null,
                ($nomes = $this->mantenedores($os)) ? '**Mantenedores:** '.$nomes : null,
                '**Aprovada por:** '.$quem,
                '**Data:** '.$quando,
            ])), $linkOs ?? $linkSs),
            'ss_recusada' => GatilhosTeams::mensagem($h->acao === 'rejeitada' ? 'Solicitação de serviço rejeitada' : 'Solicitação de serviço cancelada',
                array_merge($base, [
                    '**Motivo:** '.($obs !== '' ? $obs : 'não informado'),
                    ($h->acao === 'rejeitada' ? '**Rejeitada por:** ' : '**Cancelada por:** ').$quem,
                    '**Data:** '.$quando,
                ]), $linkSs ?? $linkOs),
            'ss_aguardando_solicitante' => GatilhosTeams::mensagem('Ordem de serviço aguardando o seu retorno', array_merge($base, array_filter([
                $obs !== '' ? '**Mensagem da manutenção:** '.$obs : null,
                '**Registrado por:** '.$quem,
                '**Data:** '.$quando,
                '',
                'Responda na conversa da OS: ela volta para "Em execução" e a manutenção é avisada.',
            ], fn ($l) => $l !== null)), $linkOs ? $linkOs.'#interacoes' : null),
            'ss_os_cancelada' => GatilhosTeams::mensagem('Ordem de serviço cancelada', array_merge($base, [
                '**Motivo:** '.($obs !== '' ? $obs : 'não informado'),
                '**Cancelada por:** '.$quem,
                '**Data:** '.$quando,
            ]), $linkOs),
            'ss_os_concluida', self::LEMBRETE => GatilhosTeams::mensagem(
                $chave === self::LEMBRETE ? 'Lembrete: avalie o atendimento da ordem de serviço' : 'Ordem de serviço concluída – avalie o atendimento',
                array_merge($base, array_filter([
                    $os?->solucao ? '**Serviço realizado:** '.Str::limit(trim((string) $os->solucao), 300) : null,
                    '**Concluída por:** '.$quem,
                    '**Concluída em:** '.$quando,
                    '',
                    '**Como foi o atendimento?** '.($os ? $this->linksAvaliacao($os) : ''),
                ], fn ($l) => $l !== null)), $linkOs),
            default => GatilhosTeams::mensagem('Atualização do chamado', $base, $linkOs ?? $linkSs),
        };
    }

    /** "[Ruim](…) · [Bom](…) · [Ótimo](…)": cada um abre a tela da OS com a nota marcada (gravar = o botão da tela). */
    public function linksAvaliacao(OrdemServico $os): string
    {
        return collect(self::NOTAS)->map(fn ($valor, $rotulo) => '['.$rotulo.']('
            .rescue(fn () => route('os.ordens.show', ['ordem' => $os->id, 'avaliacao' => $valor, 'origem' => 'teams']), '', false).'#avaliar)')
            ->implode(' · ');
    }

    private function numeros(?OrdemServico $os, ?SolicitacaoServico $ss): string
    {
        $ss ??= $os?->solicitacao_id ? $this->solicitacao((int) $os->solicitacao_id) : null;

        return implode(' · ', array_filter([$ss?->numeroFormatado(), $os?->numeroFormatado()]));
    }

    private function onde(OrdemServico|SolicitacaoServico $c): ?string
    {
        return match (true) {
            (bool) $c->maquina => trim($c->maquina->codigo.' – '.$c->maquina->nome),
            (bool) $c->ativoManutencao => trim((string) $c->ativoManutencao->descricao),
            (bool) $c->ferramenta => trim((string) $c->ferramenta->h4_descri),
            (bool) $c->itemTi => trim((string) $c->itemTi->descricao),
            (bool) $c->local => trim((string) $c->local->nome),
            default => null,
        } ?: null;
    }

    private function mantenedores(?OrdemServico $os): string
    {
        return $os ? $os->mantenedoresAtribuidos()->map(fn ($m) => $m->nomeExibicao())->filter()->implode(', ') : '';
    }

    /** Sem o escopo de unidade (o agendador não tem usuário, mas a tela de teste pode ter). */
    private function ordem(int $id): ?OrdemServico
    {
        return OrdemServico::withoutGlobalScopes()->with($this->relacoes())->find($id);
    }

    private function solicitacao(int $id): ?SolicitacaoServico
    {
        return SolicitacaoServico::withoutGlobalScopes()->with($this->relacoes())->find($id);
    }

    private function relacoes(): array
    {
        $sem = fn ($q) => $q->withoutGlobalScopes();

        return ['maquina' => $sem, 'ativoManutencao' => $sem, 'ferramenta' => $sem, 'itemTi' => $sem, 'local' => $sem, 'areaExecutante' => $sem];
    }

    private function quando(CarbonInterface $em): string
    {
        return $em->copy()->setTimezone(config('oee.fuso_exibicao'))->format('d/m/Y \à\s H:i');
    }
}
