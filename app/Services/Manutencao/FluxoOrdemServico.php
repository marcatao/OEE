<?php

namespace App\Services\Manutencao;

use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\ChecklistOs;
use App\Models\Manutencao\ComponenteManutencao;
use App\Models\Manutencao\ComponenteOs;
use App\Models\Manutencao\HistoricoOs;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\PlanoPreventivaItem;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Usuario;
use App\Services\Estoque\EstoqueOrdemServico;
use App\Services\Ferramentaria\LotesFerramentaria;
use App\Support\AcessoOs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fluxo da manutenção (ver .claude/agents/especialista-manutencao.md):
 * SS pendente → aprovada (vira OS, copiando os dados) | rejeitada (com motivo, volta ao solicitante) | cancelada;
 * OS aberta → em execução ⇄ aguardando material | aguardando solicitante → concluída (data do último apontamento) → encerrada (aceite do
 * solicitante) | cancelada. Toda mudança grava os_historico.
 */
final class FluxoOrdemServico
{
    /** Ações da OS: [status de onde pode sair, status novo, rótulo]. */
    public const ACOES = [
        'iniciar' => [['aberta'], 'em_execucao', 'Iniciar execução'],
        'aguardar_material' => [['aberta', 'em_execucao', 'aguard_solicitante'], 'aguardando_material', 'Aguardando material'],
        // 09/12/2026: esperando o solicitante dizer se ficou bom (ex.: TI); o texto vai para o histórico e o sino avisa o solicitante.
        'aguardar_solicitante' => [['aberta', 'em_execucao', 'aguardando_material'], 'aguard_solicitante', 'Aguardando solicitante'],
        'retomar' => [['aguardando_material', 'aguard_solicitante'], 'em_execucao', 'Retomar execução'],
        'concluir' => [OrdemServico::STATUS_ABERTOS, 'concluida', 'Concluir serviço'],
        'reabrir' => [['concluida', 'cancelada'], 'em_execucao', 'Reabrir'], // encerrada (avaliada pelo solicitante) não reabre
        'cancelar' => [OrdemServico::STATUS_ABERTOS, 'cancelada', 'Cancelar OS'],
    ];

    public function registrar(?OrdemServico $os, ?SolicitacaoServico $ss, string $acao, ?string $de, ?string $para, ?string $obs, ?Usuario $usuario): void
    {
        HistoricoOs::create([
            'ordem_servico_id' => $os?->id,
            'solicitacao_id' => $ss?->id ?? $os?->solicitacao_id,
            'acao' => $acao,
            'status_anterior' => $de,
            'status_novo' => $para,
            'observacao' => $obs !== null ? mb_substr($obs, 0, 1000) : null,
            'usuario_id' => $usuario?->id,
        ]);
    }

    /**
     * Checklist da OS = o cadastrado no plano da preventiva dela (regra única: geração da PAMP, tela da OS no portal e
     * detalhe no aplicativo). Copia para a OS os itens ATIVOS do plano que ainda não estão nela — na geração, todos;
     * depois, os incluídos no plano enquanto a OS está aberta. Nunca apaga nem muda item que a OS já tem (nem respostas).
     * OS sem plano (ex.: preventiva aberta por SS) ou já encerrada: nada a fazer. Devolve quantos itens entraram.
     */
    public function garantirChecklistDoPlano(OrdemServico $os): int
    {
        if (! $os->plano_preventiva_id || ! $os->estaAberta()) {
            return 0;
        }
        $jaTem = $os->checklist()->whereNotNull('plano_item_id')->pluck('plano_item_id')->map(fn ($i) => (int) $i)->all();
        $faltam = PlanoPreventivaItem::where('plano_preventiva_id', (int) $os->plano_preventiva_id)->where('ativo', true)
            ->orderBy('ordem')->orderBy('id')->get()->reject(fn ($item) => in_array((int) $item->id, $jaTem, true));
        foreach ($faltam as $item) {
            ChecklistOs::create(['ordem_servico_id' => $os->id, 'plano_item_id' => $item->id, 'ordem' => $item->ordem, 'descricao' => $item->descricao]);
        }

        return $faltam->count();
    }

