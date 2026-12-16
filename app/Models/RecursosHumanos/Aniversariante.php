<?php

namespace App\Models\RecursosHumanos;

use App\Models\Concerns\Auditavel;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma pessoa da planilha de aniversariantes: dia, nome e setor como vieram; `usuario_id` = o usuário do portal
 * (vínculo `auto` pelo registro/nome ou `manual`, escolhido pela Gestão de RH).
 */
class Aniversariante extends Model
{
    use Auditavel;

    protected $table = 'rh_aniversariantes';

    protected $fillable = ['lista_id', 'dia', 'nome', 'setor', 'registro', 'usuario_id', 'vinculo'];

    protected function casts(): array
    {
        return ['dia' => 'integer', 'lista_id' => 'integer', 'usuario_id' => 'integer'];
    }

    public function lista(): BelongsTo
    {
        return $this->belongsTo(ListaAniversariantes::class, 'lista_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /** Nome para exibir: o da planilha, em "Nome Próprio" (JESSICA APARECIDA → Jessica Aparecida). */
    public function nomeExibicao(): string
    {
        return self::capitalizar($this->nome);
    }

    public function setorExibicao(): string
    {
        return self::capitalizar((string) $this->setor);
    }

    public static function capitalizar(string $texto): string
    {
        $minusculas = ['de', 'da', 'do', 'das', 'dos', 'e'];
        $palavras = preg_split('/\s+/u', mb_strtolower(trim($texto))) ?: [];

        return implode(' ', array_map(function ($p, $i) use ($minusculas) {
            if ($i > 0 && in_array($p, $minusculas, true)) {
                return $p;
            }
            if (preg_match('/^(ti|rh|sesmt|pcp|cpd|ti\/rh)$/u', $p)) {
                return mb_strtoupper($p);
            }

            return mb_convert_case($p, MB_CASE_TITLE);
        }, $palavras, array_keys($palavras)));
    }

    /** Iniciais para o avatar sem foto. */
    public function iniciais(): string
    {
        $p = array_values(array_filter(preg_split('/\s+/u', trim($this->nome)) ?: [], fn ($x) => mb_strlen($x) > 2));
        if ($p === []) {
            return mb_strtoupper(mb_substr($this->nome, 0, 1));
        }

        return mb_strtoupper(mb_substr($p[0], 0, 1).(count($p) > 1 ? mb_substr(end($p), 0, 1) : ''));
    }
}
