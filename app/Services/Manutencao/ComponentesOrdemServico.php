<?php

namespace App\Services\Manutencao;

use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\ComponenteManutencao;
use App\Models\Manutencao\ComponenteOs;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Usuario;
use App\Support\AcessoOs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Componentes da OS (pedido do usuário em 04/12/2026; SÓ no portal, o aplicativo não tem): regra única do box
 * "Componentes" da tela da OS.
 * - incluir um componente cadastrado (Ordens de serviço › Componentes) da MESMA unidade da OS (ou "Todas"), com
 *   prioridade, prazo limite e % de andamento (100% = concluído; volta para "em andamento" se baixar);
 * - cancelar (com motivo) e reativar; excluir só sem horas apontadas (marca excluido_em/por, nunca apaga);
 * - apontar horas de um mantenedor ATIVO da unidade (hora homem ou hora máquina): é um apontamento de horas da OS
 *   (os_apontamentos_horas.ordem_componente_id), por isso soma no total da OS, separa normal × extra pela jornada e
 *   entra nos relatórios;
 * - a OS com componentes só conclui com todos em 100% ou cancelados (`impedimentos`, usado em
 *   FluxoOrdemServico::impedimentosConcluir — vale também para o botão do cronômetro e o aplicativo);
 * - prazo vencido = aviso no sino (NotificacoesUsuario) para os mantenedores da OS e os administradores da unidade.
 * Tudo vai para o histórico da OS (ação "componente").
 */
final class ComponentesOrdemServico
{
    public function __construct(private FluxoOrdemServico $fluxo) {}

    /** Quem pode mexer no box: quem executa a OS (mantenedor da área ou atribuído, administrador), com a OS aberta. */
    public static function podeGerir(Usuario $u, OrdemServico $os): bool
    {
        return $os->estaAberta() && AcessoOs::podeExecutar($u, $os);
    }

    /** Componentes ativos que podem entrar na OS: os da unidade dela ou "Todas", que o usuário enxerga. */
    public static function disponiveis(OrdemServico $os): Collection
    {
        return ComponenteManutencao::ativos()->whereIn('unidade', [$os->unidade, 'ambos'])
            ->with('maquina')->orderBy('codigo')->get();
    }

    /** Mantenedores ATIVOS da unidade da OS (hora homem e hora máquina) para apontar horas num componente. */
    public static function mantenedoresDaUnidade(OrdemServico $os): Collection
    {
        return Mantenedor::withoutGlobalScopes()->where('ativo', true)->whereIn('unidade', [$os->unidade, 'ambos'])
            ->with('usuario')->orderBy('nome')->get();
    }

    public function incluir(OrdemServico $os, int $componenteId, array $dados, Usuario $u): ComponenteOs
    {
        $componente = self::disponiveis($os)->firstWhere('id', $componenteId);
        if (! $componente) {
            throw ValidationException::withMessages(['componente_id' => 'Escolha um componente ativo da unidade desta OS.']);
        }
        if ($os->componentes()->where('componente_id', $componente->id)->exists()) {
            throw ValidationException::withMessages(['componente_id' => "O componente {$componente->codigo} já está nesta OS."]);
        }
        $dados = $this->normalizar($dados);

        return DB::transaction(function () use ($os, $componente, $dados, $u) {
            $co = new ComponenteOs(['ordem_servico_id' => $os->id, 'componente_id' => $componente->id]);
            $co->fill($dados);
            $this->aplicarSituacao($co);
            $co->save();
            $this->historico($os, $u, "Incluído: {$componente->rotulo()} — ".$this->resumo($co).'.');

            return $co;
        });
    }

    public function atualizar(ComponenteOs $co, array $dados, Usuario $u): void
    {
        $this->exigirNaoCancelado($co, 'Componente cancelado: reative antes de alterar.');
        $antes = $this->resumo($co);
        $co->fill($this->normalizar($dados));
        $this->aplicarSituacao($co);
        if (! $co->isDirty()) {
            return;
        }
        $co->save();
        $this->historico($co->ordemServico, $u, 'Alterado: '.$co->componente?->rotulo().' — de '.$antes.' para '.$this->resumo($co).'.');
    }