    /**
     * Respostas do checklist (preventiva), regra única do portal e do aplicativo: para cada item informado (id => [resposta,
     * observação]), grava só o que mudou, com quem respondeu e quando. Item fora da lista fica como está; resposta vazia
     * limpa o item. @param array<int, array{resposta: ?string, observacao: ?string}> $respostas
     */
    public function responderChecklist(OrdemServico $os, array $respostas, Usuario $usuario): int
    {
        $mudou = 0;
        foreach ($os->checklist()->get() as $item) {
            if (! array_key_exists((int) $item->id, $respostas)) {
                continue;
            }
            $resposta = $respostas[(int) $item->id]['resposta'] ?? null;
            $resposta = in_array($resposta, array_keys(ChecklistOs::RESPOSTAS), true) ? $resposta : null;
            $obs = trim((string) ($respostas[(int) $item->id]['observacao'] ?? '')) ?: null;
            if ($resposta !== $item->resposta || $obs !== $item->observacao) {
                $item->forceFill(['resposta' => $resposta, 'observacao' => $obs !== null ? mb_substr($obs, 0, 300) : null,
                    'respondido_por_id' => $usuario->id, 'respondido_em' => now()])->save();
                $mudou++;
            }
        }

        return $mudou;
    }

    /**
     * Um mantenedor inclui outro na OS (sem tirar ninguém): o incluído passa a ver a OS em "Minhas OS". Só mantenedor
     * ATIVO que atende a área executante da OS (ou já estava nela); o histórico registra quem incluiu.
     */
    public function adicionarMantenedor(OrdemServico $os, Mantenedor $mantenedor, Usuario $usuario, string $origem = 'portal'): void
    {
        if ($os->mantenedores()->where('os_mantenedores.id', $mantenedor->id)->exists()) {
            throw ValidationException::withMessages(['mantenedor_id' => $mantenedor->nomeExibicao().' já está nesta OS.']);
        }
        // 21/12/2026: qualquer mantenedor ativo da UNIDADE da OS (de qualquer área); a área executante da OS não muda.
        if (! $mantenedor->ativo || ! AcessoOs::mantenedoresDaUnidade($os)->contains('id', (int) $mantenedor->id)) {
            throw ValidationException::withMessages(['mantenedor_id' => 'Escolha um mantenedor ativo da unidade desta OS.']);
        }
        $os->incluirMantenedor((int) $mantenedor->id);
        $this->registrar($os, null, 'distribuida', $os->status, $os->status,
            'Mantenedor '.$mantenedor->nomeExibicao().' incluído por '.$usuario->nome.($origem === 'aplicativo' ? ' (aplicativo).' : '.'), $usuario);
    }

    /**
     * Tira da OS um mantenedor que NÃO tem apontamento nela (pedido do usuário em 03/12/2026; portal e app): quem já
     * apontou fica (as horas dele são da OS). Se era o principal, o próximo da lista assume. Histórico com quem tirou.
     */
    /**
     * Por que o mantenedor NÃO pode sair da OS (pedido do usuário em 21/12/2026; portal, "Salvar mantenedores" e app):
     * apontando agora nesta OS ou já com apontamento nela. Null = pode remover. Texto sem o nome (quem chama põe).
     */
    public static function motivoNaoRemover(OrdemServico $os, int $mantenedorId): ?string
    {
        $aps = $os->apontamentos()->where('mantenedor_id', $mantenedorId)->get();
        if ($aps->isEmpty()) {
            return null;
        }
        if ($aps->contains(fn ($a) => $a->fim === null)) {
            return 'está apontando nesta OS agora e não pode ser removido. Encerre o apontamento antes.';
        }

        return 'já tem apontamento nesta OS ('.HorasManutencao::hhmm((int) $aps->sum(fn ($a) => $a->minutosTotais())).') e não pode ser removido.';
    }

    public function removerMantenedor(OrdemServico $os, Mantenedor $mantenedor, Usuario $usuario, string $origem = 'portal'): void
    {
        $id = (int) $mantenedor->id;
        $naOs = $os->mantenedores()->pluck('os_mantenedores.id')->map(fn ($i) => (int) $i)->all();
        if (! in_array($id, $naOs, true) && (int) $os->responsavel_id !== $id) {
            throw ValidationException::withMessages(['mantenedor_id' => $mantenedor->nomeExibicao().' não está nesta OS.']);
        }
        if ($motivo = self::motivoNaoRemover($os, $id)) {
            throw ValidationException::withMessages(['mantenedor_id' => $mantenedor->nomeExibicao().' '.$motivo]);
        }
        DB::transaction(function () use ($os, $id, $naOs, $mantenedor, $usuario, $origem) {
            $os->mantenedores()->detach($id);
            if ((int) $os->responsavel_id === $id) {
                $proximo = array_values(array_diff($naOs, [$id]))[0] ?? null;
                $os->forceFill(['responsavel_id' => $proximo])->save();
            }
            $os->unsetRelation('mantenedores');
            $this->registrar($os, null, 'distribuida', $os->status, $os->status,
                'Mantenedor '.$mantenedor->nomeExibicao().' removido por '.$usuario->nome.($origem === 'aplicativo' ? ' (aplicativo).' : '.'), $usuario);
        });
    }

