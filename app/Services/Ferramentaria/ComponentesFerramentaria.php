<?php

namespace App\Services\Ferramentaria;

use App\Models\Ferramentaria\ComponenteEtapa;
use App\Models\Ferramentaria\ComponenteFerramentaria;
use App\Models\Ferramentaria\EtapaFerramentaria;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\ComponenteManutencao;
use App\Models\Manutencao\ComponenteOs;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Usuario;
use App\Services\Manutencao\AnexosSolicitacao;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Support\AcessoOs;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Regra ÚNICA dos componentes das SS/OS da Ferramentaria (pedido do usuário em 17/12/2026, prévia aprovada):
 * - 1ª aprovação (Gestor de Projetos): componentes do cadastro (unidade Ferramentaria), imagem (1, até 20 MB),
 *   quantidade e prioridade 1–50 ÚNICA entre os "em uso" (SS em aprovação ou OS em aberto). Escolher uma prioridade em
 *   uso coloca o novo nela e desce 1 o que estava nela e os SEGUIDOS até a primeira livre (sem repetir número, numa
 *   transação com trava); sem posição livre até 50 = recusa. OS finalizada/cancelada libera a posição (ninguém sobe).
 * - 2ª aprovação (Gestor da Ferramentaria): etapas ATIVAS de cada componente (uma ou mais, na ordem do cadastro); vira OS
 *   e cada componente começa na 1ª etapa marcada, estado "Andamento".
 * - Na OS: estado (Andamento/Parado), etapa atual (manual entre as marcadas; pular não conclui), prioridade e "Concluir
 *   etapa" (só sem ninguém apontando no componente; avança para a próxima marcada ainda não concluída). Status = X de Y.
 * Toda mudança vai para o histórico da SS/OS (quem, quando, de → para). O componente da OS (`os_ordem_componentes`)
 * acompanha o % e fica "concluído" com todas as etapas: a regra de concluir a OS (todos em 100%) continua a mesma.
 */
class ComponentesFerramentaria
{
    /** Imagem do componente: até 20 MB. */
    public const IMAGEM_MAX_KB = 20480;

    public const PASTA = 'ferramentaria/componentes';

    public function __construct(private readonly FluxoOrdemServico $fluxo) {}

    /**
     * Prioridades ocupadas agora: número => componente (com a OS/SS). $ignorar = ids que não contam (o próprio item).
     *
     * @return array<int, ComponenteFerramentaria>
     */
    public function ocupadas(array $ignorar = []): array
    {
        return ComponenteFerramentaria::emUso()->with(['componente', 'solicitacao', 'ordemServico'])
            ->when($ignorar, fn ($q) => $q->whereNotIn('id', $ignorar))
            ->orderBy('prioridade')->orderBy('id')->get()
            ->keyBy(fn ($c) => (int) $c->prioridade)->all();
    }

    /** Lista 1..50 para a tela: [numero => null (livre) | "OS 000512 · Macho postiço"]. @return array<int, ?string> */
    public function listaPrioridades(array $ignorar = []): array
    {
        $ocupadas = $this->ocupadas($ignorar);
        $lista = [];
        for ($n = 1; $n <= ComponenteFerramentaria::PRIORIDADE_MAX; $n++) {
            $c = $ocupadas[$n] ?? null;
            $lista[$n] = $c ? ($c->ordemServico?->numeroFormatado() ?? $c->solicitacao?->numeroFormatado()).' · '.$c->nome() : null;
        }

        return $lista;
    }

