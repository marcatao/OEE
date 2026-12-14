<?php

namespace App\Models\Site;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Vaga mostrada na página Trabalhe conosco do site (Webmaster › Trabalhe conosco › Oportunidades). */
class Oportunidade extends Model
{
    use Auditavel;

    public const SITUACOES = ['rascunho' => 'Rascunho', 'publicada' => 'Publicada', 'encerrada' => 'Encerrada'];

    public const TIPOS = ['clt' => 'Efetivo (CLT)', 'estagio' => 'Estágio', 'aprendiz' => 'Jovem aprendiz',
        'temporario' => 'Temporário', 'pj' => 'Prestador (PJ)'];

    public const MODALIDADES = ['presencial' => 'Presencial', 'hibrido' => 'Híbrido', 'remoto' => 'Remoto'];

    protected $table = 'site_oportunidades';

    protected $fillable = ['titulo', 'area', 'local', 'tipo_contratacao', 'modalidade', 'descricao', 'requisitos',
        'beneficios', 'situacao', 'publicar_ate'];

    protected function casts(): array
    {
        return ['publicar_ate' => 'date', 'publicada_em' => 'datetime', 'excluido_em' => 'datetime'];
    }

    public function scopeNaoExcluidas(Builder $q): Builder
    {
        return $q->whereNull('excluido_em');
    }

    /** No ar no site agora: publicada, não excluída e dentro do prazo (o dia do prazo, no fuso local, ainda vale). */
    public function scopeNoSite(Builder $q): Builder
    {
        $hoje = Carbon::now(config('oee.fuso_exibicao'))->toDateString();

        return $q->whereNull('excluido_em')->where('situacao', 'publicada')
            ->where(fn ($w) => $w->whereNull('publicar_ate')->orWhere('publicar_ate', '>=', $hoje))
            ->orderByDesc('publicada_em')->orderByDesc('id');
    }

    public function noSite(): bool
    {
        return $this->excluido_em === null && $this->situacao === 'publicada'
            && ($this->publicar_ate === null || $this->publicar_ate->toDateString() >= Carbon::now(config('oee.fuso_exibicao'))->toDateString());
    }

    /** Publicada, mas o prazo já passou: não aparece mais no site. */
    public function vencida(): bool
    {
        return $this->situacao === 'publicada' && ! $this->noSite();
    }

    public function destinatarios(): HasMany
    {
        return $this->hasMany(Destinatario::class, 'origem_id')->where('origem', Destinatario::OPORTUNIDADE);
    }

    public function curriculos(): HasMany
    {
        return $this->hasMany(Curriculo::class, 'oportunidade_id');
    }

    public function rotuloTipo(): string
    {
        return self::TIPOS[$this->tipo_contratacao] ?? (string) $this->tipo_contratacao;
    }

    public function rotuloModalidade(): string
    {
        return self::MODALIDADES[$this->modalidade] ?? (string) $this->modalidade;
    }
}