    /**
     * O que impede concluir a OS (pedido do usuário em 03/12/2026; portal e app): só conclui com NENHUM apontamento
     * aberto e, com dois ou mais mantenedores, TODOS com apontamento (sem apontamento = remover da OS); com componentes
     * (04/12/2026), todos em 100% ou cancelados.
     * $mantenedorQueEncerra: o apontamento aberto dele não conta (ele está encerrando agora para concluir).
     *
     * @return list<string> mensagens (vazia = pode concluir)
     */
    public function impedimentosConcluir(OrdemServico $os, ?int $mantenedorQueEncerra = null): array
    {
        $apontamentos = $os->apontamentos()->with(['mantenedor' => fn ($q) => $q->withoutGlobalScopes()])->get();
        $faltas = [];
        foreach ($apontamentos->whereNull('fim') as $ap) {
            if ((int) $ap->mantenedor_id !== (int) $mantenedorQueEncerra) {
                $faltas[] = ($ap->mantenedor?->nomeExibicao() ?? 'Um mantenedor').' ainda está com o apontamento aberto: ele precisa encerrar antes.';
            }
        }
        // Mantenedor vinculado SEM apontamento não impede mais (pedido do usuário em 18/12/2026): só o apontamento RODANDO
        // de outra pessoa bloqueia; o "sem apontamento" virou aviso informativo (avisosConcluir).
        // OS com componentes (04/12/2026): só conclui com todos em 100% ou cancelados.
        array_push($faltas, ...ComponentesOrdemServico::impedimentos($os));

        return $faltas;
    }

    /**
     * Avisos INFORMATIVOS junto do botão Concluir (não impedem; 18/12/2026): mantenedores vinculados à OS que não
     * apontaram horas. @return list<string>
     */
    public function avisosConcluir(OrdemServico $os, ?int $mantenedorQueEncerra = null): array
    {
        $comApontamento = $os->apontamentos()->pluck('mantenedor_id')->map(fn ($i) => (int) $i)->all();
        $ids = $os->mantenedores()->pluck('os_mantenedores.id')->map(fn ($i) => (int) $i)->push((int) $os->responsavel_id)
            ->filter()->unique()->reject(fn ($i) => in_array($i, $comApontamento, true) || $i === (int) $mantenedorQueEncerra);
        if ($ids->isEmpty() || $comApontamento === []) {
            return []; // ninguém apontou ainda (ou todos apontaram): nada a avisar
        }

        return Mantenedor::withoutGlobalScopes()->whereIn('id', $ids->values()->all())->get()
            ->map(fn ($m) => $m->nomeExibicao().' está vinculado a esta OS e não apontou horas. A conclusão segue mesmo assim.')->all();
    }

    /** Lança o erro de "não pode concluir" (mesma regra do botão Concluir, do cronômetro e do app). */
    public function exigirPodeConcluir(OrdemServico $os, ?int $mantenedorQueEncerra = null): void
    {
        if ($faltas = $this->impedimentosConcluir($os, $mantenedorQueEncerra)) {
            throw ValidationException::withMessages(['concluir' => 'Ainda não dá para concluir a OS. '.implode(' ', $faltas)]);
        }
    }

    /** Só SS aguardando análise pode ser revisada/aprovada. */
    public function exigirPendente(SolicitacaoServico $ss): void
    {
        $this->exigirStatus($ss->status, ['pendente'], 'Esta solicitação já foi analisada.');
    }

