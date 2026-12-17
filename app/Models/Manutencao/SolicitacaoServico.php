<?php

namespace App\Models\Manutencao;

use App\Models\ApontamentoEstado;
use App\Models\Concerns\Auditavel;
use App\Models\Ferramenta;
use App\Models\Ferramentaria\ComponenteFerramentaria;
use App\Models\Ferramentaria\FerramentaMolde;
use App\Models\InventarioTi\ItemTi;
use App\Models\Maquina;
use App\Models\OrdemProducao;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Solicitação de Serviço (SS): aberta por qualquer setor, analisada pela manutenção (aprovada vira OS, rejeitada volta
 * ao solicitante com o motivo). Sem o escopo global de unidade: o solicitante sempre vê as próprias (ver
 * visiveisPara()).
 */
class SolicitacaoServico extends Model
{
    use Auditavel;

    public const TIPOS = [
        'corretiva' => 'Corretiva',
        'preventiva' => 'Preventiva',
        'servico_geral' => 'Serviço geral',
    ];

    /**
     * Tipos da Ferramentaria (pedido do usuário em 17/12/2026): só estes três na abertura e nas aprovações de lá. As outras
     * unidades continuam com TIPOS. Regra única do que vale em cada unidade: tiposDaUnidade().
     */
    public const TIPOS_FERRAMENTARIA = [
        'corretiva' => 'Corretiva',
        'troca_formacao' => 'Troca de formação',
        'andamento' => 'Andamento',
    ];

    /** Todos os tipos (rótulos, filtros das listas e relatórios). */
    public const TIPOS_TODOS = self::TIPOS + self::TIPOS_FERRAMENTARIA;

    /** @return array<string, string> */
    public static function tiposDaUnidade(?string $unidade): array
    {
        return $unidade === 'ferramentaria' ? self::TIPOS_FERRAMENTARIA : self::TIPOS;
    }

    /** Prioridades que se escolhem na SS, na OS e nos planos de preventiva. */
    public const PRIORIDADES = [
        'alta' => 'Alta',
        'baixa' => 'Baixa',
    ];

    /** Prioridades antigas: só para exibir o que já foi gravado (não se escolhem mais). */
    public const PRIORIDADES_ANTIGAS = ['urgente' => 'Urgente (antiga)', 'media' => 'Média (antiga)'];

    /** Prioridades que contam como "alta" nos painéis (inclui a antiga "urgente"). */
    public const PRIORIDADES_ALTAS = ['alta', 'urgente'];

    /** Antigas → atuais (ex.: plano de preventiva gravado com "média" gera OS "baixa"). */
    public static function prioridadeAtual(?string $prioridade): string
    {
        return match ($prioridade) {
            'alta', 'urgente' => 'alta',
            default => 'baixa',
        };
    }

    public const STATUS = [
        'pendente' => 'Aguardando análise',
        'aprovada' => 'Aprovada (virou OS)',
        'rejeitada' => 'Rejeitada',
        'cancelada' => 'Cancelada',
    ];

    protected $table = 'solicitacoes_servico';

    protected $fillable = ['titulo', 'unidade', 'solicitante_id', 'tipo', 'maquina_id', 'ferramenta_id', 'ferramenta_molde_id', 'prazo_entrega', 'item_ti_id', 'ativo_manutencao_id', 'componente_id', 'local_id', 'area_executante_id', 'centro_custo',
        'centro_custo_solicitante', 'prioridade', 'maquina_parada', 'descricao', 'status', 'analisado_por_id',
        'analisado_em', 'motivo_rejeicao', 'apontamento_estado_id', 'ordem_producao_id', 'risco_integridade', 'automatica', 'origem_iot'];

    protected $attributes = ['prioridade' => 'baixa', 'maquina_parada' => false, 'status' => 'pendente'];

    protected function casts(): array
    {
        return ['maquina_parada' => 'boolean', 'risco_integridade' => 'boolean', 'automatica' => 'boolean', 'analisado_em' => 'datetime',
            'prazo_entrega' => 'date:Y-m-d', 'aprovacao_nivel' => 'integer', 'aprovado_projetos_em' => 'datetime'];
    }

    /** SS que o usuário enxerga: as da(s) unidade(s) dele e, sempre, as que ele mesmo abriu. */
    public function scopeVisiveisPara(Builder $consulta, Usuario $usuario): void
    {
        $visiveis = $usuario->unidadesVisiveis();
        if ($visiveis === null) {
            return;
        }
        $consulta->where(fn (Builder $q) => $q->whereIn($this->qualifyColumn('unidade'), $visiveis)
            ->orWhere($this->qualifyColumn('solicitante_id'), $usuario->id));
    }

    public static function unidadePara(?AreaExecutante $area, ?Maquina $maquina): string
    {
        return OrdemServico::unidadePara($area, $maquina);
    }

