<?php

namespace App\Services\Estrutura;

use App\Models\Edificacao;
use App\Models\Linha;
use App\Models\Planta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Reorganização aprovada pelo usuário em 09/12/2026 (comando `estrutura:organizar-edificacoes`, nunca numa migração):
 * as plantas atuais (Administrativo, Galpão 01, Galpao 02…) viram EDIFICAÇÕES da planta MATRIZ, com o mesmo código e a
 * mesma unidade; cada linha passa para a MATRIZ, na edificação equivalente à planta dela; as máquinas continuam nas
 * mesmas linhas; as plantas antigas ficam desativadas (nunca excluídas). Rodar de novo não duplica nada: só entram as
 * plantas que ainda estão ativas ou ainda têm linhas.
 */
final class OrganizacaoEdificacoes
{
    public const CODIGO_MATRIZ = 'MATRIZ';

    /** Nome da edificação quando não é o da planta antiga (decisão do usuário em 09/12/2026). Chave = nome sem acento, minúsculo. */
    public const NOMES = ['administrativo' => 'Prédio administrativo', 'galpao 02' => 'Galpão 02', 'galpao 01' => 'Galpão 01'];

    /**
     * O que seria feito, sem gravar nada.
     *
     * @return array{matriz_existe: bool, itens: list<array{planta: Planta, edificacao: string, edificacao_existe: bool, linhas: list<Linha>}>, conflitos: list<string>}
     */
    public function plano(): array
    {
        $matriz = $this->matriz();
        $plantas = Planta::withoutGlobalScopes()->when($matriz, fn ($q) => $q->whereKeyNot($matriz->id))
            ->with(['linhas' => fn ($q) => $q->withoutGlobalScopes()->withCount(['maquinas' => fn ($m) => $m->withoutGlobalScopes()])->orderBy('codigo')])
            ->orderBy('codigo')->get()
            ->filter(fn ($p) => $p->ativo || $p->linhas->isNotEmpty())->values();

        $itens = [];
        $codigosLinhas = $matriz ? Linha::withoutGlobalScopes()->where('planta_id', $matriz->id)->pluck('codigo')->map(fn ($c) => mb_strtoupper(trim($c)))->all() : [];
        $conflitos = [];
        foreach ($plantas as $p) {
            foreach ($p->linhas as $l) {
                $codigo = mb_strtoupper(trim($l->codigo));
                if (in_array($codigo, $codigosLinhas, true)) {
                    $conflitos[] = "Linha {$l->codigo} da planta {$p->codigo}: já existe uma linha com esse código na MATRIZ.";
                }
                $codigosLinhas[] = $codigo;
            }
            $itens[] = [
                'planta' => $p,
                'edificacao' => self::nomeEdificacao($p->nome),
                'edificacao_existe' => $matriz && Edificacao::withoutGlobalScopes()->where('planta_id', $matriz->id)->where('codigo', $p->codigo)->exists(),
                'linhas' => $p->linhas->all(),
            ];
        }

        return ['matriz_existe' => $matriz !== null, 'itens' => $itens, 'conflitos' => $conflitos];
    }

    /** Grava tudo numa transação. @return array{edificacoes: int, linhas: int, plantas: int} */
    public function aplicar(): array
    {
        return DB::transaction(function () {
            $plano = $this->plano();
            if ($plano['conflitos']) {
                throw new RuntimeException(implode(' ', $plano['conflitos']));
            }
            $matriz = $this->matriz() ?? Planta::withoutGlobalScopes()->create(['codigo' => self::CODIGO_MATRIZ, 'nome' => 'MATRIZ', 'unidade' => 'ambos', 'ativo' => true]);
            $total = ['edificacoes' => 0, 'linhas' => 0, 'plantas' => 0];
            foreach ($plano['itens'] as $item) {
                $p = $item['planta'];
                $edificacao = Edificacao::withoutGlobalScopes()->where('planta_id', $matriz->id)->where('codigo', $p->codigo)->first();
                if (! $edificacao) {
                    $edificacao = Edificacao::withoutGlobalScopes()->create(['planta_id' => $matriz->id, 'codigo' => $p->codigo,
                        'nome' => $item['edificacao'], 'unidade' => $p->unidade ?: 'ambos', 'ativo' => true]);
                    $total['edificacoes']++;
                }
                foreach ($item['linhas'] as $l) {
                    $l->forceFill(['planta_id' => $matriz->id, 'edificacao_id' => $edificacao->id])->save();
                    $total['linhas']++;
                }
                if ($p->ativo) {
                    $p->forceFill(['ativo' => false])->save();
                    $total['plantas']++;
                }
            }

            return $total;
        });
    }

    public static function nomeEdificacao(string $nomePlanta): string
    {
        $chave = mb_strtolower(trim(Str::ascii($nomePlanta)));

        return self::NOMES[$chave] ?? trim($nomePlanta);
    }

    private function matriz(): ?Planta
    {
        return Planta::withoutGlobalScopes()->where('codigo', self::CODIGO_MATRIZ)->first();
    }
}