    /**
     * SS aprovada: grava quem aprovou e cria a OS com todos os dados da SS, atribuída aos mantenedores escolhidos (vazio =
     * definir depois). Se quem aprova é um mantenedor, ele fica sempre atribuído à OS (é o primeiro, o principal).
     *
     * @param  list<int>  $mantenedorIds
     */
    public function aprovar(SolicitacaoServico $ss, Usuario $usuario, array $mantenedorIds = [], ?string $obs = null): OrdemServico
    {
        $this->exigirStatus($ss->status, ['pendente'], 'Esta solicitação já foi analisada.');

        $proprio = AcessoOs::mantenedorDo($usuario);
        $mantenedorIds = array_values(array_unique(array_map('intval', array_filter($mantenedorIds))));
        if ($proprio) {
            $mantenedorIds = array_values(array_unique([$proprio->id, ...$mantenedorIds]));
        }

        return DB::transaction(function () use ($ss, $usuario, $mantenedorIds, $obs) {
            // Corrida (aprovar no portal × assumir no app ao mesmo tempo): relê a SS travada; quem chegar depois recebe
            // a mensagem em vez de erro de chave duplicada.
            $status = SolicitacaoServico::withoutGlobalScopes()->whereKey($ss->id)->lockForUpdate()->value('status');
            if ($status !== 'pendente' || OrdemServico::withoutGlobalScopes()->where('solicitacao_id', $ss->id)->exists()) {
                throw ValidationException::withMessages(['status' => 'Esta solicitação acabou de ser analisada por outra pessoa.']);
            }
            $ss->forceFill(['status' => 'aprovada', 'analisado_por_id' => $usuario->id, 'analisado_em' => now()])->save();
            $os = OrdemServico::create([
                'unidade' => $ss->unidade,
                'solicitacao_id' => $ss->id,
                'tipo' => $ss->tipo,
                'maquina_id' => $ss->maquina_id,
                'ferramenta_id' => $ss->ferramenta_id,
                'item_ti_id' => $ss->item_ti_id,
                'ativo_manutencao_id' => $ss->ativo_manutencao_id,
                'local_id' => $ss->local_id,
                'area_executante_id' => $ss->area_executante_id,
                'centro_custo' => $ss->centro_custo,
                'centro_custo_solicitante' => $ss->centro_custo_solicitante,
                'prioridade' => $ss->prioridade,
                'maquina_parada' => $ss->maquina_parada,
                'risco_integridade' => (bool) $ss->risco_integridade,
                'automatica' => (bool) $ss->automatica,
                'origem_iot' => $ss->origem_iot,
                'titulo' => $ss->titulo,
                'descricao' => $ss->descricao,
                'solicitante_id' => $ss->solicitante_id,
                'aprovado_por_id' => $usuario->id,
                'responsavel_id' => $mantenedorIds[0] ?? null,
                'status' => 'aberta',
                'ordem_producao_id' => $ss->ordem_producao_id,
                'apontamento_estado_id' => $ss->apontamento_estado_id,
            ]);
            $os->atribuirMantenedores($mantenedorIds);
            $nomes = $os->mantenedores()->get()->map->nomeExibicao()->join(', ');
            $this->registrar($os, $ss, 'aprovada', 'pendente', 'aberta', trim(($nomes !== '' ? "Mantenedores: {$nomes}. " : 'Mantenedores: definir depois. ').($obs ?? '')), $usuario);
            // Fotos e vídeos da abertura: entram nas interações da OS (mesmos arquivos) e no histórico.
            if (app(AnexosSolicitacao::class)->levarParaOs($ss, $os) > 0) {
                $this->registrar($os, null, 'anexos', 'aberta', 'aberta', 'Anexos da solicitação nas interações: '
                    .AnexosSolicitacao::resumo($ss->anexos()->get()).'.', $usuario);
            }
            // Componente escolhido na SS (09/12/2026): entra no quadro "Componentes" da OS (prioridade da SS, sem prazo,
            // 0%). A máquina do cadastro do componente não muda.
            if ($ss->componente_id && ($componente = ComponenteManutencao::withoutGlobalScopes()->find($ss->componente_id))) {
                $co = ComponenteOs::create(['ordem_servico_id' => $os->id, 'componente_id' => $componente->id,
                    'prioridade' => isset(ComponenteOs::PRIORIDADES[$ss->prioridade]) ? $ss->prioridade : 'media']);
                $this->registrar($os, null, 'componente', 'aberta', 'aberta', "Incluído pela SS: {$componente->rotulo()} — prioridade "
                    .mb_strtolower($co->rotuloPrioridade()).', 0%, sem prazo.', $usuario);
            }

            return $os;
        });
    }

    public function rejeitar(SolicitacaoServico $ss, Usuario $usuario, string $motivo): void
    {
        $this->exigirStatus($ss->status, ['pendente'], 'Esta solicitação já foi analisada.');
        $ss->forceFill(['status' => 'rejeitada', 'analisado_por_id' => $usuario->id, 'analisado_em' => now(), 'motivo_rejeicao' => $motivo])->save();
        $this->registrar(null, $ss, 'rejeitada', 'pendente', 'rejeitada', $motivo, $usuario);
    }