    public function numeroFormatado(): string
    {
        return 'SS '.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function rotuloTipo(): string
    {
        return self::TIPOS_TODOS[$this->tipo] ?? (string) $this->tipo;
    }

    public function rotuloPrioridade(): string
    {
        return self::PRIORIDADES[$this->prioridade] ?? self::PRIORIDADES_ANTIGAS[$this->prioridade] ?? (string) $this->prioridade;
    }

    public function rotuloStatus(): string
    {
        if ($this->ehAprovacaoFerramentaria() && $this->status === 'pendente') {
            return $this->aguardaFerramentaria() ? 'Ag. aprovação da Ferramentaria' : 'Ag. aprovação de Projetos';
        }

        return self::STATUS[$this->status] ?? (string) $this->status;
    }

    /**
     * SS da Ferramentaria: aprovação em 2 níveis (pedido do usuário em 17/12/2026) — 1º o Gestor de Projetos (componentes,
     * quantidade, prioridade), depois o Gestor da Ferramentaria (etapas; gera a OS). O status continua "pendente" nos dois
     * níveis (as regras de cancelar, rejeitar e editar não mudam); `aprovacao_nivel` diz de quem é a vez (vazio = 1).
     */
    public function ehAprovacaoFerramentaria(): bool
    {
        return $this->unidade === 'ferramentaria';
    }

    /** Já passou pela 1ª aprovação e espera o Gestor da Ferramentaria. */
    public function aguardaFerramentaria(): bool
    {
        return $this->ehAprovacaoFerramentaria() && $this->status === 'pendente' && (int) $this->aprovacao_nivel === 2;
    }

    /** Situação abreviada para a lista (04/12/2026). */
    public const STATUS_CURTO = ['pendente' => 'Ag. análise', 'aprovada' => 'Aprovada'];

    /**
     * Situação só da LISTA (14/12/2026): SS aprovada cuja OS já foi concluída ou encerrada. O chip "Aprovada" passa a
     * contar só as aprovadas com a OS ainda em andamento. Não é gravada: vem da situação da OS.
     */
    public const CONCLUIDA_OS = 'concluida_os';

    public const STATUS_OS_CONCLUIDA = ['concluida', 'encerrada'];

    /** Chips da lista na ordem da tela: as situações gravadas com "Concluída (OS)" logo depois de "Aprovada". */
    public static function chipsLista(): array
    {
        $chips = [];
        foreach (self::STATUS as $chave => $rotulo) {
            $chips[$chave] = $rotulo;
            if ($chave === 'aprovada') {
                $chips[self::CONCLUIDA_OS] = 'Concluída (OS)';
            }
        }

        return $chips;
    }

    /** Situação para a lista: "concluida_os" quando a SS foi aprovada e a OS dela já terminou. */
    public function statusLista(): string
    {
        return $this->status === 'aprovada' && in_array($this->ordemServico?->status, self::STATUS_OS_CONCLUIDA, true)
            ? self::CONCLUIDA_OS : (string) $this->status;
    }

    public function rotuloStatusCurto(): string
    {
        if ($this->ehAprovacaoFerramentaria() && $this->status === 'pendente') {
            return $this->rotuloStatus();
        }

        return self::STATUS_CURTO[$this->status] ?? $this->rotuloStatus();
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'solicitante_id');
    }

    /** Ferramenta/molde do chamado (no lugar da máquina; só Manutenção e Ferramentaria). */
    public function ferramenta(): BelongsTo
    {
        return $this->belongsTo(Ferramenta::class, 'ferramenta_id')->withoutGlobalScopes();
    }

    /** Ferramenta / molde do portal (Ferramentaria › Ferramentas / moldes, 17/12/2026). */
    public function ferramentaMolde(): BelongsTo
    {
        return $this->belongsTo(FerramentaMolde::class, 'ferramenta_molde_id')->withoutGlobalScopes();
    }

    /** Componentes da 1ª aprovação da Ferramentaria (por prioridade). */
    public function componentesFerramentaria(): HasMany
    {
        return $this->hasMany(ComponenteFerramentaria::class, 'solicitacao_id')->whereNull('ferr_componentes.excluido_em')->orderBy('prioridade');
    }

    public function aprovadoProjetosPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'aprovado_projetos_por_id');
    }

    /** Ativo não produtivo do chamado (no lugar da máquina; só Manutenção — Ordens de serviço › Ativos). */
    public function ativoManutencao(): BelongsTo
    {
        return $this->belongsTo(AtivoManutencao::class, 'ativo_manutencao_id')->withoutGlobalScopes();
    }

    /** Local (sala, banheiro, escritório…, Ordens de serviço › Locais) onde é o serviço: sozinho ou junto do recurso. */
    public function local(): BelongsTo
    {
        return $this->belongsTo(LocalManutencao::class, 'local_id')->withoutGlobalScopes();
    }

    /** Componente ("submáquina") escolhido na abertura (09/12/2026); na aprovação entra no quadro "Componentes" da OS. */
    public function componente(): BelongsTo
    {
        return $this->belongsTo(ComponenteManutencao::class, 'componente_id')->withoutGlobalScopes();
    }

    /** Item do inventário de TI do chamado (no lugar da máquina; só Tecnologia). */
    public function itemTi(): BelongsTo
    {
        return $this->belongsTo(ItemTi::class, 'item_ti_id')->withoutGlobalScopes();
    }

    public function maquina(): BelongsTo
    {
        return $this->belongsTo(Maquina::class, 'maquina_id')->withoutGlobalScope('unidade');
    }

    public function areaExecutante(): BelongsTo
    {
        return $this->belongsTo(AreaExecutante::class, 'area_executante_id')->withoutGlobalScope('unidade');
    }

    public function analisadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'analisado_por_id');
    }

    public function apontamentoEstado(): BelongsTo
    {
        return $this->belongsTo(ApontamentoEstado::class, 'apontamento_estado_id');
    }

    public function ordemProducao(): BelongsTo
    {
        return $this->belongsTo(OrdemProducao::class, 'ordem_producao_id');
    }

    /** OS gerada na aprovação. */
    public function ordemServico(): HasOne
    {
        return $this->hasOne(OrdemServico::class, 'solicitacao_id');
    }

    public function historico(): HasMany
    {
        return $this->hasMany(HistoricoOs::class, 'solicitacao_id');
    }

    /** Fotos e vídeos anexados na abertura (viram uma interação da OS na aprovação). */
    public function anexos(): HasMany
    {
        return $this->hasMany(AnexoSolicitacao::class, 'solicitacao_id')->orderBy('id');
    }
}
