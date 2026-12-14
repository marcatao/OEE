<?php

namespace App\Models\Biblioteca;

use App\Models\Concerns\Auditavel;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Empréstimo de um livro (INF_BIBLI_MOVIMENTO). Em aberto = sem `devolvido_em`. `devolucao_prevista` é um dia LOCAL.
 * Regras (prazo, prorrogação, multa) em App\Services\Biblioteca\RegrasBiblioteca.
 */
class Emprestimo extends Model
{
    use Auditavel;

    protected $table = 'biblioteca_emprestimos';

    protected $fillable = ['livro_id', 'usuario_id', 'intranet_cd_func', 'intranet_id', 'saida_em', 'devolucao_prevista', 'prorrogacoes',
        'devolvido_em', 'dias_atraso', 'dias_abonados', 'multa', 'observacao', 'observacao_devolucao', 'bibliotecaria',
        'emprestado_por_id', 'devolvido_por_id'];

    protected $attributes = ['prorrogacoes' => 0, 'dias_atraso' => 0, 'dias_abonados' => 0, 'multa' => 0];

    protected function casts(): array
    {
        return ['saida_em' => 'datetime', 'devolvido_em' => 'datetime', 'devolucao_prevista' => 'date:Y-m-d', 'prorrogacoes' => 'integer',
            'dias_atraso' => 'integer', 'dias_abonados' => 'integer', 'multa' => 'decimal:2', 'usuario_id' => 'integer', 'livro_id' => 'integer'];
    }

    public function livro(): BelongsTo
    {
        return $this->belongsTo(Livro::class, 'livro_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function emprestadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'emprestado_por_id');
    }

    public function devolvidoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'devolvido_por_id');
    }

    public function scopeAbertos(Builder $q): Builder
    {
        return $q->whereNull('devolvido_em');
    }

    public function aberto(): bool
    {
        return $this->devolvido_em === null;
    }

    /** Dia local de hoje. */
    public static function hoje(): Carbon
    {
        return now()->setTimezone((string) config('oee.fuso_exibicao', 'America/Sao_Paulo'))->startOfDay();
    }

    /** Dias corridos de atraso hoje (em aberto) ou na devolução. */
    public function diasDeAtraso(?Carbon $em = null): int
    {
        if (! $this->aberto() && $em === null) {
            return (int) $this->dias_atraso;
        }
        $dia = ($em ?? self::hoje())->copy()->setTimezone((string) config('oee.fuso_exibicao', 'America/Sao_Paulo'))->startOfDay();
        $prevista = Carbon::parse($this->devolucao_prevista->format('Y-m-d'), $dia->getTimezone())->startOfDay();

        return max(0, (int) $prevista->diffInDays($dia, false));
    }

    public function atrasado(): bool
    {
        return $this->aberto() && $this->diasDeAtraso() > 0;
    }

    /** Dias que faltam para a devolução (negativo = atrasado). */
    public function diasParaDevolver(): int
    {
        $hoje = self::hoje();
        $prevista = Carbon::parse($this->devolucao_prevista->format('Y-m-d'), $hoje->getTimezone())->startOfDay();

        return (int) $hoje->diffInDays($prevista, false);
    }

    /** Nome de quem pegou (usuário do portal ou o código antigo sem De-Para). */
    public function nomeLeitor(): string
    {
        return $this->usuario?->nome ?? ($this->intranet_cd_func ? 'Intranet nº '.$this->intranet_cd_func : '—');
    }
}