    public function cancelarSolicitacao(SolicitacaoServico $ss, Usuario $usuario, ?string $obs = null): void
    {
        $this->exigirStatus($ss->status, ['pendente'], 'Só dá para cancelar uma solicitação que ainda não foi analisada.');
        $ss->forceFill(['status' => 'cancelada'])->save();
        $this->registrar(null, $ss, 'cancelada', 'pendente', 'cancelada', $obs, $usuario);
    }

    /** Ações possíveis no status atual da OS. @return array<string, string> acao => rótulo */
    public static function acoesPossiveis(OrdemServico $os): array
    {
        $acoes = [];
        foreach (self::ACOES as $acao => [$de, , $rotulo]) {
            // "Iniciar" não é botão: a OS entra em atendimento sozinha no primeiro apontamento de horas.
            if ($acao !== 'iniciar' && in_array($os->status, $de, true)) {
                $acoes[$acao] = $rotulo;
            }
        }

        return $acoes;
    }

    /**
     * $concluidaEm (só "concluir"; pedido do usuário em 21/12/2026, campo "Data/hora da conclusão" do portal e do app):
     * a data da conclusão escolhida (padrão da tela = agora); nunca no futuro, nem antes da abertura da OS ou do fim do
     * último apontamento (`conferirDataConclusao`). Null (cronômetro, apps antigos) = como antes: fim do último
     * apontamento ou agora. O histórico registra quem concluiu, a data informada e quando lançou.
     */
    public function executarAcao(OrdemServico $os, string $acao, Usuario $usuario, ?string $obs = null, ?\DateTimeInterface $concluidaEm = null): void
    {
        if (! isset(self::ACOES[$acao])) {
            throw ValidationException::withMessages(['acao' => 'Ação desconhecida.']);
        }
        [$de, $para] = self::ACOES[$acao];
        if ($acao === 'reabrir' && $os->status === 'encerrada') {
            throw ValidationException::withMessages(['acao' => 'Esta OS já foi avaliada pelo solicitante e está encerrada: não pode ser reaberta. Se o problema voltou, abra uma nova solicitação.']);
        }
        $this->exigirStatus($os->status, $de, 'Esta ação não vale para uma OS '.mb_strtolower(OrdemServico::STATUS[$os->status] ?? $os->status).'.');
        // Toda OS concluída tem de ter a área executante que atendeu (cronômetro, app ou botão da tela).
        if ($acao === 'concluir' && ! $os->area_executante_id) {
            throw ValidationException::withMessages(['area_executante_id' => 'Informe a área executante que atendeu para concluir a OS.']);
        }
        if ($acao === 'cancelar' && trim((string) $obs) === '') {
            throw ValidationException::withMessages(['observacao' => 'Informe o motivo do cancelamento.']);
        }
        // Concluir só com o checklist (preventiva) todo respondido.
        if ($acao === 'concluir' && ($faltam = $os->checklist()->whereNull('resposta')->count()) > 0) {
            throw ValidationException::withMessages(['checklist' => "Responda os {$faltam} itens do checklist antes de concluir a OS."]);
        }
        // Concluir só sem apontamento aberto e com todo mantenedor da OS tendo apontado (03/12/2026).
        if ($acao === 'concluir') {
            $this->exigirPodeConcluir($os);
            if ($concluidaEm !== null) {
                $concluidaEm = self::conferirDataConclusao($os, $concluidaEm);
            }
        }

        DB::transaction(function () use ($os, $acao, $para, $usuario, $obs, $concluidaEm) {
            $anterior = $os->status;
            $dados = ['status' => $para];
            if ($para === 'em_execucao' && $os->iniciada_em === null) {
                $dados['iniciada_em'] = now();
            }
            if (in_array($acao, ['concluir', 'cancelar'], true)) {
                // Cancelar encerra os cronômetros ainda rodando (cada um com a descrição dele), senão o mantenedor ficaria
                // preso a um apontamento aberto numa OS fechada. Concluir já exige nenhum aberto (exigirPodeConcluir).
                foreach ($os->apontamentos()->whereNull('fim')->get() as $ap) {
                    $this->encerrarApontamento($ap, $ap->descricao ?: ($acao === 'cancelar' ? 'Encerrado no cancelamento da OS.' : 'Encerrado na conclusão da OS.'));
                }
            }
            if ($acao === 'cancelar') {
                // Itens do estoque de consumíveis usados na OS voltam para o estoque (histórico do produto).
                app(EstoqueOrdemServico::class)->devolverTudo($os, $usuario);
            }
            if ($acao === 'concluir') {
                $ultimo = $os->apontamentos()->max('fim');
                $dados['concluida_em'] = $concluidaEm ?? $ultimo ?? now();
                if ($obs !== null && trim($obs) !== '' && trim((string) $os->solucao) === '') {
                    $dados['solucao'] = mb_substr($obs, 0, 2000);
                }
            }
            if ($acao === 'cancelar') {
                $dados['cancelamento_motivo'] = mb_substr((string) $obs, 0, 500);
            }
            if ($acao === 'reabrir') {
                $dados += ['concluida_em' => null, 'aceite_por_id' => null, 'aceite_em' => null, 'avaliacao' => null];
            }
            $os->forceFill($dados)->save();
            if ($acao === 'concluir' && $concluidaEm !== null) {
                $fuso = config('oee.fuso_exibicao');
                $obs = trim(($obs ?? '').' (Concluída por '.$usuario->nome.'; conclusão informada: '
                    .CarbonImmutable::instance($concluidaEm)->setTimezone($fuso)->format('d/m/Y H:i')
                    .'; lançada em '.now($fuso)->format('d/m/Y H:i').'.)');
            }
            $this->registrar($os, null, $acao, $anterior, $para, $obs, $usuario);
        });
    }