    /**
     * 1ª aprovação: grava os componentes (com as prioridades, empurrando os seguintes) e passa a SS para o Gestor da
     * Ferramentaria. $linhas = [['componente_id', 'quantidade', 'prioridade', 'imagem' => ?UploadedFile], …].
     */
    public function aprovarProjetos(SolicitacaoServico $ss, array $linhas, Usuario $usuario): void
    {
        if (! $ss->ehAprovacaoFerramentaria() || $ss->status !== 'pendente' || $ss->aguardaFerramentaria()) {
            throw ValidationException::withMessages(['status' => 'Esta SS não está aguardando a aprovação de Projetos.']);
        }
        $linhas = $this->conferirLinhas($linhas);
        $gravados = [];
        try {
            $this->comTrava(function () use ($ss, $linhas, $usuario, &$gravados) {
                $nivel = SolicitacaoServico::withoutGlobalScopes()->whereKey($ss->id)->lockForUpdate()->first(['status', 'aprovacao_nivel']);
                if ($nivel?->status !== 'pendente' || (int) $nivel->aprovacao_nivel === 2) {
                    throw ValidationException::withMessages(['status' => 'Esta SS acabou de ser aprovada por outra pessoa.']);
                }
                $resumo = [];
                foreach ($linhas as $linha) {
                    $item = new ComponenteFerramentaria(['solicitacao_id' => $ss->id, 'componente_id' => $linha['componente']->id,
                        'quantidade' => $linha['quantidade'], 'prioridade' => 0]);
                    if ($linha['imagem']) {
                        [$caminho, $nome, $mime] = $this->gravarImagem($ss, $linha['imagem']);
                        $gravados[] = $caminho;
                        $item->fill(['imagem_caminho' => $caminho, 'imagem_nome' => $nome, 'imagem_mime' => $mime]);
                    }
                    $item->save();
                    $this->colocar($item, $linha['prioridade'], $usuario, $ss->numeroFormatado());
                    $resumo[] = $linha['componente']->descricao." (prioridade {$linha['prioridade']}, {$linha['quantidade']} peça(s))";
                }
                $ss->forceFill(['aprovacao_nivel' => 2, 'aprovado_projetos_por_id' => $usuario->id, 'aprovado_projetos_em' => now()])->save();
                $this->fluxo->registrar(null, $ss, 'aprovada_projetos', 'pendente', 'pendente',
                    '1ª aprovação (Gestor de Projetos): '.implode('; ', $resumo).'. Aguardando a aprovação da Ferramentaria.', $usuario);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($gravados); // não deixa arquivo solto se o banco falhar

            throw $e;
        }
    }

    /**
     * 2ª aprovação: etapas de cada componente ($etapas = [componente_id => [etapa_id, …]]), gera a OS (FluxoOrdemServico),
     * liga cada componente à OS e ao componente da OS e o põe na 1ª etapa marcada.
     *
     * @param  list<int>  $mantenedorIds
     */
    public function aprovarFerramentaria(SolicitacaoServico $ss, array $etapas, Usuario $usuario, array $mantenedorIds = [], ?string $obs = null): OrdemServico
    {
        if (! $ss->aguardaFerramentaria()) {
            throw ValidationException::withMessages(['status' => 'Esta SS não está aguardando a aprovação da Ferramentaria.']);
        }
        $itens = $ss->componentesFerramentaria()->with('componente')->get();
        if ($itens->isEmpty()) {
            throw ValidationException::withMessages(['etapas' => 'Esta SS não tem componentes (1ª aprovação).']);
        }
        $ativas = EtapaFerramentaria::withoutGlobalScopes()->ativas()->naOrdem()->get();
        $porItem = [];
        foreach ($itens as $item) {
            $marcadas = array_map('intval', (array) ($etapas[$item->id] ?? []));
            $escolhidas = $ativas->filter(fn ($e) => in_array((int) $e->id, $marcadas, true))->values();
            if ($escolhidas->isEmpty()) {
                throw ValidationException::withMessages(["etapas.{$item->id}" => 'Marque ao menos uma etapa para o componente '.$item->nome().'.']);
            }
            $porItem[$item->id] = $escolhidas;
        }

        return DB::transaction(function () use ($ss, $itens, $porItem, $usuario, $mantenedorIds, $obs) {
            $os = $this->fluxo->aprovar($ss, $usuario, $mantenedorIds, $obs);
            $os->forceFill(['ferramenta_molde_id' => $ss->ferramenta_molde_id, 'prazo_entrega' => $ss->prazo_entrega])->save();
            $roteiros = [];
            foreach ($itens as $item) {
                $co = ComponenteOs::create(['ordem_servico_id' => $os->id, 'componente_id' => $item->componente_id, 'prioridade' => 'media']);
                foreach ($porItem[$item->id] as $i => $etapa) {
                    ComponenteEtapa::create(['ferr_componente_id' => $item->id, 'etapa_id' => $etapa->id, 'ordem' => $i + 1]);
                }
                $item->forceFill(['ordem_servico_id' => $os->id, 'ordem_componente_id' => $co->id, 'etapa_atual_id' => $porItem[$item->id]->first()->id,
                    'estado' => 'andamento'])->save();
                $roteiros[] = $item->nome().': '.$porItem[$item->id]->pluck('nome')->join(' → ');
            }
            $this->fluxo->registrar($os, null, 'aprovada_ferramentaria', 'aberta', 'aberta',
                '2ª aprovação (Gestor da Ferramentaria). Etapas — '.implode('; ', $roteiros).'.', $usuario);

            return $os;
        });
    }

    /** Estado Andamento/Parado (mantenedor da OS). */
    public function mudarEstado(ComponenteFerramentaria $item, string $estado, Usuario $usuario): void
    {
        if (! isset(ComponenteFerramentaria::ESTADOS[$estado])) {
            throw ValidationException::withMessages(['estado' => 'Escolha Andamento ou Parado.']);
        }
        $this->exigirOsAberta($item);
        if ($item->estado === $estado) {
            return;
        }
        $de = $item->rotuloEstado();
        $item->forceFill(['estado' => $estado])->save();
        $this->registrarItem($item, 'componente_estado', "{$item->nome()}: estado {$de} → {$item->rotuloEstado()}.", $usuario);
    }

    /** Etapa atual manual, entre as marcadas (pular não conclui a etapa: ela continua contando no Y). */
    public function mudarEtapaAtual(ComponenteFerramentaria $item, int $etapaId, Usuario $usuario): void
    {
        $this->exigirOsAberta($item);
        $item->loadMissing('etapas.etapa', 'etapaAtual');
        $nova = $item->etapas->first(fn ($e) => (int) $e->etapa_id === $etapaId);
        if (! $nova) {
            throw ValidationException::withMessages(['etapa_atual_id' => 'Escolha uma das etapas marcadas do componente.']);
        }
        if ((int) $item->etapa_atual_id === $etapaId) {
            return;
        }
        $de = $item->etapaAtual?->nome ?? '—';
        $item->forceFill(['etapa_atual_id' => $etapaId])->save();
        $this->registrarItem($item, 'componente_etapa', "{$item->nome()}: etapa atual {$de} → {$nova->etapa?->nome}.", $usuario);
    }

    /** Prioridade nova (mesma regra de empurrar da 1ª aprovação). */
    public function mudarPrioridade(ComponenteFerramentaria $item, int $prioridade, Usuario $usuario): void
    {
        $this->exigirOsAberta($item);
        if ($prioridade < 1 || $prioridade > ComponenteFerramentaria::PRIORIDADE_MAX) {
            throw ValidationException::withMessages(['prioridade' => 'A prioridade vai de 1 a '.ComponenteFerramentaria::PRIORIDADE_MAX.'.']);
        }
        if ((int) $item->prioridade === $prioridade) {
            return;
        }
        $this->comTrava(fn () => $this->colocar($item, $prioridade, $usuario, $item->ordemServico?->numeroFormatado() ?? ''));
    }

    /**
     * "Concluir etapa": só quando NINGUÉM está apontando no componente (o apontamento de quem conclui o chamador encerra
     * antes); marca a etapa atual como concluída e passa para a próxima marcada ainda não concluída. A última = 100%.
     */
    public function concluirEtapa(ComponenteFerramentaria $item, Usuario $usuario): void
    {
        $this->exigirOsAberta($item);
        $item->load('etapas.etapa');
        $abertos = ApontamentoHoras::where('ordem_componente_id', $item->ordem_componente_id)->whereNull('fim')
            ->with(['mantenedor' => fn ($q) => $q->withoutGlobalScopes()])->get();
        if ($item->ordem_componente_id && $abertos->isNotEmpty()) {
            throw ValidationException::withMessages(['concluir_etapa' => $abertos->map(fn ($a) => $a->mantenedor?->nomeExibicao() ?? 'Um mantenedor')->join(', ')
                .' ainda está apontando em '.$item->nome().': a etapa só é concluída quando ninguém mais estiver apontando.']);
        }
        $atual = $item->etapas->first(fn ($e) => (int) $e->etapa_id === (int) $item->etapa_atual_id);
        if (! $atual || $atual->concluida_em) {
            throw ValidationException::withMessages(['concluir_etapa' => 'A etapa atual já foi concluída. Escolha a etapa em "Etapa atual".']);
        }
        DB::transaction(function () use ($item, $atual, $usuario) {
            $atual->forceFill(['concluida_em' => now(), 'concluida_por_id' => $usuario->id])->save();
            $item->load('etapas.etapa');
            // Próxima marcada ainda não concluída: primeiro as depois da atual, depois as que ficaram para trás (puladas).
            $pendentes = $item->etapas->whereNull('concluida_em');
            $proxima = $pendentes->first(fn ($e) => $e->ordem > $atual->ordem) ?? $pendentes->first();
            $item->forceFill(['etapa_atual_id' => $proxima?->etapa_id ?? $item->etapa_atual_id, 'concluido_em' => $proxima ? null : now()])->save();
            $this->registrarItem($item, 'componente_etapa', "{$item->nome()}: etapa concluída {$atual->etapa?->nome}"
                .($proxima ? " → {$proxima->etapa?->nome}" : ' — todas as etapas concluídas').' ('.$item->etapasConcluidas().' de '.$item->totalEtapas().').', $usuario);
            $this->sincronizarComponenteOs($item);
        });
    }

    /** O componente da OS acompanha o % das etapas (100% = concluído, a regra de concluir a OS continua a mesma). */
    public function sincronizarComponenteOs(ComponenteFerramentaria $item): void
    {
        $co = $item->ordem_componente_id ? ComponenteOs::find($item->ordem_componente_id) : null;
        if (! $co || $co->situacao === 'cancelado') {
            return;
        }
        $pct = $item->percentual();
        $co->forceFill(['percentual' => $pct, 'situacao' => $pct >= 100 ? 'concluido' : 'andamento', 'concluido_em' => $pct >= 100 ? now() : null])->save();
    }

    /** Quem mexe nos controles do componente: quem executa a OS. Prioridade: só os Gestores (de Projetos ou da Ferramentaria). */
    public static function podeMexer(Usuario $u, ComponenteFerramentaria $item): bool
    {
        return $item->ordemServico && $item->ordemServico->estaAberta() && AcessoOs::podeExecutar($u, $item->ordemServico);
    }

    public static function podeMudarPrioridade(Usuario $u, ComponenteFerramentaria $item): bool
    {
        return $item->ordemServico && $item->ordemServico->estaAberta() && AcessoOs::ehGestorFerramentaria($u);
    }

    /** Componentes da OS com tudo o que as telas mostram. */
    public static function daOs(OrdemServico $os): Collection
    {
        return $os->componentesFerramentaria()->with(['componente', 'etapas.etapa', 'etapaAtual'])->get();
    }

    /**
     * Coloca o item na prioridade $n: se ocupada, desce 1 o que está nela e os SEGUIDOS até a primeira livre. Chamar
     * dentro de comTrava(). Cada componente que desceu ganha uma linha no histórico da OS/SS dele.
     */
    private function colocar(ComponenteFerramentaria $item, int $n, Usuario $usuario, string $origem): void
    {
        $ocupadas = $this->ocupadas([$item->id]);
        $fim = $n;
        while (isset($ocupadas[$fim])) {
            $fim++;
        }
        if ($fim > ComponenteFerramentaria::PRIORIDADE_MAX) {
            throw ValidationException::withMessages(['prioridade' => "Não há prioridade livre a partir da {$n} (até ".ComponenteFerramentaria::PRIORIDADE_MAX.'): escolha outra.']);
        }
        for ($p = $fim - 1; $p >= $n; $p--) {
            $desce = $ocupadas[$p];
            $desce->forceFill(['prioridade' => $p + 1])->save();
            $this->registrarItem($desce, 'componente_prioridade', "{$desce->nome()}: prioridade {$p} → ".($p + 1)." (desceu pela {$origem}).", $usuario);
        }
        $anterior = (int) $item->prioridade;
        $item->forceFill(['prioridade' => $n])->save();
        if ($anterior > 0) {
            $this->registrarItem($item, 'componente_prioridade', "{$item->nome()}: prioridade {$anterior} → {$n}.", $usuario);
        }
    }

    /** Trava única das prioridades (portal inteiro) + transação: dois aprovadores ao mesmo tempo não repetem número. */
    private function comTrava(callable $fazer): mixed
    {
        return Cache::lock('ferr-prioridades', 30)->block(10, fn () => DB::transaction($fazer));
    }

    private function registrarItem(ComponenteFerramentaria $item, string $acao, string $texto, Usuario $usuario): void
    {
        $os = $item->ordem_servico_id ? OrdemServico::withoutGlobalScopes()->find($item->ordem_servico_id) : null;
        $ss = $os ? null : SolicitacaoServico::withoutGlobalScopes()->find($item->solicitacao_id);
        $status = $os?->status ?? $ss?->status;
        $this->fluxo->registrar($os, $ss, $acao, $status, $status, $texto, $usuario);
    }

    private function exigirOsAberta(ComponenteFerramentaria $item): void
    {
        $item->loadMissing('ordemServico');
        if (! $item->ordemServico) {
            throw ValidationException::withMessages(['componente' => 'O componente ainda não está numa OS (falta a aprovação da Ferramentaria).']);
        }
        AcessoOs::exigirAberta($item->ordemServico);
    }

    /**
     * Confere as linhas da 1ª aprovação: componente ativo da Ferramentaria (ou "Todas"), quantidade ≥ 1, prioridade 1–50
     * sem repetir na mesma SS, imagem só de imagem.
     *
     * @return list<array{componente: ComponenteManutencao, quantidade: int, prioridade: int, imagem: ?UploadedFile}>
     */
    private function conferirLinhas(array $linhas): array
    {
        $saida = [];
        $prioridades = [];
        foreach (array_values($linhas) as $i => $l) {
            $n = $i + 1;
            $componente = ComponenteManutencao::withoutGlobalScopes()->find((int) ($l['componente_id'] ?? 0));
            if (! $componente || ! $componente->ativo || ! in_array($componente->unidade, ['ferramentaria', 'ambos'], true)) {
                throw ValidationException::withMessages(["componentes.{$i}.componente_id" => "Componente {$n}: escolha um componente ativo da Ferramentaria."]);
            }
            $qtd = (int) ($l['quantidade'] ?? 0);
            if ($qtd < 1 || $qtd > 100000) {
                throw ValidationException::withMessages(["componentes.{$i}.quantidade" => "Componente {$n}: informe a quantidade a fabricar."]);
            }
            $p = (int) ($l['prioridade'] ?? 0);
            if ($p < 1 || $p > ComponenteFerramentaria::PRIORIDADE_MAX) {
                throw ValidationException::withMessages(["componentes.{$i}.prioridade" => "Componente {$n}: escolha a prioridade (1 a ".ComponenteFerramentaria::PRIORIDADE_MAX.').']);
            }
            if (in_array($p, $prioridades, true)) {
                throw ValidationException::withMessages(["componentes.{$i}.prioridade" => "Componente {$n}: a prioridade {$p} já foi escolhida para outro componente desta SS."]);
            }
            $prioridades[] = $p;
            $imagem = $l['imagem'] ?? null;
            if ($imagem instanceof UploadedFile) {
                if (! $imagem->isValid() || ! str_starts_with((string) $imagem->getMimeType(), 'image/')) {
                    throw ValidationException::withMessages(["componentes.{$i}.imagem" => "Componente {$n}: a imagem precisa ser uma foto (JPG, PNG…)."]);
                }
                if ($imagem->getSize() > self::IMAGEM_MAX_KB * 1024) {
                    throw ValidationException::withMessages(["componentes.{$i}.imagem" => "Componente {$n}: a imagem passa de 20 MB."]);
                }
            } else {
                $imagem = null;
            }
            $saida[] = ['componente' => $componente, 'quantidade' => $qtd, 'prioridade' => $p, 'imagem' => $imagem];
        }
        if ($saida === []) {
            throw ValidationException::withMessages(['componentes' => 'Inclua ao menos um componente.']);
        }

        return $saida;
    }

    /** Grava a imagem no disco privado (foto recompactada em JPEG quando fica menor). @return array{0: string, 1: string, 2: string} */
    private function gravarImagem(SolicitacaoServico $ss, UploadedFile $arquivo): array
    {
        $nome = mb_substr($arquivo->getClientOriginalName() ?: 'imagem', 0, 150);
        $jpeg = app(AnexosSolicitacao::class)->compactarImagem($arquivo->getRealPath());
        $pasta = self::PASTA.'/'.$ss->id;
        if ($jpeg !== null) {
            $caminho = $pasta.'/'.bin2hex(random_bytes(12)).'.jpg';
            Storage::disk('local')->put($caminho, $jpeg);

            return [$caminho, preg_replace('/\.[^.]+$/', '', $nome).'.jpg', 'image/jpeg'];
        }
        $ext = strtolower($arquivo->getClientOriginalExtension() ?: $arquivo->extension() ?: 'jpg');
        $caminho = $arquivo->storeAs($pasta, bin2hex(random_bytes(12)).'.'.preg_replace('/[^a-z0-9]/', '', $ext), 'local');

        return [$caminho, $nome, (string) $arquivo->getMimeType()];
    }
}
