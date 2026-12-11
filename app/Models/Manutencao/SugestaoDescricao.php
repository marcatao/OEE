<?php

namespace App\Models\Manutencao;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\TemUnidade;
use App\Models\Maquina;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * Banco de sugestões para o TÍTULO da SS (Ordens de serviço › Cadastros › Sugestões de descrição). Sem máquina e sem
 * local = sugestão geral da unidade; com máquina ou local = só quando essa máquina ou esse local é escolhido na SS
 * (pedido do usuário em 10/12/2026). Regra de exibição (portal e app): `escolher()`.
 */
class SugestaoDescricao extends Model
{
    use Auditavel;
    use TemUnidade;

    protected $table = 'os_sugestoes_descricao';

    protected $fillable = ['unidade', 'texto', 'maquina_id', 'local_id', 'ativo'];

    protected $attributes = ['unidade' => 'manutencao', 'ativo' => true];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function maquina(): BelongsTo
    {
        return $this->belongsTo(Maquina::class, 'maquina_id')->withoutGlobalScopes();
    }

    public function local(): BelongsTo
    {
        return $this->belongsTo(LocalManutencao::class, 'local_id')->withoutGlobalScopes();
    }

    /**
     * Sugestões ATIVAS para a tela da SS (portal e app), com o que a tela precisa para filtrar.
     *
     * @return list<array{texto: string, unidade: string, maquina_id: ?int, local_id: ?int}>
     */
    public static function paraTela(): array
    {
        return self::withoutGlobalScope('unidade')->where('ativo', true)->orderBy('texto')->orderBy('id')
            ->get(['texto', 'unidade', 'maquina_id', 'local_id'])
            ->map(fn ($s) => ['texto' => (string) $s->texto, 'unidade' => (string) $s->unidade,
                'maquina_id' => $s->maquina_id ? (int) $s->maquina_id : null, 'local_id' => $s->local_id ? (int) $s->local_id : null])
            ->values()->all();
    }

    /**
     * Regra ÚNICA de exibição (o JS do `_campos.blade.php` e o `EstadoAbrirSs` do app fazem a mesma conta): sem unidade,
     * nenhuma; com unidade, primeiro as da máquina e as do local escolhidos e depois as gerais da unidade (ou de "Todas"),
     * sem repetir texto (sem diferença de maiúsculas).
     *
     * @param  list<array{texto: string, unidade: string, maquina_id: ?int, local_id: ?int}>  $todas
     * @return list<string>
     */
    public static function escolher(array $todas, ?string $unidade, ?int $maquinaId = null, ?int $localId = null): array
    {
        if (! $unidade) {
            return [];
        }
        $daEscolha = collect($todas)->filter(fn ($s) => ($maquinaId && $s['maquina_id'] === $maquinaId) || ($localId && $s['local_id'] === $localId));
        $gerais = collect($todas)->filter(fn ($s) => ! $s['maquina_id'] && ! $s['local_id'] && in_array($s['unidade'], [$unidade, 'ambos'], true));

        return self::semRepetir($daEscolha->concat($gerais));
    }

    /** @return list<string> */
    private static function semRepetir(Collection $lista): array
    {
        return $lista->pluck('texto')->unique(fn ($t) => mb_strtolower(trim($t)))->values()->all();
    }
}