    /**
     * Confere a "Data/hora da conclusão" (21/12/2026): não no futuro (1 min de folga para o relógio), não antes da
     * abertura da OS nem do fim do último apontamento. Devolve a data em UTC, sem segundos.
     */
    public static function conferirDataConclusao(OrdemServico $os, \DateTimeInterface $quando): CarbonImmutable
    {
        $fuso = config('oee.fuso_exibicao');
        $data = CarbonImmutable::instance($quando)->utc()->startOfMinute();
        $mostrar = fn ($d) => CarbonImmutable::instance($d)->setTimezone($fuso)->format('d/m/Y H:i');
        if ($data->greaterThan(now()->addMinute())) {
            throw ValidationException::withMessages(['concluida_em' => 'A data/hora da conclusão não pode ser no futuro.']);
        }
        $abertura = $os->criado_em ? CarbonImmutable::instance($os->criado_em)->startOfMinute() : null;
        if ($abertura && $data->lessThan($abertura)) {
            throw ValidationException::withMessages(['concluida_em' => 'A data/hora da conclusão não pode ser antes da abertura da OS ('.$mostrar($os->criado_em).').']);
        }
        $ultimo = $os->apontamentos()->max('fim');
        if ($ultimo && $data->lessThan(CarbonImmutable::parse($ultimo, 'UTC')->startOfMinute())) {
            throw ValidationException::withMessages(['concluida_em' => 'A data/hora da conclusão não pode ser antes do fim do último apontamento ('.$mostrar(CarbonImmutable::parse($ultimo, 'UTC')).').']);
        }

        return $data;
    }

    /**
     * O solicitante respondeu na conversa (interação) da OS que está "Aguardando solicitante" (09/12/2026): a OS volta
     * sozinha para "Em execução", com o histórico dizendo por quê; os mantenedores da OS veem o aviso no sino
     * (NotificacoesUsuario). Mensagem de outra pessoa, ou com a OS em outra situação, não muda nada. Devolve se voltou.
     */
    public function respostaDoSolicitante(OrdemServico $os, Usuario $autor): bool
    {
        if ($os->status !== 'aguard_solicitante' || $os->solicitante_id === null || (int) $os->solicitante_id !== (int) $autor->id) {
            return false;
        }
        $os->forceFill(['status' => 'em_execucao'])->save();
        $this->registrar($os, null, 'retomada_solicitante', 'aguard_solicitante', 'em_execucao',
            $autor->nome.' respondeu na conversa da OS: ela voltou sozinha para "Em execução".', $autor);

        return true;
    }