    public function cancelar(ComponenteOs $co, string $motivo, Usuario $u): void
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => 'Informe o motivo do cancelamento do componente.']);
        }
        $this->exigirNaoCancelado($co, 'Este componente já está cancelado.');
        $co->forceFill(['situacao' => 'cancelado', 'cancelamento_motivo' => mb_substr($motivo, 0, 500)])->save();
        $this->historico($co->ordemServico, $u, 'Cancelado: '.$co->componente?->rotulo().". Motivo: {$motivo}");
    }

    public function reativar(ComponenteOs $co, Usuario $u): void
    {
        if ($co->situacao !== 'cancelado') {
            return;
        }
        $co->forceFill(['situacao' => 'andamento', 'cancelamento_motivo' => null]);
        $this->aplicarSituacao($co);
        $co->save();
        $this->historico($co->ordemServico, $u, 'Reativado: '.$co->componente?->rotulo().'.');
    }

    /** Excluir: só sem horas apontadas (com horas, cancele). Não apaga: marca excluido_em/por e some da OS. */
    public function excluir(ComponenteOs $co, Usuario $u): void
    {
        if ($co->apontamentos()->exists()) {
            throw ValidationException::withMessages(['componente' => 'Este componente já tem horas apontadas: cancele em vez de excluir (as horas continuam na OS).']);
        }
        $co->forceFill(['excluido_em' => now(), 'excluido_por_id' => $u->id])->save();
        $this->historico($co->ordemServico, $u, 'Excluído: '.$co->componente?->rotulo().'.');
    }

    /**
     * Horas de um mantenedor (hora homem ou máquina) no componente: apontamento de horas da OS ligado ao componente.
     * Quem não aprova OS só aponta para o próprio mantenedor.
     */
    public function apontar(ComponenteOs $co, int $mantenedorId, CarbonImmutable $inicio, CarbonImmutable $fim, ?string $descricao, Usuario $u): ApontamentoHoras
    {
        $this->exigirNaoCancelado($co, 'Componente cancelado: não recebe horas.');
        $os = $co->ordemServico;
        $mantenedor = self::mantenedoresDaUnidade($os)->firstWhere('id', $mantenedorId);
        if (! $mantenedor) {
            throw ValidationException::withMessages(['mantenedor_id' => 'Escolha um mantenedor ativo da unidade desta OS.']);
        }
        $meu = AcessoOs::mantenedorDo($u);
        if (! AcessoOs::podeAprovar($u, $os) && (int) $meu?->id !== (int) $mantenedor->id) {
            throw ValidationException::withMessages(['mantenedor_id' => 'Você só pode apontar as suas horas.']);
        }
        if ($fim <= $inicio) {
            throw ValidationException::withMessages(['fim' => 'O fim precisa ser depois do início.']);
        }
        if ($inicio->diffInHours($fim) > 24) {
            throw ValidationException::withMessages(['fim' => 'Um apontamento não pode passar de 24 horas. Lance em partes.']);
        }
        if ($fim->isAfter(now()->addMinutes(5))) {
            throw ValidationException::withMessages(['fim' => 'O fim não pode ser no futuro.']);
        }

        return DB::transaction(function () use ($co, $os, $mantenedor, $inicio, $fim, $descricao, $u) {
            $ap = new ApontamentoHoras(['ordem_servico_id' => $os->id, 'mantenedor_id' => $mantenedor->id, 'ordem_componente_id' => $co->id]);
            $ap->setRelation('mantenedor', $mantenedor);
            $this->fluxo->gravarApontamento($ap, $inicio, $fim, $descricao !== null ? mb_substr(trim($descricao), 0, 1000) : null);
            // Primeiras horas da OS: ela entra em atendimento, como no cronômetro; o mantenedor passa a ser da OS.
            if ($os->status === 'aberta') {
                $this->fluxo->executarAcao($os, 'iniciar', $u, 'Primeiras horas lançadas (componente)');
            }
            $os->incluirMantenedor((int) $mantenedor->id);
            $fuso = HorasManutencao::fuso();
            $this->historico($os, $u, 'Horas em '.$co->componente?->rotulo().': '.$mantenedor->nomeExibicao().' ('.mb_strtolower($mantenedor->rotuloTipoHora()).') '
                .$inicio->setTimezone($fuso)->format('d/m H:i').' a '.$fim->setTimezone($fuso)->format('d/m H:i').'.');

            return $ap;
        });
    }

    /**
     * O que impede concluir a OS por causa dos componentes: algum ainda em andamento (abaixo de 100%).
     *
     * @return list<string>
     */
    public static function impedimentos(OrdemServico $os): array
    {
        return $os->componentes()->where('situacao', 'andamento')->with('componente')->get()
            ->map(fn (ComponenteOs $c) => 'O componente '.($c->componente?->rotulo() ?? '#'.$c->id)." está em {$c->percentual}%: leve a 100% ou cancele.")
            ->values()->all();
    }

    /**
     * Horas por componente da OS, separadas em hora homem e hora máquina (minutos; o aberto conta até agora).
     *
     * @return array<int, array{homem: int, maquina: int, total: int, apontamentos: Collection}>
     */
    public static function horas(OrdemServico $os, Collection $componentes): array
    {
        $aps = ApontamentoHoras::where('ordem_servico_id', $os->id)->whereNotNull('ordem_componente_id')
            ->with(['mantenedor' => fn ($q) => $q->withoutGlobalScopes(), 'criadoPor'])->orderBy('inicio')->get();
        $saida = [];
        foreach ($componentes as $c) {
            $doComp = $aps->where('ordem_componente_id', $c->id)->values();
            $homem = (int) $doComp->reject(fn ($a) => $a->mantenedor?->horaMaquina())->sum(fn ($a) => $a->minutosTotais());
            $maquina = (int) $doComp->filter(fn ($a) => $a->mantenedor?->horaMaquina())->sum(fn ($a) => $a->minutosTotais());
            $saida[(int) $c->id] = ['homem' => $homem, 'maquina' => $maquina, 'total' => $homem + $maquina, 'apontamentos' => $doComp];
        }

        return $saida;
    }

    /** Valida e normaliza prioridade, prazo (AAAA-MM-DD), percentual (0–100) e observação. */
    private function normalizar(array $dados): array
    {
        $saida = [];
        if (array_key_exists('prioridade', $dados)) {
            if (! isset(ComponenteOs::PRIORIDADES[$dados['prioridade']])) {
                throw ValidationException::withMessages(['prioridade' => 'Escolha a prioridade: alta, média ou baixa.']);
            }
            $saida['prioridade'] = $dados['prioridade'];
        }
        if (array_key_exists('prazo', $dados)) {
            $prazo = trim((string) $dados['prazo']);
            if ($prazo !== '' && (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $prazo) || CarbonImmutable::createFromFormat('Y-m-d', $prazo)?->format('Y-m-d') !== $prazo)) {
                throw ValidationException::withMessages(['prazo' => 'Informe o prazo como uma data válida.']);
            }
            $saida['prazo'] = $prazo !== '' ? $prazo : null;
        }
        if (array_key_exists('percentual', $dados)) {
            $p = $dados['percentual'];
            if (! is_numeric($p) || (int) $p < 0 || (int) $p > 100) {
                throw ValidationException::withMessages(['percentual' => 'O andamento vai de 0 a 100%.']);
            }
            $saida['percentual'] = (int) $p;
        }
        if (array_key_exists('observacao', $dados)) {
            $obs = trim((string) $dados['observacao']);
            $saida['observacao'] = $obs !== '' ? mb_substr($obs, 0, 500) : null;
        }

        return $saida;
    }

    /** 100% = concluído (com a data); abaixo de 100% volta para em andamento. Cancelado não muda aqui. */
    private function aplicarSituacao(ComponenteOs $co): void
    {
        if ($co->situacao === 'cancelado') {
            return;
        }
        if ((int) $co->percentual >= 100) {
            if ($co->situacao !== 'concluido') {
                $co->forceFill(['situacao' => 'concluido', 'concluido_em' => now()]);
            }
        } else {
            $co->forceFill(['situacao' => 'andamento', 'concluido_em' => null]);
        }
    }

    private function exigirNaoCancelado(ComponenteOs $co, string $mensagem): void
    {
        if ($co->situacao === 'cancelado') {
            throw ValidationException::withMessages(['componente' => $mensagem]);
        }
    }

    private function resumo(ComponenteOs $co): string
    {
        return 'prioridade '.mb_strtolower($co->rotuloPrioridade()).', '.$co->percentual.'%'
            .', prazo '.($co->prazo ? $co->prazo->format('d/m/Y') : 'sem prazo');
    }

    private function historico(OrdemServico $os, Usuario $u, string $texto): void
    {
        $this->fluxo->registrar($os, null, 'componente', $os->status, $os->status, $texto, $u);
    }
}
