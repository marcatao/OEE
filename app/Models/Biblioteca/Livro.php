<?php

namespace App\Models\Biblioteca;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Livro do acervo (INF_BIBLI_LIVRO). `codigo` = número da etiqueta (CD_LIVRO). Disponível = no acervo (`ativo`) e sem
 * empréstimo em aberto; emprestado (ou atrasado) = empréstimo sem devolução; indisponível = fora do acervo.
 */
class Livro extends Model
{
    use Auditavel;

    public const SITUACOES = [
        'disponivel' => 'Disponível',
        'emprestado' => 'Emprestado',
        'atrasado' => 'Emprestado (atrasado)',
        'indisponivel' => 'Indisponível',
    ];

    protected $table = 'biblioteca_livros';

    protected $fillable = ['codigo', 'titulo', 'subtitulo', 'autor_id', 'editora_id', 'categoria_id', 'localizacao_id', 'doador_id',
        'isbn', 'ano', 'paginas', 'sinopse', 'capa', 'capa_origem', 'capa_buscada_em', 'ativo', 'motivo_indisponivel',
        'situacao_intranet', 'origem', 'id_post', 'cadastrado_em'];

    protected $attributes = ['ativo' => true, 'origem' => 'portal'];

    protected function casts(): array
    {
        return ['codigo' => 'integer', 'ano' => 'integer', 'paginas' => 'integer', 'ativo' => 'boolean', 'id_post' => 'integer',
            'capa_buscada_em' => 'datetime', 'cadastrado_em' => 'datetime'];
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(Autor::class, 'autor_id');
    }

    public function editora(): BelongsTo
    {
        return $this->belongsTo(Editora::class, 'editora_id');
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class, 'categoria_id');
    }

    public function localizacao(): BelongsTo
    {
        return $this->belongsTo(Localizacao::class, 'localizacao_id');
    }

    public function doador(): BelongsTo
    {
        return $this->belongsTo(Doador::class, 'doador_id');
    }

    public function emprestimos(): HasMany
    {
        return $this->hasMany(Emprestimo::class, 'livro_id');
    }

    /** Empréstimo em aberto (no máximo um por livro: a regra única do serviço trava o livro). */
    public function emprestimoAberto(): HasOne
    {
        return $this->hasOne(Emprestimo::class, 'livro_id')->whereNull('devolvido_em')->latestOfMany('saida_em');
    }

    public function reservas(): HasMany
    {
        return $this->hasMany(Reserva::class, 'livro_id');
    }

    public function reservasAguardando(): HasMany
    {
        return $this->reservas()->where('situacao', Reserva::AGUARDANDO)->orderBy('criado_em')->orderBy('id');
    }

    public function scopeNoAcervo(Builder $q): Builder
    {
        return $q->where('ativo', true);
    }

    /** No acervo e sem empréstimo em aberto. */
    public function scopeDisponiveis(Builder $q): Builder
    {
        return $q->where('ativo', true)->whereDoesntHave('emprestimos', fn ($e) => $e->whereNull('devolvido_em'));
    }

    public function scopeEmprestados(Builder $q): Builder
    {
        return $q->whereHas('emprestimos', fn ($e) => $e->whereNull('devolvido_em'));
    }

    /** disponivel | emprestado | atrasado | indisponivel (use com `emprestimoAberto` carregado). */
    public function situacao(): string
    {
        $aberto = $this->emprestimoAberto;
        if ($aberto) {
            return $aberto->atrasado() ? 'atrasado' : 'emprestado';
        }

        return $this->ativo ? 'disponivel' : 'indisponivel';
    }

    public function rotuloSituacao(): string
    {
        return self::SITUACOES[$this->situacao()];
    }

    public function disponivel(): bool
    {
        return $this->situacao() === 'disponivel';
    }

    /** "Título: subtítulo". */
    public function tituloCompleto(): string
    {
        return trim($this->titulo.($this->subtitulo ? ': '.$this->subtitulo : ''));
    }

    /** Código como na etiqueta (4 dígitos). */
    public function codigoFormatado(): string
    {
        return str_pad((string) $this->codigo, 4, '0', STR_PAD_LEFT);
    }
}