    /**
     * Avaliação do solicitante quando a OS é concluída (vale como a assinatura eletrônica dele):
     * Excelente ou Boa → OS encerrada; Ruim → a OS volta para execução e o motivo é obrigatório. Tudo vai para o histórico.
     * `$origem` = 'teams' quando veio do link da mensagem do Teams (Gatilhos Teams SS): só acrescenta "pelo Teams".
     */
    public function avaliar(OrdemServico $os, Usuario $usuario, string $avaliacao, ?string $obs = null, ?string $origem = null): void
    {
        $this->exigirStatus($os->status, ['concluida'], 'Só dá para avaliar uma OS concluída.');
        if (! isset(OrdemServico::AVALIACOES[$avaliacao])) {
            throw ValidationException::withMessages(['avaliacao' => 'Escolha Excelente, Boa ou Ruim.']);
        }
        $obs = trim((string) $obs) !== '' ? mb_substr(trim($obs), 0, 500) : null;
        if ($avaliacao === 'ruim' && $obs === null) {
            throw ValidationException::withMessages(['observacao' => 'Na avaliação Ruim, conte o motivo: a OS volta para a manutenção.']);
        }
        $rotulo = OrdemServico::AVALIACOES[$avaliacao].($origem === 'teams' ? ' (pelo Teams)' : '');

        DB::transaction(function () use ($os, $usuario, $avaliacao, $obs, $rotulo) {
            $dados = ['avaliacao' => $avaliacao, 'aceite_por_id' => $usuario->id, 'aceite_em' => now(), 'aceite_observacao' => $obs];
            if ($avaliacao === 'ruim') {
                $os->forceFill($dados + ['status' => 'em_execucao', 'concluida_em' => null])->save();
                $this->registrar($os, null, 'avaliada_ruim', 'concluida', 'em_execucao', "Avaliação: {$rotulo}. Motivo: {$obs}", $usuario);
            } else {
                $os->forceFill($dados + ['status' => 'encerrada'])->save();
                $this->registrar($os, null, 'avaliada', 'concluida', 'encerrada', "Avaliação: {$rotulo}.".($obs ? " {$obs}" : ''), $usuario);
            }
        });
    }

    /** Começa a contar as horas do mantenedor na OS (um apontamento aberto por mantenedor). */
    public function iniciarApontamento(OrdemServico $os, Mantenedor $mantenedor, Usuario $usuario, ?int $ordemComponenteId = null, ?int $ferrLoteId = null): ApontamentoHoras
    {
        if (in_array($os->status, ['concluida', 'encerrada', 'cancelada'], true)) {
            throw ValidationException::withMessages(['os' => 'Esta OS não está em aberto.']);
        }
        $aberto = ApontamentoHoras::where('mantenedor_id', $mantenedor->id)->whereNull('fim')->first();
        if ($aberto) {
            throw ValidationException::withMessages(['os' => "{$mantenedor->nome} já está com um apontamento rodando na OS ".str_pad((string) $aberto->ordem_servico_id, 6, '0', STR_PAD_LEFT).'. Encerre antes de começar outro.']);
        }

        return DB::transaction(function () use ($os, $mantenedor, $usuario, $ordemComponenteId, $ferrLoteId) {
            // Componente da OS (Ferramentaria, 17/12/2026: START do painel / Apontar horas): as horas ficam no componente e
            // no lote de peças em que a pessoa trabalha.
            $ap = ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $mantenedor->id, 'inicio' => now()->startOfMinute(),
                'ordem_componente_id' => $ordemComponenteId, 'ferr_lote_id' => $ferrLoteId]);
            if ($os->status === 'aberta') {
                $this->executarAcao($os, 'iniciar', $usuario, 'Início do apontamento de horas');
            }
            $os->incluirMantenedor($mantenedor->id);
            // Lote de peças da Ferramentaria (18/12/2026): o START passa o lote para Andamento.
            if ($ferrLoteId) {
                app(LotesFerramentaria::class)->aoIniciarApontamento($ferrLoteId, $usuario);
            }

            return $ap;
        });
    }

    /**
     * Encerra o apontamento (agora), separa normal × extra pela jornada e grava a descrição do serviço. Cronômetro
     * esquecido: no máximo config('oee.cronometro_max_horas') horas (padrão 12) — o resto precisa ser lançado à mão.
     */
    public function encerrarApontamento(ApontamentoHoras $ap, ?string $descricao = null): void
    {
        $fim = now()->startOfMinute();
        if ($fim < $ap->inicio) {
            $fim = $ap->inicio;
        }
        $maximo = max(1, (int) config('oee.cronometro_max_horas', 12));
        if ($ap->inicio->copy()->addHours($maximo)->lt($fim)) {
            $fim = $ap->inicio->copy()->addHours($maximo);
            $descricao = trim(($descricao ?? $ap->descricao ?? '').' [cronômetro encerrado no limite de '.$maximo.' h: lance o restante à mão, se houver]');
        }
        $this->gravarApontamento($ap, $ap->inicio, $fim, $descricao ?? $ap->descricao);
    }

    /**
     * "Lançar horas manualmente" — regra ÚNICA do portal e do app: confere o período, grava (normal × extra pela
     * jornada do mantenedor, ou os minutos informados) e, se forem as primeiras horas, a OS entra em atendimento.
     * "Lançado por" = quem está logado (Auditavel). Quem pode lançar (quem aprova OS da área) o chamador confere.
     */
    public function lancarHoras(OrdemServico $os, Mantenedor $mantenedor, \DateTimeInterface $inicio, \DateTimeInterface $fim, ?string $descricao,
        ?int $normais, ?int $extras, Usuario $usuario): ApontamentoHoras
    {
        AcessoOs::exigirAberta($os);
        self::conferirPeriodo($inicio, $fim, $normais, $extras);
        $manual = $normais !== null && $extras !== null;
        $ap = new ApontamentoHoras(['ordem_servico_id' => $os->id, 'mantenedor_id' => $mantenedor->id]);
        $ap->setRelation('mantenedor', $mantenedor);
        DB::transaction(function () use ($ap, $os, $inicio, $fim, $descricao, $manual, $normais, $extras, $usuario) {
            $this->gravarApontamento($ap, $inicio, $fim, $descricao, $manual ? $normais : null, $manual ? $extras : null);
            if ($os->status === 'aberta') {
                $this->executarAcao($os, 'iniciar', $usuario, 'Primeiras horas lançadas');
            }
        });
        $fuso = config('oee.fuso_exibicao');
        $this->registrar($os, null, 'horas_lancadas', $os->status, $os->status, "{$mantenedor->nome}: "
            .$ap->inicio->copy()->setTimezone($fuso)->format('d/m H:i').' a '.$ap->fim->copy()->setTimezone($fuso)->format('d/m H:i'), $usuario);

        return $ap;
    }

    /** Período de um lançamento à mão: fim depois do início, até 24 h, e normais + extras = a duração. */
    public static function conferirPeriodo(\DateTimeInterface $inicio, \DateTimeInterface $fim, ?int $normais, ?int $extras): void
    {
        if ($fim <= $inicio) {
            throw ValidationException::withMessages(['fim' => 'O fim precisa ser depois do início.']);
        }
        if ($fim->getTimestamp() - $inicio->getTimestamp() > 24 * 3600) {
            throw ValidationException::withMessages(['fim' => 'Um apontamento não pode passar de 24 horas. Lance em partes.']);
        }
        // Minutos à mão (normal × extra): a soma tem de bater com a duração (fim − início), para não inflar as extras.
        if ($normais !== null && $extras !== null) {
            $duracao = (int) round(($fim->getTimestamp() - $inicio->getTimestamp()) / 60);
            if (abs($normais + $extras - $duracao) > 1) {
                throw ValidationException::withMessages(['minutos_extras' => "Normais + extras precisam somar a duração do apontamento ({$duracao} min)."]);
            }
        }
    }

    /** Grava início/fim (e calcula os minutos pela jornada, se não vierem informados) e atualiza o total da OS. */
    public function gravarApontamento(ApontamentoHoras $ap, $inicio, $fim, ?string $descricao, ?int $normais = null, ?int $extras = null): void
    {
        $ap->inicio = $inicio;
        $ap->fim = $fim;
        $ap->descricao = $descricao;
        if ($fim !== null) {
            if ($normais === null || $extras === null) {
                $mantenedor = $ap->mantenedor ?? Mantenedor::withoutGlobalScopes()->find($ap->mantenedor_id);
                ['normais' => $normais, 'extras' => $extras] = HorasManutencao::de($mantenedor)->dividir($ap->inicio, $ap->fim);
            }
            $ap->minutos_normais = $normais;
            $ap->minutos_extras = $extras;
        } else {
            $ap->minutos_normais = null;
            $ap->minutos_extras = null;
        }
        $ap->save();
        $this->recalcularTotal($ap->ordem_servico_id);
    }

    public function recalcularTotal(int $osId): void
    {
        $total = (int) ApontamentoHoras::where('ordem_servico_id', $osId)->whereNotNull('fim')
            ->sum(DB::raw('COALESCE(minutos_normais, 0) + COALESCE(minutos_extras, 0)'));
        OrdemServico::whereKey($osId)->update(['total_minutos' => $total]);
    }

    private function exigirStatus(string $atual, array $permitidos, string $mensagem): void
    {
        if (! in_array($atual, $permitidos, true)) {
            throw ValidationException::withMessages(['status' => $mensagem]);
        }
    }
}
